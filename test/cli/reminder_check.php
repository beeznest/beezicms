<?php
declare(strict_types=1);

/**
 * \file    test/cli/reminder_check.php
 * \ingroup beezicms
 * \brief   Reminders (spec 5.5, RM1, RM2, RM3) against a real database. Runs in a transaction rolled back; the mail sender is a fake.
 * Usage: php test/cli/reminder_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsreminder.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$day = 86400;
$now = dol_now();
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$eventsLike = static function (string $needle) use ($count, $db): int {
	return $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."actioncomm WHERE label LIKE '%".$db->escape($needle)."%'");
};

// pure rule
beezicmsCliCheck('level: 10 days before the due date with a 14-day lead is 1', beezicmsReminderLevel($now + 10 * $day, $now, 14, 14) === 1);
beezicmsCliCheck('level: 30 days before is 0', beezicmsReminderLevel($now + 30 * $day, $now, 14, 14) === 0);
beezicmsCliCheck('level: 3 days late is 2', beezicmsReminderLevel($now - 3 * $day, $now, 14, 14) === 2);
beezicmsCliCheck('level: 20 days late is 3', beezicmsReminderLevel($now - 20 * $day, $now, 14, 14) === 3);

beezicmsCliBegin();
$conf->global->BEEZICMS_REMINDER_LEAD_DAYS = '14';
$conf->global->BEEZICMS_ESCALATION_DAYS = '14';
$conf->global->BEEZICMS_REMINDER_EMAIL = '0';
$conf->global->BEEZICMS_MANAGER_USER_ID = '0';
$db->query("UPDATE ".MAIN_DB_PREFIX."user SET email = 'owner@example.invalid' WHERE rowid = 1");

// a second user to act as the manager
$r = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."user WHERE rowid <> 1 AND statut = 1 ORDER BY rowid LIMIT 1");
$mgr = $r ? $db->fetch_object($r) : null;
$managerId = $mgr ? (int) $mgr->rowid : 0;

$mk = static function (string $label, int $due, int $owner) use ($db, $user): BeezicmsCommonObject {
	$a = BeezicmsRegistry::make('action', $db);
	$a->action_type = 'improvement';
	$a->label = $label;
	$a->fk_user_owner = $owner;
	$a->date_due = $due;
	$a->create($user);
	return $a;
};
$a1 = $mk('RM-test soon', $now + 10 * $day, 1);
$a2 = $mk('RM-test far', $now + 90 * $day, 1);
$a3 = BeezicmsRegistry::make('mreview', $db);
$a3->label = 'RM-test review';
$a3->date_review = $now + 5 * $day;
$a3->create($user);

$rem = new BeezicmsReminder($db);
$sent = array();
$rem->mailer = static function (string $to, string $subject, string $body) use (&$sent): bool {
	$sent[] = array($to, $subject, $body);
	return true;
};

$live = $rem->collect($now);
$ids = array_column(array_filter($live, static fn ($i) => $i['slug'] === 'action'), 'id');
$mids = array_column(array_filter($live, static fn ($i) => $i['slug'] === 'mreview'), 'id');
beezicmsCliCheck('RM3: the live collection holds the action due in 10 days and the review without chair, not the far action', in_array((int) $a1->id, $ids, true) && in_array((int) $a3->id, $mids, true) && !in_array((int) $a2->id, $ids, true));

$res = $rem->run($now);
beezicmsCliCheck('RM1: the first run creates one agenda event for the item due in 10 days', $eventsLike('RM-test soon') === 1);
beezicmsCliCheck('an item without an owner is skipped (no manager set)', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE object_type = 'beezicms_mreview' AND object_id = ".(int) $a3->id) === 0 && $res['skipped'] >= 1);
beezicmsCliCheck('the far item creates nothing', $eventsLike('RM-test far') === 0);
beezicmsCliCheck('a log row records the reminder', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE object_type = 'beezicms_action' AND object_id = ".(int) $a1->id." AND level = 1") === 1);
beezicmsCliCheck('the event is assigned to the owner', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."actioncomm WHERE label LIKE '%RM-test soon%' AND fk_user_action = 1") === 1);
beezicmsCliCheck('RM1: with the e-mail setting at 0 no digest is sent', count($sent) === 0 && $res['mails'] === 0);
$before = $eventsLike('RM-test soon');
$rem->run($now);
beezicmsCliCheck('RM1: the second run the same day creates nothing', $eventsLike('RM-test soon') === $before && count($sent) === 0);

// e-mail digest
$conf->global->BEEZICMS_REMINDER_EMAIL = '1';
$a4 = $mk('RM-test mail', $now + 3 * $day, 1);
$res = $rem->run($now);
beezicmsCliCheck('RM1: with the setting at 1 one digest is sent to the owner, with only the new item', $res['mails'] === 1 && count($sent) === 1 && $sent[0][0] === 'owner@example.invalid' && strpos($sent[0][2], 'RM-test mail') !== false && strpos($sent[0][2], 'RM-test soon') === false);
$rem->run($now);
beezicmsCliCheck('a rerun sends no second digest', count($sent) === 1);
$conf->global->BEEZICMS_REMINDER_EMAIL = '0';

// overdue and escalation
$a5 = $mk('RM-test late', $now - 3 * $day, 1);
$rem->run($now);
beezicmsCliCheck('RM2: an item 3 days late gets a level 2 event', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE object_id = ".(int) $a5->id." AND object_type = 'beezicms_action' AND level = 2") === 1);
$a6 = $mk('RM-test escalate', $now - 20 * $day, 1);
if ($managerId > 0) {
	$conf->global->BEEZICMS_MANAGER_USER_ID = (string) $managerId;
}
$rem->run($now);
beezicmsCliCheck('RM2: an item 20 days late gets a level 3 event', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE object_id = ".(int) $a6->id." AND object_type = 'beezicms_action' AND level = 3") === 1);
if ($managerId > 0) {
	beezicmsCliCheck('RM2: the manager is copied on the escalated event', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."actioncomm a JOIN ".MAIN_DB_PREFIX."actioncomm_resources r ON r.fk_actioncomm = a.id WHERE a.label LIKE '%RM-test escalate%' AND r.fk_element = ".$managerId) === 1);
	beezicmsCliCheck('an item without owner now goes to the manager', $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE object_type = 'beezicms_mreview' AND object_id = ".(int) $a3->id) === 1);
}
// other sources
$tr = BeezicmsRegistry::make('training', $db);
$tr->label = 'RM-test training';
$tr->training_type = 'awareness';
$tr->fk_user_owner = 1;
$tr->date_training = $now + 6 * $day;
$tr->create($user);
$ob = BeezicmsRegistry::make('role', $db);
$ob->label = 'RM-test role';
$ob->fk_user_owner = 1;
$ob->review_interval_months = 12;
$ob->date_last_review = $now - 400 * $day;
$ob->create($user);
$live = $rem->collect($now);
$slugs = array_unique(array_column($live, 'slug'));
beezicmsCliCheck('trainings and reviewable registers are collected too', in_array('training', $slugs, true) && in_array('role', $slugs, true));
beezicmsCliCheck('the review of a record 400 days after its last review is overdue', (function () use ($live) {
	foreach ($live as $i) {
		if ($i['slug'] === 'role' && $i['level'] >= 2) {
			return true;
		}
	}
	return false;
})());

beezicmsCliFinish();
