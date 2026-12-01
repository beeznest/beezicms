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
 * \file    class/actions_beezicms.class.php
 * \ingroup beezicms
 * \brief   Hooks (spec 9.5), used only where a tab is not enough: on the third party card a row says when the supplier has an approved
 *          evaluation with a high or critical criticality.
 */

/**
 * Hook actions of the BeezICMS module.
 */
class ActionsBeezicms
{
	/** @var DoliDB */
	public $db;
	/** @var string */
	public $error = '';
	/** @var array<int,string> */
	public $errors = array();
	/** @var array<string,mixed> */
	public $results = array();
	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Hook of the optional rows of a card: the third party card gets a row "BeezICMS critical supplier" when an approved evaluation of
	 * that third party has criticality high or critical.
	 *
	 * @param  array<string,mixed> $parameters Hook parameters (context)
	 * @param  CommonObject        $object     Object (the third party)
	 * @param  string              $action     Action
	 * @param  HookManager         $hookmanager Hook manager
	 * @return int                              0 to go on, nothing replaced
	 */
	public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;
		if (!isModEnabled('beezicms') || empty($parameters['context']) || !in_array('thirdpartycard', explode(':', (string) $parameters['context']), true) || empty($object->id)) {
			return 0;
		}
		if (!$user->hasRight('beezicms', 'supplier', 'read')) {
			return 0;
		}
		$r = $this->db->query("SELECT ref, criticality FROM ".MAIN_DB_PREFIX."beezicms_supplier WHERE fk_soc = ".(int) $object->id." AND status = 2 AND criticality IN ('high', 'critical') AND entity IN (".getEntity('beezicms_supplier').") ORDER BY rowid DESC");
		$rows = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = $o;
		}
		if (!$rows) {
			return 0;
		}
		$langs->load('beezicms@beezicms');
		$labels = array();
		foreach ($rows as $o) {
			$labels[] = dol_escape_htmltag($o->ref).' ('.dol_escape_htmltag($langs->trans('BeezicmsCriticality'.ucfirst((string) $o->criticality))).')';
		}
		$this->resprints = '<tr><td>'.dol_escape_htmltag($langs->trans('BeezicmsCriticalSupplier')).'</td><td><span class="badge badge-status8">'.dol_escape_htmltag($langs->trans('BeezicmsCriticalSupplierBadge')).'</span> '.implode(', ', $labels).'</td></tr>';
		return 0;
	}
}
