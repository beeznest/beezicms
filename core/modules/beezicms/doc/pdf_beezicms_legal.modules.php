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
 * \file    core/modules/beezicms/doc/pdf_beezicms_legal.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Legal, regulatory and contractual requirements register (spec 6.17): a record of what the organisation identified, not legal advice
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Legal, regulatory and contractual requirements register (spec 6.17): a record of what the organisation identified, not legal advice
 */
class pdf_beezicms_legal
{
	/** @var string */
	public $name = 'beezicms_legal';
	/** @var string */
	public $description = 'Legal, regulatory and contractual requirements register (spec 6.17): a record of what the organisation identified, not legal advice';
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
		$p->open('BeezicmsLegals', '', '');
		$p->notice($langs->transnoentities('BeezicmsLegalNotice'));
		$rows = array();
		$r = $this->db->query("SELECT ref, req_type, label, jurisdiction, compliance_status, date_next_review FROM ".MAIN_DB_PREFIX."beezicms_legal WHERE entity IN (".getEntity('beezicms_legal').") AND status <> 9 ORDER BY ref");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = array((string) $o->ref, $o->req_type ? $langs->transnoentities('BeezicmsLegal'.ucfirst(str_replace('_', '', ucwords((string) $o->req_type, '_')))) : '', (string) $o->label, (string) $o->jurisdiction, $o->compliance_status ? $langs->transnoentities('BeezicmsCompliance'.str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $o->compliance_status)))) : '', $o->date_next_review ? dol_print_date($this->db->jdate($o->date_next_review), 'day') : '');
		}
		$p->table(array($langs->transnoentities('Ref'), $langs->transnoentities('Type'), $langs->transnoentities('Label'), $langs->transnoentities('BeezicmsField_jurisdiction'), $langs->transnoentities('BeezicmsField_compliance_status'), $langs->transnoentities('BeezicmsField_date_next_review')), $rows, array(14, 11, 31, 13, 16, 15));
	}
}
