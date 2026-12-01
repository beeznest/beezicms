<?php
declare(strict_types=1);

/* Copyright (C) 2026 BeezNest Belgium SRL
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/beezicmsreminder.class.php
 * \ingroup beezicms
 * \brief   Review dates and reminders (spec 5.5). Collects what is due or overdue, creates at most one Dolibarr agenda event per
 *          item, due date and level (de-duplicated in llx_beezicms_reminder_log), optionally sends one digest e-mail per owner
 *          through Dolibarr's own mail class, and copies the manager when an item is overdue beyond the escalation delay.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsregistry.class.php';

/**
 * Daily reminders.
 */
class BeezicmsReminder
{
	/** @var DoliDB */
	public $db;
	/** @var string */
	public $error = '';
	/** @var string Text shown in the cron job list after a run */
	public $output = '';
	/** @var callable|null Sends one digest: function (string $to, string $subject, string $body): bool. Tests inject a fake; null uses CMailFile. */
	public $mailer = null;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Cron entry point (spec 5.5): returns 0 as Dolibarr's cron expects; the result is in $this->output.
	 *
	 * @return int
	 */
	public function runDaily(): int
	{
		$r = $this->run(dol_now());
		global $langs;
		$langs->load('beezicms@beezicms');
		$this->output = $langs->trans('BeezicmsReminderRunOutput', $r['created'], $r['mails'], $r['skipped']);
		return 0;
	}

	/**
	 * Definitions of the sources of due items: the registers with their own due or review date.
	 *
	 * @return array<string,array{table:string,slug?:string,due:string,owner:string,statuses:list<int>,label:string,kind:string,extra:string}>
	 */
	public static function sources($db): array
	{
		$out = array(
			'action' => array('table' => 'beezicms_action', 'due' => 'date_due', 'owner' => 'fk_user_owner', 'statuses' => array(0, 1), 'label' => 'label', 'kind' => 'action', 'extra' => ''),
			'audit' => array('table' => 'beezicms_audit', 'due' => 'date_planned_start', 'owner' => 'fk_user_lead', 'statuses' => array(0, 1), 'label' => 'label', 'kind' => 'audit', 'extra' => ''),
			'mreview' => array('table' => 'beezicms_mreview', 'due' => 'date_review', 'owner' => 'fk_user_chair', 'statuses' => array(0, 1), 'label' => '', 'kind' => 'mreview', 'extra' => ''),
			'objective' => array('table' => 'beezicms_objective', 'due' => 'date_next_measure', 'owner' => 'fk_user_owner', 'statuses' => array(1), 'label' => 'label', 'kind' => 'objective', 'extra' => ''),
			'training' => array('table' => 'beezicms_training', 'due' => 'date_training', 'owner' => 'fk_user_owner', 'statuses' => array(0), 'label' => 'label', 'kind' => 'training', 'extra' => ''),
			'suppliercert' => array('table' => 'beezicms_supplier', 'slug' => 'supplier', 'due' => 'date_cert_expiry', 'owner' => 'fk_user_evaluator', 'statuses' => array(2), 'label' => 'supplier_name', 'kind' => 'supplier', 'extra' => ''),
			'incident' => array('table' => 'beezicms_incident', 'due' => 'notification_deadline', 'owner' => 'fk_user_owner', 'statuses' => array(0, 1, 2, 3), 'label' => 'title', 'kind' => 'incident', 'extra' => ''),
			'change' => array('table' => 'beezicms_change', 'due' => 'date_planned', 'owner' => 'fk_user_owner', 'statuses' => array(1), 'label' => 'label', 'kind' => 'change', 'extra' => ''),
			'competence' => array('table' => 'beezicms_competence', 'due' => 'date_expiry', 'owner' => 'fk_user', 'statuses' => array(1), 'label' => 'description', 'kind' => 'competence',
				'extra' => " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_competence c2 WHERE c2.fk_user = t.fk_user AND c2.fk_competence_req = t.fk_competence_req AND c2.status = 1 AND c2.entity = t.entity AND c2.rowid <> t.rowid AND (c2.date_expiry IS NULL OR c2.date_expiry > t.date_expiry))"),
		);
		foreach (BeezicmsRegistry::all() as $slug => $def) {
			if (isset($out[$slug])) {
				continue;
			}
			$obj = BeezicmsRegistry::make($slug, $db);
			$ownerCol = $obj !== null ? (isset($obj->fields['fk_user_owner']) ? 'fk_user_owner' : (isset($obj->fields['fk_user_evaluator']) ? 'fk_user_evaluator' : '')) : '';
			if ($obj === null || !$obj->reviewable || $ownerCol === '') {
				continue;
			}
			$out[$slug] = array('table' => (string) $obj->table_element, 'due' => 'date_next_review', 'owner' => $ownerCol, 'statuses' => array($obj->inUseStatus()), 'label' => isset($obj->fields[$obj->titleField]) ? (string) $obj->titleField : '', 'kind' => 'review', 'extra' => '');
		}
		return $out;
	}

