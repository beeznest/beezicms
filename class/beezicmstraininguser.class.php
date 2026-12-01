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
 * \file    class/beezicmstraininguser.class.php
 * \ingroup beezicms
 * \brief   Attendee of a training session (spec 6.13).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * One attendee of a training: a user or an external person, whether they attended, and a score.
 */
class BeezicmsTrainingUser extends BeezicmsCommonObject
{
	public $element = 'beezicms_training_user';
	public $table_element = 'beezicms_training_user';
	public $picto = 'fa-user';
	public $family = 'people';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $titleField = 'fk_user';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var mixed */
	public $fk_training;
	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $external_person;
	/** @var mixed */
	public $attended;
	/** @var mixed */
	public $score;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{

		return array(
			'fk_training' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_training', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_training', 'noteditable' => 1),
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'external_person' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_external_person', 'enabled' => 1, 'position' => 35, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'attended' => array('type' => 'integer', 'label' => 'BeezicmsField_attended', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'yesno'),
			'score' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_score', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
		);
	}

	/**
	 * The training exists and is not closed; one person; the same person only once.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT status FROM ".MAIN_DB_PREFIX."beezicms_training WHERE rowid = ".(int) $this->fk_training." AND entity IN (".getEntity('beezicms_training').")");
		$t = $r ? $this->db->fetch_object($r) : null;
		if (!$t) {
			return 'BeezicmsErrorNotFound';
		}
		if (in_array((int) $t->status, array(2, 9), true)) {
			return 'BeezicmsErrorTrainingClosed';
		}
		if ((int) $this->fk_user <= 0 && trim((string) $this->external_person) === '') {
			return 'BeezicmsErrorPersonRequired';
		}
		if ((int) $this->fk_user > 0 && trim((string) $this->external_person) !== '') {
			return 'BeezicmsErrorPersonOnlyOne';
		}
		if ($creating) {
			$who = (int) $this->fk_user > 0 ? "fk_user = ".(int) $this->fk_user : "external_person = '".$this->db->escape(trim((string) $this->external_person))."'";
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_training_user WHERE fk_training = ".(int) $this->fk_training." AND ".$who);
			if ($r && $this->db->fetch_object($r)) {
				return 'BeezicmsErrorAlreadyAttendee';
			}
		}
		return '';
	}
}
