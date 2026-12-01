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
 * \file    class/beezicmsfinding.class.php
 * \ingroup beezicms
 * \brief   Finding of an audit (spec 6.9): major or minor nonconformity, observation, opportunity for improvement, positive point.
 *          A nonconformity finding raises a nonconformity automatically (IA3). Status: 0 draft, 1 confirmed, 2 handled, 9 withdrawn.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsnc.class.php';

/**
 * Finding of an audit.
 */
class BeezicmsFinding extends BeezicmsCommonObject
{
	public $element = 'beezicms_finding';
	public $table_element = 'beezicms_finding';
	public $picto = 'fa-search';
	public $family = 'audit';
	public $refPrefix = '';
	public $initialStatus = 0;
	public $titleField = 'statement';
	public $listFields = array('fk_audit', 'finding_type', 'statement', 'status');
	public $filterFields = array('fk_audit', 'finding_type');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusConfirmed', 'status1'),
		2 => array('BeezicmsStatusHandled', 'status4'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(), 9 => array());

	/** @var int|string|null */
	public $fk_audit;
	/** @var int|string|null */
	public $fk_auditcheck;
	/** @var string|null */
	public $finding_type;
	/** @var int|string|null */
	public $fk_requirement;
	/** @var string|null */
	public $statement;
	/** @var string|null */
	public $evidence;
	/** @var int|string|null */
	public $fk_nc;
	/** @var int|string|null */
	public $fk_action;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('nc_major' => 'BeezicmsFindingNcMajor', 'nc_minor' => 'BeezicmsFindingNcMinor', 'observation' => 'BeezicmsFindingObservation', 'ofi' => 'BeezicmsFindingOfi', 'positive' => 'BeezicmsFindingPositive');
		return array(
			'fk_audit' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_audit', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'noteditable' => 1, 'input' => 'object', 'objtable' => 'beezicms_audit', 'required' => 1),
			'finding_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_finding_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $types, 'required' => 1),
			'statement' => array('type' => 'text', 'label' => 'BeezicmsField_statement', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 1, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'evidence' => array('type' => 'text', 'label' => 'BeezicmsField_evidence', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_requirement' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_requirement', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 0),
			'fk_auditcheck' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_auditcheck', 'enabled' => 1, 'position' => 61, 'notnull' => -1, 'visible' => 0),
			'fk_nc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_nc', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'object', 'objtable' => 'beezicms_nc', 'objlabel' => 'description'),
			'fk_action' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_action', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => 0),
		);
	}

	/**
	 * @return object|null The audit row (status, fk_user_lead, ref)
	 */
	private function auditRow()
	{
		$r = $this->db->query("SELECT rowid, ref, status, fk_user_lead FROM ".MAIN_DB_PREFIX."beezicms_audit WHERE rowid = ".(int) $this->fk_audit." AND entity IN (".getEntity('beezicms_audit').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ?: null;
	}

	/**
	 * Findings of a reported or closed audit are frozen with it (IA4).
	 *
	 * @return bool
	 */
	public function isFrozen(): bool
	{
		$a = $this->auditRow();
		return ($a && in_array((int) $a->status, array(3, 4, 9), true)) || (int) $this->status === 2 || (int) $this->status === 9;
	}

	/**
	 * Findings are recorded while the audit is in progress (or being prepared).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$a = $this->auditRow();
		if (!$a) {
			return 'BeezicmsErrorNotFound';
		}
		if ($creating && !in_array((int) $a->status, array(1, 2), true)) {
			return 'BeezicmsErrorFindingAuditStatus';
		}
		return '';
	}

	/**
	 * A nonconformity finding raises a nonconformity, so the user must also be allowed to create one: checked before anything is written.
	 *
	 * @param  User   $user   User
	 * @param  string $origin Origin
	 * @return int
	 */
	public function create($user, $origin = 'ui')
	{
		if (in_array($this->finding_type, array('nc_major', 'nc_minor'), true) && !$user->hasRight('beezicms', 'improvement', 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return parent::create($user, $origin);
	}

	/**
	 * A nonconformity finding raises a nonconformity, in status open, with the source "internal audit" (IA3).
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function afterCreate($user): bool
	{
		if (!in_array($this->finding_type, array('nc_major', 'nc_minor'), true)) {
			return true;
		}
		$a = $this->auditRow();
		$nc = new BeezicmsNc($this->db);
		$nc->source = 'internal_audit';
		$nc->description = (string) $this->statement;
		$nc->severity = $this->finding_type === 'nc_major' ? 'major' : 'minor';
		$nc->fk_finding = (int) $this->id;
		$nc->fk_requirement = (int) $this->fk_requirement > 0 ? (int) $this->fk_requirement : null;
		$nc->fk_user_owner = $a && (int) $a->fk_user_lead > 0 ? (int) $a->fk_user_lead : (int) $user->id;
		$id = $nc->create($user);
		if ($id < 0) {
			$this->error = $nc->error;
			return false;
		}
		$this->fk_nc = $id;
		return (bool) $this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET fk_nc = ".$id." WHERE rowid = ".(int) $this->id);
	}

	/**
	 * Draft to confirmed.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function confirm($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return $this->changeStatus($user, 1, 'CONFIRM');
	}

	/**
	 * Handled: the nonconformity it raised is closed (or cancelled); for the other types a comment says how it was handled.
	 *
	 * @param  User   $user    User (right write)
	 * @param  string $comment How it was handled
	 * @return int
	 */
	public function markHandled($user, string $comment = '')
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->fk_nc > 0) {
			$r = $this->db->query("SELECT status FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE rowid = ".(int) $this->fk_nc);
			$o = $r ? $this->db->fetch_object($r) : null;
			if (!$o || !in_array((int) $o->status, array(5, 6, 9), true)) {
				return $this->fail('BeezicmsErrorFindingNcOpen');
			}
		} elseif (trim($comment) === '') {
			return $this->fail('BeezicmsErrorFindingHandledComment');
		}
		return $this->changeStatus($user, 2, 'HANDLED', $comment);
	}

	/**
	 * Withdrawing a finding needs a reason.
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
		return $this->changeStatus($user, 9, 'WITHDRAW', (string) $reason);
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$out = array();
		if ($this->can($user, 'write') && (int) $this->status === 0) {
			$out[] = array('action' => 'confirm', 'label' => 'BeezicmsFindingConfirm', 'css' => 'butAction', 'fields' => array());
		}
		if ($this->can($user, 'write') && (int) $this->status === 1) {
			$out[] = array('action' => 'handled', 'label' => 'BeezicmsFindingHandled', 'css' => 'butAction', 'fields' => array(array('comment', 'text', 'BeezicmsComment', 0)));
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
			case 'confirm':
				return $this->confirm($user);
			case 'handled':
				return $this->markHandled($user, (string) ($args['comment'] ?? ''));
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