	/**
	 * Everything due within the lead time or overdue, with its level (1 due soon, 2 overdue, 3 overdue beyond the escalation delay).
	 * Computed live: the dashboard uses it too, so it works with the cron module off (RM3).
	 *
	 * @param  int $now Now
	 * @return list<array{slug:string,kind:string,entity:int,id:int,ref:string,label:string,due:int,owner:int,level:int}>
	 */
	public function collect(int $now): array
	{
		$lead = getDolGlobalInt('BEEZICMS_REMINDER_LEAD_DAYS', 14);
		$esc = getDolGlobalInt('BEEZICMS_ESCALATION_DAYS', 14);
		$limit = $this->db->idate($now + $lead * 86400);
		$items = array();
		foreach (self::sources($this->db) as $slug => $s) {
			$sql = "SELECT t.rowid, t.entity, t.ref AS ref, ".($s['label'] !== '' ? "t.".$s['label'] : "''")." AS lbl, t.".$s['due']." AS due, t.".$s['owner']." AS owner"
				." FROM ".MAIN_DB_PREFIX.$s['table']." t WHERE t.entity IN (".getEntity($s['table']).") AND t.status IN (".implode(',', array_map('intval', $s['statuses'])).")"
				." AND t.".$s['due']." IS NOT NULL AND t.".$s['due']." <= '".$limit."'".$s['extra'];
			$r = $this->db->query($sql);
			while ($r && ($o = $this->db->fetch_object($r))) {
				$due = (int) $this->db->jdate($o->due);
				$level = beezicmsReminderLevel($due, $now, $lead, $esc);
				if ($level > 0) {
					$items[] = array('slug' => (string) ($s['slug'] ?? $slug), 'kind' => $s['kind'], 'entity' => (int) $o->entity, 'id' => (int) $o->rowid, 'ref' => (string) $o->ref, 'label' => dol_trunc((string) $o->lbl, 80), 'due' => $due, 'owner' => (int) $o->owner, 'level' => $level);
				}
			}
		}
		return $items;
	}

