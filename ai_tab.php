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
 * \file    ai_tab.php
 * \ingroup beezicms
 * \brief   Tab "BeezICMS AI systems" of the Dolibarr third party card (spec 6.7, AI4): the AI systems that this client uses.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once __DIR__.'/class/beezicmsaisystem.class.php';

beezicmsStartPage('ai', 'read');
$socid = GETPOSTINT('socid');
$result = restrictedArea($user, 'societe', $socid, '&societe');
$soc = new Societe($db);
if ($soc->fetch($socid) <= 0) {
	accessforbidden();
}
$obj = new BeezicmsAiSystem($db);

llxHeader('', $soc->name.' - '.$langs->trans('BeezicmsAiTab'), '', '', 0, 0, '', '', '', 'mod-beezicms page-ai-tab');
$head = societe_prepare_head($soc);
print dol_get_fiche_head($head, 'beezicmsai', $langs->trans('ThirdParty'), -1, 'company');
dol_banner_tab($soc, 'socid', '', ($user->socid ? 0 : 1), 'rowid', 'nom');
print dol_get_fiche_end();
print beezicmsHelp('BeezicmsHelp_ai_tab');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_lifecycle_stage').'</th><th>'.$langs->trans('Status').'</th></tr>';
$stages = beezicmsFieldOptions($db, $obj->fields['lifecycle_stage']);
$rows = BeezicmsAiSystem::forThirdparty($db, $socid);
foreach ($rows as $o) {
	$obj->id = (int) $o->rowid;
	$obj->ref = (string) $o->ref;
	$obj->status = (int) $o->status;
	print '<tr class="oddeven"><td>'.$obj->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $o->label).'</td><td>'.dol_escape_htmltag($stages[(string) $o->lifecycle_stage] ?? (string) $o->lifecycle_stage).'</td><td>'.$obj->getLibStatut(5).'</td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('BeezicmsNoAiSystem').'</td></tr>';
}
print '</table></div>';
beezicmsHelpToggle();
llxFooter();
$db->close();
