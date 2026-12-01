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
 * \file    core/modules/beezicms/doc/pdf_beezicms_mreview.modules.php
 * \ingroup beezicms
 * \brief   PDF model: Management review minutes (spec 6.12, MR4): date, attendees, period, one section per input, discussion and outputs
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/lib/beezicms.lib.php', 0);

/**
 * Management review minutes (spec 6.12, MR4): date, attendees, period, one section per input, discussion and outputs
 */
class pdf_beezicms_mreview
{
	/** @var string */
	public $name = 'beezicms_mreview';
	/** @var string */
	public $description = 'Management review minutes (spec 6.12, MR4): date, attendees, period, one section per input, discussion and outputs';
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
		$p->open('BeezicmsMreviewMinutes', $obj->ref, $status);
		$p->objectFields($obj);
		$p->section('BeezicmsMrInputs');
		foreach ($obj->inputs() as $in) {
			$p->section($langs->transnoentities('BeezicmsMrInput_'.$in->input_code));
			$p->keyValues(array($langs->transnoentities('BeezicmsStandards') => (string) $in->standards_list, 'SHA-256' => (string) $in->snapshot_sha256, $langs->transnoentities('BeezicmsMrDiscussion') => (string) $in->discussion));
			$snap = json_decode((string) $in->snapshot_json, true);
			if (is_array($snap) && $snap) {
				$p->text(dol_trunc(json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1500));
			}
		}
		$p->section('BeezicmsMrOutputs');
		$rows = array();
		foreach ($obj->outputs() as $o) {
			$rows[] = array($langs->transnoentities('BeezicmsOutput_'.$o->output_type), (string) $o->description, (string) $o->ref, $o->date_due ? dol_print_date($this->db->jdate($o->date_due), 'day') : '');
		}
		$p->table(array($langs->transnoentities('Type'), $langs->transnoentities('Description'), $langs->transnoentities('Ref'), $langs->transnoentities('BeezicmsField_date_due')), $rows, array(20, 50, 15, 15));
	}
}
