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
 * \file    class/beezicmsmeasurement.class.php
 * \ingroup beezicms
 * \brief   Measurement of an objective (spec 6.8). A measurement is a record: after the edit window (BEEZICMS_MEASUREMENT_EDIT_DAYS,
 *          7 by default) only a user with the approve right of the objective family may change it, and every change is in the trail.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * One measured value of an objective, with its red, amber or green status.
 */
class BeezicmsMeasurement extends BeezicmsCommonObject
{
	public $element = 'beezicms_measurement';
	public $table_element = 'beezicms_measurement';
	public $picto = 'fa-chart-line';
	public $family = 'objective';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $titleField = 'value';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var int|string|null */
	public $fk_objective;
	/** @var int|string|null */
	public $date_measure;
	/** @var float|string|null */
	public $value;
	/** @var string|null */
	public $rag;
	/** @var string|null */
	public $comment;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_objective' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_objective', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'noteditable' => 1, 'input' => 'object', 'objtable' => 'beezicms_objective', 'required' => 1),
			'date_measure' => array('type' => 'date', 'label' => 'BeezicmsField_date_measure', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'value' => array('type' => 'double', 'label' => 'BeezicmsField_value', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 1, 'input' => 'text', 'required' => 1),
			'rag' => array('type' => 'varchar(8)', 'label' => 'BeezicmsField_rag', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'text'),
			'comment' => array('type' => 'text', 'label' => 'BeezicmsField_comment', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
		);
	}

	/**
	 * Loads the objective row used to compute the status.
	 *
	 * @return object|null
	 */
	private function objectiveRow()
	{
		$r = $this->db->query("SELECT rowid, status, target_value, threshold_amber, direction, frequency_months FROM ".MAIN_DB_PREFIX."beezicms_objective WHERE rowid = ".(int) $this->fk_objective." AND entity IN (".getEntity('beezicms_objective').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ?: null;
	}

	/**
	 * The status (green, amber, red) is computed from the target and the amber threshold of the objective.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		$this->value = is_numeric(str_replace(',', '.', (string) $this->value)) ? (float) str_replace(',', '.', (string) $this->value) : $this->value;
		$o = $this->objectiveRow();
		if ($o && $o->target_value !== null && is_numeric($this->value)) {
			$amber = $o->threshold_amber !== null ? (float) $o->threshold_amber : (float) $o->target_value;
			$this->rag = beezicmsRag((float) $this->value, (float) $o->target_value, $amber, (string) $o->direction ?: 'up');
		}
	}

	/**
	 * The objective must exist and be active; the value must be a number.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$o = $this->objectiveRow();
		if (!$o) {
			return 'BeezicmsErrorNotFound';
		}
		if ($creating && (int) $o->status !== 1) {
			return 'BeezicmsErrorObjectiveNotActive';
		}
		return is_numeric($this->value) ? '' : 'BeezicmsErrorMeasureValue';
	}

	/**
	 * Schedules the next expected measurement on the objective (OB2).
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function afterCreate($user): bool
	{
		$o = $this->objectiveRow();
		if ($o && (int) $o->frequency_months > 0) {
			$next = beezicmsNextReview((int) $this->date_measure, (int) $o->frequency_months);
			return (bool) $this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_objective SET date_next_measure = ".($next ? "'".$this->db->idate($next)."'" : 'NULL')." WHERE rowid = ".(int) $o->rowid);
		}
		return true;
	}

	/**
	 * After the edit window only the approve right of the objective family may change a measurement (the change is logged).
	 *
	 * @param  User   $user   User
	 * @param  string $origin Origin
	 * @return int
	 */
	public function update($user, $origin = 'ui')
	{
		$days = getDolGlobalInt('BEEZICMS_MEASUREMENT_EDIT_DAYS', 7);
		$r = $this->db->query("SELECT date_creation FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if ($o && $this->db->jdate($o->date_creation) < dol_now() - $days * 86400 && !$user->hasRight('beezicms', 'objective', 'approve')) {
			return $this->fail('BeezicmsErrorMeasureLocked');
		}
		return parent::update($user, $origin);
	}
}
