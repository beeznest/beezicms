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
 * \file    class/beezicmscompetence.class.php
 * \ingroup beezicms
 * \brief   Evidence of competence of a person for a required competence (spec 6.13, clause 7.2).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Evidence of competence: a degree, certificate, training, experience or assessment, with an optional expiry.
 */
class BeezicmsCompetence extends BeezicmsCommonObject
{
	public $element = 'beezicms_competence';
	public $table_element = 'beezicms_competence';
	public $picto = 'fa-certificate';
	public $family = 'people';
	public $refPrefix = 'CMP';
	public $hasFiles = true;
	public $initialStatus = 1;
	public $titleField = 'description';
	public $listFields = array('ref', 'fk_user', 'external_person', 'fk_competence_req', 'evidence_type', 'date_expiry', 'status');
	public $filterFields = array('evidence_type', 'fk_user');
	public $statusDefs = array(1 => array('BeezicmsStatusActive', 'status4'), 9 => array('BeezicmsStatusArchived', 'status9'));
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $external_person;
	/** @var mixed */
	public $fk_competence_req;
	/** @var mixed */
	public $evidence_type;
	/** @var mixed */
	public $description;
	/** @var mixed */
	public $date_obtained;
	/** @var mixed */
	public $date_expiry;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('degree' => 'BeezicmsEvidenceDegree', 'certificate' => 'BeezicmsEvidenceCertificate', 'training' => 'BeezicmsEvidenceTraining', 'experience' => 'BeezicmsEvidenceExperience', 'assessment' => 'BeezicmsEvidenceAssessment');
		return array(
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 20, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'external_person' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_external_person', 'enabled' => 1, 'position' => 25, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_competence_req' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_competence_req', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_competence_req'),
			'evidence_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_evidence_type', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'required' => 1, 'options' => $types),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'date_obtained' => array('type' => 'date', 'label' => 'BeezicmsField_date_obtained', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'date_expiry' => array('type' => 'date', 'label' => 'BeezicmsField_date_expiry', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
		);
	}

	/**
	 * One person (a user or an external name), an existing requirement, dates in order.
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
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_competence_req WHERE rowid = ".(int) $this->fk_competence_req." AND entity IN (".getEntity('beezicms_competence_req').")");
		if (!$r || !$this->db->fetch_object($r)) {
			return 'BeezicmsErrorNotFound';
		}
		if (!empty($this->date_obtained) && !empty($this->date_expiry) && (int) $this->date_expiry < (int) $this->date_obtained) {
			return 'BeezicmsErrorDatesOrder';
		}
		return '';
	}
}
