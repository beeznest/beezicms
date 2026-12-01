<?php
declare(strict_types=1);

/**
 * \file    test/cli/aichecklist_check.php
 * \ingroup beezicms
 * \brief   AI systems and impact assessments (spec 6.7, AI1, AI2, AI4) and audit checklists (spec 6.9) against a real database.
 *          Runs in a transaction rolled back.
 * Usage: php test/cli/aichecklist_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsaisystem.class.php';
require_once __DIR__.'/../../class/beezicmsaiia.class.php';
require_once __DIR__.'/../../class/beezicmsaudit.class.php';
require_once __DIR__.'/../../class/beezicmscatalog.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$day = 86400;
$now = dol_now();
$today = dol_mktime(12, 0, 0, (int) dol_print_date($now, '%m'), (int) dol_print_date($now, '%d'), (int) dol_print_date($now, '%Y'));
$P = MAIN_DB_PREFIX;
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$stub = static function (int $id, array $families) use ($db): User {
	$u = new User($db);
	$u->id = $id;
	$u->login = 'stub'.$id;
	$u->rights = new stdClass();
	$u->rights->beezicms = new stdClass();
	foreach ($families as $fam => $perms) {
		$u->rights->beezicms->$fam = new stdClass();
		foreach ($perms as $p) {
			$u->rights->beezicms->$fam->$p = 1;
		}
	}
	return $u;
};
$aiWriter = $stub(841, array('ai' => array('read', 'write')));
$aiApprover = $stub(842, array('ai' => array('read', 'write', 'approve')));
$reader = $stub(843, array('ai' => array('read'), 'audit' => array('read')));
$auditor = $stub(844, array('audit' => array('read', 'write')));
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';

beezicmsCliBegin();

// ================= AI1: the menus follow the standards
$cat = new BeezicmsCatalog($db);
$r = $db->query("SELECT rowid FROM ".$P."beezicms_standard WHERE entity = 0 AND has_ai_features = 1 ORDER BY rowid LIMIT 1");
$std = $r ? $db->fetch_object($r) : null;
$sid = $std ? (int) $std->rowid : 0;
beezicmsCliCheck('a standard with AI features exists in the catalog', $sid > 0);
$cat->setStandardStatus($sid, BeezicmsCatalog::STATUS_DRAFT, $user, 'test');
$cat->refreshAiFlag();
beezicmsCliCheck('AI1: with the AI standard in draft the AI flag is 0', getDolGlobalString('BEEZICMS_AI_ACTIVE') === '0');
$cat->setStandardStatus($sid, BeezicmsCatalog::STATUS_PLANNED, $user, 'test');
beezicmsCliCheck('AI1: with the AI standard planned the AI flag is 1', getDolGlobalString('BEEZICMS_AI_ACTIVE') === '1');
$cat->setStandardStatus($sid, BeezicmsCatalog::STATUS_ACTIVE, $user, 'test');
beezicmsCliCheck('AI1: with the AI standard active the AI flag stays 1', getDolGlobalString('BEEZICMS_AI_ACTIVE') === '1');
$cat->setStandardStatus($sid, BeezicmsCatalog::STATUS_WITHDRAWN, $user, 'test');
beezicmsCliCheck('AI1: with the AI standard withdrawn the AI flag is 0 again', getDolGlobalString('BEEZICMS_AI_ACTIVE') === '0');

// ================= multiselect field
$_POST['ai_roles'] = array('provider', 'bad value!', 'customer');
$ai = new BeezicmsAiSystem($db);
beezicmsCliCheck('a multiselect is read as a clean list of codes', beezicmsReadField('ai_roles', $ai->fields['ai_roles']) === 'provider,customer');
unset($_POST['ai_roles']);

// ================= AI systems
$s = new BeezicmsAiSystem($db);
$s->label = 'Chamilo AI helper: exercise generation';
$s->fk_user_owner = 841;
$s->ai_roles = 'provider,customer';
$sysId = $s->create($aiWriter);
beezicmsCliCheck('an AI system is created as proposed with an AIS reference ('.$s->ref.')', $sysId > 0 && (int) $s->status === 0 && strpos((string) $s->ref, 'AIS-') === 0);
beezicmsCliCheck('activating needs a description and a life cycle stage', $s->activate($aiWriter) < 0 && $s->error === 'BeezicmsErrorAiActivate');
$s->description = 'Generates exercises from a course outline';
$s->lifecycle_stage = 'operating';
$s->update($aiWriter);
beezicmsCliCheck('a reader cannot activate', $s->activate($reader) < 0 && $s->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the AI system is activated', $s->activate($aiWriter) > 0 && (int) $s->status === 1);
$ids = array_map(static fn ($o) => (int) $o->rowid, BeezicmsAiSystem::withoutAssessment($db));
beezicmsCliCheck('AI2: an active system without an approved impact assessment is flagged', in_array((int) $sysId, $ids, true) && !$s->hasApprovedAssessment());
beezicmsCliCheck('suspending needs a reason', $s->suspend($aiWriter, '') < 0 && $s->error === 'BeezicmsErrorReasonRequired');
beezicmsCliCheck('the AI system is suspended then resumed', $s->suspend($aiWriter, 'Provider incident') > 0 && (int) $s->status === 2 && $s->resume($aiWriter) > 0 && (int) $s->status === 1);

// ================= impact assessments
$a = new BeezicmsAiia($db);
$a->fk_aisystem = $sysId;
$aid = $a->create($aiWriter);
beezicmsCliCheck('an impact assessment is created in draft with an AIA reference', $aid > 0 && strpos((string) $a->ref, 'AIA-') === 0 && (int) $a->version === 1);
beezicmsCliCheck('an assessment for an unknown AI system is refused', (function () use ($db, $aiWriter) {
	$x = new BeezicmsAiia($db);
	$x->fk_aisystem = 99999999;
	return $x->create($aiWriter) < 0 && $x->error === 'BeezicmsErrorNotFound';
})());
beezicmsCliCheck('an incomplete assessment cannot be sent for review', $a->submit($aiWriter) < 0 && $a->error === 'BeezicmsErrorAiiaIncomplete');
$a->assessment_date = $today;
$a->affected_parties = 'Teachers and learners';
$a->impacts_individuals = 'Wrong exercises; exposure of a course text to the model provider';
$a->severity = 3;
$a->likelihood = 2;
$a->conclusion = 'Acceptable with human review of every generated exercise';
beezicmsCliCheck('the assessment is completed', $a->update($aiWriter) > 0);
beezicmsCliCheck('the assessment is sent for review', $a->submit($aiWriter) > 0 && (int) $a->status === 1);
beezicmsCliCheck('the writer cannot approve', $a->approve($aiWriter) < 0 && $a->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the assessment is approved and frozen', $a->approve($aiApprover) > 0 && $a->isFrozen());
$ids = array_map(static fn ($o) => (int) $o->rowid, BeezicmsAiSystem::withoutAssessment($db));
$s->fetch((int) $sysId);
beezicmsCliCheck('AI2: the system is no longer flagged once an assessment is approved', !in_array((int) $sysId, $ids, true) && $s->hasApprovedAssessment());
$v2 = $a->newVersion($aiWriter);
$a2 = new BeezicmsAiia($db);
$a2->fetch((int) $v2);
beezicmsCliCheck('a new version is created in draft with the content copied', $v2 > 0 && (int) $a2->version === 2 && $a2->affected_parties === 'Teachers and learners');
$a2->submit($aiWriter);
beezicmsCliCheck('the new version is approved and supersedes the previous one', $a2->approve($aiApprover) > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aiia WHERE fk_aisystem = ".(int) $sysId." AND status = 3") === 1);
beezicmsCliCheck('the system shows its assessments', count($s->assessments()) === 2);

// ================= AI4: clients
$db->query("INSERT INTO ".$P."societe (nom, entity, fournisseur, client, datec) VALUES ('AI-test School', ".(int) $conf->entity.", 0, 1, '".$db->idate($now)."')");
$soc = (int) $db->last_insert_id($P.'societe');
beezicmsCliCheck('AI4: a client is linked to the AI system', $s->setClient($aiWriter, $soc, true) === 1 && count($s->clients()) === 1);
beezicmsCliCheck('AI4: linking twice does nothing', $s->setClient($aiWriter, $soc, true) === 0);
beezicmsCliCheck('AI4: an unknown third party is refused', $s->setClient($aiWriter, 99999999, true) < 0 && $s->error === 'BeezicmsErrorNotFound');
$used = BeezicmsAiSystem::forThirdparty($db, $soc);
beezicmsCliCheck('AI4: the client card lists the AI system', count($used) === 1 && (int) $used[0]->rowid === (int) $sysId);
beezicmsCliCheck('AI4: a reader cannot link', $s->setClient($reader, $soc, false) < 0 && $s->error === 'BeezicmsErrorRights');
beezicmsCliCheck('AI4: the link can be removed', $s->setClient($aiWriter, $soc, false) === 1 && count($s->clients()) === 0);

// ================= audit checklist
$prog = BeezicmsRegistry::make('auditprog', $db);
$prog->label = 'Programme for checklist tests';
$prog->period_start = $today;
$prog->period_end = $today + 300 * $day;
$pid = $prog->create($user);
$aud = BeezicmsRegistry::make('audit', $db);
$aud->fk_auditprog = $pid;
$aud->label = 'Checklist audit';
$aud->scope = 'Hosting and support';
$aud->date_planned_start = $today + 10 * $day;
$aud->date_planned_end = $today + 12 * $day;
$aud->fk_user_lead = 844;
$aid2 = $aud->create($user);
beezicmsCliCheck('an audit is created for the checklist tests', $aid2 > 0);
$aud->fetch((int) $aid2);
beezicmsCliCheck('a reader cannot add a question', $aud->addCheck($reader, 'x') < 0 && $aud->error === 'BeezicmsErrorRights');
$q1 = $aud->addCheck($auditor, 'Is the backup restore tested?');
beezicmsCliCheck('a free question is added', $q1 > 0 && count($aud->checklist()) === 1);
$n = $aud->generateChecklist($auditor, 'clauses', array('standard' => 'HS', 'key' => '9'));
$list = $aud->checklist();
$keys = array();
foreach ($list as $c) {
	if ($c->req_key !== null) {
		$keys[] = (string) $c->req_key;
	}
}
beezicmsCliCheck('items are generated from the clauses at or under 9', $n > 3 && count($keys) === $n && in_array('9.2.1', $keys, true) && !in_array('9.2', $keys, true) && count(array_filter($keys, static fn ($k) => $k === '9' || strpos($k, '9.') === 0)) === $n);
beezicmsCliCheck('the generated question is a neutral prompt with the key and the paraphrased title', strpos((string) $list[1]->question, '9') !== false && strpos((string) $list[1]->question, (string) $list[1]->req_title) !== false);
$again = $aud->generateChecklist($auditor, 'clauses', array('standard' => 'HS', 'key' => '9'));
beezicmsCliCheck('generating again adds nothing', $again === 0);
beezicmsCliCheck('generating without a clause key is refused', $aud->generateChecklist($auditor, 'clauses', array('standard' => 'HS', 'key' => '')) < 0 && $aud->error === 'BeezicmsErrorChecklistParams');
$r = $db->query("SELECT rowid FROM ".$P."beezicms_standard WHERE entity = 0 AND code = 'ISO27001' LIMIT 1");
$iso = (int) $db->fetch_object($r)->rowid;
$s1 = $aud->generateChecklist($auditor, 'sample', array('standard' => $iso, 'count' => 5, 'seed' => 'abc'));
beezicmsCliCheck('a sample of 5 controls is added', $s1 === 5);
$aud2 = BeezicmsRegistry::make('audit', $db);
$aud2->fk_auditprog = $pid;
$aud2->label = 'Second audit';
$aud2->scope = 'Scope';
$aud2->date_planned_start = $today + 20 * $day;
$aud2->date_planned_end = $today + 21 * $day;
$aud2->fk_user_lead = 844;
$aud2->create($user);
$s2 = $aud2->generateChecklist($auditor, 'sample', array('standard' => $iso, 'count' => 5, 'seed' => 'abc'));
$same = array();
foreach ($aud->checklist() as $c) {
	if (strpos((string) $c->req_key, 'A.') === 0) {
		$same[] = $c->req_key;
	}
}
$other = array();
foreach ($aud2->checklist() as $c) {
	$other[] = $c->req_key;
}
sort($same);
sort($other);
beezicmsCliCheck('the same seed gives the same sample', $s2 === 5 && $same === $other);
$aud3 = BeezicmsRegistry::make('audit', $db);
$aud3->fk_auditprog = $pid;
$aud3->label = 'Third audit';
$aud3->scope = 'Scope';
$aud3->date_planned_start = $today + 30 * $day;
$aud3->date_planned_end = $today + 31 * $day;
$aud3->fk_user_lead = 844;
$aud3->create($user);
$aud3->generateChecklist($auditor, 'sample', array('standard' => $iso, 'count' => 5, 'seed' => 'xyz'));
$third = array();
foreach ($aud3->checklist() as $c) {
	$third[] = $c->req_key;
}
sort($third);
beezicmsCliCheck('another seed gives another sample', $third !== $other);

// results, findings
$list = $aud->checklist();
$first = (int) $list[0]->rowid;
$second = (int) $list[1]->rowid;
$third = (int) $list[2]->rowid;
$changed = $aud->saveChecklist($auditor, array($first => array('result' => 'conform', 'evidence' => 'Restore test report of March'), $second => array('result' => 'nc_minor', 'evidence' => 'No record of the last review'), $third => array('result' => 'ofi', 'evidence' => '')));
beezicmsCliCheck('results and evidence are saved for the changed items', $changed === 3);
beezicmsCliCheck('saving the same values again changes nothing', $aud->saveChecklist($auditor, array($first => array('result' => 'conform', 'evidence' => 'Restore test report of March'))) === 0);
beezicmsCliCheck('an invalid result is refused', $aud->saveChecklist($auditor, array($first => array('result' => 'perfect', 'evidence' => 'x'))) < 0 && $aud->error === 'BeezicmsErrorCheckResult');
beezicmsCliCheck('a finding needs a result', (function () use ($aud, $auditor) {
	$l = $aud->checklist();
	return $aud->raiseFindingFromCheck($auditor, (int) $l[4]->rowid) < 0 && $aud->error === 'BeezicmsErrorCheckNoFinding';
})());
beezicmsCliCheck('the audit is in preparation (findings need it)', $aud->prepare($auditor) > 0 && (int) $aud->status === 1);
$aud->fk_user_lead = 844;
$fid = $aud->raiseFindingFromCheck($user, $second);
$f = new BeezicmsFinding($db);
$f->fetch((int) $fid);
beezicmsCliCheck('a nonconformity result raises a finding linked to the item', $fid > 0 && $f->finding_type === 'nc_minor' && (int) $f->fk_auditcheck === $second && strpos((string) $f->evidence, 'No record') !== false);
beezicmsCliCheck('the finding raised a nonconformity as usual', (int) $f->fk_nc > 0);
$byId = array();
foreach ($aud->checklist() as $c) {
	$byId[(int) $c->rowid] = $c;
}
beezicmsCliCheck('the checklist shows the finding count', (int) $byId[$second]->nfindings === 1 && (int) $byId[$first]->nfindings === 0);

// templates
$tpl = $aud->saveTemplate($auditor, 'Clause 9 and sample');
beezicmsCliCheck('the checklist is saved as a template', $tpl > 0 && count(BeezicmsAudit::templates($db)) >= 1);
beezicmsCliCheck('a template needs a name', $aud->saveTemplate($auditor, '') < 0 && $aud->error === 'BeezicmsErrorTemplateEmpty');
$aud4 = BeezicmsRegistry::make('audit', $db);
$aud4->fk_auditprog = $pid;
$aud4->label = 'Fourth audit';
$aud4->scope = 'Scope';
$aud4->date_planned_start = $today + 40 * $day;
$aud4->date_planned_end = $today + 41 * $day;
$aud4->fk_user_lead = 844;
$aud4->create($user);
$applied = $aud4->applyTemplate($auditor, (int) $tpl);
$items4 = $aud4->checklist();
$withResult = 0;
foreach ($items4 as $c) {
	$withResult += $c->result !== null && $c->result !== '' ? 1 : 0;
}
beezicmsCliCheck('applying the template adds the questions without the results', $applied === count($aud->checklist()) && count($items4) === $applied && $withResult === 0);
beezicmsCliCheck('applying the template twice adds only the free questions again', $aud4->applyTemplate($auditor, (int) $tpl) <= 1);

// frozen audit
$aud->fetch((int) $aid2);
$db->query("UPDATE ".$P."beezicms_audit SET status = 3 WHERE rowid = ".(int) $aid2);
$aud->fetch((int) $aid2);
beezicmsCliCheck('a reported audit refuses new questions and new results', $aud->addCheck($auditor, 'late') < 0 && $aud->error === 'BeezicmsErrorFrozen' && $aud->saveChecklist($auditor, array($first => array('result' => 'nc_major', 'evidence' => 'x'))) < 0);
beezicmsCliCheck('checklist actions wrote trail rows', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND object_type IN ('beezicms_auditcheck', 'beezicms_checklist_tpl', 'beezicms_aisystem', 'beezicms_aiia')") >= 40);
$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid ('.$v['count'].' rows)', $v['valid'] === true);
beezicmsCliFinish();
