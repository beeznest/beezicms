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
 * \file    class/beezicmssupplier.class.php
 * \ingroup beezicms
 * \brief   Supplier evaluation (spec 6.14): one evaluation of a Dolibarr third party for a given service, scored on the criteria
 *          of the dictionary, reviewed, approved and frozen; a newer approved evaluation of the same service supersedes it.
 *          The third party name is copied so the evidence stays readable if the third party is deleted (SU1).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Evaluation of an external provider.
 */
class BeezicmsSupplier extends BeezicmsCommonObject
{
	public $element = 'beezicms_supplier';
	public $table_element = 'beezicms_supplier';
	public $picto = 'fa-truck';
	public $family = 'supplier';
	public $refPrefix = 'SUP';
	public $approvable = true;
	public $versioned = true;
	public $reviewable = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'service_description';
	public $listFields = array('ref', 'fk_soc', 'criticality', 'result', 'total_score', 'exit_plan_recorded', 'date_next_review', 'status');
	public $filterFields = array('criticality', 'result', 'fk_soc', 'is_cloud_service');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(9), 3 => array(9));

	/** @var mixed */
	public $version;
	/** @var mixed */
	public $fk_soc;
	/** @var mixed */
	public $supplier_name;
	/** @var mixed */
	public $service_description;
	/** @var mixed */
	public $criticality;
	/** @var mixed */
	public $data_access;
	/** @var mixed */
	public $is_cloud_service;
	/** @var mixed */
	public $shared_responsibility;
	/** @var mixed */
	public $exit_plan;
	/** @var mixed */
	public $exit_plan_recorded;
	/** @var mixed */
	public $certifications;
	/** @var mixed */
	public $date_cert_expiry;
	/** @var mixed */
	public $contract_ref;
	/** @var mixed */
	public $dpa_signed;
	/** @var mixed */
	public $criteria_scores;
	/** @var mixed */
	public $total_score;
	/** @var mixed */
	public $result;
	/** @var mixed */
	public $conditions;
	/** @var mixed */
	public $date_evaluation;
	/** @var mixed */
	public $fk_user_evaluator;
	/** @var mixed */
	public $date_last_review;
	/** @var mixed */
	public $review_interval_months;
	/** @var mixed */
	public $date_next_review;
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
		$criticality = array('low' => 'BeezicmsCriticalityLow', 'medium' => 'BeezicmsCriticalityMedium', 'high' => 'BeezicmsCriticalityHigh', 'critical' => 'BeezicmsCriticalityCritical');
		$dataAccess = array('none' => 'BeezicmsDataAccessNone', 'metadata' => 'BeezicmsDataAccessMetadata', 'client_data' => 'BeezicmsDataAccessClientData', 'personal_data' => 'BeezicmsDataAccessPersonalData', 'full_infrastructure' => 'BeezicmsDataAccessFullInfrastructure');
		$results = array('approved' => 'BeezicmsSupplierResultApproved', 'approved_conditions' => 'BeezicmsSupplierResultApprovedConditions', 'not_approved' => 'BeezicmsSupplierResultNotApproved');
		return array(
			'version' => array('type' => 'integer', 'label' => 'BeezicmsField_version', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'number', 'default' => '1', 'noteditable' => 1),
			'fk_soc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'thirdparty', 'required' => 1),
			'supplier_name' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_supplier_name', 'enabled' => 1, 'position' => 31, 'notnull' => 0, 'visible' => 0),
			'service_description' => array('type' => 'text', 'label' => 'BeezicmsField_service_description', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 1, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'criticality' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_criticality', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'required' => 1, 'options' => $criticality),
			'data_access' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_data_access', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => $dataAccess),
			'is_cloud_service' => array('type' => 'smallint', 'label' => 'BeezicmsField_is_cloud_service', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno'),
			'shared_responsibility' => array('type' => 'text', 'label' => 'BeezicmsField_shared_responsibility', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'exit_plan' => array('type' => 'text', 'label' => 'BeezicmsField_exit_plan', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'exit_plan_recorded' => array('type' => 'smallint', 'label' => 'BeezicmsField_exit_plan_recorded', 'enabled' => 1, 'position' => 91, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'yesno'),
			'certifications' => array('type' => 'text', 'label' => 'BeezicmsField_certifications', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_cert_expiry' => array('type' => 'date', 'label' => 'BeezicmsField_date_cert_expiry', 'enabled' => 1, 'position' => 110, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'contract_ref' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_contract_ref', 'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'dpa_signed' => array('type' => 'smallint', 'label' => 'BeezicmsField_dpa_signed', 'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno'),
			'criteria_scores' => array('type' => 'text', 'label' => 'BeezicmsField_criteria_scores', 'enabled' => 1, 'position' => 140, 'notnull' => 0, 'visible' => 0),
			'total_score' => array('type' => 'double', 'label' => 'BeezicmsField_total_score', 'enabled' => 1, 'position' => 141, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'text'),
			'result' => array('type' => 'varchar(24)', 'label' => 'BeezicmsField_result', 'enabled' => 1, 'position' => 150, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $results),
			'conditions' => array('type' => 'text', 'label' => 'BeezicmsField_conditions', 'enabled' => 1, 'position' => 160, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_evaluation' => array('type' => 'date', 'label' => 'BeezicmsField_date_evaluation', 'enabled' => 1, 'position' => 170, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'fk_user_evaluator' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_evaluator', 'enabled' => 1, 'position' => 180, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 190, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 191, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 192, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 200, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 201, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 202, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 203, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 204, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The third party must exist and be flagged as a supplier in Dolibarr; scores, when present, are valid.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT fournisseur FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int) $this->fk_soc." AND entity IN (".getEntity('societe').")");
		$s = $r ? $this->db->fetch_object($r) : null;
		if (!$s) {
			return 'BeezicmsErrorNotFound';
		}
		if ((int) $s->fournisseur !== 1) {
			return 'BeezicmsErrorNotSupplier';
		}
		return '';
	}

	/**
	 * Copies the third party name, records whether an exit plan is written, and computes the total score.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		$r = $this->db->query("SELECT nom FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int) $this->fk_soc);
		$s = $r ? $this->db->fetch_object($r) : null;
		if ($s) {
			$this->supplier_name = (string) $s->nom;
		}
		$this->exit_plan_recorded = trim((string) $this->exit_plan) !== '' ? 1 : 0;
		$scores = $this->scores();
		$this->total_score = $scores ? beezicmsSupplierScore($scores) : null;
	}

	/**
	 * Before review: a result, a date, every active criterion scored, a cloud service with its shared responsibility and exit
	 * plan, and conditions when the result is "approved with conditions".
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		if (trim((string) $this->result) === '') {
			return 'BeezicmsErrorSupplierResult';
		}
		$scores = $this->scores();
		foreach (array_keys($this->criteria()) as $code) {
			if (!isset($scores[$code])) {
				return 'BeezicmsErrorScoresIncomplete';
			}
		}
		if ((int) $this->is_cloud_service === 1 && (trim((string) $this->shared_responsibility) === '' || trim((string) $this->exit_plan) === '')) {
			return 'BeezicmsErrorSupplierCloud';
		}
		if ($this->result === 'approved_conditions' && trim((string) $this->conditions) === '') {
			return 'BeezicmsErrorSupplierConditions';
		}
		return '';
	}

	/**
	 * @return array<string,string> Active criteria: code => label
	 */
	public function criteria(): array
	{
		require_once __DIR__.'/../lib/beezicms.lib.php';
		return beezicmsFieldOptions($this->db, array('dict' => 'supplier_criteria'));
	}

	/**
	 * @return array<string,int> Stored scores by criterion code
	 */
	public function scores(): array
	{
		$j = json_decode((string) $this->criteria_scores, true);
		$out = array();
		if (is_array($j)) {
			foreach ($j as $k => $v) {
				$out[(string) $k] = (int) $v;
			}
		}
		return $out;
	}

	/**
	 * Saves the scores of the criteria (1 poor to 5 excellent) of a draft evaluation; the total is recomputed and the change is
	 * in the trail through update().
	 *
	 * @param  User               $user   User (right write)
	 * @param  array<string,mixed> $scores Score by criterion code (empty = not scored)
	 * @return int
	 */
	public function setScores($user, array $scores)
	{
		if ((int) $this->status !== 0) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$valid = $this->criteria();
		$clean = array();
		foreach ($scores as $code => $v) {
			if ($v === '' || $v === null) {
				continue;
			}
			if (!isset($valid[$code]) || !is_numeric($v) || (int) $v != $v || (int) $v < 1 || (int) $v > 5) {
				return $this->fail('BeezicmsErrorScoreRange');
			}
			$clean[(string) $code] = (int) $v;
		}
		$this->criteria_scores = $clean ? json_encode($clean) : null;
		return $this->update($user);
	}

	/**
	 * The approved evaluation of the same supplier and the same service becomes superseded.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		global $conf;
		$r = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE entity = ".(int) $conf->entity." AND fk_soc = ".(int) $this->fk_soc
			." AND status = 2 AND rowid <> ".(int) $this->id." AND LOWER(TRIM(service_description)) = '".$this->db->escape(dol_strtolower(trim((string) $this->service_description)))."'");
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

	/**
	 * Evaluations of a third party, newest first (for the third party tab).
	 *
	 * @param  DoliDB $db  Database
	 * @param  int    $soc Third party id
	 * @return list<object> rowid, ref, version, service_description, criticality, result, total_score, status, date_next_review
	 */
	public static function forThirdparty(DoliDB $db, int $soc): array
	{
		$out = array();
		$r = $db->query("SELECT rowid, ref, version, service_description, criticality, result, total_score, status, date_next_review FROM ".MAIN_DB_PREFIX."beezicms_supplier WHERE fk_soc = ".(int) $soc." AND entity IN (".getEntity('beezicms_supplier').") ORDER BY date_evaluation DESC, rowid DESC");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}
}
