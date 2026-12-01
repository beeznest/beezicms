<?php
declare(strict_types=1);

/**
 * \file    test/cli/change_check.php
 * \ingroup beezicms
 * \brief   Changes (spec 6.16, CH1 to CH3) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/change_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmschange.class.php';
require_once __DIR__.'/../../class/beezicmsreminder.class.php';
require_once __DIR__.'/../../class/beezicmsnc.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$day = 86400;
$now = dol_now();
$P = MAIN_DB_PREFIX;
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$stub = static function (int $id, array $families) use ($db): User {
	$u = new User($db);
	$u->id = $id;
	$u->login = 'stub'.$id;
	$u->rights = new stdClass();
	$u->rights->beezicms = new stdClass();
	foreach ($families as $fam => $perms) {
		$u->rights->beezicms->$fam = new stdClass();
		foreach ($perms as $p) {
			$u->rights->beezicms->$fam->$p = 1;
		}
	}
	return $u;
};
$author = $stub(831, array('improvement' => array('read', 'write')));
$approver = $stub(832, array('improvement' => array('read', 'write', 'approve')));
$reader = $stub(833, array('improvement' => array('read')));

beezicmsCliBegin();
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '1';

$mk = static function (string $type, string $label) use ($db): BeezicmsChange {
	$c = new BeezicmsChange($db);
	$c->change_type = $type;
	$c->label = $label;
	$c->fk_user_owner = 831;
	return $c;
};

// ---- CH1
$c = $mk('system', 'Move the risk review to a quarterly rhythm');
beezicmsCliCheck('a reader cannot propose a change', $mk('system', 'x')->create($reader) < 0);
$cid = $c->create($author);
beezicmsCliCheck('a change is proposed with a CHG reference ('.$c->ref.')', $cid > 0 && (int) $c->status === 0 && strpos((string) $c->ref, 'CHG-') === 0);
beezicmsCliCheck('CH1: a change to the management system cannot be approved without purpose and consequences', $c->approve($approver) < 0 && $c->error === 'BeezicmsErrorChangePurpose');
$c->purpose = 'Risks change faster than the yearly review.';
$c->update($author);
beezicmsCliCheck('CH1: the consequences are also required', $c->approve($approver) < 0 && $c->error === 'BeezicmsErrorChangePurpose');
$c->consequences = 'More review time for the risk owners; fewer surprises.';
$c->update($author);
beezicmsCliCheck('the author cannot approve without the approve right', $c->approve($author) < 0 && $c->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the change is approved by another person', $c->approve($approver, 'Agreed') > 0 && (int) $c->status === 1 && (int) $c->fk_user_approve === 832);
beezicmsCliCheck('the approved change is frozen', $c->isFrozen());
$c->purpose = 'Changed after approval';
beezicmsCliCheck('the content of an approved change cannot change', $c->update($author) < 0);
$chk = new BeezicmsChange($db);
$chk->fetch((int) $cid);
beezicmsCliCheck('the stored purpose is unchanged', $chk->purpose === 'Risks change faster than the yearly review.');
$chk->date_planned = $now + 10 * $day;
beezicmsCliCheck('the planned date can still be set', $chk->update($author) > 0);

// separation of duties
$self = $mk('system', 'Self approved change');
$self->purpose = 'p';
$self->consequences = 'c';
$self->create($approver);
beezicmsCliCheck('approving your own change needs a justification', $self->approve($approver) < 0 && $self->error === 'BeezicmsErrorApprovalJustificationRequired');
beezicmsCliCheck('with a justification it is approved and flagged self approved', $self->approve($approver, '', 'Only one approver available') > 0 && (int) $self->self_approved === 1);

// ---- implementation and review
$act = $chk->addAction($author, 'Update the risk procedure', 831, $now + 20 * $day);
beezicmsCliCheck('an implementation action is added and linked', $act > 0 && count($chk->actions()) === 1);
$aobj = new BeezicmsAction($db);
$aobj->fetch((int) $act);
beezicmsCliCheck('the action has the type change and points to the change', $aobj->action_type === 'change' && (int) $aobj->fk_change === (int) $cid);
beezicmsCliCheck('the reader cannot implement', $chk->implement($reader) < 0 && $chk->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the change is implemented with its date', $chk->implement($author, $now) > 0 && (int) $chk->status === 2 && !empty($chk->date_done));
beezicmsCliCheck('the review needs a result', $chk->reviewChange($author, '') < 0 && $chk->error === 'BeezicmsErrorChangeReview');
beezicmsCliCheck('the review is recorded', $chk->reviewChange($author, 'Two quarterly reviews held, no overdue risk.') > 0 && (int) $chk->status === 3);
$re = new BeezicmsChange($db);
$re->fetch((int) $cid);
beezicmsCliCheck('the review result and the done date are stored', $re->review_result === 'Two quarterly reviews held, no overdue risk.' && !empty($re->date_done));
beezicmsCliCheck('a reviewed change cannot be implemented again', $re->implement($author) < 0 && $re->error === 'BeezicmsErrorBadTransition');

// ---- operational, reject, uri
$op = $mk('operational', 'Upgrade the PHP runtime');
$op->external_uri = 'https://git.example.invalid/mr/42';
beezicmsCliCheck('an operational change needs no purpose to be approved', $op->create($author) > 0 && $op->approve($approver) > 0);
$bad = $mk('operational', 'Bad link');
$bad->external_uri = 'javascript:alert(1)';
beezicmsCliCheck('an external link that is not http or https is refused', $bad->create($author) < 0 && $bad->error === 'BeezicmsErrorBadUri');
$rej = $mk('system', 'Drop the quarterly review');
$rej->create($author);
beezicmsCliCheck('a rejection needs a reason', $rej->withdraw($approver, '') < 0);
beezicmsCliCheck('a proposed change can be rejected', $rej->withdraw($approver, 'Not needed') > 0 && (int) $rej->status === 9);

// ---- CH2: from a nonconformity and from a management review
$nc = new BeezicmsNc($db);
$nc->source = 'internal_audit';
$nc->description = 'Risk reviews are not done on time';
$nc->severity = 'minor';
$nc->fk_user_owner = 831;
$ncid = $nc->create($user);
$fromNc = BeezicmsChange::createFrom($db, $author, 'nc', (int) $ncid);
beezicmsCliCheck('CH2: a change is created from a nonconformity and stays linked', $fromNc !== null && (int) $fromNc->fk_nc === (int) $ncid && count(BeezicmsChange::forOrigin($db, 'nc', (int) $ncid)) === 1);
beezicmsCliCheck('CH2: the change takes the owner and the purpose from the nonconformity', $fromNc !== null && (int) $fromNc->fk_user_owner === 831 && $fromNc->purpose === 'Risk reviews are not done on time');
$mr = BeezicmsRegistry::make('mreview', $db);
$mr->label = 'Annual review';
$mr->date_review = $now + 30 * $day;
$mrid = $mr->create($user);
$fromMr = BeezicmsChange::createFrom($db, $author, 'mreview', (int) $mrid, 'Add a quarterly risk review');
beezicmsCliCheck('CH2: a change is created from a management review with the given label', $fromMr !== null && $fromMr->label === 'Add a quarterly risk review' && count(BeezicmsChange::forOrigin($db, 'mreview', (int) $mrid)) === 1);
beezicmsCliCheck('an unknown origin gives no change', BeezicmsChange::createFrom($db, $author, 'nc', 99999999) === null);

// ---- CH3: export
$csv = BeezicmsChange::exportCsv($db);
beezicmsCliCheck('CH3: the change log export has a header and one row per change', strpos($csv, 'ref,change_type,label') === 0 && strpos($csv, (string) $c->ref) !== false && strpos($csv, 'Self approved change') !== false && strpos($csv, 'Two quarterly reviews held') !== false);

// ---- reminders and trail
$planned = $mk('system', 'Planned soon');
$planned->purpose = 'p';
$planned->consequences = 'c';
$planned->date_planned = $now + 5 * $day;
$planned->create($author);
$planned->approve($approver);
$found = false;
foreach ((new BeezicmsReminder($db))->collect($now) as $it) {
	if ($it['slug'] === 'change' && (int) $it['id'] === (int) $planned->id && $it['level'] === 1) {
		$found = true;
	}
}
beezicmsCliCheck('an approved change planned in 5 days is collected for a reminder', $found);
beezicmsCliCheck('change actions wrote trail rows', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND object_type = 'beezicms_change'") >= 15);
$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
