<?php
declare(strict_types=1);

/**
 * \file    test/cli/integration_check.php
 * \ingroup beezicms
 * \brief   Dolibarr integration (spec 9.3 to 9.6): external auditor accounts, triggers, the third party hook, the home boxes, the figures
 *          snapshots and the ownership queries, against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/integration_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/interfaces.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsauditoraccess.class.php';
require_once __DIR__.'/../../class/beezicmskpi.class.php';
require_once __DIR__.'/../../class/beezicmsownership.class.php';
require_once __DIR__.'/../../class/beezicmssupplier.class.php';
require_once __DIR__.'/../../class/actions_beezicms.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$P = MAIN_DB_PREFIX;
$day = 86400;
$now = dol_now();
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$langs = new Translate('', $conf);
$langs->setDefaultLang('en_US');
$langs->loadLangs(array('beezicms@beezicms', 'other', 'admin'));
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
beezicmsCliBegin();

// a plain user to be made an auditor, and an owner who will be disabled
$mkUser = static function (string $login) use ($db, $conf, $now): User {
	$db->query("INSERT INTO ".MAIN_DB_PREFIX."user (login, entity, statut, datec, lastname, admin) VALUES ('".$db->escape($login)."', ".(int) $conf->entity.", 1, '".$db->idate($now)."', 'Test', 0)");
	$u = new User($db);
	$u->fetch((int) $db->last_insert_id(MAIN_DB_PREFIX.'user'));
	return $u;
};
$aud = $mkUser('beez_test_auditor');
$owner = $mkUser('beez_test_owner');

// ---- external auditor group and accounts
$gid = BeezicmsAuditorAccess::groupId();
beezicmsCliCheck('the group of external auditors exists', $gid > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."usergroup WHERE rowid = ".$gid." AND nom = '".$db->escape(BeezicmsAuditorAccess::GROUP_NAME)."'") === 1);
$rights = $db->query("SELECT d.perms, d.module FROM ".$P."usergroup_rights g JOIN ".$P."rights_def d ON d.id = g.fk_id WHERE g.fk_usergroup = ".$gid);
$perms = array();
while ($rights && ($o = $db->fetch_object($rights))) {
	$perms[] = $o->module.':'.$o->perms;
}
beezicmsCliCheck('the group has read rights of the module and nothing else', count($perms) >= 12 && count(array_filter($perms, static fn ($p) => strpos($p, 'beezicms:') !== 0 && $p !== 'beezicms:read')) === 0);
$acc = new BeezicmsAuditorAccess($db);
beezicmsCliCheck('an expiry in the past is refused', $acc->grant($user, (int) $aud->id, $now - 5 * $day) < 0 && $acc->error === 'BeezicmsErrorAuditorExpiry');
beezicmsCliCheck('an administrator cannot be made an auditor', $acc->grant($user, 1, $now + $day) < 0 && $acc->error === 'BeezicmsErrorAuditorAdmin');
$plain = new User($db);
$plain->id = 891;
$plain->rights = new stdClass();
$plain->rights->beezicms = new stdClass();
beezicmsCliCheck('a user without the setup right cannot grant access', $acc->grant($plain, (int) $aud->id, $now + $day) < 0 && $acc->error === 'BeezicmsErrorRights');
$aid = $acc->grant($user, (int) $aud->id, $now + 10 * $day);
beezicmsCliCheck('access is granted until a date', $aid > 0 && BeezicmsAuditorAccess::isAuditor($db, (int) $aud->id));
beezicmsCliCheck('the grant is in the trail', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_AUDITOR_GRANT' AND object_id = ".$aid) === 1);
$before = $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_AUDITOR_VIEW'");
BeezicmsAuditorAccess::logView($db, $aud, 'SCP-2026-0001', 'beezicms_scope', 5);
BeezicmsAuditorAccess::logView($db, $owner, 'SCP-2026-0001', 'beezicms_scope', 5);
beezicmsCliCheck('a view by an auditor is logged, a view by another user is not', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_AUDITOR_VIEW'") === $before + 1);
beezicmsCliCheck('the access is listed', count(array_filter($acc->listAll(), static fn ($a) => (int) $a->rowid === $aid && (int) $a->status === 1)) === 1);
beezicmsCliCheck('the access can be revoked', $acc->end($user, $aid, 9) === 1 && !BeezicmsAuditorAccess::isAuditor($db, (int) $aud->id));
$aid2 = $acc->grant($user, (int) $aud->id, $now + $day);
$db->query("UPDATE ".$P."beezicms_auditor_access SET date_expiry = '".$db->idate($now - 5 * $day)."' WHERE rowid = ".$aid2);
$GLOBALS['user'] = $user;
$acc->expireDue();
beezicmsCliCheck('the daily job ends an expired access: the user leaves the group and is disabled', !BeezicmsAuditorAccess::isAuditor($db, (int) $aud->id) && $count("SELECT COUNT(*) AS n FROM ".$P."user WHERE rowid = ".(int) $aud->id." AND statut = 0") === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_auditor_access WHERE rowid = ".$aid2." AND status = 2") === 1);
beezicmsCliCheck('the expiry is in the trail with the origin cron', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_AUDITOR_EXPIRE' AND object_id = ".$aid2." AND origin = 'cron'") === 1);

// ---- triggers
$db->query("INSERT INTO ".$P."societe (nom, entity, fournisseur, client, datec) VALUES ('INT-test Hosting', ".(int) $conf->entity.", 1, 0, '".$db->idate($now)."')");
$soc = (int) $db->last_insert_id($P.'societe');
$free = new stdClass();
$free->id = 99999999;
$free->element = 'societe';
$free->ref = 'none';
$free->socid = 0;
$interfaces = new Interfaces($db);
beezicmsCliCheck('COMPANY_DELETE lets an unused third party go', $interfaces->run_triggers('COMPANY_DELETE', $free, $user, $langs, $conf) >= 0);
$sup = new BeezicmsSupplier($db);
$sup->fk_soc = $soc;
$sup->service_description = 'Hosting';
$sup->criticality = 'critical';
$sup->date_evaluation = $now;
$sup->fk_user_evaluator = 1;
$sup->create($user);
$sup->result = 'approved';
$sup->update($user);
$used = new stdClass();
$used->id = $soc;
$used->element = 'societe';
$used->ref = 'INT-test';
$used->socid = $soc;
$res = $interfaces->run_triggers('COMPANY_DELETE', $used, $user, $langs, $conf);
beezicmsCliCheck('COMPANY_DELETE refuses a third party that a supplier evaluation uses, with a clear message', $res < 0 && strpos(implode(' ', $interfaces->errors), 'supplier evaluation') !== false);
$act = BeezicmsRegistry::make('action', $db);
$act->action_type = 'improvement';
$act->label = 'Owned action of a disabled user';
$act->fk_user_owner = (int) $owner->id;
$act->date_due = $now + 20 * $day;
$act->create($user);
beezicmsCliCheck('the records a user owns are counted', (BeezicmsOwnership::ownedBy($db, (int) $owner->id)['action'] ?? 0) === 1);
beezicmsCliCheck('no record is owned by a disabled user yet', !isset(BeezicmsOwnership::ownedByDisabled($db)['action']));
$owner->setstatus(0);
$interfaces->run_triggers('USER_DISABLE', $owner, $user, $langs, $conf);
beezicmsCliCheck('USER_DISABLE writes the owned records to the trail', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_OWNER_DISABLED' AND object_ref = 'beez_test_owner'") === 1);
beezicmsCliCheck('the records of a disabled owner are listed to be reassigned', (BeezicmsOwnership::ownedByDisabled($db)['action'] ?? 0) === 1);
$tk = new stdClass();
$tk->subject = 'Portal down';
$tk->message = 'Nothing loads';
$tk->category_code = 'INCIDENT';
$tk->ref = 'TS0001';
$tk->element = 'ticket';
$tk->id = 5;
beezicmsCliCheck('TICKET_CREATE does nothing when the Ticket module is off or no category is mapped', $interfaces->run_triggers('TICKET_CREATE', $tk, $user, $langs, $conf) >= 0 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_incident WHERE reported_by = 'ticket TS0001'") === 0);

// ---- hook on the third party card
$hook = new ActionsBeezicms($db);
$param = array('context' => 'thirdpartycard:globalcard');
$o = new stdClass();
$o->id = $soc;
$action = '';
$hook->formObjectOptions($param, $o, $action, new stdClass());
beezicmsCliCheck('the third party hook prints nothing without an approved critical evaluation', $hook->resprints === '');
$db->query("UPDATE ".$P."beezicms_supplier SET status = 2 WHERE fk_soc = ".$soc);
$hook->resprints = '';
$hook->formObjectOptions($param, $o, $action, new stdClass());
beezicmsCliCheck('the third party hook prints a badge for an approved critical evaluation', strpos($hook->resprints, 'BeezICMS critical supplier') !== false && strpos($hook->resprints, 'Critical') !== false);
$hook->resprints = '';
$hook->formObjectOptions(array('context' => 'somethingelse'), $o, $action, new stdClass());
beezicmsCliCheck('the hook does nothing in another context', $hook->resprints === '');

// ---- figures and snapshots
$k = new BeezicmsKpi($db);
$f = $k->figures();
beezicmsCliCheck('the figures hold the dashboard counts', isset($f['actions_overdue'], $f['nonconformities_open'], $f['incidents_open'], $f['requirements_unverified']));
$k->snapshot();
$k->snapshot();
beezicmsCliCheck('the snapshot stores one row per figure, replacing the day on a rerun', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_kpi_snapshot WHERE date_snapshot = '".$db->escape(dol_print_date($now, '%Y-%m-%d'))."' AND kpi_code = 'incidents_open'") === 1);
$h = $k->history('incidents_open');
beezicmsCliCheck('the history of a figure is returned', count($h) === 1 && $h[0]['value'] === (float) $f['incidents_open']);

// ---- home boxes
foreach (array('beezicmsmyactions' => 'improvement', 'beezicmsoverdue' => 'improvement', 'beezicmsopennc' => 'improvement') as $box => $right) {
	include_once __DIR__.'/../../core/boxes/'.$box.'.php';
	$b = new $box($db);
	$b->loadBox(5);
	beezicmsCliCheck('the home box '.$box.' loads a title and lines', !empty($b->info_box_head['text']) && is_array($b->info_box_contents) && count($b->info_box_contents) >= 1);
}
$mine = BeezicmsRegistry::make('action', $db);
$mine->action_type = 'improvement';
$mine->label = 'My own open action';
$mine->fk_user_owner = (int) $user->id;
$mine->date_due = $now + 3 * $day;
$mine->create($user);
$b = new beezicmsmyactions($db);
$b->loadBox(5);
$texts = json_encode($b->info_box_contents);
beezicmsCliCheck('the box of my actions lists my action and not the one of another user', strpos($texts, 'My own open action') !== false && strpos($texts, 'Owned action of a disabled user') === false);
beezicmsCliFinish();
