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
 * \file    export_package.php
 * \ingroup beezicms
 * \brief   Evidence packages (spec 8.3): request a package for a standard and a date range, follow its status, download it (the
 *          download is written to the trail) or delete it (the record and the trail stay).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsexportpkg.class.php';

beezicmsStartPage('export', 'read');
$job = new BeezicmsExportPkg($db);
$action = GETPOST('action', 'aZ09');
$self = $_SERVER['PHP_SELF'];

if ($action === 'download') {
	// A download is a link with a token: it writes a trail row, so it must not be a plain GET without the token.
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	if ($job->fetch(GETPOSTINT('id')) <= 0 || $job->download($user) < 0) {
		setEventMessages(beezicmsErrorText($job->error ?: 'BeezicmsErrorNotFound'), null, 'errors');
		header('Location: '.$self);
		exit;
	}
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	if ($action === 'request') {
		$d = function (string $p): int {
			return (GETPOSTINT($p.'month') > 0 && GETPOSTINT($p.'day') > 0 && GETPOSTINT($p.'year') > 0) ? dol_mktime(12, 0, 0, GETPOSTINT($p.'month'), GETPOSTINT($p.'day'), GETPOSTINT($p.'year')) : 0;
		};
		$id = $job->request($user, GETPOSTINT('standard'), $d('dfrom'), $d('dto'), array('files' => GETPOSTINT('files'), 'private_notes' => GETPOSTINT('private_notes'), 'personal' => GETPOSTINT('personal'), 'trail' => GETPOSTINT('trail'), 'chat' => GETPOSTINT('chat')));
		if ($id > 0) {
			setEventMessages($langs->trans((int) $job->status === 2 ? 'BeezicmsExportReady' : 'BeezicmsExportQueued', $job->ref), null, 'mesgs');
		} else {
			setEventMessages(beezicmsErrorText($job->error), null, 'errors');
		}
	} elseif ($action === 'delete') {
		if ($job->fetch(GETPOSTINT('id')) > 0 && $job->deletePackage($user, (string) GETPOST('reason', 'nohtml')) > 0) {
			setEventMessages($langs->trans('BeezicmsExportDeleted'), null, 'mesgs');
		} else {
			setEventMessages(beezicmsErrorText($job->error ?: 'BeezicmsErrorNotFound'), null, 'errors');
		}
	}
	header('Location: '.$self);
	exit;
}

llxHeader('', $langs->trans('BeezicmsExportPackage'), '', '', 0, 0, '', '', '', 'mod-beezicms page-export');
print load_fiche_titre($langs->trans('BeezicmsExportPackage'), '', $job->picto);
print beezicmsHelp('BeezicmsHelp_export');
$form = new Form($db);
if ($user->hasRight('beezicms', 'export', 'create')) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="request"><table class="border centpercent tableforfield">';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('BeezicmsField_fk_standard').'</td><td><select name="standard" class="flat"><option value="0">'.dol_escape_htmltag($langs->trans('BeezicmsAllActiveStandards')).'</option>';
	$r = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND status IN (1, 2) AND is_pseudo = 0 ORDER BY code, edition");
	while ($r && ($o = $db->fetch_object($r))) {
		print '<option value="'.(int) $o->rowid.'">'.dol_escape_htmltag($o->code.' '.$o->edition).'</option>';
	}
	print '</select></td></tr>';
	print '<tr><td>'.$langs->trans('BeezicmsField_date_from').'</td><td>'.$form->selectDate(dol_now() - 182 * 86400, 'dfrom', 0, 0, 0, '', 1, 0).'</td></tr>';
	print '<tr><td>'.$langs->trans('BeezicmsField_date_to').'</td><td>'.$form->selectDate(dol_now(), 'dto', 0, 0, 0, '', 1, 0).'</td></tr>';
	foreach (array('files' => 1, 'private_notes' => 0, 'personal' => 0, 'trail' => 1) as $opt => $def) {
		print '<tr><td>'.$langs->trans('BeezicmsExportOpt_'.$opt).'</td><td><input type="checkbox" name="'.$opt.'" value="1"'.($def ? ' checked' : '').'></td></tr>';
	}
	print '</table><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('BeezicmsExportBuild')).'"></div></form><br>';
}
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('BeezicmsField_fk_standard').'</th><th>'.$langs->trans('BeezicmsField_date_from').'</th><th>'.$langs->trans('BeezicmsField_date_to').'</th><th>'.$langs->trans('BeezicmsField_filename').'</th><th class="right">'.$langs->trans('BeezicmsField_size').'</th><th>'.$langs->trans('Status').'</th><th></th></tr>';
$r = $db->query("SELECT e.rowid, s.code, s.edition FROM ".MAIN_DB_PREFIX."beezicms_export e LEFT JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = e.fk_standard WHERE e.entity IN (".getEntity('beezicms_export').") ORDER BY e.rowid DESC".$db->plimit(100));
$rows = array();
while ($r && ($o = $db->fetch_object($r))) {
	$rows[] = $o;
}
foreach ($rows as $o) {
	$e = new BeezicmsExportPkg($db);
	$e->fetch((int) $o->rowid);
	print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $e->ref).'</td><td>'.($o->code ? dol_escape_htmltag($o->code.' '.$o->edition) : dol_escape_htmltag($langs->trans('BeezicmsAllActiveStandards'))).'</td><td>'.dol_print_date((int) $e->date_from, 'day').'</td><td>'.dol_print_date((int) $e->date_to, 'day').'</td><td>'.dol_escape_htmltag((string) $e->filename).($e->sha256 ? '<br><span class="small opacitymedium">SHA-256 '.dol_escape_htmltag(substr((string) $e->sha256, 0, 16)).'... - '.dol_escape_htmltag($langs->trans('BeezicmsPdfAnchor')).' '.(int) $e->anchor_seq.'</span>' : '').($e->error_message ? '<br><span class="error small">'.dol_escape_htmltag((string) $e->error_message).'</span>' : '').'</td><td class="right">'.($e->size ? dol_print_size((int) $e->size) : '').'</td><td>'.$e->getLibStatut(5).'</td><td class="right nowraponall">';
	if ((int) $e->status === 2 && $user->hasRight('beezicms', 'export', 'read')) {
		print '<a class="button smallpaddingimp" href="'.dol_escape_htmltag($self.'?action=download&id='.(int) $e->id.'&token='.newToken()).'">'.$langs->trans('Download').'</a> ';
	}
	if (in_array((int) $e->status, array(2, 3), true) && $user->hasRight('beezicms', 'export', 'delete')) {
		print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.(int) $e->id.'"><input type="text" class="flat width100" name="reason" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsReason')).'"> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Delete')).'"></form>';
	}
	print '</td></tr>';
}
if (!$rows) {
	print '<tr><td colspan="8" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';
beezicmsHelpToggle();
llxFooter();
$db->close();
