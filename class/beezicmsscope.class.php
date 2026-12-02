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
 * \file    class/beezicmsscope.class.php
 * \ingroup beezicms
 * \brief   Scope statement of the management system (spec 6.1): versioned, approved then frozen.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Scope statement version. A single integrated scope may be tagged with several standards.
 */
class BeezicmsScope extends BeezicmsCommonObject
{
	public $element = 'beezicms_scope';
	public $table_element = 'beezicms_scope';
	public $picto = 'fa-bullseye';
	public $family = 'context';
	public $refPrefix = 'SCP';
	public $approvable = true;
	public $versioned = true;
	public $frozenStatuses = array(2, 3);
	public $titleField = 'scope_text';
	public $listFields = array('ref', 'version', 'scope_text', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusDraft', 'status0'),
		1 => array('BeezicmsStatusInReview', 'status1'),
		2 => array('BeezicmsStatusApproved', 'status4'),
		3 => array('BeezicmsStatusSuperseded', 'status6'),
		9 => array('BeezicmsStatusWithdrawn', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(9), 3 => array(9));

	/** @var int|string|null */
	public $version;
	/** @var string|null */
	public $scope_text;
	/** @var string|null */
	public $boundaries;
	/** @var string|null */
	public $interfaces;
	/** @var string|null */
	public $exclusions;
	/** @var int|string|null */
	public $fk_doc;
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
			'version' => array('type' => 'integer', 'label' => 'BeezicmsField_version', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'default' => '1', 'noteditable' => 1, 'input' => 'number'),
			'scope_text' => array('type' => 'text', 'label' => 'BeezicmsField_scope_text', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'boundaries' => array('type' => 'text', 'label' => 'BeezicmsField_boundaries', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'interfaces' => array('type' => 'text', 'label' => 'BeezicmsField_interfaces', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'exclusions' => array('type' => 'text', 'label' => 'BeezicmsField_exclusions', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_doc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_doc', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 0),
			'fk_user_approve' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_approve', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => 0),
			'date_approve' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_approve', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0),
			'approval_comment' => array('type' => 'text', 'label' => 'BeezicmsField_approval_comment', 'enabled' => 1, 'position' => 82, 'notnull' => 0, 'visible' => 0),
			'self_approved' => array('type' => 'smallint', 'label' => 'BeezicmsField_self_approved', 'enabled' => 1, 'position' => 83, 'notnull' => 0, 'visible' => 0, 'default' => '0'),
			'self_approval_justification' => array('type' => 'text', 'label' => 'BeezicmsField_self_approval_justification', 'enabled' => 1, 'position' => 84, 'notnull' => 0, 'visible' => 0),
		);
	}

	/**
	 * The approved scope of the same standards becomes superseded (CX1). Tagged scopes supersede the approved ones that share
	 * a standard; an untagged scope (all standards) supersedes the approved untagged ones.
	 *
	 * @param  User $user User
	 * @return bool
	 */
	protected function supersedeSiblings($user): bool
	{
		global $conf;
		$mine = $this->getStandards();
		$resql = $this->db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE entity = ".(int) $conf->entity." AND status = 2 AND rowid <> ".(int) $this->id);
		if (!$resql) {
			return false;
		}
		$audit = new BeezicmsAuditTrail($this->db);
		$rows = array();
		while ($o = $this->db->fetch_object($resql)) {
			$rows[] = $o;
		}
		foreach ($rows as $o) {
			$other = new self($this->db);
			$other->id = (int) $o->rowid;
			$theirs = $other->getStandards();
			$overlap = ($mine === array() && $theirs === array()) || array_intersect($mine, $theirs) !== array();
			if (!$overlap) {
				continue;
			}
			if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = 3 WHERE rowid = ".(int) $o->rowid)
				|| $audit->record($user, $this->eventBase().'_SUPERSEDE', (string) $this->element, (int) $o->rowid, (string) $o->ref, array(array('field' => 'status', 'old' => 2, 'new' => 3)), 'superseded by '.$this->ref) < 0) {
				return false;
			}
		}
		return true;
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
