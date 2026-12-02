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
 * \file    lib/beezicms.lib.php
 * \ingroup beezicms
 * \brief   Helpers of BeezICMS that need Dolibarr. Pure rules are in beezicmslogic.lib.php.
 */

require_once __DIR__.'/beezicmslogic.lib.php';

/**
 * Loads the language file of the module.
 *
 * @return void
 */
function beezicmsLoadLangs(): void
{
	global $langs;
	$langs->loadLangs(array('beezicms@beezicms', 'other', 'admin'));
}

/**
 * Common start of a page: loads languages, refuses a disabled module and checks a right.
 *
 * @param  string $family Right family (catalog, risk...)
 * @param  string $perm   Permission (read, write...)
 * @return void
 */
function beezicmsStartPage(string $family = 'catalog', string $perm = 'read'): void
{
	global $user;
	beezicmsLoadLangs();
	if (!isModEnabled('beezicms')) {
		accessforbidden('Module not enabled');
	}
	if (!$user->hasRight('beezicms', $family, $perm)) {
		accessforbidden();
	}
}

/**
 * English labels of the seeded dictionary rows, keyed "<dictionary>_<code>" (same as sql/data.sql).
 *
 * @return array<string,string>
 */
function beezicmsDictSeedLabels(): array
{
	return array(
		'likelihood_1' => 'Rare',
		'likelihood_2' => 'Unlikely',
		'likelihood_3' => 'Possible',
		'likelihood_4' => 'Likely',
		'likelihood_5' => 'Almost certain',
		'impact_1' => 'Negligible',
		'impact_2' => 'Minor',
		'impact_3' => 'Moderate',
		'impact_4' => 'Major',
		'impact_5' => 'Severe',
		'risklevel_low' => 'Low',
		'risklevel_medium' => 'Medium',
		'risklevel_high' => 'High',
		'risklevel_critical' => 'Critical',
		'classification_public' => 'Public',
		'classification_internal' => 'Internal',
		'classification_confidential' => 'Confidential',
		'issue_category_legal' => 'Legal',
		'issue_category_technological' => 'Technological',
		'issue_category_market' => 'Market',
		'issue_category_social' => 'Social',
		'issue_category_environmental' => 'Environmental',
		'issue_category_climate' => 'Climate',
		'issue_category_organisational' => 'Organisational',
		'issue_category_cultural' => 'Cultural',
		'party_category_client' => 'Client',
		'party_category_end_user' => 'End user',
		'party_category_employee' => 'Employee',
		'party_category_supplier' => 'Supplier',
		'party_category_regulator' => 'Regulator',
		'party_category_shareholder' => 'Shareholder',
		'party_category_community' => 'Community',
		'party_category_other' => 'Other',
		'doc_type_policy' => 'Policy',
		'doc_type_procedure' => 'Procedure',
		'doc_type_plan' => 'Plan',
		'doc_type_form' => 'Form or template',
		'doc_type_record' => 'Record',
		'doc_type_external' => 'External document',
		'doc_type_other' => 'Other',
		'asset_type_information' => 'Information',
		'asset_type_software' => 'Software',
		'asset_type_hardware' => 'Hardware',
		'asset_type_service' => 'Service (cloud or hosting)',
		'asset_type_people' => 'People',
		'asset_type_site' => 'Site',
		'asset_type_other' => 'Other',
		'ai_role_provider' => 'AI provider',
		'ai_role_producer' => 'AI producer',
		'ai_role_customer' => 'AI customer or user',
		'ai_role_partner' => 'AI partner',
		'supplier_criteria_security' => 'Security posture',
		'supplier_criteria_reliability' => 'Reliability',
		'supplier_criteria_compliance' => 'Compliance and certifications',
		'supplier_criteria_exit' => 'Ability to exit',
		'supplier_criteria_support' => 'Support quality',
		'incident_category_security_event' => 'Security event',
		'incident_category_security_incident' => 'Security incident',
		'incident_category_personal_data_breach_suspected' => 'Suspected personal data breach',
		'incident_category_ai_incident' => 'AI incident',
		'incident_category_service_outage' => 'Service outage',
		'incident_category_quality' => 'Quality',
		'incident_category_other' => 'Other',
		'nc_source_internal_audit' => 'Internal audit',
		'nc_source_certification_audit' => 'Certification audit',
		'nc_source_incident' => 'Incident',
		'nc_source_client_complaint' => 'Client complaint',
		'nc_source_supplier' => 'Supplier',
		'nc_source_process_monitoring' => 'Process monitoring',
		'nc_source_management_review' => 'Management review',
		'nc_source_other' => 'Other',
	);
}

