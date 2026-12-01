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
 * \file    class/beezicmsincidentlog.class.php
 * \ingroup beezicms
 * \brief   Timeline entry of an incident (spec 6.15, IN2): append-only, never edited or deleted.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * One timeline entry. Entries are appended with a trail row and can never be changed or removed (IN2).
 */
class BeezicmsIncidentLog extends BeezicmsCommonObject
{
	public $element = 'beezicms_incident_log';
	public $table_element = 'beezicms_incident_log';
	public $picto = 'fa-stream';
	public $family = 'incident';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $titleField = 'entry';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var mixed */
	public $fk_incident;
	/** @var mixed */
	public $date_entry;
	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $entry;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_incident' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_incident', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_incident', 'objlabel' => 'title', 'noteditable' => 1),
			'date_entry' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_entry', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'datetime', 'required' => 1),
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'entry' => array('type' => 'text', 'label' => 'BeezicmsField_entry', 'enabled' => 1, 'position' => 50, 'notnull' => 1, 'visible' => 1, 'input' => 'textarea', 'required' => 1),
		);
	}

	/**
	 * Whoever may handle or close incidents may write the timeline.
	 *
	 * @param  User   $user User
	 * @param  string $perm Right asked
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		if ($perm === 'write') {
			return $user->hasRight('beezicms', 'incident', 'write') || $user->hasRight('beezicms', 'incident', 'approve');
		}
		return parent::can($user, $perm);
	}

	/**
	 * The incident exists and is not closed or rejected.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT status FROM ".MAIN_DB_PREFIX."beezicms_incident WHERE rowid = ".(int) $this->fk_incident." AND entity IN (".getEntity('beezicms_incident').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		if (!$o) {
			return 'BeezicmsErrorNotFound';
		}
		return in_array((int) $o->status, array(4, 9), true) ? 'BeezicmsErrorIncidentClosed' : '';
	}

	/**
	 * Append-only (IN2).
	 *
	 * @param  User   $user   User
	 * @param  string $origin Origin
	 * @return int
	 */
	public function update($user, $origin = 'ui')
	{
		return $this->fail('BeezicmsErrorAppendOnly');
	}

	/**
	 * Append-only (IN2).
	 *
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		return $this->fail('BeezicmsErrorAppendOnly');
	}
}
