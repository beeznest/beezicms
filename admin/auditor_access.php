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
 * \file    admin/auditor_access.php
 * \ingroup beezicms
 * \brief   Temporary external auditor accounts (spec 9.3, decision D11): give a Dolibarr user read-only access until a date, optionally
 *          tied to an audit; revoke it; see what is active. Expired accesses are ended by the daily job.
 */

require_once __DIR__.'/../lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/../class/beezicmsauditoraccess.class.php';

beezicmsLoadLangs();
if (!isModEnabled('beezicms') || (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write'))) {
	accessforbidden();
}
$acc = new BeezicmsAuditorAccess($db);
$action = GETPOST('action', 'aZ09');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	if ($action === 'grant') {
		$exp = (GETPOSTINT('expmonth') > 0 && GETPOSTINT('expday') > 0 && GETPOSTINT('expyear') > 0) ? dol_mktime(12, 0, 0, GETPOSTINT('expmonth'), GETPOSTINT('expday'), GETPOSTINT('expyear')) : 0;
		$ok = $acc->grant($user, GETPOSTINT('auditor'), (int) $exp, GETPOSTINT('audit')) > 0;
		setEventMessages($ok ? $langs->trans('BeezicmsAuditorGranted') : beezicmsErrorText($acc->error), null, $ok ? 'mesgs' : 'errors');
	} elseif ($action === 'revoke') {
		$ok = $acc->end($user, GETPOSTINT('id'), 9) > 0;
		setEventMessages($ok ? $langs->trans('BeezicmsAuditorRevoked') : beezicmsErrorText($acc->error), null, $ok ? 'mesgs' : 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('BeezicmsAuditorAccess'));
print load_fiche_titre($langs->trans('BeezicmsAuditorAccess'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');
print beezicmsHelp('BeezicmsHelp_auditor_access');
print dol_get_fiche_head(beezicmsAdminPrepareHead(), 'auditors', $langs->trans('BeezicmsCompliance'), -1, 'fa-shield-alt');
$form = new Form($db);
if (BeezicmsAuditorAccess::groupId() <= 0) {
	print '<div class="warning">'.$langs->trans('BeezicmsErrorAuditorGroup').'</div>';
}
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="grant"><table class="border centpercent tableforfield">';
print '<tr><td class="titlefieldcreate">'.$langs->trans('BeezicmsAuditorUser').'</td><td>'.$form->select_dolusers(-1, 'auditor', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200').'</td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAuditorExpiry').'</td><td>'.$form->selectDate(dol_now() + 30 * 86400, 'exp', 0, 0, 0, '', 1, 0).'</td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAuditorAudit').'</td><td>'.beezicmsFieldInput($db, $form, 'audit', array('input' => 'object', 'objtable' => 'beezicms_audit'), '').'</td></tr>';
print '</table><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('BeezicmsAuditorGrant')).'"></div></form><br>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsAuditorAudit').'</th><th>'.$langs->trans('BeezicmsField_date_start').'</th><th>'.$langs->trans('BeezicmsAuditorExpiry').'</th><th>'.$langs->trans('Status').'</th><th></th></tr>';
$labels = array(1 => $langs->trans('BeezicmsStatusActive'), 2 => $langs->trans('BeezicmsStatusExpired'), 9 => $langs->trans('BeezicmsStatusRevoked'));
foreach ($acc->listAll() as $a) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $a->login).'</td><td>'.((int) $a->fk_audit > 0 ? beezicmsFieldValue($db, array('input' => 'object', 'objtable' => 'beezicms_audit'), $a->fk_audit) : '').'</td><td>'.dol_print_date($db->jdate($a->date_start), 'day').'</td><td>'.dol_print_date($db->jdate($a->date_expiry), 'day').'</td><td>'.dol_escape_htmltag($labels[(int) $a->status] ?? '').'</td><td class="right">';
	if ((int) $a->status === 1) {
		print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="'.(int) $a->rowid.'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsAuditorRevoke')).'"></form>';
	}
	print '</td></tr>';
}
print '</table></div>';
print dol_get_fiche_end();
beezicmsHelpToggle();
llxFooter();
$db->close();
