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
 * \file    class/beezicmsaction.class.php
 * \ingroup beezicms
 * \brief   Generic actions of the management system (spec 6.11): risk treatment, corrective, improvement... One table so that
 *          the dashboard, the reminders and the management review see all of them. Status: 0 to do, 1 in progress, 2 done
 *          (a result is required), 3 verified, 9 cancelled (a reason is required).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Action with an owner and a due date.
 */
class BeezicmsAction extends BeezicmsCommonObject
{
	public $element = 'beezicms_action';
	public $table_element = 'beezicms_action';
	public $picto = 'fa-tasks';
	public $family = 'improvement';
	public $refPrefix = 'ACT';
	public $initialStatus = 0;
	public $frozenStatuses = array(3, 9);
	public $titleField = 'label';
	public $listFields = array('ref', 'action_type', 'label', 'fk_user_owner', 'date_due', 'status');
	public $filterFields = array('action_type', 'fk_user_owner', 'fk_risk', 'fk_rtp');
	public $statusDefs = array(
		0 => array('BeezicmsStatusToDo', 'status0'),
		1 => array('BeezicmsStatusInProgress', 'status1'),
		2 => array('BeezicmsStatusDone', 'status4'),
		3 => array('BeezicmsStatusVerified', 'status6'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 2, 9), 1 => array(0, 2, 9), 2 => array(1, 3, 9), 3 => array(), 9 => array());

	/** @var string|null */
	public $action_type;
	/** @var string|null */
	public $label;
	/** @var string|null */
	public $description;
	/** @var int|string|null */
	public $fk_risk;
	/** @var int|string|null */
	public $fk_rtp;
	/** @var int|string|null */
	public $fk_nc;
	/** @var int|string|null */
	public $fk_finding;
	/** @var int|string|null */
	public $fk_mreview;
	/** @var int|string|null */
	public $fk_objective;
	/** @var int|string|null */
	public $fk_change;
	/** @var int|string|null */
	public $fk_incident;
	/** @var int|string|null */
	public $fk_requirement;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var int|string|null */
	public $date_due;
	/** @var int|string|null */
	public $date_done;
	/** @var string|null */
	public $result;
	/** @var int|string|null */
	public $fk_project_task;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('risk_treatment' => 'BeezicmsActionRiskTreatment', 'corrective' => 'BeezicmsActionCorrective', 'improvement' => 'BeezicmsActionImprovement', 'mr_output' => 'BeezicmsActionMrOutput', 'objective' => 'BeezicmsActionObjective', 'change' => 'BeezicmsActionChange', 'incident_followup' => 'BeezicmsActionIncident', 'audit_followup' => 'BeezicmsActionAudit', 'other' => 'BeezicmsLegalOther');
		$f = array(
			'action_type' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_action_type', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $types, 'required' => 1),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'fk_risk' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_risk', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_risk'),
			'fk_rtp' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_rtp', 'enabled' => 1, 'position' => 51, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_rtp'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_due' => array('type' => 'date', 'label' => 'BeezicmsField_date_due', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'date_done' => array('type' => 'date', 'label' => 'BeezicmsField_date_done', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'result' => array('type' => 'text', 'label' => 'BeezicmsField_result', 'enabled' => 1, 'position' => 72, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'textarea'),
			'fk_requirement' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_requirement', 'enabled' => 1, 'position' => 75, 'notnull' => -1, 'visible' => 0),
			'fk_project_task' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_project_task', 'enabled' => 1, 'position' => 76, 'notnull' => -1, 'visible' => 0),
		);
		foreach (array('fk_nc', 'fk_finding', 'fk_mreview', 'fk_objective', 'fk_change', 'fk_incident') as $i => $h) {
			$f[$h] = array('type' => 'integer', 'label' => 'BeezicmsField_'.$h, 'enabled' => 1, 'position' => 80 + $i, 'notnull' => -1, 'visible' => 0);
		}
		return $f;
	}

	/**
	 * A risk treatment action must point at a risk or a treatment plan (spec 6.11: at least one origin matching the type).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if ($this->action_type === 'risk_treatment' && (int) $this->fk_risk <= 0 && (int) $this->fk_rtp <= 0) {
			return 'BeezicmsErrorActionOrigin';
		}
		return '';
	}

	/**
	 * The owner may move his own action forward even without the write right (spec 9.3).
	 *
	 * @param  User   $user User
	 * @param  string $perm Permission
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		if (parent::can($user, $perm)) {
			return true;
		}
		return $perm === 'progress' && $user->hasRight('beezicms', 'improvement', 'read') && (int) $this->fk_user_owner === (int) $user->id;
	}

	/**
	 * @param  User $user User (owner or right write)
	 * @return int
	 */
	public function start($user)
	{
		if (!$this->can($user, 'progress')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return $this->changeStatus($user, 1, 'START');
	}

	/**
	 * Marks the action done: a result is required (AC2).
	 *
	 * @param  User   $user   User (owner or right write)
	 * @param  string $result What was done
	 * @return int
	 */
	public function complete($user, $result)
	{
		if (!$this->can($user, 'progress')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$result = trim((string) $result);
		if ($result === '') {
			return $this->fail('BeezicmsErrorActionResult');
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$this->pendingColumnsSql = ", date_done = '".$this->db->idate($today)."', result = '".$this->db->escape($result)."'";
		$res = $this->changeStatus($user, 2, 'DONE', '', array(array('field' => 'result', 'old' => null, 'new' => $result)));
		if ($res > 0) {
			$this->date_done = $today;
			$this->result = $result;
		}
		return $res;
	}

	/**
	 * Verification of a done action (right approve of the improvement family).
	 *
	 * @param  User $user User
	 * @return int
	 */
	public function verify($user)
	{
		if (!$user->hasRight('beezicms', 'improvement', 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return $this->changeStatus($user, 3, 'VERIFY');
	}

	/**
	 * Cancels an action with a reason.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function cancel($user, $reason)
	{
		return $this->withdraw($user, $reason);
	}

	/**
	 * Cancelling is withdrawing: status 9 with a reason.
	 *
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @return int
	 */
	public function withdraw($user, $reason)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, 9, 'CANCEL', (string) $reason);
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		if ($st === 0 && $this->can($user, 'progress')) {
			$out[] = array('action' => 'start', 'label' => 'BeezicmsActionStart', 'css' => 'butAction', 'fields' => array());
		}
		if (in_array($st, array(0, 1), true) && $this->can($user, 'progress')) {
			$out[] = array('action' => 'complete', 'label' => 'BeezicmsActionComplete', 'css' => 'butAction', 'fields' => array(array('result', 'text', 'BeezicmsField_result', 1)));
		}
		if ($st === 2 && $user->hasRight('beezicms', 'improvement', 'approve')) {
			$out[] = array('action' => 'verify', 'label' => 'BeezicmsActionVerify', 'css' => 'butAction', 'fields' => array());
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
			case 'start':
				return $this->start($user);
			case 'complete':
				return $this->complete($user, (string) ($args['result'] ?? ''));
			case 'verify':
				return $this->verify($user);
		}
		return parent::runWorkflow($action, $user, $args);
	}

	/**
	 * Whether the action is overdue (not done, not cancelled, due date passed).
	 *
	 * @return bool
	 */
	public function isOverdue(): bool
	{
		return in_array((int) $this->status, array(0, 1), true) && !empty($this->date_due) && (int) $this->date_due < dol_now();
	}
}
