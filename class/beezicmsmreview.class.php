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
 * \file    class/beezicmsmreview.class.php
 * \ingroup beezicms
 * \brief   Management review (spec 6.12, clause 9.3): the inputs required by the standards in scope are assembled from the registers
 *          and frozen as snapshots; the discussion and the outputs are recorded; outputs that need work become actions with an owner
 *          and a due date. Status: 0 planned, 1 inputs assembled, 2 held, 3 approved (frozen), 9 cancelled.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsmreviewassembler.class.php';
require_once __DIR__.'/beezicmsaction.class.php';

/**
 * Management review of the management system.
 */
class BeezicmsMreview extends BeezicmsCommonObject
{
	public $element = 'beezicms_mreview';
	public $table_element = 'beezicms_mreview';
	public $picto = 'fa-users-cog';
	public $family = 'review';
	public $refPrefix = 'MR';
	public $hasFiles = true;
	public $approvable = true;
	public $hasReviewStep = false;
	public $approveFrom = 2;
	public $approveTo = 3;
	public $frozenStatuses = array(3, 9);
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'date_review', 'fk_user_chair', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusPlanned', 'status0'),
		1 => array('BeezicmsStatusInputsAssembled', 'status1'),
		2 => array('BeezicmsStatusHeld', 'status3'),
		3 => array('BeezicmsStatusApproved', 'status4'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(3, 9), 3 => array(), 9 => array());

	/** Output types. */
	public const OUTPUT_TYPES = array('improvement', 'change_needed', 'resource_need', 'decision', 'other');

	/** @var string|null */
	public $label;
	/** @var int|string|null */
	public $date_review;
	/** @var int|string|null */
	public $period_start;
	/** @var int|string|null */
	public $period_end;
	/** @var string|null */
	public $attendees;
	/** @var int|string|null */
	public $fk_user_chair;
	/** @var string|null */
	public $conclusion_suitability;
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
			'date_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_review', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'period_start' => array('type' => 'date', 'label' => 'BeezicmsField_period_start', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 3, 'input' => 'date'),
			'period_end' => array('type' => 'date', 'label' => 'BeezicmsField_period_end', 'enabled' => 1, 'position' => 41, 'notnull' => 1, 'visible' => 3, 'input' => 'date'),
			'attendees' => array('type' => 'text', 'label' => 'BeezicmsField_attendees', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_chair' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_chair', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'conclusion_suitability' => array('type' => 'text', 'label' => 'BeezicmsField_conclusion_suitability', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The period of the inputs defaults to the day after the previous approved review (or a year back) up to the date of this review.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		if (empty($this->period_end)) {
			$this->period_end = !empty($this->date_review) ? (int) $this->date_review : $today;
		}
		if (empty($this->period_start)) {
			$r = $this->db->query("SELECT MAX(date_review) AS d FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE status = 3 AND entity IN (".getEntity($this->element).")");
			$o = $r ? $this->db->fetch_object($r) : null;
			$prev = ($o && $o->d) ? (int) $this->db->jdate($o->d) : 0;
			$this->period_start = $prev > 0 ? $prev + 86400 : $today - 365 * 86400;
		}
	}

	/**
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		return ((int) $this->period_end < (int) $this->period_start) ? 'BeezicmsErrorPeriod' : '';
	}

	/**
	 * Standards the review serves: its tags, or every active standard that is not a pseudo-standard.
	 *
	 * @return list<int>
	 */
	public function servedStandards(): array
	{
		$tags = $this->getStandards();
		if ($tags) {
			return $tags;
		}
		$out = array();
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND status = 1 AND is_pseudo = 0");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = (int) $o->rowid;
		}
		return $out;
	}

	/**
	 * The required inputs: one per input code of the served standards, the standards listed next to it (MR2).
	 *
	 * @return array<string,array{code:string,label:string,source:string,standards:string,position:int}>
	 */
	public function requiredInputs(): array
	{
		$std = $this->servedStandards();
		$out = array();
		if (!$std) {
			return $out;
		}
		$r = $this->db->query("SELECT d.input_code, d.label, d.data_source, d.position, s.code, s.edition, q.req_key FROM ".MAIN_DB_PREFIX."beezicms_mr_input_def d INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = d.fk_standard LEFT JOIN ".MAIN_DB_PREFIX."beezicms_requirement q ON q.rowid = d.fk_requirement WHERE d.fk_standard IN (".implode(',', array_map('intval', $std)).") ORDER BY d.position, d.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$c = (string) $o->input_code;
			$tag = $o->code.' '.$o->edition.($o->req_key ? ' '.$o->req_key : '');
			if (!isset($out[$c])) {
				$out[$c] = array('code' => $c, 'label' => (string) $o->label, 'source' => (string) $o->data_source, 'standards' => $tag, 'position' => (int) $o->position);
			} else {
				$out[$c]['standards'] .= '; '.$tag;
			}
		}
		return $out;
	}

