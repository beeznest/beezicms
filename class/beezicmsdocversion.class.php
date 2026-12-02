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
 * \file    class/beezicmsdocversion.class.php
 * \ingroup beezicms
 * \brief   Version of a controlled document (spec 6.2): draft, in review, approved (in force, files sealed with SHA-256),
 *          superseded when the next version is approved. At most one approved version per document (DI2).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsfiles.class.php';

/**
 * Document version with its files.
 */
class BeezicmsDocVersion extends BeezicmsCommonObject
{
	public $element = 'beezicms_docversion';
	public $table_element = 'beezicms_docversion';
	public $picto = 'fa-file-signature';
	public $family = 'docs';
	public $refPrefix = 'DVR';
	public $approvable = true;
	public $hasFiles = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'version_label';
	public $listFields = array('ref', 'fk_doc', 'version_label', 'date_effective', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(9), 3 => array(9));

	/** @var int|string|null */
	public $fk_doc;
	/** @var string|null */
	public $version_label;
	/** @var string|null */
	public $change_summary;
	/** @var int|string|null */
	public $fk_ecm_file;
	/** @var string|null */
	public $external_uri;
	/** @var string|null */
	public $sha256;
	/** @var int|string|null */
	public $date_effective;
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

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_doc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_doc', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 2, 'noteditable' => 1, 'input' => 'link', 'linktable' => 'beezicms_doc', 'required' => 1),
			'version_label' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_version_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'change_summary' => array('type' => 'text', 'label' => 'BeezicmsField_change_summary', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'external_uri' => array('type' => 'varchar(512)', 'label' => 'BeezicmsField_source_uri', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'sha256' => array('type' => 'varchar(64)', 'label' => 'BeezicmsField_sha256', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'text'),
			'date_effective' => array('type' => 'date', 'label' => 'BeezicmsField_date_effective', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'fk_ecm_file' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_ecm_file', 'enabled' => 1, 'position' => 75, 'notnull' => -1, 'visible' => 0),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The label is unique per document, a change summary is required from the second version, and an external address must
	 * be http or https.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$label = $this->db->escape(trim((string) $this->version_label));
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_docversion WHERE fk_doc = ".(int) $this->fk_doc." AND version_label = '".$label."' AND rowid <> ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if ($o && (int) $o->n > 0) {
			return 'BeezicmsErrorDocVersionLabelUsed';
		}
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_docversion WHERE fk_doc = ".(int) $this->fk_doc." AND rowid <> ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if ($o && (int) $o->n > 0 && trim((string) $this->change_summary) === '') {
			return 'BeezicmsErrorDocChangeSummary';
		}
		$uri = trim((string) $this->external_uri);
		if ($uri !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $uri)) {
			return 'BeezicmsErrorBadUri';
		}
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_doc WHERE rowid = ".(int) $this->fk_doc." AND entity IN (".getEntity('beezicms_doc').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		return ($o && (int) $o->n > 0) ? '' : 'BeezicmsErrorNotFound';
	}

	/**
	 * A version goes to review only with content: a file, or an external address (DI6).
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		$files = new BeezicmsFiles($this->db);
		if (trim((string) $this->external_uri) === '' && count($files->listFiles($this)) === 0) {
			return 'BeezicmsErrorDocNoContent';
		}
		return '';
	}

	/**
	 * Approval: the previous approved version becomes superseded, files are sealed with their SHA-256 (DI1), and the register
	 * entry points to this version. Withdrawal of the version in force sends the document back to draft.
	 *
	 * @param  User   $user  User
	 * @param  int    $new   New status
	 * @param  string $event Event suffix
	 * @return bool
	 */
	protected function afterStatusChange($user, int $new, string $event): bool
	{
		global $conf;
		$audit = new BeezicmsAuditTrail($this->db);
		if ($event === 'APPROVE') {
			if (!$this->supersedeSiblings($user)) {
				return false;
			}
			$files = new BeezicmsFiles($this->db);
			$sealed = $files->seal($this, $user);
			if ($sealed === null) {
				return false;
			}
			$mainHash = $sealed ? (string) reset($sealed) : '';
			$mainEcm = 0;
			if ($sealed) {
				$r = $this->db->query("SELECT fk_ecm_file FROM ".MAIN_DB_PREFIX."beezicms_file_seal WHERE entity = ".(int) $this->entity." AND object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id." ORDER BY filename LIMIT 1");
				$o = $r ? $this->db->fetch_object($r) : null;
				$mainEcm = $o ? (int) $o->fk_ecm_file : 0;
			}
			$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
			$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET sha256 = ".($mainHash !== '' ? "'".$mainHash."'" : 'NULL').", fk_ecm_file = ".($mainEcm > 0 ? $mainEcm : 'NULL').", date_effective = COALESCE(date_effective, '".$this->db->idate($today)."') WHERE rowid = ".(int) $this->id;
			if (!$this->db->query($sql)) {
				return false;
			}
			$r = $this->db->query("SELECT ref, current_version_id FROM ".MAIN_DB_PREFIX."beezicms_doc WHERE rowid = ".(int) $this->fk_doc);
			$d = $r ? $this->db->fetch_object($r) : null;
			if (!$d) {
				return false;
			}
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_doc SET current_version_id = ".(int) $this->id.", status = 1, fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $this->fk_doc)
				|| $audit->record($user, 'BEEZICMS_DOC_VERSION_IN_FORCE', 'beezicms_doc', (int) $this->fk_doc, (string) $d->ref, array(array('field' => 'current_version_id', 'old' => $d->current_version_id, 'new' => (int) $this->id), array('field' => 'status', 'old' => null, 'new' => 1)), (string) $this->ref) < 0) {
				return false;
			}
			$this->sha256 = $mainHash;
			return true;
		}
		if ($event === 'WITHDRAW') {
			$r = $this->db->query("SELECT ref, current_version_id FROM ".MAIN_DB_PREFIX."beezicms_doc WHERE rowid = ".(int) $this->fk_doc);
			$d = $r ? $this->db->fetch_object($r) : null;
			if ($d && (int) $d->current_version_id === (int) $this->id) {
				if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_doc SET current_version_id = NULL, status = 0, fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $this->fk_doc)
					|| $audit->record($user, 'BEEZICMS_DOC_VERSION_WITHDRAWN', 'beezicms_doc', (int) $this->fk_doc, (string) $d->ref, array(array('field' => 'current_version_id', 'old' => (int) $this->id, 'new' => null), array('field' => 'status', 'old' => 1, 'new' => 0)), (string) $this->ref) < 0) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * The approved version of the same document becomes superseded (DI2).
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		$r = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE fk_doc = ".(int) $this->fk_doc." AND status = 2 AND rowid <> ".(int) $this->id);
		if (!$r) {
			return false;
		}
		$rows = array();
		while ($o = $this->db->fetch_object($r)) {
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
	 * Deletes a draft version with its files (files of a draft are never sealed).
	 *
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		$dir = BeezicmsFiles::dirOf($this);
		$ref = (string) $this->ref;
		$res = parent::delete($user, $reason, $origin);
		if ($res > 0 && $dir !== '' && is_dir($dir)) {
			$rel = preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'\/?/', '', $dir);
			$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."ecm_files WHERE filepath = '".$this->db->escape((string) $rel)."' AND entity = ".(int) $this->entity);
			dol_delete_dir_recursive($dir);
		}
		return $res;
	}

	/**
	 * A version of a policy is approved by the top management group when one is configured (spec D6).
	 *
	 * @return bool
	 */
	public function requiresTopManagement(): bool
	{
		$r = $this->db->query("SELECT doc_type FROM ".MAIN_DB_PREFIX."beezicms_doc WHERE rowid = ".(int) $this->fk_doc);
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o && (string) $o->doc_type === 'policy';
	}
}
