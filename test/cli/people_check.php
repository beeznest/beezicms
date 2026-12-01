<?php
declare(strict_types=1);

/**
 * \file    test/cli/people_check.php
 * \ingroup beezicms
 * \brief   Roles, competence, training and HR checks (spec 6.13, CP1, CP2) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/people_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsrole.class.php';
require_once __DIR__.'/../../class/beezicmstraining.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX.'beezicms_';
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
$reader = $stub(811, array('people' => array('read')));
$day = 86400;
$now = dol_now();

beezicmsCliBegin();

// ---- logic: competence state
beezicmsCliCheck('state: no evidence is missing', beezicmsCompetenceState(null, false, $now) === 'missing');
beezicmsCliCheck('state: evidence without expiry is present', beezicmsCompetenceState(0, true, $now) === 'present');
beezicmsCliCheck('state: expiry in 30 days is expiring', beezicmsCompetenceState($now + 30 * $day, true, $now) === 'expiring');
beezicmsCliCheck('state: expiry in 90 days is present', beezicmsCompetenceState($now + 90 * $day, true, $now) === 'present');
beezicmsCliCheck('state: past expiry is expired', beezicmsCompetenceState($now - $day, true, $now) === 'expired');

// ---- role
$role = BeezicmsRegistry::make('role', $db);
$role->label = 'Information security officer';
$role->responsibilities = 'Runs the risk process';
$role->fk_user_owner = 1;
$rid = $role->create($user);
beezicmsCliCheck('a role is created active with a ROL reference ('.$role->ref.')', $rid > 0 && (int) $role->status === 1 && strpos((string) $role->ref, 'ROL-') === 0);
$q1 = $role->addRequirement($user, 'ISO 27001 lead implementer', 'Certificate or equivalent', 3);
$q2 = $role->addRequirement($user, 'Incident handling', '', 2);
beezicmsCliCheck('two required competences are added', $q1 > 0 && $q2 > 0 && count($role->requirements()) === 2);
beezicmsCliCheck('a required level of 9 is refused', $role->addRequirement($user, 'x', '', 9) < 0 && $role->error === 'BeezicmsErrorLevelRange');
$a1 = $role->assignUser($user, 1);
beezicmsCliCheck('a user is assigned to the role', $a1 > 0 && count($role->assignments()) === 1);
beezicmsCliCheck('the same user cannot hold the role twice', $role->assignUser($user, 1) < 0 && $role->error === 'BeezicmsErrorAlreadyAssigned');
beezicmsCliCheck('a reader cannot assign', (function () use ($reader, $role) {
	$r2 = new BeezicmsRole($role->db);
	$r2->fetch((int) $role->id);
	return $r2->can($reader, 'write') === false;
})());

// ---- competence evidence and the matrix
$matrix = static function () use ($db, $rid): array {
	$out = array();
	foreach (BeezicmsRole::matrix($db, (int) $rid) as $row) {
		$out[$row['req_label']] = $row['state'];
	}
	return $out;
};
$m = $matrix();
beezicmsCliCheck('matrix: both competences are missing at first', ($m['ISO 27001 lead implementer'] ?? '') === 'missing' && ($m['Incident handling'] ?? '') === 'missing');
$ev = BeezicmsRegistry::make('competence', $db);
$ev->fk_user = 1;
$ev->fk_competence_req = $q1;
$ev->evidence_type = 'certificate';
$ev->date_obtained = $now - 300 * $day;
$ev->date_expiry = $now + 30 * $day;
$eid = $ev->create($user);
beezicmsCliCheck('an evidence is created with a CMP reference', $eid > 0 && strpos((string) $ev->ref, 'CMP-') === 0);
$m = $matrix();
beezicmsCliCheck('matrix: evidence expiring in 30 days is expiring, the other stays missing', ($m['ISO 27001 lead implementer'] ?? '') === 'expiring' && ($m['Incident handling'] ?? '') === 'missing');
$ev2 = BeezicmsRegistry::make('competence', $db);
$ev2->fk_user = 1;
$ev2->fk_competence_req = $q1;
$ev2->evidence_type = 'degree';
$ev2->date_obtained = $now - 3000 * $day;
beezicmsCliCheck('a second evidence without expiry is created', $ev2->create($user) > 0);
$m = $matrix();
beezicmsCliCheck('matrix: the best evidence wins (present)', ($m['ISO 27001 lead implementer'] ?? '') === 'present');
$bad = BeezicmsRegistry::make('competence', $db);
$bad->fk_competence_req = $q1;
$bad->evidence_type = 'degree';
beezicmsCliCheck('an evidence without a person is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorPersonRequired');
$bad->fk_user = 1;
$bad->external_person = 'Jo';
beezicmsCliCheck('an evidence with a user and an external person is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorPersonOnlyOne');
$bad->external_person = null;
$bad->date_obtained = $now;
$bad->date_expiry = $now - $day;
beezicmsCliCheck('an expiry before the date obtained is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorDatesOrder');
$ev->fetch((int) $eid);
beezicmsCliCheck('archiving the expiring evidence keeps the matrix at present', $ev->withdraw($user, 'superseded') > 0 && ($matrix()['ISO 27001 lead implementer'] ?? '') === 'present');
beezicmsCliCheck('the evidence creation wrote a trail row', $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." AND object_type = 'beezicms_competence'") >= 2);

// ---- end of assignment
beezicmsCliCheck('ending the assignment keeps the row', $role->endAssignment($user, $a1) > 0 && count($role->assignments()) === 1);
// the assignment ends "today" at noon-or-now: a matrix row only counts while date_end >= now, so force yesterday
$db->query("UPDATE ".$P."role_user SET date_end = '".$db->idate($now - 2 * $day)."' WHERE rowid = ".(int) $a1);
beezicmsCliCheck('matrix: an ended assignment no longer shows', count(BeezicmsRole::matrix($db, (int) $rid)) === 0);
$role->fetch((int) $rid);
beezicmsCliCheck('the same user can be assigned again after the end', $role->assignUser($user, 1) > 0);

// ---- training
$tr = BeezicmsRegistry::make('training', $db);
$tr->label = 'Phishing awareness';
$tr->training_type = 'awareness';
$tr->fk_user_owner = 1;
$tid = $tr->create($user);
beezicmsCliCheck('a training is created planned with a TRN reference', $tid > 0 && (int) $tr->status === 0 && strpos((string) $tr->ref, 'TRN-') === 0);
beezicmsCliCheck('marking done needs a date', $tr->runWorkflow('done', $user, array()) < 0 && $tr->error === 'BeezicmsErrorTrainingDate');
$tr->date_training = $now - $day;
$tr->effectiveness_method = 'Simulated phishing mail, click rate under 5 percent';
beezicmsCliCheck('the training is updated', $tr->update($user) > 0);
beezicmsCliCheck('marking done needs an attendee who attended', $tr->runWorkflow('done', $user, array()) < 0 && $tr->error === 'BeezicmsErrorTrainingNoAttendee');
$at1 = $tr->addAttendee($user, 1);
$at2 = $tr->addAttendee($user, 0, 'Contractor Dupont');
beezicmsCliCheck('a user and an external person are added (CP2: several people)', $at1 > 0 && $at2 > 0 && count($tr->attendees()) === 2);
beezicmsCliCheck('the same user is refused twice', $tr->addAttendee($user, 1) < 0 && $tr->error === 'BeezicmsErrorAlreadyAttendee');
beezicmsCliCheck('an attendee needs a person', $tr->addAttendee($user, 0, '') < 0 && $tr->error === 'BeezicmsErrorPersonRequired');
beezicmsCliCheck('attendance and score are recorded', $tr->setAttendance($user, $at1, true, '9/10') > 0 && (int) $tr->attendees()[0]->attended === 1 && $tr->attendees()[0]->score === '9/10');
beezicmsCliCheck('the training is marked done', $tr->runWorkflow('done', $user, array()) > 0 && (int) $tr->status === 1);
beezicmsCliCheck('the evaluation needs a result', $tr->runWorkflow('evaluate', $user, array('result' => '')) < 0 && $tr->error === 'BeezicmsErrorEvaluationRequired');
beezicmsCliCheck('the evaluation is recorded and the status moves', $tr->runWorkflow('evaluate', $user, array('result' => 'Click rate 2 percent')) > 0 && (int) $tr->status === 2 && $tr->effectiveness_result === 'Click rate 2 percent');
$chk = new BeezicmsTraining($db);
$chk->fetch((int) $tid);
beezicmsCliCheck('the result and the date are stored', $chk->effectiveness_result === 'Click rate 2 percent' && !empty($chk->date_effectiveness));
beezicmsCliCheck('an evaluated training refuses a new attendee', $chk->addAttendee($user, 0, 'Late') < 0 && $chk->error === 'BeezicmsErrorTrainingClosed');
beezicmsCliCheck('an evaluated training is frozen', $chk->isFrozen());
$tr2 = BeezicmsRegistry::make('training', $db);
$tr2->label = 'Cancelled course';
$tr2->training_type = 'external';
$tr2->fk_user_owner = 1;
$tr2->create($user);
beezicmsCliCheck('cancelling needs a reason', $tr2->runWorkflow('cancel', $user, array('reason' => '')) < 0 && $tr2->error === 'BeezicmsErrorReasonRequired');
beezicmsCliCheck('a planned training can be cancelled', $tr2->runWorkflow('cancel', $user, array('reason' => 'Provider closed')) > 0 && (int) $tr2->status === 9);
$tr3 = BeezicmsRegistry::make('training', $db);
$tr3->label = 'Bad duration';
$tr3->training_type = 'technical';
$tr3->fk_user_owner = 1;
$tr3->duration_hours = '-3';
beezicmsCliCheck('a negative duration is refused', $tr3->create($user) < 0 && $tr3->error === 'BeezicmsErrorDuration');

// ---- HR check
$hr = BeezicmsRegistry::make('hrcheck', $db);
$hr->check_type = 'confidentiality';
$hr->date_check = $now;
beezicmsCliCheck('an HR check without a person is refused', $hr->create($user) < 0 && $hr->error === 'BeezicmsErrorPersonRequired');
$hr->fk_user = 1;
$hr->result = 'signed';
beezicmsCliCheck('an HR check is created with an HRC reference', $hr->create($user) > 0 && strpos((string) $hr->ref, 'HRC-') === 0);

// ---- rights and trail
beezicmsCliCheck('a user without the people right cannot create a role', (function () use ($db, $stub) {
	$r = new BeezicmsRole($db);
	$r->label = 'Nope';
	$r->fk_user_owner = 1;
	return $r->create($stub(812, array())) < 0;
})());
beezicmsCliCheck('role, assignment and training actions wrote trail rows', $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." AND (object_type = 'beezicms_role' OR object_type = 'beezicms_role_user' OR object_type = 'beezicms_training')") >= 8);

beezicmsCliFinish();