/**
 * Label of a dictionary row: seeded rows are stored in English and translated through the language key
 * BeezicmsDict_<dictionary>_<code>; a renamed or custom row (stored label different from the seed) shows what is stored.
 *
 * @param  string $dictionary Dictionary name without prefix (likelihood, impact, doc_type...)
 * @param  string $code       Row code
 * @param  string $stored     Label stored in the table
 * @return string
 */
function beezicmsDictLabel(string $dictionary, string $code, string $stored): string
{
	global $langs;
	$seeds = beezicmsDictSeedLabels();
	$id = $dictionary.'_'.$code;
	if (!isset($seeds[$id]) || $seeds[$id] !== $stored) {
		return $stored;
	}
	$key = 'BeezicmsDict_'.$id;
	$translated = $langs->transnoentitiesnoconv($key);
	return ($translated === '' || $translated === $key) ? $stored : $translated;
}

/**
 * Entities of the shared catalog for an SQL IN (...): entity 0 (shared by every company, decision D3) plus what
 * getEntity() returns for the element, which is the current entity (or the shared set of MultiCompany).
 *
 * @return string
 */
function beezicmsCatalogEntities(): string
{
	return '0,'.getEntity('beezicms_standard');
}

/**
 * Secret used to key the HMAC of the audit trail (spec 5.1): the dolcrypt key if set, else the instance unique id.
 *
 * @return string Empty when the instance has none (the HMAC is then skipped)
 */
function beezicmsInstanceSecret(): string
{
	global $conf;
	if (!empty($conf->file->dolcrypt_key)) {
		return (string) $conf->file->dolcrypt_key;
	}
	if (!empty($conf->file->instance_unique_id)) {
		return (string) $conf->file->instance_unique_id;
	}
	return '';
}

/**
 * Locales of the module that have a hand-written or maintained translation of the interface and may carry a
 * translated catalog: the language part is what the catalog stores (fr_FR, nl_NL, de_DE...).
 *
 * @param  string $locale Locale from $langs->defaultlang (fr_BE, en_US...)
 * @return string         Locale to look up in the catalog translations, '' for English
 */
function beezicmsCatalogLocale(string $locale): string
{
	return (strpos($locale, 'en') === 0 || $locale === '') ? '' : $locale;
}

/**
 * Translated titles of the requirements of one locale, loaded in one query and cached for the request.
 * Order of preference is applied by beezicmsPickTranslation(): exact locale, same language, English.
 *
 * @param  DoliDB $db     Database
 * @param  string $locale Locale (fr_BE)
 * @return array<int,array<string,string>> Map requirement id => (locale => title)
 */
function beezicmsLoadRequirementTranslations(DoliDB $db, string $locale): array
{
	static $cache = array();
	$locale = beezicmsCatalogLocale($locale);
	if ($locale === '') {
		return array();
	}
	$lang2 = substr($locale, 0, 2);
	if (isset($cache[$lang2])) {
		return $cache[$lang2];
	}
	$map = array();
	$sql = "SELECT fk_requirement, lang, title FROM ".MAIN_DB_PREFIX."beezicms_requirement_i18n";
	$sql .= " WHERE entity IN (".beezicmsCatalogEntities().") AND lang LIKE '".$db->escape($lang2)."%'";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$map[(int) $obj->fk_requirement][(string) $obj->lang] = (string) $obj->title;
		}
	}
	$cache[$lang2] = $map;
	return $map;
}

/**
 * Title of a requirement in the language of the user (catalog titles are data, not language keys).
 * Always use this to print a title; the English paraphrase is the fallback.
 *
 * @param  DoliDB $db      Database
 * @param  int    $id      Requirement id
 * @param  string $english Title stored on the main row
 * @param  string $locale  Locale ($langs->defaultlang)
 * @return string
 */
function beezicmsRequirementTitle(DoliDB $db, int $id, string $english, string $locale): string
{
	$map = beezicmsLoadRequirementTranslations($db, $locale);
	return beezicmsPickTranslation($locale, $map[$id] ?? array(), $english);
}

/**
 * Tabs of the setup pages.
 *
 * @return array<int,array<int,string>>
 */
