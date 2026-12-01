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
 * \file    class/beezicmscompetencereq.class.php
 * \ingroup beezicms
 * \brief   Competence required by a role (spec 6.13).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Required competence of a role.
 */
class BeezicmsCompetenceReq extends BeezicmsCommonObject
{
	public $element = 'beezicms_competence_req';
	public $table_element = 'beezicms_competence_req';
	public $picto = 'fa-graduation-cap';
	public $family = 'people';
	public $refPrefix = 'CRQ';
	public $initialStatus = 1;
	public $titleField = 'label';
	public $statusDefs = array(1 => array('BeezicmsStatusActive', 'status4'), 9 => array('BeezicmsStatusArchived', 'status9'));
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var mixed */
	public $fk_role;
	/** @var mixed */
	public $label;
	/** @var mixed */
	public $description;
	/** @var mixed */
	public $required_level;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{

		return array(
			'fk_role' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_role', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_role', 'noteditable' => 1),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'text', 'required' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'required_level' => array('type' => 'integer', 'label' => 'BeezicmsField_required_level', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 1, 'input' => 'number', 'default' => 1),
		);
	}

	/**
	 * The role must exist and the level is 1 to 5.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_role WHERE rowid = ".(int) $this->fk_role." AND entity IN (".getEntity('beezicms_role').")");
		if (!$r || !$this->db->fetch_object($r)) {
			return 'BeezicmsErrorNotFound';
		}
		$lvl = (int) $this->required_level;
		return ($lvl >= 1 && $lvl <= 5) ? '' : 'BeezicmsErrorLevelRange';
	}
}
