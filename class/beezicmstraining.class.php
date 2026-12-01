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
 * \file    class/beezicmstraining.class.php
 * \ingroup beezicms
 * \brief   Training and awareness sessions with their attendees and effectiveness evaluation (spec 6.13, clauses 7.2 and 7.3).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmstraininguser.class.php';

/**
 * Training session: planned, done, effectiveness evaluated (or cancelled).
 */
class BeezicmsTraining extends BeezicmsCommonObject
{
	public $element = 'beezicms_training';
	public $table_element = 'beezicms_training';
	public $picto = 'fa-chalkboard-teacher';
	public $family = 'people';
	public $refPrefix = 'TRN';
	public $hasFiles = true;
	public $initialStatus = 0;
	public $frozenStatuses = array(2, 9);
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'training_type', 'date_training', 'fk_user_owner', 'status');
	public $filterFields = array('training_type', 'fk_user_owner');
	public $statusDefs = array(
		0 => array('BeezicmsStatusPlanned', 'status0'),
		1 => array('BeezicmsStatusDone', 'status4'),
		2 => array('BeezicmsStatusEffectivenessEvaluated', 'status6'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9));

	/** @var mixed */
	public $label;
	/** @var mixed */
	public $training_type;
	/** @var mixed */
	public $date_training;
	/** @var mixed */
	public $duration_hours;
	/** @var mixed */
	public $provider;
	/** @var mixed */
	public $fk_soc;
	/** @var mixed */
	public $content_summary;
	/** @var mixed */
	public $effectiveness_method;
	/** @var mixed */
	public $effectiveness_result;
	/** @var mixed */
	public $date_effectiveness;
	/** @var mixed */
	public $fk_user_owner;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('awareness' => 'BeezicmsTrainingAwareness', 'technical' => 'BeezicmsTrainingTechnical', 'onboarding' => 'BeezicmsTrainingOnboarding', 'external' => 'BeezicmsTrainingExternal');
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'training_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_training_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'required' => 1, 'options' => $types),
			'date_training' => array('type' => 'date', 'label' => 'BeezicmsField_date_training', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'duration_hours' => array('type' => 'double', 'label' => 'BeezicmsField_duration_hours', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'provider' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_provider', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_soc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc', 'enabled' => 1, 'position' => 65, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'content_summary' => array('type' => 'text', 'label' => 'BeezicmsField_content_summary', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'effectiveness_method' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_effectiveness_method', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'effectiveness_result' => array('type' => 'text', 'label' => 'BeezicmsField_effectiveness_result', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'textarea'),
			'date_effectiveness' => array('type' => 'date', 'label' => 'BeezicmsField_date_effectiveness', 'enabled' => 1, 'position' => 110, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * The duration is a positive number when given.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if ($this->duration_hours !== null && $this->duration_hours !== '') {
			$d = str_replace(',', '.', (string) $this->duration_hours);
			if (!is_numeric($d) || (float) $d < 0) {
				return 'BeezicmsErrorDuration';
			}
			$this->duration_hours = (float) $d;
		}
		return '';
	}

	/**
	 * Adds an attendee (a user or an external person).
	 *
	 * @param  User   $user     User (right write)
	 * @param  int    $uid      User id, or 0
	 * @param  string $external External name when not a user
	 * @return int
	 */
	public function addAttendee($user, int $uid, string $external = '')
	{
		$a = new BeezicmsTrainingUser($this->db);
		$a->fk_training = (int) $this->id;
		$a->fk_user = $uid > 0 ? $uid : null;
		$a->external_person = trim($external) !== '' ? trim($external) : null;
		$a->attended = 0;
		$id = $a->create($user);
		return $id < 0 ? $this->fail($a->error) : $id;
	}

	/**
	 * Records attendance and score of one attendee.
	 *
	 * @param  User   $user     User (right write)
	 * @param  int    $id       Attendee row
	 * @param  bool   $attended Attended
	 * @param  string $score    Score or result
	 * @return int
	 */
	public function setAttendance($user, int $id, bool $attended, string $score = '')
	{
		$a = new BeezicmsTrainingUser($this->db);
		if ($a->fetch($id) <= 0 || (int) $a->fk_training !== (int) $this->id) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$a->attended = $attended ? 1 : 0;
		$a->score = trim($score) !== '' ? trim($score) : null;
		$r = $a->update($user);
		return $r < 0 ? $this->fail($a->error) : $r;
	}

	/**
	 * @return list<object> Attendees (rowid, fk_user, external_person, attended, score)
	 */
	public function attendees(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, fk_user, external_person, attended, score FROM ".MAIN_DB_PREFIX."beezicms_training_user WHERE fk_training = ".(int) $this->id." AND entity IN (".getEntity('beezicms_training_user').") ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Planned to done: the date is set and at least one attendee attended.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function markDone($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorDenied');
		}
		if ((int) $this->status !== 0) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (empty($this->date_training)) {
			return $this->fail('BeezicmsErrorTrainingDate');
		}
		$n = 0;
		foreach ($this->attendees() as $a) {
			$n += (int) $a->attended;
		}
		if ($n < 1) {
			return $this->fail('BeezicmsErrorTrainingNoAttendee');
		}
		return $this->changeStatus($user, 1, 'DONE');
	}

	/**
	 * Done to effectiveness evaluated: a method (set on the record) and a result are required; the date is today.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $result Result of the evaluation
	 * @return int
	 */
	public function evaluate($user, string $result)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorDenied');
		}
		if ((int) $this->status !== 1) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (trim((string) $this->effectiveness_method) === '' || trim($result) === '') {
			return $this->fail('BeezicmsErrorEvaluationRequired');
		}
		$now = dol_now();
		$diff = array(array('field' => 'effectiveness_result', 'old' => $this->effectiveness_result, 'new' => trim($result)), array('field' => 'date_effectiveness', 'old' => $this->date_effectiveness, 'new' => $now));
		$this->pendingColumnsSql = ", effectiveness_result = '".$this->db->escape(trim($result))."', date_effectiveness = '".$this->db->idate($now)."'";
		$r = $this->changeStatus($user, 2, 'EVALUATED', '', $diff);
		$this->pendingColumnsSql = '';
		if ($r > 0) {
			$this->effectiveness_result = trim($result);
			$this->date_effectiveness = $now;
		}
		return $r;
	}

	/**
	 * Cancels a planned or done training (a reason is required).
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function cancelTraining($user, string $reason)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorDenied');
		}
		if (trim($reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, 9, 'CANCEL', trim($reason));
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		if (!$this->can($user, 'write')) {
			return $out;
		}
		if ($st === 0) {
			$out[] = array('action' => 'done', 'label' => 'BeezicmsTrainingMarkDone', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 1) {
			$out[] = array('action' => 'evaluate', 'label' => 'BeezicmsTrainingEvaluate', 'css' => 'butAction', 'fields' => array(array('result', 'text', 'BeezicmsField_effectiveness_result', 1)));
		}
		if (in_array($st, array(0, 1), true)) {
			$out[] = array('action' => 'cancel', 'label' => 'BeezicmsTrainingCancel', 'css' => 'butActionDelete', 'fields' => array(array('reason', 'text', 'BeezicmsReason', 1)));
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
			case 'done':
				return $this->markDone($user);
			case 'evaluate':
				return $this->evaluate($user, (string) ($args['result'] ?? ''));
			case 'cancel':
				return $this->cancelTraining($user, (string) ($args['reason'] ?? ''));
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
