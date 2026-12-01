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
 * \file    class/beezicmscatalog.class.php
 * \ingroup beezicms
 * \brief   Read access to the shared standards catalog and the few changes made outside the importer.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsaudittrail.class.php';
require_once __DIR__.'/../lib/beezicms.lib.php';

/**
 * Catalog queries.
 */
class BeezicmsCatalog
{
	public const STATUS_DRAFT = 0;
	public const STATUS_ACTIVE = 1;
	public const STATUS_PLANNED = 2;
	public const STATUS_WITHDRAWN = 9;

	/** @var string Error key of the last failed call */
	public $error = '';

	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Standards of the shared catalog with their number of requirements.
	 *
	 * @return list<object>
	 */
	public function listStandards(): array
	{
		$sql = "SELECT s.*, (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_requirement r WHERE r.fk_standard = s.rowid AND r.status <> 9) AS nb_req,";
		$sql .= " (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_requirement r WHERE r.fk_standard = s.rowid AND r.kind = 'control' AND r.status <> 9) AS nb_controls";
		$sql .= " FROM ".MAIN_DB_PREFIX."beezicms_standard s WHERE s.entity IN (".beezicmsCatalogEntities().") ORDER BY s.is_pseudo DESC, s.code, s.edition";
		$out = array();
		$resql = $this->db->query($sql);
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Language versions of the standards: locale => number of translated requirement titles, per standard id.
	 *
	 * @return array<int,array<string,int>>
	 */
	public function translationCounts(): array
	{
		$out = array();
		$sql = "SELECT r.fk_standard, t.lang, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_requirement_i18n t INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = t.fk_requirement GROUP BY r.fk_standard, t.lang";
		$resql = $this->db->query($sql);
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$out[(int) $o->fk_standard][(string) $o->lang] = (int) $o->n;
		}
		return $out;
	}

	/**
	 * Changes the status of a standard (draft, active, planned, withdrawn) and writes the trail.
	 *
	 * @param  int    $id     Standard id
	 * @param  int    $status New status
	 * @param  User   $user   User (catalog->write, checked by the caller)
	 * @param  string $reason Reason (typed by the user)
	 * @return bool
	 */
	public function setStandardStatus(int $id, int $status, $user, string $reason = ''): bool
	{
		if (!in_array($status, array(self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_PLANNED, self::STATUS_WITHDRAWN), true)) {
			$this->error = 'BeezicmsErrorBadStatus';
			return false;
		}
		$resql = $this->db->query("SELECT code, edition, status, is_pseudo FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".$id." AND entity = 0");
		$s = $resql ? $this->db->fetch_object($resql) : null;
		if (!$s) {
			$this->error = 'BeezicmsErrorNotFound';
			return false;
		}
		if ((int) $s->status === $status) {
			return true;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_standard SET status = ".$status.", fk_user_modif = ".(int) $user->id." WHERE rowid = ".$id);
		if (!$ok || $audit->record($user, 'BEEZICMS_STANDARD_STATUS', 'beezicms_standard', $id, $s->code.' '.$s->edition, array(array('field' => 'status', 'old' => (int) $s->status, 'new' => $status)), $reason, 'ui') < 0) {
			$this->db->rollback();
			$this->error = 'BeezicmsErrorDatabase';
			return false;
		}
		$this->db->commit();
		$this->refreshAiFlag();
		return true;
	}

	/**
	 * Keeps the setting BEEZICMS_AI_ACTIVE up to date: 1 when a standard that has AI features (ISO/IEC 42001) is active or planned.
	 * The AI menus read it, so they appear only then (AI1).
	 *
	 * @return void
	 */
	public function refreshAiFlag(): void
	{
		global $conf;
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND has_ai_features = 1 AND status IN (".self::STATUS_ACTIVE.", ".self::STATUS_PLANNED.")");
		$o = $r ? $this->db->fetch_object($r) : null;
		$on = $o && (int) $o->n > 0 ? '1' : '0';
		if (getDolGlobalString('BEEZICMS_AI_ACTIVE', '') !== $on) {
			dolibarr_set_const($this->db, 'BEEZICMS_AI_ACTIVE', $on, 'chaine', 0, '', $conf->entity);
		}
	}

	/**
	 * Requirements for a list page.
	 *
	 * @param  int         $standardId Standard id (0 = all)
	 * @param  string      $kind       clause, control_group, control or ''
	 * @param  string      $search     Text searched in key and title (English and translated)
	 * @param  int         $limit      Page size
	 * @param  int         $offset     Offset
	 * @return array{rows:list<object>,total:int}
	 */
	public function listRequirements(int $standardId, string $kind, string $search, int $limit, int $offset): array
	{
		$where = " WHERE r.entity IN (".beezicmsCatalogEntities().") AND r.status <> 9";
		if ($standardId > 0) {
			$where .= " AND r.fk_standard = ".$standardId;
		}
		if (in_array($kind, array('clause', 'control_group', 'control'), true)) {
			$where .= " AND r.kind = '".$this->db->escape($kind)."'";
		}
		if ($search !== '') {
			$like = $this->db->escape($this->db->escapeforlike($search));
			$where .= " AND (r.req_key LIKE '%".$like."%' OR r.title LIKE '%".$like."%' OR EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_requirement_i18n t WHERE t.fk_requirement = r.rowid AND t.title LIKE '%".$like."%'))";
		}
		$from = " FROM ".MAIN_DB_PREFIX."beezicms_requirement r INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard";
		$resql = $this->db->query("SELECT COUNT(*) AS n".$from.$where);
		$total = ($resql && ($o = $this->db->fetch_object($resql))) ? (int) $o->n : 0;
		$rows = array();
		$resql = $this->db->query("SELECT r.*, s.code, s.edition".$from.$where." ORDER BY s.code, s.edition, r.position, r.rowid".$this->db->plimit($limit, $offset));
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$rows[] = $o;
		}
		return array('rows' => $rows, 'total' => $total);
	}

	/**
	 * Count of requirements whose paraphrase nobody has verified against a licensed copy (dashboard tile, spec 8.1).
	 *
	 * @return int
	 */
	public function countUnverified(): int
	{
		$sql = "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_requirement r INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard";
		$sql .= " WHERE r.entity IN (".beezicmsCatalogEntities().") AND r.status <> 9 AND s.is_pseudo = 0";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_requirement_text x WHERE x.fk_requirement = r.rowid AND x.entity = ".(int) $GLOBALS['conf']->entity." AND x.verified_by IS NOT NULL)";
		$resql = $this->db->query($sql);
		$o = $resql ? $this->db->fetch_object($resql) : null;
		return $o ? (int) $o->n : 0;
	}
}
