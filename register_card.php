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
 * \file    register_card.php
 * \ingroup beezicms
 * \brief   Generic card of a register (parameter object, see BeezicmsRegistry): create, edit, workflow, standards, evidence links
 *          and history. Every action is a POST with a token and goes through the methods of BeezicmsCommonObject, which check
 *          the rights and write the audit trail.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsassistant.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once __DIR__.'/class/beezicmsregistry.class.php';
require_once __DIR__.'/class/beezicmsfiles.class.php';

$slug = GETPOST('object', 'aZ09');
$obj = BeezicmsRegistry::make($slug, $db);
if ($obj === null) {
	accessforbidden();
}
beezicmsStartPage($obj->family, 'read');
$def = BeezicmsRegistry::all()[$slug];
$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$tab = GETPOST('tab', 'aZ09');
$tab = in_array($tab, array('evidence', 'history', 'files', 'links'), true) ? $tab : 'card';
$form = new Form($db);
$self = dol_buildpath('/beezicms/register_card.php', 1);
$listUrl = dol_buildpath('/beezicms/register_list.php', 1).'?object='.urlencode($slug);

if ($id > 0 && $obj->fetch($id) <= 0) {
	accessforbidden('Not found');
}
$fieldsEditable = beezicmsEditableFields($obj);

/**
 * Copies the posted fields into the object.
 *
 * @param  BeezicmsCommonObject             $o      Object
 * @param  array<string,array<string,mixed>> $fields Editable fields
 * @return void
 */
function beezicmsAssignPosted(BeezicmsCommonObject $o, array $fields): void
{
	foreach ($fields as $name => $fd) {
		$o->$name = beezicmsReadField($name, $fd);
	}
}

/**
 * Redirect after an action, with the message.
 *
 * @param  string $url    Address
 * @param  bool   $ok     Success
 * @param  string $message Language key of the message (success) or error key
 * @return void
 */
function beezicmsDone(string $url, bool $ok, string $message): void
{
	global $langs;
	setEventMessages($ok ? $langs->trans($message) : beezicmsErrorText($message), null, $ok ? 'mesgs' : 'errors');
	header('Location: '.$url);
	exit;
}

