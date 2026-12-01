<?php
declare(strict_types=1);

/**
 * \file    test/cli/improve_check.php
 * \ingroup beezicms
 * \brief   Objectives (OB1 to OB3), audit programme, audits and findings (IA2 to IA5), nonconformities (NC1, NC2, NC3) and management
 *          review (MR1 to MR5) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/improve_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsaudittrail.class.php';
require_once __DIR__.'/../../class/beezicmsnc.class.php';
require_once __DIR__.'/../../class/beezicmsmreviewassembler.class.php';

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
$writer = $stub(801, array('objective' => array('read', 'write'), 'improvement' => array('read', 'write'), 'audit' => array('read', 'write')));
$approver = $stub(802, array('objective' => array('read', 'write', 'approve'), 'improvement' => array('read', 'write', 'approve')));
$day = 86400;
$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';

beezicmsCliBegin();

// ================= Objectives
$obj = BeezicmsRegistry::make('objective', $db);
$obj->label = 'Restore any client portal within 8 hours';
$obj->fk_user_owner = 801;
$oid = $obj->create($user);
beezicmsCliCheck('an objective is created in draft with an OBJ reference ('.$obj->ref.')', $oid > 0 && (int) $obj->status === 0 && strpos((string) $obj->ref, 'OBJ-') === 0);
beezicmsCliCheck('an objective cannot be activated without an indicator and a target', $obj->runWorkflow('activate', $user, array()) < 0 && $obj->error === 'BeezicmsErrorObjectiveIndicator');
$obj->indicator_label = 'Measured restore time in the quarterly test';
$obj->unit = 'hours';
$obj->target_value = '8';
$obj->threshold_amber = '12';
$obj->direction = 'down';
$obj->frequency_months = 3;
$obj->update($user);
$o = BeezicmsRegistry::make('objective', $db);
$o->fetch($oid);
beezicmsCliCheck('measurements are refused while the objective is a draft', $o->addMeasurement($user, $today, 7) < 0 && $o->error === 'BeezicmsErrorObjectiveNotActive');
beezicmsCliCheck('the objective is activated', $o->runWorkflow('activate', $user, array()) === 1 && (int) $o->status === 1);
beezicmsCliCheck('OB1: a value that is not a number is refused', $o->addMeasurement($user, $today, 'abc') < 0 && $o->error === 'BeezicmsErrorMeasureValue');
$m1 = $o->addMeasurement($user, $today - 200 * $day, '7,5', 'first test');
$m2 = $o->addMeasurement($user, $today - 100 * $day, 10);
$m3 = $o->addMeasurement($user, $today, 14);
$ms = $o->measurements();
beezicmsCliCheck('OB1: the status is computed (down: 7.5 green, 10 amber, 14 red; comma accepted)', $m1 > 0 && count($ms) === 3 && $ms[0]->rag === 'green' && abs((float) $ms[0]->value - 7.5) < 0.001 && $ms[1]->rag === 'amber' && $ms[2]->rag === 'red' && $o->latestRag() === 'red');
beezicmsCliCheck('OB1: the chart is drawn without any external library', strpos($o->chartSvg(), '<svg') === 0 && strpos($o->chartSvg(), 'http') === false);
$o->fetch($oid);
beezicmsCliCheck('OB2: the next expected measurement is the last date plus the frequency', !empty($o->date_next_measure) && abs((int) $o->date_next_measure - beezicmsNextReview($today, 3)) < $day * 2 && !$o->isMeasureOverdue());
$o->addMeasurement($user, $today - 150 * $day, 9);
$db->query("UPDATE ".$P."objective SET date_next_measure = '".$db->idate($today - 5 * $day)."' WHERE rowid = ".$oid);
$o->fetch($oid);
beezicmsCliCheck('OB2: a missing measurement after the expected date is overdue', $o->isMeasureOverdue());
$mm = new BeezicmsMeasurement($db);
$mm->fetch($m3);
$mm->value = 6;
beezicmsCliCheck('a recent measurement can be edited, and the status follows', $mm->update($writer) === 1 && $mm->rag === 'green');
$db->query("UPDATE ".$P."measurement SET date_creation = '".$db->idate($today - 10 * $day)."' WHERE rowid = ".$m3);
$mm->fetch($m3);
$mm->value = 13;
beezicmsCliCheck('a measurement older than the edit window cannot be edited by a writer', $mm->update($writer) < 0 && $mm->error === 'BeezicmsErrorMeasureLocked');
$t = $trailCount('BEEZICMS_MEASUREMENT_MODIFY');
beezicmsCliCheck('the approve right can edit it, and the edit is logged', $mm->update($approver) === 1 && $trailCount('BEEZICMS_MEASUREMENT_MODIFY') === $t + 1);
$ach = BeezicmsRegistry::make('objective', $db);
$ach->fetch($oid);
beezicmsCliCheck('an objective is marked achieved or not achieved', $ach->runWorkflow('achieved', $user, array()) === 1 && (int) $ach->status === 2);

// ================= Audit programme and audits
$prog = BeezicmsRegistry::make('auditprog', $db);
$prog->label = 'Internal audit programme 2027';
$prog->period_start = $today;
$prog->period_end = $today + 300 * $day;
$pid = $prog->create($user);
$bad = BeezicmsRegistry::make('auditprog', $db);
$bad->label = 'Backwards';
$bad->period_start = $today;
$bad->period_end = $today - $day;
beezicmsCliCheck('a programme cannot end before it starts', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorPeriod');
beezicmsCliCheck('the programme is approved directly from draft, then frozen', $prog->approve($user, 'ok') === 1 && (int) $prog->status === 1 && $prog->isFrozen());

$aud = BeezicmsRegistry::make('audit', $db);
$aud->fk_auditprog = $pid;
$aud->label = 'Audit of the ISMS, clauses 4 to 10';
$aud->scope = 'Processes of hosting and support';
$aud->date_planned_start = $today + 10 * $day;
$aud->date_planned_end = $today + 12 * $day;
$aud->fk_user_lead = 801;
$aid = $aud->create($user);
beezicmsCliCheck('an audit is created planned with an AUD reference ('.$aud->ref.')', $aid > 0 && (int) $aud->status === 0 && strpos((string) $aud->ref, 'AUD-') === 0);
$a = BeezicmsRegistry::make('audit', $db);
$a->fetch($aid);
beezicmsCliCheck('IA2: an audit cannot start without criteria and the independence statement', $a->start($user) < 0 && $a->error === 'BeezicmsErrorAuditStart');
$a->criteria = 'ISO/IEC 27001:2022 clauses 4 to 10 and the ISMS procedures';
$a->independence_statement = 'The auditor does not own any audited process';
$a->update($user);
beezicmsCliCheck('no warning when the lead auditor owns nothing', (int) $a->independence_warning === 0);
$proc = BeezicmsRegistry::make('process', $db);
$proc->label = 'Hosting operations';
$proc->fk_user_owner = 801;
$proc->create($user);
$a->update($user);
$a->fetch($aid);
beezicmsCliCheck('IA2: the warning is on when the lead auditor owns a process', (int) $a->independence_warning === 1);
beezicmsCliCheck('IA2: starting then needs a confirmation', $a->start($user) < 0 && $a->error === 'BeezicmsErrorAuditIndependence');
beezicmsCliCheck('IA2: with the confirmation the audit starts, and the confirmation is in the trail', $a->start($user, true) === 1 && (int) $a->status === 2 && $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE event_code = 'BEEZICMS_AUDIT_START' AND diff_json LIKE '%independence_warning_confirmed%'") === 1);

// findings and the nonconformity they raise (IA3)
$f1 = $a->addFinding($user, 'nc_major', 'Backups are not tested every quarter as the procedure says');
$f2 = $a->addFinding($user, 'observation', 'The visitor register is on paper');
$ff = new BeezicmsFinding($db);
$ff->fetch($f1);
beezicmsCliCheck('IA3: a nonconformity finding raises a nonconformity, open, source internal audit', $f1 > 0 && (int) $ff->fk_nc > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."nc WHERE rowid = ".(int) $ff->fk_nc." AND source = 'internal_audit' AND status = 0 AND severity = 'major' AND fk_finding = ".$f1) === 1);
$fo = new BeezicmsFinding($db);
$fo->fetch($f2);
beezicmsCliCheck('an observation raises no nonconformity', $f2 > 0 && empty($fo->fk_nc));
$noRight = $stub(803, array('audit' => array('read', 'write'), 'improvement' => array('read')));
$f3 = $a->addFinding($noRight, 'nc_minor', 'Missing signature on a record');
beezicmsCliCheck('a user who cannot create nonconformities cannot record a nonconformity finding (nothing is left half done)', $f3 < 0 && $count("SELECT COUNT(*) AS n FROM ".$P."finding WHERE statement = 'Missing signature on a record'") === 0);
beezicmsCliCheck('the audit cannot be reported without a conclusion', $a->report($user) < 0 && $a->error === 'BeezicmsErrorAuditConclusion');
$a->conclusion = 'The ISMS is mostly conform; one major nonconformity on backups.';
$a->update($user);
beezicmsCliCheck('IA4: reporting freezes the audit', $a->report($user) === 1 && (int) $a->status === 3 && $a->isFrozen());
$a->conclusion = 'changed';
beezicmsCliCheck('IA4: a reported audit cannot be edited', $a->update($user) < 0 && $a->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('findings cannot be added once the audit is reported', $a->addFinding($user, 'ofi', 'Late idea') < 0 && $a->error === 'BeezicmsErrorFindingAuditStatus');
beezicmsCliCheck('IA5: the audit cannot be closed while findings are open', $a->close($user) < 0 && $a->error === 'BeezicmsErrorAuditFindingsOpen');

// ================= Nonconformity workflow (NC1, NC2)
$nc = new BeezicmsNc($db);
$nc->fetch((int) $ff->fk_nc);
beezicmsCliCheck('the nonconformity raised by the finding is owned by the lead auditor', (int) $nc->fk_user_owner === 801 && strpos((string) $nc->ref, 'NC-') === 0);
beezicmsCliCheck('containment needs the correction text', $nc->runWorkflow('correct', $user, array()) < 0 && $nc->error === 'BeezicmsErrorNcCorrection');
$nc->correction = 'Restore test run on the same day';
$nc->update($user);
beezicmsCliCheck('the correction is recorded with its date', $nc->runWorkflow('correct', $user, array()) === 1 && (int) $nc->status === 1 && !empty($nc->date_correction));
beezicmsCliCheck('the cause analysis needs the root cause', $nc->runWorkflow('analyse', $user, array()) < 0 && $nc->error === 'BeezicmsErrorNcRootCause');
$nc->root_cause = 'The quarterly test was not in anybody\'s calendar';
$nc->root_cause_method = 'five_whys';
$nc->effectiveness_criteria = 'Four quarterly tests in a row';
$nc->update($user);
beezicmsCliCheck('the cause is analysed', $nc->runWorkflow('analyse', $user, array()) === 1 && (int) $nc->status === 2);
beezicmsCliCheck('planning needs at least one corrective action', $nc->runWorkflow('plan', $user, array()) < 0 && $nc->error === 'BeezicmsErrorNcNeedAction');
$actId = $nc->addCorrectiveAction($user, 'Put the quarterly restore test in the team calendar', 801, $today + 20 * $day);
beezicmsCliCheck('a corrective action is created (type corrective, linked)', $actId > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."action WHERE rowid = ".$actId." AND action_type = 'corrective' AND fk_nc = ".(int) $nc->id) === 1);
beezicmsCliCheck('action planned', $nc->runWorkflow('plan', $user, array()) === 1 && (int) $nc->status === 3);
beezicmsCliCheck('actions done is refused while a corrective action is open', $nc->runWorkflow('actionsdone', $user, array()) < 0 && $nc->error === 'BeezicmsErrorNcActionsOpen');
$act = BeezicmsRegistry::make('action', $db);
$act->fetch($actId);
$act->complete($writer, 'Calendar series created for the next four years');
beezicmsCliCheck('actions done once the corrective action is done', $nc->runWorkflow('actionsdone', $user, array()) === 1 && (int) $nc->status === 4);
beezicmsCliCheck('NC1: the effectiveness check needs the approve right', $nc->verifyEffectiveness($writer, 'effective') < 0 && $nc->error === 'BeezicmsErrorRights');
$nc->fetch((int) $ff->fk_nc);
$ncOwnerAct = $stub(801, array('improvement' => array('read', 'write', 'approve')));
beezicmsCliCheck('NC1: a result is required', $nc->verifyEffectiveness($ncOwnerAct, '') < 0 && $nc->error === 'BeezicmsErrorNcResult');
beezicmsCliCheck('NC1: the checker who owns a corrective action must confirm', $nc->verifyEffectiveness($ncOwnerAct, 'not_effective') < 0 && $nc->error === 'BeezicmsErrorNcCheckerSame');
beezicmsCliCheck('NC2: "not effective" closes it as not effective with the checker and the date', $nc->verifyEffectiveness($ncOwnerAct, 'not_effective', 'Test skipped in Q2', true) === 1 && (int) $nc->status === 6 && (int) $nc->fk_user_effectiveness === 801 && !empty($nc->date_effectiveness_check));
$fu = $nc->openFollowUp($user);
$fun = new BeezicmsNc($db);
$fun->fetch($fu);
beezicmsCliCheck('NC2: a follow-up nonconformity is opened and linked', $fu > 0 && (int) $fun->fk_nc_origin === (int) $nc->id && (int) $fun->status === 0 && $nc->openFollowUp($user) < 0);
beezicmsCliCheck('a closed nonconformity is frozen', $nc->isFrozen() && $nc->addCorrectiveAction($user, 'x', 801, $today) < 0);

// the other path: no corrective action needed
$nc2 = new BeezicmsNc($db);
$nc2->source = 'process_monitoring';
$nc2->description = 'One late answer to a client';
$nc2->fk_user_owner = 801;
$nc2->ca_needed = 0;
beezicmsCliCheck('NC: not needing a corrective action requires a justification', $nc2->create($user) < 0 && $nc2->error === 'BeezicmsErrorNcJustification');
$nc2->ca_needed_justification = 'Isolated case, corrected immediately, no recurrence risk';
$n2 = $nc2->create($user);
beezicmsCliCheck('NC: without a corrective action the analysis can go straight to actions done', $n2 > 0 && $nc2->runWorkflow('analyse', $user, array()) === 1 && $nc2->runWorkflow('actionsdone', $user, array()) === 1 && (int) $nc2->status === 4);
beezicmsCliCheck('NC1: effective closes the nonconformity as effective', $nc2->verifyEffectiveness($approver, 'effective', 'No similar case in 3 months') === 1 && (int) $nc2->status === 5 && $nc2->effectiveness_result === 'effective');
$nc3 = new BeezicmsNc($db);
$nc3->source = 'client_complaint';
$nc3->description = 'Complaint about a slow portal';
$nc3->fk_user_owner = 801;
$n3 = $nc3->create($user);
beezicmsCliCheck('cancelling a nonconformity needs a reason', $nc3->withdraw($user, '') < 0 && $nc3->withdraw($user, 'Duplicate of another complaint') === 1 && (int) $nc3->status === 9);
$bands = BeezicmsNc::ageBands($db);
$open = $count("SELECT COUNT(*) AS n FROM ".$P."nc WHERE entity = ".(int) $conf->entity." AND status IN (0, 1, 2, 3, 4)");
beezicmsCliCheck('NC3: the age bands add up to the open nonconformities', $bands['lt30'] + $bands['mid'] + $bands['gt90'] === $open && $bands['lt30'] >= 1);

// finish the audit: handle the findings (IA5)
$ffa = new BeezicmsFinding($db);
$ffa->fetch($f1);
beezicmsCliCheck('a nonconformity finding cannot be handled before it is confirmed', $ffa->markHandled($user) < 0 && $ffa->error === 'BeezicmsErrorBadTransition');
$ffb = new BeezicmsFinding($db);
$ffb->fetch($f2);
$ffb->confirm($user);
beezicmsCliCheck('an observation is handled only with a comment', $ffb->markHandled($user) < 0 && $ffb->error === 'BeezicmsErrorFindingHandledComment' && $ffb->markHandled($user, 'Digital register planned') === 1);
beezicmsCliCheck('IA5: the audit still cannot close while the first finding is open', $a->close($user) < 0 && $a->error === 'BeezicmsErrorAuditFindingsOpen');
$ffa->fetch($f1);
beezicmsCliCheck('a nonconformity finding is confirmed', $ffa->confirm($user) === 1);
beezicmsCliCheck('the finding is handled (its nonconformity is closed)', $ffa->markHandled($user) === 1 && (int) $ffa->status === 2);
beezicmsCliCheck('IA5: the audit closes when every finding is handled', $a->close($user) === 1 && (int) $a->status === 4);

// ================= Management review
$std27 = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO27001' AND edition = '2022'");
$std9 = $count("SELECT rowid AS n FROM ".$P."standard WHERE code = 'ISO9001'");
$mr = BeezicmsRegistry::make('mreview', $db);
$mr->label = 'Management review Q2 2027';
$mr->date_review = $today;
$mid = $mr->create($user);
$m = BeezicmsRegistry::make('mreview', $db);
$m->fetch($mid);
beezicmsCliCheck('a review is created planned with an MR reference and a default period ('.$m->ref.')', $mid > 0 && (int) $m->status === 0 && strpos((string) $m->ref, 'MR-') === 0 && (int) $m->period_end >= (int) $m->period_start);
$req = $m->requiredInputs();
$distinct = $count("SELECT COUNT(DISTINCT input_code) AS n FROM ".$P."mr_input_def WHERE fk_standard = ".$std27);
beezicmsCliCheck('MR1: the required inputs of the active standard come from the catalog ('.count($req).')', count($req) === $distinct && $distinct >= 9);
$noInputs = BeezicmsRegistry::make('mreview', $db);
$noInputs->fetch($mid);
beezicmsCliCheck('holding the meeting needs assembled inputs', $noInputs->markHeld($user) < 0 && $noInputs->error === 'BeezicmsErrorMrNoInputs');
$n = $m->assemble($user);
beezicmsCliCheck('MR1: assembling creates one input per required input', $n === count($req) && count($m->inputs()) === $n && (int) $m->status === 1);
$allNonEmpty = true;
$hasData = array();
foreach ($m->inputs() as $i) {
	$snap = json_decode((string) $i->snapshot_json, true);
	$allNonEmpty = $allNonEmpty && is_array($snap) && $snap !== array();
	$hasData[(string) $i->input_code] = empty($snap['no_data']);
	$allNonEmpty = $allNonEmpty && strlen((string) $i->snapshot_sha256) === 64 && hash('sha256', (string) $i->snapshot_json) === $i->snapshot_sha256;
}
beezicmsCliCheck('MR1: every snapshot is non-empty (data or an explicit "no data") and carries its SHA-256', $allNonEmpty);
beezicmsCliCheck('MR1: the sources of the built registers return data (objectives, audits, nonconformities), the others say no data', !empty($hasData['monitoring_results']) && !empty($hasData['audit_results']) && !empty($hasData['nc_trends']) && empty($hasData['incidents']) && empty($hasData['supplier_performance']));
$sample = $m->inputs()[0];
beezicmsCliCheck('a discussion is saved with one trail row, and kept when the inputs are assembled again', $m->saveDiscussion($user, (int) $sample->rowid, 'Discussed at length') === 1 && $m->assemble($user) === $n && $count("SELECT COUNT(*) AS n FROM ".$P."mrinput WHERE fk_mreview = ".$mid." AND discussion = 'Discussed at length'") === 1);
$m->fetch($mid);
// MR3: outputs
beezicmsCliCheck('MR3: an improvement output needs an owner and a due date', $m->addOutput($user, 'improvement', 'Automate the restore test') < 0 && $m->error === 'BeezicmsErrorMrOutputAction');
$out1 = $m->addOutput($user, 'improvement', 'Automate the restore test of the portals', 801, $today + 60 * $day);
$out2 = $m->addOutput($user, 'decision', 'Keep the certification target of mid 2027');
$outs = $m->outputs();
beezicmsCliCheck('MR3: the improvement became an action (type mr_output, linked to the review), the decision did not', $out1 > 0 && $out2 > 0 && count($outs) === 2 && (int) $outs[0]->fk_action > 0 && empty($outs[1]->fk_action) && $count("SELECT COUNT(*) AS n FROM ".$P."action WHERE action_type = 'mr_output' AND fk_mreview = ".$mid) === 1);
beezicmsCliCheck('MR4: approving before the meeting is refused', $m->approve($user, 'ok') < 0 && $m->error === 'BeezicmsErrorBadTransition');
beezicmsCliCheck('the meeting is held', $m->runWorkflow('held', $user, array()) === 1 && (int) $m->status === 2);
beezicmsCliCheck('MR4: approving needs the conclusion', $m->approve($user, 'ok') < 0 && $m->error === 'BeezicmsErrorMrConclusion');
$m->conclusion_suitability = 'The system remains suitable, adequate and effective.';
$m->update($user);
$mDel = $db->query("DELETE FROM ".$P."mrinput WHERE fk_mreview = ".$mid." AND input_code = '".$db->escape((string) array_key_first($req))."'");
beezicmsCliCheck('MR4: a missing required input blocks the approval', $m->approve($user, 'ok') < 0 && $m->error === 'BeezicmsErrorMrInputMissing');
$m->fetch($mid);
$m->status = 2;
$db->query("UPDATE ".$P."mreview SET status = 1 WHERE rowid = ".$mid);
$m->fetch($mid);
$m->assemble($user);
$m->runWorkflow('held', $user, array());
beezicmsCliCheck('MR4: with every input and a conclusion the review is approved and frozen', $m->approve($user, 'Minutes approved') === 1 && (int) $m->status === 3 && $m->isFrozen());
beezicmsCliCheck('an approved review cannot get a new output', $m->addOutput($user, 'decision', 'late') < 0 && $m->error === 'BeezicmsErrorFrozen');

// MR5: the outputs of this review are listed in the next one
$mr2 = BeezicmsRegistry::make('mreview', $db);
$mr2->label = 'Management review Q4 2027';
$mr2->date_review = $today + 180 * $day;
$mid2 = $mr2->create($user);
$m2 = BeezicmsRegistry::make('mreview', $db);
$m2->fetch($mid2);
beezicmsCliCheck('MR5: the default period starts the day after the previous approved review', dol_print_date((int) $m2->period_start, 'dayrfc') === dol_print_date((int) $m->date_review + $day, 'dayrfc'));
$m2->assemble($user);
$prev = null;
foreach ($m2->inputs() as $i) {
	if ((string) $i->input_code === 'prev_actions') {
		$prev = json_decode((string) $i->snapshot_json, true);
	}
}
beezicmsCliCheck('MR5: the previous review\'s output action appears in prev_actions of the next review', is_array($prev) && !empty($prev['actions']) && strpos(json_encode($prev['actions']), 'Automate the restore test') !== false);

// MR2: two standards
$m3 = BeezicmsRegistry::make('mreview', $db);
$m3->label = 'Two standards';
$m3->date_review = $today;
$m3->create($user);
$m3->setStandards($user, array($std27, $std9));
$both = $m3->requiredInputs();
$shared = $both['prev_actions'] ?? null;
$sum = $count("SELECT COUNT(DISTINCT input_code) AS n FROM ".$P."mr_input_def WHERE fk_standard IN (".$std27.",".$std9.")");
beezicmsCliCheck('MR2: with two standards a shared input appears once and lists both standards', count($both) === $sum && $shared !== null && strpos($shared['standards'], 'ISO27001') !== false && strpos($shared['standards'], 'ISO9001') !== false);
$self = BeezicmsMreviewAssembler::snapshot($db, 'self_approvals', $today - 30 * $day, $today + 400 * $day, 0);
beezicmsCliCheck('the self-approvals input lists the records approved by their author (decision D5)', !empty($self['self_approvals']) && strpos(json_encode($self['self_approvals']), (string) $prog->ref) !== false);

$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid after all these operations ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
