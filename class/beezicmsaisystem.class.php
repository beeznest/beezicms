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
 * \file    class/beezicmsaisystem.class.php
 * \ingroup beezicms
 * \brief   AI system inventory (spec 6.7, ISO/IEC 42001): systems BeezNest develops, provides or uses, with its roles, life cycle, data, human oversight and the client third parties that use it.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsaiia.class.php';

/**
 * AI system.
 */
class BeezicmsAiSystem extends BeezicmsCommonObject
{
	public $element = 'beezicms_aisystem';
	public $table_element = 'beezicms_aisystem';
	public $picto = 'fa-robot';
	public $family = 'ai';
	public $refPrefix = 'AIS';
	public $reviewable = true;
	public $initialStatus = 0;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'lifecycle_stage', 'ai_roles', 'fk_user_owner', 'date_next_review', 'status');
	public $filterFields = array('lifecycle_stage', 'fk_user_owner');
	public $statusDefs = array(
		0 => array('BeezicmsStatusProposed', 'status0'),
		1 => array('BeezicmsStatusActive', 'status4'),
		2 => array('BeezicmsStatusSuspended', 'status1'),
		9 => array('BeezicmsStatusRetired', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(1, 9), 9 => array(0));

	/** @var mixed */
	public $label;
	/** @var mixed */
	public $description;
	/** @var mixed */
	public $ai_roles;
	/** @var mixed */
	public $lifecycle_stage;
	/** @var mixed */
	public $fk_soc_supplier;
	/** @var mixed */
	public $model_info;
	/** @var mixed */
	public $data_inputs;
	/** @var mixed */
	public $contains_personal_data;
	/** @var mixed */
	public $human_oversight;
	/** @var mixed */
	public $logging_note;
	/** @var mixed */
	public $intended_use;
	/** @var mixed */
	public $foreseeable_misuse;
	/** @var mixed */
	public $regulatory_note;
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
		$stages = array('idea' => 'BeezicmsStageIdea', 'design' => 'BeezicmsStageDesign', 'development' => 'BeezicmsStageDevelopment', 'verification' => 'BeezicmsStageVerification', 'deployed' => 'BeezicmsStageDeployed', 'operating' => 'BeezicmsStageOperating', 'retired' => 'BeezicmsStageRetired');
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'ai_roles' => array('type' => 'varchar(128)', 'label' => 'BeezicmsField_ai_roles', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'multiselect', 'dict' => 'ai_role'),
			'lifecycle_stage' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_lifecycle_stage', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $stages),
			'fk_soc_supplier' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc_supplier', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'model_info' => array('type' => 'text', 'label' => 'BeezicmsField_model_info', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'data_inputs' => array('type' => 'text', 'label' => 'BeezicmsField_data_inputs', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'contains_personal_data' => array('type' => 'smallint', 'label' => 'BeezicmsField_contains_personal_data', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno'),
			'human_oversight' => array('type' => 'text', 'label' => 'BeezicmsField_human_oversight', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'logging_note' => array('type' => 'text', 'label' => 'BeezicmsField_logging_note', 'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'intended_use' => array('type' => 'text', 'label' => 'BeezicmsField_intended_use', 'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'foreseeable_misuse' => array('type' => 'text', 'label' => 'BeezicmsField_foreseeable_misuse', 'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'regulatory_note' => array('type' => 'text', 'label' => 'BeezicmsField_regulatory_note', 'enabled' => 1, 'position' => 140, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 150, 'notnull' => 1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 160, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 161, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 162, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * Proposed to active: the description and the life cycle stage are written. An active system without an approved impact
	 * assessment is flagged on the dashboard (AI2), not blocked.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function activate($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== 0) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (trim((string) $this->description) === '' || trim((string) $this->lifecycle_stage) === '') {
			return $this->fail('BeezicmsErrorAiActivate');
		}
		return $this->changeStatus($user, 1, 'ACTIVATE');
	}

	/**
	 * Active to suspended (a reason is required).
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function suspend($user, string $reason)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim($reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, 2, 'SUSPEND', trim($reason));
	}

	/**
	 * Suspended to active.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function resume($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return $this->changeStatus($user, 1, 'RESUME');
	}

	/**
	 * @return bool Whether an approved impact assessment exists for this system
	 */
	public function hasApprovedAssessment(): bool
	{
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_aiia WHERE fk_aisystem = ".(int) $this->id." AND status = 2 AND entity IN (".getEntity('beezicms_aiia').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o && (int) $o->n > 0;
	}

	/**
	 * @return list<object> Impact assessments of the system, newest first (rowid, ref, version, assessment_date, status)
	 */
	public function assessments(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, version, assessment_date, status FROM ".MAIN_DB_PREFIX."beezicms_aiia WHERE fk_aisystem = ".(int) $this->id." AND entity IN (".getEntity('beezicms_aiia').") ORDER BY version DESC, rowid DESC");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Active systems with no approved impact assessment (AI2).
	 *
	 * @param  DoliDB $db Database
	 * @return list<object> rowid, ref, label
	 */
	public static function withoutAssessment(DoliDB $db): array
	{
		$out = array();
		$r = $db->query("SELECT s.rowid, s.ref, s.label FROM ".MAIN_DB_PREFIX."beezicms_aisystem s WHERE s.entity IN (".getEntity('beezicms_aisystem').") AND s.status = 1"
			." AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_aiia a WHERE a.fk_aisystem = s.rowid AND a.status = 2) ORDER BY s.rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * @return list<object> Client third parties that use the system (rowid of the link, fk_soc, nom)
	 */
	public function clients(): array
	{
		$out = array();
		$r = $this->db->query("SELECT l.rowid, l.fk_soc, s.nom FROM ".MAIN_DB_PREFIX."beezicms_aisystem_soc l LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid = l.fk_soc WHERE l.fk_aisystem = ".(int) $this->id." AND l.entity IN (".getEntity('beezicms_aisystem').") ORDER BY l.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Links or unlinks a client third party that uses the system (AI4), with a trail row in the same transaction.
	 *
	 * @param  User $user User (right write)
	 * @param  int  $soc  Third party id
	 * @param  bool $add  true to link
	 * @return int        1 done, 0 nothing to do, -1 error
	 */
	public function setClient($user, int $soc, bool $add)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int) $soc." AND entity IN (".getEntity('societe').")");
		if (!$r || !$this->db->fetch_object($r)) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$e = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_aisystem_soc WHERE fk_aisystem = ".(int) $this->id." AND fk_soc = ".(int) $soc);
		$has = $e && $this->db->fetch_object($e);
		if ($add === (bool) $has) {
			return 0;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$sql = $add
			? "INSERT INTO ".MAIN_DB_PREFIX."beezicms_aisystem_soc (entity, fk_aisystem, fk_soc, date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", ".(int) $this->id.", ".(int) $soc.", '".$this->db->idate(dol_now())."', ".(int) $user->id.", 1)"
			: "DELETE FROM ".MAIN_DB_PREFIX."beezicms_aisystem_soc WHERE fk_aisystem = ".(int) $this->id." AND fk_soc = ".(int) $soc;
		if (!$this->db->query($sql)
			|| $audit->record($user, $this->eventBase().($add ? '_LINK_CLIENT' : '_UNLINK_CLIENT'), (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_soc', 'old' => $add ? null : $soc, 'new' => $add ? $soc : null))) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * AI systems used by a client third party (AI4), for the third party tab.
	 *
	 * @param  DoliDB $db  Database
	 * @param  int    $soc Third party id
	 * @return list<object> rowid, ref, label, lifecycle_stage, status
	 */
	public static function forThirdparty(DoliDB $db, int $soc): array
	{
		$out = array();
		$r = $db->query("SELECT s.rowid, s.ref, s.label, s.lifecycle_stage, s.status FROM ".MAIN_DB_PREFIX."beezicms_aisystem s JOIN ".MAIN_DB_PREFIX."beezicms_aisystem_soc l ON l.fk_aisystem = s.rowid WHERE l.fk_soc = ".(int) $soc." AND s.entity IN (".getEntity('beezicms_aisystem').") ORDER BY s.rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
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
			$out[] = array('action' => 'activate', 'label' => 'BeezicmsAiActivate', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 1) {
			$out[] = array('action' => 'suspend', 'label' => 'BeezicmsAiSuspend', 'css' => 'butAction', 'fields' => array(array('reason', 'text', 'BeezicmsReason', 1)));
		}
		if ($st === 2) {
			$out[] = array('action' => 'resume', 'label' => 'BeezicmsAiResume', 'css' => 'butAction', 'fields' => array());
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
		switch ($action) {
			case 'activate':
				return $this->activate($user);
			case 'suspend':
				return $this->suspend($user, (string) ($args['reason'] ?? ''));
			case 'resume':
				return $this->resume($user);
		}
		return parent::runWorkflow($action, $user, $args);
	}
}
