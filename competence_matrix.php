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
 * \file    competence_matrix.php
 * \ingroup beezicms
 * \brief   Competence matrix (spec 6.13, CP1): per person, each competence required by their roles with the state of the evidence
 *          (present, missing, expiring within the warning days, expired). The state is a word in every cell, never colour alone.
 *          Acknowledgements of documents (CP3) will be added when the documents register offers them.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsrole.class.php';

beezicmsStartPage('people', 'read');
$roleId = GETPOSTINT('role');
$warn = getDolGlobalInt('BEEZICMS_COMPETENCE_WARN_DAYS', 60);
$rows = BeezicmsRole::matrix($db, $roleId, $warn);
$colors = array('present' => '#c8e6c9', 'expiring' => '#fff3b0', 'expired' => '#ef9a9a', 'missing' => '#ef9a9a');

llxHeader('', $langs->trans('BeezicmsCompetenceMatrix'), '', '', 0, 0, '', '', '', 'mod-beezicms page-matrix');
print load_fiche_titre($langs->trans('BeezicmsCompetenceMatrix'), '', 'fa-th');
print beezicmsHelp('BeezicmsHelp_matrix');
print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><select name="role" class="flat"><option value="0">'.$langs->trans('BeezicmsAllRoles').'</option>';
$r = $db->query("SELECT rowid, ref, label FROM ".MAIN_DB_PREFIX."beezicms_role WHERE entity IN (".getEntity('beezicms_role').") AND status = 1 ORDER BY ref");
while ($r && ($o = $db->fetch_object($r))) {
	print '<option value="'.(int) $o->rowid.'"'.($roleId === (int) $o->rowid ? ' selected' : '').'>'.dol_escape_htmltag($o->ref.' '.dol_trunc((string) $o->label, 40)).'</option>';
}
print '</select> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Refresh')).'"></form><br>';

$counts = array('present' => 0, 'expiring' => 0, 'expired' => 0, 'missing' => 0);
foreach ($rows as $row) {
	$counts[$row['state']]++;
}
print '<p>'.dol_escape_htmltag($langs->trans('BeezicmsMatrixSummary', $counts['present'], $counts['expiring'], $counts['expired'], $counts['missing'])).'</p>';

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsRole').'</th><th>'.$langs->trans('BeezicmsCompetence').'</th><th class="right">'.$langs->trans('BeezicmsField_required_level').'</th><th>'.$langs->trans('BeezicmsField_date_expiry').'</th><th>'.$langs->trans('Status').'</th></tr>';
$u = new User($db);
foreach ($rows as $row) {
	$u->fetch($row['user']);
	print '<tr class="oddeven"><td>'.$u->getNomUrl(1).'</td><td><a href="register_card.php?object=role&id='.(int) $row['role'].'">'.dol_escape_htmltag($row['role_ref'].' '.dol_trunc($row['role_label'], 30)).'</a></td><td>'.dol_escape_htmltag($row['req_label']).'</td><td class="right">'.(int) $row['level'].'</td><td>'.($row['expiry'] > 0 ? dol_print_date($row['expiry'], 'day') : '').'</td>';
	print '<td style="background:'.($colors[$row['state']] ?? '#eee').'"><strong>'.dol_escape_htmltag($langs->trans('BeezicmsCompetenceState_'.$row['state'])).'</strong>';
	if ($row['state'] === 'missing' && $user->hasRight('beezicms', 'people', 'write')) {
		print ' <a href="register_card.php?object=competence&action=create&fk_user='.(int) $row['user'].'&fk_competence_req='.(int) $row['req'].'">'.dol_escape_htmltag($langs->trans('BeezicmsAddEvidence')).'</a>';
	}
	print '</td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="6" class="opacitymedium">'.$langs->trans('BeezicmsMatrixEmpty').'</td></tr>';
}
print '</table></div>';
// CP3: acknowledgement status of the documents, per user who holds a role
if ($user->hasRight('beezicms', 'docs', 'read')) {
	require_once __DIR__.'/class/beezicmsack.class.php';
	print '<br>'.load_fiche_titre($langs->trans('BeezicmsAcknowledgements'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('User').'</th><th class="right">'.$langs->trans('BeezicmsAckPending').'</th><th>'.$langs->trans('BeezicmsAckToDo').'</th></tr>';
	$seen = array();
	foreach ($rows as $row) {
		if (isset($seen[$row['user']])) {
			continue;
		}
		$seen[$row['user']] = true;
		$pending = BeezicmsAck::pendingFor($db, (int) $row['user']);
		$names = array();
		foreach ($pending as $pd) {
			$names[] = dol_escape_htmltag((string) $pd->ref);
		}
		$u->fetch($row['user']);
		print '<tr class="oddeven"><td>'.$u->getNomUrl(1).'</td><td class="right">'.($pending ? '<span class="error">'.count($pending).'</span>' : '0').'</td><td>'.implode(', ', $names).'</td></tr>';
	}
	print '</table></div>';
}
beezicmsHelpToggle();
llxFooter();
$db->close();
