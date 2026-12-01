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
 * \file    ack_list.php
 * \ingroup beezicms
 * \brief   Documents to acknowledge (spec 6.2, DI3): the documents in force that the current user must acknowledge, with the button
 *          "I have read and understood". Each acknowledgement writes one row and one trail row.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsack.class.php';

beezicmsStartPage('docs', 'read');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('action', 'aZ09') === 'ack') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$ack = BeezicmsAck::acknowledge($db, $user, GETPOSTINT('version'));
	setEventMessages($ack ? $langs->trans('BeezicmsAckDone') : beezicmsErrorText((string) $GLOBALS['beezicmsAckError']), null, $ack ? 'mesgs' : 'errors');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
llxHeader('', $langs->trans('BeezicmsAckToDo'), '', '', 0, 0, '', '', '', 'mod-beezicms page-ack');
print load_fiche_titre($langs->trans('BeezicmsAckToDo'), '', 'fa-check-double');
print beezicmsHelp('BeezicmsHelp_ack');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_version').'</th><th></th></tr>';
$rows = BeezicmsAck::pendingFor($db, (int) $user->id);
foreach ($rows as $o) {
	print '<tr class="oddeven"><td><a href="register_card.php?object=doc&id='.(int) $o->docid.'">'.dol_escape_htmltag((string) $o->ref).'</a></td><td>'.dol_escape_htmltag((string) $o->label).'</td><td><a href="register_card.php?object=docversion&id='.(int) $o->rowid.'&tab=files">'.dol_escape_htmltag((string) $o->version_label).'</a></td><td class="right"><form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="ack"><input type="hidden" name="version" value="'.(int) $o->rowid.'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsAckButton')).'"></form></td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('BeezicmsAckNone').'</td></tr>';
}
print '</table></div>';
beezicmsHelpToggle();
llxFooter();
$db->close();
