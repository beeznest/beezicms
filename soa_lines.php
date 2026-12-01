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
 * \file    soa_lines.php
 * \ingroup beezicms
 * \brief   Lines of a Statement of Applicability (spec 6.6): one editable table of every control, grouped by theme, with filters and a
 *          progress bar. One form saves all lines; only changed lines are written, one trail row each. Read only once approved.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once __DIR__.'/class/beezicmsregistry.class.php';

beezicmsStartPage('soa', 'read');
$id = GETPOSTINT('id');
$soa = BeezicmsRegistry::make('soa', $db);
if ($id <= 0 || $soa->fetch($id) <= 0) {
	accessforbidden('Not found');
}
$filter = GETPOST('filter', 'aZ09');
$filter = in_array($filter, array('undecided', 'notimplemented', 'noevidence'), true) ? $filter : '';
$self = dol_buildpath('/beezicms/soa_lines.php', 1);
$cardUrl = dol_buildpath('/beezicms/register_card.php', 1).'?object=soa&id='.$id;
$editable = $soa->can($user, 'write') && !$soa->isFrozen() && (int) $soa->status !== 9;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('action', 'aZ09') === 'savelines') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$data = array();
	foreach ((array) GETPOST('ids', 'array:int') as $lid) {
		$lid = (int) $lid;
		$tv = ((array) GETPOST('target', 'array:alphanohtml'))[$lid] ?? '';
		$target = (string) $tv;
		$ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $target) ? (int) strtotime($target.' 12:00:00') : null;
		$data[$lid] = array(
			'applicable' => (string) (((array) GETPOST('applicable', 'array:alphanohtml'))[$lid] ?? ''),
			'reasons' => (array) (((array) GETPOST('reasons', 'array:alphanohtml'))[$lid] ?? array()),
			'justification' => (string) (((array) GETPOST('justification', 'array:nohtml'))[$lid] ?? ''),
			'status' => (string) (((array) GETPOST('impl', 'array:alphanohtml'))[$lid] ?? ''),
			'note' => (string) (((array) GETPOST('note', 'array:nohtml'))[$lid] ?? ''),
			'target' => $ts ?: null,
		);
	}
	$n = $soa->saveLines($user, $data);
	if ($n >= 0) {
		setEventMessages($langs->trans('BeezicmsSoaLinesSaved', $n), null, 'mesgs');
	} else {
		setEventMessages(beezicmsErrorText($soa->error), null, 'errors');
	}
	header('Location: '.$self.'?id='.$id.($filter ? '&filter='.$filter : ''));
	exit;
}

llxHeader('', $soa->title(), '', '', 0, 0, '', '', '', 'mod-beezicms page-soa-lines');
print load_fiche_titre($langs->trans('BeezicmsSoaLines').' - '.dol_escape_htmltag($soa->ref).' '.beezicmsFieldValue($db, array('input' => 'standard'), $soa->fk_standard), '<a class="butAction" href="'.dol_escape_htmltag($cardUrl).'">'.$langs->trans('BeezicmsBackToCard').'</a>', $soa->picto);
print beezicmsHelp('BeezicmsHelp_soalines');
print '<div class="opacitymedium">'.$langs->trans('BeezicmsParaphraseNotice').'</div><br>';

$pg = $soa->progress();
$decided = $pg['total'] - $pg['undecided'];
$pct = $pg['total'] > 0 ? (int) round(100 * $decided / $pg['total']) : 0;
print '<div class="info">'.$langs->trans('BeezicmsSoaProgressText', $pg['total'], $pg['undecided'], $pg['no_evidence']).'<div style="background:#ddd;height:8px;margin-top:4px"><div style="background:#4a7;height:8px;width:'.$pct.'%"></div></div></div><br>';
foreach (array('' => 'BeezicmsFilterAll', 'undecided' => 'BeezicmsFilterUndecided', 'notimplemented' => 'BeezicmsFilterNotImplemented', 'noevidence' => 'BeezicmsFilterNoEvidence') as $f => $label) {
	print ($f === $filter ? '<strong>' : '<a href="'.dol_escape_htmltag($self.'?id='.$id.($f ? '&filter='.$f : '')).'">').$langs->trans($label).($f === $filter ? '</strong>' : '</a>').' &nbsp; ';
}
print '<br><br>';