$aiSuggest = null;
$aiAnswer = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
	if (!checkToken()) {
		accessforbidden('Bad token');
	}
	$cardUrl = $self.'?object='.urlencode($slug).'&id='.(int) $obj->id;
	switch ($action) {
		case 'add':
			beezicmsAssignPosted($obj, $fieldsEditable);
			$newId = $obj->create($user);
			if ($newId > 0) {
				BeezicmsAssistant::recordAccepted($db, $user, $obj, (string) GETPOST('ai_token', 'alphanohtml'), array_map(static function ($n) use ($obj) {
					return $obj->$n ?? null;
				}, array_combine(array_keys($fieldsEditable), array_keys($fieldsEditable))));
				beezicmsDone($self.'?object='.urlencode($slug).'&id='.$newId, true, 'BeezicmsSaved');
			}
			$action = 'create';
			setEventMessages(beezicmsErrorText($obj->error), null, 'errors');
			break;
		case 'update':
			beezicmsAssignPosted($obj, $fieldsEditable);
			$res = $obj->update($user);
			if ($res >= 0) {
				BeezicmsAssistant::recordAccepted($db, $user, $obj, (string) GETPOST('ai_token', 'alphanohtml'), array_map(static function ($n) use ($obj) {
					return $obj->$n ?? null;
				}, array_combine(array_keys($fieldsEditable), array_keys($fieldsEditable))));
				beezicmsDone($cardUrl, true, 'BeezicmsSaved');
			}
			$action = 'edit';
			setEventMessages(beezicmsErrorText($obj->error), null, 'errors');
			break;
		case 'submit':
			beezicmsDone($cardUrl, $obj->submit($user) > 0, $obj->error ?: 'BeezicmsSubmitted');
			break;
		case 'approve':
			beezicmsDone($cardUrl, $obj->approve($user, GETPOST('comment', 'nohtml'), GETPOST('justification', 'nohtml')) > 0, $obj->error ?: 'BeezicmsApproved');
			break;
		case 'withdraw':
			beezicmsDone($cardUrl, $obj->withdraw($user, GETPOST('reason', 'nohtml')) > 0, $obj->error ?: 'BeezicmsWithdrawn');
			break;
		case 'reactivate':
			beezicmsDone($cardUrl, $obj->reactivate($user, GETPOST('reason', 'nohtml')) > 0, $obj->error ?: 'BeezicmsSaved');
			break;
		case 'newversion':
			$new = $obj->newVersion($user);
			beezicmsDone($new > 0 ? $self.'?object='.urlencode($slug).'&id='.$new : $cardUrl, $new > 0, $obj->error ?: 'BeezicmsNewVersionCreated');
			break;
		case 'markreviewed':
			beezicmsDone($cardUrl, $obj->markReviewed($user, GETPOST('comment', 'nohtml')) > 0, $obj->error ?: 'BeezicmsReviewRecorded');
			break;
		case 'delete':
			$res = $obj->delete($user, GETPOST('reason', 'nohtml'));
			beezicmsDone($res > 0 ? $listUrl : $cardUrl, $res > 0, $obj->error ?: 'BeezicmsDeleted');
			break;
		case 'settags':
			$res = $obj->setStandards($user, array_map('intval', (array) GETPOST('standards', 'array:int')), GETPOST('reason', 'nohtml'));
			beezicmsDone($cardUrl.'&tab=evidence', $res >= 0, $obj->error ?: 'BeezicmsSaved');
			break;
		case 'addlink':
		case 'excludelink':
			$req = GETPOSTINT('req');
			if ($action === 'addlink') {
				$std = GETPOSTINT('standard');
				$key = trim((string) GETPOST('req_key', 'nohtml'));
				$r = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE entity = 0 AND fk_standard = ".$std." AND req_key = '".$db->escape($key)."'");
				$o = $r ? $db->fetch_object($r) : null;
				$req = $o ? (int) $o->rowid : 0;
			}
			$res = $obj->addEvidenceLink($user, $req, $action === 'addlink' ? 'manual' : 'excluded', GETPOST('comment', 'nohtml'));
			beezicmsDone($cardUrl.'&tab=evidence', $res > 0, $obj->error ?: 'BeezicmsSaved');
			break;
		case 'addversion':
			if ($slug === 'doc') {
				$new = $obj->addVersion($user, (string) GETPOST('version_label', 'nohtml'), (string) GETPOST('change_summary', 'nohtml'));
				beezicmsDone($new > 0 ? $self.'?object=docversion&id='.$new : $cardUrl, $new > 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'upload':
			if ($obj->hasFiles) {
				$files = new BeezicmsFiles($db);
				$f = $_FILES['userfile'] ?? array();
				if (empty($f['tmp_name']) || (int) ($f['error'] ?? 4) !== 0 || !is_uploaded_file((string) $f['tmp_name'])) {
					beezicmsDone($cardUrl.'&tab=files', false, 'BeezicmsErrorFileWrite');
				}
				beezicmsDone($cardUrl.'&tab=files', $files->add($obj, $user, (string) $f['tmp_name'], (string) $f['name']) > 0, $files->error ?: 'BeezicmsFileAdded');
			}
			break;
		case 'delfile':
			if ($obj->hasFiles) {
				$files = new BeezicmsFiles($db);
				beezicmsDone($cardUrl.'&tab=files', $files->remove($obj, $user, (string) GETPOST('filename', 'alphanohtml'), (string) GETPOST('reason', 'nohtml')) > 0, $files->error ?: 'BeezicmsFileRemoved');
			}
			break;
		case 'wf':
			$wfName = GETPOST('wf', 'aZ09');
			$args = array();
			foreach ($obj->workflowActions($user) as $wa) {
				if ($wa['action'] !== $wfName) {
					continue;
				}
				foreach ($wa['fields'] as $wf) {
					$n = $wf[0];
					if ($wf[1] === 'date') {
						$m = GETPOSTINT($n.'month');
						$d = GETPOSTINT($n.'day');
						$y = GETPOSTINT($n.'year');
						$args[$n] = ($m > 0 && $d > 0 && $y > 0) ? dol_mktime(12, 0, 0, $m, $d, $y) : 0;
					} elseif ($wf[1] === 'check') {
						$args[$n] = GETPOSTINT($n);
					} elseif ($wf[1] === 'select') {
						$args[$n] = (string) GETPOST($n, 'aZ09');
					} else {
						$args[$n] = (string) GETPOST($n, 'nohtml');
					}
				}
			}
			$res = $obj->runWorkflow($wfName, $user, $args);
			beezicmsDone($cardUrl, $res >= 0, $obj->error ?: 'BeezicmsSaved');
			break;
		case 'setassets':
			if ($slug === 'risk') {
				beezicmsDone($cardUrl.'&tab=links', $obj->setAssets($user, array_map('intval', (array) GETPOST('assets', 'array:int'))) >= 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'addcontrol':
			if ($slug === 'risk') {
				$r = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE entity = 0 AND fk_standard = ".GETPOSTINT('standard')." AND req_key = '".$db->escape(trim((string) GETPOST('req_key', 'nohtml')))."'");
				$o = $r ? $db->fetch_object($r) : null;
				beezicmsDone($cardUrl.'&tab=links', $obj->addControl($user, $o ? (int) $o->rowid : 0, (string) GETPOST('role', 'aZ09')) > 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'removecontrol':
			if ($slug === 'risk') {
				beezicmsDone($cardUrl.'&tab=links', $obj->removeControl($user, GETPOSTINT('link')) > 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'ownerapprove':
			if ($slug === 'rtp') {
				beezicmsDone($cardUrl, $obj->ownerApprove($user, (string) GETPOST('comment', 'nohtml')) >= 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'refreshrisks':
			if ($slug === 'soa') {
				$n = $obj->refreshFromRisks($user);
				beezicmsDone($cardUrl, $n >= 0, $obj->error ?: 'BeezicmsSoaProposed');
			}
			break;
		case 'exportcsv':
			if ($slug === 'soa' && $obj->can($user, 'read')) {
				header('Content-Type: text/csv; charset=utf-8');
				header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName((string) $obj->ref).'.csv"');
				print $obj->toCsv((string) $langs->defaultlang);
				exit;
			}
			break;
		case 'addmeasurement':
			if ($slug === 'objective') {
				$m = GETPOSTINT('mdateday') > 0 ? dol_mktime(12, 0, 0, GETPOSTINT('mdatemonth'), GETPOSTINT('mdateday'), GETPOSTINT('mdateyear')) : dol_now();
				beezicmsDone($cardUrl, $obj->addMeasurement($user, (int) $m, (string) GETPOST('mvalue', 'alphanohtml'), (string) GETPOST('mcomment', 'nohtml')) > 0, $obj->error ?: 'BeezicmsMeasurementAdded');
			}
			break;
		case 'addfinding':
			if ($slug === 'audit') {
				$r = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE entity = 0 AND fk_standard = ".GETPOSTINT('fstandard')." AND req_key = '".$db->escape(trim((string) GETPOST('freq', 'nohtml')))."'");
				$o = $r ? $db->fetch_object($r) : null;
				beezicmsDone($cardUrl, $obj->addFinding($user, (string) GETPOST('ftype', 'aZ09'), (string) GETPOST('fstatement', 'nohtml'), (string) GETPOST('fevidence', 'nohtml'), $o ? (int) $o->rowid : 0) > 0, $obj->error ?: 'BeezicmsFindingAdded');
			}
			break;
		case 'addcorrective':
			if ($slug === 'nc') {
				$d = GETPOSTINT('cdateday') > 0 ? dol_mktime(12, 0, 0, GETPOSTINT('cdatemonth'), GETPOSTINT('cdateday'), GETPOSTINT('cdateyear')) : 0;
				beezicmsDone($cardUrl, $obj->addCorrectiveAction($user, (string) GETPOST('clabel', 'nohtml'), GETPOSTINT('cowner'), (int) $d) > 0, $obj->error ?: 'BeezicmsActionAdded');
			}
			break;
		case 'savediscussion':
			if ($slug === 'mreview') {
				beezicmsDone($cardUrl, $obj->saveDiscussion($user, GETPOSTINT('input'), (string) GETPOST('discussion', 'nohtml')) >= 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'addoutput':
			if ($slug === 'mreview') {
				$d = GETPOSTINT('odateday') > 0 ? dol_mktime(12, 0, 0, GETPOSTINT('odatemonth'), GETPOSTINT('odateday'), GETPOSTINT('odateyear')) : 0;
				beezicmsDone($cardUrl, $obj->addOutput($user, (string) GETPOST('otype', 'aZ09'), (string) GETPOST('odescription', 'nohtml'), GETPOSTINT('oowner'), (int) $d) > 0, $obj->error ?: 'BeezicmsOutputAdded');
			}
			break;
		case 'buildpdf':
			if (in_array($slug, array('soa', 'audit', 'mreview', 'aiia'), true)) {
				if (!$obj->can($user, 'read')) {
					accessforbidden();
				}
				require_once __DIR__.'/class/beezicmspdf.class.php';
				$fmt = GETPOST('format', 'aZ09') === 'odt' ? 'odt' : 'pdf';
				$bytes = BeezicmsPdf::generate($db, $user, $slug, $obj, $fmt);
				if ($bytes === null) {
					beezicmsDone($cardUrl, false, (string) $GLOBALS['beezicmsPdfError']);
				}
				$files = new BeezicmsFiles($db);
				beezicmsDone($cardUrl.'&tab=files', $files->addGenerated($obj, $user, $bytes, dol_sanitizeFileName((string) $obj->ref).'_'.BeezicmsPdf::models()[$slug].'_'.dol_print_date(dol_now(), '%Y%m%d-%H%M%S').'.'.$fmt) > 0, $files->error ?: 'BeezicmsPdfGenerated');
			}
			break;
		case 'ackrecord':
			if ($slug === 'doc') {
				require_once __DIR__.'/class/beezicmsack.class.php';
				$ack = $obj->can($user, 'write') ? BeezicmsAck::acknowledge($db, $user, (int) $obj->current_version_id, GETPOSTINT('ackuser'), (string) GETPOST('ackcomment', 'nohtml')) : null;
				beezicmsDone($cardUrl, $ack !== null, $ack ? 'BeezicmsAckDone' : ($obj->can($user, 'write') ? (string) $GLOBALS['beezicmsAckError'] : 'BeezicmsErrorRights'));
			}
			break;
		case 'aiclient':
			if ($slug === 'aisystem') {
				beezicmsDone($cardUrl, $obj->setClient($user, GETPOSTINT('target_soc'), GETPOSTINT('add') === 1) >= 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'checkgenerate':
			if ($slug === 'audit') {
				$mode = GETPOST('mode', 'aZ09');
				$n = $obj->generateChecklist($user, $mode, array('standard' => $mode === 'sample' ? GETPOSTINT('standard') : GETPOST('standard', 'alphanohtml'), 'key' => GETPOST('key', 'alphanohtml'), 'soa' => GETPOSTINT('soa'), 'count' => GETPOSTINT('count'), 'seed' => GETPOST('seed', 'alphanohtml')));
				if ($n >= 0) {
					setEventMessages($langs->trans('BeezicmsChecklistGenerated', $n), null, 'mesgs');
					header('Location: '.$cardUrl);
					exit;
				}
				beezicmsDone($cardUrl, false, $obj->error ?: 'BeezicmsErrorDatabase');
			}
			break;
		case 'checkadd':
			if ($slug === 'audit') {
				beezicmsDone($cardUrl, $obj->addCheck($user, (string) GETPOST('question', 'nohtml')) > 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'checksave':
			if ($slug === 'audit') {
				$items = array();
				foreach (array_keys(GETPOST('result', 'array:aZ09') ?: array()) as $cid) {
					$res = GETPOST('result', 'array:aZ09');
					$ev = GETPOST('evidence', 'array:nohtml');
					$items[(int) $cid] = array('result' => (string) ($res[$cid] ?? ''), 'evidence' => (string) (is_array($ev) ? ($ev[$cid] ?? '') : ''));
				}
				$n = $obj->saveChecklist($user, $items);
				beezicmsDone($cardUrl, $n >= 0, $obj->error ?: 'BeezicmsChecklistSaved');
			}
			break;
		case 'checkfinding':
			if ($slug === 'audit') {
				beezicmsDone($cardUrl, $obj->raiseFindingFromCheck($user, GETPOSTINT('check'), (string) GETPOST('statement', 'nohtml')) > 0, $obj->error ?: 'BeezicmsFindingAdded');
			}
			break;
		case 'checktemplate':
			if ($slug === 'audit') {
				if (GETPOST('tpl_do', 'aZ09') === 'apply') {
					$n = $obj->applyTemplate($user, GETPOSTINT('tpl'));
					beezicmsDone($cardUrl, $n >= 0, $obj->error ?: 'BeezicmsChecklistSaved');
				}
				beezicmsDone($cardUrl, $obj->saveTemplate($user, (string) GETPOST('tpl_label', 'nohtml')) > 0, $obj->error ?: 'BeezicmsTemplateSaved');
			}
			break;
		case 'proposechange':
			if (in_array($slug, array('nc', 'mreview'), true)) {
				require_once __DIR__.'/class/beezicmschange.class.php';
				$ch = $user->hasRight('beezicms', 'improvement', 'write') ? BeezicmsChange::createFrom($db, $user, $slug, (int) $obj->id, (string) GETPOST('chlabel', 'nohtml')) : null;
				if ($ch) {
					setEventMessages($langs->trans('BeezicmsChangeProposed', $ch->ref), null, 'mesgs');
					header('Location: '.$self.'?object=change&id='.(int) $ch->id);
					exit;
				}
				beezicmsDone($cardUrl, false, $user->hasRight('beezicms', 'improvement', 'write') ? 'BeezicmsErrorNotFound' : 'BeezicmsErrorRights');
			}
			break;
		case 'addchangeaction':
			if ($slug === 'change') {
				$d = GETPOSTINT('cadateday') > 0 ? dol_mktime(12, 0, 0, GETPOSTINT('cadatemonth'), GETPOSTINT('cadateday'), GETPOSTINT('cadateyear')) : 0;
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->addAction($user, (string) GETPOST('calabel', 'nohtml'), GETPOSTINT('caowner'), (int) $d) > 0, $obj->error ?: 'BeezicmsActionAdded');
			}
			break;
		case 'aisuggest':
			if (BeezicmsAssistant::allowed($user) && $obj->can($user, 'write') && !$obj->isFrozen()) {
				beezicmsAssignPosted($obj, $fieldsEditable);
				$as = new BeezicmsAssistant($db);
				$sug = $as->suggest($user, $obj, (string) GETPOST('aiprompt', 'nohtml'));
				if ($sug !== null) {
					$aiSuggest = array('values' => $sug['values'], 'token' => BeezicmsAssistant::sign($sug['values'], $sug['model'], (int) $user->id));
					setEventMessages($langs->trans($sug['values'] ? 'BeezicmsAiSuggested' : 'BeezicmsAiNoSuggestion'), null, 'mesgs');
				} else {
					setEventMessages(beezicmsErrorText($as->error), null, 'errors');
				}
				$action = $id > 0 ? 'edit' : 'create';
			} else {
				accessforbidden();
			}
			break;
		case 'aichat':
			if (BeezicmsAssistant::allowed($user) && $obj->can($user, 'read')) {
				$as = new BeezicmsAssistant($db);
				$ans = $as->chat($user, $obj, (string) GETPOST('aiquestion', 'nohtml'));
				if ($ans !== null) {
					$aiAnswer = $ans;
				} else {
					setEventMessages(beezicmsErrorText($as->error), null, 'errors');
				}
			} else {
				accessforbidden();
			}
			break;
		case 'addlog':
			if ($slug === 'incident') {
				beezicmsDone($cardUrl, $obj->addLog($user, (string) GETPOST('logentry', 'nohtml')) > 0, $obj->error ?: 'BeezicmsLogAdded');
			}
			break;
		case 'linkincident':
			if ($slug === 'incident') {
				$kind = GETPOST('kind', 'aZ09') === 'soc' ? 'soc' : 'asset';
				$target = $kind === 'soc' ? GETPOSTINT('target_soc') : GETPOSTINT('target_asset');
				beezicmsDone($cardUrl, $obj->setLink($user, $kind, $target, GETPOSTINT('add') === 1) >= 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'savescores':
			if ($slug === 'supplier') {
				$sc = array();
				foreach (array_keys($obj->criteria()) as $code) {
					$sc[$code] = GETPOST('score_'.$code, 'alphanohtml');
				}
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->setScores($user, $sc) > 0, $obj->error ?: 'BeezicmsScoresSaved');
			}
			break;
		case 'assignuser':
			if ($slug === 'role') {
				$s = GETPOSTINT('rsdateday') > 0 ? dol_mktime(12, 0, 0, GETPOSTINT('rsdatemonth'), GETPOSTINT('rsdateday'), GETPOSTINT('rsdateyear')) : 0;
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->assignUser($user, GETPOSTINT('ruser'), (int) $s) > 0, $obj->error ?: 'BeezicmsAssigned');
			}
			break;
		case 'endassign':
			if ($slug === 'role') {
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->endAssignment($user, GETPOSTINT('assign')) > 0, $obj->error ?: 'BeezicmsAssignmentEnded');
			}
			break;
		case 'addrequirement':
			if ($slug === 'role') {
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->addRequirement($user, (string) GETPOST('qlabel', 'nohtml'), (string) GETPOST('qdesc', 'nohtml'), GETPOSTINT('qlevel') ?: 1) > 0, $obj->error ?: 'BeezicmsRequirementAdded');
			}
			break;
		case 'addattendee':
			if ($slug === 'training') {
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->addAttendee($user, GETPOSTINT('auser'), (string) GETPOST('aexternal', 'nohtml')) > 0, $obj->error ?: 'BeezicmsAttendeeAdded');
			}
			break;
		case 'setattendance':
			if ($slug === 'training') {
				beezicmsDone($cardUrl, $obj->can($user, 'write') && $obj->setAttendance($user, GETPOSTINT('att'), GETPOSTINT('attended') > 0, (string) GETPOST('score', 'nohtml')) > 0, $obj->error ?: 'BeezicmsSaved');
			}
			break;
		case 'removelink':
			beezicmsDone($cardUrl.'&tab=evidence', $obj->removeEvidenceLink($user, GETPOSTINT('link')) > 0, $obj->error ?: 'BeezicmsSaved');
			break;
	}
}

if ($id > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
	require_once __DIR__.'/class/beezicmsauditoraccess.class.php';
	BeezicmsAuditorAccess::logView($db, $user, (string) $obj->ref, (string) $obj->element, (int) $obj->id);
}

$title = $id > 0 ? $obj->title() : $langs->trans('BeezicmsNew').' - '.$langs->trans($def['title']);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-beezicms page-card-'.$slug);

// ---- create / edit form
if ($action === 'create' || $action === 'edit') {
	if (!$obj->can($user, 'write') || ($action === 'edit' && $obj->isFrozen())) {
		accessforbidden();
	}
	print load_fiche_titre($action === 'create' ? $langs->trans('BeezicmsNew').' - '.$langs->trans($def['title']) : $langs->trans('Modify').' '.$obj->ref, '', $obj->picto);
	if ($def['intro'] !== '') {
		print '<div class="warning">'.$langs->trans($def['intro']).'</div>';
	}
	print beezicmsHelp('BeezicmsHelp_'.$slug.'_create').beezicmsHelp('BeezicmsHelp_form_generic');
	if (BeezicmsAssistant::allowed($user)) {
		print '<form method="POST" class="margintop marginbottom" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="aisuggest"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.(int) $id.'">'.beezicmsHelp('BeezicmsHelp_ai_suggest').'<input type="text" class="flat minwidth400" name="aiprompt" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsAiPromptPlaceholder')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAiSuggest')).'"></form>';
	}
	print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="'.($action === 'create' ? 'add' : 'update').'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.(int) $obj->id.'">';
	if ($aiSuggest) {
		print '<input type="hidden" name="ai_token" value="'.dol_escape_htmltag($aiSuggest['token']).'">';
	}
	print '<table class="border centpercent tableforfield">';
	foreach ($fieldsEditable as $name => $fd) {
		$pre = $obj->$name ?? ($fd['default'] ?? null);
		if ($action === 'create' && $pre === null && GETPOSTISSET($name) && in_array((string) ($fd['input'] ?? ''), array('object', 'standard', 'user', 'select', 'thirdparty'), true)) {
			$pre = GETPOST($name, 'alphanohtml');
		}
		$mark = '';
		if ($aiSuggest && isset($aiSuggest['values'][$name])) {
			$sv = $aiSuggest['values'][$name];
			$pre = (strpos((string) ($fd['type'] ?? ''), 'date') === 0 && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $sv, $dm)) ? dol_mktime(12, 0, 0, (int) $dm[2], (int) $dm[3], (int) $dm[1]) : $sv;
			$mark = ' style="background:#fff3b0"';
		}
		print '<tr><td class="titlefieldcreate'.(!empty($fd['required']) ? ' fieldrequired' : '').'">'.$langs->trans($fd['label']).($mark !== '' ? ' <span class="badge badge-status1">'.dol_escape_htmltag($langs->trans('BeezicmsAiSuggestionBadge')).'</span>' : '').'</td><td'.$mark.'>'.beezicmsFieldInput($db, $form, $name, $fd, $pre).'</td></tr>';
	}
	print '</table><br><div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"> <a class="button button-cancel" href="'.dol_escape_htmltag($id > 0 ? $self.'?object='.urlencode($slug).'&id='.$id : $listUrl).'">'.$langs->trans('Cancel').'</a></div></form>';
	beezicmsHelpToggle();
llxFooter();
	$db->close();
	exit;
}

if ($id <= 0) {
	header('Location: '.$listUrl);
	exit;
}

// ---- card
$head = array();
foreach (array('card' => 'BeezicmsTabCard', 'links' => 'BeezicmsTabLinks', 'evidence' => 'BeezicmsTabEvidence', 'files' => 'BeezicmsTabFiles', 'history' => 'BeezicmsTabHistory') as $t => $label) {
	if ($t === 'files' && !$obj->hasFiles) {
		continue;
	}
	if ($t === 'links' && $slug !== 'risk') {
		continue;
	}
	$head[] = array($self.'?object='.urlencode($slug).'&id='.$id.($t === 'card' ? '' : '&tab='.$t), $langs->trans($label), $t);
}
print dol_get_fiche_head($head, $tab, $langs->trans($def['title']), -1, $obj->picto);
print '<div class="arearef">'.$obj->getNomUrl(0).' '.$obj->getLibStatut(5).'</div>';
if ($def['intro'] !== '') {
	print '<div class="warning">'.$langs->trans($def['intro']).'</div>';
}

if ($tab === 'card') {
	print beezicmsHelp('BeezicmsHelp_'.$slug.'_s'.(int) $obj->status).beezicmsHelp('BeezicmsHelp_'.$slug.'_card');
	print '<table class="border centpercent tableforfield">';
	$shown = $obj->fields;
	uasort($shown, static function ($a, $b) {
		return (int) $a['position'] <=> (int) $b['position'];
	});
	foreach ($shown as $name => $fd) {
		if (empty($fd['input']) && !in_array($name, array('date_next_review'), true)) {
			continue;
		}
		if (empty($fd['visible']) || (int) $fd['visible'] < 0) {
			continue;
		}
		$value = $obj->$name ?? null;
		if ($name === 'date_next_review') {
			$fd['input'] = 'date';
		}
		print '<tr><td class="titlefield">'.$langs->trans($fd['label']).'</td><td>'.beezicmsFieldValue($db, $fd, $value).'</td></tr>';
	}
	if ($obj->approvable && !empty($obj->fk_user_approve)) {
		print '<tr><td class="titlefield">'.$langs->trans('BeezicmsApprovedBy').'</td><td>'.beezicmsFieldValue($db, array('input' => 'user'), $obj->fk_user_approve).' - '.dol_print_date((int) $obj->date_approve, 'dayhour').'</td></tr>';
		if (!empty($obj->approval_comment)) {
			print '<tr><td class="titlefield">'.$langs->trans('BeezicmsApprovalComment').'</td><td>'.nl2br(dol_escape_htmltag((string) $obj->approval_comment, 0, 1)).'</td></tr>';
		}
		if ((int) $obj->self_approved === 1) {
			print '<tr><td class="titlefield">'.$langs->trans('BeezicmsSelfApproved').'</td><td><span class="badge badge-status8">'.$langs->trans('BeezicmsSelfApprovedBadge').'</span> '.nl2br(dol_escape_htmltag((string) $obj->self_approval_justification, 0, 1)).'</td></tr>';
		}
	}
	print '</table>';

	if ($slug === 'doc') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsDocVersions'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('BeezicmsField_version_label').'</th><th>'.$langs->trans('BeezicmsField_date_effective').'</th><th>'.$langs->trans('Status').'</th><th>'.$langs->trans('BeezicmsField_change_summary').'</th></tr>';
		$vobj = BeezicmsRegistry::make('docversion', $db);
		foreach ($obj->versions() as $vr) {
			$vobj->id = (int) $vr->rowid;
			$vobj->ref = (string) $vr->ref;
			$vobj->status = (int) $vr->status;
			print '<tr class="oddeven"><td>'.$vobj->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $vr->version_label).((int) $obj->current_version_id === (int) $vr->rowid ? ' <span class="badge badge-status4">'.$langs->trans('BeezicmsStatusInForce').'</span>' : '').'</td><td>'.($vr->date_effective ? dol_print_date($db->jdate($vr->date_effective), 'day') : '').'</td><td>'.$vobj->getLibStatut(5).'</td><td>'.dol_escape_htmltag(dol_trunc((string) $vr->change_summary, 80)).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && (int) $obj->status !== 9) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="doc"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addversion">';
			print '<input type="text" class="flat width75" required maxlength="16" name="version_label" placeholder="1.0"> <input type="text" class="flat minwidth300" name="change_summary" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_change_summary')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsNewDocVersion')).'"></form>';
		}
	}

	if ($slug === 'asset') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsRisks'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_inherent_level').'</th><th>'.$langs->trans('BeezicmsField_residual_level').'</th></tr>';
		$ro = BeezicmsRegistry::make('risk', $db);
		foreach ($obj->risks() as $k) {
			$ro->id = (int) $k->rowid;
			$ro->ref = (string) $k->ref;
			print '<tr class="oddeven"><td>'.$ro->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $k->label).'</td><td>'.dol_escape_htmltag(beezicmsLevelLabel($db, (string) $k->inherent_level)).'</td><td>'.dol_escape_htmltag(beezicmsLevelLabel($db, (string) $k->residual_level)).'</td></tr>';
		}
		print '</table></div>';
	}
	if ($slug === 'rtp') {
		$pg = $obj->progress();
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsRtpRisks'), '', '');
		print '<div class="info">'.$langs->trans('BeezicmsRtpProgress', $pg['done'], $pg['total']).($pg['late'] > 0 ? ' <span class="error">'.$langs->trans('BeezicmsRtpLate', $pg['late']).'</span>' : '').'</div>';
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_fk_user_owner').'</th><th>'.$langs->trans('BeezicmsField_residual_level').'</th><th class="right">'.$langs->trans('BeezicmsActions').'</th><th>'.$langs->trans('BeezicmsOwnerApproval').'</th></tr>';
		$ro = BeezicmsRegistry::make('risk', $db);
		$appr = $obj->ownerApprovals();
		foreach ($obj->includedRisks() as $k) {
			$ro->id = (int) $k->rowid;
			$ro->ref = (string) $k->ref;
			$done = isset($appr[(int) $k->fk_user_owner]);
			print '<tr class="oddeven"><td>'.$ro->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $k->label).'</td><td>'.beezicmsFieldValue($db, array('input' => 'user'), $k->fk_user_owner).'</td><td>'.dol_escape_htmltag(beezicmsLevelLabel($db, (string) $k->residual_level)).'</td><td class="right"><a href="register_list.php?object=action&filter_fk_risk='.(int) $k->rowid.'">'.(int) $k->actions_done.'/'.(int) $k->actions.'</a>'.((int) $k->actions_late > 0 ? ' <span class="error">!</span>' : '').'</td><td>'.($done ? '<span class="badge badge-status4">'.dol_print_date($db->jdate($appr[(int) $k->fk_user_owner]->date_approve), 'day').'</span>' : ((int) $obj->status === 1 ? '<span class="badge badge-status1">'.$langs->trans('BeezicmsPending').'</span>' : '')).'</td></tr>';
		}
		print '</table></div>';
		if ((int) $obj->status === 1 && in_array((int) $user->id, $obj->owners(), true) && !isset($appr[(int) $user->id])) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="rtp"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="ownerapprove"><input type="text" class="flat minwidth200" name="comment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsComment')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsRtpOwnerApprove')).'"></form>';
		}
	}
	if ($slug === 'soa') {
		$pg = $obj->progress();
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsSoaProgress'), '', '');
		print '<div class="info">'.$langs->trans('BeezicmsSoaProgressText', $pg['total'], $pg['undecided'], $pg['no_evidence']).'</div>';
		print '<table class="noborder"><tr class="liste_titre">';
		foreach ($pg['by_status'] as $st => $n) {
			print '<th class="right">'.$langs->trans('BeezicmsImpl_'.$st).'</th>';
		}
		print '</tr><tr class="oddeven">';
		foreach ($pg['by_status'] as $st => $n) {
			print '<td class="right">'.(int) $n.'</td>';
		}
		print '</tr></table><br>';
		print '<a class="butAction" href="soa_lines.php?id='.$id.'">'.$langs->trans((int) $obj->isFrozen() ? 'BeezicmsSoaViewLines' : 'BeezicmsSoaEditLines').'</a> ';
		foreach (array('exportcsv' => 'BeezicmsSoaExport') + ($obj->can($user, 'write') && !$obj->isFrozen() ? array('refreshrisks' => 'BeezicmsSoaRefresh') : array()) as $act => $label) {
			print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="soa"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="'.$act.'"><input type="submit" class="butAction" value="'.dol_escape_htmltag($langs->trans($label)).'"></form> ';
		}
	}

	if ($slug === 'change') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsActions'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_fk_user_owner').'</th><th>'.$langs->trans('BeezicmsField_date_due').'</th><th>'.$langs->trans('Status').'</th></tr>';
		$cao = BeezicmsRegistry::make('action', $db);
		foreach ($obj->actions() as $a) {
			$cao->id = (int) $a->rowid;
			$cao->ref = (string) $a->ref;
			$cao->status = (int) $a->status;
			print '<tr class="oddeven"><td>'.$cao->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $a->label).'</td><td>'.($a->fk_user_owner ? beezicmsFieldValue($db, array('input' => 'user'), $a->fk_user_owner) : '').'</td><td>'.dol_print_date($db->jdate($a->date_due), 'day').'</td><td>'.$cao->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && in_array((int) $obj->status, array(1, 2), true)) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="change"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addchangeaction">';
			print '<input type="text" class="flat minwidth300" required name="calabel" placeholder="'.dol_escape_htmltag($langs->trans('Label')).'"> '.$form->select_dolusers('', 'caowner', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth150').' '.$form->selectDate(dol_now() + 30 * 86400, 'cadate', 0, 0, 0, '', 1, 0).' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAddAction')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_change_action_form');
		}
	}
	if (in_array($slug, array('nc', 'mreview'), true)) {
		require_once __DIR__.'/class/beezicmschange.class.php';
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsChanges'), '', '');
		$cho = BeezicmsRegistry::make('change', $db);
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
		foreach (BeezicmsChange::forOrigin($db, $slug, (int) $id) as $c) {
			$cho->id = (int) $c->rowid;
			$cho->ref = (string) $c->ref;
			$cho->status = (int) $c->status;
			print '<tr class="oddeven"><td>'.$cho->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $c->label).'</td><td>'.$cho->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($user->hasRight('beezicms', 'improvement', 'write')) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.$slug.'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="proposechange"><input type="text" class="flat minwidth300" name="chlabel" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsChangeLabelOptional')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsProposeChange')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_change_propose_form');
		}
	}
	if ($slug === 'incident') {
		$ctx = array('asset' => $obj->assets(), 'soc' => $obj->clients());
		$open = !$obj->isFrozen() && $obj->can($user, 'write');
		foreach (array('asset' => 'BeezicmsIncidentAssets', 'soc' => 'BeezicmsIncidentClients') as $kind => $title) {
			print '<br>'.load_fiche_titre($langs->trans($title), '', '');
			print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
			foreach ($ctx[$kind] as $lk) {
				$name = $kind === 'asset' ? trim((string) $lk->ref.' '.(string) $lk->label) : (string) $lk->nom;
				print '<tr class="oddeven"><td>'.dol_escape_htmltag($name).'</td><td class="right">';
				if ($open) {
					print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="incident"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="linkincident"><input type="hidden" name="kind" value="'.$kind.'"><input type="hidden" name="add" value="0"><input type="hidden" name="target_'.$kind.'" value="'.(int) ($kind === 'asset' ? $lk->fk_asset : $lk->fk_soc).'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsRemove')).'"></form>';
				}
				print '</td></tr>';
			}
			if (!$ctx[$kind]) {
				print '<tr><td class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
			}
			print '</table></div>';
			if ($open) {
				print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="incident"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="linkincident"><input type="hidden" name="kind" value="'.$kind.'"><input type="hidden" name="add" value="1">';
				if ($kind === 'asset') {
					print beezicmsFieldInput($db, $form, 'target_asset', array('input' => 'object', 'objtable' => 'beezicms_asset'), '');
				} else {
					print $form->select_company('', 'target_soc', '', 1, 0, 0, array(), 0, 'minwidth200');
				}
				print ' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAdd')).'"></form>';
			}
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsTimeline'), '', '');
		print beezicmsHelp('BeezicmsHelp_incident_timeline');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsTimelineEntry').'</th></tr>';
		$tlu = new User($db);
		foreach ($obj->timeline() as $e) {
			$who = (int) $e->fk_user > 0 && $tlu->fetch((int) $e->fk_user) > 0 ? $tlu->getNomUrl(1) : '';
			$text = strpos((string) $e->entry, 'BeezicmsLog_') === 0 ? $langs->trans((string) $e->entry) : (string) $e->entry;
			print '<tr class="oddeven"><td class="nowraponall">'.dol_print_date($db->jdate($e->date_entry), 'dayhour').'</td><td>'.$who.'</td><td>'.dol_escape_htmltag($text, 0, 1).'</td></tr>';
		}
		print '</table></div>';
		if (!in_array((int) $obj->status, array(4, 9), true) && ($user->hasRight('beezicms', 'incident', 'write') || $user->hasRight('beezicms', 'incident', 'approve'))) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="incident"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addlog"><textarea class="flat minwidth300" rows="2" name="logentry" required></textarea> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsTimelineAdd')).'"></form>';
		}
	}
	if ($slug === 'supplier') {
		$crit = $obj->criteria();
		$sc = $obj->scores();
		$editable = $obj->can($user, 'write') && (int) $obj->status === 0;
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsSupplierScores'), '', '');
		print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="supplier"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="savescores">';
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsCriterion').'</th><th>'.$langs->trans('BeezicmsScore').'</th></tr>';
		foreach ($crit as $code => $label) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag($label).'</td><td>';
			if ($editable) {
				print '<select class="flat" name="score_'.dol_escape_htmltag($code).'"><option value="">&nbsp;</option>';
				for ($i = 1; $i <= 5; $i++) {
					print '<option value="'.$i.'"'.(($sc[$code] ?? 0) === $i ? ' selected' : '').'>'.$i.'</option>';
				}
				print '</select>';
			} else {
				print isset($sc[$code]) ? (int) $sc[$code] : '<span class="opacitymedium">-</span>';
			}
			print '</td></tr>';
		}
		print '<tr class="liste_titre"><td>'.$langs->trans('BeezicmsField_total_score').'</td><td>'.($obj->total_score !== null && $obj->total_score !== '' ? dol_escape_htmltag((string) $obj->total_score) : '-').'</td></tr>';
		print '</table></div>';
		if ($editable) {
			print '<input type="submit" class="button margintop" value="'.dol_escape_htmltag($langs->trans('BeezicmsSaveScores')).'">';
			print beezicmsHelp('BeezicmsHelp_supplier_scores_form');
		}
		print '</form>';
	}
	if ($slug === 'role') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsRoleHolders'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsField_date_start').'</th><th>'.$langs->trans('BeezicmsField_date_end').'</th><th></th></tr>';
		$ru = new User($db);
		foreach ($obj->assignments() as $a) {
			$ru->fetch((int) $a->fk_user);
			print '<tr class="oddeven"><td>'.$ru->getNomUrl(1).'</td><td>'.dol_print_date($db->jdate($a->date_start), 'day').'</td><td>'.($a->date_end ? dol_print_date($db->jdate($a->date_end), 'day') : '<span class="opacitymedium">'.$langs->trans('BeezicmsOpenEnded').'</span>').'</td><td class="right">';
			if (!$a->date_end && $obj->can($user, 'write')) {
				print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="role"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="endassign"><input type="hidden" name="assign" value="'.(int) $a->rowid.'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsEndAssignment')).'"></form>';
			}
			print '</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && (int) $obj->status === 1) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="role"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="assignuser">';
			print $form->select_dolusers(-1, 'ruser', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200').' '.$form->selectDate(dol_now(), 'rsdate', 0, 0, 0, '', 1, 0).' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAssignUser')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_role_assign_form');
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsRequiredCompetences'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th class="right">'.$langs->trans('BeezicmsField_required_level').'</th><th>'.$langs->trans('Description').'</th></tr>';
		foreach ($obj->requirements() as $q) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $q->ref).'</td><td>'.dol_escape_htmltag((string) $q->label).'</td><td class="right">'.(int) $q->required_level.'</td><td>'.dol_escape_htmltag(dol_trunc((string) $q->description, 80)).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write')) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="role"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addrequirement">';
			print '<input type="text" class="flat minwidth200" required name="qlabel" placeholder="'.dol_escape_htmltag($langs->trans('Label')).'"> <input type="text" class="flat minwidth200" name="qdesc" placeholder="'.dol_escape_htmltag($langs->trans('Description')).'"> <input type="number" class="flat width50" min="1" max="5" name="qlevel" value="1"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAddRequirement')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_role_requirement_form');
		}
	}
	if ($slug === 'training') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAttendees'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsPerson').'</th><th>'.$langs->trans('BeezicmsField_attended').'</th><th>'.$langs->trans('BeezicmsField_score').'</th><th></th></tr>';
		$tu = new User($db);
		$open = in_array((int) $obj->status, array(0, 1), true) && $obj->can($user, 'write');
		foreach ($obj->attendees() as $a) {
			$who = (int) $a->fk_user > 0 && $tu->fetch((int) $a->fk_user) > 0 ? $tu->getNomUrl(1) : dol_escape_htmltag((string) $a->external_person);
			print '<tr class="oddeven"><td>'.$who.'</td>';
			if ($open) {
				print '<td colspan="3"><form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="training"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="setattendance"><input type="hidden" name="att" value="'.(int) $a->rowid.'"><select class="flat" name="attended"><option value="0"'.((int) $a->attended ? '' : ' selected').'>'.$langs->trans('No').'</option><option value="1"'.((int) $a->attended ? ' selected' : '').'>'.$langs->trans('Yes').'</option></select> <input type="text" class="flat width100" name="score" value="'.dol_escape_htmltag((string) $a->score).'"> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'"></form></td>';
			} else {
				print '<td>'.((int) $a->attended ? $langs->trans('Yes') : $langs->trans('No')).'</td><td>'.dol_escape_htmltag((string) $a->score).'</td><td></td>';
			}
			print '</tr>';
		}
		print '</table></div>';
		if ($open) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="training"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addattendee">';
			print $form->select_dolusers(-1, 'auser', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200').' <input type="text" class="flat minwidth200" name="aexternal" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsExternalPerson')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAddAttendee')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_training_attendee_form');
		}
	}
	if ($slug === 'objective') {
		$ms = $obj->measurements();
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsMeasurements'), '', '');
		$svg = $obj->chartSvg();
		if ($svg !== '') {
			print '<div>'.$svg.'</div>';
		}
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsField_date_measure').'</th><th class="right">'.$langs->trans('BeezicmsField_value').'</th><th>'.$langs->trans('BeezicmsField_rag').'</th><th>'.$langs->trans('BeezicmsField_comment').'</th></tr>';
		foreach (array_reverse($ms) as $m) {
			print '<tr class="oddeven"><td>'.dol_print_date($db->jdate($m->date_measure), 'day').'</td><td class="right">'.dol_escape_htmltag((string) $m->value).' '.dol_escape_htmltag((string) $obj->unit).'</td><td><span class="badge badge-status'.($m->rag === 'green' ? '4' : ($m->rag === 'amber' ? '1' : '8')).'">'.dol_escape_htmltag($langs->trans('BeezicmsRag_'.$m->rag)).'</span></td><td>'.dol_escape_htmltag(dol_trunc((string) $m->comment, 80)).'</td></tr>';
		}
		if (!$ms) {
			print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && (int) $obj->status === 1) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="objective"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addmeasurement">';
			print $form->selectDate(dol_now(), 'mdate', 0, 0, 0, '', 1, 0).' <input type="text" class="flat width100" required name="mvalue" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_value')).'"> <input type="text" class="flat minwidth200" name="mcomment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_comment')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsMeasurementAdd')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_measurement_form');
		}
	}
	if ($slug === 'doc' && (int) $obj->requires_ack === 1) {
		require_once __DIR__.'/class/beezicmsack.class.php';
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAcknowledgements'), '', '');
		print beezicmsHelp('BeezicmsHelp_doc_ack');
		if ((int) $obj->current_version_id > 0 && (int) $obj->status === 1) {
			$st = BeezicmsAck::status($db, (int) $obj->id, (int) $obj->current_version_id);
			print '<p>'.dol_escape_htmltag($langs->trans('BeezicmsAckSummary', $st['done'], $st['audience'], $st['rate'].' %')).'</p>';
			$au = new User($db);
			if ($st['missing']) {
				print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsAckMissing').'</th></tr>';
				foreach (array_slice($st['missing'], 0, 200) as $uid) {
					$au->fetch($uid);
					print '<tr class="oddeven"><td>'.$au->getNomUrl(1).'</td></tr>';
				}
				print '</table></div>';
			}
			if ($obj->can($user, 'write')) {
				print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="doc"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="ackrecord">'.$form->select_dolusers('', 'ackuser', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth200').' <input type="text" class="flat minwidth200" required name="ackcomment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsAckCommentPlaceholder')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAckRecord')).'"></form>';
			}
		} else {
			print '<p class="opacitymedium">'.$langs->trans('BeezicmsAckNoVersion').'</p>';
		}
	}
	if ($slug === 'aisystem') {
		if ((int) $obj->status === 1 && !$obj->hasApprovedAssessment()) {
			print '<div class="warning">'.dol_escape_htmltag($langs->trans('BeezicmsAiNoAssessment')).'</div>';
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAiias'), '', '');
		$aio = BeezicmsRegistry::make('aiia', $db);
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('BeezicmsField_version').'</th><th>'.$langs->trans('BeezicmsField_assessment_date').'</th><th>'.$langs->trans('Status').'</th></tr>';
		foreach ($obj->assessments() as $a) {
			$aio->id = (int) $a->rowid;
			$aio->ref = (string) $a->ref;
			$aio->status = (int) $a->status;
			print '<tr class="oddeven"><td>'.$aio->getNomUrl(0).'</td><td>'.(int) $a->version.'</td><td>'.($a->assessment_date ? dol_print_date($db->jdate($a->assessment_date), 'day') : '').'</td><td>'.$aio->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($user->hasRight('beezicms', 'ai', 'write')) {
			print '<a class="butAction margintop" href="register_card.php?object=aiia&action=create&fk_aisystem='.$id.'">'.$langs->trans('BeezicmsAiiaNew').'</a>';
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAiClients'), '', '');
		print beezicmsHelp('BeezicmsHelp_aisystem_clients');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
		foreach ($obj->clients() as $lk) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $lk->nom).'</td><td class="right">';
			if ($obj->can($user, 'write')) {
				print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="aisystem"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="aiclient"><input type="hidden" name="add" value="0"><input type="hidden" name="target_soc" value="'.(int) $lk->fk_soc.'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsRemove')).'"></form>';
			}
			print '</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write')) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="aisystem"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="aiclient"><input type="hidden" name="add" value="1">'.$form->select_company('', 'target_soc', '', 1, 0, 0, array(), 0, 'minwidth200').' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAdd')).'"></form>';
		}
	}
	if ($slug === 'audit') {
		$items = $obj->checklist();
		$editable = $obj->can($user, 'write') && in_array((int) $obj->status, array(0, 1, 2), true);
		$resOpts = array();
		foreach (BeezicmsAuditCheck::RESULTS as $rr) {
			$resOpts[$rr] = $langs->trans('BeezicmsCheckResult_'.$rr);
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsChecklist'), '', '');
		print beezicmsHelp('BeezicmsHelp_audit_checklist');
		$done = 0;
		foreach ($items as $c) {
			$done += ($c->result !== null && $c->result !== '' && $c->result !== 'not_audited') ? 1 : 0;
		}
		print '<p>'.dol_escape_htmltag($langs->trans('BeezicmsChecklistProgress', $done, count($items))).'</p>';
		print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="audit"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="checksave">';
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsField_question').'</th><th>'.$langs->trans('BeezicmsField_evidence_seen').'</th><th>'.$langs->trans('BeezicmsField_result').'</th><th>'.$langs->trans('BeezicmsFindings').'</th></tr>';
		foreach ($items as $c) {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag((string) $c->question).'</td><td>';
			if ($editable) {
				print '<textarea class="flat minwidth200" rows="2" name="evidence['.(int) $c->rowid.']">'.dol_escape_htmltag((string) $c->evidence_seen).'</textarea></td><td><select class="flat" name="result['.(int) $c->rowid.']"><option value="">&nbsp;</option>';
				foreach ($resOpts as $rc => $rl) {
					print '<option value="'.$rc.'"'.((string) $c->result === $rc ? ' selected' : '').'>'.dol_escape_htmltag($rl).'</option>';
				}
				print '</select>';
			} else {
				print dol_escape_htmltag((string) $c->evidence_seen).'</td><td>'.dol_escape_htmltag($resOpts[(string) $c->result] ?? '');
			}
			print '</td><td>'.(int) $c->nfindings.'</td></tr>';
		}
		if (!$items) {
			print '<tr><td colspan="4" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
		}
		print '</table></div>';
		if ($editable && $items) {
			print '<input type="submit" class="button margintop" value="'.dol_escape_htmltag($langs->trans('BeezicmsChecklistSave')).'">';
		}
		print '</form>';
		if ($editable) {
			$mini2 = static function (string $act, string $inner, string $button) use ($self, $id): string {
				return '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="audit"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="'.$act.'">'.$inner.' <input type="submit" class="button" value="'.dol_escape_htmltag($button).'"></form>';
			};
			print $mini2('checkgenerate', '<input type="hidden" name="mode" value="clauses"><input type="text" class="flat width75" name="standard" value="HS"> <input type="text" class="flat width75" required name="key" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsClauseKey')).'">', $langs->trans('BeezicmsChecklistFromClauses'));
			$socs = array();
			$rs = $db->query("SELECT so.rowid, so.ref, st.code FROM ".MAIN_DB_PREFIX."beezicms_soa so JOIN ".MAIN_DB_PREFIX."beezicms_standard st ON st.rowid = so.fk_standard WHERE so.entity IN (".getEntity('beezicms_soa').") AND so.status = 2 ORDER BY so.rowid DESC");
			while ($rs && ($o = $db->fetch_object($rs))) {
				$socs[] = '<option value="'.(int) $o->rowid.'">'.dol_escape_htmltag($o->ref.' '.$o->code).'</option>';
			}
			if ($socs) {
				print $mini2('checkgenerate', '<input type="hidden" name="mode" value="soa"><select class="flat" name="soa">'.implode('', $socs).'</select>', $langs->trans('BeezicmsChecklistFromSoa'));
			}
			$stds = '';
			$rs = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND has_soa = 1 AND status <> 9 ORDER BY code, edition");
			while ($rs && ($o = $db->fetch_object($rs))) {
				$stds .= '<option value="'.(int) $o->rowid.'">'.dol_escape_htmltag($o->code.' '.$o->edition).'</option>';
			}
			print $mini2('checkgenerate', '<input type="hidden" name="mode" value="sample"><select class="flat" name="standard">'.$stds.'</select> <input type="number" class="flat width50" min="1" max="200" name="count" value="10"> <input type="text" class="flat width75" name="seed" value="1" title="'.dol_escape_htmltag($langs->trans('BeezicmsSeed')).'">', $langs->trans('BeezicmsChecklistSample'));
			print $mini2('checkadd', '<input type="text" class="flat minwidth300" required name="question" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_question')).'">', $langs->trans('BeezicmsChecklistAddQuestion'));
			$withResult = '';
			foreach ($items as $c) {
				if (in_array((string) $c->result, array('conform', 'nc_major', 'nc_minor', 'observation', 'ofi'), true) && (int) $c->nfindings === 0) {
					$withResult .= '<option value="'.(int) $c->rowid.'">'.dol_escape_htmltag(dol_trunc((string) $c->question, 60)).' - '.dol_escape_htmltag($resOpts[(string) $c->result]).'</option>';
				}
			}
			if ($withResult) {
				print $mini2('checkfinding', '<select class="flat" name="check">'.$withResult.'</select> <input type="text" class="flat minwidth200" name="statement" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_statement')).'">', $langs->trans('BeezicmsChecklistRaiseFinding'));
			}
			$tpls = '';
			foreach (BeezicmsAudit::templates($db) as $tp) {
				$tpls .= '<option value="'.(int) $tp->rowid.'">'.dol_escape_htmltag($tp->label.' ('.(int) $tp->nitems.')').'</option>';
			}
			if ($tpls) {
				print $mini2('checktemplate', '<input type="hidden" name="tpl_do" value="apply"><select class="flat" name="tpl">'.$tpls.'</select>', $langs->trans('BeezicmsTemplateApply'));
			}
			if ($items) {
				print $mini2('checktemplate', '<input type="hidden" name="tpl_do" value="save"><input type="text" class="flat minwidth200" required name="tpl_label" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsTemplateName')).'">', $langs->trans('BeezicmsTemplateSave'));
			}
		}
	}
	if ($slug === 'auditprog') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAudits'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_date_planned_start').'</th><th>'.$langs->trans('BeezicmsField_date_planned_end').'</th><th>'.$langs->trans('Status').'</th></tr>';
		$ao = BeezicmsRegistry::make('audit', $db);
		foreach ($obj->audits() as $a) {
			$ao->id = (int) $a->rowid;
			$ao->ref = (string) $a->ref;
			$ao->status = (int) $a->status;
			print '<tr class="oddeven"><td>'.$ao->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $a->label).'</td><td>'.dol_print_date($db->jdate($a->date_planned_start), 'day').'</td><td>'.dol_print_date($db->jdate($a->date_planned_end), 'day').'</td><td>'.$ao->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') || $user->hasRight('beezicms', 'audit', 'write')) {
			print '<a class="butAction margintop" href="register_card.php?object=audit&action=create&fk_auditprog='.$id.'">'.$langs->trans('BeezicmsAuditNew').'</a>';
		}
	}
	if ($slug === 'audit') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsFindings'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('BeezicmsField_statement').'</th><th>'.$langs->trans('BeezicmsField_fk_nc').'</th><th>'.$langs->trans('Status').'</th></tr>';
		$fo = BeezicmsRegistry::make('finding', $db);
		$nco = BeezicmsRegistry::make('nc', $db);
		foreach ($obj->findings() as $fi) {
			$fo->id = (int) $fi->rowid;
			$fo->ref = '#'.(int) $fi->rowid;
			$fo->status = (int) $fi->status;
			$nco->id = (int) $fi->fk_nc;
			$r = $db->query("SELECT ref FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE rowid = ".(int) $fi->fk_nc);
			$nr = $r ? $db->fetch_object($r) : null;
			$nco->ref = $nr ? (string) $nr->ref : '';
			print '<tr class="oddeven"><td><a href="register_card.php?object=finding&id='.(int) $fi->rowid.'">'.dol_escape_htmltag($langs->trans(array('nc_major' => 'BeezicmsFindingNcMajor', 'nc_minor' => 'BeezicmsFindingNcMinor', 'observation' => 'BeezicmsFindingObservation', 'ofi' => 'BeezicmsFindingOfi', 'positive' => 'BeezicmsFindingPositive')[(string) $fi->finding_type] ?? 'BeezicmsFinding')).'</a></td><td>'.dol_escape_htmltag(dol_trunc((string) $fi->statement, 100)).'</td><td>'.($nr ? $nco->getNomUrl(0) : '').'</td><td>'.$fo->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && in_array((int) $obj->status, array(1, 2), true)) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="audit"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addfinding">';
			print '<select name="ftype" class="flat">';
			foreach (array('nc_major' => 'BeezicmsFindingNcMajor', 'nc_minor' => 'BeezicmsFindingNcMinor', 'observation' => 'BeezicmsFindingObservation', 'ofi' => 'BeezicmsFindingOfi', 'positive' => 'BeezicmsFindingPositive') as $t => $l) {
				print '<option value="'.$t.'">'.dol_escape_htmltag($langs->trans($l)).'</option>';
			}
			print '</select> <input type="text" class="flat minwidth300" required name="fstatement" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_statement')).'"> <input type="text" class="flat minwidth200" name="fevidence" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsField_evidence')).'"> ';
			$stdsF = array();
			$r = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND is_pseudo = 0 AND status <> 9 ORDER BY code");
			print '<select name="fstandard" class="flat">';
			while ($r && ($o = $db->fetch_object($r))) {
				print '<option value="'.(int) $o->rowid.'">'.dol_escape_htmltag($o->code.' '.$o->edition).'</option>';
			}
			print '</select> <input type="text" class="flat width75" name="freq" placeholder="9.2.2"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsFindingAdd')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_finding_form');
		}
	}
	if ($slug === 'nc') {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsCorrectiveActions'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsField_fk_user_owner').'</th><th>'.$langs->trans('BeezicmsField_date_due').'</th><th>'.$langs->trans('Status').'</th></tr>';
		$ao = BeezicmsRegistry::make('action', $db);
		foreach ($obj->correctiveActions() as $a) {
			$ao->id = (int) $a->rowid;
			$ao->ref = (string) $a->ref;
			$ao->status = (int) $a->status;
			print '<tr class="oddeven"><td>'.$ao->getNomUrl(0).'</td><td>'.dol_escape_htmltag((string) $a->label).'</td><td>'.beezicmsFieldValue($db, array('input' => 'user'), $a->fk_user_owner).'</td><td>'.($a->date_due ? dol_print_date($db->jdate($a->date_due), 'day') : '').'</td><td>'.$ao->getLibStatut(5).'</td></tr>';
		}
		print '</table></div>';
		if ($obj->can($user, 'write') && !$obj->isFrozen()) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="nc"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addcorrective">';
			print '<input type="text" class="flat minwidth300" required name="clabel" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsActionWhat')).'"> '.$form->select_dolusers($user->id, 'cowner', 0, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth150').' '.$form->selectDate(dol_now() + 14 * 86400, 'cdate', 0, 0, 0, '', 1, 0).' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsActionAdd')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_nc_action_form');
		}
	}
	if ($slug === 'mreview') {
		$req = $obj->requiredInputs();
		$have = array();
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsMrInputs'), '', '');
		$inputs = $obj->inputs();
		if (!$inputs) {
			print '<div class="opacitymedium">'.$langs->trans('BeezicmsMrNoInputsYet', count($req)).'</div>';
		}
		foreach ($inputs as $i) {
			$have[(string) $i->input_code] = true;
			$snap = json_decode((string) $i->snapshot_json, true);
			$lk = 'BeezicmsMrInput_'.$i->input_code;
			$lbl = $langs->trans($lk);
			if ($lbl === $lk) {
				$lbl = (string) ($req[(string) $i->input_code]['label'] ?? $i->input_code);
			}
			print '<div class="underbanner clearboth"></div><h4>'.dol_escape_htmltag($lbl).' <span class="opacitymedium small">'.dol_escape_htmltag((string) $i->standards_list).'</span></h4>';
			if (is_array($snap) && !empty($snap['no_data'])) {
				print '<div class="opacitymedium">'.$langs->trans((string) ($snap['message_key'] ?? 'BeezicmsMrNoData')).'</div>';
			} else {
				print '<details><summary>'.$langs->trans('BeezicmsMrSnapshot').' <span class="opacitymedium small">SHA-256 '.dol_escape_htmltag(substr((string) $i->snapshot_sha256, 0, 12)).'…</span></summary><pre class="small">'.dol_escape_htmltag((string) json_encode($snap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'</pre></details>';
			}
			if (!$obj->isFrozen() && $obj->can($user, 'write')) {
				print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="mreview"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="savediscussion"><input type="hidden" name="input" value="'.(int) $i->rowid.'"><textarea class="flat quatrevingtpercent" rows="2" name="discussion" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsMrDiscussion')).'">'.dol_escape_htmltag((string) $i->discussion, 0, 1).'</textarea> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'"></form>';
			} elseif ($i->discussion) {
				print '<div>'.nl2br(dol_escape_htmltag((string) $i->discussion, 0, 1)).'</div>';
			}
		}
		$missing = array_diff(array_keys($req), array_keys($have));
		if ($inputs && $missing) {
			print '<div class="warning">'.$langs->trans('BeezicmsMrMissingInputs', implode(', ', $missing)).'</div>';
		}
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsMrOutputs'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Description').'</th><th>'.$langs->trans('BeezicmsAction').'</th><th>'.$langs->trans('BeezicmsField_fk_user_owner').'</th><th>'.$langs->trans('BeezicmsField_date_due').'</th></tr>';
		$ao = BeezicmsRegistry::make('action', $db);
		foreach ($obj->outputs() as $o) {
			$ao->id = (int) $o->fk_action;
			$ao->ref = (string) $o->ref;
			$ao->status = (int) $o->action_status;
			print '<tr class="oddeven"><td>'.dol_escape_htmltag($langs->trans('BeezicmsOutput_'.$o->output_type)).'</td><td>'.dol_escape_htmltag(dol_trunc((string) $o->description, 100)).'</td><td>'.((int) $o->fk_action > 0 ? $ao->getNomUrl(0) : '').'</td><td>'.($o->fk_user_owner ? beezicmsFieldValue($db, array('input' => 'user'), $o->fk_user_owner) : '').'</td><td>'.($o->date_due ? dol_print_date($db->jdate($o->date_due), 'day') : '').'</td></tr>';
		}
		print '</table></div>';
		if (!$obj->isFrozen() && $obj->can($user, 'write')) {
			print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="mreview"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addoutput"><select name="otype" class="flat">';
			foreach (BeezicmsMreview::OUTPUT_TYPES as $t) {
				print '<option value="'.$t.'">'.dol_escape_htmltag($langs->trans('BeezicmsOutput_'.$t)).'</option>';
			}
			print '</select> <input type="text" class="flat minwidth300" required name="odescription" placeholder="'.dol_escape_htmltag($langs->trans('Description')).'"> '.$form->select_dolusers('', 'oowner', 1, null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth150').' '.$form->selectDate(dol_now() + 30 * 86400, 'odate', 0, 0, 0, '', 1, 0).' <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsMrOutputAdd')).'"></form>';
			print beezicmsHelp('BeezicmsHelp_mreview_output_form');
		}
	}

	if (BeezicmsAssistant::allowed($user) && $obj->can($user, 'read')) {
		print '<br>'.load_fiche_titre($langs->trans('BeezicmsAiAssistant'), '', 'fa-robot');
		print beezicmsHelp('BeezicmsHelp_ai_chat');
		print '<div class="info">'.$langs->trans('BeezicmsAiAssistantNotice', $langs->trans('BeezicmsAiLevel_'.BeezicmsAssistant::level())).'</div>';
		if ($aiAnswer !== null) {
			print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsAiAnswer').'</th></tr><tr class="oddeven"><td>'.dol_escape_htmltag($aiAnswer, 0, 1).'</td></tr></table></div>';
		}
		print '<form method="POST" class="margintop" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="aichat"><input type="text" class="flat minwidth400" required name="aiquestion" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsAiQuestionPlaceholder')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsAiAsk')).'"></form>';
		$sf = BeezicmsAssistant::suggestedFields($db, $obj);
		if ($sf) {
			print '<p class="opacitymedium">'.dol_escape_htmltag($langs->trans('BeezicmsAiHasSuggestions', implode(', ', $sf))).'</p>';
		}
	}
	// ---- actions
	print '</div><div class="tabsAction">';
	$mini = static function (string $act, string $button, string $fieldsHtml = '', string $cls = 'butAction') use ($self, $slug, $id): string {
		return '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="'.$act.'">'.$fieldsHtml.'<input type="submit" class="'.$cls.'" value="'.dol_escape_htmltag($button).'"></form> ';
	};
	global $langs;
	$status = (int) $obj->status;
	if ($obj->can($user, 'write')) {
		if (!$obj->isFrozen() && $status !== 9) {
			print '<a class="butAction" href="'.dol_escape_htmltag($self.'?object='.urlencode($slug).'&id='.$id.'&action=edit').'">'.$langs->trans('Modify').'</a> ';
		}
		if ($obj->approvable && $obj->hasReviewStep && $status === 0) {
			print $mini('submit', $langs->trans('BeezicmsSubmit'));
		}
		if ($obj->versioned && in_array($status, array(2, 3), true)) {
			print $mini('newversion', $langs->trans('BeezicmsNewVersion'));
		}
		if ($obj->reviewable && $status !== 9) {
			print $mini('markreviewed', $langs->trans('BeezicmsMarkReviewedButton'), '<input type="text" class="flat" name="comment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsComment')).'"> ');
		}
		if (!$obj->approvable && $status === 9) {
			print $mini('reactivate', $langs->trans('BeezicmsReactivate'), '<input type="text" class="flat" required name="reason" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsReason')).'"> ');
		}
	}
	if ($obj->approvable && $status === $obj->approveFrom && $obj->can($user, 'approve')) {
		$selfWarn = ((int) $obj->fk_user_creat === (int) $user->id) ? '<span class="warning">'.$langs->trans('BeezicmsApprovalSelfWarning').'</span> <input type="text" class="flat minwidth200" name="justification" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsJustification')).'"> ' : '';
		print $mini('approve', $langs->trans('BeezicmsApprove'), '<input type="text" class="flat" name="comment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsComment')).'"> '.$selfWarn);
	}
	if ($status !== 9 && $obj->can($user, $obj->approvable ? 'approve' : 'write')) {
		print $mini('withdraw', $langs->trans($obj->approvable ? 'BeezicmsWithdraw' : 'BeezicmsArchive'), '<input type="text" class="flat" required name="reason" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsReason')).'"> ', 'butActionDelete');
	}
	if ($status === 0 && $obj->can($user, 'delete')) {
		print $mini('delete', $langs->trans('Delete'), '<input type="text" class="flat" required name="reason" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsReason')).'"> ', 'butActionDelete');
	}
	if (in_array($slug, array('soa', 'audit', 'mreview', 'aiia'), true) && $obj->can($user, 'read')) {
		print $mini('buildpdf', $langs->trans('BeezicmsPdfGenerate'));
		print $mini('buildpdf', $langs->trans('BeezicmsOdtGenerate'), '<input type="hidden" name="format" value="odt">');
	}
	foreach ($obj->workflowActions($user) as $wa) {
		$fieldsHtml = '<input type="hidden" name="wf" value="'.dol_escape_htmltag($wa['action']).'">';
		foreach ($wa['fields'] as $wf) {
			$ph = dol_escape_htmltag($langs->trans($wf[2]));
			if ($wf[1] === 'date') {
				$fieldsHtml .= $form->selectDate(dol_now(), $wf[0], 0, 0, 0, '', 1, 0).' ';
			} elseif ($wf[1] === 'check') {
				$fieldsHtml .= '<label class="inline-block"><input type="checkbox" name="'.$wf[0].'" value="1"> '.$ph.'</label> ';
			} elseif ($wf[1] === 'select') {
				$fieldsHtml .= '<select class="flat" name="'.$wf[0].'"'.(!empty($wf[3]) ? ' required' : '').'><option value="">'.$ph.'</option>';
				foreach ((array) ($wf[4] ?? array()) as $code => $key) {
					$fieldsHtml .= '<option value="'.dol_escape_htmltag((string) $code).'">'.dol_escape_htmltag($langs->trans((string) $key)).'</option>';
				}
				$fieldsHtml .= '</select> ';
			} else {
				$fieldsHtml .= '<input type="text" class="flat" name="'.$wf[0].'"'.(!empty($wf[3]) ? ' required' : '').' placeholder="'.$ph.'"> ';
			}
		}
		print $mini('wf', $langs->trans($wa['label']), $fieldsHtml, $wa['css']);
	}
	print '</div>';
} elseif ($tab === 'links' && $slug === 'risk') {
	print beezicmsHelp('BeezicmsHelp_tab_links');
	$writable = $obj->can($user, 'write') && !$obj->isFrozen() && (int) $obj->status !== 9;
	print load_fiche_titre($langs->trans('BeezicmsRiskAssets'), '', '');
	$linked = array_map(static function ($x) {
		return $x['id'];
	}, $obj->getAssets());
	print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="risk"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="setassets">';
	$r = $db->query("SELECT rowid, ref, label FROM ".MAIN_DB_PREFIX."beezicms_asset WHERE entity IN (".getEntity('beezicms_asset').") AND status <> 9 ORDER BY ref".$db->plimit(300));
	$n = 0;
	while ($r && ($o = $db->fetch_object($r))) {
		$n++;
		print '<label class="inline-block marginrightonly"><input type="checkbox" name="assets[]" value="'.(int) $o->rowid.'"'.(in_array((int) $o->rowid, $linked, true) ? ' checked' : '').($writable ? '' : ' disabled').'> '.dol_escape_htmltag($o->ref.' '.dol_trunc((string) $o->label, 40)).'</label> ';
	}
	if ($n === 0) {
		print '<span class="opacitymedium">'.$langs->trans('BeezicmsNoAssets').'</span>';
	}
	if ($writable && $n > 0) {
		print ' <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
	}
	print '</form><br>';
	print load_fiche_titre($langs->trans('BeezicmsRiskControls'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsStandard').'</th><th>'.$langs->trans('BeezicmsKey').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsRole').'</th><th></th></tr>';
	foreach ($obj->getControls() as $c) {
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($c['standard']).'</td><td>'.dol_escape_htmltag($c['key']).'</td><td>'.dol_escape_htmltag(beezicmsRequirementTitle($db, $c['req'], $c['title'], (string) $langs->defaultlang)).'</td><td>'.$langs->trans($c['role'] === 'existing' ? 'BeezicmsRoleExisting' : 'BeezicmsRolePlanned').'</td><td class="right">';
		if ($writable) {
			print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="risk"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="removecontrol"><input type="hidden" name="link" value="'.(int) $c['link'].'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsLinkRemove')).'"></form>';
		}
		print '</td></tr>';
	}
	print '</table></div>';
	if ($writable) {
		$stds = array();
		$r = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND has_soa = 1 AND status <> 9 ORDER BY code, edition");
		while ($r && ($o = $db->fetch_object($r))) {
			$stds[(int) $o->rowid] = $o->code.' '.$o->edition;
		}
		print '<br><form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="risk"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addcontrol"><select name="standard" class="flat">';
		foreach ($stds as $sid => $label) {
			print '<option value="'.$sid.'">'.dol_escape_htmltag($label).'</option>';
		}
		print '</select> <input type="text" class="flat width100" required name="req_key" placeholder="A.8.13"> <select name="role" class="flat"><option value="planned">'.$langs->trans('BeezicmsRolePlanned').'</option><option value="existing">'.$langs->trans('BeezicmsRoleExisting').'</option></select> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsLinkAdd')).'"></form>';
	}
	print '</div>';
} elseif ($tab === 'files' && $obj->hasFiles) {
	print beezicmsHelp('BeezicmsHelp_tab_files');
	$bf = new BeezicmsFiles($db);
	$writable = $obj->can($user, 'write') && !$obj->isFrozen() && (int) $obj->status !== 9;
	$mismatch = array();
	foreach ($bf->verify($obj) as $b) {
		$mismatch[$b['name']] = $b['problem'];
	}
	if ($mismatch) {
		print '<div class="error">'.$langs->trans('BeezicmsSealMismatch').'</div>';
	}
	if (!empty($obj->external_uri)) {
		print '<div class="info">'.$langs->trans('BeezicmsField_source_uri').': '.beezicmsFieldValue($db, array('label' => 'BeezicmsField_source_uri', 'input' => 'text'), $obj->external_uri).'</div><br>';
	}
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Filename').'</th><th class="right">'.$langs->trans('Size').'</th><th>SHA-256</th><th>'.$langs->trans('BeezicmsSeal').'</th><th></th></tr>';
	$list = $bf->listFiles($obj);
	foreach ($list as $f) {
		print '<tr class="oddeven"><td><a href="'.dol_escape_htmltag(BeezicmsFiles::downloadUrl($obj, $f['name'])).'">'.dol_escape_htmltag($f['name']).'</a></td><td class="right">'.dol_print_size($f['size'], 1, 1).'</td><td class="small" title="'.dol_escape_htmltag($f['sha256']).'">'.dol_escape_htmltag(substr($f['sha256'], 0, 16)).'…</td><td>';
		if ($f['sealed']) {
			print isset($mismatch[$f['name']]) ? '<span class="badge badge-status8">'.$langs->trans('BeezicmsSealChanged').'</span>' : '<span class="badge badge-status4">'.$langs->trans('BeezicmsSealed').'</span>';
		}
		print '</td><td class="right">';
		if ($writable && !$f['sealed']) {
			print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="delfile"><input type="hidden" name="filename" value="'.dol_escape_htmltag($f['name']).'"><input type="text" class="flat" required name="reason" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsReason')).'"> <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Delete')).'"></form>';
		}
		print '</td></tr>';
	}
	foreach ($mismatch as $name => $problem) {
		if ($problem === 'missing') {
			print '<tr class="oddeven"><td>'.dol_escape_htmltag($name).'</td><td></td><td></td><td><span class="badge badge-status8">'.$langs->trans('BeezicmsSealMissing').'</span></td><td></td></tr>';
		}
	}
	if (!$list && !$mismatch) {
		print '<tr><td colspan="5" class="opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	print '</table></div>';
	if ($writable) {
		print '<br><form method="POST" enctype="multipart/form-data" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="upload"><input type="file" name="userfile" required> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsFileAdd')).'"></form>';
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsFilesSealHelp').'</div>';
	} else {
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsFilesReadOnly').'</div>';
	}
} elseif ($tab === 'evidence') {
	print beezicmsHelp('BeezicmsHelp_tab_evidence');
	$writable = $obj->can($user, 'write');
	$tags = $obj->getStandards();
	print load_fiche_titre($langs->trans('BeezicmsStandardsServed'), '', '');
	print '<div class="opacitymedium">'.$langs->trans('BeezicmsStandardsServedHelp').'</div><br>';
	$stds = array();
	$r = $db->query("SELECT rowid, code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND is_pseudo = 0 AND status <> 9 ORDER BY code, edition");
	while ($r && ($o = $db->fetch_object($r))) {
		$stds[(int) $o->rowid] = $o->code.' '.$o->edition;
	}
	print '<form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="settags">';
	foreach ($stds as $sid => $label) {
		print '<label class="inline-block marginrightonly"><input type="checkbox" name="standards[]" value="'.$sid.'"'.(in_array($sid, $tags, true) ? ' checked' : '').($writable && !$obj->isFrozen() ? '' : ' disabled').'> '.dol_escape_htmltag($label).'</label> ';
	}
	if ($writable && !$obj->isFrozen()) {
		print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
	}
	print '</form>'.($tags ? '' : '<div class="opacitymedium">'.$langs->trans('BeezicmsAllActiveStandards').'</div>').'<br>';

	print load_fiche_titre($langs->trans('BeezicmsEvidenceOf'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('BeezicmsStandard').'</th><th>'.$langs->trans('BeezicmsKey').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('BeezicmsOrigin').'</th><th></th></tr>';
	foreach ($obj->getEvidence() as $e) {
		print '<tr class="oddeven"><td>'.dol_escape_htmltag($e['standard']).'</td><td>'.dol_escape_htmltag($e['key']).'</td><td>'.dol_escape_htmltag(beezicmsRequirementTitle($db, $e['req'], $e['title'], (string) $langs->defaultlang)).'</td><td>'.$langs->trans($e['mode'] === 'manual' ? 'BeezicmsLinkManual' : 'BeezicmsLinkDefault').'</td><td class="right">';
		if ($writable) {
			$act = $e['mode'] === 'manual' ? 'removelink' : 'excludelink';
			print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="'.$act.'"><input type="hidden" name="link" value="'.(int) $e['link'].'"><input type="hidden" name="req" value="'.(int) $e['req'].'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans($e['mode'] === 'manual' ? 'BeezicmsLinkRemove' : 'BeezicmsLinkExclude')).'"></form>';
		}
		print '</td></tr>';
	}
	// exclusions, to lift
	$r = $db->query("SELECT l.rowid, l.fk_requirement, r.req_key, s.code, s.edition FROM ".MAIN_DB_PREFIX."beezicms_evidence_link l INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = l.fk_requirement INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard WHERE l.entity = ".(int) $conf->entity." AND l.object_type = '".$db->escape((string) $obj->element)."' AND l.object_id = ".$id." AND l.link_mode = 'excluded'");
	while ($r && ($o = $db->fetch_object($r))) {
		print '<tr class="oddeven opacitymedium"><td>'.dol_escape_htmltag($o->code.' '.$o->edition).'</td><td>'.dol_escape_htmltag((string) $o->req_key).'</td><td></td><td>'.$langs->trans('BeezicmsLinkExcluded').'</td><td class="right">';
		if ($writable) {
			print '<form method="POST" class="inline-block" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="removelink"><input type="hidden" name="link" value="'.(int) $o->rowid.'"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('BeezicmsLinkRestore')).'"></form>';
		}
		print '</td></tr>';
	}
	print '</table></div>';
	if ($writable) {
		print '<br><form method="POST" action="'.dol_escape_htmltag($self).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="object" value="'.dol_escape_htmltag($slug).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="addlink">';
		print '<select name="standard" class="flat">';
		foreach ($stds + array() as $sid => $label) {
			print '<option value="'.$sid.'">'.dol_escape_htmltag($label).'</option>';
		}
		print '</select> <input type="text" class="flat width100" required name="req_key" placeholder="A.8.13"> <input type="text" class="flat minwidth200" name="comment" placeholder="'.dol_escape_htmltag($langs->trans('BeezicmsComment')).'"> <input type="submit" class="button" value="'.dol_escape_htmltag($langs->trans('BeezicmsLinkAdd')).'"></form>';
	}
} else {
	print beezicmsHelp('BeezicmsHelp_tab_history');
	if (!$user->hasRight('beezicms', 'trail', 'read')) {
		print '<div class="opacitymedium">'.$langs->trans('BeezicmsHistoryNoRight').'</div>';
	} else {
		$r = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND object_type = '".$db->escape((string) $obj->element)."' AND object_id = ".$id." ORDER BY seq DESC".$db->plimit(200));
		print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><th>#</th><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('BeezicmsEvent').'</th><th>'.$langs->trans('User').'</th><th>'.$langs->trans('BeezicmsChanges').'</th></tr>';
		while ($r && ($o = $db->fetch_object($r))) {
			print '<tr class="oddeven"><td>'.(int) $o->seq.'</td><td class="nowrap">'.dol_print_date((int) strtotime($o->date_event_utc.' UTC'), 'dayhoursec').'</td><td>'.dol_escape_htmltag((string) $o->event_code).'</td><td>'.dol_escape_htmltag((string) $o->user_login).'</td><td>';
			foreach ((array) ($o->diff_json ? json_decode((string) $o->diff_json, true) : array()) as $d) {
				if (is_array($d)) {
					print '<div><span class="opacitymedium">'.dol_escape_htmltag((string) ($d['field'] ?? '')).':</span> '.dol_escape_htmltag(dol_trunc((string) ($d['old'] ?? ''), 80)).' → '.dol_escape_htmltag(dol_trunc((string) ($d['new'] ?? ''), 80)).'</div>';
				}
			}
			if ($o->reason) {
				print '<div class="opacitymedium">'.$langs->trans('BeezicmsReason').': '.dol_escape_htmltag((string) $o->reason).'</div>';
			}
			print '</td></tr>';
		}
		print '</table></div>';
	}
}
if ($tab !== 'card') {
	print '</div>';
}

beezicmsHelpToggle();
llxFooter();
$db->close();
