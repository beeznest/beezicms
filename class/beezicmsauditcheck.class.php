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
 * \file    class/beezicmsauditcheck.class.php
 * \ingroup beezicms
 * \brief   Item of an audit checklist (spec 6.9): a question, optionally tied to a requirement, with the evidence seen and the result.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * One checklist item of an audit.
 */
class BeezicmsAuditCheck extends BeezicmsCommonObject
{
	public const RESULTS = array('conform', 'nc_major', 'nc_minor', 'observation', 'ofi', 'not_audited');

	public $element = 'beezicms_auditcheck';
	public $table_element = 'beezicms_auditcheck';
	public $picto = 'fa-tasks';
	public $family = 'audit';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $titleField = 'question';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var mixed */
	public $fk_audit;
	/** @var mixed */
	public $fk_requirement;
	/** @var mixed */
	public $question;
	/** @var mixed */
	public $evidence_seen;
	/** @var mixed */
	public $result;
	/** @var mixed */
	public $position;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$results = array();
		foreach (self::RESULTS as $r) {
			$results[$r] = 'BeezicmsCheckResult_'.$r;
		}
		return array(
			'fk_audit' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_audit', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'input' => 'object', 'required' => 1, 'objtable' => 'beezicms_audit', 'noteditable' => 1),
			'fk_requirement' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_requirement', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 3, 'input' => 'text', 'noteditable' => 1),
			'question' => array('type' => 'text', 'label' => 'BeezicmsField_question', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 1, 'input' => 'textarea', 'required' => 1),
			'evidence_seen' => array('type' => 'text', 'label' => 'BeezicmsField_evidence_seen', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'result' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_result', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => $results),
			'position' => array('type' => 'integer', 'label' => 'BeezicmsField_position', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
		);
	}

	/**
	 * The audit exists and is not reported yet; the result, when set, is valid.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT status FROM ".MAIN_DB_PREFIX."beezicms_audit WHERE rowid = ".(int) $this->fk_audit." AND entity IN (".getEntity('beezicms_audit').")");
		$a = $r ? $this->db->fetch_object($r) : null;
		if (!$a) {
			return 'BeezicmsErrorNotFound';
		}
		if (!in_array((int) $a->status, array(0, 1, 2), true)) {
			return 'BeezicmsErrorFrozen';
		}
		if ($this->result !== null && $this->result !== '' && !in_array($this->result, self::RESULTS, true)) {
			return 'BeezicmsErrorCheckResult';
		}
		return '';
	}
}
