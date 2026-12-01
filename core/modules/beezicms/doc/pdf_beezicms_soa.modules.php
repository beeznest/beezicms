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
 * \file    core/modules/beezicms/doc/pdf_beezicms_soa.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Statement of Applicability, one line per control, with the paraphrase notice (spec 6.6, SA5)
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Statement of Applicability, one line per control, with the paraphrase notice (spec 6.6, SA5)
 */
class pdf_beezicms_soa
{
	/** @var string */
	public $name = 'beezicms_soa';
	/** @var string */
	public $description = 'Statement of Applicability, one line per control, with the paraphrase notice (spec 6.6, SA5)';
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
		$r = $this->db->query("SELECT code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".(int) $obj->fk_standard);
		$s = $r ? $this->db->fetch_object($r) : null;
		$p->open('BeezicmsSoa', $obj->ref.' v'.(int) $obj->version, $status);
		$p->keyValues(array($langs->transnoentities('BeezicmsField_fk_standard') => $s ? $s->code.' '.$s->edition : '', $langs->transnoentities('BeezicmsField_version') => (string) $obj->version, $langs->transnoentities('BeezicmsApprovedBy') => !empty($obj->fk_user_approve) ? trim(strip_tags((string) beezicmsFieldValue($this->db, array('input' => 'user'), $obj->fk_user_approve))).' - '.dol_print_date((int) $obj->date_approve, 'dayhour') : ''));
		$p->notice($langs->transnoentities('BeezicmsParaphraseNotice'));
		$rows = array();
		foreach ($obj->getLines() as $l) {
			$impl = $l->implementation_status ? $langs->transnoentities('BeezicmsImpl_'.$l->implementation_status) : '';
			$rows[] = array((string) $l->req_key, beezicmsRequirementTitle($this->db, (int) $l->fk_requirement, (string) $l->title, (string) $langs->defaultlang), $l->applicable === null ? '-' : ((int) $l->applicable ? $langs->transnoentities('Yes') : $langs->transnoentities('No')), trim((string) $l->justification.' '.(string) $l->inclusion_reasons), $impl, (string) $l->risk_refs);
		}
		$p->table(array($langs->transnoentities('BeezicmsSoaControl'), $langs->transnoentities('Label'), $langs->transnoentities('BeezicmsApplicable'), $langs->transnoentities('BeezicmsField_justification'), $langs->transnoentities('BeezicmsImplementation'), $langs->transnoentities('BeezicmsRisks')), $rows, array(9, 31, 9, 25, 14, 12));
	}
}
