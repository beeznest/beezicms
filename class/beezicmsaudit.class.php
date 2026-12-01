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
 * \file    class/beezicmsaudit.class.php
 * \ingroup beezicms
 * \brief   Internal audit (spec 6.9, clause 9.2): plan, scope and criteria, auditor and independence statement, findings, report.
 *          Status: 0 planned, 1 in preparation, 2 in progress, 3 reported (frozen), 4 closed (every finding handled), 9 cancelled.
 *          Checklists are phase 2 and not built yet.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';
require_once __DIR__.'/beezicmsfinding.class.php';
require_once __DIR__.'/beezicmsauditcheck.class.php';

/**
 * Audit plan and report.
 */
class BeezicmsAudit extends BeezicmsCommonObject
{
	public $element = 'beezicms_audit';
	public $table_element = 'beezicms_audit';
	public $picto = 'fa-clipboard-list';
	public $family = 'audit';
	public $refPrefix = 'AUD';
	public $hasFiles = true;
	public $initialStatus = 0;
	public $frozenStatuses = array(3, 4, 9);
	public $titleField = 'label';
	public $listFields = array('ref', 'fk_auditprog', 'label', 'date_planned_start', 'fk_user_lead', 'status');
	public $filterFields = array('fk_auditprog', 'audit_type', 'fk_user_lead');
	public $statusDefs = array(
		0 => array('BeezicmsStatusPlanned', 'status0'),
		1 => array('BeezicmsStatusInPreparation', 'status1'),
		2 => array('BeezicmsStatusInProgress', 'status3'),
		3 => array('BeezicmsStatusReported', 'status4'),
		4 => array('BeezicmsStatusClosed', 'status6'),
		9 => array('BeezicmsStatusCancelled', 'status9'),
	);
	public $transitions = array(0 => array(1, 2, 9), 1 => array(2, 9), 2 => array(3, 9), 3 => array(4), 4 => array(), 9 => array());

