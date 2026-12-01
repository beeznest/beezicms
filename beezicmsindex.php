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
 * \file    beezicmsindex.php
 * \ingroup beezicms
 * \brief   Dashboard of BeezICMS. Tiles are added with each register (spec 8.1); the catalog and trail tiles come first.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmscatalog.class.php';
require_once __DIR__.'/class/beezicmscatalogtranslator.class.php';
require_once __DIR__.'/class/beezicmsregistry.class.php';
require_once __DIR__.'/class/beezicmsissue.class.php';
require_once __DIR__.'/class/beezicmsnc.class.php';

beezicmsLoadLangs();
if (isModEnabled('beezicms') && !$user->hasRight('beezicms', 'catalog', 'read') && $user->hasRight('beezicms', 'incident', 'report')) {
	header('Location: '.dol_buildpath('/beezicms/incident_report.php', 1));
	exit;
}
beezicmsStartPage('catalog', 'read');

$catalog = new BeezicmsCatalog($db);
$translator = new BeezicmsCatalogTranslator($db);

llxHeader('', $langs->trans('BeezicmsCompliance'), '', '', 0, 0, '', '', '', 'mod-beezicms page-index');
print load_fiche_titre($langs->trans('BeezicmsCompliance'), '', 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_dashboard');

print '<div class="fichecenter"><div class="fichehalfleft">';

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th colspan="3">'.$langs->trans('BeezicmsStandards').'</th></tr>';
foreach ($catalog->listStandards() as $s) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($s->code.' '.$s->edition).'</td>';
	print '<td>'.dol_escape_htmltag(beezicmsStandardStatusLabel((int) $s->status)).'</td>';
	print '<td class="right">'.(int) $s->nb_req.'</td></tr>';
}
print '</table></div>';

print '</div><div class="fichehalfright">';

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th colspan="2">'.$langs->trans('BeezicmsCatalogHealth').'</th></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileUnverified').'</td><td class="right">'.(int) $catalog->countUnverified().'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileUnreviewedTranslations').'</td><td class="right">'.(int) $translator->countUnreviewed().'</td></tr>';

$last = null;
if ($user->hasRight('beezicms', 'trail', 'read')) {
	$resql = $db->query("SELECT date_check, valid, rows_checked, broken_seq FROM ".MAIN_DB_PREFIX."beezicms_audittrail_check WHERE entity = ".(int) $conf->entity." ORDER BY rowid DESC".$db->plimit(1));
	$last = $resql ? $db->fetch_object($resql) : null;
	print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileTrailHealth').'</td><td class="right">';
	if (!$last) {
		print $langs->trans('BeezicmsTrailNeverChecked');
	} elseif ($last->valid) {
		print '<span class="badge badge-status4">'.$langs->trans('BeezicmsTrailValid').'</span> '.dol_print_date($db->jdate($last->date_check), 'dayhour');
	} else {
		print '<span class="badge badge-status8">'.$langs->trans('BeezicmsTrailBroken', (int) $last->broken_seq).'</span>';
	}
	print '</td></tr>';
}
print '</table></div>';

if ($last && !$last->valid) {
	print '<div class="error">'.$langs->trans('BeezicmsTrailBrokenBanner', (int) $last->broken_seq).'</div>';
}

print '</div></div>';

// Registers: records in use and reviews past their date (spec 8.1, overdue reviews)
print '<div class="fichecenter"><div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('BeezicmsRegisters').'</th><th class="right">'.$langs->trans('BeezicmsActiveRecords').'</th><th class="right">'.$langs->trans('BeezicmsOverdueReviews').'</th></tr>';
foreach (BeezicmsRegistry::all() as $slug => $reg) {
	$o = BeezicmsRegistry::make($slug, $db);
	if (!$o->can($user, 'read')) {
		continue;
	}
	$activeStatuses = (string) $o->inUseStatus();
	$r = $db->query("SELECT COUNT(*) AS n".($o->reviewable ? ", SUM(CASE WHEN date_next_review < '".$db->idate(dol_now())."' THEN 1 ELSE 0 END) AS late" : ", 0 AS late")." FROM ".MAIN_DB_PREFIX.$o->table_element." WHERE entity IN (".getEntity($o->element).") AND status = ".$activeStatuses);
	$c = $r ? $db->fetch_object($r) : null;
	$late = $c ? (int) $c->late : 0;
	print '<tr class="oddeven"><td><a href="register_list.php?object='.urlencode($slug).'">'.$langs->trans($reg['title']).'</a></td><td class="right">'.($c ? (int) $c->n : 0).'</td><td class="right">'.($late > 0 ? '<span class="error">'.$late.'</span>' : '0').'</td></tr>';
}
print '</table></div>';