	/**
	 * Creates the agenda events (and the digests) for the items that have not been reminded at their current level.
	 *
	 * @param  int $now Now
	 * @return array{created:int,mails:int,skipped:int}
	 */
	public function run(int $now): array
	{
		global $user, $langs;
		$langs->load('beezicms@beezicms');
		$res = array('created' => 0, 'mails' => 0, 'skipped' => 0);
		$items = $this->collect($now);
		if (!$items) {
			return $res;
		}
		$done = array();
		$r = $this->db->query("SELECT object_type, object_id, due_date, level FROM ".MAIN_DB_PREFIX."beezicms_reminder_log WHERE entity IN (".getEntity('beezicms_reminder').") AND due_date >= '".$this->db->idate($now - 800 * 86400)."'");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$done[$o->object_type.'|'.$o->object_id.'|'.dol_print_date($this->db->jdate($o->due_date), '%Y-%m-%d').'|'.$o->level] = true;
		}
		$managerId = getDolGlobalInt('BEEZICMS_MANAGER_USER_ID', 0);
		$digest = array();
		foreach ($items as $it) {
			$type = 'beezicms_'.$it['slug'];
			$key = $type.'|'.$it['id'].'|'.dol_print_date($it['due'], '%Y-%m-%d').'|'.$it['level'];
			if (isset($done[$key])) {
				continue;
			}
			$owner = $it['owner'] > 0 ? $it['owner'] : $managerId;
			if ($owner <= 0) {
				$res['skipped']++;
				continue;
			}
			$title = $langs->trans('BeezicmsReminderEventLabel', $langs->trans('BeezicmsReminderKind_'.$it['kind']), trim($it['ref'].' '.$it['label']), $langs->trans('BeezicmsReminderLevel'.$it['level']));
			$copy = ($it['level'] === 3 && $managerId > 0 && $managerId !== $owner) ? $managerId : 0;
			$eventId = $this->createEvent($user, $it, $owner, $copy, $title);
			if ($eventId < 0) {
				$res['skipped']++;
				continue;
			}
			$ins = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_reminder_log (entity, object_type, object_id, due_date, level, date_sent, fk_actioncomm) VALUES ("
				.(int) $it['entity'].", '".$this->db->escape($type)."', ".(int) $it['id'].", '".$this->db->idate($it['due'])."', ".(int) $it['level'].", '".$this->db->idate($now)."', ".($eventId > 0 ? (int) $eventId : 'NULL').")";
			if (!$this->db->query($ins)) {
				dol_syslog(__METHOD__.' log insert failed', LOG_ERR);
				$res['skipped']++;
				continue;
			}
			$done[$key] = true;
			$res['created']++;
			$digest[$owner][] = $title.' - '.dol_print_date($it['due'], 'day');
			if ($copy > 0) {
				$digest[$copy][] = $title.' - '.dol_print_date($it['due'], 'day');
			}
		}
		if (getDolGlobalInt('BEEZICMS_REMINDER_EMAIL', 0) === 1) {
			foreach ($digest as $uid => $lines) {
				if ($this->sendDigest((int) $uid, $lines)) {
					$res['mails']++;
				}
			}
		}
		return $res;
	}

	/**
	 * One agenda event for the owner (and the manager as a second assigned user when escalating).
	 *
	 * @param  User                $user  Acting user
	 * @param  array<string,mixed> $it    Item
	 * @param  int                 $owner Owner user id
	 * @param  int                 $copy  Manager user id to copy, or 0
	 * @param  string              $title Event label
	 * @return int                        Event id, or -1
	 */
	private function createEvent($user, array $it, int $owner, int $copy, string $title): int
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';
		$ac = new ActionComm($this->db);
		$ac->type_code = 'AC_OTH';
		$ac->label = $title;
		$ac->datep = max((int) $it['due'], dol_now());
		$ac->datef = $ac->datep;
		$ac->fulldayevent = 1;
		$ac->percentage = -1;
		$ac->userownerid = $owner;
		$ac->userassigned = array($owner => array('id' => $owner, 'transparency' => 0));
		if ($copy > 0) {
			$ac->userassigned[$copy] = array('id' => $copy, 'transparency' => 0);
		}
		$ac->note_private = dol_buildpath('/beezicms/register_card.php', 2).'?object='.$it['slug'].'&id='.(int) $it['id'];
		$id = $ac->create($user);
		if ($id <= 0) {
			dol_syslog(__METHOD__.' '.$ac->error, LOG_ERR);
			return -1;
		}
		return (int) $id;
	}

	/**
	 * One digest e-mail for a user with the items reminded in this run (never called when the setting is 0).
	 *
	 * @param  int          $uid   User id
	 * @param  list<string> $lines Lines
	 * @return bool
	 */
	private function sendDigest(int $uid, array $lines): bool
	{
		global $langs;
		$u = new User($this->db);
		if ($u->fetch($uid) <= 0 || trim((string) $u->email) === '') {
			return false;
		}
		$subject = $langs->trans('BeezicmsReminderMailSubject', count($lines));
		$body = $subject."\n\n".implode("\n", $lines)."\n";
		if ($this->mailer !== null) {
			return (bool) call_user_func($this->mailer, (string) $u->email, $subject, $body);
		}
		$from = getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
		if ($from === '') {
			return false;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
		$m = new CMailFile($subject, (string) $u->email, $from, $body, array(), array(), array(), '', '', 0, 0);
		return (bool) $m->sendfile();
	}
}
