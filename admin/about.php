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
 * \file    admin/about.php
 * \ingroup beezicms
 * \brief   About page: what the module is, the paraphrase notice, licence.
 */

require_once dirname(__DIR__).'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

beezicmsLoadLangs();
if (!isModEnabled('beezicms') || (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write'))) {
	accessforbidden();
}

llxHeader('', $langs->trans('BeezicmsAbout'));
print load_fiche_titre($langs->trans('BeezicmsAbout'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');
print dol_get_fiche_head(beezicmsAdminPrepareHead(), 'about', $langs->trans('BeezicmsCompliance'), -1, 'fa-shield-alt');
print '<p>'.$langs->trans('BeezicmsAboutText').'</p>';
print '<p class="opacitymedium">'.$langs->trans('BeezicmsParaphraseNotice').'</p>';
print '<p>'.$langs->trans('BeezicmsAboutLicence').'</p>';
print dol_get_fiche_end();
llxFooter();
$db->close();
