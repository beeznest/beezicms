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
 * \file    class/beezicmsissue.class.php
 * \ingroup beezicms
 * \brief   Internal and external issues of the context (spec 6.1, clause 4.1), with the climate question.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Issue of the organisation's context.
 */
class BeezicmsIssue extends BeezicmsCommonObject
{
	public $element = 'beezicms_issue';
	public $table_element = 'beezicms_issue';
	public $picto = 'fa-globe';
	public $family = 'context';
	public $refPrefix = 'CTX';
	public $reviewable = true;
	public $initialStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'issue_type', 'category', 'label', 'date_next_review', 'status');
	public $statusDefs = array(
		1 => array('BeezicmsStatusActive', 'status4'),
		9 => array('BeezicmsStatusNoLongerRelevant', 'status9'),
	);
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var string|null */
	public $issue_type;
	/** @var string|null */
	public $category;
	/** @var string|null */
	public $label;
	/** @var string|null */
	public $description;
	/** @var string|null */
	public $effect;
	/** @var int|string|null */
	public $is_climate;
	/** @var int|string|null */
	public $climate_relevant;
	/** @var int|string|null */
	public $date_identified;
	/** @var int|string|null */
	public $date_last_review;
	/** @var int|string|null */
	public $review_interval_months;
	/** @var int|string|null */
	public $date_next_review;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'issue_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_issue_type', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => array('internal' => 'BeezicmsIssueInternal', 'external' => 'BeezicmsIssueExternal'), 'required' => 1),
			'category' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_category', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'issue_category'),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'searchall' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'effect' => array('type' => 'text', 'label' => 'BeezicmsField_effect', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'is_climate' => array('type' => 'smallint', 'label' => 'BeezicmsField_is_climate', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno', 'default' => '0'),
			'climate_relevant' => array('type' => 'smallint', 'label' => 'BeezicmsField_climate_relevant', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => 3, 'input' => 'yesno'),
			'date_identified' => array('type' => 'date', 'label' => 'BeezicmsField_date_identified', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 91, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 92, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * A climate answer that says "not relevant" must give its reason in the effect field (spec 6.1).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if ((int) $this->is_climate === 1 && $this->climate_relevant !== null && $this->climate_relevant !== '' && (int) $this->climate_relevant === 0 && trim((string) $this->effect) === '') {
			return 'BeezicmsErrorClimateReason';
		}
		return '';
	}

	/**
	 * Whether the climate question has been answered: an active issue marked as the climate answer exists (spec 6.1, CX2).
	 *
	 * @param  DoliDB $db Database
	 * @return bool
	 */
	public static function climateAnswered(DoliDB $db): bool
	{
		global $conf;
		$resql = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_issue WHERE entity IN (".getEntity('beezicms_issue').") AND is_climate = 1 AND status = 1");
		$o = $resql ? $db->fetch_object($resql) : null;
		return $o && (int) $o->n > 0;
	}
}
