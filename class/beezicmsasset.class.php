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
 * \file    class/beezicmsasset.class.php
 * \ingroup beezicms
 * \brief   Inventory of information and other associated assets (spec 6.3), so that risks can be assessed on them.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Asset: information, software, hardware, service, people, site.
 */
class BeezicmsAsset extends BeezicmsCommonObject
{
	public $element = 'beezicms_asset';
	public $table_element = 'beezicms_asset';
	public $picto = 'fa-server';
	public $family = 'risk';
	public $refPrefix = 'AST';
	public $reviewable = true;
	public $initialStatus = 1;
	public $titleField = 'label';
	public $listFields = array('ref', 'label', 'asset_type', 'fk_user_owner', 'classification', 'date_next_review', 'status');
	public $filterFields = array('asset_type', 'classification');
	public $statusDefs = array(
		1 => array('BeezicmsStatusInUse', 'status4'),
		2 => array('BeezicmsStatusBeingDisposed', 'status1'),
		9 => array('BeezicmsStatusDisposed', 'status9'),
	);
	public $transitions = array(1 => array(2, 9), 2 => array(1, 9), 9 => array(1));

	/** @var string|null */
	public $label;
	/** @var string|null */
	public $description;
	/** @var string|null */
	public $asset_type;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var string|null */
	public $classification;
	/** @var int|string|null */
	public $confidentiality;
	/** @var int|string|null */
	public $integrity;
	/** @var int|string|null */
	public $availability;
	/** @var int|string|null */
	public $contains_personal_data;
	/** @var string|null */
	public $location;
	/** @var int|string|null */
	public $fk_soc_supplier;
	/** @var int|string|null */
	public $fk_soc_client;
	/** @var int|string|null */
	public $fk_product;
	/** @var int|string|null */
	public $fk_process;
	/** @var int|string|null */
	public $date_disposal;
	/** @var string|null */
	public $disposal_method;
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
		$cia = array('1' => 'BeezicmsLevel1', '2' => 'BeezicmsLevel2', '3' => 'BeezicmsLevel3', '4' => 'BeezicmsLevel4', '5' => 'BeezicmsLevel5');
		return array(
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'description' => array('type' => 'text', 'label' => 'BeezicmsField_description', 'enabled' => 1, 'position' => 25, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'asset_type' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_asset_type', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'asset_type', 'required' => 1),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'classification' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_classification', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'dict' => 'classification'),
			'confidentiality' => array('type' => 'smallint', 'label' => 'BeezicmsField_confidentiality', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'options' => $cia),
			'integrity' => array('type' => 'smallint', 'label' => 'BeezicmsField_integrity', 'enabled' => 1, 'position' => 61, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'options' => $cia),
			'availability' => array('type' => 'smallint', 'label' => 'BeezicmsField_availability', 'enabled' => 1, 'position' => 62, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'options' => $cia),
			'contains_personal_data' => array('type' => 'smallint', 'label' => 'BeezicmsField_contains_personal_data', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'yesno', 'default' => '0'),
			'location' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_location', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_soc_supplier' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc_supplier', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'fk_soc_client' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc_client', 'enabled' => 1, 'position' => 91, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'fk_product' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_product', 'enabled' => 1, 'position' => 92, 'notnull' => -1, 'visible' => 0),
			'fk_process' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_process', 'enabled' => 1, 'position' => 95, 'notnull' => -1, 'visible' => 3, 'input' => 'object', 'objtable' => 'beezicms_process'),
			'date_disposal' => array('type' => 'date', 'label' => 'BeezicmsField_date_disposal', 'enabled' => 1, 'position' => 96, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'disposal_method' => array('type' => 'varchar(64)', 'label' => 'BeezicmsField_disposal_method', 'enabled' => 1, 'position' => 97, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'text'),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 100, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 101, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 102, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * Disposal needs a date and a method (AS2): the asset moves to status 9 with both recorded.
	 *
	 * @param  User   $user   User (right write)
	 * @param  int    $date   Disposal date (timestamp)
	 * @param  string $method Method (delete, return, destroy...)
	 * @return int
	 */
	public function dispose($user, int $date, string $method)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$method = trim($method);
		if ($date <= 0 || $method === '') {
			return $this->fail('BeezicmsErrorAssetDisposal');
		}
		$this->pendingColumnsSql = ", date_disposal = '".$this->db->idate($date)."', disposal_method = '".$this->db->escape(dol_substr($method, 0, 64))."'";
		$res = $this->changeStatus($user, 9, 'DISPOSE', $method, array(array('field' => 'date_disposal', 'old' => null, 'new' => dol_print_date($date, 'dayrfc')), array('field' => 'disposal_method', 'old' => null, 'new' => $method)));
		if ($res > 0) {
			$this->date_disposal = $date;
			$this->disposal_method = $method;
		}
		return $res;
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$out = array();
		if ($this->can($user, 'write') && (int) $this->status === 1) {
			$out[] = array('action' => 'startdisposal', 'label' => 'BeezicmsAssetStartDisposal', 'css' => 'butAction', 'fields' => array());
		}
		if ($this->can($user, 'write') && (int) $this->status === 2) {
			$out[] = array('action' => 'backinuse', 'label' => 'BeezicmsAssetBackInUse', 'css' => 'butAction', 'fields' => array());
		}
		if ($this->can($user, 'write') && in_array((int) $this->status, array(1, 2), true)) {
			$out[] = array('action' => 'dispose', 'label' => 'BeezicmsAssetDispose', 'css' => 'butActionDelete', 'fields' => array(array('date', 'date', 'BeezicmsField_date_disposal', 1), array('method', 'text', 'BeezicmsField_disposal_method', 1)));
		}
		return $out;
	}

	/**
	 * @param  string              $action Action
	 * @param  User                $user   User
	 * @param  array<string,mixed> $args   Values
	 * @return int
	 */
	public function runWorkflow(string $action, $user, array $args)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		switch ($action) {
			case 'startdisposal':
				return $this->changeStatus($user, 2, 'DISPOSAL_STARTED');
			case 'backinuse':
				return $this->changeStatus($user, 1, 'BACK_IN_USE');
			case 'dispose':
				return $this->dispose($user, (int) ($args['date'] ?? 0), (string) ($args['method'] ?? ''));
		}
		return parent::runWorkflow($action, $user, $args);
	}

	/**
	 * Risks that concern this asset (AS3).
	 *
	 * @return list<object> Rows with rowid, ref, label, status, inherent_level, residual_level
	 */
	public function risks(): array
	{
		$out = array();
		$r = $this->db->query("SELECT k.rowid, k.ref, k.label, k.status, k.inherent_level, k.residual_level FROM ".MAIN_DB_PREFIX."beezicms_risk k INNER JOIN ".MAIN_DB_PREFIX."beezicms_risk_asset ra ON ra.fk_risk = k.rowid WHERE ra.fk_asset = ".(int) $this->id." AND k.entity IN (".getEntity('beezicms_risk').") ORDER BY k.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}
}