function beezicmsAdminPrepareHead(): array
{
	global $langs;
	$h = 0;
	$head = array();
	$head[$h] = array(dol_buildpath('/beezicms/admin/setup.php', 1), $langs->trans('BeezicmsSettings'), 'settings');
	$h++;
	$head[$h] = array(dol_buildpath('/beezicms/admin/auditor_access.php', 1), $langs->trans('BeezicmsAuditorAccess'), 'auditors');
	$h++;
	$head[$h] = array(dol_buildpath('/beezicms/admin/assistant.php', 1), $langs->trans('BeezicmsAiAssistant'), 'assistant');
	$h++;
	$head[$h] = array(dol_buildpath('/beezicms/admin/odt_templates.php', 1), $langs->trans('BeezicmsOdtTemplates'), 'odt');
	$h++;
	$head[$h] = array(dol_buildpath('/beezicms/admin/about.php', 1), $langs->trans('BeezicmsAbout'), 'about');
	$h++;
	complete_head_from_modules($GLOBALS['conf'], $langs, null, $head, $h, 'beezicms@beezicms');
	complete_head_from_modules($GLOBALS['conf'], $langs, null, $head, $h, 'beezicms@beezicms', 'remove');
	return $head;
}

/**
 * Text of an error set by a class: a language key (BeezicmsError...) shown through the language file, never an English literal.
 * A message that is not a key (a failure text of the AI service) is shown as it is, escaped.
 *
 * @param  string $keyOrMessage Key or message
 * @return string               Escaped text
 */
function beezicmsErrorText(string $keyOrMessage): string
{
	global $langs;
	if (preg_match('/^Beezicms[A-Za-z0-9_]+$/', $keyOrMessage)) {
		return dol_escape_htmltag($langs->transnoentitiesnoconv($keyOrMessage));
	}
	return dol_escape_htmltag($keyOrMessage);
}

/**
 * Label of the status of a standard.
 *
 * @param  int $status Status
 * @return string
 */
function beezicmsStandardStatusLabel(int $status): string
{
	global $langs;
	$map = array(0 => 'BeezicmsStatusDraft', 1 => 'BeezicmsStatusActive', 2 => 'BeezicmsStatusPlanned', 9 => 'BeezicmsStatusWithdrawn');
	return $langs->trans($map[$status] ?? 'BeezicmsStatusDraft');
}

/**
 * Locales offered for a translation of the catalog: the languages Dolibarr supplies.
 *
 * @return array<string,string> locale => name
 */
function beezicmsLocaleChoices(): array
{
	global $langs;
	$out = array();
	foreach ($langs->get_available_languages(DOL_DOCUMENT_ROOT, 12) as $code => $label) {
		if ($code !== 'en_US') {
			$out[(string) $code] = (string) $label;
		}
	}
	return $out;
}

/**
 * Options of a select field of a register: a fixed list (language keys) or a dictionary.
 *
 * @param  DoliDB               $db  Database
 * @param  array<string,mixed>  $def Field definition ('options' or 'dict')
 * @return array<string,string>      code => label
 */
function beezicmsFieldOptions(DoliDB $db, array $def): array
{
	global $langs;
	$out = array();
	if (!empty($def['options'])) {
		foreach ($def['options'] as $code => $key) {
			$out[(string) $code] = $langs->transnoentitiesnoconv((string) $key);
		}
	} elseif (!empty($def['dict']) && preg_match('/^[a-z_]+$/', (string) $def['dict'])) {
		$resql = $db->query("SELECT code, label FROM ".MAIN_DB_PREFIX."c_beezicms_".$def['dict']." WHERE active = 1 AND entity IN (0, ".(int) $GLOBALS['conf']->entity.") ORDER BY position, rowid");
		while ($resql && ($o = $db->fetch_object($resql))) {
			$out[(string) $o->code] = beezicmsDictLabel((string) $def['dict'], (string) $o->code, (string) $o->label);
		}
	}
	return $out;
}

/**
 * Display value of a field (escaped HTML).
 *
 * @param  DoliDB              $db    Database
 * @param  array<string,mixed> $def   Field definition
 * @param  mixed               $value Value
 * @param  bool                $short Truncate long text (lists)
 * @return string
 */