$lines = $soa->getLines($filter);
$groups = array();
$r = $db->query("SELECT req_key, title, rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE kind = 'control_group' AND entity = 0 AND fk_standard = ".(int) $soa->fk_standard);
while ($r && ($o = $db->fetch_object($r))) {
	$groups[(string) $o->req_key] = beezicmsRequirementTitle($db, (int) $o->rowid, (string) $o->title, (string) $langs->defaultlang);
}
$dis = $editable ? '' : ' disabled';
print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savelines"><input type="hidden" name="id" value="'.$id.'">';
print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsKey').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsApplicable').'</th><th>'.$langs->trans('BeezicmsReasons').'</th><th>'.$langs->trans('BeezicmsJustification').'</th><th>'.$langs->trans('BeezicmsImplementation').'</th><th>'.$langs->trans('Note').'</th><th>'.$langs->trans('BeezicmsField_target_date').'</th><th>'.$langs->trans('BeezicmsRisks').'</th><th class="right">'.$langs->trans('BeezicmsEvidence').'</th></tr>';
$lastGroup = '';
foreach ($lines as $l) {
	if ((string) $l->group_key !== $lastGroup) {
		$lastGroup = (string) $l->group_key;
		print '<tr class="liste_titre"><td colspan="10">'.dol_escape_htmltag($lastGroup.' '.($groups[$lastGroup] ?? '')).'</td></tr>';
	}
	$lid = (int) $l->rowid;
	$reasons = $l->inclusion_reasons ? explode(',', (string) $l->inclusion_reasons) : array();
	print '<tr class="oddeven"><td class="nowrap">'.dol_escape_htmltag((string) $l->req_key).'<input type="hidden" name="ids[]" value="'.$lid.'"></td>';
	print '<td>'.dol_escape_htmltag(beezicmsRequirementTitle($db, (int) $l->fk_requirement, (string) $l->title, (string) $langs->defaultlang)).'</td>';
	print '<td><select class="flat" name="applicable['.$lid.']"'.$dis.'><option value="">&nbsp;</option><option value="1"'.($l->applicable !== null && (int) $l->applicable === 1 ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="0"'.($l->applicable !== null && (int) $l->applicable === 0 ? ' selected' : '').'>'.$langs->trans('No').'</option></select></td>';
	print '<td class="small">';
	foreach (BeezicmsSoa::REASONS as $rs) {
		print '<label class="nowrap"><input type="checkbox" name="reasons['.$lid.'][]" value="'.$rs.'"'.(in_array($rs, $reasons, true) ? ' checked' : '').$dis.'> '.$langs->trans('BeezicmsReason_'.$rs).'</label> ';
	}
	print '</td><td><input type="text" class="flat minwidth150" maxlength="2000" name="justification['.$lid.']" value="'.dol_escape_htmltag((string) $l->justification).'"'.$dis.'></td>';
	print '<td><select class="flat" name="impl['.$lid.']"'.$dis.'>';
	foreach (BeezicmsSoa::IMPL as $st) {
		print '<option value="'.$st.'"'.((string) $l->implementation_status === $st ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans('BeezicmsImpl_'.$st)).'</option>';
	}
	print '</select></td><td><input type="text" class="flat minwidth150" name="note['.$lid.']" value="'.dol_escape_htmltag((string) $l->implementation_note).'"'.$dis.'></td>';
	print '<td><input type="date" class="flat" name="target['.$lid.']" value="'.($l->target_date ? dol_print_date($db->jdate($l->target_date), '%Y-%m-%d') : '').'"'.$dis.'></td>';
	print '<td class="small">'.dol_escape_htmltag((string) $l->risk_refs).'</td><td class="right">'.(int) $l->evidence.'</td></tr>';
}
if (!$lines) {
	print '<tr><td colspan="10" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}
print '</table></div>';
if ($editable) {
	print '<br><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div>';
}
print '</form>';

beezicmsHelpToggle();
llxFooter();
$db->close();