	/** @var int|string|null */
	public $fk_auditprog;
	/** @var string|null */
	public $audit_type;
	/** @var string|null */
	public $label;
	/** @var string|null */
	public $scope;
	/** @var string|null */
	public $criteria;
	/** @var int|string|null */
	public $date_planned_start;
	/** @var int|string|null */
	public $date_planned_end;
	/** @var int|string|null */
	public $date_actual_start;
	/** @var int|string|null */
	public $date_actual_end;
	/** @var int|string|null */
	public $fk_user_lead;
	/** @var string|null */
	public $external_auditor_name;
	/** @var int|string|null */
	public $fk_soc_auditor;
	/** @var string|null */
	public $auditees;
	/** @var string|null */
	public $independence_statement;
	/** @var int|string|null */
	public $independence_warning;
	/** @var string|null */
	public $summary;
	/** @var string|null */
	public $conclusion;
	/** @var int|string|null */
	public $fk_user_report_to;
	/** @var int|string|null */
	public $date_report;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$types = array('internal' => 'BeezicmsAuditInternal', 'external_internal' => 'BeezicmsAuditExternalInternal', 'supplier' => 'BeezicmsAuditSupplier', 'certification' => 'BeezicmsAuditCertification');
		return array(
			'fk_auditprog' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_auditprog', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'object', 'objtable' => 'beezicms_auditprog', 'required' => 1),
			'audit_type' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_audit_type', 'enabled' => 1, 'position' => 25, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => $types, 'default' => 'internal'),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'scope' => array('type' => 'text', 'label' => 'BeezicmsField_audit_scope', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'required' => 1),
			'criteria' => array('type' => 'text', 'label' => 'BeezicmsField_criteria_audit', 'enabled' => 1, 'position' => 41, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'date_planned_start' => array('type' => 'date', 'label' => 'BeezicmsField_date_planned_start', 'enabled' => 1, 'position' => 50, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'date_planned_end' => array('type' => 'date', 'label' => 'BeezicmsField_date_planned_end', 'enabled' => 1, 'position' => 51, 'notnull' => 1, 'visible' => 1, 'input' => 'date', 'required' => 1),
			'date_actual_start' => array('type' => 'date', 'label' => 'BeezicmsField_date_actual_start', 'enabled' => 1, 'position' => 52, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'date_actual_end' => array('type' => 'date', 'label' => 'BeezicmsField_date_actual_end', 'enabled' => 1, 'position' => 53, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'fk_user_lead' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_lead', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user'),
			'external_auditor_name' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_external_auditor_name', 'enabled' => 1, 'position' => 61, 'notnull' => 0, 'visible' => 3, 'input' => 'text'),
			'fk_soc_auditor' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_soc_auditor', 'enabled' => 1, 'position' => 62, 'notnull' => -1, 'visible' => 3, 'input' => 'thirdparty'),
			'auditees' => array('type' => 'text', 'label' => 'BeezicmsField_auditees', 'enabled' => 1, 'position' => 63, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'independence_statement' => array('type' => 'text', 'label' => 'BeezicmsField_independence_statement', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'independence_warning' => array('type' => 'smallint', 'label' => 'BeezicmsField_independence_warning', 'enabled' => 1, 'position' => 71, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'yesno', 'default' => '0'),
			'summary' => array('type' => 'text', 'label' => 'BeezicmsField_summary', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'conclusion' => array('type' => 'text', 'label' => 'BeezicmsField_conclusion', 'enabled' => 1, 'position' => 81, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_report_to' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_report_to', 'enabled' => 1, 'position' => 82, 'notnull' => -1, 'visible' => 3, 'input' => 'user'),
			'date_report' => array('type' => 'date', 'label' => 'BeezicmsField_date_report', 'enabled' => 1, 'position' => 83, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	/**
	 * Impartiality (spec 6.9, clause 9.2.2): the warning is on when the lead auditor owns a process, a document, a risk or an open
	 * action of the management system. It is recomputed on every save.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		$this->independence_warning = $this->computeIndependenceWarning() ? 1 : 0;
	}

	/**
	 * @return bool
	 */
	public function computeIndependenceWarning(): bool
	{
		$lead = (int) $this->fk_user_lead;
		if ($lead <= 0) {
			return false;
		}
		$checks = array(
			array('beezicms_process', 'status = 1'),
			array('beezicms_doc', 'status <> 9'),
			array('beezicms_risk', 'status <> 9'),
			array('beezicms_action', 'status IN (0, 1)'),
		);
		foreach ($checks as $c) {
			$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX.$c[0]." WHERE fk_user_owner = ".$lead." AND ".$c[1]." AND entity IN (".getEntity($c[0]).")");
			$o = $r ? $this->db->fetch_object($r) : null;
			if ($o && (int) $o->n > 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The planned end must not be before the start.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		return ((int) $this->date_planned_end < (int) $this->date_planned_start) ? 'BeezicmsErrorPeriod' : '';
	}

	/**
	 * @return list<object> Findings of the audit
	 */
	public function findings(): array
	{
		$out = array();
		$r = $this->db->query("SELECT rowid, finding_type, statement, status, fk_nc FROM ".MAIN_DB_PREFIX."beezicms_finding WHERE fk_audit = ".(int) $this->id." ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Records a finding (the audit must be in preparation or in progress). A nonconformity finding raises a nonconformity.
	 *
	 * @param  User   $user      User (right write)
	 * @param  string $type      nc_major, nc_minor, observation, ofi or positive
	 * @param  string $statement Statement
	 * @param  string $evidence  Evidence
	 * @param  int    $reqId     Requirement concerned, 0 for none
	 * @return int               Id of the finding, or -1
	 */
	public function addFinding($user, string $type, string $statement, string $evidence = '', int $reqId = 0, int $checkId = 0)
	{
		$f = new BeezicmsFinding($this->db);
		$f->fk_auditcheck = $checkId > 0 ? $checkId : null;
		$f->fk_audit = (int) $this->id;
		$f->finding_type = $type;
		$f->statement = $statement;
		$f->evidence = trim($evidence) !== '' ? trim($evidence) : null;
		$f->fk_requirement = $reqId > 0 ? $reqId : null;
		$id = $f->create($user);
		return $id < 0 ? $this->fail($f->error) : $id;
	}

	/**
	 * Preparation of the audit.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function prepare($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		return $this->changeStatus($user, 1, 'PREPARE');
	}

	/**
	 * Starts the audit (IA2): scope, criteria, an auditor and the independence statement are required; when the lead auditor owns
	 * something in the system the user must confirm, and the confirmation is written to the trail.
	 *
	 * @param  User $user               User (right write)
	 * @param  bool $confirmIndependence Confirms the independence warning
	 * @return int
	 */
	public function start($user, bool $confirmIndependence = false)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $this->scope) === '' || trim((string) $this->criteria) === '' || ((int) $this->fk_user_lead <= 0 && trim((string) $this->external_auditor_name) === '') || trim((string) $this->independence_statement) === '') {
			return $this->fail('BeezicmsErrorAuditStart');
		}
		$warn = $this->computeIndependenceWarning();
		if ($warn && !$confirmIndependence) {
			return $this->fail('BeezicmsErrorAuditIndependence');
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$this->pendingColumnsSql = ", date_actual_start = '".$this->db->idate($today)."', independence_warning = ".($warn ? 1 : 0);
		$extra = $warn ? array(array('field' => 'independence_warning_confirmed', 'old' => null, 'new' => 1)) : array();
		return $this->changeStatus($user, 2, 'START', '', $extra);
	}

	/**
	 * Reports the audit: the conclusion is required; the audit and its findings are frozen (IA4).
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function report($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $this->conclusion) === '') {
			return $this->fail('BeezicmsErrorAuditConclusion');
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$this->pendingColumnsSql = ", date_report = '".$this->db->idate($today)."', date_actual_end = COALESCE(date_actual_end, '".$this->db->idate($today)."')";
		return $this->changeStatus($user, 3, 'REPORT');
	}

	/**
	 * Closes the audit when every finding is handled or withdrawn (IA5).
	 *
	 * @param  User $user User (right approve)
	 * @return int
	 */
	public function close($user)
	{
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		foreach ($this->findings() as $f) {
			if (!in_array((int) $f->status, array(2, 9), true)) {
				return $this->fail('BeezicmsErrorAuditFindingsOpen');
			}
		}
		return $this->changeStatus($user, 4, 'CLOSE');
	}

	/**
	 * Cancelling needs a reason and is possible until the audit is reported.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function withdraw($user, $reason)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, 9, 'CANCEL', (string) $reason);
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		$w = $this->can($user, 'write');
		if ($w && $st === 0) {
			$out[] = array('action' => 'prepare', 'label' => 'BeezicmsAuditPrepare', 'css' => 'butAction', 'fields' => array());
		}
		if ($w && in_array($st, array(0, 1), true)) {
			$out[] = array('action' => 'start', 'label' => 'BeezicmsAuditStart', 'css' => 'butAction', 'fields' => $this->computeIndependenceWarning() ? array(array('confirm', 'check', 'BeezicmsAuditIndependenceConfirm', 0)) : array());
		}
		if ($w && $st === 2) {
			$out[] = array('action' => 'report', 'label' => 'BeezicmsAuditReport', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 3 && $this->can($user, 'approve')) {
			$out[] = array('action' => 'close', 'label' => 'BeezicmsAuditClose', 'css' => 'butAction', 'fields' => array());
		}
		return $out;
	}

	/**
	 * @param  string              $action Action
	 * @param  User                $user   User
	 * @param  array<string,mixed> $args   Values
	 * @return int
	 */
	public function runWorkflow(string $action, $user, array $args)
	{
		switch ($action) {
			case 'prepare':
				return $this->prepare($user);
			case 'start':
				return $this->start($user, !empty($args['confirm']));
			case 'report':
				return $this->report($user);
			case 'close':
				return $this->close($user);
		}
		return parent::runWorkflow($action, $user, $args);
	}

	// ------------------------------------------------------------------ checklist (spec 6.9)

	/**
	 * @return list<object> Checklist items in order (rowid, fk_requirement, question, evidence_seen, result, req_key, req_title, nfindings)
	 */
	public function checklist(): array
	{
		$out = array();
		$r = $this->db->query("SELECT c.rowid, c.fk_requirement, c.question, c.evidence_seen, c.result, q.req_key, q.title AS req_title,"
			." (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_finding f WHERE f.fk_auditcheck = c.rowid) AS nfindings"
			." FROM ".MAIN_DB_PREFIX."beezicms_auditcheck c LEFT JOIN ".MAIN_DB_PREFIX."beezicms_requirement q ON q.rowid = c.fk_requirement"
			." WHERE c.fk_audit = ".(int) $this->id." AND c.entity IN (".getEntity('beezicms_audit').") ORDER BY c.position, c.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Adds one checklist item (a free question, or tied to a requirement).
	 *
	 * @param  User   $user     User (right write)
	 * @param  string $question Question
	 * @param  int    $reqId    Requirement id or 0
	 * @return int
	 */
	public function addCheck($user, string $question, int $reqId = 0)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$r = $this->db->query("SELECT COALESCE(MAX(position), 0) AS p FROM ".MAIN_DB_PREFIX."beezicms_auditcheck WHERE fk_audit = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		$c = new BeezicmsAuditCheck($this->db);
		$c->fk_audit = (int) $this->id;
		$c->fk_requirement = $reqId > 0 ? $reqId : null;
		$c->question = trim($question);
		$c->position = (int) ($o->p ?? 0) + 10;
		$id = $c->create($user);
		return $id < 0 ? $this->fail($c->error) : $id;
	}

	/**
	 * Generates checklist items from the catalog (spec 6.9). The question is a neutral prompt built from the paraphrased title,
	 * never from standard text. Requirements already on the checklist are skipped.
	 * Modes: 'clauses' (params: standard code, default HS, and a clause key; every auditable clause at or under it), 'soa' (params:
	 * soa id; the controls marked applicable) and 'sample' (params: standard id, count, seed; a reproducible random sample of controls).
	 *
	 * @param  User                $user   User (right write)
	 * @param  string              $mode   clauses, soa or sample
	 * @param  array<string,mixed> $params Parameters of the mode
	 * @return int                         Number of items added, or -1
	 */
	public function generateChecklist($user, string $mode, array $params)
	{
		global $langs;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$sql = "SELECT r.rowid, r.req_key, r.title FROM ".MAIN_DB_PREFIX."beezicms_requirement r";
		if ($mode === 'clauses') {
			$code = preg_replace('/[^A-Za-z0-9]/', '', (string) ($params['standard'] ?? 'HS'));
			$key = $this->db->escape(trim((string) ($params['key'] ?? '')));
			if ($key === '') {
				return $this->fail('BeezicmsErrorChecklistParams');
			}
			$sql .= " JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard AND s.code = '".$this->db->escape($code)."' AND s.entity = 0"
				." WHERE r.entity = 0 AND r.kind = 'clause' AND r.auditable = 1 AND (r.req_key = '".$key."' OR r.req_key LIKE '".$this->db->escape(str_replace(array('%', '_'), array('\\%', '\\_'), trim((string) ($params['key'] ?? '')))).".%') ORDER BY r.position, r.rowid";
		} elseif ($mode === 'soa') {
			$soa = (int) ($params['soa'] ?? 0);
			$sql .= " JOIN ".MAIN_DB_PREFIX."beezicms_soaline l ON l.fk_requirement = r.rowid JOIN ".MAIN_DB_PREFIX."beezicms_soa so ON so.rowid = l.fk_soa"
				." WHERE r.entity = 0 AND l.fk_soa = ".$soa." AND l.applicable = 1 AND so.entity IN (".getEntity('beezicms_soa').") ORDER BY r.position, r.rowid";
		} elseif ($mode === 'sample') {
			$n = max(1, min(200, (int) ($params['count'] ?? 10)));
			$seed = $this->db->escape((string) ($params['seed'] ?? '1'));
			$sql .= " WHERE r.entity = 0 AND r.kind = 'control' AND r.fk_standard = ".(int) ($params['standard'] ?? 0)." ORDER BY MD5(CONCAT('".$seed."', '-', r.rowid)) LIMIT ".$n;
		} else {
			return $this->fail('BeezicmsErrorChecklistParams');
		}
		$reqs = array();
		$res = $this->db->query($sql);
		while ($res && ($o = $this->db->fetch_object($res))) {
			$reqs[] = $o;
		}
		$have = array();
		foreach ($this->checklist() as $c) {
			if ((int) $c->fk_requirement > 0) {
				$have[(int) $c->fk_requirement] = true;
			}
		}
		$locale = (string) $langs->defaultlang;
		$this->db->begin();
		$added = 0;
		foreach ($reqs as $q) {
			if (isset($have[(int) $q->rowid])) {
				continue;
			}
			$title = beezicmsRequirementTitle($this->db, (int) $q->rowid, (string) $q->title, $locale);
			$id = $this->addCheck($user, $langs->trans('BeezicmsAuditCheckPrompt', (string) $q->req_key, $title), (int) $q->rowid);
			if ($id < 0) {
				$this->db->rollback();
				return -1;
			}
			$added++;
		}
		$this->db->commit();
		return $added;
	}

	/**
	 * Saves the results and the evidence seen of the checklist items in one go (only the changed ones are written).
	 *
	 * @param  User                                    $user  User (right write)
	 * @param  array<int,array{result:string,evidence:string}> $items Item id => values
	 * @return int                                     Number of items changed, or -1
	 */
	public function saveChecklist($user, array $items)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$this->db->begin();
		$n = 0;
		foreach ($this->checklist() as $row) {
			if (!isset($items[(int) $row->rowid])) {
				continue;
			}
			$new = $items[(int) $row->rowid];
			$result = trim((string) ($new['result'] ?? ''));
			$evidence = trim((string) ($new['evidence'] ?? ''));
			if ($result === (string) $row->result && $evidence === trim((string) $row->evidence_seen)) {
				continue;
			}
			$c = new BeezicmsAuditCheck($this->db);
			if ($c->fetch((int) $row->rowid) <= 0) {
				continue;
			}
			$c->result = $result !== '' ? $result : null;
			$c->evidence_seen = $evidence !== '' ? $evidence : null;
			if ($c->update($user) < 0) {
				$this->db->rollback();
				return $this->fail($c->error);
			}
			$n++;
		}
		$this->db->commit();
		return $n;
	}

	/**
	 * Raises a finding from a checklist item (a nonconformity result raises the nonconformity as for any finding).
	 *
	 * @param  User   $user      User (right write)
	 * @param  int    $checkId   Checklist item
	 * @param  string $statement Statement (empty = taken from the question)
	 * @return int               Finding id, or -1
	 */
	public function raiseFindingFromCheck($user, int $checkId, string $statement = '')
	{
		$c = new BeezicmsAuditCheck($this->db);
		if ($c->fetch($checkId) <= 0 || (int) $c->fk_audit !== (int) $this->id) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$map = array('nc_major' => 'nc_major', 'nc_minor' => 'nc_minor', 'observation' => 'observation', 'ofi' => 'ofi', 'conform' => 'positive');
		if (!isset($map[(string) $c->result])) {
			return $this->fail('BeezicmsErrorCheckNoFinding');
		}
		return $this->addFinding($user, $map[(string) $c->result], trim($statement) !== '' ? trim($statement) : (string) $c->question, (string) $c->evidence_seen, (int) $c->fk_requirement, $checkId);
	}

	/**
	 * @param  DoliDB $db Database
	 * @return list<object> Reusable checklist templates (rowid, label, nitems)
	 */
	public static function templates(DoliDB $db): array
	{
		$out = array();
		$r = $db->query("SELECT t.rowid, t.label, (SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."beezicms_checklist_tpl_item i WHERE i.fk_tpl = t.rowid) AS nitems FROM ".MAIN_DB_PREFIX."beezicms_checklist_tpl t WHERE t.entity IN (".getEntity('beezicms_audit').") AND t.status = 1 ORDER BY t.label");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * Saves the current checklist (questions and requirements, not the results) as a reusable template, with a trail row.
	 *
	 * @param  User   $user  User (right write)
	 * @param  string $label Name of the template
	 * @return int           Template id, or -1
	 */
	public function saveTemplate($user, string $label)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$items = $this->checklist();
		if (trim($label) === '' || !$items) {
			return $this->fail('BeezicmsErrorTemplateEmpty');
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$now = "'".$this->db->idate(dol_now())."'";
		if (!$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_checklist_tpl (entity, label, date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", '".$this->db->escape(trim($label))."', ".$now.", ".(int) $user->id.", 1)")) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$tpl = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_checklist_tpl');
		$pos = 0;
		foreach ($items as $it) {
			$pos += 10;
			if (!$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_checklist_tpl_item (entity, fk_tpl, fk_requirement, question, position, date_creation, fk_user_creat, status) VALUES (".(int) $conf->entity.", ".$tpl.", ".((int) $it->fk_requirement > 0 ? (int) $it->fk_requirement : 'NULL').", '".$this->db->escape((string) $it->question)."', ".$pos.", ".$now.", ".(int) $user->id.", 1)")) {
				$this->db->rollback();
				return $this->fail('BeezicmsErrorDatabase');
			}
		}
		if ($audit->record($user, 'BEEZICMS_CHECKLIST_TPL_CREATE', 'beezicms_checklist_tpl', $tpl, trim($label), array(array('field' => 'items', 'old' => null, 'new' => count($items))), 'from '.$this->ref) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return $tpl;
	}

	/**
	 * Adds the items of a template to the checklist (requirements already present are skipped).
	 *
	 * @param  User $user User (right write)
	 * @param  int  $tpl  Template id
	 * @return int        Number of items added, or -1
	 */
	public function applyTemplate($user, int $tpl)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$r = $this->db->query("SELECT i.fk_requirement, i.question FROM ".MAIN_DB_PREFIX."beezicms_checklist_tpl_item i JOIN ".MAIN_DB_PREFIX."beezicms_checklist_tpl t ON t.rowid = i.fk_tpl WHERE i.fk_tpl = ".(int) $tpl." AND t.entity IN (".getEntity('beezicms_audit').") ORDER BY i.position, i.rowid");
		$rows = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$rows[] = $o;
		}
		if (!$rows) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$have = array();
		foreach ($this->checklist() as $c) {
			if ((int) $c->fk_requirement > 0) {
				$have[(int) $c->fk_requirement] = true;
			}
		}
		$this->db->begin();
		$n = 0;
		foreach ($rows as $o) {
			if ((int) $o->fk_requirement > 0 && isset($have[(int) $o->fk_requirement])) {
				continue;
			}
			if ($this->addCheck($user, (string) $o->question, (int) $o->fk_requirement) < 0) {
				$this->db->rollback();
				return -1;
			}
			$n++;
		}
		$this->db->commit();
		return $n;
	}
}