function beezicmsFieldValue(DoliDB $db, array $def, $value, bool $short = false): string
{
	global $langs;
	if ($value === null || $value === '') {
		return '';
	}
	$input = (string) ($def['input'] ?? '');
	if ($input === 'yesno') {
		return dol_escape_htmltag($langs->trans((int) $value ? 'Yes' : 'No'));
	}
	if ($input === 'select') {
		$opts = beezicmsFieldOptions($db, $def);
		return dol_escape_htmltag($opts[(string) $value] ?? (string) $value);
	}
	if ($input === 'usergroup') {
		$r = $db->query("SELECT nom FROM ".MAIN_DB_PREFIX."usergroup WHERE rowid = ".(int) $value);
		$o = $r ? $db->fetch_object($r) : null;
		return $o ? dol_escape_htmltag((string) $o->nom) : '#'.(int) $value;
	}
	if ($input === 'multiselect') {
		$opts = beezicmsFieldOptions($db, $def);
		$labels = array();
		foreach (array_filter(explode(',', (string) $value)) as $code) {
			$labels[] = dol_escape_htmltag($opts[$code] ?? $code);
		}
		return implode(', ', $labels);
	}
	if ($input === 'date') {
		return dol_print_date((int) $value, 'day');
	}
	if ($input === 'datetime') {
		return dol_print_date((int) $value, 'dayhour');
	}
	if ($input === 'link' && !empty($def['linktable']) && preg_match('/^[a-z_]+$/', (string) $def['linktable'])) {
		$r = $db->query("SELECT ref FROM ".MAIN_DB_PREFIX.$def['linktable']." WHERE rowid = ".(int) $value." AND entity IN (".getEntity((string) $def['linktable']).")");
		$o = $r ? $db->fetch_object($r) : null;
		return $o ? '<a href="'.dol_buildpath('/beezicms/register_card.php', 1).'?object='.urlencode((string) preg_replace('/^beezicms_/', '', (string) $def['linktable'])).'&id='.(int) $value.'">'.dol_escape_htmltag((string) $o->ref).'</a>' : '#'.(int) $value;
	}
	if ($input === 'object' && !empty($def['objtable']) && preg_match('/^[a-z_]+$/', (string) $def['objtable'])) {
		$col = !empty($def['objlabel']) && preg_match('/^[a-z_]+$/', (string) $def['objlabel']) ? $def['objlabel'] : 'label';
		$r = $db->query("SELECT ref, ".$col." AS lbl FROM ".MAIN_DB_PREFIX.$def['objtable']." WHERE rowid = ".(int) $value." AND entity IN (".getEntity((string) $def['objtable']).")");
		$o = $r ? $db->fetch_object($r) : null;
		return $o ? '<a href="'.dol_buildpath('/beezicms/register_card.php', 1).'?object='.urlencode((string) preg_replace('/^beezicms_/', '', (string) $def['objtable'])).'&id='.(int) $value.'">'.dol_escape_htmltag(trim((string) $o->ref.' '.dol_trunc((string) $o->lbl, 50))).'</a>' : '#'.(int) $value;
	}
	if ($input === 'standard') {
		$r = $db->query("SELECT code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".(int) $value);
		$o = $r ? $db->fetch_object($r) : null;
		return $o ? dol_escape_htmltag($o->code.' '.$o->edition) : '#'.(int) $value;
	}
	if ($input === 'user') {
		static $names = array();
		if (!isset($names[(int) $value])) {
			$u = new User($db);
			$names[(int) $value] = $u->fetch((int) $value) > 0 ? $u->getNomUrl(1) : '#'.(int) $value;
		}
		return $names[(int) $value];
	}
	if ($input === 'thirdparty') {
		require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
		$s = new Societe($db);
		return $s->fetch((int) $value) > 0 ? $s->getNomUrl(1) : '#'.(int) $value;
	}
	$text = (string) $value;
	if ($short) {
		return dol_escape_htmltag(dol_trunc(str_replace(array("\r", "\n"), ' ', $text), 80));
	}
	if ($input === 'textarea') {
		return nl2br(dol_escape_htmltag($text, 0, 1));
	}
	if (($def['label'] ?? '') === 'BeezicmsField_source_uri' && preg_match('#^https?://#i', $text)) {
		return '<a href="'.dol_escape_htmltag($text).'" target="_blank" rel="noopener noreferrer">'.dol_escape_htmltag($text).'</a>';
	}
	return dol_escape_htmltag($text);
}

