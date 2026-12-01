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
 * \file    class/beezicmsprocess.class.php
 * \ingroup beezicms
 * \brief   Processes of the management system with owner, inputs, outputs and criteria (spec 6.1, clauses 4.4 and 8.1).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Process of the management system.
 */
class BeezicmsProcess extends BeezicmsCommonObject
{
	public $element = 'beezicms_process';
	public $table_element = 'beezicms_process';
	public $picto = 'fa-project-diagram';
	public $family = 'context';
	public $refPrefix = 'PRC';
	public $initialStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'fk_user_owner', 'status');
	public $statusDefs = array(
		1 => array('BeezicmsStatusActive', 'status4'),
		9 => array('BeezicmsStatusRetired', 'status9'),
	);
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var string|null */
	public $label;
	/** @var string|null */
	public $description;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var string|null */
	public $inputs;
	/** @var string|null */
	public $outputs;
	/** @var string|null */
	public $criteria;
	/** @var string|null */
	public $kpi_note;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'inputs' => array('type' => 'text', 'label' => 'BeezicmsField_inputs', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'outputs' => array('type' => 'text', 'label' => 'BeezicmsField_outputs', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'criteria' => array('type' => 'text', 'label' => 'BeezicmsField_criteria', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'kpi_note' => array('type' => 'text', 'label' => 'BeezicmsField_kpi_note', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
		);
	}
}
