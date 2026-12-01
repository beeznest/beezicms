<?php
declare(strict_types=1);

/**
 * \file    test/cli/supplier_check.php
 * \ingroup beezicms
 * \brief   Supplier evaluation (spec 6.14, SU1 to SU3) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/supplier_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmssupplier.class.php';
require_once __DIR__.'/../../class/beezicmsreminder.class.php';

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

// pure rule
beezicmsCliCheck('score: the average of 4, 5 and 3 is 4', beezicmsSupplierScore(array('a' => 4, 'b' => 5, 'c' => 3)) === 4.0);
beezicmsCliCheck('score: a value of 6 gives no score', beezicmsSupplierScore(array('a' => 6)) === null);
beezicmsCliCheck('score: nothing gives no score', beezicmsSupplierScore(array()) === null);

beezicmsCliBegin();
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
$db->query("INSERT INTO ".$P."societe (nom, entity, fournisseur, client, datec) VALUES ('SUP-test Hosting Ltd', ".(int) $conf->entity.", 1, 0, '".$db->idate($now)."')");
$socOk = (int) $db->last_insert_id($P.'societe');
$db->query("INSERT INTO ".$P."societe (nom, entity, fournisseur, client, datec) VALUES ('SUP-test Customer', ".(int) $conf->entity.", 0, 1, '".$db->idate($now)."')");
$socNo = (int) $db->last_insert_id($P.'societe');

$mk = static function (int $soc, string $service) use ($db, $now): BeezicmsSupplier {
	$s = new BeezicmsSupplier($db);
	$s->fk_soc = $soc;
	$s->service_description = $service;
	$s->criticality = 'high';
	$s->date_evaluation = $now;
	$s->fk_user_evaluator = 1;
	return $s;
};

$bad = $mk($socNo, 'Email');
beezicmsCliCheck('SU1: a third party that is not a supplier is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorNotSupplier');
$bad = $mk(99999999, 'Email');
beezicmsCliCheck('SU1: an unknown third party is refused', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorNotFound');

$s = $mk($socOk, 'Cloud hosting of the portal');
$s->is_cloud_service = 1;
$s->result = 'approved_conditions';
$s->date_cert_expiry = $now + 10 * $day;
$sid = $s->create($user);
beezicmsCliCheck('an evaluation is created in draft with a SUP reference and version 1', $sid > 0 && (int) $s->status === 0 && strpos((string) $s->ref, 'SUP-') === 0 && (int) $s->version === 1);
$chk = new BeezicmsSupplier($db);
$chk->fetch((int) $sid);
beezicmsCliCheck('SU1: the third party name is copied', $chk->supplier_name === 'SUP-test Hosting Ltd');
beezicmsCliCheck('SU3: no exit plan is recorded yet', (int) $chk->exit_plan_recorded === 0);

beezicmsCliCheck('a score of 9 is refused', $s->setScores($user, array('security' => 9)) < 0 && $s->error === 'BeezicmsErrorScoreRange');
beezicmsCliCheck('an unknown criterion is refused', $s->setScores($user, array('nonsense' => 3)) < 0 && $s->error === 'BeezicmsErrorScoreRange');
$crit = array_keys($s->criteria());
beezicmsCliCheck('the dictionary offers at least three criteria', count($crit) >= 3);
beezicmsCliCheck('review needs every criterion scored', $s->submit($user) < 0 && $s->error === 'BeezicmsErrorScoresIncomplete');
$first = array($crit[0] => 5);
beezicmsCliCheck('one score is saved and the total is the average', $s->setScores($user, $first) > 0 && (float) $s->total_score === 5.0);
$all = array();
foreach ($crit as $i => $c) {
	$all[$c] = $i % 2 === 0 ? 5 : 3;
}
beezicmsCliCheck('all scores are saved', $s->setScores($user, $all) > 0);
$expect = beezicmsSupplierScore($all);
$chk->fetch((int) $sid);
beezicmsCliCheck('the stored total equals the average of the scores', $expect !== null && abs((float) $chk->total_score - $expect) < 0.001 && $chk->scores() === $all);
beezicmsCliCheck('a cloud service without exit plan cannot be reviewed', $s->submit($user) < 0 && $s->error === 'BeezicmsErrorSupplierCloud');
$s->shared_responsibility = 'Provider: hardware and hypervisor. We: guest OS and data.';
$s->exit_plan = 'Daily export to our storage, restore on another provider within 3 days.';
beezicmsCliCheck('the cloud fields are saved', $s->update($user) > 0);
beezicmsCliCheck('an approval with conditions needs the conditions', $s->submit($user) < 0 && $s->error === 'BeezicmsErrorSupplierConditions');
$s->conditions = 'Renew the ISO 27001 certificate before it expires.';
$s->update($user);
$chk->fetch((int) $sid);
beezicmsCliCheck('SU3: the exit plan is now recorded', (int) $chk->exit_plan_recorded === 1);
beezicmsCliCheck('the evaluation is sent for review', $s->submit($user) > 0 && (int) $s->status === 1);
beezicmsCliCheck('the scores of an evaluation in review cannot change', $s->setScores($user, array($crit[0] => 1)) < 0 && $s->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('the evaluation is approved and frozen', $s->approve($user) > 0 && (int) $s->status === 2 && $s->isFrozen());

// SU2: certificate expiry reminder
$items = (new BeezicmsReminder($db))->collect($now);
$found = false;
foreach ($items as $it) {
	if ($it['slug'] === 'supplier' && (int) $it['id'] === (int) $sid && $it['kind'] === 'supplier' && $it['level'] === 1) {
		$found = true;
	}
}
beezicmsCliCheck('SU2: a certificate expiring in 10 days is collected for a reminder', $found);

// versions and supersede
$v2id = $s->newVersion($user);
beezicmsCliCheck('a new version is created in draft', $v2id > 0);
$v2 = new BeezicmsSupplier($db);
$v2->fetch((int) $v2id);
beezicmsCliCheck('the new version is 2 and keeps the scores and the copied name', (int) $v2->version === 2 && (int) $v2->status === 0 && $v2->scores() === $all && $v2->supplier_name === 'SUP-test Hosting Ltd');
$other = $mk($socOk, 'Email security gateway');
$other->result = 'approved';
$oid = $other->create($user);
$other->setScores($user, $all);
$other->submit($user);
$other->approve($user);
beezicmsCliCheck('a second service of the same supplier is approved too', $oid > 0 && (int) $other->status === 2);
$v2->submit($user);
beezicmsCliCheck('the new version is approved', $v2->approve($user) > 0 && (int) $v2->status === 2);
$s1 = new BeezicmsSupplier($db);
$s1->fetch((int) $sid);
$o1 = new BeezicmsSupplier($db);
$o1->fetch((int) $oid);
beezicmsCliCheck('approving the new version supersedes the old evaluation of the same service only', (int) $s1->status === 3 && (int) $o1->status === 2);

// tab and deletion of the third party
beezicmsCliCheck('the third party tab lists the evaluations', count(BeezicmsSupplier::forThirdparty($db, $socOk)) === 3);
$db->query("DELETE FROM ".$P."societe WHERE rowid = ".$socOk);
$gone = new BeezicmsSupplier($db);
$gone->fetch((int) $v2id);
beezicmsCliCheck('SU1: after the third party is deleted the evaluation keeps the name readable', $gone->supplier_name === 'SUP-test Hosting Ltd');
beezicmsCliCheck('the evaluation wrote trail rows (create, scores, submit, approve, supersede)', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND object_type = 'beezicms_supplier'") >= 10);
beezicmsCliFinish();
