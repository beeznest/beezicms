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
 * \file    register_list.php
 * \ingroup beezicms
 * \brief   Generic list of a register (parameter object=scope|issue|party|process|legal, see BeezicmsRegistry).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsregistry.class.php';

$slug = GETPOST('object', 'aZ09');
$obj = BeezicmsRegistry::make($slug, $db);
if ($obj === null) {
	accessforbidden();
}
beezicmsStartPage($obj->family, 'read');
$def = BeezicmsRegistry::all()[$slug];

$search = trim(GETPOST('search', 'nohtml'));
$status = GETPOST('status', 'alphanohtml');
$page = max(0, GETPOSTINT('page'));
$limit = 50;
$filters = array('_open' => GETPOSTINT('open') ? '1' : '');
foreach ($obj->filterFields as $ff) {
	$fv = GETPOST('filter_'.$ff, 'alphanohtml');
	if ($fv !== '') {
		$filters[$ff] = $fv;
	}
}
require_once __DIR__.'/class/beezicmsauditoraccess.class.php';
BeezicmsAuditorAccess::logView($db, $user, 'list '.$slug);
$data = $obj->listRows($search, $status, $limit, $page * $limit, $filters);

llxHeader('', $langs->trans($def['title']), '', '', 0, 0, '', '', '', 'mod-beezicms page-list-'.$slug);
$newUrl = $obj->can($user, 'write') ? dol_buildpath('/beezicms/register_card.php', 1).'?object='.urlencode($slug).'&action=create' : '';
$pdfReg = array('risk' => 'riskregister', 'doc' => 'docregister', 'legal' => 'legal');
$csvBtn = $obj->can($user, 'read') && $slug !== 'export' ? '<a class="butAction" href="'.dol_escape_htmltag(dol_buildpath('/beezicms/register_csv.php', 1).'?object='.urlencode($slug)).'">'.$langs->trans('BeezicmsCsvExport').'</a> ' : '';
$pdfBtn = isset($pdfReg[$slug]) && $obj->can($user, 'read') ? '<a class="butAction" href="'.dol_escape_htmltag(dol_buildpath('/beezicms/register_pdf.php', 1).'?register='.$pdfReg[$slug]).'">'.$langs->trans('BeezicmsPdfRegister').'</a> ' : '';
print load_fiche_titre($langs->trans($def['title']), $csvBtn.$pdfBtn.($newUrl ? '<a class="butAction" href="'.dol_escape_htmltag($newUrl).'">'.$langs->trans('BeezicmsNew').'</a>' : ''), $obj->picto);
print beezicmsHelp('BeezicmsHelp_'.$slug.'_list').beezicmsHelp('BeezicmsHelp_list_generic');
if ($def['intro'] !== '') {
	print '<div class="warning">'.$langs->trans($def['intro']).'</div>';
}

print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'">';
foreach (array_diff_key($filters, array('_open' => 1)) as $fk => $fv) {
	print '<input type="hidden" name="filter_'.dol_escape_htmltag($fk).'" value="'.dol_escape_htmltag((string) $fv).'">';
}
if (GETPOSTINT('open')) {
	print '<input type="hidden" name="open" value="1">';
}
print '<div class="inline-block">';
print '<input type="text" class="flat" name="search" value="'.dol_escape_htmltag($search).'" placeholder="'.dol_escape_htmltag($langs->trans('Search')).'"> <select name="status" class="flat"><option value="">'.dol_escape_htmltag($langs->trans('BeezicmsAllStatuses')).'</option>';
foreach ($obj->statusDefs as $st => $d) {
	print '<option value="'.$st.'"'.($status !== '' && (int) $status === $st && is_numeric($status) ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans($d[0])).'</option>';
}
print '</select> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Search')).'"></div></form><br>';

print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre">';
foreach ($obj->listFields as $f) {
	$label = $f === '@ackrate' ? $langs->trans('BeezicmsAckRate') : ($f === 'ref' ? $langs->trans('Ref') : ($f === 'status' ? $langs->trans('Status') : $langs->trans($obj->fields[$f]['label'] ?? $f)));
	print '<th>'.dol_escape_htmltag($label).'</th>';
}
print '</tr>';
$today = dol_now();
$class = get_class($obj);
foreach ($data['rows'] as $row) {
	$o = new $class($db);
	$o->fetch((int) $row->rowid);
	print '<tr class="oddeven">';
	foreach ($obj->listFields as $f) {
		print '<td>';
		if ($f === '@ackrate') {
			require_once __DIR__.'/class/beezicmsack.class.php';
			if ((int) $o->requires_ack === 1 && (int) $o->current_version_id > 0) {
				$st = BeezicmsAck::status($db, (int) $o->id, (int) $o->current_version_id);
				print $st['done'].'/'.$st['audience'].' ('.$st['rate'].' %)';
			}
		} elseif ($f === 'ref') {
			print $o->getNomUrl(0);
		} elseif ($f === 'status') {
			print $o->getLibStatut(5);
		} else {
			$fd = $obj->fields[$f] ?? array();
			$html = beezicmsFieldValue($db, $fd, $o->$f ?? null, true);
			if ($f === 'date_next_review' && !empty($o->$f) && (int) $o->$f < $today && (int) $o->status !== 9) {
				$html = '<span class="error">'.$html.'</span>';
			}
			print $html;
		}
		print '</td>';
	}
	print '</tr>';
}
if (!$data['rows']) {
	print '<tr><td colspan="'.count($obj->listFields).'" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';
$pages = (int) ceil($data['total'] / $limit);
if ($pages > 1) {
	print '<div class="center">';
	for ($p = 0; $p < min($pages, 40); $p++) {
		$q = http_build_query(array_merge(array('object' => $slug, 'search' => $search, 'status' => $status, 'page' => $p, 'open' => GETPOSTINT('open')), array_combine(array_map(static function ($k) {
			return 'filter_'.$k;
		}, array_keys(array_diff_key($filters, array('_open' => 1)))), array_values(array_diff_key($filters, array('_open' => 1))))));
		print $p === $page ? '<strong>'.($p + 1).'</strong> ' : '<a href="?'.dol_escape_htmltag($q).'">'.($p + 1).'</a> ';
	}
	print '</div>';
}

beezicmsHelpToggle();
llxFooter();
$db->close();
