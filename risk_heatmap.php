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
 * \file    risk_heatmap.php
 * \ingroup beezicms
 * \brief   Risk heat map (spec 6.4, RK5): likelihood by impact, inherent or residual, rendered server side as an HTML table. Each cell
 *          links to the list with the same filters, so its count equals the list. The level is printed in every cell (colour is
 *          never the only carrier of meaning).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsrisk.class.php';

beezicmsStartPage('risk', 'read');
$residual = GETPOSTINT('residual') === 1;
$kind = GETPOST('kind', 'aZ09') === 'opportunity' ? 'opportunity' : 'risk';
$domain = GETPOST('domain', 'aZ09');
$filters = array('kind' => $kind, 'domain' => $domain);
$map = BeezicmsRisk::heatmap($db, $residual, $filters);
$bands = BeezicmsRisk::bands($db);
$lmax = BeezicmsRisk::scaleMax($db, 'likelihood');
$imax = BeezicmsRisk::scaleMax($db, 'impact');
$colors = array('low' => '#c8e6c9', 'medium' => '#fff3b0', 'high' => '#ffcc80', 'critical' => '#ef9a9a');
$p = $residual ? 'residual' : 'inherent';

llxHeader('', $langs->trans('BeezicmsHeatMap'), '', '', 0, 0, '', '', '', 'mod-beezicms page-heatmap');
print load_fiche_titre($langs->trans('BeezicmsHeatMap'), '', 'fa-th');
print beezicmsHelp('BeezicmsHelp_heatmap');
print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><select name="residual" class="flat"><option value="0">'.$langs->trans('BeezicmsInherent').'</option><option value="1"'.($residual ? ' selected' : '').'>'.$langs->trans('BeezicmsResidual').'</option></select> ';
print '<select name="kind" class="flat"><option value="risk">'.$langs->trans('BeezicmsKindRisk').'</option><option value="opportunity"'.($kind === 'opportunity' ? ' selected' : '').'>'.$langs->trans('BeezicmsKindOpportunity').'</option></select> ';
$riskObj = BeezicmsRegistry::make('risk', $db);
print '<select name="domain" class="flat"><option value="">'.$langs->trans('BeezicmsAllDomains').'</option>';
foreach (beezicmsFieldOptions($db, $riskObj->fields['domain']) as $code => $label) {
	print '<option value="'.dol_escape_htmltag($code).'"'.($domain === $code ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
}
print '</select> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Refresh')).'"></form><br>';

$likeLabels = beezicmsFieldOptions($db, array('dict' => 'likelihood'));
$impLabels = beezicmsFieldOptions($db, array('dict' => 'impact'));
print '<table class="noborder"><tr><th></th>';
for ($i = 1; $i <= $imax; $i++) {
	print '<th class="center">'.dol_escape_htmltag($impLabels[(string) $i] ?? (string) $i).'</th>';
}
print '</tr>';
for ($l = $lmax; $l >= 1; $l--) {
	print '<tr><th class="right">'.dol_escape_htmltag($likeLabels[(string) $l] ?? (string) $l).'</th>';
	for ($i = 1; $i <= $imax; $i++) {
		$sc = beezicmsRiskScore($l, $i, $bands);
		$n = $map[$l][$i] ?? 0;
		$url = 'register_list.php?object=risk&open=1&filter_kind='.$kind.'&filter_'.$p.'_likelihood='.$l.'&filter_'.$p.'_impact='.$i.($domain !== '' ? '&filter_domain='.urlencode($domain) : '');
		print '<td class="center" style="background:'.($colors[$sc['level']] ?? '#eee').';min-width:90px;height:56px"><a href="'.dol_escape_htmltag($url).'"><strong>'.$n.'</strong></a><br><span class="small">'.dol_escape_htmltag(beezicmsLevelLabel($db, $sc['level'])).' ('.$sc['score'].')</span></td>';
	}
	print '</tr>';
}
print '</table>';
print '<div class="opacitymedium margintop">'.$langs->trans('BeezicmsHeatMapNote', dol_escape_htmltag(BeezicmsRisk::methodVersion($db))).'</div>';

beezicmsHelpToggle();
llxFooter();
$db->close();
