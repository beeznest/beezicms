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
 * \file    trail_list.php
 * \ingroup beezicms
 * \brief   Viewer of the audit trail (read only), chain verification and CSV export of a date range with the anchor line (AT6).
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsaudittrail.class.php';

beezicmsStartPage('trail', 'read');

$action = GETPOST('action', 'aZ09');
$objectType = GETPOST('object_type', 'alphanohtml');
$objectId = GETPOSTINT('object_id');
$event = GETPOST('event', 'alphanohtml');
$dateFrom = GETPOST('date_from', 'alphanohtml') !== '' ? dol_stringtotime(GETPOST('date_from', 'alphanohtml').' 00:00:00', 1) : 0;
$dateTo = GETPOST('date_to', 'alphanohtml') !== '' ? dol_stringtotime(GETPOST('date_to', 'alphanohtml').' 23:59:59', 1) : 0;
$page = max(0, GETPOSTINT('page'));
$limit = 50;
$trail = new BeezicmsAuditTrail($db);

$where = " WHERE entity = ".(int) $conf->entity;
if ($objectType !== '') {
	$where .= " AND object_type = '".$db->escape($objectType)."'";
}
if ($objectId > 0) {
	$where .= " AND object_id = ".$objectId;
}
if ($event !== '') {
	$where .= " AND event_code LIKE '".$db->escape($db->escapeforlike($event))."%'";
}
if ($dateFrom) {
	$where .= " AND date_event_utc >= '".gmdate('Y-m-d H:i:s', (int) $dateFrom)."'";
}
if ($dateTo) {
	$where .= " AND date_event_utc <= '".gmdate('Y-m-d H:i:s', (int) $dateTo)."'";
}

if ($action === 'verify' && $user->hasRight('beezicms', 'trail', 'verify')) {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$result = $trail->verify(null, true);
	setEventMessages($result['valid'] ? $langs->trans('BeezicmsTrailVerifiedOk', $result['count']) : $langs->trans('BeezicmsTrailBroken', (int) $result['broken_seq']), null, $result['valid'] ? 'mesgs' : 'errors');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'export') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="beezicms-audittrail-'.date('Y-m-d').'.csv"');
	$out = fopen('php://output', 'w');
	$cols = array('seq', 'date_event_utc', 'event_code', 'object_type', 'object_id', 'object_ref', 'fk_user', 'user_login', 'origin', 'reason', 'diff_json', 'prev_hash', 'row_hash');
	fputcsv($out, $cols, ',', '"', '\\');
	$resql = $db->query("SELECT ".implode(', ', $cols)." FROM ".MAIN_DB_PREFIX."beezicms_audittrail".$where." ORDER BY seq ASC");
	$last = null;
	while ($resql && ($o = $db->fetch_object($resql))) {
		$row = array();
		foreach ($cols as $c) {
			$v = (string) $o->$c;
			// Neutralise spreadsheet formulas in text written by users
			$row[] = ($v !== '' && strpos('=+-@', $v[0]) !== false && !in_array($c, array('seq', 'object_id', 'fk_user'), true)) ? "'".$v : $v;
		}
		fputcsv($out, $row, ',', '"', '\\');
		$last = $o;
	}
	$anchor = $trail->anchor();
	fputcsv($out, array('ANCHOR', 'seq='.$anchor['seq'], 'row_hash='.$anchor['hash']), ',', '"', '\\');
	fclose($out);
	exit;
}

$resql = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_audittrail".$where);
$total = ($resql && ($o = $db->fetch_object($resql))) ? (int) $o->n : 0;

