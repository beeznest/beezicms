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
 * \file    class/beezicmsrole.class.php
 * \ingroup beezicms
 * \brief   Role with its responsibilities and authorities (spec 6.13, clause 5.3); people assigned to it and the competences it requires.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsroleuser.class.php';
require_once __DIR__.'/beezicmscompetencereq.class.php';

/**
 * Role of the management system.
 */
class BeezicmsRole extends BeezicmsCommonObject
{
	public $element = 'beezicms_role';
	public $table_element = 'beezicms_role';
	public $picto = 'fa-user-tag';
	public $family = 'people';
	public $refPrefix = 'ROL';
	public $reviewable = true;
	public $initialStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'fk_user_owner', 'date_next_review', 'status');
	public $statusDefs = array(1 => array('BeezicmsStatusActive', 'status4'), 9 => array('BeezicmsStatusArchived', 'status9'));
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var mixed */
	public $label;
	/** @var mixed */
	public $responsibilities;
	/** @var mixed */
	public $authorities;
	/** @var mixed */
	public $fk_usergroup;
	/** @var mixed */
	public $fk_user_owner;
	/** @var mixed */
	public $date_last_review;
	/** @var mixed */
	public $review_interval_months;
	/** @var mixed */
	public $date_next_review;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{

		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'responsibilities' => array('type' => 'text', 'label' => 'BeezicmsField_responsibilities', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'authorities' => array('type' => 'text', 'label' => 'BeezicmsField_authorities', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 100, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 130, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 131, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 132, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * Assigns a user to the role (the assignment is a record of its own, with a trail row).
	 *
	 * @param  User $user  User (right write)
	 * @param  int  $uid   Assigned user
	 * @param  int  $start Start date (0 = today)
	 * @param  int  $end   End date (0 = open)
	 * @return int         Id, or -1 with the error key
	 */
	public function assignUser($user, int $uid, int $start = 0, int $end = 0)
	{
		if ((int) $this->status !== 1) {
			return $this->fail('BeezicmsErrorRoleNotActive');
		}
		$a = new BeezicmsRoleUser($this->db);
		$a->fk_role = (int) $this->id;
		$a->fk_user = $uid;
		$a->date_start = $start > 0 ? $start : dol_now();
		$a->date_end = $end > 0 ? $end : null;
		$id = $a->create($user);
		return $id < 0 ? $this->fail($a->error) : $id;
	}

	/**
	 * Ends an assignment today (the row stays: it is a record of who held the role).
	 *
	 * @param  User $user User (right write)
	 * @param  int  $id   Assignment id
	 * @return int
	 */
	public function endAssignment($user, int $id)
	{
		$a = new BeezicmsRoleUser($this->db);
		if ($a->fetch($id) <= 0 || (int) $a->fk_role !== (int) $this->id) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$a->date_end = dol_now();
		$r = $a->update($user);
		return $r < 0 ? $this->fail($a->error) : $r;
	}

	/**
	 * @return list<object> Assignments, newest first (rowid, fk_user, date_start, date_end)
	 */
	public function assignments(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, fk_user, date_start, date_end FROM ".MAIN_DB_PREFIX."beezicms_role_user WHERE fk_role = ".(int) $this->id." AND entity IN (".getEntity('beezicms_role_user').") ORDER BY date_start DESC, rowid DESC");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Adds a required competence to the role.
	 *
	 * @param  User   $user  User (right write)
	 * @param  string $label Competence
	 * @param  string $desc  Description
	 * @param  int    $level Required level 1 to 5
	 * @return int
	 */
	public function addRequirement($user, string $label, string $desc = '', int $level = 1)
	{
		$c = new BeezicmsCompetenceReq($this->db);
		$c->fk_role = (int) $this->id;
		$c->label = $label;
		$c->description = trim($desc) !== '' ? trim($desc) : null;
		$c->required_level = $level;
		$id = $c->create($user);
		return $id < 0 ? $this->fail($c->error) : $id;
	}

	/**
	 * @return list<object> Required competences (rowid, ref, label, description, required_level, status)
	 */
	public function requirements(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, label, description, required_level, status FROM ".MAIN_DB_PREFIX."beezicms_competence_req WHERE fk_role = ".(int) $this->id." AND entity IN (".getEntity('beezicms_competence_req').") ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Competence matrix (spec 6.13, CP1): for each person holding an active role, each competence required by that role with the
	 * state of its best evidence (present, expiring within the warning days, expired, missing). No query inside a loop.
	 *
	 * @param  DoliDB $db       Database
	 * @param  int    $roleId   Limit to one role (0 = all)
	 * @param  int    $warnDays Warning window
	 * @return list<array{user:int,role:int,role_ref:string,role_label:string,req:int,req_label:string,level:int,expiry:int,state:string}>
	 */
	public static function matrix(DoliDB $db, int $roleId = 0, int $warnDays = 60): array
	{
		$now = dol_now();
		$ev = array();
		$r = $db->query("SELECT fk_user, fk_competence_req, MAX(CASE WHEN date_expiry IS NULL THEN '9999-12-31' ELSE date_expiry END) AS best FROM ".MAIN_DB_PREFIX."beezicms_competence WHERE fk_user > 0 AND status = 1 AND entity IN (".getEntity('beezicms_competence').") GROUP BY fk_user, fk_competence_req");
		while ($r && ($o = $db->fetch_object($r))) {
			$ev[(int) $o->fk_user.'-'.(int) $o->fk_competence_req] = (string) $o->best === '9999-12-31' ? 0 : (int) $db->jdate($o->best);
		}
		$out = array();
		$sql = "SELECT ru.fk_user, ro.rowid AS rid, ro.ref AS rref, ro.label AS rlabel, q.rowid AS qid, q.label AS qlabel, q.required_level"
			." FROM ".MAIN_DB_PREFIX."beezicms_role_user ru"
			." JOIN ".MAIN_DB_PREFIX."beezicms_role ro ON ro.rowid = ru.fk_role AND ro.status = 1"
			." JOIN ".MAIN_DB_PREFIX."beezicms_competence_req q ON q.fk_role = ro.rowid AND q.status = 1"
			." WHERE ru.entity IN (".getEntity('beezicms_role_user').") AND (ru.date_start IS NULL OR ru.date_start <= '".$db->idate($now)."') AND (ru.date_end IS NULL OR ru.date_end >= '".$db->idate($now)."')"
			.($roleId > 0 ? " AND ro.rowid = ".(int) $roleId : '')
			." ORDER BY ru.fk_user, ro.rowid, q.rowid";
		$r = $db->query($sql);
		while ($r && ($o = $db->fetch_object($r))) {
			$k = (int) $o->fk_user.'-'.(int) $o->qid;
			$has = array_key_exists($k, $ev);
			$exp = $has ? $ev[$k] : 0;
			$out[] = array('user' => (int) $o->fk_user, 'role' => (int) $o->rid, 'role_ref' => (string) $o->rref, 'role_label' => (string) $o->rlabel, 'req' => (int) $o->qid, 'req_label' => (string) $o->qlabel, 'level' => (int) $o->required_level, 'expiry' => (int) $exp, 'state' => beezicmsCompetenceState($has ? (int) $exp : null, $has, $now, $warnDays));
		}
		return $out;
	}
}
