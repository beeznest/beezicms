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
 * \file    class/beezicmsparty.class.php
 * \ingroup beezicms
 * \brief   Interested parties and their requirements (spec 6.1, clause 4.2).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Interested party, optionally linked to a Dolibarr third party.
 */
class BeezicmsParty extends BeezicmsCommonObject
{
	public $element = 'beezicms_party';
	public $table_element = 'beezicms_party';
	public $picto = 'fa-users';
	public $family = 'context';
	public $refPrefix = 'IP';
	public $reviewable = true;
	public $initialStatus = 1;
	public $titleField = 'party_name';
	public $listFields = array('ref', 'party_name', 'party_category', 'addressed_by_system', 'date_next_review', 'status');
	public $statusDefs = array(
		1 => array('BeezicmsStatusActive', 'status4'),
		9 => array('BeezicmsStatusArchived', 'status9'),
	);
	public $transitions = array(1 => array(9), 9 => array(1));

	/** @var int|string|null */
	public $fk_soc;
	/** @var string|null */
	public $party_name;
	/** @var string|null */
	public $party_category;
	/** @var string|null */
	public $requirements;
	/** @var int|string|null */
	public $addressed_by_system;
	/** @var string|null */
	public $addressed_note;
	/** @var int|string|null */
	public $fk_legal;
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
			'fk_soc' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc', 'enabled' => 1, 'position' => 20, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'party_name' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_party_name', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'searchall' => 1),
			'party_category' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_party_category', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'party_category'),
			'requirements' => array('type' => 'text', 'label' => 'BeezicmsField_requirements', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'required' => 1, 'searchall' => 1),
			'addressed_by_system' => array('type' => 'smallint', 'label' => 'BeezicmsField_addressed_by_system', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'yesno'),
			'addressed_note' => array('type' => 'text', 'label' => 'BeezicmsField_addressed_note', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_legal' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_legal', 'enabled' => 1, 'position' => 75, 'notnull' => -1, 'visible' => 0),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 91, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 92, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * Selecting a third party fills the name and the category (CX4).
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		if ((int) $this->fk_soc > 0 && (trim((string) $this->party_name) === '' || empty($this->party_category))) {
			$resql = $this->db->query("SELECT nom, client, fournisseur FROM ".MAIN_DB_PREFIX."societe WHERE rowid = ".(int) $this->fk_soc." AND entity IN (".getEntity('societe').")");
			if ($resql && ($o = $this->db->fetch_object($resql))) {
				if (trim((string) $this->party_name) === '') {
					$this->party_name = (string) $o->nom;
				}
				if (empty($this->party_category)) {
					$this->party_category = ((int) $o->fournisseur === 1) ? 'supplier' : (((int) $o->client > 0) ? 'client' : 'other');
				}
			}
		}
	}

	/**
	 * The name is required (from the third party or typed) and every party says whether the management system addresses
	 * its requirements, yes or no, before it can be active (CX3).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		if (trim((string) $this->party_name) === '') {
			return 'BeezicmsErrorRequired';
		}
		if ($this->addressed_by_system === null || $this->addressed_by_system === '' || !in_array((int) $this->addressed_by_system, array(0, 1), true)) {
			return 'BeezicmsErrorPartyAddressed';
		}
		return '';
	}
}
