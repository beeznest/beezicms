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
 * \file    user_tab.php
 * \ingroup beezicms
 * \brief   Tab "BeezICMS" of the Dolibarr user card (spec 9.5): the roles the user holds, the state of the competences those roles
 *          require, the trainings attended and the records the user owns.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/usergroups.lib.php';
require_once __DIR__.'/class/beezicmsrole.class.php';
require_once __DIR__.'/class/beezicmsownership.class.php';

beezicmsStartPage('people', 'read');
$id = GETPOSTINT('id');
if ($id !== (int) $user->id && !$user->hasRight('user', 'user', 'lire') && !$user->admin) {
	accessforbidden();
}
$target = new User($db);
if ($target->fetch($id) <= 0) {
	accessforbidden();
}
llxHeader('', $target->getFullName($langs).' - BeezICMS', '', '', 0, 0, '', '', '', 'mod-beezicms page-user-tab');
$head = user_prepare_head($target);
print dol_get_fiche_head($head, 'beezicms', $langs->trans('User'), -1, 'user');
dol_banner_tab($target, 'id', '', $user->hasRight('user', 'user', 'lire') || $user->admin ? 1 : 0, 'rowid', 'ref');
print dol_get_fiche_end();
print beezicmsHelp('BeezicmsHelp_user_tab');

print load_fiche_titre($langs->trans('BeezicmsCompetenceMatrix'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsRole').'</th><th>'.$langs->trans('BeezicmsCompetence').'</th><th>'.$langs->trans('Status').'</th></tr>';
$rows = array_filter(BeezicmsRole::matrix($db, 0, getDolGlobalInt('BEEZICMS_COMPETENCE_WARN_DAYS', 60)), static function ($x) use ($id) {
	return $x['user'] === $id;
});
foreach ($rows as $row) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($row['role_ref'].' '.$row['role_label']).'</td><td>'.dol_escape_htmltag($row['req_label']).'</td><td>'.dol_escape_htmltag($langs->trans('BeezicmsCompetenceState_'.$row['state'])).'</td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="3" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';

print '<br>'.load_fiche_titre($langs->trans('BeezicmsTrainings'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_date_training').'</th><th>'.$langs->trans('BeezicmsField_attended').'</th></tr>';
$r = $db->query("SELECT t.rowid, t.ref, t.label, t.date_training, a.attended FROM ".MAIN_DB_PREFIX."beezicms_training_user a JOIN ".MAIN_DB_PREFIX."beezicms_training t ON t.rowid = a.fk_training WHERE a.fk_user = ".$id." AND t.entity IN (".getEntity('beezicms_training').") AND t.status <> 9 ORDER BY t.date_training DESC");
$n = 0;
while ($r && ($o = $db->fetch_object($r))) {
	print '<tr class="oddeven"><td><a href="register_card.php?object=training&id='.(int) $o->rowid.'">'.dol_escape_htmltag($o->ref).'</a></td><td>'.dol_escape_htmltag((string) $o->label).'</td><td>'.($o->date_training ? dol_print_date($db->jdate($o->date_training), 'day') : '').'</td><td>'.((int) $o->attended ? $langs->trans('Yes') : $langs->trans('No')).'</td></tr>';
	$n++;
}
if (!$n) {
	print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';

print '<br>'.load_fiche_titre($langs->trans('BeezicmsOwnedRecords'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
$reg = BeezicmsRegistry::all();
foreach (BeezicmsOwnership::ownedBy($db, $id) as $slug => $cnt) {
	print '<tr class="oddeven"><td><a href="register_list.php?object='.urlencode($slug).'&filter_fk_user_owner='.$id.'">'.dol_escape_htmltag($langs->trans($reg[$slug]['title'])).'</a></td><td class="right">'.(int) $cnt.'</td></tr>';
}
print '</table></div>';
beezicmsHelpToggle();
llxFooter();
$db->close();
