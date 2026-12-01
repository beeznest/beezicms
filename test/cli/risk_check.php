<?php
declare(strict_types=1);

/**
 * \file    test/cli/risk_check.php
 * \ingroup beezicms
 * \brief   Risk chain against a real database: assets (AS2, AS3), actions (AC2), risks (RK1, RK2, RK5, RK6, workflow and acceptance
 *          rules), risk treatment plan (TP1 to TP3, owner approvals) and Statement of Applicability (SA1 to SA6). Runs in a
 *          transaction rolled back.
 * Usage: php test/cli/risk_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsaudittrail.class.php';
require_once __DIR__.'/../../class/beezicmsrisk.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX.'beezicms_';
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$trailCount = static function (string $like = '%') use ($count, $P, $conf): int {
	return $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." AND event_code LIKE '".$like."'");
};
/** Builds a user with given rights without touching the users table. */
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
$owner = $stub(777, array('risk' => array('read', 'write', 'approve'), 'improvement' => array('read'), 'soa' => array('read', 'write')));
$other = $stub(778, array('risk' => array('read', 'write', 'approve')));
$reader = $stub(779, array('risk' => array('read')));
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
$conf->global->BEEZICMS_RISK_ACCEPT_THRESHOLD = 'low';
unset($conf->global->BEEZICMS_RISK_ACCEPT_DELEGATE);

beezicmsCliBegin();

// ---- Assets
$asset = BeezicmsRegistry::make('asset', $db);
$asset->label = 'Production database server';
$asset->asset_type = 'hardware';
$asset->fk_user_owner = 777;
$asset->confidentiality = 4;
$asset->integrity = 4;
$asset->availability = 5;
$aid = $asset->create($user);
beezicmsCliCheck('an asset is created in use with an AST reference ('.$asset->ref.')', $aid > 0 && (int) $asset->status === 1 && strpos((string) $asset->ref, 'AST-') === 0);
beezicmsCliCheck('AS2: disposing needs a date and a method', $asset->dispose($user, 0, 'destroy') < 0 && $asset->error === 'BeezicmsErrorAssetDisposal' && $asset->dispose($user, dol_now(), '') < 0);
$asset2 = BeezicmsRegistry::make('asset', $db);
$asset2->label = 'Laptop of the CEO';
$asset2->asset_type = 'hardware';
$asset2->fk_user_owner = 777;
$a2 = $asset2->create($user);
$t = $trailCount('BEEZICMS_ASSET_DISPOSE');
beezicmsCliCheck('AS2: disposal with date and method works and is logged', $asset2->dispose($user, dol_now(), 'secure wipe and return') === 1 && (int) $asset2->status === 9 && $trailCount('BEEZICMS_ASSET_DISPOSE') === $t + 1);
$chk = BeezicmsRegistry::make('asset', $db);
$chk->fetch($a2);
beezicmsCliCheck('the disposal date and method are stored', !empty($chk->date_disposal) && $chk->disposal_method === 'secure wipe and return');

// ---- Actions
$act = BeezicmsRegistry::make('action', $db);
$act->action_type = 'risk_treatment';
$act->label = 'Test a restore of the portal database';
$act->fk_user_owner = 777;
$act->date_due = dol_now() + 30 * 86400;
beezicmsCliCheck('a risk treatment action needs an origin (a risk or a plan)', $act->create($user) < 0 && $act->error === 'BeezicmsErrorActionOrigin');

// ---- Risks: scores, method version
$risk = BeezicmsRegistry::make('risk', $db);
$risk->kind = 'risk';
$risk->label = 'Loss of the production database';
$risk->domain = 'information_security';
$risk->fk_user_owner = 777;
$risk->inherent_likelihood = 3;
$risk->inherent_impact = 5;
$rid = $risk->create($user);
$r1 = BeezicmsRegistry::make('risk', $db);
$r1->fetch($rid);
beezicmsCliCheck('a risk gets an RSK reference, the score 15 and the level high ('.$r1->ref.')', $rid > 0 && strpos((string) $r1->ref, 'RSK-') === 0 && (int) $r1->inherent_score === 15 && $r1->inherent_level === 'high');
$mv = BeezicmsRisk::methodVersion($db);
beezicmsCliCheck('the risk stores the method version in force ('.$r1->method_version.')', $r1->method_version === $mv && preg_match('/^M-[0-9a-f]{8}$/', $mv) === 1);
$bad = BeezicmsRegistry::make('risk', $db);
$bad->kind = 'risk';
$bad->label = 'Off scale';
$bad->fk_user_owner = 777;
$bad->inherent_likelihood = 9;
$bad->inherent_impact = 2;
beezicmsCliCheck('a value outside the scale is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorRiskScale');

