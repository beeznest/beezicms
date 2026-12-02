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
 * \file    class/beezicmsimporttrail.class.php
 * \ingroup beezicms
 * \brief   Records in the audit trail the rows that Dolibarr's own Import module wrote straight into a register table (spec 8.4).
 *          The core importer inserts SQL rows and calls no hook, so the trail row (event <REGISTER>_IMPORT, origin import, the
 *          importing user as author) is written afterwards: by the cron job, and before any later change of the record (a record
 *          that was imported cannot be edited, submitted, approved or deleted before its trail row exists).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsregistry.class.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';

/**
 * Trail rows for imported records.
 */
class BeezicmsImportTrail
{
	/** Registers with an import profile in the descriptor */
	public const IMPORTABLE = array('asset', 'risk', 'party', 'issue', 'legal', 'supplier');

	/** @var string Output of the last cron run */
	public $output = '';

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
	 * Cron job: writes the missing trail rows of the importable registers.
	 *
	 * @return int 0 when done, 1 on error
	 */
	public function run(): int
	{
		$n = 0;
		foreach (self::IMPORTABLE as $slug) {
			$obj = BeezicmsRegistry::make($slug, $this->db);
			$r = $this->db->query("SELECT t.rowid FROM ".MAIN_DB_PREFIX.$obj->table_element." t WHERE t.entity IN (".getEntity($obj->element).") AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_audittrail a WHERE a.object_type = '".$this->db->escape((string) $obj->element)."' AND a.object_id = t.rowid) ORDER BY t.rowid LIMIT 500");
			$ids = array();
			while ($r && ($o = $this->db->fetch_object($r))) {
				$ids[] = (int) $o->rowid;
			}
			foreach ($ids as $id) {
				$one = BeezicmsRegistry::make($slug, $this->db);
				if ($one->fetch($id) > 0 && self::write($this->db, $one)) {
					$n++;
				} else {
					$this->output = 'Error on '.$slug.' '.$id;
					return 1;
				}
			}
		}
		$this->output = $n.' imported record(s) recorded in the audit trail';
		return 0;
	}

	/**
	 * Makes sure a record has its trail row before it is changed.
	 *
	 * @param  BeezicmsCommonObject $obj Record
	 * @return bool                      False when the row could not be written
	 */
	public static function ensure($obj): bool
	{
		if ((int) $obj->id <= 0) {
			return true;
		}
		$db = $obj->db;
		$r = $db->query("SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE object_type = '".$db->escape((string) $obj->element)."' AND object_id = ".(int) $obj->id." LIMIT 1");
		if ($r && $db->num_rows($r) > 0) {
			return true;
		}
		// A fresh copy: the caller's object holds changes that are not saved yet and must not be reloaded.
		$class = get_class($obj);
		$fresh = new $class($db);
		return $fresh->fetch((int) $obj->id) > 0 && self::write($db, $fresh);
	}

	/**
	 * Writes the import row of a record: defaults the review dates (as a created record has them), then the trail row in the same
	 * transaction, under the name of the user who imported (fk_user_creat).
	 *
	 * @param  DoliDB               $db  Database
	 * @param  BeezicmsCommonObject $obj Record, fetched
	 * @return bool
	 */
	private static function write(DoliDB $db, $obj): bool
	{
		$db->begin();
		if ($obj->reviewable && empty($obj->date_next_review)) {
			$interval = (int) $obj->review_interval_months > 0 ? (int) $obj->review_interval_months : getDolGlobalInt('BEEZICMS_DEFAULT_REVIEW_MONTHS', 12);
			$last = !empty($obj->date_last_review) ? (int) $obj->date_last_review : dol_mktime(12, 0, 0, (int) dol_print_date((int) $obj->date_creation, '%m'), (int) dol_print_date((int) $obj->date_creation, '%d'), (int) dol_print_date((int) $obj->date_creation, '%Y'));
			$next = beezicmsNextReview($last, $interval);
			$ok = $db->query("UPDATE ".MAIN_DB_PREFIX.$obj->table_element." SET review_interval_months = ".$interval.", date_last_review = '".$db->idate($last)."', date_next_review = ".($next > 0 ? "'".$db->idate($next)."'" : 'NULL')." WHERE rowid = ".(int) $obj->id);
			if (!$ok) {
				$db->rollback();
				return false;
			}
			$obj->fetch((int) $obj->id);
		}
		$creator = new User($db);
		$creator->fetch((int) $obj->fk_user_creat);
		$audit = new BeezicmsAuditTrail($db);
		if ($audit->record($creator, $obj->eventBase().'_IMPORT', (string) $obj->element, (int) $obj->id, (string) $obj->ref, beezicmsDiff(null, $obj->trailValues()), 'Imported with the Dolibarr import module; recorded afterwards', 'import', (int) $obj->entity) < 0) {
			$db->rollback();
			return false;
		}
		$db->commit();
		return true;
	}
}
