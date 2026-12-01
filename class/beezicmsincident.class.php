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
 * \file    class/beezicmsincident.class.php
 * \ingroup beezicms
 * \brief   Incidents and events (spec 6.15): reported by any user with the report right, assessed, responded to, resolved and closed with lessons learned; the timeline is append-only; an incident can raise a nonconformity.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsincidentlog.class.php';
require_once __DIR__.'/beezicmsnc.class.php';

/**
 * Information security event or incident, suspected personal data breach, AI incident, outage or quality incident.
 */
class BeezicmsIncident extends BeezicmsCommonObject
{
	public $element = 'beezicms_incident';
	public $table_element = 'beezicms_incident';
	public $picto = 'fa-bolt';
	public $family = 'incident';
	public $refPrefix = 'INC';
	public $initialStatus = 0;
	public $frozenStatuses = array(4, 9);
	public $titleField = 'title';
	public $listFields = array('ref', 'title', 'category', 'severity', 'decision', 'fk_user_owner', 'date_detected', 'status');
	public $filterFields = array('category', 'severity', 'decision', 'fk_user_owner');
	public $statusDefs = array(
		0 => array('BeezicmsStatusReported', 'status0'),
		1 => array('BeezicmsStatusAssessed', 'status1'),
		2 => array('BeezicmsStatusResponding', 'status3'),
		3 => array('BeezicmsStatusResolved', 'status4'),
		4 => array('BeezicmsStatusClosed', 'status6'),
		9 => array('BeezicmsStatusRejected', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 4, 9), 2 => array(3), 3 => array(4));