llxHeader('', $langs->trans('BeezicmsAuditTrail'), '', '', 0, 0, '', '', '', 'mod-beezicms page-trail');
print load_fiche_titre($langs->trans('BeezicmsAuditTrail'), '', 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_trail');

$anchor = $trail->anchor();
$resql = $db->query("SELECT date_check, valid, rows_checked, broken_seq, reason FROM ".MAIN_DB_PREFIX."beezicms_audittrail_check WHERE entity = ".(int) $conf->entity." ORDER BY rowid DESC".$db->plimit(1));
$last = $resql ? $db->fetch_object($resql) : null;
print '<div class="info">'.$langs->trans('BeezicmsTrailAnchor', $anchor['seq'], dol_escape_htmltag($anchor['short'])).'<br>';
if ($last) {
	print $langs->trans('BeezicmsTrailLastCheck').': '.dol_print_date($db->jdate($last->date_check), 'dayhour').' — '.($last->valid ? $langs->trans('BeezicmsTrailValid').' ('.(int) $last->rows_checked.')' : '<strong>'.$langs->trans('BeezicmsTrailBroken', (int) $last->broken_seq).'</strong>');
}
print '</div><br>';

print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><div class="inline-block">';
print '<input type="text" class="flat" name="object_type" value="'.dol_escape_htmltag($objectType).'" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsObjectType')).'"> ';
print '<input type="text" class="flat width50" name="object_id" value="'.($objectId ?: '').'" placeholder="id"> ';
print '<input type="text" class="flat" name="event" value="'.dol_escape_htmltag($event).'" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsEvent')).'"> ';
print '<input type="date" class="flat" name="date_from" value="'.dol_escape_htmltag(GETPOST('date_from', 'alphanohtml')).'"> <input type="date" class="flat" name="date_to" value="'.dol_escape_htmltag(GETPOST('date_to', 'alphanohtml')).'"> ';
print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Search')).'"></div></form>';

print '<div class="inline-block" style="float:right">';
print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="export"><input type="hidden" name="object_type" value="'.dol_escape_htmltag($objectType).'"><input type="hidden" name="date_from" value="'.dol_escape_htmltag(GETPOST('date_from', 'alphanohtml')).'"><input type="hidden" name="date_to" value="'.dol_escape_htmltag(GETPOST('date_to', 'alphanohtml')).'"><input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsTrailExportCsv')).'"></form> ';
if ($user->hasRight('beezicms', 'trail', 'verify')) {
	print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="verify"><input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsTrailVerify')).'"></form>';
}
print '</div><br><br>';

$resql = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_audittrail".$where." ORDER BY seq DESC".$db->plimit($limit, $page * $limit));
print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><th>#</th><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('BeezicmsEvent').'</th><th>'.$langs->trans('BeezicmsObject').'</th><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsOrigin').'</th><th>'.$langs->trans('BeezicmsChanges').'</th></tr>';
while ($resql && ($o = $db->fetch_object($resql))) {
	print '<tr class="oddeven"><td>'.(int) $o->seq.'</td><td class="nowrap">'.dol_print_date((int) strtotime($o->date_event_utc.' UTC'), 'dayhoursec').'</td><td>'.dol_escape_htmltag((string) $o->event_code).'</td>';
	print '<td>'.dol_escape_htmltag((string) $o->object_ref ?: (string) $o->object_type).'</td><td>'.dol_escape_htmltag((string) $o->user_login).'</td><td>'.dol_escape_htmltag((string) $o->origin).'</td><td>';
	$diff = $o->diff_json ? json_decode((string) $o->diff_json, true) : array();
	foreach ((array) $diff as $d) {
		if (is_array($d)) {
			print '<div><span class="opacitymedium">'.dol_escape_htmltag((string) ($d['field'] ?? '')).':</span> '.dol_escape_htmltag(dol_trunc((string) ($d['old'] ?? ''), 60)).' → '.dol_escape_htmltag(dol_trunc((string) ($d['new'] ?? ''), 60)).'</div>';
		}
	}
	if ($o->reason) {
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsReason').': '.dol_escape_htmltag((string) $o->reason).'</div>';
	}
	print '</td></tr>';
}
if ($total === 0) {
	print '<tr><td colspan="7" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';
$pages = (int) ceil($total / $limit);
if ($pages > 1) {
	print '<div class="center">';
	for ($p = 0; $p < min($pages, 40); $p++) {
		$q = http_build_query(array('object_type' => $objectType, 'object_id' => $objectId, 'event' => $event, 'date_from' => GETPOST('date_from', 'alphanohtml'), 'date_to' => GETPOST('date_to', 'alphanohtml'), 'page' => $p));
		print $p === $page ? '<strong>'.($p + 1).'</strong> ' : '<a href="?'.dol_escape_htmltag($q).'">'.($p + 1).'</a> ';
	}
	print '</div>';
}

beezicmsHelpToggle();
llxFooter();
$db->close();
