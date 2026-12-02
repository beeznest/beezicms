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
 * \file    class/beezicmssoa.class.php
 * \ingroup beezicms
 * \brief   Statement of Applicability per standard (spec 6.6): one line per control (soa_line = 1 in the catalog), created with the
 *          SoA (93 for ISO/IEC 27001:2022, 38 for ISO/IEC 42001:2023). Versioned, approved then frozen; a new version copies the lines.
 *          A control linked to a risk is proposed as applicable with the reason "risk" (SA3).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Statement of Applicability version with its lines.
 */
class BeezicmsSoa extends BeezicmsCommonObject
{
	public $element = 'beezicms_soa';
	public $table_element = 'beezicms_soa';
	public $picto = 'fa-list-check';
	public $family = 'soa';
	public $refPrefix = 'SOA';
	public $hasFiles = true;
	public $approvable = true;
	public $versioned = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'version';
	public $rightMap = array('delete' => 'write');
	public $listFields = array('ref', 'fk_standard', 'version', 'status');
	public $filterFields = array('fk_standard');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(0, 2, 9), 2 => array(9), 3 => array(9));

	/** @var int|string|null */
	public $fk_standard;
	/** @var int|string|null */
	public $version;
	/** @var int|string|null */
	public $fk_scope;
	/** @var int|string|null */
	public $fk_rtp;
	/** @var int|string|null */
	public $fk_user_approve;
	/** @var int|string|null */
	public $date_approve;
	/** @var string|null */
	public $approval_comment;
	/** @var int|string|null */
	public $self_approved;
	/** @var string|null */
	public $self_approval_justification;
	/** @var int|string|null */
	public $fk_user_creat;

	/** Reasons a control is included (spec 6.6). */
	public const REASONS = array('risk', 'legal', 'contract', 'client_requirement', 'best_practice', 'other');

	/** Implementation statuses of a line. */
	public const IMPL = array('not_started', 'planned', 'partial', 'implemented', 'not_applicable');

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_standard' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_standard', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'standard', 'required' => 1),
			'version' => array('type' => 'integer', 'label' => 'BeezicmsField_version', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'default' => '1', 'noteditable' => 1, 'input' => 'number'),
			'fk_scope' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_scope', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_scope', 'objlabel' => 'scope_text'),
			'fk_rtp' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_rtp', 'enabled' => 1, 'position' => 41, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_rtp'),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The standard must have an SoA (has_soa) and be known.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if (!$creating) {
			$r0 = $this->db->query("SELECT fk_standard FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".(int) $this->id);
			$o0 = $r0 ? $this->db->fetch_object($r0) : null;
			if ($o0 && (int) $o0->fk_standard !== (int) $this->fk_standard) {
				return 'BeezicmsErrorSoaStandardLocked';
			}
		}
		$r = $this->db->query("SELECT has_soa FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".(int) $this->fk_standard." AND entity = 0 AND status <> 9");
		$o = $r ? $this->db->fetch_object($r) : null;
		return ($o && (int) $o->has_soa === 1) ? '' : 'BeezicmsErrorSoaStandard';
	}

	/**
	 * Creates the lines (SA1): one per control of the standard, or a copy of the previous version.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function afterCreate($user): bool
	{
		global $conf;
		if ((int) $this->sourceId > 0) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_soaline (entity, fk_soa, fk_requirement, applicable, inclusion_reasons, justification, implementation_status, implementation_note, fk_user_owner, target_date, date_creation, fk_user_creat, status)";
			$sql .= " SELECT entity, ".(int) $this->id.", fk_requirement, applicable, inclusion_reasons, justification, implementation_status, implementation_note, fk_user_owner, target_date, '".$this->db->idate(dol_now())."', ".(int) $user->id.", 0 FROM ".MAIN_DB_PREFIX."beezicms_soaline WHERE fk_soa = ".(int) $this->sourceId;
			return (bool) $this->db->query($sql);
		}
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_soaline (entity, fk_soa, fk_requirement, implementation_status, date_creation, fk_user_creat, status)";
		$sql .= " SELECT ".(int) $conf->entity.", ".(int) $this->id.", r.rowid, 'not_started', '".$this->db->idate(dol_now())."', ".(int) $user->id.", 0 FROM ".MAIN_DB_PREFIX."beezicms_requirement r WHERE r.fk_standard = ".(int) $this->fk_standard." AND r.soa_line = 1 AND r.status <> 9 AND r.entity = 0 ORDER BY r.position";
		return (bool) $this->db->query($sql);
	}

	/**
	 * Deletes a draft SoA with its lines.
	 *
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		$id = (int) $this->id;
		$res = parent::delete($user, $reason, $origin);
		if ($res > 0) {
			$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_soaline WHERE fk_soa = ".$id);
		}
		return $res;
	}

	/**
	 * Lines of the SoA with their control, the risks that point at the control, and how much evidence it has.
	 *
	 * @param  string $filter '', undecided, notimplemented or noevidence
	 * @return list<object>
	 */
	public function getLines(string $filter = ''): array
	{
		$sql = "SELECT l.*, r.req_key, r.title, r.position, g.req_key AS group_key,";
		$sql .= " (SELECT GROUP_CONCAT(DISTINCT k.ref ORDER BY k.ref SEPARATOR ', ') FROM ".MAIN_DB_PREFIX."beezicms_risk_control rc INNER JOIN ".MAIN_DB_PREFIX."beezicms_risk k ON k.rowid = rc.fk_risk WHERE rc.fk_requirement = l.fk_requirement AND k.status <> 9 AND k.entity = l.entity) AS risk_refs,";
		$sql .= " ((SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_evidence_link e WHERE e.fk_requirement = l.fk_requirement AND e.link_mode = 'manual' AND e.entity = l.entity)";
		$sql .= " + (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_risk_control rc2 WHERE rc2.fk_requirement = l.fk_requirement AND rc2.entity = l.entity)";
		$sql .= " + (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_action a WHERE a.fk_requirement = l.fk_requirement AND a.status <> 9 AND a.entity = l.entity)) AS evidence";
		$sql .= " FROM ".MAIN_DB_PREFIX."beezicms_soaline l INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = l.fk_requirement LEFT JOIN ".MAIN_DB_PREFIX."beezicms_requirement g ON g.rowid = r.fk_parent";
		$sql .= " WHERE l.fk_soa = ".(int) $this->id;
		if ($filter === 'undecided') {
			$sql .= " AND l.applicable IS NULL";
		} elseif ($filter === 'notimplemented') {
			$sql .= " AND l.applicable = 1 AND l.implementation_status <> 'implemented'";
		}
		$sql .= " ORDER BY r.position, r.rowid";
		$out = array();
		$res = $this->db->query($sql);
		while ($res && ($o = $this->db->fetch_object($res))) {
			if ($filter === 'noevidence' && (int) $o->evidence > 0) {
				continue;
			}
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Proposes as applicable, with the reason "risk" (SA3), every undecided control that a live risk is linked to. Decided lines are
	 * never touched. One trail row for the whole refresh.
	 *
	 * @param  User $user User (right write)
	 * @return int        Number of lines proposed, -1 on error
	 */
	public function refreshFromRisks($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$n = 0;
		$keys = array();
		$this->db->begin();
		foreach ($this->getLines() as $l) {
			if ($l->applicable === null && $l->risk_refs !== null && $l->risk_refs !== '') {
				if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_soaline SET applicable = 1, inclusion_reasons = 'risk', fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $l->rowid)) {
					$this->db->rollback();
					return $this->fail('BeezicmsErrorDatabase');
				}
				$keys[] = $l->req_key;
				$n++;
			}
		}
		if ($n > 0) {
			$audit = new BeezicmsAuditTrail($this->db);
			if ($audit->record($user, $this->eventBase().'_PROPOSE', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'proposed_from_risks', 'old' => null, 'new' => implode(',', $keys))), '') < 0) {
				$this->db->rollback();
				return $this->fail('BeezicmsErrorDatabase');
			}
		}
		$this->db->commit();
		return $n;
	}

	/**
	 * Saves the edited lines (one form for all of them). Only changed lines are written, one trail row per changed line.
	 *
	 * @param  User                              $user User (right write)
	 * @param  array<int,array<string,mixed>>    $data Line id => applicable ('', 0, 1), reasons (list), justification, status, note, target (timestamp or null)
	 * @return int                                      Number of lines changed, or -1
	 */
	public function saveLines($user, array $data)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen() || (int) $this->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$lines = array();
		foreach ($this->getLines() as $l) {
			$lines[(int) $l->rowid] = $l;
		}
		$changed = 0;
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		foreach ($data as $id => $d) {
			$id = (int) $id;
			if (!isset($lines[$id])) {
				continue;
			}
			$l = $lines[$id];
			$app = ($d['applicable'] === '' || $d['applicable'] === null) ? null : ((int) $d['applicable'] ? 1 : 0);
			$reasons = array_values(array_intersect(self::REASONS, array_map('strval', (array) ($d['reasons'] ?? array()))));
			$reasonText = implode(',', $reasons);
			$just = trim((string) ($d['justification'] ?? ''));
			$impl = in_array((string) ($d['status'] ?? ''), self::IMPL, true) ? (string) $d['status'] : (string) $l->implementation_status;
			if ($app === 0) {
				$impl = 'not_applicable';
			}
			$note = trim((string) ($d['note'] ?? ''));
			$target = !empty($d['target']) ? (int) $d['target'] : null;
			$new = array('applicable' => $app, 'inclusion_reasons' => $reasonText === '' ? null : $reasonText, 'justification' => $just === '' ? null : $just, 'implementation_status' => $impl, 'implementation_note' => $note === '' ? null : $note, 'target_date' => $target);
			$old = array('applicable' => $l->applicable === null ? null : (int) $l->applicable, 'inclusion_reasons' => $l->inclusion_reasons, 'justification' => $l->justification, 'implementation_status' => $l->implementation_status, 'implementation_note' => $l->implementation_note, 'target_date' => $l->target_date ? $this->db->jdate($l->target_date) : null);
			$diff = beezicmsDiff($old, $new);
			if ($diff === array()) {
				continue;
			}
			$sets = array();
			foreach ($new as $f => $v) {
				$sets[] = $f.' = '.($v === null ? 'NULL' : ($f === 'target_date' ? "'".$this->db->idate((int) $v)."'" : (is_int($v) ? $v : "'".$this->db->escape((string) $v)."'")));
			}
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_soaline SET ".implode(', ', $sets).", fk_user_modif = ".(int) $user->id." WHERE rowid = ".$id)
				|| $audit->record($user, $this->eventBase().'_LINE_MODIFY', (string) $this->element, (int) $this->id, (string) $this->ref.' '.$l->req_key, $diff, '') < 0) {
				$this->db->rollback();
				return $this->fail('BeezicmsErrorDatabase');
			}
			$changed++;
		}
		$this->db->commit();
		return $changed;
	}

	/**
	 * SA2: every line has an applicability decision, an exclusion has its justification, and an inclusion with no automatic reason
	 * has one too.
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		foreach ($this->getLines() as $l) {
			if ($l->applicable === null) {
				return 'BeezicmsErrorSoaUndecided';
			}
			$hasReason = $l->inclusion_reasons !== null && $l->inclusion_reasons !== '';
			if (trim((string) $l->justification) === '' && ((int) $l->applicable === 0 || !$hasReason)) {
				return 'BeezicmsErrorSoaJustification';
			}
		}
		return '';
	}

	/**
	 * The approved SoA of the same standard becomes superseded.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		global $conf;
		$r = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE entity = ".(int) $conf->entity." AND fk_standard = ".(int) $this->fk_standard." AND status = 2 AND rowid <> ".(int) $this->id);
		$rows = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = $o;
		}
		$audit = new BeezicmsAuditTrail($this->db);
		foreach ($rows as $o) {
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = 3 WHERE rowid = ".(int) $o->rowid)
				|| $audit->record($user, $this->eventBase().'_SUPERSEDE', (string) $this->element, (int) $o->rowid, (string) $o->ref, array(array('field' => 'status', 'old' => 2, 'new' => 3)), 'superseded by '.$this->ref) < 0) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Counts per implementation status and the number of undecided lines (SA6).
	 *
	 * @return array{total:int,undecided:int,by_status:array<string,int>,no_evidence:int}
	 */
	public function progress(): array
	{
		$out = array('total' => 0, 'undecided' => 0, 'by_status' => array_fill_keys(self::IMPL, 0), 'no_evidence' => 0);
		foreach ($this->getLines() as $l) {
			$out['total']++;
			if ($l->applicable === null) {
				$out['undecided']++;
			}
			$out['by_status'][(string) $l->implementation_status] = ($out['by_status'][(string) $l->implementation_status] ?? 0) + 1;
			if ((int) $l->evidence === 0 && (int) $l->applicable === 1) {
				$out['no_evidence']++;
			}
		}
		return $out;
	}

	/**
	 * CSV of the SoA with the paraphrase notice (SA5). Titles are shown in the language of the user.
	 *
	 * @param  string $locale Locale for the titles
	 * @return string
	 */
	public function toCsv(string $locale): string
	{
		global $langs;
		$h = fopen('php://temp', 'r+');
		fputcsv($h, array('# '.$langs->transnoentitiesnoconv('BeezicmsParaphraseNotice')), ',', '"', '\\');
		fputcsv($h, array('ref', 'control', 'title', 'applicable', 'reasons', 'justification', 'implementation_status', 'implementation_note', 'target_date', 'risks', 'evidence'), ',', '"', '\\');
		$safe = static function ($v) {
			$v = (string) $v;
			return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'".$v : $v;
		};
		foreach ($this->getLines() as $l) {
			fputcsv($h, array($this->ref, $l->req_key, $safe(beezicmsRequirementTitle($this->db, (int) $l->fk_requirement, (string) $l->title, $locale)), $l->applicable === null ? '' : ((int) $l->applicable ? 'yes' : 'no'), $l->inclusion_reasons, $safe($l->justification), $l->implementation_status, $safe($l->implementation_note), $l->target_date ? dol_print_date($this->db->jdate($l->target_date), 'dayrfc') : '', $l->risk_refs, $l->evidence), ',', '"', '\\');
		}
		rewind($h);
		$s = (string) stream_get_contents($h);
		fclose($h);
		return $s;
	}

	/**
	 * Approved by the top management group when one is configured (spec D6).
	 *
	 * @return bool
	 */
	public function requiresTopManagement(): bool
	{
		return true;
	}
}
