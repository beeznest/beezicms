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
 * \file    admin/setup.php
 * \ingroup beezicms
 * \brief   Setup page of BeezICMS (spec 9.7). Allowed to Dolibarr administrators and users with the right setup->write.
 */

require_once dirname(__DIR__).'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once dirname(__DIR__).'/class/beezicmscatalogtranslator.class.php';

beezicmsLoadLangs();
if (!isModEnabled('beezicms') || (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write'))) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');

/** Settings editable here: name => [type, default, min, max]. Booleans are stored as 1 or 0, never deleted. */
$settings = array(
	'BEEZICMS_APPROVAL_SEPARATION' => array('select', '1', array('0', '1', '2')),
	'BEEZICMS_REMINDER_LEAD_DAYS' => array('int', '14', 0, 365),
	'BEEZICMS_ESCALATION_DAYS' => array('int', '14', 0, 365),
	'BEEZICMS_MANAGER_USER_ID' => array('int', '0', 0, 999999),
	'BEEZICMS_TOP_MANAGEMENT_GROUP_ID' => array('int', '0', 0, 999999),
	'BEEZICMS_COMPETENCE_WARN_DAYS' => array('int', '60', 0, 365),
	'BEEZICMS_EXPORT_SYNC_MAX_FILES' => array('int', '200', 1, 100000),
	'BEEZICMS_EXPORT_OFFICIAL_TEXT' => array('bool', '0'),
	'BEEZICMS_TICKET_CATEGORY' => array('text', ''),
	'BEEZICMS_DEFAULT_REVIEW_MONTHS' => array('int', '12', 1, 120),
	'BEEZICMS_MEASUREMENT_EDIT_DAYS' => array('int', '7', 0, 365),
	'BEEZICMS_MAX_FILE_MB' => array('int', '20', 1, 200),
	'BEEZICMS_REMINDER_EMAIL' => array('bool', '0'),
	'BEEZICMS_TRAIL_HMAC' => array('bool', '1'),
	'BEEZICMS_AI_TRANSLATE' => array('bool', '0'),
	'BEEZICMS_AI_TIMEOUT' => array('int', '120', 30, 600),
);

if ($action === 'save') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$error = 0;
	foreach ($settings as $name => $def) {
		if ($def[0] === 'bool') {
			$value = GETPOSTINT($name) ? '1' : '0';
		} elseif ($def[0] === 'text') {
			$value = trim((string) GETPOST($name, 'alphanohtml'));
		} elseif ($def[0] === 'select') {
			$value = GETPOST($name, 'alphanohtml');
			if (!in_array($value, $def[2], true)) {
				$value = $def[1];
			}
		} else {
			$value = (string) max($def[2], min($def[3], GETPOSTINT($name)));
		}
		if (dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity) <= 0) {
			$error++;
		}
	}
	setEventMessages($langs->trans($error ? 'BeezicmsErrorDatabase' : 'BeezicmsSaved'), null, $error ? 'errors' : 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('BeezicmsSettings'));
print load_fiche_titre($langs->trans('BeezicmsSettings'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');
print beezicmsHelp('BeezicmsHelp_setup');
print dol_get_fiche_head(beezicmsAdminPrepareHead(), 'settings', $langs->trans('BeezicmsCompliance'), -1, 'fa-shield-alt');

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Parameter').'</th><th>'.$langs->trans('Value').'</th><th>'.$langs->trans('Description').'</th></tr>';
foreach ($settings as $name => $def) {
	$current = getDolGlobalString($name, $def[1]);
	print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsSetting_'.$name).'<br><span class="opacitymedium small">'.dol_escape_htmltag($name).'</span></td><td>';
	if ($def[0] === 'bool') {
		print '<input type="checkbox" name="'.$name.'" value="1"'.($current === '1' ? ' checked' : '').'>';
	} elseif ($def[0] === 'text') {
		print '<input type="text" class="flat minwidth150" name="'.$name.'" value="'.dol_escape_htmltag($current).'">';
	} elseif ($def[0] === 'select') {
		print '<select name="'.$name.'" class="flat">';
		foreach ($def[2] as $v) {
			print '<option value="'.$v.'"'.($current === $v ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans('BeezicmsApprovalSeparation'.$v)).'</option>';
		}
		print '</select>';
	} else {
		print '<input type="number" class="flat width75" name="'.$name.'" min="'.$def[2].'" max="'.$def[3].'" value="'.(int) $current.'">';
		if ($name === 'BEEZICMS_TOP_MANAGEMENT_GROUP_ID' && (int) $current > 0) {
			$rg = $db->query("SELECT g.nom, (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."usergroup_user u WHERE u.fk_usergroup = g.rowid) AS n FROM ".MAIN_DB_PREFIX."usergroup g WHERE g.rowid = ".(int) $current);
			$og = $rg ? $db->fetch_object($rg) : null;
			print $og && (int) $og->n > 0 ? '<br><span class="opacitymedium small">'.dol_escape_htmltag($langs->trans('BeezicmsTopManagementGroupInfo', (string) $og->nom, (int) $og->n)).'</span>' : '<br><span class="warning small">'.dol_escape_htmltag($langs->trans('BeezicmsTopManagementGroupMissing')).'</span>';
		}
	}
	print '</td><td class="small">'.$langs->trans('BeezicmsSettingHelp_'.$name).'</td></tr>';
}
print '</table></div><br><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div></form>';

// Information: version, catalog versions, cron state, last chain check
print '<br>'.load_fiche_titre($langs->trans('BeezicmsInformation'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
dol_include_once('/beezicms/core/modules/modBeezicms.class.php');
print '<tr class="oddeven"><td>'.$langs->trans('Version').'</td><td>'.dol_escape_htmltag((new modBeezicms($db))->version).'</td></tr>';
$resql = $db->query("SELECT code, edition, catalog_version FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 ORDER BY code, edition");
$versions = array();
while ($resql && ($o = $db->fetch_object($resql))) {
	$versions[] = dol_escape_htmltag($o->code.' '.$o->edition.' ('.$o->catalog_version.')');
}
print '<tr class="oddeven"><td>'.$langs->trans('BeezicmsCatalogVersion').'</td><td>'.($versions ? implode('<br>', $versions) : $langs->trans('BeezicmsCatalogEmpty')).'</td></tr>';
$resql = $db->query("SELECT label, datelastrun, datelastresult, lastresult FROM ".MAIN_DB_PREFIX."cronjob WHERE classesname LIKE '%beezicms%' OR objectname LIKE 'Beezicms%'");
while ($resql && ($o = $db->fetch_object($resql))) {
	$ran = $o->datelastrun ? $db->jdate($o->datelastrun) : 0;
	$old = !$ran || $ran < dol_now() - 2 * 86400;
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($langs->trans($o->label)).'</td><td>'.($ran ? dol_print_date($ran, 'dayhour') : $langs->trans('BeezicmsNever')).($old ? ' <span class="badge badge-status8">'.$langs->trans('BeezicmsCronOld').'</span>' : '').'</td></tr>';
}
print '</table></div>';

print '<br><div class="opacitymedium">'.$langs->trans('BeezicmsTranslationDisclosure').'</div>';
print '<div class="opacitymedium">'.$langs->trans('BeezicmsTrailLimit').'</div>';

print dol_get_fiche_end();
beezicmsHelpToggle();
llxFooter();
$db->close();
