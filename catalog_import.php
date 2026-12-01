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
 * \file    catalog_import.php
 * \ingroup beezicms
 * \brief   Standards importer (spec 4.5, phase 1: the module's CSV/JSON package, as a zip or a JSON file) and the export back to
 *          the same format. A first step always runs as a dry run and shows a report; only the confirm step writes (rule R4).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsimporter.class.php';
require_once __DIR__.'/class/beezicmsstructureparser.class.php';

beezicmsStartPage('catalog', 'write');

$action = GETPOST('action', 'aZ09');
$importer = new BeezicmsImporter($db);
$tmpRoot = DOL_DATA_ROOT.'/beezicms/temp';
dol_mkdir($tmpRoot);
$report = null;
$tmpname = '';
$maxSize = 8 * 1024 * 1024;

/**
 * Loads the package named by a temp token ('default' = the package shipped in catalog/).
 *
 * @param  BeezicmsImporter $importer Importer
 * @param  string           $token    Temp name (16 hex characters + .zip or .json) or 'default'
 * @param  string           $tmpRoot  Temp folder
 * @return array{0:array<string,mixed>,1:string,2:string} Package, input type, folder to delete afterwards
 */
function beezicmsLoadPackage(BeezicmsImporter $importer, string $token, string $tmpRoot): array
{
	if ($token === 'default') {
		return array($importer->loadFromDirectory(dol_buildpath('/beezicms/catalog', 0)), 'csv', '');
	}
	if (!preg_match('/^[a-f0-9]{16}\.(zip|json)$/', $token, $m)) {
		return array(array('errors' => array(array('file' => '', 'line' => 0, 'message' => 'BeezicmsErrorImportBadUpload')), 'standards' => array(), 'requirements' => array(), 'mapping' => array(), 'objtype' => array(), 'mr_inputs' => array(), 'manifest' => array(), 'sha256' => ''), '', '');
	}
	$file = $tmpRoot.'/'.$token;
	if ($m[1] === 'json') {
		return array($importer->loadFromJson($file), 'json', '');
	}
	$dir = $tmpRoot.'/x'.bin2hex(random_bytes(6));
	dol_mkdir($dir);
	return array($importer->loadFromZip($file, $dir), 'zip', $dir);
}

if (in_array($action, array('parse', 'apply', 'export', 'readdoc', 'previewdoc'), true)) {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
}

if ($action === 'export') {
	$files = $importer->exportFiles();
	if (!class_exists('ZipArchive')) {
		setEventMessages($langs->trans('BeezicmsErrorImportNoZip'), null, 'errors');
	} else {
		$zipPath = $tmpRoot.'/export'.bin2hex(random_bytes(6)).'.zip';
		$zip = new ZipArchive();
		$zip->open($zipPath, ZipArchive::CREATE);
		foreach ($files as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->addFromString('manifest.json', json_encode(array('catalog_version' => 'export-'.date('Y-m-d'), 'created' => date('Y-m-d'), 'author' => 'BeezICMS', 'licence' => 'GPL-3.0-or-later', 'paraphrase_notice' => $langs->transnoentitiesnoconv('BeezicmsParaphraseNotice')), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
		$zip->close();
		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="beezicms-catalog-'.date('Y-m-d').'.zip"');
		header('Content-Length: '.filesize($zipPath));
		readfile($zipPath);
		dol_delete_file($zipPath);
		exit;
	}
}

if ($action === 'parse') {
	if (GETPOSTINT('usedefault')) {
		$tmpname = 'default';
	} elseif (!empty($_FILES['catalogfile']['tmp_name']) && is_uploaded_file($_FILES['catalogfile']['tmp_name']) && (int) $_FILES['catalogfile']['error'] === 0) {
		$ext = strtolower((string) pathinfo((string) $_FILES['catalogfile']['name'], PATHINFO_EXTENSION));
		if (!in_array($ext, array('zip', 'json'), true) || (int) $_FILES['catalogfile']['size'] > $maxSize) {
			setEventMessages($langs->trans('BeezicmsErrorImportBadUpload'), null, 'errors');
		} else {
			$tmpname = bin2hex(random_bytes(8)).'.'.$ext;
			dol_move_uploaded_file($_FILES['catalogfile']['tmp_name'], $tmpRoot.'/'.$tmpname, 1, 0, 0, 1);
		}
	} else {
		setEventMessages($langs->trans('BeezicmsErrorImportBadUpload'), null, 'errors');
	}
	if ($tmpname !== '') {
		list($pkg, $type, $dir) = beezicmsLoadPackage($importer, $tmpname, $tmpRoot);
		$report = $importer->run($pkg, true, $user, array('input_type' => $type));
		if ($dir !== '') {
			dol_delete_dir_recursive($dir);
		}
	}
}

$docRows = null;
$docMeta = array('code' => '', 'edition' => '', 'label' => '', 'format' => 'sts', 'warnings' => array());

if ($action === 'readdoc') {
	$code = preg_replace('/[^A-Za-z0-9]/', '', (string) GETPOST('code', 'alphanohtml'));
	$edition = preg_replace('/[^A-Za-z0-9._-]/', '', (string) GETPOST('edition', 'alphanohtml'));
	$label = trim((string) GETPOST('label', 'alphanohtml'));
	$f = $_FILES['docfile'] ?? array();
	$ext = strtolower((string) pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
	if ($code === '' || $edition === '' || $label === '') {
		setEventMessages($langs->trans('BeezicmsErrorImportDocMeta'), null, 'errors');
	} elseif (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name']) || (int) $f['error'] !== 0 || (int) $f['size'] > $maxSize || !in_array($ext, array('xml', 'pdf'), true)) {
		setEventMessages($langs->trans('BeezicmsErrorImportBadUpload'), null, 'errors');
	} else {
		$res = $ext === 'xml' ? BeezicmsStructureParser::parseSts($f['tmp_name']) : BeezicmsStructureParser::parsePdf($f['tmp_name']);
		if ($res['error'] !== '') {
			setEventMessages(beezicmsErrorText($res['error']), null, 'errors');
		} else {
			$docRows = $res['rows'];
			$docMeta = array('code' => $code, 'edition' => $edition, 'label' => $label, 'format' => $ext === 'xml' ? 'sts' : 'pdf', 'warnings' => $res['warnings']);
		}
	}
}

if ($action === 'previewdoc') {
	$code = preg_replace('/[^A-Za-z0-9]/', '', (string) GETPOST('code', 'alphanohtml'));
	$edition = preg_replace('/[^A-Za-z0-9._-]/', '', (string) GETPOST('edition', 'alphanohtml'));
	$label = trim((string) GETPOST('label', 'alphanohtml'));
	$format = GETPOST('format', 'aZ09') === 'pdf' ? 'pdf' : 'sts';
	$keys = GETPOST('rkey', 'array:alphanohtml');
	$parents = GETPOST('rparent', 'array:alphanohtml');
	$kinds = GETPOST('rkind', 'array:aZ09');
	$titles = GETPOST('rtitle', 'array:restricthtml');
	$drop = GETPOST('rdrop', 'array:int');
	$rows = array();
	$pos = 0;
	foreach ((array) $keys as $i => $k) {
		$k = trim((string) $k);
		if ($k === '' || !empty($drop[$i]) || count($rows) >= 3000) {
			continue;
		}
		$kind = in_array((string) ($kinds[$i] ?? ''), array('clause', 'control_group', 'control'), true) ? (string) $kinds[$i] : 'clause';
		$pos += 10;
		$rows[] = array('key' => $k, 'parent' => trim((string) ($parents[$i] ?? '')), 'kind' => $kind, 'title' => trim(strip_tags((string) ($titles[$i] ?? ''))), 'position' => $pos);
	}
	$sameKeys = array();
	$prev = preg_replace('/[^A-Za-z0-9._-]/', '', (string) GETPOST('prevedition', 'alphanohtml'));
	if ($prev !== '' && $code !== '') {
		$rq = $db->query("SELECT q.req_key FROM ".MAIN_DB_PREFIX."beezicms_requirement q JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = '".$db->escape($code)."' AND s.edition = '".$db->escape($prev)."' AND q.entity = 0");
		$old = array();
		while ($rq && ($o = $db->fetch_object($rq))) {
			$old[(string) $o->req_key] = true;
		}
		foreach ($rows as $r) {
			if (isset($old[$r['key']])) {
				$sameKeys[] = $r['key'];
			}
		}
	}
	$pkgArr = BeezicmsStructureParser::toPackage($code, $edition, $label, $rows, $sameKeys, $prev, $format, GETPOST('titlemode', 'aZ09') === 'official' ? 'official' : 'paraphrase');
	$tmpname = bin2hex(random_bytes(8)).'.json';
	file_put_contents($tmpRoot.'/'.$tmpname, json_encode($pkgArr));
	$pkg = $importer->loadFromJson($tmpRoot.'/'.$tmpname);
	$report = $importer->run($pkg, true, $user, array('input_type' => 'json'));
}

if ($action === 'apply') {
	$tmpname = GETPOST('tmpname', 'alphanohtml');
	list($pkg, $type, $dir) = beezicmsLoadPackage($importer, $tmpname, $tmpRoot);
	$activate = ($tmpname === 'default') ? array('HS|2022', 'ISO27001|2022') : array();
	$report = $importer->run($pkg, false, $user, array('input_type' => $type, 'filename' => $tmpname === 'default' ? 'catalog/' : 'upload', 'activate' => $activate));
	if ($dir !== '') {
		dol_delete_dir_recursive($dir);
	}
	if ($tmpname !== 'default' && is_file($tmpRoot.'/'.$tmpname)) {
		dol_delete_file($tmpRoot.'/'.$tmpname);
	}
	if (!empty($report['applied'])) {
		setEventMessages($langs->trans('BeezicmsImportApplied'), null, 'mesgs');
	}
	$tmpname = '';
}

llxHeader('', $langs->trans('BeezicmsCatalogImport'), '', '', 0, 0, '', '', '', 'mod-beezicms page-import');
print load_fiche_titre($langs->trans('BeezicmsCatalogImport'), '', 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_import');

if (getDolGlobalInt('BEEZICMS_ALLOW_OFFICIAL_TEXT_IMPORT', 0) === 1) {
	print '<div class="warning">'.$langs->trans('BeezicmsOfficialTextWarning').'</div>';
}

if ($report !== null) {
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsImportSection').'</th><th class="right">'.$langs->trans('BeezicmsImportAdded').'</th><th class="right">'.$langs->trans('BeezicmsImportChanged').'</th><th class="right">'.$langs->trans('BeezicmsImportSame').'</th><th class="right">'.$langs->trans('BeezicmsImportObsolete').'</th></tr>';
	foreach ($report['counts'] as $section => $c) {
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($langs->trans('BeezicmsImportSection_'.$section)).'</td><td class="right">'.(int) $c['added'].'</td><td class="right">'.(int) $c['changed'].'</td><td class="right">'.(int) $c['same'].'</td><td class="right">'.(int) $c['obsolete'].'</td></tr>';
	}
	print '</table></div>';
	if ($report['errors']) {
		print '<br><div class="error"><strong>'.$langs->trans('BeezicmsImportErrors').'</strong><ul>';
		foreach (array_slice($report['errors'], 0, 50) as $e) {
			print '<li>'.dol_escape_htmltag((string) $e['file']).($e['line'] ? ':'.(int) $e['line'] : '').' — '.beezicmsErrorText((string) $e['message']).(!empty($e['detail']) ? ' ('.dol_escape_htmltag((string) $e['detail']).')' : '').'</li>';
		}
		print '</ul></div>';
	}
	if ($report['review']) {
		print '<div class="warning">'.$langs->trans('BeezicmsImportReview', count($report['review'])).': '.dol_escape_htmltag(implode(', ', array_slice($report['review'], 0, 20))).'</div>';
	}
	if ($report['skipped_reviewed']) {
		print '<div class="info">'.$langs->trans('BeezicmsImportSkippedReviewed', count($report['skipped_reviewed'])).'</div>';
	}
	if ($report['dry_run'] && !$report['errors'] && $tmpname !== '') {
		print '<br><form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="apply"><input type="hidden" name="tmpname" value="'.dol_escape_htmltag($tmpname).'">';
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsImportDryRunNote').'</div><br>';
		print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsImportConfirm')).'"> <a class="button button-cancel" href="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">'.$langs->trans('Cancel').'</a></form>';
	}
	print '<br>';
}

print '<div class="fichecenter"><div class="fichehalfleft">';
print load_fiche_titre($langs->trans('BeezicmsImportUpload'), '', '');
print '<form method="POST" enctype="multipart/form-data" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="parse">';
print '<div class="opacitymedium">'.$langs->trans('BeezicmsImportFormatHelp').'</div><br>';
print '<input type="file" name="catalogfile" accept=".zip,.json"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsImportPreview')).'"></form>';
print '</div><div class="fichehalfright">';
print load_fiche_titre($langs->trans('BeezicmsImportDefault'), '', '');
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="parse"><input type="hidden" name="usedefault" value="1">';
print '<div class="opacitymedium">'.$langs->trans('BeezicmsImportDefaultHelp').'</div><br>';
print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsImportReloadDefault')).'"></form><br>';
print load_fiche_titre($langs->trans('BeezicmsExport'), '', '');
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="export">';
print '<div class="opacitymedium">'.$langs->trans('BeezicmsExportHelp').'</div><br>';
print '<input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsExportDownload')).'"></form>';
print '</div></div>';

print '<br>'.load_fiche_titre($langs->trans('BeezicmsImportDoc'), '', '');
print beezicmsHelp('BeezicmsHelp_import_doc');
print '<div class="warning">'.$langs->trans('BeezicmsImportDocWarning').'</div>';
if ($docRows !== null) {
	foreach ($docMeta['warnings'] as $w) {
		print '<div class="warning">'.dol_escape_htmltag($w).'</div>';
	}
	print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="previewdoc"><input type="hidden" name="code" value="'.dol_escape_htmltag($docMeta['code']).'"><input type="hidden" name="edition" value="'.dol_escape_htmltag($docMeta['edition']).'"><input type="hidden" name="label" value="'.dol_escape_htmltag($docMeta['label']).'"><input type="hidden" name="format" value="'.dol_escape_htmltag($docMeta['format']).'">';
	print '<p>'.dol_escape_htmltag($langs->trans('BeezicmsImportDocFound', count($docRows), $docMeta['code'].' '.$docMeta['edition'])).'</p>';
	$prevs = '';
	$rq = $db->query("SELECT edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE code = '".$db->escape($docMeta['code'])."' AND entity = 0 AND edition <> '".$db->escape($docMeta['edition'])."' ORDER BY edition DESC");
	while ($rq && ($o = $db->fetch_object($rq))) {
		$prevs .= '<option value="'.dol_escape_htmltag($o->edition).'">'.dol_escape_htmltag($o->edition).'</option>';
	}
	print '<p>'.$langs->trans('BeezicmsImportDocTitleMode').' <select name="titlemode" class="flat"><option value="paraphrase">'.$langs->trans('BeezicmsImportDocTitleParaphrase').'</option><option value="official">'.$langs->trans('BeezicmsImportDocTitleOfficial').'</option></select></p>';
	if ($prevs !== '') {
		print '<p>'.$langs->trans('BeezicmsImportDocPrevEdition').' <select name="prevedition" class="flat"><option value="">&nbsp;</option>'.$prevs.'</select></p>';
	}
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsImportDocKey').'</th><th>'.$langs->trans('BeezicmsImportDocParent').'</th><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('Delete').'</th></tr>';
	foreach ($docRows as $i => $r) {
		print '<tr class="oddeven"><td><input type="text" class="flat width75" name="rkey['.$i.']" value="'.dol_escape_htmltag($r['key']).'"></td><td><input type="text" class="flat width75" name="rparent['.$i.']" value="'.dol_escape_htmltag($r['parent']).'"></td><td><select class="flat" name="rkind['.$i.']">';
		foreach (array('clause', 'control_group', 'control') as $k) {
			print '<option value="'.$k.'"'.($r['kind'] === $k ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans('BeezicmsKind'.str_replace(' ', '', ucwords(str_replace('_', ' ', $k))))).'</option>';
		}
		print '</select></td><td><input type="text" class="flat minwidth400" name="rtitle['.$i.']" value="'.dol_escape_htmltag($r['title']).'"></td><td><input type="checkbox" name="rdrop['.$i.']" value="1"></td></tr>';
	}
	print '</table></div><div class="center"><input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsImportPreview')).'"></div></form>';
} else {
	print '<form method="POST" enctype="multipart/form-data" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="readdoc">';
	print '<input type="text" class="flat width100" required name="code" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsImportDocCode')).'"> <input type="text" class="flat width100" required name="edition" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsImportDocEdition')).'"> <input type="text" class="flat minwidth300" required name="label" placeholder="'.dol_escape_htmltag($langs->trans('Label')).'"> ';
	print '<input type="file" name="docfile" accept=".xml,.pdf" required> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsImportDocRead')).'"></form>';
	if (!BeezicmsStructureParser::pdfAvailable()) {
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsErrorImportNoPdftotext').'</div>';
	}
}

beezicmsHelpToggle();
llxFooter();
$db->close();