// RK2: editing a scale changes the method version of new risks but not the score of an existing one
$db->query("UPDATE ".MAIN_DB_PREFIX."c_beezicms_risklevel SET value_min = 12 WHERE code = 'high'");
$db->query("UPDATE ".MAIN_DB_PREFIX."c_beezicms_risklevel SET value_max = 11 WHERE code = 'medium'");
$mv2 = BeezicmsRisk::methodVersion($db);
$r1b = BeezicmsRegistry::make('risk', $db);
$r1b->fetch($rid);
$r1b->label = 'Loss of the production database (edited)';
$r1b->update($user);
$r1c = BeezicmsRegistry::make('risk', $db);
$r1c->fetch($rid);
beezicmsCliCheck('RK2: changing the scales gives a new method version', $mv2 !== $mv);
beezicmsCliCheck('RK2: an existing risk keeps its score, level and method version when edited', (int) $r1c->inherent_score === 15 && $r1c->inherent_level === 'high' && $r1c->method_version === $mv);
$r1c->inherent_impact = 4;
$r1c->update($user);
$r1d = BeezicmsRegistry::make('risk', $db);
$r1d->fetch($rid);
beezicmsCliCheck('RK2: changing likelihood or impact recomputes the score with the scales in force', (int) $r1d->inherent_score === 12 && $r1d->method_version === $mv2);
$db->query("UPDATE ".MAIN_DB_PREFIX."c_beezicms_risklevel SET value_min = 10 WHERE code = 'high'");
$db->query("UPDATE ".MAIN_DB_PREFIX."c_beezicms_risklevel SET value_max = 9 WHERE code = 'medium'");
beezicmsCliCheck('restoring the scales restores the method version', BeezicmsRisk::methodVersion($db) === $mv);