	/** @var mixed */
	public $title;
	/** @var mixed */
	public $category;
	/** @var mixed */
	public $date_detected;
	/** @var mixed */
	public $date_occurred;
	/** @var mixed */
	public $reported_by;
	/** @var mixed */
	public $fk_user_report;
	/** @var mixed */
	public $fk_user_owner;
	/** @var mixed */
	public $description;
	/** @var mixed */
	public $cia_impact;
	/** @var mixed */
	public $severity;
	/** @var mixed */
	public $decision;
	/** @var mixed */
	public $decision_reason;
	/** @var mixed */
	public $containment;
	/** @var mixed */
	public $eradication;
	/** @var mixed */
	public $recovery;
	/** @var mixed */
	public $notification_needed;
	/** @var mixed */
	public $notification_deadline;
	/** @var mixed */
	public $notifications_done;
	/** @var mixed */
	public $lessons_learned;
	/** @var mixed */
	public $evidence_note;
	/** @var mixed */
	public $fk_nc;
	/** @var mixed */
	public $fk_aisystem;
	/** @var bool True while a user with only the report right creates the incident (IN1) */
	private $reporting = false;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$decisions = array('event_only' => 'BeezicmsDecisionEventOnly', 'incident' => 'BeezicmsDecisionIncident');
		return array(
			'title' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_title', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'category' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_category', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'select', 'required' => 1, 'dict' => 'incident_category'),
			'date_detected' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_detected', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 1, 'input' => 'datetime', 'required' => 1),
			'date_occurred' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_occurred', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 3, 'input' => 'datetime'),
			'reported_by' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_reported_by', 'enabled' => 1, 'position' => 55, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_user_report' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_report', 'enabled' => 1, 'position' => 56, 'notnull' => -1, 'visible' => 3, 'input' => 'user', 'noteditable' => 1),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 70, 'notnull' => 1, 'visible' => 1, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'cia_impact' => array('type' => 'varchar(8)', 'label' => 'BeezicmsField_cia_impact', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'severity' => array('type' => 'smallint', 'label' => 'BeezicmsField_severity', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 1, 'input' => 'select', 'dict' => 'impact'),
			'decision' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_decision', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $decisions),
			'decision_reason' => array('type' => 'text', 'label' => 'BeezicmsField_decision_reason', 'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'containment' => array('type' => 'text', 'label' => 'BeezicmsField_containment', 'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'eradication' => array('type' => 'text', 'label' => 'BeezicmsField_eradication', 'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'recovery' => array('type' => 'text', 'label' => 'BeezicmsField_recovery', 'enabled' => 1, 'position' => 140, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'notification_needed' => array('type' => 'smallint', 'label' => 'BeezicmsField_notification_needed', 'enabled' => 1, 'position' => 150, 'notnull' => -1, 'visible' => 3, 'input' => 'yesno'),
			'notification_deadline' => array('type' => 'datetime', 'label' => 'BeezicmsField_notification_deadline', 'enabled' => 1, 'position' => 160, 'notnull' => -1, 'visible' => 3, 'input' => 'datetime'),
			'notifications_done' => array('type' => 'text', 'label' => 'BeezicmsField_notifications_done', 'enabled' => 1, 'position' => 170, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'lessons_learned' => array('type' => 'text', 'label' => 'BeezicmsField_lessons_learned', 'enabled' => 1, 'position' => 180, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'evidence_note' => array('type' => 'text', 'label' => 'BeezicmsField_evidence_note', 'enabled' => 1, 'position' => 190, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_nc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_nc', 'enabled' => 1, 'position' => 200, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'object', 'objtable' => 'beezicms_nc', 'objlabel' => 'description'),
			'fk_aisystem' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_aisystem', 'enabled' => 1, 'position' => 201, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_aisystem', 'objlabel' => 'label'),
		);
	}

	/**
	 * Reporting an incident needs only the report right (IN1): during the creation, writing is allowed for a reporter.
	 *
	 * @param  User   $user User
	 * @param  string $perm Right asked
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		if ($perm === 'write' && $this->reporting) {
			return true;
		}
		return parent::can($user, $perm);
	}

	/**
	 * Any user with the report right can report: the incident starts as reported, with the reporter recorded and no decision.
	 *
	 * @param  User   $user   User (right report or write)
	 * @param  string $origin Origin
	 * @return int
	 */
	public function create($user, $origin = 'ui')
	{
		$this->error = '';
		if (!$user->hasRight('beezicms', 'incident', 'report') && !$user->hasRight('beezicms', 'incident', 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!$user->hasRight('beezicms', 'incident', 'write')) {
			// A reporter only reports: no assessment, decision or notification fields.
			foreach (array('severity', 'decision', 'decision_reason', 'containment', 'eradication', 'recovery', 'notification_needed', 'notification_deadline', 'notifications_done', 'lessons_learned', 'evidence_note', 'fk_user_owner', 'cia_impact') as $f) {
				$this->$f = null;
			}
		}
		$this->status = 0;
		$this->fk_user_report = (int) $user->id;
		if (empty($this->date_detected)) {
			$this->date_detected = dol_now();
		}
		$this->reporting = true;
		$id = parent::create($user, $origin);
		$this->reporting = false;
		return $id;
	}

	/**
	 * The first timeline entry records the report.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function afterCreate($user): bool
	{
		return $this->appendLog($user, 'BeezicmsLog_Reported') > 0;
	}

	/**
	 * Every status change is written in the timeline.
	 *
	 * @param  User   $user  User
	 * @param  int    $new   New status
	 * @param  string $event Event
	 * @return bool
	 */
	protected function afterStatusChange($user, int $new, string $event): bool
	{
		return $this->appendLog($user, 'BeezicmsLog_Status_'.$new) > 0;
	}

	/**
	 * Appends an automatic entry (a language key, translated for the reader) without needing the right to write the timeline.
	 *
	 * @param  User   $user Acting user
	 * @param  string $text Language key or free text
	 * @return int
	 */
	private function appendLog($user, string $text): int
	{
		$l = new BeezicmsIncidentLogInternal($this->db);
		$l->fk_incident = (int) $this->id;
		$l->date_entry = dol_now();
		$l->fk_user = (int) $user->id;
		$l->entry = $text;
		$id = $l->create($user);
		return $id;
	}

	/**
	 * Adds a free-text entry to the timeline (IN2: entries are never edited).
	 *
	 * @param  User   $user  User (right write or approve)
	 * @param  string $entry Text
	 * @return int
	 */
	public function addLog($user, string $entry)
	{
		$l = new BeezicmsIncidentLog($this->db);
		$l->fk_incident = (int) $this->id;
		$l->date_entry = dol_now();
		$l->fk_user = (int) $user->id;
		$l->entry = trim($entry);
		$id = $l->create($user);
		return $id < 0 ? $this->fail($l->error) : $id;
	}

	/**
	 * @return list<object> Timeline, oldest first (rowid, date_entry, fk_user, entry)
	 */
	public function timeline(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, date_entry, fk_user, entry FROM ".MAIN_DB_PREFIX."beezicms_incident_log WHERE fk_incident = ".(int) $this->id." AND entity IN (".getEntity('beezicms_incident_log').") ORDER BY date_entry, rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Reported to assessed (A.5.25): the decision (event only, or incident) with its reason and the severity are recorded; a
	 * suspected personal data breach also needs the decision about notification.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function assess($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 0) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (!in_array($this->decision, array('event_only', 'incident'), true) || trim((string) $this->decision_reason) === '') {
			return $this->fail('BeezicmsErrorIncidentDecision');
		}
		if ((int) $this->severity <= 0) {
			return $this->fail('BeezicmsErrorIncidentSeverity');
		}
		if ($this->category === 'personal_data_breach_suspected' && ($this->notification_needed === null || $this->notification_needed === '')) {
			return $this->fail('BeezicmsErrorIncidentNotification');
		}
		return $this->changeStatus($user, 1, 'ASSESS');
	}

	/**
	 * Assessed to responding: only for a decision "incident"; an owner must be named.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function respond($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 1 || $this->decision !== 'incident') {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if ((int) $this->fk_user_owner <= 0) {
			return $this->fail('BeezicmsErrorIncidentOwner');
		}
		return $this->changeStatus($user, 2, 'RESPOND');
	}

	/**
	 * Responding to resolved: the containment or the recovery is described.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function resolve($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 2) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (trim((string) $this->containment) === '' && trim((string) $this->recovery) === '') {
			return $this->fail('BeezicmsErrorIncidentResponse');
		}
		return $this->changeStatus($user, 3, 'RESOLVE');
	}

	/**
	 * Closes: an event that is not an incident closes straight after the assessment; an incident needs its lessons learned
	 * (IN3) and, when a notification was decided, who was notified.
	 *
	 * @param  User $user User (right approve)
	 * @return int
	 */
	public function close($user)
	{
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$st = (int) $this->status;
		if (!($st === 3 || ($st === 1 && $this->decision === 'event_only'))) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if ($this->decision === 'incident') {
			if (trim((string) $this->lessons_learned) === '') {
				return $this->fail('BeezicmsErrorIncidentLessons');
			}
			if ((int) $this->notification_needed === 1 && trim((string) $this->notifications_done) === '') {
				return $this->fail('BeezicmsErrorIncidentNotified');
			}
		}
		return $this->changeStatus($user, 4, 'CLOSE');
	}

	/**
	 * Rejects as a duplicate or a false report (a reason is required).
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function reject($user, string $reason)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim($reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, 9, 'REJECT', trim($reason));
	}

	/**
	 * Raises a nonconformity from the incident with one click (IN4): the source is "incident", the incident, the first affected
	 * client and the owner are carried over, and the incident points to it.
	 *
	 * @param  User $user User (rights write on incidents and improvement)
	 * @return int        Id of the nonconformity, or -1
	 */
	public function raiseNc($user)
	{
		if (!$this->can($user, 'write') || !$user->hasRight('beezicms', 'improvement', 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->fk_nc > 0) {
			return $this->fail('BeezicmsErrorIncidentHasNc');
		}
		if (in_array((int) $this->status, array(0, 9), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		$clients = $this->clients();
		$nc = new BeezicmsNc($this->db);
		$nc->source = 'incident';
		$nc->description = trim($this->title.': '.$this->description);
		$nc->severity = (int) $this->severity >= 4 ? 'major' : 'minor';
		$nc->fk_incident = (int) $this->id;
		$nc->fk_soc = $clients ? (int) $clients[0]->fk_soc : null;
		$nc->fk_user_owner = (int) $this->fk_user_owner > 0 ? (int) $this->fk_user_owner : (int) $user->id;
		$this->db->begin();
		$id = $nc->create($user);
		if ($id < 0) {
			$this->db->rollback();
			return $this->fail($nc->error);
		}
		$audit = new BeezicmsAuditTrail($this->db);
		if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET fk_nc = ".(int) $id." WHERE rowid = ".(int) $this->id)
			|| $audit->record($user, $this->eventBase().'_RAISE_NC', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_nc', 'old' => null, 'new' => (int) $id))) < 0
			|| $this->appendLog($user, 'BeezicmsLog_NcRaised') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		$this->fk_nc = (int) $id;
		return (int) $id;
	}

	/**
	 * @return list<object> Affected assets (rowid of the link, fk_asset, ref, label)
	 */
	public function assets(): array
	{
		$out = array();
		$r = $this->db->query("SELECT l.rowid, l.fk_asset, a.ref, a.label FROM ".MAIN_DB_PREFIX."beezicms_incident_asset l LEFT JOIN ".MAIN_DB_PREFIX."beezicms_asset a ON a.rowid = l.fk_asset WHERE l.fk_incident = ".(int) $this->id." AND l.entity IN (".getEntity('beezicms_incident').") ORDER BY l.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * @return list<object> Affected clients (rowid of the link, fk_soc, nom)
	 */
	public function clients(): array
	{
		$out = array();
		$r = $this->db->query("SELECT l.rowid, l.fk_soc, s.nom FROM ".MAIN_DB_PREFIX."beezicms_incident_soc l LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = l.fk_soc WHERE l.fk_incident = ".(int) $this->id." AND l.entity IN (".getEntity('beezicms_incident').") ORDER BY l.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Links or unlinks an affected asset or client, with a trail row in the same transaction.
	 *
	 * @param  User   $user User (right write)
	 * @param  string $kind 'asset' or 'soc'
	 * @param  int    $id   Asset or third party id
	 * @param  bool   $add  true to link, false to unlink
	 * @return int
	 */
	public function setLink($user, string $kind, int $id, bool $add)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$table = $kind === 'asset' ? 'beezicms_incident_asset' : 'beezicms_incident_soc';
		$col = $kind === 'asset' ? 'fk_asset' : 'fk_soc';
		$target = $kind === 'asset' ? 'beezicms_asset' : 'societe';
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX.$target." WHERE rowid = ".(int) $id." AND entity IN (".getEntity($target).")");
		if (!$r || !$this->db->fetch_object($r)) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$exists = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX.$table." WHERE fk_incident = ".(int) $this->id." AND ".$col." = ".(int) $id);
		$has = $exists && $this->db->fetch_object($exists);
		if ($add && $has || !$add && !$has) {
			$this->db->rollback();
			return 0;
		}
		$sql = $add
			? "INSERT INTO ".MAIN_DB_PREFIX.$table." (entity, fk_incident, ".$col.", date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", ".(int) $this->id.", ".(int) $id.", '".$this->db->idate(dol_now())."', ".(int) $user->id.", 1)"
			: "DELETE FROM ".MAIN_DB_PREFIX.$table." WHERE fk_incident = ".(int) $this->id." AND ".$col." = ".(int) $id;
		if (!$this->db->query($sql)
			|| $audit->record($user, $this->eventBase().($add ? '_LINK_' : '_UNLINK_').strtoupper($kind), (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => $col, 'old' => $add ? null : $id, 'new' => $add ? $id : null))) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		$w = $this->can($user, 'write');
		if ($w && $st === 0) {
			$out[] = array('action' => 'assess', 'label' => 'BeezicmsIncidentAssess', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && $st === 1 && $this->decision === 'incident') {
			$out[] = array('action' => 'respond', 'label' => 'BeezicmsIncidentRespond', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && $st === 2) {
			$out[] = array('action' => 'resolve', 'label' => 'BeezicmsIncidentResolve', 'css' => 'butAction', 'fields' => array());
		}
		if ($this->can($user, 'approve') && ($st === 3 || ($st === 1 && $this->decision === 'event_only'))) {
			$out[] = array('action' => 'close', 'label' => 'BeezicmsIncidentClose', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && $st === 0 || $w && $st === 1) {
			$out[] = array('action' => 'reject', 'label' => 'BeezicmsIncidentReject', 'css' => 'butActionDelete', 'fields' => array(array('reason', 'text', 'BeezicmsReason', 1)));
		}
		if ($w && (int) $this->fk_nc <= 0 && in_array($st, array(1, 2, 3, 4), true) && $user->hasRight('beezicms', 'improvement', 'write')) {
			$out[] = array('action' => 'raisenc', 'label' => 'BeezicmsIncidentRaiseNc', 'css' => 'butAction', 'fields' => array());
		}
		return $out;
	}

	/**
	 * @param  string              $action Action
	 * @param  User                $user   User
	 * @param  array<string,mixed> $args   Values
	 * @return int
	 */
	public function runWorkflow(string $action, $user, array $args)
	{
		switch ($action) {
			case 'assess':
				return $this->assess($user);
			case 'respond':
				return $this->respond($user);
			case 'resolve':
				return $this->resolve($user);
			case 'close':
				return $this->close($user);
			case 'reject':
				return $this->reject($user, (string) ($args['reason'] ?? ''));
			case 'raisenc':
				$id = $this->raiseNc($user);
				return $id < 0 ? -1 : 1;
		}
		return parent::runWorkflow($action, $user, $args);
	}
}

/**
 * Timeline entry written by the module itself (status changes, report, nonconformity raised): it needs no right of its own because
 * the action that caused it was already checked.
 */
class BeezicmsIncidentLogInternal extends BeezicmsIncidentLog
{
	/**
	 * @param  User   $user User
	 * @param  string $perm Right asked
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		return true;
	}

	/**
	 * The status change that causes the entry may be the one that closes the incident, so the closed check does not apply.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		return '';
	}
}
