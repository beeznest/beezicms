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
 * \file    class/beezicmsauditprog.class.php
 * \ingroup beezicms
 * \brief   Internal audit programme (spec 6.9, clause 9.2.2): period, methods, responsibilities, how the importance of processes and
 *          earlier results were taken into account. Status: 0 draft, 1 approved, 2 in progress, 3 completed, 9 cancelled.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Audit programme of a period.
 */
class BeezicmsAuditProg extends BeezicmsCommonObject
{
	public $element = 'beezicms_auditprog';
	public $table_element = 'beezicms_auditprog';
	public $picto = 'fa-calendar-check';
	public $family = 'audit';
	public $refPrefix = 'AUP';
	public $approvable = true;
	public $hasReviewStep = false;
	public $approveFrom = 0;
	public $approveTo = 1;
	public $frozenStatuses = array(1, 2, 3);
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'period_start', 'period_end', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusApproved', 'status4'),
		2 => array('BeezicmsStatusInProgress', 'status1'),
		3 => array('BeezicmsStatusCompleted', 'status6'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(3, 9), 3 => array());

	/** @var string|null */
	public $label;
	/** @var int|string|null */
	public $period_start;
	/** @var int|string|null */
	public $period_end;
	/** @var string|null */
	public $methods;
	/** @var string|null */
	public $responsibilities;
	/** @var string|null */
	public $criteria_note;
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
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'period_start' => array('type' => 'date', 'label' => 'BeezicmsField_period_start', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'period_end' => array('type' => 'date', 'label' => 'BeezicmsField_period_end', 'enabled' => 1, 'position' => 31, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'methods' => array('type' => 'text', 'label' => 'BeezicmsField_methods', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'responsibilities' => array('type' => 'text', 'label' => 'BeezicmsField_responsibilities', 'enabled' => 1, 'position' => 41, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'criteria_note' => array('type' => 'text', 'label' => 'BeezicmsField_criteria_note', 'enabled' => 1, 'position' => 42, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The period must end after it starts.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		return ((int) $this->period_end < (int) $this->period_start) ? 'BeezicmsErrorPeriod' : '';
	}

	/**
	 * Audits planned in this programme, by planned date.
	 *
	 * @return list<object> Rows: rowid, ref, label, status, date_planned_start, date_planned_end, fk_user_lead
	 */
	public function audits(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, label, status, date_planned_start, date_planned_end, fk_user_lead FROM ".MAIN_DB_PREFIX."beezicms_audit WHERE fk_auditprog = ".(int) $this->id." AND entity IN (".getEntity('beezicms_audit').") ORDER BY date_planned_start, rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$out = array();
		if ($this->can($user, 'write') && (int) $this->status === 1) {
			$out[] = array('action' => 'start', 'label' => 'BeezicmsProgStart', 'css' => 'butAction', 'fields' => array());
		}
		if ($this->can($user, 'write') && (int) $this->status === 2) {
			$out[] = array('action' => 'complete', 'label' => 'BeezicmsProgComplete', 'css' => 'butAction', 'fields' => array());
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
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		switch ($action) {
			case 'start':
				return $this->changeStatus($user, 2, 'START');
			case 'complete':
				return $this->changeStatus($user, 3, 'COMPLETE');
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
