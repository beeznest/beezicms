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
 * \file    class/beezicmschange.class.php
 * \ingroup beezicms
 * \brief   Planning of changes (spec 6.16, clause 6.3): proposed, approved, implemented, reviewed or rejected. A change to the
 *          management system needs its purpose and consequences before approval (CH1); a change can start from a nonconformity or
 *          a management review and stays linked (CH2); the change log is exportable as CSV (CH3).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsaction.class.php';

/**
 * Change of the management system or an operational change.
 */
class BeezicmsChange extends BeezicmsCommonObject
{
	public $element = 'beezicms_change';
	public $table_element = 'beezicms_change';
	public $picto = 'fa-random';
	public $family = 'improvement';
	public $refPrefix = 'CHG';
	public $approvable = true;
	public $hasReviewStep = false;
	public $approveFrom = 0;
	public $approveTo = 1;
	public $initialStatus = 0;
	public $frozenStatuses = array(1, 2, 3, 9);
	public $alwaysEditable = array('date_planned', 'external_uri');
	public $activeStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'change_type', 'label', 'fk_user_owner', 'date_planned', 'status');
	public $filterFields = array('change_type', 'fk_user_owner');
	public $statusDefs = array(
		0 => array('BeezicmsStatusProposed', 'status0'),
		1 => array('BeezicmsStatusApproved', 'status4'),
		2 => array('BeezicmsStatusImplemented', 'status3'),
		3 => array('BeezicmsStatusReviewed', 'status6'),
		9 => array('BeezicmsStatusRejected', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(3));

	/** @var mixed */
	public $change_type;
	/** @var mixed */
	public $label;
	/** @var mixed */
	public $purpose;
	/** @var mixed */
	public $consequences;
	/** @var mixed */
	public $integrity;
	/** @var mixed */
	public $resources;
	/** @var mixed */
	public $fk_user_owner;
	/** @var mixed */
	public $responsibilities;
	/** @var mixed */
	public $communication;
	/** @var mixed */
	public $effectiveness_monitoring;
	/** @var mixed */
	public $date_planned;
	/** @var mixed */
	public $date_done;
	/** @var mixed */
	public $review_result;
	/** @var mixed */
	public $external_uri;
	/** @var mixed */
	public $fk_nc;
	/** @var mixed */
	public $fk_mreview;
	/** @var mixed */
	public $fk_user_approve;
	/** @var mixed */
	public $date_approve;
	/** @var mixed */
	public $approval_comment;
	/** @var mixed */
	public $self_approved;
	/** @var mixed */
	public $self_approval_justification;
	/** @var mixed */
	public $fk_user_creat;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('system' => 'BeezicmsChangeSystem', 'operational' => 'BeezicmsChangeOperational');
		return array(
			'change_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_change_type', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'required' => 1, 'options' => $types),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'purpose' => array('type' => 'text', 'label' => 'BeezicmsField_purpose', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'consequences' => array('type' => 'text', 'label' => 'BeezicmsField_change_consequences', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'integrity' => array('type' => 'text', 'label' => 'BeezicmsField_integrity', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'resources' => array('type' => 'text', 'label' => 'BeezicmsField_resources', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'responsibilities' => array('type' => 'text', 'label' => 'BeezicmsField_responsibilities', 'enabled' => 1, 'position' => 85, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'communication' => array('type' => 'text', 'label' => 'BeezicmsField_communication', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'effectiveness_monitoring' => array('type' => 'text', 'label' => 'BeezicmsField_effectiveness_monitoring', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_planned' => array('type' => 'date', 'label' => 'BeezicmsField_date_planned', 'enabled' => 1, 'position' => 110, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'date_done' => array('type' => 'date', 'label' => 'BeezicmsField_date_done', 'enabled' => 1, 'position' => 120, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'review_result' => array('type' => 'text', 'label' => 'BeezicmsField_review_result', 'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'textarea'),
			'external_uri' => array('type' => 'varchar(512)', 'label' => 'BeezicmsField_external_uri', 'enabled' => 1, 'position' => 140, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_nc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_nc', 'enabled' => 1, 'position' => 150, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_nc', 'objlabel' => 'description'),
			'fk_mreview' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_mreview', 'enabled' => 1, 'position' => 160, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_mreview', 'objlabel' => 'label'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 200, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 201, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 202, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 203, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 204, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The external link is a web address; the origins, when given, exist.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$uri = trim((string) $this->external_uri);
		if ($uri !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $uri)) {
			return 'BeezicmsErrorBadUri';
		}
		foreach (array('fk_nc' => 'beezicms_nc', 'fk_mreview' => 'beezicms_mreview') as $f => $table) {
			if ((int) $this->$f > 0) {
				$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX.$table." WHERE rowid = ".(int) $this->$f." AND entity IN (".getEntity($table).")");
				if (!$r || !$this->db->fetch_object($r)) {
					return 'BeezicmsErrorNotFound';
				}
			}
		}
		return '';
	}

	/**
	 * Approval (clause 6.3): a change to the management system cannot be approved without its purpose and its consequences (CH1);
	 * the separation of duties of the module applies as everywhere.
	 *
	 * @param  User   $user          User (right approve)
	 * @param  string $comment       Comment
	 * @param  string $justification Written justification of a self-approval
	 * @return int
	 */
	public function approve($user, $comment = '', $justification = '')
	{
		if ($this->change_type === 'system' && (trim((string) $this->purpose) === '' || trim((string) $this->consequences) === '')) {
			return $this->fail('BeezicmsErrorChangePurpose');
		}
		return parent::approve($user, $comment, $justification);
	}

	/**
	 * Approved to implemented: the date it was done (today by default).
	 *
	 * @param  User $user User (right write)
	 * @param  int  $date Date done (0 = today)
	 * @return int
	 */
	public function implement($user, int $date = 0)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 1) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		$d = $date > 0 ? $date : dol_now();
		$this->pendingColumnsSql = ", date_done = '".$this->db->idate($d)."'";
		$r = $this->changeStatus($user, 2, 'IMPLEMENT', '', array(array('field' => 'date_done', 'old' => null, 'new' => $d)));
		$this->pendingColumnsSql = '';
		if ($r > 0) {
			$this->date_done = $d;
		}
		return $r;
	}

	/**
	 * Implemented to reviewed: the result of reviewing the change, after its implementation (effectiveness of the change).
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $result Result of the review
	 * @return int
	 */
	public function reviewChange($user, string $result)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 2) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (trim($result) === '') {
			return $this->fail('BeezicmsErrorChangeReview');
		}
		$this->pendingColumnsSql = ", review_result = '".$this->db->escape(trim($result))."'";
		$r = $this->changeStatus($user, 3, 'REVIEW', '', array(array('field' => 'review_result', 'old' => null, 'new' => trim($result))));
		$this->pendingColumnsSql = '';
		if ($r > 0) {
			$this->review_result = trim($result);
		}
		return $r;
	}

	/**
	 * Creates a proposed change from a nonconformity or a management review, linked to it (CH2).
	 *
	 * @param  DoliDB $db     Database
	 * @param  User   $user   User (right write)
	 * @param  string $origin 'nc' or 'mreview'
	 * @param  int    $id     Origin id
	 * @param  string $label  Label of the change (empty = taken from the origin)
	 * @return BeezicmsChange|null The new change, or null with the error in $GLOBALS['beezicmsChangeError']
	 */
	public static function createFrom(DoliDB $db, $user, string $origin, int $id, string $label = '')
	{
		$c = new self($db);
		if ($origin === 'nc') {
			$r = $db->query("SELECT description, fk_user_owner FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE rowid = ".(int) $id." AND entity IN (".getEntity('beezicms_nc').")");
			$o = $r ? $db->fetch_object($r) : null;
			if (!$o) {
				$c->error = 'BeezicmsErrorNotFound';
				return null;
			}
			$c->fk_nc = $id;
			$c->label = trim($label) !== '' ? trim($label) : dol_trunc((string) $o->description, 120);
			$c->purpose = (string) $o->description;
			$c->fk_user_owner = (int) $o->fk_user_owner > 0 ? (int) $o->fk_user_owner : (int) $user->id;
		} elseif ($origin === 'mreview') {
			$r = $db->query("SELECT ref, label, fk_user_chair FROM ".MAIN_DB_PREFIX."beezicms_mreview WHERE rowid = ".(int) $id." AND entity IN (".getEntity('beezicms_mreview').")");
			$o = $r ? $db->fetch_object($r) : null;
			if (!$o) {
				$c->error = 'BeezicmsErrorNotFound';
				return null;
			}
			$c->fk_mreview = $id;
			$c->label = trim($label) !== '' ? trim($label) : dol_trunc('Change decided in '.(string) $o->ref, 120);
			$c->fk_user_owner = (int) $o->fk_user_chair > 0 ? (int) $o->fk_user_chair : (int) $user->id;
		} else {
			$c->error = 'BeezicmsErrorNotFound';
			return null;
		}
		$c->change_type = 'system';
		if ($c->create($user) < 0) {
			return null;
		}
		return $c;
	}

	/**
	 * Adds an implementation action (type change) linked to this change.
	 *
	 * @param  User   $user  User (right write)
	 * @param  string $label Action
	 * @param  int    $owner Owner
	 * @param  int    $due   Due date
	 * @return int
	 */
	public function addAction($user, string $label, int $owner, int $due)
	{
		if ($this->isFrozen() && (int) $this->status !== 1 && (int) $this->status !== 2) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$a = new BeezicmsAction($this->db);
		$a->action_type = 'change';
		$a->label = $label;
		$a->fk_user_owner = $owner;
		$a->date_due = $due;
		$a->fk_change = (int) $this->id;
		$id = $a->create($user);
		return $id < 0 ? $this->fail($a->error) : $id;
	}

	/**
	 * @return list<object> Actions of this change (rowid, ref, label, status, fk_user_owner, date_due)
	 */
	public function actions(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, label, status, fk_user_owner, date_due FROM ".MAIN_DB_PREFIX."beezicms_action WHERE fk_change = ".(int) $this->id." AND entity IN (".getEntity('beezicms_action').") ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Changes started from a nonconformity or a management review.
	 *
	 * @param  DoliDB $db     Database
	 * @param  string $origin 'nc' or 'mreview'
	 * @param  int    $id     Origin id
	 * @return list<object>   rowid, ref, label, status
	 */
	public static function forOrigin(DoliDB $db, string $origin, int $id): array
	{
		$out = array();
		$col = $origin === 'nc' ? 'fk_nc' : 'fk_mreview';
		$r = $db->query("SELECT rowid, ref, label, status FROM ".MAIN_DB_PREFIX."beezicms_change WHERE ".$col." = ".(int) $id." AND entity IN (".getEntity('beezicms_change').") ORDER BY rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * The change log as CSV (CH3), one row per change with its decision and review.
	 *
	 * @param  DoliDB $db Database
	 * @return string
	 */
	public static function exportCsv(DoliDB $db): string
	{
		global $langs;
		$cols = array('ref', 'change_type', 'label', 'purpose', 'consequences', 'integrity', 'resources', 'owner', 'responsibilities', 'communication', 'effectiveness_monitoring', 'date_planned', 'date_done', 'review_result', 'external_uri', 'origin_nc', 'origin_mreview', 'approved_by', 'date_approve', 'self_approved', 'status');
		$h = fopen('php://temp', 'r+');
		fputcsv($h, $cols);
		$sql = "SELECT c.*, nc.ref AS ncref, mr.ref AS mrref, uo.login AS owner_login, ua.login AS approver_login FROM ".MAIN_DB_PREFIX."beezicms_change c"
			." LEFT JOIN ".MAIN_DB_PREFIX."beezicms_nc nc ON nc.rowid = c.fk_nc LEFT JOIN ".MAIN_DB_PREFIX."beezicms_mreview mr ON mr.rowid = c.fk_mreview"
			." LEFT JOIN ".MAIN_DB_PREFIX."user uo ON uo.rowid = c.fk_user_owner LEFT JOIN ".MAIN_DB_PREFIX."user ua ON ua.rowid = c.fk_user_approve"
			." WHERE c.entity IN (".getEntity('beezicms_change').") ORDER BY c.rowid";
		$r = $db->query($sql);
		$day = static function ($v) use ($db): string {
			return $v ? dol_print_date($db->jdate($v), '%Y-%m-%d') : '';
		};
		while ($r && ($o = $db->fetch_object($r))) {
			fputcsv($h, array_map('beezicmsCsvSafe', array($o->ref, $o->change_type, $o->label, $o->purpose, $o->consequences, $o->integrity, $o->resources, $o->owner_login, $o->responsibilities, $o->communication, $o->effectiveness_monitoring, $day($o->date_planned), $day($o->date_done), $o->review_result, $o->external_uri, $o->ncref, $o->mrref, $o->approver_login, $o->date_approve ? dol_print_date($db->jdate($o->date_approve), '%Y-%m-%d %H:%M') : '', (int) $o->self_approved, (int) $o->status)));
		}
		rewind($h);
		$csv = (string) stream_get_contents($h);
		fclose($h);
		return $csv;
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		if ($this->can($user, 'write') && $st === 1) {
			$out[] = array('action' => 'implement', 'label' => 'BeezicmsChangeImplement', 'css' => 'butAction', 'fields' => array(array('date', 'date', 'BeezicmsField_date_done', 0)));
		}
		if ($this->can($user, 'write') && $st === 2) {
			$out[] = array('action' => 'reviewchange', 'label' => 'BeezicmsChangeReview', 'css' => 'butAction', 'fields' => array(array('result', 'text', 'BeezicmsField_review_result', 1)));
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
			case 'implement':
				return $this->implement($user, (int) ($args['date'] ?? 0));
			case 'reviewchange':
				return $this->reviewChange($user, (string) ($args['result'] ?? ''));
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
