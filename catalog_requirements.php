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
 * \file    catalog_requirements.php
 * \ingroup beezicms
 * \brief   Clauses and controls of the catalog, titles shown in the language of the user (beezicmsRequirementTitle()).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmscatalog.class.php';

beezicmsStartPage('catalog', 'read');

$standardId = GETPOSTINT('standard');
$kind = GETPOST('kind', 'aZ09');
$search = trim(GETPOST('search', 'alphanohtml'));
$page = max(0, GETPOSTINT('page'));
$limit = 100;

$catalog = new BeezicmsCatalog($db);
$data = $catalog->listRequirements($standardId, $kind, $search, $limit, $page * $limit);
$locale = (string) $langs->defaultlang;

llxHeader('', $langs->trans('BeezicmsRequirements'), '', '', 0, 0, '', '', '', 'mod-beezicms page-requirements');
print load_fiche_titre($langs->trans('BeezicmsRequirements'), '', 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_requirements');

print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><div class="inline-block">';
print '<select name="standard" class="flat"><option value="0">'.dol_escape_htmltag($langs->trans('BeezicmsAllStandards')).'</option>';
foreach ($catalog->listStandards() as $s) {
	print '<option value="'.(int) $s->rowid.'"'.($standardId === (int) $s->rowid ? ' selected' : '').'>'.dol_escape_htmltag($s->code.' '.$s->edition).'</option>';
}
print '</select> <select name="kind" class="flat"><option value="">'.dol_escape_htmltag($langs->trans('BeezicmsAllKinds')).'</option>';
foreach (array('clause' => 'BeezicmsKindClause', 'control_group' => 'BeezicmsKindControlGroup', 'control' => 'BeezicmsKindControl') as $k => $l) {
	print '<option value="'.$k.'"'.($kind === $k ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans($l)).'</option>';
}
print '</select> <input type="text" name="search" class="flat" value="'.dol_escape_htmltag($search).'" placeholder="'.dol_escape_htmltag($langs->trans('Search')).'"> ';
print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Search')).'"></div></form><br>';

print '<div class="opacitymedium">'.$langs->trans('BeezicmsParaphraseNotice').'</div>';
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('BeezicmsStandard').'</th><th>'.$langs->trans('BeezicmsKey').'</th><th>'.$langs->trans('BeezicmsKind').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsDocInfo').'</th><th class="center">'.$langs->trans('BeezicmsSoaLine').'</th></tr>';
foreach ($data['rows'] as $r) {
	$title = beezicmsRequirementTitle($db, (int) $r->rowid, (string) $r->title, $locale);
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($r->code.' '.$r->edition).'</td>';
	print '<td>'.dol_escape_htmltag((string) $r->req_key).'</td>';
	print '<td>'.dol_escape_htmltag($langs->trans('BeezicmsKind'.str_replace(' ', '', ucwords(str_replace('_', ' ', (string) $r->kind))))).'</td>';
	print '<td>'.dol_escape_htmltag($title).($title !== $r->title ? ' <span class="opacitymedium" title="'.dol_escape_htmltag((string) $r->title).'">*</span>' : '').'</td>';
	print '<td>'.dol_escape_htmltag((string) $r->doc_info).'</td>';
	print '<td class="center">'.($r->soa_line ? yn(1) : '').'</td></tr>';
}
if (!$data['rows']) {
	print '<tr><td colspan="6" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';

$pages = (int) ceil($data['total'] / $limit);
if ($pages > 1) {
	print '<div class="center">';
	for ($p = 0; $p < $pages; $p++) {
		$q = http_build_query(array('standard' => $standardId, 'kind' => $kind, 'search' => $search, 'page' => $p));
		print $p === $page ? '<strong>'.($p + 1).'</strong> ' : '<a href="?'.dol_escape_htmltag($q).'">'.($p + 1).'</a> ';
	}
	print '</div>';
}

beezicmsHelpToggle();
llxFooter();
$db->close();
