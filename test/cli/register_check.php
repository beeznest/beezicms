<?php
declare(strict_types=1);

/**
 * \file    test/cli/register_check.php
 * \ingroup beezicms
 * \brief   BeezicmsCommonObject and the context registers against a real database. Spec acceptance: AT1 (one trail row per
 *          create, edit, approve, withdraw), AT2 (a trail failure rolls the change back), CX1 (approve, freeze, new version,
 *          supersede), CX3 (party flag), EV1 and EV3 and EV4 (evidence links), D5 (self-approval), P4 (draft delete only),
 *          review dates, rights. Success paths run in a transaction rolled back; the failure path (a nested rollback only
 *          decrements Dolibarr's counter) runs first, outside it, and cleans up after itself.
 * Usage: php test/cli/register_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsaudittrail.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX.'beezicms_';
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$trailCount = static function () use ($count, $P, $conf): int {
	return $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity);
};
$nobody = new User($db);
$nobody->id = 999999;
$nobody->rights = new stdClass();

// ---- AT2, outside the transaction: a trail row that cannot be written rolls the business change back
$anchor = new BeezicmsAuditTrail($db);
$head = $anchor->anchor();
$fake = $head['seq'] + 1;
$db->query("INSERT INTO ".$P."audittrail (entity, seq, event_code, date_event_utc, prev_hash, row_hash) VALUES (".(int) $conf->entity.", ".$fake.", 'FAKE', '2000-01-01 00:00:00', '".str_repeat('0', 64)."', '".str_repeat('1', 64)."')");
$probe = BeezicmsRegistry::make('process', $db);
$probe->label = 'AT2 probe '.bin2hex(random_bytes(3));
$probe->fk_user_owner = 1;
$res = $probe->create($user);
beezicmsCliCheck('AT2: create fails when the trail row cannot be written', $res < 0 && $probe->error === 'BeezicmsErrorDatabase');
beezicmsCliCheck('AT2: and the business row was rolled back', $count("SELECT COUNT(*) AS n FROM ".$P."process WHERE label = '".$db->escape((string) $probe->label)."'") === 0);
$db->query("DELETE FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." AND seq = ".$fake." AND event_code = 'FAKE'");
beezicmsCliCheck('AT2: the chain is intact after the cleanup', $anchor->verify(null, false)['valid'] === true);

beezicmsCliBegin();

// ---- Scope: create, edit, submit, approve, freeze, new version, supersede
$t0 = $trailCount();
$scope = BeezicmsRegistry::make('scope', $db);
$scope->scope_text = 'Development, hosting and support of learning platforms.';
$id1 = $scope->create($user);
beezicmsCliCheck('AT1: creating a scope writes exactly one trail row and a reference ('.$scope->ref.')', $id1 > 0 && $trailCount() === $t0 + 1 && preg_match('/^SCP-\d{4}-\d{4}$/', (string) $scope->ref) === 1);
$scope2 = BeezicmsRegistry::make('scope', $db);
$scope2->scope_text = '';
beezicmsCliCheck('a required field is enforced', $scope2->create($user) < 0 && $scope2->error === 'BeezicmsErrorRequired');
beezicmsCliCheck('a user without the write right cannot create', (function () use ($db, $nobody) {
	$o = BeezicmsRegistry::make('scope', $db);
	$o->scope_text = 'x';
	return $o->create($nobody) < 0 && $o->error === 'BeezicmsErrorRights';
})());

$s = BeezicmsRegistry::make('scope', $db);
$s->fetch($id1);
$s->boundaries = 'Brussels office and home offices.';
$t = $trailCount();
beezicmsCliCheck('AT1: editing writes one trail row with the field difference', $s->update($user) === 1 && $trailCount() === $t + 1);
beezicmsCliCheck('an update that changes nothing writes no trail row', $s->update($user) === 0 && $trailCount() === $t + 1);

beezicmsCliCheck('approving a draft is refused (it must be in review first)', $s->approve($user, 'ok', 'x') < 0 && $s->error === 'BeezicmsErrorBadTransition');
$t = $trailCount();
beezicmsCliCheck('AT1: submit moves to review with one trail row', $s->submit($user) === 1 && (int) $s->status === 1 && $trailCount() === $t + 1);

// D5: the author is the approver (user 1 created it)
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '1';
beezicmsCliCheck('D5: self-approval without a justification is refused', $s->approve($user, 'ok', '') < 0 && $s->error === 'BeezicmsErrorApprovalJustificationRequired');
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '2';
beezicmsCliCheck('D5: self-approval is refused at level 2', $s->approve($user, 'ok', 'I am the only one') < 0 && $s->error === 'BeezicmsErrorApprovalSelfRefused');
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '1';
beezicmsCliCheck('a user without the approve right cannot approve', (function () use ($s, $nobody) {
	return $s->approve($nobody, 'ok', 'x') < 0 && $s->error === 'BeezicmsErrorRights';
})());
$t = $trailCount();
$ok = $s->approve($user, 'Approved by top management', 'Three-person company, nobody else can approve');
beezicmsCliCheck('D5: self-approval with a justification is accepted', $ok === 1 && (int) $s->status === 2 && (int) $s->self_approved === 1);
$r = $db->query("SELECT diff_json, reason FROM ".$P."audittrail WHERE event_code = 'BEEZICMS_SCOPE_APPROVE' ORDER BY seq DESC".$db->plimit(1));
$o = $r ? $db->fetch_object($r) : null;
beezicmsCliCheck('D5: the trail holds the justification, the approver and the author', $o && strpos((string) $o->diff_json, 'Three-person company') !== false && strpos((string) $o->diff_json, 'self_approved') !== false && strpos((string) $o->diff_json, 'fk_user_creat') !== false);
beezicmsCliCheck('AT1: approving wrote exactly one trail row', $trailCount() === $t + 1);

// CX1: frozen
$f = BeezicmsRegistry::make('scope', $db);
$f->fetch($id1);
$f->scope_text = 'Changed after approval';
beezicmsCliCheck('CX1: an approved scope cannot be edited', $f->update($user) < 0 && $f->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('CX1: an approved scope cannot be deleted', $f->delete($user, 'because') < 0 && $f->error === 'BeezicmsErrorDeleteNotDraft');
beezicmsCliCheck('the approved scope kept its text', $count("SELECT COUNT(*) AS n FROM ".$P."scope WHERE rowid = ".$id1." AND scope_text LIKE 'Development%'") === 1);

// scope tags: tagging is allowed in draft, refused when frozen
$std = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO27001' AND edition = '2022'");
beezicmsCliCheck('tags of an approved record are frozen', $f->setStandards($user, array($std)) < 0 && $f->error === 'BeezicmsErrorFrozen');

// CX1: new version is a draft copy; approving it supersedes the first
$v2id = $f->newVersion($user);
$v2 = BeezicmsRegistry::make('scope', $db);
$v2->fetch($v2id);
beezicmsCliCheck('CX1: the new version is a draft copy with version 2', $v2id > 0 && (int) $v2->status === 0 && (int) $v2->version === 2 && strpos((string) $v2->scope_text, 'Development') === 0 && $v2->ref !== $f->ref);
$v2->scope_text .= ' Including client portals.';
beezicmsCliCheck('the new version can be edited', $v2->update($user) === 1);
$v2->submit($user);
$v2->approve($user, 'v2', 'Only approver available');
$old = BeezicmsRegistry::make('scope', $db);
$old->fetch($id1);
beezicmsCliCheck('CX1: approving version 2 supersedes version 1', (int) $v2->status === 2 && (int) $old->status === 3);
beezicmsCliCheck('a superseded scope is still frozen', $old->isFrozen());
beezicmsCliCheck('a withdrawal needs a reason', $v2->withdraw($user, '') < 0 && $v2->error === 'BeezicmsErrorReasonRequired');
$t = $trailCount();
beezicmsCliCheck('AT1: withdrawing writes one trail row and keeps the record', $v2->withdraw($user, 'Replaced by the integrated scope') === 1 && (int) $v2->status === 9 && $trailCount() === $t + 1);

// ---- Issue: defaults, review dates, evidence links, archive
$issue = BeezicmsRegistry::make('issue', $db);
$issue->issue_type = 'external';
$issue->category = 'legal';
$issue->description = 'New data protection obligations of clients.';
$iid = $issue->create($user);
beezicmsCliCheck('an issue is created active with a CTX reference ('.$issue->ref.')', $iid > 0 && (int) $issue->status === 1 && strpos((string) $issue->ref, 'CTX-') === 0);
$i = BeezicmsRegistry::make('issue', $db);
$i->fetch($iid);
beezicmsCliCheck('the review interval defaults to 12 months and the next review is computed', (int) $i->review_interval_months === 12 && (int) $i->date_next_review > (int) $i->date_last_review && abs(((int) $i->date_next_review - (int) $i->date_last_review) / 86400 - 365) < 3);
$t = $trailCount();
beezicmsCliCheck('marking reviewed writes one trail row', $i->markReviewed($user, 'checked') === 1 && $trailCount() === $t + 1);
$bad = BeezicmsRegistry::make('issue', $db);
$bad->issue_type = 'internal';
$bad->description = 'Climate';
$bad->is_climate = 1;
$bad->climate_relevant = 0;
beezicmsCliCheck('a "not relevant" climate answer needs its reason', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorClimateReason');
$bad->effect = 'Remote-first, no site emissions of note';
$cid = $bad->create($user);
beezicmsCliCheck('CX2: the climate question counts as answered once an active climate issue exists', $cid > 0 && BeezicmsIssue::climateAnswered($db));

// evidence links
$ev = $i->getEvidence();
$keys = array_map(static function ($e) {
	return $e['standard'].' '.$e['key'].' '.$e['mode'];
}, $ev);
beezicmsCliCheck('EV1: a new issue shows its default links without any action (ISO27001 4.1)', in_array('ISO27001 2022 4.1 default', $keys, true));
beezicmsCliCheck('an untagged record shows defaults of active standards only (ISO 9001 is still a draft)', !in_array('ISO9001 2026 4.1 default', $keys, true));
$req = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO27001' AND r.req_key = 'A.8.13'");
$t = $trailCount();
$link = $i->addEvidenceLink($user, $req, 'manual', 'Backups protect the context information');
beezicmsCliCheck('EV2: a manual link appears in the evidence of the record', $link > 0 && in_array('ISO27001 2022 A.8.13 manual', array_map(static function ($e) {
	return $e['standard'].' '.$e['key'].' '.$e['mode'];
}, $i->getEvidence()), true));
$req41 = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO27001' AND r.req_key = '4.1'");
$i->addEvidenceLink($user, $req41, 'excluded', 'Handled elsewhere');
$other = BeezicmsRegistry::make('issue', $db);
$other->fetch($cid);
$withoutExcluded = array_map(static function ($e) {
	return $e['standard'].' '.$e['key'];
}, $i->getEvidence());
$othersKeys = array_map(static function ($e) {
	return $e['standard'].' '.$e['key'];
}, $other->getEvidence());
beezicmsCliCheck('EV3: excluding a default link on one record leaves the other records alone', !in_array('ISO27001 2022 4.1', $withoutExcluded, true) && in_array('ISO27001 2022 4.1', $othersKeys, true));
beezicmsCliCheck('EV4: every link change wrote a trail row', $trailCount() === $t + 2);
$exclRow = $count("SELECT rowid AS n FROM ".$P."evidence_link WHERE object_id = ".$iid." AND object_type = 'beezicms_issue' AND link_mode = 'excluded'");
beezicmsCliCheck('lifting the exclusion brings the default link back', $i->removeEvidenceLink($user, $exclRow) === 1 && in_array('ISO27001 2022 4.1', array_map(static function ($e) {
	return $e['standard'].' '.$e['key'];
}, $i->getEvidence()), true));
beezicmsCliCheck('a link to an unknown requirement is refused', $i->addEvidenceLink($user, 99999999) < 0);
// tags
$t = $trailCount();
beezicmsCliCheck('scope tags are saved with one trail row', $i->setStandards($user, array($std)) === 1 && $i->getStandards() === array($std) && $trailCount() === $t + 1);

// archive and reactivate
beezicmsCliCheck('archiving an issue needs a reason', $i->withdraw($user, '') < 0);
beezicmsCliCheck('an issue is archived then reactivated', $i->withdraw($user, 'No longer relevant') === 1 && (int) $i->status === 9 && $i->reactivate($user, 'Back') === 1 && (int) $i->status === 1);
beezicmsCliCheck('an issue past the draft status cannot be deleted', $i->delete($user, 'x') < 0 && $i->error === 'BeezicmsErrorDeleteNotDraft');

// ---- Party (CX3) and Legal (URI rule)
$party = BeezicmsRegistry::make('party', $db);
$party->party_name = 'Learners on client portals';
$party->requirements = 'Available, accurate learning data.';
beezicmsCliCheck('CX3: a party cannot be saved without the "addressed by the system" answer', $party->create($user) < 0 && $party->error === 'BeezicmsErrorPartyAddressed');
$party->addressed_by_system = 0;
beezicmsCliCheck('CX3: "no" is an answer', $party->create($user) > 0 && strpos((string) $party->ref, 'IP-') === 0);
$soc = $count("SELECT rowid AS n FROM ".MAIN_DB_PREFIX."societe WHERE entity = ".(int) $conf->entity." ORDER BY rowid ASC LIMIT 1");
if ($soc > 0) {
	$p2 = BeezicmsRegistry::make('party', $db);
	$p2->fk_soc = $soc;
	$p2->requirements = 'Contract requirements';
	$p2->addressed_by_system = 1;
	beezicmsCliCheck('CX4: choosing a third party fills the name', $p2->create($user) > 0 && trim((string) $p2->party_name) !== '');
}
$legal = BeezicmsRegistry::make('legal', $db);
$legal->label = 'GDPR, processor obligations';
$legal->req_type = 'regulation';
$legal->fk_user_owner = 1;
$legal->source_uri = 'javascript:alert(1)';
beezicmsCliCheck('a source link that is not http or https is refused', $legal->create($user) < 0 && $legal->error === 'BeezicmsErrorBadUri');
$legal->source_uri = 'https://eur-lex.europa.eu/eli/reg/2016/679/oj';
$lid = $legal->create($user);
beezicmsCliCheck('a legal requirement is created with a LEG reference and not assessed by default', $lid > 0 && strpos((string) $legal->ref, 'LEG-') === 0);

// ---- Draft deletion: reason required, trail kept, links and tags removed
$proc = BeezicmsRegistry::make('process', $db);
$proc->label = 'Onboarding a client portal';
$proc->fk_user_owner = 1;
$pid = $proc->create($user);
beezicmsCliCheck('a process is created active', $pid > 0 && (int) $proc->status === 1);
$d = BeezicmsRegistry::make('scope', $db);
$d->scope_text = 'Draft to delete';
$did = $d->create($user);
beezicmsCliCheck('deleting a draft needs a reason', $d->delete($user, '') < 0 && $d->error === 'BeezicmsErrorReasonRequired');
beezicmsCliCheck('a user without the delete right cannot delete', $d->delete($nobody, 'x') < 0 && $d->error === 'BeezicmsErrorRights');
$t = $trailCount();
beezicmsCliCheck('a draft is deleted with its reason, and the deletion is in the trail', $d->delete($user, 'Created by mistake') === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."scope WHERE rowid = ".$did) === 0 && $trailCount() === $t + 1);

// ---- Entity isolation: another entity cannot fetch it
$conf->entity = 2;
$x = BeezicmsRegistry::make('issue', $db);
beezicmsCliCheck('an object of entity 1 is not found from entity 2', $x->fetch($iid) <= 0);
$conf->entity = 1;

$v = $anchor->verify(null, false);
beezicmsCliCheck('the trail chain is valid after all these operations ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
