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
 * \file    class/beezicmsroleuser.class.php
 * \ingroup beezicms
 * \brief   Assignment of a user to a role (spec 6.13): a record with a start and an optional end date.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Who holds a role, and since when.
 */
class BeezicmsRoleUser extends BeezicmsCommonObject
{
	public $element = 'beezicms_role_user';
	public $table_element = 'beezicms_role_user';
	public $picto = 'fa-user-tag';
	public $family = 'people';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $titleField = 'fk_user';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var mixed */
	public $fk_role;
	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $date_start;
	/** @var mixed */
	public $date_end;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{

		return array(
			'fk_role' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_role', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_role', 'noteditable' => 1),
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_start' => array('type' => 'date', 'label' => 'BeezicmsField_date_start', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'date_end' => array('type' => 'date', 'label' => 'BeezicmsField_date_end', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
		);
	}

	/**
	 * The role must exist, the dates must be in order, and a user cannot hold the same role twice at the same time.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT status FROM ".MAIN_DB_PREFIX."beezicms_role WHERE rowid = ".(int) $this->fk_role." AND entity IN (".getEntity('beezicms_role').")");
		if (!$r || !$this->db->fetch_object($r)) {
			return 'BeezicmsErrorNotFound';
		}
		if ((int) $this->fk_user <= 0) {
			return 'BeezicmsErrorPersonRequired';
		}
		if (!empty($this->date_end) && !empty($this->date_start) && (int) $this->date_end < (int) $this->date_start) {
			return 'BeezicmsErrorDatesOrder';
		}
		if ($creating) {
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_role_user WHERE fk_role = ".(int) $this->fk_role." AND fk_user = ".(int) $this->fk_user." AND (date_end IS NULL OR date_end >= '".$this->db->idate(dol_now())."')");
			if ($r && $this->db->fetch_object($r)) {
				return 'BeezicmsErrorAlreadyAssigned';
			}
		}
		return '';
	}
}
