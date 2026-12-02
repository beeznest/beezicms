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
 * \file    class/beezicmsrtp.class.php
 * \ingroup beezicms
 * \brief   Risk treatment plan (spec 6.5, ISO/IEC 27001 6.1.3): groups the treatment actions of the risks that are planned or treated,
 *          approved by the risk owners (one approval per owner) and then by the approver. Opportunities are excluded (RK6).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Risk treatment plan version.
 */
class BeezicmsRtp extends BeezicmsCommonObject
{
	public $element = 'beezicms_rtp';
	public $table_element = 'beezicms_rtp';
	public $picto = 'fa-clipboard-check';
	public $family = 'risk';
	public $refPrefix = 'RTP';
	public $approvable = true;
	public $versioned = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'label';
	public $listFields = array('ref', 'version', 'label', 'period_start', 'period_end', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(9), 3 => array(9));

	/** @var int|string|null */
	public $version;
	/** @var string|null */
	public $label;
	/** @var int|string|null */
	public $period_start;
	/** @var int|string|null */
	public $period_end;
	/** @var string|null */
	public $summary;
	/** @var int|string|null */
	public $fk_user_approve;
	/** @var int|string|null */
	public $date_approve;
	/** @var string|null */
	public $approval_comment;
	/** @var int|string|null */
	public $self_approved;
	/** @var string|null */
	public $self_approval_justification;
	/** @var int|string|null */
	public $fk_user_creat;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'version' => array('type' => 'integer', 'label' => 'BeezicmsField_version', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'default' => '1', 'noteditable' => 1, 'input' => 'number'),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'period_start' => array('type' => 'date', 'label' => 'BeezicmsField_period_start', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'period_end' => array('type' => 'date', 'label' => 'BeezicmsField_period_end', 'enabled' => 1, 'position' => 41, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'summary' => array('type' => 'text', 'label' => 'BeezicmsField_summary', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * Risks the plan covers: risks (not opportunities) that are treatment planned, treated or monitored (TP1, RK6).
	 *
	 * @return list<object> Rows: rowid, ref, label, status, fk_user_owner, residual_level, actions, actions_done, actions_open_overdue
	 */
	public function includedRisks(): array
	{
		$out = array();
		$now = $this->db->idate(dol_now());
		$sql = "SELECT k.rowid, k.ref, k.label, k.status, k.fk_user_owner, k.residual_level,";
		$sql .= " (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_action a WHERE a.fk_risk = k.rowid AND a.status <> 9) AS actions,";
		$sql .= " (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_action a WHERE a.fk_risk = k.rowid AND a.status IN (2, 3)) AS actions_done,";
		$sql .= " (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_action a WHERE a.fk_risk = k.rowid AND a.status IN (0, 1) AND a.date_due < '".$now."') AS actions_late";
		$sql .= " FROM ".MAIN_DB_PREFIX."beezicms_risk k WHERE k.entity IN (".getEntity('beezicms_risk').") AND k.kind = 'risk' AND k.status IN (2, 3, 4) ORDER BY k.rowid";
		$r = $this->db->query($sql);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * @return list<int> Distinct owners of the included risks
	 */
	public function owners(): array
	{
		$ids = array();
		foreach ($this->includedRisks() as $k) {
			if ((int) $k->fk_user_owner > 0) {
				$ids[(int) $k->fk_user_owner] = true;
			}
		}
		return array_keys($ids);
	}

	/**
	 * @return array<int,object> Owner approvals recorded for this plan, by user id
	 */
	public function ownerApprovals(): array
	{
		$out = array();
		$r = $this->db->query("SELECT fk_user, date_approve, comment FROM ".MAIN_DB_PREFIX."beezicms_rtp_approval WHERE fk_rtp = ".(int) $this->id);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[(int) $o->fk_user] = $o;
		}
		return $out;
	}

	/**
	 * @return list<int> Owners who have not approved yet (TP2)
	 */
	public function pendingOwners(): array
	{
		return array_values(array_diff($this->owners(), array_keys($this->ownerApprovals())));
	}

	/**
	 * A plan needs at least one risk to cover.
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		return count($this->includedRisks()) === 0 ? 'BeezicmsErrorRtpNoRisks' : '';
	}

	/**
	 * Approval of the plan by a risk owner (the plan must be in review). Every owner of an included risk must do it (TP2).
	 *
	 * @param  User   $user    Owner
	 * @param  string $comment Comment
	 * @return int
	 */
	public function ownerApprove($user, $comment = '')
	{
		global $conf;
		if ((int) $this->status !== 1) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (!in_array((int) $user->id, $this->owners(), true)) {
			return $this->fail('BeezicmsErrorRtpNotOwner');
		}
		if (isset($this->ownerApprovals()[(int) $user->id])) {
			return 0;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_rtp_approval (entity, fk_rtp, fk_user, date_approve, comment) VALUES (".(int) $conf->entity.", ".(int) $this->id.", ".(int) $user->id.", '".$this->db->idate(dol_now())."', ".($comment === '' ? 'NULL' : "'".$this->db->escape((string) $comment)."'").")");
		if (!$ok || $audit->record($user, $this->eventBase().'_OWNER_APPROVE', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'owner_approval', 'old' => null, 'new' => (int) $user->id)), (string) $comment) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * The plan is approved only when every risk owner concerned has approved it.
	 *
	 * @param  User   $user          Approver (right approve)
	 * @param  string $comment       Comment
	 * @param  string $justification Justification of a self-approval
	 * @return int
	 */
	public function approve($user, $comment = '', $justification = '')
	{
		if ((int) $this->status === 1 && $this->pendingOwners() !== array()) {
			return $this->fail('BeezicmsErrorRtpOwnersPending');
		}
		return parent::approve($user, $comment, $justification);
	}

	/**
	 * Other approved plans become superseded.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		global $conf;
		$r = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE entity = ".(int) $conf->entity." AND status = 2 AND rowid <> ".(int) $this->id);
		$rows = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = $o;
		}
		$audit = new BeezicmsAuditTrail($this->db);
		foreach ($rows as $o) {
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = 3 WHERE rowid = ".(int) $o->rowid)
				|| $audit->record($user, $this->eventBase().'_SUPERSEDE', (string) $this->element, (int) $o->rowid, (string) $o->ref, array(array('field' => 'status', 'old' => 2, 'new' => 3)), 'superseded by '.$this->ref) < 0) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Progress: actions done out of total over the included risks (TP3).
	 *
	 * @return array{total:int,done:int,late:int}
	 */
	public function progress(): array
	{
		$t = 0;
		$d = 0;
		$l = 0;
		foreach ($this->includedRisks() as $k) {
			$t += (int) $k->actions;
			$d += (int) $k->actions_done;
			$l += (int) $k->actions_late;
		}
		return array('total' => $t, 'done' => $d, 'late' => $l);
	}

	/**
	 * Approved by the top management group when one is configured (spec D6).
	 *
	 * @return bool
	 */
	public function requiresTopManagement(): bool
	{
		return true;
	}
}
