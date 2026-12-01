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
 * \file    class/beezicmsdoc.class.php
 * \ingroup beezicms
 * \brief   Documented information register (spec 6.2, clauses 7.5.1 to 7.5.3): one entry per document, its versions are
 *          BeezicmsDocVersion. Status: 0 draft (no approved version yet), 1 in force, 9 withdrawn.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Register entry of a controlled document.
 */
class BeezicmsDoc extends BeezicmsCommonObject
{
	public $element = 'beezicms_doc';
	public $table_element = 'beezicms_doc';
	public $picto = 'fa-file-alt';
	public $family = 'docs';
	public $refPrefix = 'DOC';
	public $reviewable = true;
	public $initialStatus = 0;
	public $activeStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'doc_type', 'fk_user_owner', 'current_version_id', 'date_next_review', '@ackrate', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInForce', 'status4'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(9), 1 => array(9), 9 => array(0));

	/** @var string|null */
	public $label;
	/** @var string|null */
	public $doc_type;
	/** @var string|null */
	public $origin;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var string|null */
	public $classification;
	/** @var string|null */
	public $storage_location;
	/** @var int|string|null */
	public $retention_months;
	/** @var string|null */
	public $retention_basis;
	/** @var string|null */
	public $disposal_method;
	/** @var int|string|null */
	public $requires_ack;
	/** @var string|null */
	public $audience;
	/** @var int|string|null */
	public $fk_usergroup;
	/** @var int|string|null */
	public $current_version_id;
	/** @var int|string|null */
	public $date_last_review;
	/** @var int|string|null */
	public $review_interval_months;
	/** @var int|string|null */
	public $date_next_review;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'doc_type' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_doc_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'doc_type', 'required' => 1),
			'origin' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_origin', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => array('internal' => 'BeezicmsIssueInternal', 'external' => 'BeezicmsIssueExternal')),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'classification' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_classification', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'dict' => 'classification'),
			'storage_location' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_storage_location', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'retention_months' => array('type' => 'integer', 'label' => 'BeezicmsField_retention_months', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'retention_basis' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_retention_basis', 'enabled' => 1, 'position' => 81, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'disposal_method' => array('type' => 'varchar(64)', 'label' => 'BeezicmsField_disposal_method', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'requires_ack' => array('type' => 'smallint', 'label' => 'BeezicmsField_requires_ack', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno', 'default' => '0'),
			'audience' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_audience', 'enabled' => 1, 'position' => 91, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_usergroup' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_usergroup', 'enabled' => 1, 'position' => 92, 'notnull' => -1, 'visible' => 3, 'input' => 'usergroup'),
			'current_version_id' => array('type' => 'integer', 'label' => 'BeezicmsField_current_version_id', 'enabled' => 1, 'position' => 95, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'link', 'linktable' => 'beezicms_docversion'),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 100, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 101, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 102, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * A document with versions is never deleted (withdraw it); an empty draft entry can be.
	 *
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_docversion WHERE fk_doc = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if ($o && (int) $o->n > 0) {
			return $this->fail('BeezicmsErrorDocHasVersions');
		}
		return parent::delete($user, $reason, $origin);
	}

	/**
	 * Versions of the document, newest first.
	 *
	 * @return list<object> Rows with rowid, ref, version_label, status, date_effective, sha256
	 */
	public function versions(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, ref, version_label, status, date_effective, sha256, change_summary FROM ".MAIN_DB_PREFIX."beezicms_docversion WHERE fk_doc = ".(int) $this->id." AND entity IN (".getEntity('beezicms_docversion').") ORDER BY rowid DESC");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Creates the next version of this document as a draft (the version label is typed by the user).
	 *
	 * @param  User   $user          User (right write)
	 * @param  string $versionLabel  Label (1.0, 1.1...)
	 * @param  string $changeSummary What changed (required from the second version)
	 * @return int                   Id of the new version, or -1
	 */
	public function addVersion($user, string $versionLabel, string $changeSummary = '')
	{
		if ((int) $this->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		require_once __DIR__.'/beezicmsdocversion.class.php';
		$v = new BeezicmsDocVersion($this->db);
		$v->fk_doc = (int) $this->id;
		$v->version_label = trim($versionLabel);
		$v->change_summary = trim($changeSummary) !== '' ? trim($changeSummary) : null;
		$id = $v->create($user);
		if ($id < 0) {
			return $this->fail($v->error);
		}
		return $id;
	}
}
