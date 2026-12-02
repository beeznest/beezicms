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
 * \file    class/beezicmsimporthelper.class.php
 * \ingroup beezicms
 * \brief   Computed columns of the import profiles declared in the descriptor (spec 8.4): the reference from the register's numbering
 *          mask and the creation date. Dolibarr calls one method of one class per row ("compute" rule), and the core importer checks
 *          no module right, so each call checks the write right of the register itself and refuses the row otherwise.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsregistry.class.php';

/**
 * Base of the per-register helpers (one tiny class per register because Dolibarr instantiates the class by name).
 */
abstract class BeezicmsImportHelper
{
	/** @var string */
	public $error = '';
	/** @var string[] */
	public $errors = array();
	/** @var string Register slug */
	protected $slug = '';
	/** @var DoliDB */
	protected $db;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @return BeezicmsCommonObject|null The register object when the current user may write it
	 */
	private function allowed()
	{
		global $user, $langs;
		$obj = BeezicmsRegistry::make($this->slug, $this->db);
		if (!isModEnabled('beezicms') || !$obj->can($user, 'write')) {
			$langs->load('beezicms@beezicms');
			$this->error = $langs->transnoentitiesnoconv('BeezicmsErrorRights');
			return null;
		}
		return $obj;
	}

	/**
	 * Reference of the new record, from the numbering mask of the register.
	 *
	 * @param  array<int,mixed>    $arrayrecord Row of the file (unused)
	 * @param  array<string,int>   $arrayfield  Columns of the file (unused)
	 * @param  int                 $pos         Position (unused)
	 * @return string
	 */
	public function ref(&$arrayrecord, $arrayfield, $pos)
	{
		global $langs;
		$obj = $this->allowed();
		if ($obj === null) {
			return '';
		}
		$ref = $obj->getNextRef();
		if (!is_string($ref) || $ref === '') {
			$langs->load('beezicms@beezicms');
			$this->error = $langs->transnoentitiesnoconv('BeezicmsErrorNumbering');
			return '';
		}
		return $ref;
	}

	/**
	 * Creation date of the new record (now).
	 *
	 * @param  array<int,mixed>    $arrayrecord Row of the file (unused)
	 * @param  array<string,int>   $arrayfield  Columns of the file (unused)
	 * @param  int                 $pos         Position (unused)
	 * @return string
	 */
	public function now(&$arrayrecord, $arrayfield, $pos)
	{
		if ($this->allowed() === null) {
			return '';
		}
		return $this->db->idate(dol_now());
	}
}

/** Import helper of the asset register */
class BeezicmsImportHelperAsset extends BeezicmsImportHelper
{
	protected $slug = 'asset';
}

/** Import helper of the risk register */
class BeezicmsImportHelperRisk extends BeezicmsImportHelper
{
	protected $slug = 'risk';
}

/** Import helper of the interested parties register */
class BeezicmsImportHelperParty extends BeezicmsImportHelper
{
	protected $slug = 'party';
}

/** Import helper of the issues register */
class BeezicmsImportHelperIssue extends BeezicmsImportHelper
{
	protected $slug = 'issue';
}

/** Import helper of the legal and contractual requirements register */
class BeezicmsImportHelperLegal extends BeezicmsImportHelper
{
	protected $slug = 'legal';
}

/** Import helper of the supplier evaluations register */
class BeezicmsImportHelperSupplier extends BeezicmsImportHelper
{
	protected $slug = 'supplier';
}
