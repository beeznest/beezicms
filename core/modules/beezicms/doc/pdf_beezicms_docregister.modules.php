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
 * \file    core/modules/beezicms/doc/pdf_beezicms_docregister.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Documented information register (spec 6.2, DI5): each document with the version in force, owner and next review
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Documented information register (spec 6.2, DI5): each document with the version in force, owner and next review
 */
class pdf_beezicms_docregister
{
	/** @var string */
	public $name = 'beezicms_docregister';
	/** @var string */
	public $description = 'Documented information register (spec 6.2, DI5): each document with the version in force, owner and next review';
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
		$p->open('BeezicmsDocs', '', '');
		$rows = array();
		$r = $this->db->query("SELECT d.ref, d.label, d.doc_type, d.fk_user_owner, d.date_next_review, d.status, v.version_label AS version FROM ".MAIN_DB_PREFIX."beezicms_doc d LEFT JOIN ".MAIN_DB_PREFIX."beezicms_docversion v ON v.rowid = d.current_version_id WHERE d.entity IN (".getEntity('beezicms_doc').") AND d.status <> 9 ORDER BY d.ref");
		$do = BeezicmsRegistry::make('doc', $this->db);
		$u = new User($this->db);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$owner = (int) $o->fk_user_owner > 0 && $u->fetch((int) $o->fk_user_owner) > 0 ? $u->getFullName($langs) : '';
			$rows[] = array((string) $o->ref, (string) $o->label, (string) $o->doc_type, $o->version !== null ? (string) $o->version : '', $owner, $o->date_next_review ? dol_print_date($this->db->jdate($o->date_next_review), 'day') : '', $langs->transnoentities((string) ($do->statusDefs[(int) $o->status][0] ?? '')));
		}
		$p->table(array($langs->transnoentities('Ref'), $langs->transnoentities('Label'), $langs->transnoentities('Type'), $langs->transnoentities('BeezicmsField_version'), $langs->transnoentities('BeezicmsField_fk_user_owner'), $langs->transnoentities('BeezicmsField_date_next_review'), $langs->transnoentities('Status')), $rows, array(14, 27, 11, 8, 16, 12, 12));
	}
}
