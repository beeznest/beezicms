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
 * \file    class/beezicmsnc.class.php
 * \ingroup beezicms
 * \brief   Nonconformities and corrective actions (spec 6.10, clause 10.2): correct, find the cause, plan and carry out corrective
 *          actions, verify their effectiveness, keep the evidence. Status: 0 open, 1 corrected, 2 cause analysed, 3 action planned,
 *          4 actions done, 5 closed effective, 6 closed not effective (a follow-up can be opened), 9 cancelled.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsaction.class.php';

/**
 * Nonconformity.
 */
class BeezicmsNc extends BeezicmsCommonObject
{
	public $element = 'beezicms_nc';
	public $table_element = 'beezicms_nc';
	public $picto = 'fa-exclamation-circle';
	public $family = 'improvement';
	public $refPrefix = 'NC';
	public $initialStatus = 0;
	public $frozenStatuses = array(5, 6, 9);
	public $titleField = 'description';
	public $listFields = array('ref', 'source', 'description', 'severity', 'fk_user_owner', 'status');
	public $filterFields = array('source', 'severity', 'fk_user_owner', 'fk_soc');
	public $statusDefs = array(
		0 => array('BeezicmsStatusOpen', 'status0'),
		1 => array('BeezicmsStatusCorrected', 'status1'),
		2 => array('BeezicmsStatusCauseAnalysed', 'status3'),
		3 => array('BeezicmsStatusActionPlanned', 'status3'),
		4 => array('BeezicmsStatusActionsDone', 'status4'),
		5 => array('BeezicmsStatusClosedEffective', 'status6'),
		6 => array('BeezicmsStatusClosedNotEffective', 'status8'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 2, 9), 1 => array(2, 9), 2 => array(3, 4, 9), 3 => array(4, 9), 4 => array(5, 6, 9));