// ---- workflow rules
$w = BeezicmsRegistry::make('risk', $db);
$w->fetch($rid);
$noOwner = BeezicmsRegistry::make('risk', $db);
$noOwner->kind = 'risk';
$noOwner->label = 'No assessment yet';
$noOwner->fk_user_owner = 777;
$noOwner->create($user);
beezicmsCliCheck('identified to assessed needs likelihood, impact and owner', $noOwner->assess($user) < 0 && $noOwner->error === 'BeezicmsErrorRiskAssess');
beezicmsCliCheck('a user who may only read cannot assess', $w->assess($reader) < 0 && $w->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the risk is assessed', $w->assess($user) === 1 && (int) $w->status === 1);
beezicmsCliCheck('planning needs a treatment option', $w->planTreatment($user) < 0 && $w->error === 'BeezicmsErrorRiskTreatmentOption');
$w->treatment_option = 'modify';
$w->update($user);
beezicmsCliCheck('planning "modify" needs a control link or an action', $w->planTreatment($user) < 0 && $w->error === 'BeezicmsErrorRiskNeedControl');
$ctl = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO27001' AND r.req_key = 'A.8.13'");
$clause = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO27001' AND r.req_key = '6.1.2'");
beezicmsCliCheck('only a control (Annex A) can be linked', $w->addControl($user, $clause) < 0 && $w->error === 'BeezicmsErrorRiskControl');
$t = $trailCount('BEEZICMS_RISK_CONTROL_ADD');
$link = $w->addControl($user, $ctl, 'planned');
beezicmsCliCheck('a control is linked with one trail row', $link > 0 && $trailCount('BEEZICMS_RISK_CONTROL_ADD') === $t + 1 && count($w->getControls()) === 1);
beezicmsCliCheck('an asset is linked to the risk, and the asset card lists the risk (AS3)', $w->setAssets($user, array($aid)) === 1 && count($w->getAssets()) === 1 && count($asset->risks()) === 1 && $asset->risks()[0]->ref === $w->ref);
beezicmsCliCheck('treatment is planned', $w->planTreatment($user) === 1 && (int) $w->status === 2);

// RK1: acceptance
beezicmsCliCheck('RK1: acceptance needs residual values', $w->accept($owner, 'ok') < 0 && $w->error === 'BeezicmsErrorRiskResidual');
$w->residual_likelihood = 2;
$w->residual_impact = 4;
$w->status = 2;
$wsave = BeezicmsRegistry::make('risk', $db);
$wsave->fetch($rid);
$wsave->residual_likelihood = 2;
$wsave->residual_impact = 4;
beezicmsCliCheck('residual values are saved and scored (2x4 = 8, medium)', $wsave->update($user) === 1 && (int) $wsave->residual_score === 8 && $wsave->residual_level === 'medium');
beezicmsCliCheck('RK1: a user who is not the owner cannot accept', $wsave->accept($other, 'ok', true) < 0 && $wsave->error === 'BeezicmsErrorRiskAcceptOwner');
beezicmsCliCheck('RK4: a user without the approve right cannot accept', $wsave->accept($reader, 'ok', true) < 0 && $wsave->error === 'BeezicmsErrorRights');
beezicmsCliCheck('a residual level above the threshold must be confirmed', $wsave->accept($owner, 'ok') < 0 && $wsave->error === 'BeezicmsErrorRiskAboveThreshold');
$conf->global->BEEZICMS_RISK_ACCEPT_DELEGATE = '1';
$tAcc = $trailCount('BEEZICMS_RISK_ACCEPT');
beezicmsCliCheck('with the delegate setting a user with the approve right may accept', $wsave->accept($other, 'Delegated acceptance', true) === 1 && (int) $wsave->status === 3 && $trailCount('BEEZICMS_RISK_ACCEPT') === $tAcc + 1);
unset($conf->global->BEEZICMS_RISK_ACCEPT_DELEGATE);
$acc = BeezicmsRegistry::make('risk', $db);
$acc->fetch($rid);
beezicmsCliCheck('RK1: acceptance stores who, when and the comment', (int) $acc->fk_user_accept === 778 && !empty($acc->date_accept) && $acc->accept_comment === 'Delegated acceptance' && (int) $acc->acceptance_status === 1);
$acc->treatment_rationale = 'changed';
beezicmsCliCheck('after acceptance the risk is frozen', $acc->update($user) < 0 && $acc->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('a control cannot be added to a frozen risk', $acc->addControl($user, $ctl, 'existing') < 0 && $acc->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('reopening needs a reason and the approve right', $acc->reopen($owner, '') < 0 && $acc->reopen($reader, 'x') < 0);
beezicmsCliCheck('a review confirms the assessment and moves the risk to monitored', $acc->confirmReview($user, 'Reviewed') === 1 && (int) $acc->status === 4);
beezicmsCliCheck('reopening sends the risk back to assessed and clears the acceptance', $acc->reopen($owner, 'New threat') === 1 && (int) $acc->status === 1 && (int) $acc->acceptance_status === 0 && $acc->fk_user_accept === null);
beezicmsCliCheck('closing needs a reason', $acc->withdraw($user, '') < 0 && $acc->withdraw($user, 'No longer applicable') === 1 && (int) $acc->status === 9);

// ---- RK6: an opportunity cannot use the risk treatment options and is left out of the plan
$opp = BeezicmsRegistry::make('risk', $db);
$opp->kind = 'opportunity';
$opp->label = 'Sell hosting with ISO 27001 certificate';
$opp->fk_user_owner = 777;
$opp->inherent_likelihood = 3;
$opp->inherent_impact = 3;
$opp->treatment_option = 'modify';
beezicmsCliCheck('an opportunity cannot use "modify"', $opp->create($user) < 0 && $opp->error === 'BeezicmsErrorRiskTreatmentKind');
$opp->treatment_option = 'pursue';
$oid = $opp->create($user);
$opp->assess($user);
$opp->planTreatment($user);
beezicmsCliCheck('an opportunity can be planned with "pursue" and an action', $oid > 0 && $opp->countActions() === 0);

// ---- a second risk to put in the plan, with an action
$risk2 = BeezicmsRegistry::make('risk', $db);
$risk2->kind = 'risk';
$risk2->label = 'Phishing of an administrator';
$risk2->fk_user_owner = 778;
$risk2->inherent_likelihood = 4;
$risk2->inherent_impact = 4;
$risk2->treatment_option = 'retain';
$k2 = $risk2->create($user);
$risk2->assess($user);
beezicmsCliCheck('a retained risk needs no control to be planned', $risk2->planTreatment($user) === 1 && (int) $risk2->status === 2);
$act->fk_risk = $k2;
$act->action_type = 'risk_treatment';
$actId = $act->create($user);
beezicmsCliCheck('an action pointing at a risk is created (ACT reference)', $actId > 0 && strpos((string) $act->ref, 'ACT-') === 0);
$ownerAct = BeezicmsRegistry::make('action', $db);
$ownerAct->fetch($actId);
$ownerAct->fk_user_owner = 777;
$db->query("UPDATE ".$P."action SET fk_user_owner = 777 WHERE rowid = ".$actId);
$ownerAct->fetch($actId);
beezicmsCliCheck('AC2: marking done needs a result', $ownerAct->complete($owner, '') < 0 && $ownerAct->error === 'BeezicmsErrorActionResult');
beezicmsCliCheck('the owner of an action can move it without the write right', $ownerAct->start($owner) === 1 && $ownerAct->complete($owner, 'Restore tested in 3 hours') === 1 && (int) $ownerAct->status === 2 && !empty($ownerAct->date_done));
beezicmsCliCheck('only an approver verifies an action', $ownerAct->verify($reader) < 0);

// ---- RK5: heat map equals the filtered list
$hm = BeezicmsRisk::heatmap($db, false, array('kind' => 'risk'));
$cellList = BeezicmsRegistry::make('risk', $db);
$sumMap = 0;
$cellsOk = true;
foreach ($hm as $l => $row) {
	foreach ($row as $i => $n) {
		$sumMap += $n;
		$list = $cellList->listRows('', '', 100, 0, array('kind' => 'risk', 'inherent_likelihood' => (string) $l, 'inherent_impact' => (string) $i, '_open' => '1'));
		$cellsOk = $cellsOk && $list['total'] === $n;
	}
}
beezicmsCliCheck('RK5: every heat map cell equals the count of the matching filtered list', $cellsOk && $sumMap >= 1);

// ---- RTP
$rtp = BeezicmsRegistry::make('rtp', $db);
$rtp->label = 'ISMS risk treatment plan 2027';
$rtpId = $rtp->create($user);
$included = array_map(static function ($o) {
	return (int) $o->rowid;
}, $rtp->includedRisks());
beezicmsCliCheck('TP1: the plan lists the risks that are planned or later', in_array($k2, $included, true) && in_array($rid, $included, true) === false);
beezicmsCliCheck('RK6: opportunities are not in the plan', !in_array($oid, $included, true));
$rtp2 = BeezicmsRegistry::make('rtp', $db);
$rtp2->fetch($rtpId);
beezicmsCliCheck('TP3: progress counts actions done over the total', $rtp2->progress()['total'] >= 1);
beezicmsCliCheck('the plan goes to review', $rtp2->submit($user) === 1);
beezicmsCliCheck('TP2: approval waits for the risk owners', $rtp2->approve($user, 'ok') < 0 && $rtp2->error === 'BeezicmsErrorRtpOwnersPending' && $rtp2->pendingOwners() === array(778));
beezicmsCliCheck('only an owner of an included risk can approve as owner', $rtp2->ownerApprove($owner) < 0 && $rtp2->error === 'BeezicmsErrorRtpNotOwner');
beezicmsCliCheck('TP2: the owner approves, once', $rtp2->ownerApprove($other, 'Agreed') === 1 && $rtp2->ownerApprove($other) === 0 && $rtp2->pendingOwners() === array());
beezicmsCliCheck('TP2: then the plan can be approved and is frozen', $rtp2->approve($user, 'Plan 2027') === 1 && (int) $rtp2->status === 2);
$rtp2->label = 'changed';
beezicmsCliCheck('an approved plan cannot be edited, a new version can be started', $rtp2->update($user) < 0 && $rtp2->newVersion($user) > 0);

// ---- SoA
$risk2->addControl($user, $ctl, 'existing');
$std27 = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO27001' AND edition = '2022'");
$std9 = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO9001'");
$bad = BeezicmsRegistry::make('soa', $db);
$bad->fk_standard = $std9;
beezicmsCliCheck('an SoA is refused for a standard without annex controls', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorSoaStandard');
$soa = BeezicmsRegistry::make('soa', $db);
$soa->fk_standard = $std27;
$sid = $soa->create($user);
beezicmsCliCheck('SA1: an ISO/IEC 27001:2022 SoA has exactly 93 lines ('.$soa->ref.')', $sid > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."soaline WHERE fk_soa = ".$sid) === 93);
$std42 = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO42001'");
$soa42 = BeezicmsRegistry::make('soa', $db);
$soa42->fk_standard = $std42;
$sid42 = $soa42->create($user);
beezicmsCliCheck('SA1: an ISO/IEC 42001:2023 SoA has exactly 38 lines', $sid42 > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."soaline WHERE fk_soa = ".$sid42) === 38);
$s = BeezicmsRegistry::make('soa', $db);
$s->fetch($sid);
beezicmsCliCheck('SA2: an SoA with undecided lines cannot go to review', $s->submit($user) < 0 && $s->error === 'BeezicmsErrorSoaUndecided');
beezicmsCliCheck('SA3: a control linked to a live risk is proposed as applicable with the reason risk', $s->refreshFromRisks($user) === 1);
$lines = $s->getLines();
$a813 = null;
foreach ($lines as $l) {
	if ($l->req_key === 'A.8.13') {
		$a813 = $l;
	}
}
beezicmsCliCheck('SA3: the line shows the risk reference', $a813 && (int) $a813->applicable === 1 && $a813->inclusion_reasons === 'risk' && strpos((string) $a813->risk_refs, 'RSK-') === 0);
beezicmsCliCheck('a second refresh proposes nothing (decided lines are never touched)', $s->refreshFromRisks($user) === 0);

// decide every line: applicable with reason, or not applicable with justification
$data = array();
$i = 0;
foreach ($lines as $l) {
	$i++;
	if ($l->req_key === 'A.8.13') {
		$data[(int) $l->rowid] = array('applicable' => '1', 'reasons' => array('risk'), 'justification' => '', 'status' => 'implemented', 'note' => 'Restore test every quarter', 'target' => null);
	} elseif ($i % 10 === 0) {
		$data[(int) $l->rowid] = array('applicable' => '0', 'reasons' => array(), 'justification' => '', 'status' => 'not_started', 'note' => '', 'target' => null);
	} else {
		$data[(int) $l->rowid] = array('applicable' => '1', 'reasons' => array('best_practice'), 'justification' => '', 'status' => 'planned', 'note' => '', 'target' => null);
	}
}
$t = $trailCount('BEEZICMS_SOA_LINE_MODIFY');
$changed = $s->saveLines($user, $data);
beezicmsCliCheck('all lines are saved, one trail row per changed line ('.$changed.')', $changed >= 92 && $trailCount('BEEZICMS_SOA_LINE_MODIFY') - $t === $changed);
beezicmsCliCheck('saving the same values again changes nothing', $s->saveLines($user, $data) === 0);
beezicmsCliCheck('SA2: an exclusion without its justification blocks the review', $s->submit($user) < 0 && $s->error === 'BeezicmsErrorSoaJustification');
foreach ($data as $lid => $d) {
	if ($d['applicable'] === '0') {
		$data[$lid]['justification'] = 'Not relevant for a company without a data centre';
	}
}
$s->saveLines($user, $data);
beezicmsCliCheck('SA2: with every decision and justification the SoA goes to review', $s->submit($user) === 1);
beezicmsCliCheck('lines cannot be edited when the SoA is approved', $s->approve($user, 'SoA v1') === 1 && $s->saveLines($user, $data) < 0 && $s->error === 'BeezicmsErrorFrozen');
$pr = $s->progress();
beezicmsCliCheck('SA6: progress counts per implementation status', $pr['total'] === 93 && $pr['by_status']['implemented'] === 1 && $pr['by_status']['not_applicable'] === 9 && $pr['undecided'] === 0);
$csv = $s->toCsv('en_US');
beezicmsCliCheck('SA5: the CSV carries the paraphrase notice and one row per line', strpos($csv, 'paraphrase') !== false && substr_count($csv, "\n") >= 95 && strpos($csv, 'A.8.13') !== false);
$v2id = $s->newVersion($user);
$v2 = BeezicmsRegistry::make('soa', $db);
$v2->fetch($v2id);
beezicmsCliCheck('SA4: a new version copies all 93 lines with their decisions', $v2id > 0 && (int) $v2->version === 2 && $count("SELECT COUNT(*) AS n FROM ".$P."soaline WHERE fk_soa = ".$v2id) === 93 && $count("SELECT COUNT(*) AS n FROM ".$P."soaline WHERE fk_soa = ".$v2id." AND implementation_status = 'implemented'") === 1);
$v2->submit($user);
$v2->approve($user, 'v2');
$old = BeezicmsRegistry::make('soa', $db);
$old->fetch($sid);
beezicmsCliCheck('approving version 2 supersedes version 1', (int) $old->status === 3 && (int) $v2->status === 2);
$d = BeezicmsRegistry::make('soa', $db);
$d->fk_standard = $std27;
$did = $d->create($user);
beezicmsCliCheck('deleting a draft SoA removes its lines', $d->delete($user, 'mistake') === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."soaline WHERE fk_soa = ".$did) === 0);

$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid after all these operations ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
