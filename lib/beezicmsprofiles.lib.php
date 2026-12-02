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
 * \file    lib/beezicmsprofiles.lib.php
 * \ingroup beezicms
 * \brief   Profiles of Dolibarr's Export and Import modules (spec 8.4), built from the field definitions of the register classes so
 *          that they follow the classes. Exports are limited by the read right of the register. The core importer checks no module
 *          right and writes SQL rows without hooks, so the descriptor offers an import profile only to a user who holds the write
 *          right of the register, the computed columns refuse the row otherwise, a record is always created as a draft (or active,
 *          for registers without approval) and the trail row is written afterwards (class BeezicmsImportTrail).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/../class/beezicmsregistry.class.php';

/** Registers offered to the Export module (the people registers with personal data are left out) */
const BEEZICMS_EXPORT_PROFILES = array('issue', 'party', 'process', 'doc', 'asset', 'risk', 'action', 'objective', 'audit', 'nc', 'incident', 'change', 'supplier', 'legal', 'role', 'aisystem');

/** Columns never exported or imported */
const BEEZICMS_PROFILE_SKIP = array('rowid', 'entity', 'tms', 'import_key', 'last_main_doc', 'model_pdf', 'note_private', 'fk_user_modif');

/**
 * Type of filter of the Export module for a field definition.
 *
 * @param  array<string,mixed> $def Field definition
 * @return string                   Text, Numeric, Date or Boolean
 */
function beezicmsProfileFilterType(array $def): string
{
	$t = (string) preg_replace('/\(.*$/', '', (string) ($def['type'] ?? 'text'));
	if (in_array($t, array('integer', 'int', 'smallint', 'double', 'price'), true)) {
		return 'Numeric';
	}
	if (in_array($t, array('date', 'datetime', 'timestamp'), true)) {
		return 'Date';
	}
	return 'Text';
}

/**
 * Export profiles: one per register of BEEZICMS_EXPORT_PROFILES.
 *
 * @param  DoliDB $db Database
 * @return list<array<string,mixed>> code, label, permission, fields, types, sql_end
 */
function beezicmsExportProfiles(DoliDB $db): array
{
	$out = array();
	foreach (BEEZICMS_EXPORT_PROFILES as $slug) {
		$obj = BeezicmsRegistry::make($slug, $db);
		$fields = array();
		$types = array();
		foreach ($obj->fields as $name => $def) {
			if (in_array($name, BEEZICMS_PROFILE_SKIP, true) || in_array((string) ($def['input'] ?? ''), array('password'), true)) {
				continue;
			}
			$fields['t.'.$name] = (string) ($def['label'] ?? $name);
			$types['t.'.$name] = beezicmsProfileFilterType($def);
		}
		$out[] = array(
			'code' => 'beezicms_'.$slug,
			'label' => (string) (BeezicmsRegistry::all()[$slug]['title'] ?? $slug),
			'permission' => array(array('beezicms', $obj->family, 'read')),
			'fields' => $fields,
			'types' => $types,
			'sql_end' => ' FROM '.MAIN_DB_PREFIX.$obj->table_element.' as t WHERE t.entity IN ('.getEntity($obj->element).')',
		);
	}
	return $out;
}

/**
 * Import profiles for the registers of BeezicmsImportTrail::IMPORTABLE that the current user may write.
 *
 * @param  DoliDB $db   Database
 * @param  User   $user Current user (null: none offered)
 * @return list<array<string,mixed>>
 */
function beezicmsImportProfiles(DoliDB $db, $user): array
{
	require_once __DIR__.'/../class/beezicmsimporttrail.class.php';
	require_once __DIR__.'/../class/beezicmsimporthelper.class.php';
	$out = array();
	if (!is_object($user) || empty($user->id)) {
		return $out;
	}
	foreach (BeezicmsImportTrail::IMPORTABLE as $slug) {
		$obj = BeezicmsRegistry::make($slug, $db);
		if (!$user->hasRight('beezicms', $obj->family, 'write')) {
			continue;
		}
		$fields = array();
		$regex = array();
		$example = array();
		$convert = array();
		foreach ($obj->fields as $name => $def) {
			$input = (string) ($def['input'] ?? '');
			if ($input === '' || !empty($def['noteditable']) || in_array($name, BEEZICMS_PROFILE_SKIP, true) || in_array($name, array('ref', 'status', 'date_creation', 'fk_user_creat', 'date_last_review', 'date_next_review'), true)) {
				continue;
			}
			if (in_array($input, array('object', 'standard', 'link', 'multiselect', 'usergroup', 'file'), true)) {
				continue;
			}
			$key = 't.'.$name;
			$fields[$key] = (string) ($def['label'] ?? $name).(!empty($def['required']) ? '*' : '');
			$type = (string) preg_replace('/\(.*$/', '', (string) ($def['type'] ?? 'text'));
			if ($input === 'user') {
				$convert[$key] = array('rule' => 'fetchidfromref', 'file' => '/user/class/user.class.php', 'class' => 'User', 'method' => 'fetch', 'element' => 'User');
				$example[$key] = 'admin';
			} elseif ($input === 'thirdparty') {
				$convert[$key] = array('rule' => 'fetchidfromref', 'file' => '/societe/class/societe.class.php', 'class' => 'Societe', 'method' => 'fetch', 'element' => 'ThirdParty');
				$example[$key] = 'Third party name';
			} elseif (in_array($type, array('date', 'datetime'), true)) {
				$regex[$key] = '^[0-9]{4}-[0-9]{2}-[0-9]{2}$';
				$example[$key] = '2027-01-31';
			} elseif (in_array($type, array('integer', 'int', 'smallint'), true)) {
				$regex[$key] = '^-?[0-9]+$';
				$example[$key] = '1';
			} elseif ($input === 'select' && !empty($def['options']) && is_array($def['options'])) {
				$regex[$key] = '^('.implode('|', array_map(static function ($k) {
					return preg_quote((string) $k, '/');
				}, array_keys($def['options']))).')$';
				$example[$key] = (string) array_key_first($def['options']);
			} elseif ($input === 'select') {
				$regex[$key] = '^[A-Za-z0-9_.-]{1,32}$';
				$example[$key] = 'code';
			} else {
				$example[$key] = 'Text';
			}
		}
		$helpers = array('asset' => BeezicmsImportHelperAsset::class, 'risk' => BeezicmsImportHelperRisk::class, 'party' => BeezicmsImportHelperParty::class, 'issue' => BeezicmsImportHelperIssue::class, 'legal' => BeezicmsImportHelperLegal::class, 'supplier' => BeezicmsImportHelperSupplier::class);
		$helper = $helpers[$slug];
		$convert['t.ref'] = array('rule' => 'compute', 'file' => '/beezicms/class/beezicmsimporthelper.class.php', 'class' => $helper, 'method' => 'ref', 'type' => 'string');
		$convert['t.date_creation'] = array('rule' => 'compute', 'file' => '/beezicms/class/beezicmsimporthelper.class.php', 'class' => $helper, 'method' => 'now', 'type' => 'string');
		$out[] = array(
			'code' => 'beezicms_'.$slug,
			'label' => (string) (BeezicmsRegistry::all()[$slug]['title'] ?? $slug),
			'table' => MAIN_DB_PREFIX.$obj->table_element,
			'creator' => 'fk_user_creat',
			'fields' => $fields,
			'regex' => $regex,
			'example' => $example,
			'convert' => $convert,
			'hidden' => array('t.ref' => 'rule-computeRef', 't.date_creation' => 'rule-computeNow', 't.status' => 'const-'.(int) $obj->initialStatus),
		);
	}
	return $out;
}