	/**
	 * @return list<object> Inputs of the review (rowid, input_code, standards_list, snapshot_json, snapshot_sha256, discussion, position)
	 */
	public function inputs(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, input_code, standards_list, snapshot_json, snapshot_sha256, discussion, position FROM ".MAIN_DB_PREFIX."beezicms_mrinput WHERE fk_mreview = ".(int) $this->id." ORDER BY position, rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Assembles the inputs (MR1): one frozen snapshot per required input. Doing it again before the meeting replaces the snapshots
	 * (the discussion already typed is kept) and is logged. Status planned moves to "inputs assembled".
	 *
	 * @param  User $user User (right write)
	 * @return int        Number of inputs, or -1
	 */
	public function assemble($user)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!in_array((int) $this->status, array(0, 1), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		$required = $this->requiredInputs();
		if (!$required) {
			return $this->fail('BeezicmsErrorMrNoStandard');
		}
		$kept = array();
		foreach ($this->inputs() as $i) {
			$kept[(string) $i->input_code] = (string) $i->discussion;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$diff = array();
		$ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_mrinput WHERE fk_mreview = ".(int) $this->id);
		foreach ($required as $c => $def) {
			if (!$ok) {
				break;
			}
			$snap = BeezicmsMreviewAssembler::snapshot($this->db, $def['source'], (int) $this->period_start, (int) $this->period_end, (int) $this->id);
			$json = beezicmsCanonicalJson($snap);
			$sha = hash('sha256', $json);
			$disc = $kept[$c] ?? '';
			$ok = $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_mrinput (entity, fk_mreview, input_code, standards_list, snapshot_json, snapshot_sha256, discussion, position, date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", ".(int) $this->id.", '".$this->db->escape($c)."', '".$this->db->escape($def['standards'])."', '".$this->db->escape($json)."', '".$sha."', ".($disc === '' ? 'NULL' : "'".$this->db->escape($disc)."'").", ".(int) $def['position'].", '".$this->db->idate(dol_now())."', ".(int) $user->id.", 1)");
			$diff[] = array('field' => 'input_'.$c, 'old' => null, 'new' => substr($sha, 0, 16));
		}
		if (!$ok) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		if ((int) $this->status === 0) {
			if ($this->changeStatus($user, 1, 'ASSEMBLE', '', $diff) < 0) {
				$this->db->rollback();
				return -1;
			}
		} elseif ($audit->record($user, $this->eventBase().'_ASSEMBLE', (string) $this->element, (int) $this->id, (string) $this->ref, $diff, 'again') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return count($required);
	}

	/**
	 * Saves what was said about an input during the meeting.
	 *
	 * @param  User   $user       User (right write)
	 * @param  int    $inputId    Input id
	 * @param  string $discussion Text
	 * @return int
	 */
	public function saveDiscussion($user, int $inputId, string $discussion)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$r = $this->db->query("SELECT input_code, discussion FROM ".MAIN_DB_PREFIX."beezicms_mrinput WHERE rowid = ".$inputId." AND fk_mreview = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if (!$o) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$discussion = trim($discussion);
		if ($discussion === (string) $o->discussion) {
			return 0;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_mrinput SET discussion = ".($discussion === '' ? 'NULL' : "'".$this->db->escape($discussion)."'").", fk_user_modif = ".(int) $user->id." WHERE rowid = ".$inputId)
			|| $audit->record($user, $this->eventBase().'_DISCUSSION', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'discussion_'.$o->input_code, 'old' => $o->discussion, 'new' => $discussion)), '') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @return list<object> Outputs (rowid, output_type, description, fk_action, ref, owner, due, action_status)
	 */
	public function outputs(): array
	{
		$out = array();
		$r = $this->db->query("SELECT o.rowid, o.output_type, o.description, o.fk_action, a.ref, a.fk_user_owner, a.date_due, a.status AS action_status FROM ".MAIN_DB_PREFIX."beezicms_mroutput o LEFT JOIN ".MAIN_DB_PREFIX."beezicms_action a ON a.rowid = o.fk_action WHERE o.fk_mreview = ".(int) $this->id." ORDER BY o.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Adds an output. An improvement, a needed change or a resource need becomes an action with an owner and a due date (MR3): both
	 * are required for these types.
	 *
	 * @param  User   $user        User (right write)
	 * @param  string $type        improvement, change_needed, resource_need, decision or other
	 * @param  string $description What was decided
	 * @param  int    $ownerId     Owner of the action
	 * @param  int    $due         Due date (timestamp)
	 * @return int                 Id of the output, or -1
	 */
	public function addOutput($user, string $type, string $description, int $ownerId = 0, int $due = 0)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		if (!in_array($type, self::OUTPUT_TYPES, true) || trim($description) === '') {
			return $this->fail('BeezicmsErrorMrOutput');
		}
		$needsAction = in_array($type, array('improvement', 'change_needed', 'resource_need'), true);
		if ($needsAction && ($ownerId <= 0 || $due <= 0)) {
			return $this->fail('BeezicmsErrorMrOutputAction');
		}
		$this->db->begin();
		$actionId = 0;
		if ($needsAction) {
			$a = new BeezicmsAction($this->db);
			$a->action_type = 'mr_output';
			$a->label = dol_trunc(trim($description), 200);
			$a->description = trim($description);
			$a->fk_user_owner = $ownerId;
			$a->date_due = $due;
			$a->fk_mreview = (int) $this->id;
			$actionId = $a->create($user);
			if ($actionId < 0) {
				$this->db->rollback();
				return $this->fail($a->error);
			}
		}
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_mroutput (entity, fk_mreview, output_type, description, fk_action, date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", ".(int) $this->id.", '".$this->db->escape($type)."', '".$this->db->escape(trim($description))."', ".($actionId > 0 ? $actionId : 'NULL').", '".$this->db->idate(dol_now())."', ".(int) $user->id.", 1)");
		$id = $ok ? (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_mroutput') : 0;
		if (!$ok || $audit->record($user, $this->eventBase().'_OUTPUT_ADD', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'output_'.$type, 'old' => null, 'new' => trim($description))), '') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return $id;
	}

	/**
	 * The meeting took place: inputs must have been assembled.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function markHeld($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (count($this->inputs()) === 0) {
			return $this->fail('BeezicmsErrorMrNoInputs');
		}
		return $this->changeStatus($user, 2, 'HELD');
	}

	/**
	 * Approval: the conclusion is written (MR4), every required input is present and none is empty, and every output that needs work
	 * has its action with an owner and a due date (MR3). Then the standard approval rules apply (separation of duties).
	 *
	 * @param  User   $user          Approver (right approve)
	 * @param  string $comment       Comment
	 * @param  string $justification Justification of a self-approval
	 * @return int
	 */
	public function approve($user, $comment = '', $justification = '')
	{
		if ((int) $this->status === $this->approveFrom) {
			if (trim((string) $this->conclusion_suitability) === '') {
				return $this->fail('BeezicmsErrorMrConclusion');
			}
			$have = array();
			foreach ($this->inputs() as $i) {
				$snap = json_decode((string) $i->snapshot_json, true);
				if (!is_array($snap) || $snap === array()) {
					return $this->fail('BeezicmsErrorMrInputEmpty');
				}
				$have[(string) $i->input_code] = true;
			}
			foreach ($this->requiredInputs() as $c => $d) {
				if (!isset($have[$c])) {
					return $this->fail('BeezicmsErrorMrInputMissing');
				}
			}
			foreach ($this->outputs() as $o) {
				if (in_array((string) $o->output_type, array('improvement', 'change_needed', 'resource_need'), true) && ((int) $o->fk_action <= 0 || (int) $o->fk_user_owner <= 0 || empty($o->date_due))) {
					return $this->fail('BeezicmsErrorMrOutputAction');
				}
			}
		}
		return parent::approve($user, $comment, $justification);
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		$w = $this->can($user, 'write');
		if ($w && in_array($st, array(0, 1), true)) {
			$out[] = array('action' => 'assemble', 'label' => $st === 0 ? 'BeezicmsMrAssemble' : 'BeezicmsMrReassemble', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && $st === 1) {
			$out[] = array('action' => 'held', 'label' => 'BeezicmsMrHeld', 'css' => 'butAction', 'fields' => array());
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
			case 'assemble':
				return $this->assemble($user);
			case 'held':
				return $this->markHeld($user);
		}
		return parent::runWorkflow($action, $user, $args);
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
