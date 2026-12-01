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
 * \file    class/beezicmsaiia.class.php
 * \ingroup beezicms
 * \brief   AI system impact assessment (spec 6.7, ISO/IEC 42001 clauses 6.1.4 and 8.4): versioned, approved and frozen; a newer approved version of the same system supersedes the previous one.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Impact assessment of an AI system on individuals, groups and society.
 */
class BeezicmsAiia extends BeezicmsCommonObject
{
	public $element = 'beezicms_aiia';
	public $table_element = 'beezicms_aiia';
	public $picto = 'fa-balance-scale-left';
	public $family = 'ai';
	public $refPrefix = 'AIA';
	public $hasFiles = true;
	public $approvable = true;
	public $versioned = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'conclusion';
	public $listFields = array('ref', 'fk_aisystem', 'version', 'assessment_date', 'severity', 'likelihood', 'status');
	public $filterFields = array('fk_aisystem', 'severity', 'likelihood');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(9), 3 => array(9));

	/** @var mixed */
	public $fk_aisystem;
	/** @var mixed */
	public $version;
	/** @var mixed */
	public $assessment_date;
	/** @var mixed */
	public $affected_parties;
	/** @var mixed */
	public $impacts_individuals;
	/** @var mixed */
	public $impacts_society;
	/** @var mixed */
	public $severity;
	/** @var mixed */
	public $likelihood;
	/** @var mixed */
	public $mitigations;
	/** @var mixed */
	public $conclusion;
	/** @var mixed */
	public $fk_user_approve;
	/** @var mixed */
	public $date_approve;
	/** @var mixed */
	public $approval_comment;
	/** @var mixed */
	public $self_approved;
	/** @var mixed */
	public $self_approval_justification;
	/** @var mixed */
	public $fk_user_creat;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_aisystem' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_aisystem', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_aisystem', 'objlabel' => 'label'),
			'version' => array('type' => 'integer', 'label' => 'BeezicmsField_version', 'enabled' => 1, 'position' => 25, 'notnull' => 1, 'visible' => 1, 'input' => 'number', 'default' => '1', 'noteditable' => 1),
			'assessment_date' => array('type' => 'date', 'label' => 'BeezicmsField_assessment_date', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'affected_parties' => array('type' => 'text', 'label' => 'BeezicmsField_affected_parties', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'impacts_individuals' => array('type' => 'text', 'label' => 'BeezicmsField_impacts_individuals', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'impacts_society' => array('type' => 'text', 'label' => 'BeezicmsField_impacts_society', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'severity' => array('type' => 'smallint', 'label' => 'BeezicmsField_severity', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 1, 'input' => 'select', 'dict' => 'impact'),
			'likelihood' => array('type' => 'smallint', 'label' => 'BeezicmsField_likelihood', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 1, 'input' => 'select', 'dict' => 'likelihood'),
			'mitigations' => array('type' => 'text', 'label' => 'BeezicmsField_mitigations', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'conclusion' => array('type' => 'text', 'label' => 'BeezicmsField_conclusion', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 1, 'input' => 'textarea', 'searchall' => 1),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 200, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 201, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 202, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 203, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 204, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The AI system must exist.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_aisystem WHERE rowid = ".(int) $this->fk_aisystem." AND entity IN (".getEntity('beezicms_aisystem').")");
		return ($r && $this->db->fetch_object($r)) ? '' : 'BeezicmsErrorNotFound';
	}

	/**
	 * Before review: the date, the affected parties, the impacts on individuals, the severity and the likelihood, and the
	 * conclusion are written.
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		foreach (array('assessment_date', 'affected_parties', 'impacts_individuals', 'conclusion') as $f) {
			if (trim((string) $this->$f) === '') {
				return 'BeezicmsErrorAiiaIncomplete';
			}
		}
		return ((int) $this->severity > 0 && (int) $this->likelihood > 0) ? '' : 'BeezicmsErrorAiiaIncomplete';
	}

	/**
	 * The approved assessment of the same AI system becomes superseded.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		global $conf;
		$r = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE entity = ".(int) $conf->entity." AND fk_aisystem = ".(int) $this->fk_aisystem." AND status = 2 AND rowid <> ".(int) $this->id);
		$rows = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = $o;
		}
		$audit = new BeezicmsAuditTrail($this->db);
		foreach ($rows as $o) {
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = 3 WHERE rowid = ".(int) $o->rowid)
				|| $audit->record($user, $this->eventBase().'_SUPERSEDE', (string) $this->element, (int) $o->rowid, (string) $o->ref, array(array('field' => 'status', 'old' => 2, 'new' => 3)), 'superseded by '.$this->ref) < 0) {
				return false;
			}
		}
		return true;
	}
}
