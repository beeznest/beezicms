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
 * \file    class/beezicmshrcheck.class.php
 * \ingroup beezicms
 * \brief   Record that an HR check was done (spec 6.13; Annex A 6.1, 6.2, 6.5, 6.6). Only the fact is recorded, never the content.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * HR check: screening, confidentiality agreement, terms of employment, offboarding. No content is stored here.
 */
class BeezicmsHrCheck extends BeezicmsCommonObject
{
	public $element = 'beezicms_hr_check';
	public $table_element = 'beezicms_hr_check';
	public $picto = 'fa-user-check';
	public $family = 'people';
	public $refPrefix = 'HRC';
	public $hasFiles = true;
	public $initialStatus = 1;
	public $titleField = 'check_type';
	public $listFields = array('ref', 'fk_user', 'external_person', 'check_type', 'date_check', 'date_retention_end', 'status');
	public $filterFields = array('check_type', 'fk_user');
	public $statusDefs = array(1 => array('BeezicmsStatusActive', 'status4'), 9 => array('BeezicmsStatusArchived', 'status9'));
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $external_person;
	/** @var mixed */
	public $check_type;
	/** @var mixed */
	public $date_check;
	/** @var mixed */
	public $result;
	/** @var mixed */
	public $date_retention_end;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('screening' => 'BeezicmsHrScreening', 'confidentiality' => 'BeezicmsHrConfidentiality', 'terms' => 'BeezicmsHrTerms', 'offboarding' => 'BeezicmsHrOffboarding');
		return array(
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 20, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'external_person' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_external_person', 'enabled' => 1, 'position' => 25, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'check_type' => array('type' => 'varchar(24)', 'label' => 'BeezicmsField_check_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'required' => 1, 'options' => $types),
			'date_check' => array('type' => 'date', 'label' => 'BeezicmsField_date_check', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'result' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_result', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'date_retention_end' => array('type' => 'date', 'label' => 'BeezicmsField_date_retention_end', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
		);
	}

	/**
	 * One person (a user or an external name).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if ((int) $this->fk_user <= 0 && trim((string) $this->external_person) === '') {
			return 'BeezicmsErrorPersonRequired';
		}
		if ((int) $this->fk_user > 0 && trim((string) $this->external_person) !== '') {
			return 'BeezicmsErrorPersonOnlyOne';
		}
		return '';
	}
}
