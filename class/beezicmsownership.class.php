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
 * \file    class/beezicmsownership.class.php
 * \ingroup beezicms
 * \brief   Who owns what: the records a user owns in the registers (spec 9.4, USER_DISABLE: records whose owner is disabled are shown
 *          on the dashboard so they can be reassigned) and the third party use check (COMPANY_DELETE).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsregistry.class.php';

/**
 * Ownership queries.
 */
class BeezicmsOwnership
{
	/**
	 * The owner column of a register, or ''.
	 *
	 * @param  BeezicmsCommonObject $obj Register object
	 * @return string
	 */
	private static function ownerColumn($obj): string
	{
		foreach (array('fk_user_owner', 'fk_user_lead', 'fk_user_chair', 'fk_user_evaluator') as $c) {
			if (isset($obj->fields[$c])) {
				return $c;
			}
		}
		return '';
	}

	/**
	 * Live records (not archived, not frozen at the end of their life) owned by a user, per register.
	 *
	 * @param  DoliDB $db  Database
	 * @param  int    $uid User id
	 * @return array<string,int> Register slug => number of records
	 */
	public static function ownedBy(DoliDB $db, int $uid): array
	{
		$out = array();
		foreach (array_keys(BeezicmsRegistry::all()) as $slug) {
			$obj = BeezicmsRegistry::make($slug, $db);
			$col = $obj !== null ? self::ownerColumn($obj) : '';
			if ($col === '') {
				continue;
			}
			$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX.$obj->table_element." WHERE entity IN (".getEntity($obj->element).") AND ".$col." = ".(int) $uid." AND status NOT IN (9)");
			$o = $r ? $db->fetch_object($r) : null;
			if ($o && (int) $o->n > 0) {
				$out[$slug] = (int) $o->n;
			}
		}
		return $out;
	}

	/**
	 * Live records whose owner is a disabled user, per register: they need a new owner.
	 *
	 * @param  DoliDB $db Database
	 * @return array<string,int>
	 */
	public static function ownedByDisabled(DoliDB $db): array
	{
		$out = array();
		foreach (array_keys(BeezicmsRegistry::all()) as $slug) {
			$obj = BeezicmsRegistry::make($slug, $db);
			$col = $obj !== null ? self::ownerColumn($obj) : '';
			if ($col === '' || in_array($slug, array('export', 'finding'), true)) {
				continue;
			}
			$open = $obj->approvable ? "t.status IN (0, 1, 2)" : "t.status NOT IN (9)";
			$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX.$obj->table_element." t JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = t.".$col." WHERE t.entity IN (".getEntity($obj->element).") AND u.statut = 0 AND ".$open);
			$o = $r ? $db->fetch_object($r) : null;
			if ($o && (int) $o->n > 0) {
				$out[$slug] = (int) $o->n;
			}
		}
		return $out;
	}

	/**
	 * Where a third party is used by a BeezICMS record whose history must stay readable.
	 *
	 * @param  DoliDB $db  Database
	 * @param  int    $soc Third party id
	 * @return array<string,int> Register => number of records
	 */
	public static function thirdpartyUse(DoliDB $db, int $soc): array
	{
		$checks = array(
			'supplier' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_supplier WHERE fk_soc = ".(int) $soc,
			'party' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_party WHERE fk_soc = ".(int) $soc,
			'aisystem' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_aisystem WHERE fk_soc_supplier = ".(int) $soc." OR rowid IN (SELECT fk_aisystem FROM ".MAIN_DB_PREFIX."beezicms_aisystem_soc WHERE fk_soc = ".(int) $soc.")",
			'legal' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_legal WHERE fk_soc = ".(int) $soc,
			'incident' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_incident_soc WHERE fk_soc = ".(int) $soc,
			'nc' => "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE fk_soc = ".(int) $soc,
		);
		$out = array();
		foreach ($checks as $k => $sql) {
			$r = $db->query($sql);
			$o = $r ? $db->fetch_object($r) : null;
			if ($o && (int) $o->n > 0) {
				$out[$k] = (int) $o->n;
			}
		}
		return $out;
	}
}
