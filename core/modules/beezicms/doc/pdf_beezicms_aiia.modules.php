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
 * \file    core/modules/beezicms/doc/pdf_beezicms_aiia.modules.php
 * \ingroup beezicms
 * \brief   PDF model: AI system impact assessment (spec 6.7, ISO/IEC 42001): the system, the affected parties, the impacts, severity and likelihood, mitigations and conclusion
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * AI system impact assessment (spec 6.7, ISO/IEC 42001): the system, the affected parties, the impacts, severity and likelihood, mitigations and conclusion
 */
class pdf_beezicms_aiia
{
	/** @var string */
	public $name = 'beezicms_aiia';
	/** @var string */
	public $description = 'AI system impact assessment (spec 6.7, ISO/IEC 42001): the system, the affected parties, the impacts, severity and likelihood, mitigations and conclusion';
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
		$p->open('BeezicmsAiia', $obj->ref.' v'.(int) $obj->version, $status);
		$p->notice($langs->transnoentities('BeezicmsAiNotice'));
		$r = $this->db->query("SELECT ref, label, description, lifecycle_stage, intended_use FROM ".MAIN_DB_PREFIX."beezicms_aisystem WHERE rowid = ".(int) $obj->fk_aisystem);
		$s = $r ? $this->db->fetch_object($r) : null;
		if ($s) {
			$p->section('BeezicmsAiSystem');
			$p->keyValues(array($langs->transnoentities('Ref') => (string) $s->ref, $langs->transnoentities('Label') => (string) $s->label, $langs->transnoentities('Description') => (string) $s->description, $langs->transnoentities('BeezicmsField_intended_use') => (string) $s->intended_use));
		}
		$p->section('BeezicmsAiia');
		$p->objectFields($obj, array('fk_aisystem'));
	}
}