/**
 * Input of a field in a create or edit form.
 *
 * @param  DoliDB              $db    Database
 * @param  Form                $form  Form helper
 * @param  string              $name  Field name
 * @param  array<string,mixed> $def   Field definition
 * @param  mixed               $value Current value
 * @return string                     HTML
 */
function beezicmsFieldInput(DoliDB $db, $form, string $name, array $def, $value): string
{
	global $langs;
	$input = (string) ($def['input'] ?? 'text');
	$v = ($value === null) ? '' : (string) $value;
	switch ($input) {
		case 'textarea':
			return '<textarea class="flat quatrevingtpercent" rows="4" name="'.$name.'">'.dol_escape_htmltag($v, 0, 1).'</textarea>';
		case 'number':
			return '<input type="number" class="flat width75" name="'.$name.'" value="'.dol_escape_htmltag($v).'">';
		case 'yesno':
			return '<select class="flat" name="'.$name.'"><option value="">&nbsp;</option><option value="1"'.($v === '1' ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="0"'.($v === '0' ? ' selected' : '').'>'.$langs->trans('No').'</option></select>';
		case 'select':
			$h = '<select class="flat minwidth200" name="'.$name.'"><option value="">&nbsp;</option>';
			foreach (beezicmsFieldOptions($db, $def) as $code => $label) {
				$h .= '<option value="'.dol_escape_htmltag($code).'"'.($v === (string) $code ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
			}
			return $h.'</select>';
		case 'object':
			$col = !empty($def['objlabel']) && preg_match('/^[a-z_]+$/', (string) $def['objlabel']) ? $def['objlabel'] : 'label';
			$h = '<select class="flat minwidth200" name="'.$name.'"><option value="">&nbsp;</option>';
			if (!empty($def['objtable']) && preg_match('/^[a-z_]+$/', (string) $def['objtable'])) {
				$r = $db->query("SELECT rowid, ref, ".$col." AS lbl FROM ".MAIN_DB_PREFIX.$def['objtable']." WHERE entity IN (".getEntity((string) $def['objtable']).") ORDER BY rowid DESC".$db->plimit(300));
				while ($r && ($o = $db->fetch_object($r))) {
					$h .= '<option value="'.(int) $o->rowid.'"'.($v === (string) $o->rowid ? ' selected' : '').'>'.dol_escape_htmltag(trim((string) $o->ref.' '.dol_trunc((string) $o->lbl, 50))).'</option>';
				}
			}
			return $h.'</select>';
		case 'standard':
			$h = '<select class="flat minwidth200" name="'.$name.'"><option value="">&nbsp;</option>';
			$r = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND has_soa = 1 AND status <> 9 ORDER BY code, edition");
			while ($r && ($o = $db->fetch_object($r))) {
				$h .= '<option value="'.(int) $o->rowid.'"'.($v === (string) $o->rowid ? ' selected' : '').'>'.dol_escape_htmltag($o->code.' '.$o->edition).'</option>';
			}
			return $h.'</select>';
		case 'date':
			return $form->selectDate($v !== '' ? (int) $v : -1, $name, 0, 0, 1, '', 1, 0);
		case 'usergroup':
			$h = '<select class="flat minwidth200" name="'.$name.'"><option value="">&nbsp;</option>';
			$r = $db->query("SELECT rowid, nom FROM ".MAIN_DB_PREFIX."usergroup WHERE entity IN (0, ".(int) $GLOBALS['conf']->entity.") ORDER BY nom");
			while ($r && ($o = $db->fetch_object($r))) {
				$h .= '<option value="'.(int) $o->rowid.'"'.($v === (string) $o->rowid ? ' selected' : '').'>'.dol_escape_htmltag((string) $o->nom).'</option>';
			}
			return $h.'</select>';
		case 'multiselect':
			$chosen = array_filter(explode(',', $v));
			$h = '';
			foreach (beezicmsFieldOptions($db, $def) as $code => $label) {
				$h .= '<label class="inline-block marginrightonly"><input type="checkbox" name="'.$name.'[]" value="'.dol_escape_htmltag((string) $code).'"'.(in_array((string) $code, $chosen, true) ? ' checked' : '').'> '.dol_escape_htmltag($label).'</label> ';
			}
			return $h;
		case 'datetime':
			return $form->selectDate($v !== '' ? (int) $v : -1, $name, 1, 1, 1, '', 1, 0);
		case 'user':
			return $form->select_dolusers($v !== '' ? (int) $v : -1, $name, 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200');
		case 'thirdparty':
			return $form->select_company($v !== '' ? (int) $v : '', $name, '', 1, 0, 0, array(), 0, 'minwidth200');
		default:
			return '<input type="text" class="flat minwidth300" maxlength="255" name="'.$name.'" value="'.dol_escape_htmltag($v).'">';
	}
}

/**
 * Reads a posted field of a register form, typed and cleaned. Plain text is read without markup.
 *
 * @param  string              $name Field name
 * @param  array<string,mixed> $def  Field definition
 * @return mixed                     Value or null when empty
 */
function beezicmsReadField(string $name, array $def)
{
	$input = (string) ($def['input'] ?? 'text');
	switch ($input) {
		case 'number':
			$raw = GETPOST($name, 'alphanohtml');
			return $raw === '' ? null : (int) $raw;
		case 'user':
		case 'thirdparty':
		case 'object':
		case 'standard':
		case 'usergroup':
			$id = GETPOSTINT($name);
			return $id > 0 ? $id : null;
		case 'yesno':
			$raw = GETPOST($name, 'alphanohtml');
			return $raw === '' ? null : ((int) $raw ? 1 : 0);
		case 'date':
			$m = GETPOSTINT($name.'month');
			$d = GETPOSTINT($name.'day');
			$y = GETPOSTINT($name.'year');
			return ($m > 0 && $d > 0 && $y > 0) ? dol_mktime(12, 0, 0, $m, $d, $y) : null;
		case 'multiselect':
			$vals = GETPOST($name, 'array:alphanohtml');
			$vals = is_array($vals) ? array_values(array_filter(array_map('trim', array_map('strval', $vals)), static function ($x) {
				return preg_match('/^[A-Za-z0-9_]+$/', $x) === 1;
			})) : array();
			return $vals ? implode(',', $vals) : null;
		case 'datetime':
			$m = GETPOSTINT($name.'month');
			$d = GETPOSTINT($name.'day');
			$y = GETPOSTINT($name.'year');
			return ($m > 0 && $d > 0 && $y > 0) ? dol_mktime(GETPOSTINT($name.'hour'), GETPOSTINT($name.'min'), 0, $m, $d, $y) : null;
		case 'select':
			$raw = GETPOST($name, 'aZ09');
			return $raw === '' ? null : $raw;
		case 'textarea':
			$raw = GETPOST($name, 'nohtml');
			return trim((string) $raw) === '' ? null : trim((string) $raw);
		default:
			$raw = trim((string) GETPOST($name, 'nohtml'));
			return $raw === '' ? null : $raw;
	}
}

/**
 * Fields shown in the create and edit forms of an object, in order.
 *
 * @param  BeezicmsCommonObject $obj Object
 * @return array<string,array<string,mixed>>
 */
function beezicmsEditableFields(BeezicmsCommonObject $obj): array
{
	$out = array();
	foreach ($obj->fields as $name => $def) {
		if (!empty($def['input']) && !empty($def['visible']) && (int) $def['visible'] > 0 && empty($def['noteditable']) && (int) $def['visible'] !== 5) {
			$out[$name] = $def;
		}
	}
	uasort($out, static function ($a, $b) {
		return (int) $a['position'] <=> (int) $b['position'];
	});
	return $out;
}

/**
 * Label of a risk level code (low, medium, high, critical) in the language of the user, from the dictionary.
 *
 * @param  DoliDB $db   Database
 * @param  string $code Level code
 * @return string
 */
function beezicmsLevelLabel(DoliDB $db, string $code): string
{
	static $map = null;
	if ($map === null) {
		$map = beezicmsFieldOptions($db, array('dict' => 'risklevel'));
	}
	return $code === '' ? '' : ($map[$code] ?? $code);
}

/**
 * An explanation that stays hidden until the "?" button of the page is clicked (same idea as the BeezCRM module). The text is a
 * language value: a first sentence, then optional numbered steps separated by " | ". A page that printed at least one explanation
 * calls beezicmsHelpToggle() before llxFooter(), which adds the button.
 *
 * @param  string $key Language key of the explanation (BeezicmsHelp_...)
 * @param  string $tag div or p
 * @return string      HTML ('' when the key has no text)
 */
function beezicmsHelp(string $key, string $tag = 'div'): string
{
	global $langs, $beezicmsHelpCount;
	$text = $langs->trans($key);
	if ($text === '' || $text === $key) {
		return '';
	}
	$beezicmsHelpCount = (int) $beezicmsHelpCount + 1;
	$parts = explode(' | ', $text);
	$html = '<'.$tag.' class="beezicms-help opacitymedium">'.array_shift($parts);
	if ($parts) {
		$html .= '<ol class="beezicms-steps">';
		foreach ($parts as $p) {
			$html .= '<li>'.$p.'</li>';
		}
		$html .= '</ol>';
	}
	return $html.'</'.$tag.'>';
}

/**
 * Adds the "?" button (top right of the title bar) that shows and hides the explanations of the page. Nothing is printed when the
 * page has no explanation. The choice is kept in the browser of the viewer (localStorage, optional).
 *
 * @return void
 */
function beezicmsHelpToggle(): void
{
	global $beezicmsHelpCount, $langs;
	if ((int) $beezicmsHelpCount <= 0) {
		return;
	}
	$nonce = function_exists('getNonce') ? ' nonce="'.dol_escape_htmltag(getNonce()).'"' : '';
	$label = $langs->transnoentitiesnoconv('BeezicmsHelpToggle');
	$config = array('label' => $label, 'icon' => img_picto($label, 'fa-question-circle', 'class="valignmiddle"'));
	print '<style'.$nonce.'>.beezicms-help{display:none;margin:.6em 0;padding:.6em .9em;border-left:3px solid #7a9cc6;background:rgba(122,156,198,.12)}';
	print 'body.beezicms-show-help div.beezicms-help,body.beezicms-show-help p.beezicms-help{display:block}';
	print '.beezicms-steps{margin:.4em 0 0 1.4em;padding:0}.beezicms-steps li{margin:.15em 0}';
	print 'button.beezicms-help-toggle{background:none;border:0;cursor:pointer;font-size:1.3em;padding:0 .3em;color:inherit}button.beezicms-help-toggle[aria-pressed="true"]{color:#2a6ebb}';
	print 'button.beezicms-help-fixed{position:fixed;top:60px;right:12px;z-index:50}</style>';
	print '<script'.$nonce.'>(function () {';
	print 'var cfg = '.json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP).';';
	print 'var button = document.createElement("button"); button.type = "button"; button.className = "beezicms-help-toggle";';
	print 'button.title = cfg.label; button.setAttribute("aria-label", cfg.label); button.setAttribute("aria-pressed", "false"); button.innerHTML = cfg.icon;';
	print 'function set(on) { document.body.classList.toggle("beezicms-show-help", on); button.setAttribute("aria-pressed", on ? "true" : "false"); try { window.localStorage.setItem("beezicmsHelp", on ? "1" : "0"); } catch (e) {} }';
	print 'button.addEventListener("click", function () { set(!document.body.classList.contains("beezicms-show-help")); });';
	print 'var bar = document.querySelector(".table-fiche-title");';
	print 'if (bar && bar.rows && bar.rows.length > 0) { var cell = bar.querySelector("td.col-right"); if (!cell) { cell = bar.rows[0].insertCell(-1); cell.className = "nobordernopadding valignmiddle right col-right"; } cell.appendChild(button); }';
	print 'else { button.className += " beezicms-help-fixed"; document.body.appendChild(button); }';
	print 'try { if (window.localStorage.getItem("beezicmsHelp") === "1") { set(true); } } catch (e) {}';
	print '}());</script>';
}

/**
 * Whether a user may approve the records that top management approves (security policy, scope, Statement of Applicability, risk
 * treatment plan, management review, risk acceptance above the threshold). When BEEZICMS_TOP_MANAGEMENT_GROUP_ID is empty nobody is
 * restricted; when it is set, only members of that Dolibarr user group may (the module right is still required). Administrators
 * are not exempt: the auditor asks who actually approved.
 *
 * @param  User $user User
 * @return bool
 */
function beezicmsIsTopManagement($user): bool
{
	global $db, $conf;
	$gid = getDolGlobalInt('BEEZICMS_TOP_MANAGEMENT_GROUP_ID', 0);
	if ($gid <= 0) {
		return true;
	}
	$r = $db->query("SELECT 1 FROM ".MAIN_DB_PREFIX."usergroup_user WHERE fk_user = ".(int) $user->id." AND fk_usergroup = ".$gid." AND entity IN (0, ".(int) $conf->entity.") LIMIT 1");
	return (bool) ($r && $db->num_rows($r) > 0);
}
