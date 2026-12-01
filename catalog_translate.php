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
 * \file    catalog_translate.php
 * \ingroup beezicms
 * \brief   Translation of the catalog titles: what is missing per language, optional translation by the AI service of
 *          Dolibarr (off by default, preview before saving), manual correction and review. See "Translation flow" in AGENTS.md.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmscatalog.class.php';
require_once __DIR__.'/class/beezicmscatalogtranslator.class.php';

beezicmsStartPage('catalog', 'write');

$action = GETPOST('action', 'aZ09');
$locale = GETPOST('locale', 'alphanohtml');
$choices = beezicmsLocaleChoices();
if ($locale === '' || !isset($choices[$locale])) {
	$main = (string) $langs->defaultlang;
	$locale = isset($choices[$main]) ? $main : (string) array_key_first($choices);
}
$standardId = GETPOSTINT('standard');
$translator = new BeezicmsCatalogTranslator($db);
$catalog = new BeezicmsCatalog($db);
$preview = null;

if (in_array($action, array('translate', 'savepreview', 'savemanual', 'review'), true) && !checkToken()) {
	accessforbidden('Bad token');
}

if ($action === 'translate') {
	$todo = array_slice($translator->missing($locale, $standardId ?: null, BeezicmsCatalogTranslator::BATCH), 0, BeezicmsCatalogTranslator::BATCH);
	$result = $translator->translate($todo, $locale);
	if ($result === null) {
		setEventMessages(beezicmsErrorText($translator->error), null, 'errors');
	} else {
		$preview = array();
		foreach ($todo as $it) {
			$preview[] = array('id' => $it['id'], 'standard' => $it['standard'], 'key' => $it['key'], 'english' => $it['title'], 'text' => $result[$it['id']] ?? '');
		}
	}
}

if ($action === 'savepreview') {
	$ids = GETPOST('ids', 'array:int');
	$texts = GETPOST('text', 'array:restricthtml');
	$map = array();
	foreach ((array) $ids as $id) {
		$map[(int) $id] = trim(strip_tags((string) ($texts[$id] ?? '')));
	}
	$n = $translator->save($map, $locale, $user);
	if ($n < 0) {
		setEventMessages(beezicmsErrorText($translator->error), null, 'errors');
	} else {
		setEventMessages($langs->trans('BeezicmsTranslationsSaved', $n), null, 'mesgs');
	}
}

if ($action === 'savemanual') {
	if ($translator->saveManual(GETPOSTINT('id'), $locale, GETPOST('title', 'alphanohtml'), $user)) {
		setEventMessages($langs->trans('BeezicmsSaved'), null, 'mesgs');
	} else {
		setEventMessages(beezicmsErrorText($translator->error), null, 'errors');
	}
}

if ($action === 'review') {
	if ($translator->markReviewed(GETPOSTINT('id'), $locale, $user)) {
		setEventMessages($langs->trans('BeezicmsTranslationReviewed'), null, 'mesgs');
	}
}

llxHeader('', $langs->trans('BeezicmsCatalogTranslations'), '', '', 0, 0, '', '', '', 'mod-beezicms page-translate');
print load_fiche_titre($langs->trans('BeezicmsCatalogTranslations'), '', 'fa-language');
print beezicmsHelp('BeezicmsHelp_translate');
print '<div class="opacitymedium">'.$langs->trans('BeezicmsTranslateIntro').'</div><br>';

print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<select name="locale" class="flat">';
foreach ($choices as $code => $label) {
	print '<option value="'.dol_escape_htmltag($code).'"'.($code === $locale ? ' selected' : '').'>'.dol_escape_htmltag($code.' - '.$label).'</option>';
}
print '</select> <select name="standard" class="flat"><option value="0">'.dol_escape_htmltag($langs->trans('BeezicmsAllStandards')).'</option>';
foreach ($catalog->listStandards() as $s) {
	print '<option value="'.(int) $s->rowid.'"'.($standardId === (int) $s->rowid ? ' selected' : '').'>'.dol_escape_htmltag($s->code.' '.$s->edition).'</option>';
}
print '</select> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Refresh')).'"></form><br>';

