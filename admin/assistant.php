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
 * \file    admin/assistant.php
 * \ingroup beezicms
 * \brief   Setup of the optional AI assistant (spec 8.6): off by default; one OpenAI-compatible endpoint per company; the API key is
 *          stored encrypted and never shown again; sharing level, retention, daily limit and a log of the calls.
 */

require_once __DIR__.'/../lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/../class/beezicmsassistant.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

beezicmsLoadLangs();
if (!isModEnabled('beezicms') || (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write'))) {
	accessforbidden();
}
$action = GETPOST('action', 'aZ09');
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$err = 0;
	$endpoint = trim((string) GETPOST('endpoint', 'alphanohtml'));
	$conf->global->BEEZICMS_ASSISTANT_ALLOW_LOCAL = GETPOSTINT('allowlocal') ? '1' : '0';
	if ($endpoint !== '' && BeezicmsAssistant::endpointProblem($endpoint) !== '') {
		setEventMessages($langs->trans(BeezicmsAssistant::endpointProblem($endpoint)), null, 'errors');
		$err++;
	} else {
		$level = GETPOST('level', 'aZ09');
		$vals = array(
			'BEEZICMS_ASSISTANT_ENABLED' => GETPOSTINT('enabled') ? '1' : '0',
			'BEEZICMS_ASSISTANT_ENDPOINT' => $endpoint,
			'BEEZICMS_ASSISTANT_ALLOW_LOCAL' => GETPOSTINT('allowlocal') ? '1' : '0',
			'BEEZICMS_ASSISTANT_MODEL' => trim((string) GETPOST('model', 'alphanohtml')),
			'BEEZICMS_ASSISTANT_TEMPERATURE' => (string) max(0, min(2, (float) str_replace(',', '.', (string) GETPOST('temperature', 'alphanohtml')))),
			'BEEZICMS_ASSISTANT_MAX_TOKENS' => (string) max(64, min(8000, GETPOSTINT('maxtokens'))),
			'BEEZICMS_ASSISTANT_LEVEL' => in_array($level, BeezicmsAssistant::LEVELS, true) ? $level : 'metadata',
			'BEEZICMS_ASSISTANT_REDACT_PERSONAL' => GETPOSTINT('redact') ? '1' : '0',
			'BEEZICMS_ASSISTANT_RETENTION_DAYS' => (string) max(0, min(3650, GETPOSTINT('retention'))),
			'BEEZICMS_ASSISTANT_DAILY_LIMIT' => (string) max(0, min(100000, GETPOSTINT('limit'))),
		);
		foreach ($vals as $k => $v) {
			if (dolibarr_set_const($db, $k, $v, 'chaine', 0, '', $conf->entity) <= 0) {
				$err++;
			}
		}
		$key = (string) GETPOST('apikey', 'none');
		if (GETPOSTINT('clearkey')) {
			$err += BeezicmsAssistant::storeKey($db, '') ? 0 : 1;
		} elseif ($key !== '' && !BeezicmsAssistant::storeKey($db, $key)) {
			setEventMessages($langs->trans('BeezicmsErrorAssistantKey'), null, 'errors');
			$err++;
		}
		if (!$err) {
			setEventMessages($langs->trans('BeezicmsSaved'), null, 'mesgs');
		}
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

llxHeader('', $langs->trans('BeezicmsAiAssistant'));
print load_fiche_titre($langs->trans('BeezicmsAiAssistant'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');
print dol_get_fiche_head(beezicmsAdminPrepareHead(), 'assistant', $langs->trans('BeezicmsCompliance'), -1, 'fa-shield-alt');
print beezicmsHelp('BeezicmsHelp_ai_setup');
print '<div class="warning">'.$langs->trans('BeezicmsAiSetupWarning').'</div>';
$e = static function (string $k, string $d = ''): string {
	return dol_escape_htmltag(getDolGlobalString($k, $d));
};
print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save"><table class="border centpercent tableforfield">';
print '<tr><td class="titlefieldcreate">'.$langs->trans('BeezicmsAiEnabled').'</td><td><input type="checkbox" name="enabled" value="1"'.(getDolGlobalInt('BEEZICMS_ASSISTANT_ENABLED') ? ' checked' : '').'></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiEndpoint').'</td><td><input type="text" class="flat minwidth400" name="endpoint" value="'.$e('BEEZICMS_ASSISTANT_ENDPOINT').'" placeholder="https://host/v1/chat/completions"></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiAllowLocal').'</td><td><input type="checkbox" name="allowlocal" value="1"'.(getDolGlobalInt('BEEZICMS_ASSISTANT_ALLOW_LOCAL') ? ' checked' : '').'></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiModel').'</td><td><input type="text" class="flat minwidth200" name="model" value="'.$e('BEEZICMS_ASSISTANT_MODEL').'"></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiApiKey').'</td><td><input type="password" class="flat minwidth300" autocomplete="new-password" name="apikey" value="" placeholder="'.dol_escape_htmltag($langs->trans(getDolGlobalString('BEEZICMS_ASSISTANT_KEY') !== '' ? 'BeezicmsAiKeyStored' : 'BeezicmsAiKeyNone')).'"> <label><input type="checkbox" name="clearkey" value="1"> '.$langs->trans('BeezicmsAiKeyClear').'</label></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiTemperature').'</td><td><input type="text" class="flat width50" name="temperature" value="'.$e('BEEZICMS_ASSISTANT_TEMPERATURE', '0.2').'"></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiMaxTokens').'</td><td><input type="number" class="flat width75" name="maxtokens" value="'.(int) getDolGlobalInt('BEEZICMS_ASSISTANT_MAX_TOKENS', 1000).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiLevel').'</td><td><select name="level" class="flat">';
foreach (BeezicmsAssistant::LEVELS as $lv) {
	print '<option value="'.$lv.'"'.(BeezicmsAssistant::level() === $lv ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans('BeezicmsAiLevel_'.$lv)).'</option>';
}
print '</select></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiRedact').'</td><td><input type="checkbox" name="redact" value="1"'.(getDolGlobalInt('BEEZICMS_ASSISTANT_REDACT_PERSONAL', 1) ? ' checked' : '').'></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiRetention').'</td><td><input type="number" class="flat width75" name="retention" min="0" value="'.(int) getDolGlobalInt('BEEZICMS_ASSISTANT_RETENTION_DAYS', 90).'"></td></tr>';
print '<tr><td>'.$langs->trans('BeezicmsAiLimit').'</td><td><input type="number" class="flat width75" name="limit" min="0" value="'.(int) getDolGlobalInt('BEEZICMS_ASSISTANT_DAILY_LIMIT', 200).'"></td></tr>';
print '</table><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div></form>';
$u = (new BeezicmsAssistant($db))->usage(30);
print '<br>'.load_fiche_titre($langs->trans('BeezicmsAiUsage'), '', '');
print '<p>'.dol_escape_htmltag($langs->trans('BeezicmsAiUsageText', $u['calls'], $u['failed'], $u['prompt_tokens'] + $u['completion_tokens'])).'</p>';
print dol_get_fiche_end();
beezicmsHelpToggle();
llxFooter();
$db->close();
