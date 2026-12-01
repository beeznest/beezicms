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
 * \file    core/modules/beezicms/doc/pdf_beezicms_auditreport.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Internal audit report (spec 6.9): identification, scope, criteria, auditor and independence, checklist with results, findings, conclusion
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Internal audit report (spec 6.9): identification, scope, criteria, auditor and independence, checklist with results, findings, conclusion
 */
class pdf_beezicms_auditreport
{
	/** @var string */
	public $name = 'beezicms_auditreport';
	/** @var string */
	public $description = 'Internal audit report (spec 6.9): identification, scope, criteria, auditor and independence, checklist with results, findings, conclusion';
	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Writes the content into the builder.
	 *
	 * @param  BeezicmsPdf               $p   Builder
	 * @param  BeezicmsCommonObject|null $obj Object (null for a register)
	 * @return void
	 */
	public function build(BeezicmsPdf $p, $obj): void
	{
		global $langs, $conf;
		if (!$obj) {
			return;
		}
		$status = $langs->transnoentities((string) ($obj->statusDefs[(int) $obj->status][0] ?? ''));
		$p->open('BeezicmsAuditReportTitle', $obj->ref, $status);
		$p->objectFields($obj, array('independence_warning', 'fk_auditprog'));
		$p->section('BeezicmsChecklist');
		$rows = array();
		foreach ($obj->checklist() as $c) {
			$rows[] = array((string) $c->question, (string) $c->evidence_seen, $c->result ? $langs->transnoentities('BeezicmsCheckResult_'.$c->result) : '');
		}
		$p->table(array($langs->transnoentities('BeezicmsField_question'), $langs->transnoentities('BeezicmsField_evidence_seen'), $langs->transnoentities('BeezicmsField_result')), $rows, array(40, 40, 20));
		$p->section('BeezicmsFindings');
		$rows = array();
		$fo = BeezicmsRegistry::make('finding', $this->db);
		$r = $this->db->query("SELECT finding_type, statement, evidence, fk_nc, status FROM ".MAIN_DB_PREFIX."beezicms_finding WHERE fk_audit = ".(int) $obj->id." AND status <> 9 ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = array($langs->transnoentities('BeezicmsFinding'.str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $o->finding_type)))), (string) $o->statement, (string) $o->evidence, $langs->transnoentities((string) ($fo->statusDefs[(int) $o->status][0] ?? '')));
		}
		$p->table(array($langs->transnoentities('Type'), $langs->transnoentities('BeezicmsField_statement'), $langs->transnoentities('BeezicmsField_evidence'), $langs->transnoentities('Status')), $rows, array(18, 42, 28, 12));
	}
}
