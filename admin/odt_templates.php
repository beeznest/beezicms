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
 * \file    admin/odt_templates.php
 * \ingroup beezicms
 * \brief   ODT templates of the documents (spec 8.2): where they are, download the one in use, replace it with your own, restore the
 *          default shipped with the module. The keys a template can use are listed on the page.
 */

require_once __DIR__.'/../lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/../class/beezicmsodt.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

beezicmsLoadLangs();
if (!isModEnabled('beezicms') || (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write'))) {
	accessforbidden();
}
$action = GETPOST('action', 'aZ09');
$slug = GETPOST('model', 'aZ09');
$names = array('soa' => 'BeezicmsSoa', 'riskregister' => 'BeezicmsRiskRegisterTitle', 'audit' => 'BeezicmsAuditReportTitle', 'mreview' => 'BeezicmsMreviewMinutes');

/**
 * Whether a file is an OpenDocument text file the ODF engine can use.
 *
 * @param  string $path File
 * @return bool
 */
$validOdt = static function (string $path): bool {
	$z = new ZipArchive();
	if ($z->open($path) !== true) {
		return false;
	}
	$ok = $z->getFromName('mimetype') === 'application/vnd.oasis.opendocument.text' && $z->getFromName('content.xml') !== false && $z->getFromName('meta.xml') !== false;
	$z->close();
	return $ok;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '' && isset(BeezicmsOdtTemplate::MODELS[$slug])) {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$dir = BeezicmsOdtTemplate::dir($slug);
	$target = $dir.'/template_'.$slug.'.odt';
	if ($action === 'download' && is_file($target)) {
		header('Content-Type: application/vnd.oasis.opendocument.text');
		header('Content-Disposition: attachment; filename="template_'.$slug.'.odt"');
		header('Content-Length: '.filesize($target));
		readfile($target);
		exit;
	}
	if ($action === 'upload') {
		$f = $_FILES['odtfile'] ?? array();
		$max = max(1, getDolGlobalInt('BEEZICMS_MAX_FILE_MB', 20)) * 1024 * 1024;
		if (!empty($f['tmp_name']) && is_uploaded_file($f['tmp_name']) && (int) $f['error'] === 0 && (int) $f['size'] <= $max && strtolower((string) pathinfo((string) $f['name'], PATHINFO_EXTENSION)) === 'odt' && $validOdt($f['tmp_name']) && dol_mkdir($dir) >= 0) {
			$ok = dol_move_uploaded_file($f['tmp_name'], $target, 1, 0, 0, 1) > 0;
			setEventMessages($ok ? $langs->trans('BeezicmsOdtUploaded') : $langs->trans('BeezicmsErrorOdtInvalid'), null, $ok ? 'mesgs' : 'errors');
		} else {
			setEventMessages($langs->trans('BeezicmsErrorOdtInvalid'), null, 'errors');
		}
	} elseif ($action === 'restore') {
		$from = dol_buildpath('/beezicms/doctemplates/beezicms/template_'.$slug.'.odt', 0);
		$ok = is_file($from) && dol_mkdir($dir) >= 0 && @copy($from, $target);
		setEventMessages($ok ? $langs->trans('BeezicmsOdtRestored') : $langs->trans('BeezicmsErrorOdtInvalid'), null, $ok ? 'mesgs' : 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('BeezicmsOdtTemplates'));
print load_fiche_titre($langs->trans('BeezicmsOdtTemplates'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');
print dol_get_fiche_head(beezicmsAdminPrepareHead(), 'odt', $langs->trans('BeezicmsCompliance'), -1, 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_odt_templates');
print '<div class="opacitymedium">'.dol_escape_htmltag($langs->trans('BeezicmsOdtTemplatesIntro')).'</div><br>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsOdtModel').'</th><th>'.$langs->trans('BeezicmsOdtTemplateFile').'</th><th></th><th></th></tr>';
foreach ($names as $s => $key) {
	$f = BeezicmsOdtTemplate::file($s);
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($langs->trans($key)).'<br><span class="opacitymedium small">doc_generic_beezicms_'.dol_escape_htmltag(BeezicmsOdtTemplate::MODELS[$s]).'_odt</span></td>';
	print '<td class="small">'.dol_escape_htmltag($f !== '' ? $f.' ('.dol_print_size((int) filesize($f), 1, 1).', '.dol_print_date((int) filemtime($f), 'dayhour').')' : BeezicmsOdtTemplate::dir($s).'/template_'.$s.'.odt - '.$langs->transnoentities('BeezicmsOdtMissing')).'</td>';
	print '<td><form method="POST" enctype="multipart/form-data" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="model" value="'.dol_escape_htmltag($s).'"><input type="hidden" name="action" value="upload"><input type="file" name="odtfile" accept=".odt"> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsOdtUpload')).'"></form></td>';
	print '<td class="nowraponall">';
	if ($f !== '') {
		print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="model" value="'.dol_escape_htmltag($s).'"><input type="hidden" name="action" value="download"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsOdtDownload')).'"></form> ';
	}
	print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="model" value="'.dol_escape_htmltag($s).'"><input type="hidden" name="action" value="restore"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsOdtRestore')).'"></form>';
	print '</td></tr>';
}
print '</table></div><br>';
print load_fiche_titre($langs->trans('BeezicmsOdtKeys'), '', '');
print '<div class="small"><ul>';
foreach (BeezicmsOdtTemplate::keys() as $k) {
	print '<li><code>'.dol_escape_htmltag($k).'</code></li>';
}
print '</ul><p>'.dol_escape_htmltag($langs->trans('BeezicmsOdtColumns')).'</p></div>';
print dol_get_fiche_end();
beezicmsHelpToggle();
llxFooter();
$db->close();
