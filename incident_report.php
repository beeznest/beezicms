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
 * \file    incident_report.php
 * \ingroup beezicms
 * \brief   Short form to report an incident or an event (spec 6.15, IN1). It needs only the right "report an incident", granted
 *          to every internal user by default: no other BeezICMS right is required.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsincident.class.php';

beezicmsStartPage('incident', 'report');
$obj = new BeezicmsIncident($db);
$sent = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('action', 'aZ09') === 'report') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$obj->title = trim((string) GETPOST('title', 'alphanohtml'));
	$obj->category = (string) GETPOST('category', 'aZ09');
	$obj->description = trim((string) GETPOST('description', 'nohtml'));
	$obj->date_detected = beezicmsReadField('date_detected', $obj->fields['date_detected']);
	$id = $obj->create($user);
	if ($id > 0) {
		setEventMessages($langs->trans('BeezicmsIncidentReported', $obj->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?done=1');
		exit;
	}
	setEventMessages(beezicmsErrorText($obj->error), null, 'errors');
}

llxHeader('', $langs->trans('BeezicmsIncidentReport'), '', '', 0, 0, '', '', '', 'mod-beezicms page-incident-report');
print load_fiche_titre($langs->trans('BeezicmsIncidentReport'), '', 'fa-bolt');
print beezicmsHelp('BeezicmsHelp_incident_report');
$form = new Form($db);
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="report">';
print '<table class="border centpercent tableforfield">';
foreach (array('title', 'category', 'date_detected', 'description') as $f) {
	$fd = $obj->fields[$f];
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans($fd['label']).'</td><td>'.beezicmsFieldInput($db, $form, $f, $fd, $f === 'date_detected' ? ($obj->$f ?: dol_now()) : ($obj->$f ?? '')).'</td></tr>';
}
print '</table><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('BeezicmsIncidentSend')).'"></div></form>';
beezicmsHelpToggle();
llxFooter();
$db->close();
