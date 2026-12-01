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
 * \file    supplier_tab.php
 * \ingroup beezicms
 * \brief   Tab "BeezICMS evaluation" of the Dolibarr third party card (spec 6.14): the current and past evaluations of that supplier.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once __DIR__.'/class/beezicmssupplier.class.php';

beezicmsStartPage('supplier', 'read');
$socid = GETPOSTINT('socid');
$result = restrictedArea($user, 'societe', $socid, '&societe');
$soc = new Societe($db);
if ($soc->fetch($socid) <= 0) {
	accessforbidden();
}
$obj = new BeezicmsSupplier($db);

llxHeader('', $soc->name.' - '.$langs->trans('BeezicmsSupplierTab'), '', '', 0, 0, '', '', '', 'mod-beezicms page-supplier-tab');
$head = societe_prepare_head($soc);
print dol_get_fiche_head($head, 'beezicmssupplier', $langs->trans('ThirdParty'), -1, 'company');
dol_banner_tab($soc, 'socid', '', ($user->socid ? 0 : 1), 'rowid', 'nom');
print dol_get_fiche_end();
print beezicmsHelp('BeezicmsHelp_supplier_tab');
if ((int) $soc->fournisseur !== 1) {
	print '<div class="warning">'.dol_escape_htmltag($langs->trans('BeezicmsErrorNotSupplier')).'</div>';
}
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('BeezicmsField_version').'</th><th>'.$langs->trans('BeezicmsField_service_description').'</th><th>'.$langs->trans('BeezicmsField_criticality').'</th><th>'.$langs->trans('BeezicmsField_result').'</th><th class="right">'.$langs->trans('BeezicmsField_total_score').'</th><th>'.$langs->trans('BeezicmsField_date_next_review').'</th><th>'.$langs->trans('Status').'</th></tr>';
$crit = beezicmsFieldOptions($db, $obj->fields['criticality']);
$res = beezicmsFieldOptions($db, $obj->fields['result']);
$rows = BeezicmsSupplier::forThirdparty($db, $socid);
foreach ($rows as $o) {
	$obj->id = (int) $o->rowid;
	$obj->ref = (string) $o->ref;
	$obj->status = (int) $o->status;
	print '<tr class="oddeven"><td>'.$obj->getNomUrl(0).'</td><td>'.(int) $o->version.'</td><td>'.dol_escape_htmltag(dol_trunc((string) $o->service_description, 60)).'</td><td>'.dol_escape_htmltag($crit[(string) $o->criticality] ?? (string) $o->criticality).'</td><td>'.dol_escape_htmltag($res[(string) $o->result] ?? (string) $o->result).'</td><td class="right">'.($o->total_score !== null ? dol_escape_htmltag((string) $o->total_score) : '').'</td><td>'.($o->date_next_review ? dol_print_date($db->jdate($o->date_next_review), 'day') : '').'</td><td>'.$obj->getLibStatut(5).'</td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="8" class="opacitymedium">'.$langs->trans('BeezicmsNoEvaluation').'</td></tr>';
}
print '</table></div>';
if ($user->hasRight('beezicms', 'supplier', 'write')) {
	print '<div class="tabsAction"><a class="butAction" href="register_card.php?object=supplier&action=create&fk_soc='.(int) $socid.'">'.$langs->trans('BeezicmsSupplierNew').'</a></div>';
}
beezicmsHelpToggle();
llxFooter();
$db->close();