// Tiles of the risk chain (spec 8.1): risks awaiting acceptance, overdue actions, SoA progress per standard
print '<br><div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th colspan="2">'.$langs->trans('BeezicmsRiskTiles').'</th></tr>';
if ($user->hasRight('beezicms', 'risk', 'read')) {
	$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE entity IN (".getEntity('beezicms_risk').") AND kind = 'risk' AND status = 2");
	$c = $r ? $db->fetch_object($r) : null;
	print '<tr class="oddeven"><td><a href="register_list.php?object=risk&filter_kind=risk&status=2">'.$langs->trans('BeezicmsTileAwaitingAcceptance').'</a></td><td class="right">'.($c ? (int) $c->n : 0).'</td></tr>';
}
if ($user->hasRight('beezicms', 'improvement', 'read')) {
	$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_action WHERE entity IN (".getEntity('beezicms_action').") AND status IN (0, 1) AND date_due < '".$db->idate(dol_now())."'");
	$c = $r ? $db->fetch_object($r) : null;
	$n = $c ? (int) $c->n : 0;
	print '<tr class="oddeven"><td><a href="register_list.php?object=action">'.$langs->trans('BeezicmsTileOverdueActions').'</a></td><td class="right">'.($n > 0 ? '<span class="error">'.$n.'</span>' : '0').'</td></tr>';
}
if ($user->hasRight('beezicms', 'improvement', 'read')) {
	$bands = BeezicmsNc::ageBands($db);
	print '<tr class="oddeven"><td><a href="register_list.php?object=nc&open=1">'.$langs->trans('BeezicmsTileOpenNcs').'</a></td><td class="right">'.$langs->trans('BeezicmsTileNcBands', $bands['lt30'], $bands['mid'], $bands['gt90']).'</td></tr>';
}
if ($user->hasRight('beezicms', 'objective', 'read')) {
	$r = $db->query("SELECT COUNT(*) AS n, SUM(CASE WHEN date_next_measure < '".$db->idate(dol_now())."' THEN 1 ELSE 0 END) AS late FROM ".MAIN_DB_PREFIX."beezicms_objective WHERE entity IN (".getEntity('beezicms_objective').") AND status = 1");
	$c = $r ? $db->fetch_object($r) : null;
	print '<tr class="oddeven"><td><a href="register_list.php?object=objective&status=1">'.$langs->trans('BeezicmsTileObjectives').'</a></td><td class="right">'.$langs->trans('BeezicmsTileObjectivesText', (int) ($c->n ?? 0), (int) ($c->late ?? 0)).'</td></tr>';
}
if ($user->hasRight('beezicms', 'context', 'read') || $user->hasRight('beezicms', 'risk', 'read')) {
	require_once __DIR__.'/class/beezicmsreminder.class.php';
	$lv = array(1 => 0, 2 => 0, 3 => 0);
	foreach ((new BeezicmsReminder($db))->collect(dol_now()) as $it) {
		$lv[$it['level']]++;
	}
	print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileReminders').'</td><td class="right">'.$langs->trans('BeezicmsTileRemindersText', $lv[1], $lv[2], $lv[3]).'</td></tr>';
}
if ($user->hasRight('beezicms', 'docs', 'read')) {
	require_once __DIR__.'/class/beezicmsack.class.php';
	$toAck = count(BeezicmsAck::pendingFor($db, (int) $user->id));
	print '<tr class="oddeven"><td><a href="ack_list.php">'.$langs->trans('BeezicmsAckToDo').'</a></td><td class="right">'.($toAck > 0 ? '<span class="error">'.$toAck.'</span>' : '0').'</td></tr>';
}
if ($user->hasRight('beezicms', 'context', 'read') || $user->hasRight('beezicms', 'improvement', 'read')) {
	require_once __DIR__.'/class/beezicmsownership.class.php';
	$orphans = array_sum(BeezicmsOwnership::ownedByDisabled($db));
	print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileOwnerDisabled').'</td><td class="right">'.($orphans > 0 ? '<span class="error">'.$orphans.'</span>' : '0').'</td></tr>';
}
if (getDolGlobalInt('BEEZICMS_AI_ACTIVE') && $user->hasRight('beezicms', 'ai', 'read')) {
	require_once __DIR__.'/class/beezicmsaisystem.class.php';
	$missing = BeezicmsAiSystem::withoutAssessment($db);
	print '<tr class="oddeven"><td><a href="register_list.php?object=aisystem&status=1">'.$langs->trans('BeezicmsTileAiNoAssessment').'</a></td><td class="right">'.($missing ? '<span class="error">'.count($missing).'</span>' : '0').'</td></tr>';
}
if ($user->hasRight('beezicms', 'incident', 'read')) {
	$r = $db->query("SELECT COUNT(*) AS n, SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS fresh, SUM(CASE WHEN notification_deadline IS NOT NULL AND notification_deadline < '".$db->idate(dol_now())."' AND (notifications_done IS NULL OR notifications_done = '') THEN 1 ELSE 0 END) AS late FROM ".MAIN_DB_PREFIX."beezicms_incident WHERE entity IN (".getEntity('beezicms_incident').") AND status IN (0, 1, 2, 3)");
	$c = $r ? $db->fetch_object($r) : null;
	print '<tr class="oddeven"><td><a href="register_list.php?object=incident&open=1">'.$langs->trans('BeezicmsTileIncidents').'</a></td><td class="right">'.$langs->trans('BeezicmsTileIncidentsText', (int) ($c->n ?? 0), (int) ($c->fresh ?? 0), (int) ($c->late ?? 0)).'</td></tr>';
}
if ($user->hasRight('beezicms', 'people', 'read')) {
	require_once __DIR__.'/class/beezicmsrole.class.php';
	$gaps = 0;
	$soon = 0;
	foreach (BeezicmsRole::matrix($db, 0, getDolGlobalInt('BEEZICMS_COMPETENCE_WARN_DAYS', 60)) as $row) {
		$gaps += in_array($row['state'], array('missing', 'expired'), true) ? 1 : 0;
		$soon += $row['state'] === 'expiring' ? 1 : 0;
	}
	print '<tr class="oddeven"><td><a href="competence_matrix.php">'.$langs->trans('BeezicmsTileCompetenceGaps').'</a></td><td class="right">'.($gaps > 0 ? '<span class="error">'.$gaps.'</span>' : '0').' / '.$langs->trans('BeezicmsTileCompetenceSoon', $soon).'</td></tr>';
	$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_training WHERE entity IN (".getEntity('beezicms_training').") AND status = 1");
	$c = $r ? $db->fetch_object($r) : null;
	print '<tr class="oddeven"><td><a href="register_list.php?object=training&status=1">'.$langs->trans('BeezicmsTileTrainingsPending').'</a></td><td class="right">'.(int) ($c->n ?? 0).'</td></tr>';
}
if ($user->hasRight('beezicms', 'review', 'read')) {
	$r = $db->query("SELECT rowid, ref, date_review, status FROM ".MAIN_DB_PREFIX."beezicms_mreview WHERE entity IN (".getEntity('beezicms_mreview').") AND status IN (0, 1, 2) ORDER BY date_review LIMIT 1");
	$c = $r ? $db->fetch_object($r) : null;
	print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsTileNextReview').'</td><td class="right">'.($c ? '<a href="register_card.php?object=mreview&id='.(int) $c->rowid.'">'.dol_escape_htmltag($c->ref).' - '.dol_print_date($db->jdate($c->date_review), 'day').'</a>' : $langs->trans('BeezicmsNone')).'</td></tr>';
}
if ($user->hasRight('beezicms', 'soa', 'read')) {
	$r = $db->query("SELECT s.rowid, s.ref, s.status, st.code, st.edition FROM ".MAIN_DB_PREFIX."beezicms_soa s INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard st ON st.rowid = s.fk_standard WHERE s.entity IN (".getEntity('beezicms_soa').") AND s.status IN (0, 1, 2) AND s.rowid = (SELECT MAX(s2.rowid) FROM ".MAIN_DB_PREFIX."beezicms_soa s2 WHERE s2.fk_standard = s.fk_standard AND s2.status IN (0, 1, 2) AND s2.entity = s.entity) ORDER BY st.code");
	$socs = array();
	while ($r && ($c = $db->fetch_object($r))) {
		$socs[] = $c;
	}
	foreach ($socs as $c) {
		$q = $db->query("SELECT SUM(CASE WHEN applicable IS NULL THEN 1 ELSE 0 END) AS undecided, SUM(CASE WHEN implementation_status = 'implemented' THEN 1 ELSE 0 END) AS done, COUNT(*) AS total FROM ".MAIN_DB_PREFIX."beezicms_soaline WHERE fk_soa = ".(int) $c->rowid);
		$d = $q ? $db->fetch_object($q) : null;
		print '<tr class="oddeven"><td><a href="register_card.php?object=soa&id='.(int) $c->rowid.'">'.dol_escape_htmltag($c->ref.' '.$c->code.' '.$c->edition).'</a></td><td class="right">'.$langs->trans('BeezicmsTileSoaProgress', (int) ($d->done ?? 0), (int) ($d->total ?? 0), (int) ($d->undecided ?? 0)).'</td></tr>';
	}
}
print '</table></div>';
$iso27001Active = false;
$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND status = 1 AND code IN ('ISO27001', 'ISO9001')");
if ($r && ($c = $db->fetch_object($r))) {
	$iso27001Active = (int) $c->n > 0;
}
if ($iso27001Active && !BeezicmsIssue::climateAnswered($db)) {
	print '<div class="warning">'.$langs->trans('BeezicmsClimateWarning').' <a href="register_card.php?object=issue&action=create">'.$langs->trans('BeezicmsNew').'</a></div>';
}
print '</div>';

beezicmsHelpToggle();
llxFooter();
$db->close();
