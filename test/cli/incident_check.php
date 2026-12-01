<?php
declare(strict_types=1);

/**
 * \file    test/cli/incident_check.php
 * \ingroup beezicms
 * \brief   Incidents (spec 6.15, IN1 to IN4) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/incident_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsincident.class.php';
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
$reporter = $stub(821, array('incident' => array('report')));
$nobody = $stub(822, array());
$handler = $stub(823, array('incident' => array('read', 'write')));
$closer = $stub(824, array('incident' => array('read', 'write', 'approve'), 'improvement' => array('read', 'write')));

beezicmsCliBegin();
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';

$new = static function (string $title, string $cat = 'security_incident') use ($db, $now): BeezicmsIncident {
	$i = new BeezicmsIncident($db);
	$i->title = $title;
	$i->category = $cat;
	$i->description = 'Something happened';
	$i->date_detected = $now - 3600;
	return $i;
};

// ---- IN1: a user with only the report right can report
$i1 = $new('Lost laptop');
$i1->decision = 'incident';
$i1->severity = 5;
$i1->fk_user_owner = 1;
$id1 = $i1->create($reporter);
beezicmsCliCheck('IN1: a user with only the report right can report an incident with an INC reference ('.$i1->ref.')', $id1 > 0 && strpos((string) $i1->ref, 'INC-') === 0 && (int) $i1->status === 0);
$chk = new BeezicmsIncident($db);
$chk->fetch((int) $id1);
beezicmsCliCheck('IN1: the reporter is recorded and the assessment fields the reporter filled are dropped', (int) $chk->fk_user_report === 821 && empty($chk->decision) && empty($chk->severity) && empty($chk->fk_user_owner));
beezicmsCliCheck('IN1: the reporter cannot read the register', $chk->can($reporter, 'read') === false);
beezicmsCliCheck('IN1: a user with no incident right cannot report', $new('Nope')->create($nobody) < 0);
beezicmsCliCheck('the report wrote the first timeline entry', count($chk->timeline()) === 1);

// ---- assessment
$i = $chk;
beezicmsCliCheck('the reporter cannot assess', $i->assess($reporter) < 0 && $i->error === 'BeezicmsErrorRights');
beezicmsCliCheck('assessing needs a decision and a reason', $i->assess($handler) < 0 && $i->error === 'BeezicmsErrorIncidentDecision');
$i->decision = 'incident';
$i->decision_reason = 'Customer data on the laptop';
beezicmsCliCheck('assessing needs a severity', $i->assess($handler) < 0 && $i->error === 'BeezicmsErrorIncidentSeverity');
$i->severity = 4;
$i->notification_needed = 1;
$i->notification_deadline = $now + 5 * $day;
beezicmsCliCheck('the handler saves the assessment fields', $i->update($handler) > 0);
beezicmsCliCheck('the incident is assessed', $i->assess($handler) > 0 && (int) $i->status === 1);
beezicmsCliCheck('responding needs an owner', $i->respond($handler) < 0 && $i->error === 'BeezicmsErrorIncidentOwner');
$i->fk_user_owner = 1;
$i->update($handler);
beezicmsCliCheck('the response starts', $i->respond($handler) > 0 && (int) $i->status === 2);
beezicmsCliCheck('resolving needs the containment or the recovery', $i->resolve($handler) < 0 && $i->error === 'BeezicmsErrorIncidentResponse');
$i->containment = 'Remote wipe ordered';
$i->update($handler);
beezicmsCliCheck('the incident is resolved', $i->resolve($handler) > 0 && (int) $i->status === 3);
beezicmsCliCheck('closing needs the approve right', $i->close($handler) < 0 && $i->error === 'BeezicmsErrorRights');
beezicmsCliCheck('IN3: closing needs the lessons learned', $i->close($closer) < 0 && $i->error === 'BeezicmsErrorIncidentLessons');
$i->lessons_learned = 'Disk encryption was on; add a travel checklist.';
$i->update($handler);
beezicmsCliCheck('closing needs who was notified when a notification was decided', $i->close($closer) < 0 && $i->error === 'BeezicmsErrorIncidentNotified');
$i->notifications_done = 'Client A informed on the same day by phone.';
$i->update($handler);
beezicmsCliCheck('IN3: the incident is closed', $i->close($closer) > 0 && (int) $i->status === 4 && $i->isFrozen());

// ---- IN2: append-only timeline
$tl = $i->timeline();
beezicmsCliCheck('IN2: every status change wrote a timeline entry', count($tl) === 5);
beezicmsCliCheck('IN2: a closed incident refuses new timeline entries', $i->addLog($handler, 'Late note') < 0 && $i->error === 'BeezicmsErrorIncidentClosed');
$j = $new('Phishing mail clicked');
$jid = $j->create($handler);
$j->decision = 'event_only';
$j->decision_reason = 'Blocked by the mail gateway';
$j->severity = 1;
$j->update($handler);
beezicmsCliCheck('the event is assessed', $j->assess($handler) > 0);
$lid = $j->addLog($handler, 'Mail gateway log checked, no click recorded.');
beezicmsCliCheck('IN2: a free timeline entry is added', $lid > 0 && count($j->timeline()) === 3);
$logObj = new BeezicmsIncidentLog($db);
$logObj->fetch((int) $lid);
beezicmsCliCheck('IN2: a timeline entry cannot be edited', $logObj->update($user) < 0 && $logObj->error === 'BeezicmsErrorAppendOnly');
beezicmsCliCheck('IN2: a timeline entry cannot be deleted', $logObj->delete($user, 'x') < 0 && $logObj->error === 'BeezicmsErrorAppendOnly' && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_incident_log WHERE rowid = ".(int) $lid) === 1);
beezicmsCliCheck('an event only closes without lessons learned', $j->close($closer) > 0 && (int) $j->status === 4);

// ---- personal data breach, reject
$k = $new('Mail sent to the wrong client', 'personal_data_breach_suspected');
$k->create($handler);
$k->decision = 'incident';
$k->decision_reason = 'Personal data disclosed';
$k->severity = 3;
$k->update($handler);
beezicmsCliCheck('a suspected personal data breach needs the notification decision before assessment', $k->assess($handler) < 0 && $k->error === 'BeezicmsErrorIncidentNotification');
$k->notification_needed = 0;
$k->update($handler);
beezicmsCliCheck('with the decision recorded the assessment goes through', $k->assess($handler) > 0);
$dup = $new('Same as the laptop');
$dup->create($handler);
beezicmsCliCheck('rejecting needs a reason', $dup->reject($handler, '') < 0 && $dup->error === 'BeezicmsErrorReasonRequired');
beezicmsCliCheck('a duplicate is rejected', $dup->reject($handler, 'Duplicate of INC laptop') > 0 && (int) $dup->status === 9);

// ---- links and IN4
$db->query("INSERT INTO ".$P."societe (nom, entity, fournisseur, client, datec) VALUES ('INC-test Client', ".(int) $conf->entity.", 0, 1, '".$db->idate($now)."')");
$soc = (int) $db->last_insert_id($P.'societe');
$asset = BeezicmsRegistry::make('asset', $db);
$asset->label = 'Laptop pool';
$asset->asset_type = 'hardware';
$asset->fk_user_owner = 1;
$asset->confidentiality = 3;
$asset->integrity = 3;
$asset->availability = 3;
$aid = $asset->create($user);
beezicmsCliCheck('an affected asset is linked', $k->setLink($handler, 'asset', (int) $aid, true) === 1 && count($k->assets()) === 1);
beezicmsCliCheck('linking twice does nothing', $k->setLink($handler, 'asset', (int) $aid, true) === 0 && count($k->assets()) === 1);
beezicmsCliCheck('an unknown asset is refused', $k->setLink($handler, 'asset', 99999999, true) < 0 && $k->error === 'BeezicmsErrorNotFound');
beezicmsCliCheck('an affected client is linked', $k->setLink($handler, 'soc', $soc, true) === 1 && count($k->clients()) === 1);
beezicmsCliCheck('a link can be removed', $k->setLink($handler, 'asset', (int) $aid, false) === 1 && count($k->assets()) === 0);
$k->setLink($handler, 'asset', (int) $aid, true);
beezicmsCliCheck('IN4: raising a nonconformity needs the improvement right', $k->raiseNc($stub(825, array('incident' => array('read', 'write')))) < 0 && $k->error === 'BeezicmsErrorRights');
$ncid = $k->raiseNc($closer);
beezicmsCliCheck('IN4: one click raises a nonconformity', $ncid > 0);
$nc = new BeezicmsNc($db);
$nc->fetch((int) $ncid);
$k->fetch((int) $k->id);
beezicmsCliCheck('IN4: the nonconformity carries the incident, the source and the first client', $nc->source === 'incident' && (int) $nc->fk_incident === (int) $k->id && (int) $nc->fk_soc === $soc);
beezicmsCliCheck('IN4: the incident points to the nonconformity', (int) $k->fk_nc === (int) $ncid);
beezicmsCliCheck('IN4: a second nonconformity is refused', $k->raiseNc($closer) < 0 && $k->error === 'BeezicmsErrorIncidentHasNc');
$fresh = $new('Fresh report');
$fresh->create($handler);
beezicmsCliCheck('an unassessed incident cannot raise a nonconformity', $fresh->raiseNc($closer) < 0 && $fresh->error === 'BeezicmsErrorBadTransition');

// ---- reminders and trail
$items = (new BeezicmsReminder($db))->collect($now);
$found = false;
foreach ($items as $it) {
	if ($it['slug'] === 'incident' && (int) $it['id'] === (int) $id1) {
		$found = true;
	}
}
beezicmsCliCheck('a closed incident is not reminded', !$found);
$m = $new('Outage with a deadline');
$m->create($handler);
$m->notification_needed = 1;
$m->notification_deadline = $now + 2 * $day;
$m->fk_user_owner = 1;
$m->update($handler);
$found = false;
foreach ((new BeezicmsReminder($db))->collect($now) as $it) {
	if ($it['slug'] === 'incident' && (int) $it['id'] === (int) $m->id && $it['level'] === 1) {
		$found = true;
	}
}
beezicmsCliCheck('an open incident with a notification deadline in 2 days is collected for a reminder', $found);
beezicmsCliCheck('incident actions wrote trail rows', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND object_type IN ('beezicms_incident', 'beezicms_incident_log')") >= 25);
$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
