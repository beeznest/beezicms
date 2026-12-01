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
 * \file    catalog_standards.php
 * \ingroup beezicms
 * \brief   Standards of the shared catalog: status, number of requirements, languages available for the titles.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmscatalog.class.php';

beezicmsStartPage('catalog', 'read');

$action = GETPOST('action', 'aZ09');
$id = GETPOSTINT('id');
$catalog = new BeezicmsCatalog($db);

if ($action === 'setstatus' && $user->hasRight('beezicms', 'catalog', 'write')) {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	if ($catalog->setStandardStatus($id, GETPOSTINT('status'), $user, GETPOST('reason', 'alphanohtml'))) {
		setEventMessages($langs->trans('BeezicmsSaved'), null, 'mesgs');
	} else {
		setEventMessages(beezicmsErrorText($catalog->error), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('BeezicmsStandards'), '', '', 0, 0, '', '', '', 'mod-beezicms page-standards');
print load_fiche_titre($langs->trans('BeezicmsStandards'), '', 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_standards');
print '<div class="opacitymedium">'.$langs->trans('BeezicmsParaphraseNotice').'</div><br>';

$translations = $catalog->translationCounts();
$canWrite = $user->hasRight('beezicms', 'catalog', 'write');
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('BeezicmsCode').'</th><th>'.$langs->trans('BeezicmsEdition').'</th><th>'.$langs->trans('Label').'</th><th class="right">'.$langs->trans('BeezicmsRequirements').'</th><th class="right">'.$langs->trans('BeezicmsControls').'</th><th>'.$langs->trans('BeezicmsLanguages').'</th><th>'.$langs->trans('BeezicmsCatalogVersion').'</th><th>'.$langs->trans('Status').'</th>'.($canWrite ? '<th></th>' : '').'</tr>';
foreach ($catalog->listStandards() as $s) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($s->code).($s->is_pseudo ? ' <span class="opacitymedium">('.$langs->trans('BeezicmsStructureOnly').')</span>' : '').'</td>';
	print '<td>'.dol_escape_htmltag($s->edition).'</td>';
	print '<td>'.dol_escape_htmltag((string) $s->label).'</td>';
	print '<td class="right"><a href="catalog_requirements.php?standard='.(int) $s->rowid.'">'.(int) $s->nb_req.'</a></td>';
	print '<td class="right">'.(int) $s->nb_controls.'</td>';
	$parts = array();
	foreach ($translations[(int) $s->rowid] ?? array() as $lang => $n) {
		$parts[] = dol_escape_htmltag($lang).' '.(int) $n;
	}
	print '<td>'.($parts ? implode(', ', $parts) : '<span class="opacitymedium">en_US</span>').'</td>';
	print '<td>'.dol_escape_htmltag((string) $s->catalog_version).'</td>';
	print '<td>'.dol_escape_htmltag(beezicmsStandardStatusLabel((int) $s->status)).'</td>';
	if ($canWrite) {
		print '<td class="nowrap"><form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
		print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setstatus"><input type="hidden" name="id" value="'.(int) $s->rowid.'">';
		print '<select name="status" class="flat">';
		foreach (array(1 => 'BeezicmsStatusActive', 2 => 'BeezicmsStatusPlanned', 0 => 'BeezicmsStatusDraft', 9 => 'BeezicmsStatusWithdrawn') as $v => $k) {
			print '<option value="'.$v.'"'.((int) $s->status === $v ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans($k)).'</option>';
		}
		print '</select> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Modify')).'"></form></td>';
	}
	print '</tr>';
}
print '</table></div>';

beezicmsHelpToggle();
llxFooter();
$db->close();
