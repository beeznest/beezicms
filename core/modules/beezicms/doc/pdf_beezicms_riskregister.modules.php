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
 * \file    core/modules/beezicms/doc/pdf_beezicms_riskregister.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Risk register and treatment actions (spec 6.4, 6.5)
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Risk register and treatment actions (spec 6.4, 6.5)
 */
class pdf_beezicms_riskregister
{
	/** @var string */
	public $name = 'beezicms_riskregister';
	/** @var string */
	public $description = 'Risk register and treatment actions (spec 6.4, 6.5)';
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
		$p->open('BeezicmsRiskRegisterTitle', '', '');
		$rows = array();
		$r = $this->db->query("SELECT ref, label, kind, fk_user_owner, inherent_level, residual_level, status FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE entity IN (".getEntity('beezicms_risk').") AND status <> 9 ORDER BY ref");
		$ro = BeezicmsRegistry::make('risk', $this->db);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = array((string) $o->ref, (string) $o->label, $langs->transnoentities((string) ($ro->statusDefs[(int) $o->status][0] ?? '')), $o->inherent_level ? beezicmsLevelLabel($this->db, (string) $o->inherent_level) : '', $o->residual_level ? beezicmsLevelLabel($this->db, (string) $o->residual_level) : '');
		}
		$p->table(array($langs->transnoentities('Ref'), $langs->transnoentities('Label'), $langs->transnoentities('Status'), $langs->transnoentities('BeezicmsInherent'), $langs->transnoentities('BeezicmsResidual')), $rows, array(14, 42, 14, 15, 15));
		$p->section('BeezicmsActions');
		$rows = array();
		$ao = BeezicmsRegistry::make('action', $this->db);
		$r = $this->db->query("SELECT ref, label, date_due, status FROM ".MAIN_DB_PREFIX."beezicms_action WHERE entity IN (".getEntity('beezicms_action').") AND action_type = 'risk_treatment' AND status <> 9 ORDER BY date_due");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = array((string) $o->ref, (string) $o->label, dol_print_date($this->db->jdate($o->date_due), 'day'), $langs->transnoentities((string) ($ao->statusDefs[(int) $o->status][0] ?? '')));
		}
		$p->table(array($langs->transnoentities('Ref'), $langs->transnoentities('Label'), $langs->transnoentities('BeezicmsField_date_due'), $langs->transnoentities('Status')), $rows, array(15, 55, 15, 15));
	}
}