	/** @var string|null */
	public $source;
	/** @var int|string|null */
	public $fk_finding;
	/** @var int|string|null */
	public $fk_incident;
	/** @var int|string|null */
	public $fk_soc;
	/** @var int|string|null */
	public $fk_requirement;
	/** @var string|null */
	public $description;
	/** @var string|null */
	public $severity;
	/** @var string|null */
	public $correction;
	/** @var int|string|null */
	public $date_correction;
	/** @var string|null */
	public $consequences;
	/** @var string|null */
	public $root_cause_method;
	/** @var string|null */
	public $root_cause;
	/** @var string|null */
	public $similar_check;
	/** @var int|string|null */
	public $ca_needed;
	/** @var string|null */
	public $ca_needed_justification;
	/** @var string|null */
	public $effectiveness_criteria;
	/** @var int|string|null */
	public $date_effectiveness_due;
	/** @var string|null */
	public $effectiveness_result;
	/** @var string|null */
	public $effectiveness_evidence;
	/** @var int|string|null */
	public $fk_user_effectiveness;
	/** @var int|string|null */
	public $date_effectiveness_check;
	/** @var int|string|null */
	public $system_change_needed;
	/** @var int|string|null */
	public $fk_nc_origin;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var int|string|null */
	public $date_creation;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$sev = array('major' => 'BeezicmsSeverityMajor', 'minor' => 'BeezicmsSeverityMinor');
		$meth = array('five_whys' => 'BeezicmsRcFiveWhys', 'fishbone' => 'BeezicmsRcFishbone', 'fault_tree' => 'BeezicmsRcFaultTree', 'other' => 'BeezicmsLegalOther');
		return array(
			'source' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_source', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'nc_source', 'required' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'severity' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_severity', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $sev),
			'fk_soc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'correction' => array('type' => 'text', 'label' => 'BeezicmsField_correction', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_correction' => array('type' => 'date', 'label' => 'BeezicmsField_date_correction', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'consequences' => array('type' => 'text', 'label' => 'BeezicmsField_consequences', 'enabled' => 1, 'position' => 72, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'root_cause_method' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_root_cause_method', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => $meth),
			'root_cause' => array('type' => 'text', 'label' => 'BeezicmsField_root_cause', 'enabled' => 1, 'position' => 81, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'similar_check' => array('type' => 'text', 'label' => 'BeezicmsField_similar_check', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'ca_needed' => array('type' => 'smallint', 'label' => 'BeezicmsField_ca_needed', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno', 'default' => '1'),
			'ca_needed_justification' => array('type' => 'text', 'label' => 'BeezicmsField_ca_needed_justification', 'enabled' => 1, 'position' => 91, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'effectiveness_criteria' => array('type' => 'text', 'label' => 'BeezicmsField_effectiveness_criteria', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_effectiveness_due' => array('type' => 'date', 'label' => 'BeezicmsField_date_effectiveness_due', 'enabled' => 1, 'position' => 101, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'effectiveness_result' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_effectiveness_result', 'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'select', 'options' => array('effective' => 'BeezicmsEffective', 'not_effective' => 'BeezicmsNotEffective')),
			'effectiveness_evidence' => array('type' => 'text', 'label' => 'BeezicmsField_effectiveness_evidence', 'enabled' => 1, 'position' => 111, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'textarea'),
			'fk_user_effectiveness' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_effectiveness', 'enabled' => 1, 'position' => 112, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'user'),
			'date_effectiveness_check' => array('type' => 'date', 'label' => 'BeezicmsField_date_effectiveness_check', 'enabled' => 1, 'position' => 113, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'system_change_needed' => array('type' => 'smallint', 'label' => 'BeezicmsField_system_change_needed', 'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno', 'default' => '0'),
			'fk_nc_origin' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_nc_origin', 'enabled' => 1, 'position' => 121, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'object', 'objtable' => 'beezicms_nc', 'objlabel' => 'description'),
			'fk_finding' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_finding', 'enabled' => 1, 'position' => 130, 'notnull' => -1, 'visible' => 0),
			'fk_incident' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_incident', 'enabled' => 1, 'position' => 131, 'notnull' => -1, 'visible' => 0),
			'fk_requirement' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_requirement', 'enabled' => 1, 'position' => 132, 'notnull' => -1, 'visible' => 0),
		);
	}

	/**
	 * Skipping the corrective action (ca_needed = no) needs its justification.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if ($this->ca_needed !== null && $this->ca_needed !== '' && (int) $this->ca_needed === 0 && trim((string) $this->ca_needed_justification) === '') {
			return 'BeezicmsErrorNcJustification';
		}
		return '';
	}

	/**
	 * @return list<object> Corrective actions (not cancelled): rowid, ref, label, status, fk_user_owner, date_due
	 */
	public function correctiveActions(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, label, status, fk_user_owner, date_due FROM ".MAIN_DB_PREFIX."beezicms_action WHERE fk_nc = ".(int) $this->id." AND status <> 9 AND entity IN (".getEntity('beezicms_action').") ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Creates a corrective action of this nonconformity.
	 *
	 * @param  User   $user    User (right write)
	 * @param  string $label   What to do
	 * @param  int    $ownerId Owner
	 * @param  int    $due     Due date (timestamp)
	 * @return int             Id of the action, or -1
	 */
	public function addCorrectiveAction($user, string $label, int $ownerId, int $due)
	{
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$a = new BeezicmsAction($this->db);
		$a->action_type = 'corrective';
		$a->label = $label;
		$a->fk_user_owner = $ownerId;
		$a->date_due = $due;
		$a->fk_nc = (int) $this->id;
		$id = $a->create($user);
		return $id < 0 ? $this->fail($a->error) : $id;
	}

	/**
	 * @return int Days since the nonconformity was opened
	 */
	public function ageDays(): int
	{
		$r = $this->db->query("SELECT date_creation FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) floor((dol_now() - (int) $this->db->jdate($o->date_creation)) / 86400) : 0;
	}

	/**
	 * Open nonconformities by age band (NC3): under 30 days, 30 to 90, over 90.
	 *
	 * @param  DoliDB $db Database
	 * @return array{lt30:int,mid:int,gt90:int}
	 */
	public static function ageBands(DoliDB $db): array
	{
		$now = dol_now();
		$out = array('lt30' => 0, 'mid' => 0, 'gt90' => 0);
		$r = $db->query("SELECT date_creation FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE entity IN (".getEntity('beezicms_nc').") AND status IN (0, 1, 2, 3, 4)");
		while ($r && ($o = $db->fetch_object($r))) {
			$d = (int) floor(($now - (int) $db->jdate($o->date_creation)) / 86400);
			$out[$d < 30 ? 'lt30' : ($d <= 90 ? 'mid' : 'gt90')]++;
		}
		return $out;
	}

	/**
	 * Containment done: needs the correction text.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function recordCorrection($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $this->correction) === '') {
			return $this->fail('BeezicmsErrorNcCorrection');
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$this->pendingColumnsSql = ", date_correction = '".$this->db->idate($today)."'";
		$res = $this->changeStatus($user, 1, 'CORRECT');
		if ($res > 0) {
			$this->date_correction = $today;
		}
		return $res;
	}

	/**
	 * Cause analysed: the root cause is required unless no corrective action is needed (then its justification).
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function analyse($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$noCa = $this->ca_needed !== null && $this->ca_needed !== '' && (int) $this->ca_needed === 0;
		if (!$noCa && trim((string) $this->root_cause) === '') {
			return $this->fail('BeezicmsErrorNcRootCause');
		}
		if ($noCa && trim((string) $this->ca_needed_justification) === '') {
			return $this->fail('BeezicmsErrorNcJustification');
		}
		return $this->changeStatus($user, 2, 'ANALYSE');
	}

	/**
	 * Action planned: at least one corrective action must exist.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function planActions($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (count($this->correctiveActions()) === 0) {
			return $this->fail('BeezicmsErrorNcNeedAction');
		}
		return $this->changeStatus($user, 3, 'PLAN');
	}

	/**
	 * Actions done: every corrective action is done or verified (nothing to do when no corrective action is needed).
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function actionsDone($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$noCa = $this->ca_needed !== null && $this->ca_needed !== '' && (int) $this->ca_needed === 0;
		if (!$noCa) {
			$acts = $this->correctiveActions();
			if ($acts === array() || (int) $this->status !== 3) {
				return $this->fail('BeezicmsErrorNcNeedAction');
			}
			foreach ($acts as $a) {
				if (!in_array((int) $a->status, array(2, 3), true)) {
					return $this->fail('BeezicmsErrorNcActionsOpen');
				}
			}
		}
		return $this->changeStatus($user, 4, 'ACTIONS_DONE');
	}

	/**
	 * Verification of the effectiveness (NC1, NC2): a result, today as the check date and the user who checked are recorded.
	 * "Effective" closes the nonconformity as effective; "not effective" closes it as not effective, and a follow-up can be opened.
	 * The checker should not own a corrective action: that needs an explicit confirmation.
	 *
	 * @param  User   $user         User (right approve)
	 * @param  string $result       effective or not_effective
	 * @param  string $evidence     Evidence
	 * @param  bool   $confirmSame  Confirms that the checker owns a corrective action
	 * @return int
	 */
	public function verifyEffectiveness($user, string $result, string $evidence = '', bool $confirmSame = false)
	{
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!in_array($result, array('effective', 'not_effective'), true)) {
			return $this->fail('BeezicmsErrorNcResult');
		}
		foreach ($this->correctiveActions() as $a) {
			if ((int) $a->fk_user_owner === (int) $user->id && !$confirmSame) {
				return $this->fail('BeezicmsErrorNcCheckerSame');
			}
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$ev = trim($evidence) === '' ? 'NULL' : "'".$this->db->escape($evidence)."'";
		$this->pendingColumnsSql = ", effectiveness_result = '".$result."', effectiveness_evidence = ".$ev.", fk_user_effectiveness = ".(int) $user->id.", date_effectiveness_check = '".$this->db->idate($today)."'";
		$res = $this->changeStatus($user, $result === 'effective' ? 5 : 6, 'EFFECTIVENESS', $result, array(array('field' => 'effectiveness_result', 'old' => null, 'new' => $result), array('field' => 'fk_user_effectiveness', 'old' => null, 'new' => (int) $user->id)));
		if ($res > 0) {
			$this->effectiveness_result = $result;
			$this->fk_user_effectiveness = (int) $user->id;
			$this->date_effectiveness_check = $today;
			$this->effectiveness_evidence = trim($evidence) === '' ? null : $evidence;
		}
		return $res;
	}

	/**
	 * Opens a follow-up nonconformity for one closed as not effective (NC2), linked to it.
	 *
	 * @param  User $user User (right write)
	 * @return int        Id of the new nonconformity, or -1
	 */
	public function openFollowUp($user)
	{
		if ((int) $this->status !== 6) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE fk_nc_origin = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if ($o && (int) $o->n > 0) {
			return $this->fail('BeezicmsErrorNcFollowUpExists');
		}
		$n = new self($this->db);
		$n->source = $this->source;
		$n->description = $this->description;
		$n->severity = $this->severity;
		$n->fk_soc = $this->fk_soc;
		$n->fk_user_owner = $this->fk_user_owner;
		$n->fk_nc_origin = (int) $this->id;
		$n->fk_requirement = $this->fk_requirement;
		$id = $n->create($user);
		return $id < 0 ? $this->fail($n->error) : $id;
	}

	/**
	 * Cancelling needs a reason and is possible until the nonconformity is closed.
	 *
	 * @param  User   $user   User (right write)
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
		$w = $this->can($user, 'write');
		if ($w && $st === 0) {
			$out[] = array('action' => 'correct', 'label' => 'BeezicmsNcCorrect', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && in_array($st, array(0, 1), true)) {
			$out[] = array('action' => 'analyse', 'label' => 'BeezicmsNcAnalyse', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && $st === 2) {
			$out[] = array('action' => 'plan', 'label' => 'BeezicmsNcPlan', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && in_array($st, array(2, 3), true)) {
			$out[] = array('action' => 'actionsdone', 'label' => 'BeezicmsNcActionsDone', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 4 && $this->can($user, 'approve')) {
			$out[] = array('action' => 'verify', 'label' => 'BeezicmsNcVerify', 'css' => 'butAction', 'fields' => array(array('result', 'select', 'BeezicmsField_effectiveness_result', 1, array('effective' => 'BeezicmsEffective', 'not_effective' => 'BeezicmsNotEffective')), array('evidence', 'text', 'BeezicmsField_effectiveness_evidence', 0), array('confirm', 'check', 'BeezicmsNcCheckerConfirm', 0)));
		}
		if ($w && $st === 6) {
			$out[] = array('action' => 'followup', 'label' => 'BeezicmsNcFollowUp', 'css' => 'butAction', 'fields' => array());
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
			case 'correct':
				return $this->recordCorrection($user);
			case 'analyse':
				return $this->analyse($user);
			case 'plan':
				return $this->planActions($user);
			case 'actionsdone':
				return $this->actionsDone($user);
			case 'verify':
				return $this->verifyEffectiveness($user, (string) ($args['result'] ?? ''), (string) ($args['evidence'] ?? ''), !empty($args['confirm']));
			case 'followup':
				return $this->openFollowUp($user);
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
