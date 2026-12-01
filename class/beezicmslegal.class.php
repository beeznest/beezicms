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
 * \file    class/beezicmslegal.class.php
 * \ingroup beezicms
 * \brief   Legal, regulatory and contractual requirements register (spec 6.17). Records what BeezNest has identified; it is not legal advice.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Legal, regulatory or contractual requirement.
 */
class BeezicmsLegal extends BeezicmsCommonObject
{
	public $element = 'beezicms_legal';
	public $table_element = 'beezicms_legal';
	public $picto = 'fa-balance-scale';
	public $family = 'legal';
	public $refPrefix = 'LEG';
	public $reviewable = true;
	public $initialStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'req_type', 'label', 'compliance_status', 'date_next_review', 'status');
	public $statusDefs = array(
		1 => array('BeezicmsStatusActive', 'status4'),
		9 => array('BeezicmsStatusNoLongerApplicable', 'status9'),
	);
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var string|null */
	public $label;
	/** @var string|null */
	public $req_type;
	/** @var string|null */
	public $jurisdiction;
	/** @var string|null */
	public $reference;
	/** @var string|null */
	public $source_uri;
	/** @var int|string|null */
	public $fk_soc;
	/** @var int|string|null */
	public $fk_contrat;
	/** @var string|null */
	public $obligations_summary;
	/** @var string|null */
	public $how_met;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var string|null */
	public $compliance_status;
	/** @var int|string|null */
	public $date_last_evaluation;
	/** @var int|string|null */
	public $date_last_review;
	/** @var int|string|null */
	public $review_interval_months;
	/** @var int|string|null */
	public $date_next_review;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('law' => 'BeezicmsLegalLaw', 'regulation' => 'BeezicmsLegalRegulation', 'contract' => 'BeezicmsLegalContract', 'client_policy' => 'BeezicmsLegalClientPolicy', 'tender' => 'BeezicmsLegalTender', 'standard' => 'BeezicmsLegalStandard', 'licence' => 'BeezicmsLegalLicence', 'other' => 'BeezicmsLegalOther');
		$compliance = array('compliant' => 'BeezicmsComplianceCompliant', 'partial' => 'BeezicmsCompliancePartial', 'non_compliant' => 'BeezicmsComplianceNonCompliant', 'not_assessed' => 'BeezicmsComplianceNotAssessed');
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'req_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_req_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $types, 'required' => 1),
			'jurisdiction' => array('type' => 'varchar(64)', 'label' => 'BeezicmsField_jurisdiction', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'reference' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_reference', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'text', 'searchall' => 1),
			'source_uri' => array('type' => 'varchar(512)', 'label' => 'BeezicmsField_source_uri', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_soc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'fk_contrat' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_contrat', 'enabled' => 1, 'position' => 75, 'notnull' => -1, 'visible' => 0),
			'obligations_summary' => array('type' => 'text', 'label' => 'BeezicmsField_obligations_summary', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'how_met' => array('type' => 'text', 'label' => 'BeezicmsField_how_met', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 100, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'compliance_status' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_compliance_status', 'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $compliance, 'default' => 'not_assessed'),
			'date_last_evaluation' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_evaluation', 'enabled' => 1, 'position' => 120, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 130, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 131, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 132, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * The source link must be a web address (http or https): nothing else is ever written as a link.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$uri = trim((string) $this->source_uri);
		if ($uri !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $uri)) {
			return 'BeezicmsErrorBadUri';
		}
		return '';
	}
}