$missing = $translator->missing($locale, $standardId ?: null, 1000);
print '<div class="info">'.$langs->trans('BeezicmsTranslationsMissing', count($missing), dol_escape_htmltag($locale)).'</div><br>';

if ($preview !== null) {
	print load_fiche_titre($langs->trans('BeezicmsTranslationPreview'), '', '');
	print '<div class="warning">'.$langs->trans('BeezicmsTranslationPreviewWarning').'</div>';
	print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savepreview"><input type="hidden" name="locale" value="'.dol_escape_htmltag($locale).'">';
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsStandard').'</th><th>'.$langs->trans('BeezicmsKey').'</th><th>English</th><th>'.dol_escape_htmltag($locale).'</th></tr>';
	foreach ($preview as $p) {
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($p['standard']).'</td><td>'.dol_escape_htmltag($p['key']).'</td><td>'.dol_escape_htmltag($p['english']).'<input type="hidden" name="ids[]" value="'.(int) $p['id'].'"></td>';
		print '<td><input type="text" class="flat minwidth300" maxlength="255" name="text['.(int) $p['id'].']" value="'.dol_escape_htmltag($p['text']).'"></td></tr>';
	}
	print '</table></div><br><input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsTranslationSave')).'"></form><br>';
}

if ($missing && BeezicmsCatalogTranslator::enabled() && $preview === null) {
	print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="translate"><input type="hidden" name="locale" value="'.dol_escape_htmltag($locale).'"><input type="hidden" name="standard" value="'.$standardId.'">';
	print '<div class="opacitymedium">'.$langs->trans('BeezicmsTranslateAiHelp', BeezicmsCatalogTranslator::BATCH).'</div><br>';
	print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsTranslateAiButton')).'"></form><br>';
} elseif (!BeezicmsCatalogTranslator::enabled()) {
	print '<div class="opacitymedium">'.$langs->trans('BeezicmsTranslateAiOff').'</div><br>';
}

// Existing translations of this language: correct or mark reviewed
$sql = "SELECT t.rowid, t.fk_requirement, t.title, t.origin, t.reviewed_by, r.req_key, r.title AS english, s.code, s.edition FROM ".MAIN_DB_PREFIX."beezicms_requirement_i18n t";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = t.fk_requirement INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard";
$sql .= " WHERE t.lang = '".$db->escape($locale)."'".($standardId ? " AND r.fk_standard = ".$standardId : '')." ORDER BY (t.reviewed_by IS NULL) DESC, s.code, r.position".$db->plimit(100);
$resql = $db->query($sql);
print load_fiche_titre($langs->trans('BeezicmsTranslationsExisting', dol_escape_htmltag($locale)), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsStandard').'</th><th>'.$langs->trans('BeezicmsKey').'</th><th>English</th><th>'.dol_escape_htmltag($locale).'</th><th>'.$langs->trans('BeezicmsOrigin').'</th><th></th></tr>';
while ($resql && ($o = $db->fetch_object($resql))) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($o->code.' '.$o->edition).'</td><td>'.dol_escape_htmltag((string) $o->req_key).'</td><td>'.dol_escape_htmltag((string) $o->english).'</td>';
	print '<td><form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" class="inline-block"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savemanual"><input type="hidden" name="locale" value="'.dol_escape_htmltag($locale).'"><input type="hidden" name="id" value="'.(int) $o->fk_requirement.'">';
	print '<input type="text" class="flat minwidth300" maxlength="255" name="title" value="'.dol_escape_htmltag((string) $o->title).'"> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'"></form></td>';
	print '<td>'.dol_escape_htmltag($langs->trans('BeezicmsOrigin_'.$o->origin)).($o->reviewed_by ? ' · '.$langs->trans('BeezicmsReviewed') : '').'</td><td>';
	if (!$o->reviewed_by) {
		print '<a class="button smallpaddingimp" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=review&id='.(int) $o->fk_requirement.'&locale='.urlencode($locale).'&standard='.$standardId.'&token='.newToken()).'">'.$langs->trans('BeezicmsMarkReviewed').'</a>';
	}
	print '</td></tr>';
}
print '</table></div>';

beezicmsHelpToggle();
llxFooter();
$db->close();
