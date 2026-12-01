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
 * \file    class/beezicmsobjective.class.php
 * \ingroup beezicms
 * \brief   Objectives and their monitoring (spec 6.8, clauses 6.2 and 9.1): what will be done, who, when, how it is evaluated, the
 *          indicator and its target, and the measurements. Status: 0 draft, 1 active, 2 achieved, 3 not achieved, 9 cancelled.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsmeasurement.class.php';

/**
 * Objective with an indicator, a target and a measuring frequency.
 */
class BeezicmsObjective extends BeezicmsCommonObject
{
	public $element = 'beezicms_objective';
	public $table_element = 'beezicms_objective';
	public $picto = 'fa-bullseye';
	public $family = 'objective';
	public $refPrefix = 'OBJ';
	public $initialStatus = 0;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'fk_user_owner', 'date_target', 'date_next_measure', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusActive', 'status4'),
		2 => array('BeezicmsStatusAchieved', 'status6'),
		3 => array('BeezicmsStatusNotAchieved', 'status8'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 3, 9), 2 => array(1, 9), 3 => array(1, 9));

	/** @var string|null */
	public $label;
	/** @var int|string|null */
	public $fk_policy_doc;
	/** @var string|null */
	public $what_will_be_done;
	/** @var string|null */
	public $resources;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var int|string|null */
	public $date_target;
	/** @var string|null */
	public $evaluation_method;
	/** @var string|null */
	public $indicator_label;
	/** @var string|null */
	public $unit;
	/** @var float|string|null */
	public $target_value;
	/** @var float|string|null */
	public $threshold_amber;
	/** @var string|null */
	public $direction;
	/** @var int|string|null */
	public $frequency_months;
	/** @var int|string|null */
	public $date_next_measure;
	/** @var int|string|null */
	public $fk_user_analyse;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'fk_policy_doc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_policy_doc', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_doc'),
			'what_will_be_done' => array('type' => 'text', 'label' => 'BeezicmsField_what_will_be_done', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'resources' => array('type' => 'text', 'label' => 'BeezicmsField_resources', 'enabled' => 1, 'position' => 41, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_target' => array('type' => 'date', 'label' => 'BeezicmsField_date_target', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'evaluation_method' => array('type' => 'text', 'label' => 'BeezicmsField_evaluation_method', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'indicator_label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_indicator_label', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'unit' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_unit', 'enabled' => 1, 'position' => 81, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'target_value' => array('type' => 'double', 'label' => 'BeezicmsField_target_value', 'enabled' => 1, 'position' => 82, 'notnull' => -1, 'visible' => 3, 'input' => 'text'),
			'threshold_amber' => array('type' => 'double', 'label' => 'BeezicmsField_threshold_amber', 'enabled' => 1, 'position' => 83, 'notnull' => -1, 'visible' => 3, 'input' => 'text'),
			'direction' => array('type' => 'varchar(8)', 'label' => 'BeezicmsField_direction', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => array('up' => 'BeezicmsDirectionUp', 'down' => 'BeezicmsDirectionDown'), 'default' => 'up'),
			'frequency_months' => array('type' => 'integer', 'label' => 'BeezicmsField_frequency_months', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_measure' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_measure', 'enabled' => 1, 'position' => 91, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'fk_user_analyse' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_analyse', 'enabled' => 1, 'position' => 100, 'notnull' => -1, 'visible' => 3, 'input' => 'user'),
		);
	}

	/**
	 * Numbers are typed as text: commas are accepted.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		foreach (array('target_value', 'threshold_amber') as $f) {
			if ($this->$f !== null && $this->$f !== '') {
				$v = str_replace(',', '.', (string) $this->$f);
				$this->$f = is_numeric($v) ? (float) $v : $this->$f;
			} else {
				$this->$f = null;
			}
		}
	}

	/**
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		foreach (array('target_value', 'threshold_amber') as $f) {
			if ($this->$f !== null && !is_numeric($this->$f)) {
				return 'BeezicmsErrorMeasureValue';
			}
		}
		return '';
	}

	/**
	 * Records a measurement (OB1). The objective must be active; the status and the next expected date are computed.
	 *
	 * @param  User   $user    User (right write)
	 * @param  int    $date    Date of the measurement (timestamp)
	 * @param  mixed  $value   Measured value
	 * @param  string $comment Comment
	 * @return int             Id of the measurement, or -1
	 */
	public function addMeasurement($user, int $date, $value, string $comment = '')
	{
		$m = new BeezicmsMeasurement($this->db);
		$m->fk_objective = (int) $this->id;
		$m->date_measure = $date;
		$m->value = $value;
		$m->comment = trim($comment) !== '' ? trim($comment) : null;
		$id = $m->create($user);
		if ($id < 0) {
			return $this->fail($m->error);
		}
		$this->fetch((int) $this->id);
		return $id;
	}

	/**
	 * @return list<object> Measurements, oldest first (rowid, date_measure, value, rag, comment)
	 */
	public function measurements(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, date_measure, value, rag, comment FROM ".MAIN_DB_PREFIX."beezicms_measurement WHERE fk_objective = ".(int) $this->id." ORDER BY date_measure, rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * The latest status (green, amber, red) or '' when there is no measurement.
	 *
	 * @return string
	 */
	public function latestRag(): string
	{
		$all = $this->measurements();
		return $all ? (string) end($all)->rag : '';
	}

	/**
	 * An active objective whose expected measurement date has passed (OB2).
	 *
	 * @return bool
	 */
	public function isMeasureOverdue(): bool
	{
		return (int) $this->status === 1 && !empty($this->date_next_measure) && (int) $this->date_next_measure < dol_now();
	}

	/**
	 * Server-side SVG line chart of the measurements (OB1): no external library.
	 *
	 * @return string HTML ('' when there are fewer than two points)
	 */
	public function chartSvg(): string
	{
		$pts = $this->measurements();
		if (count($pts) < 2) {
			return '';
		}
		$w = 480;
		$h = 140;
		$pad = 28;
		$vals = array_map(static function ($p) {
			return (float) $p->value;
		}, $pts);
		$times = array_map(static function ($p) {
			return (int) $GLOBALS['db']->jdate($p->date_measure);
		}, $pts);
		$extra = array();
		if ($this->target_value !== null) {
			$extra[] = (float) $this->target_value;
		}
		$min = min(array_merge($vals, $extra));
		$max = max(array_merge($vals, $extra));
		if ($max === $min) {
			$max += 1;
		}
		$t0 = min($times);
		$t1 = max($times);
		if ($t1 === $t0) {
			$t1 += 1;
		}
		$x = static function ($t) use ($t0, $t1, $w, $pad) {
			return $pad + ($t - $t0) / ($t1 - $t0) * ($w - 2 * $pad);
		};
		$y = static function ($v) use ($min, $max, $h, $pad) {
			return $h - $pad - ($v - $min) / ($max - $min) * ($h - 2 * $pad);
		};
		$line = array();
		foreach ($pts as $i => $p) {
			$line[] = round($x($times[$i]), 1).','.round($y($vals[$i]), 1);
		}
		$svg = '<svg viewBox="0 0 '.$w.' '.$h.'" width="'.$w.'" height="'.$h.'" role="img" aria-label="measurements" style="max-width:100%">';
		if ($this->target_value !== null) {
			$ty = round($y((float) $this->target_value), 1);
			$svg .= '<line x1="'.$pad.'" y1="'.$ty.'" x2="'.($w - $pad).'" y2="'.$ty.'" stroke="#4a7" stroke-dasharray="4 3"/><text x="'.($w - $pad).'" y="'.($ty - 3).'" font-size="10" text-anchor="end" fill="#4a7">'.dol_escape_htmltag((string) $this->target_value).'</text>';
		}
		$svg .= '<polyline fill="none" stroke="#36c" stroke-width="2" points="'.implode(' ', $line).'"/>';
		$colors = array('green' => '#2e7d32', 'amber' => '#f9a825', 'red' => '#c62828');
		foreach ($pts as $i => $p) {
			$svg .= '<circle cx="'.round($x($times[$i]), 1).'" cy="'.round($y($vals[$i]), 1).'" r="4" fill="'.($colors[(string) $p->rag] ?? '#36c').'"><title>'.dol_escape_htmltag(dol_print_date($times[$i], 'day').': '.$vals[$i]).'</title></circle>';
		}
		return $svg.'</svg>';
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
			$out[] = array('action' => 'activate', 'label' => 'BeezicmsObjectiveActivate', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 1) {
			$out[] = array('action' => 'achieved', 'label' => 'BeezicmsObjectiveAchieved', 'css' => 'butAction', 'fields' => array());
			$out[] = array('action' => 'notachieved', 'label' => 'BeezicmsObjectiveNotAchieved', 'css' => 'butActionDelete', 'fields' => array());
		}
		if (in_array($st, array(2, 3), true)) {
			$out[] = array('action' => 'reactivate', 'label' => 'BeezicmsReactivate', 'css' => 'butAction', 'fields' => array());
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
			case 'activate':
				if ($this->target_value === null || trim((string) $this->indicator_label) === '') {
					return $this->fail('BeezicmsErrorObjectiveIndicator');
				}
				return $this->changeStatus($user, 1, 'ACTIVATE');
			case 'achieved':
				return $this->changeStatus($user, 2, 'ACHIEVED');
			case 'notachieved':
				return $this->changeStatus($user, 3, 'NOT_ACHIEVED');
			case 'reactivate':
				return $this->changeStatus($user, 1, 'REACTIVATE');
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
