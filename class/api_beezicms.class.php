<?php
/* Copyright (C) 2026 BeezNest Belgium SRL
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

use Luracast\Restler\RestException;

dol_include_once('/beezicms/lib/beezicms.lib.php');
dol_include_once('/beezicms/class/beezicmsregistry.class.php');
dol_include_once('/beezicms/class/beezicmsaudittrail.class.php');
dol_include_once('/beezicms/class/beezicmscatalog.class.php');
dol_include_once('/beezicms/class/beezicmsimporter.class.php');
dol_include_once('/beezicms/class/beezicmsaisystem.class.php');
dol_include_once('/beezicms/class/beezicmsexportpkg.class.php');
dol_include_once('/beezicms/class/beezicmsack.class.php');

/**
 * \file    class/api_beezicms.class.php
 * \ingroup beezicms
 * \brief   REST API of BeezICMS (spec 8.5). Base path: /api/index.php/beezicms/. Authentication by the DOLAPIKEY header: a Dolibarr
 *          API key that carries only the module rights a client (an integration, an MCP agent) may have. Every method checks the
 *          module right, filters by entity, refuses writes on frozen records (409) and writes the same audit trail rows as the pages,
 *          with the origin "api".
 */

/**
 * API class for BeezICMS
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class BeezicmsApi extends DolibarrApi
{
	/** @var array<string,string> Resource name => register slug */
	private const RESOURCES = array(
		'scopes' => 'scope', 'issues' => 'issue', 'parties' => 'party', 'processes' => 'process', 'documents' => 'doc', 'docversions' => 'docversion',
		'assets' => 'asset', 'risks' => 'risk', 'rtps' => 'rtp', 'soas' => 'soa', 'aisystems' => 'aisystem', 'aiimpacts' => 'aiia',
		'objectives' => 'objective', 'auditprogrammes' => 'auditprog', 'audits' => 'audit', 'findings' => 'finding',
		'nonconformities' => 'nc', 'actions' => 'action', 'mreviews' => 'mreview', 'roles' => 'role', 'competences' => 'competence',
		'trainings' => 'training', 'hrchecks' => 'hrcheck', 'suppliers' => 'supplier', 'incidents' => 'incident', 'changes' => 'change', 'legals' => 'legal',
	);

	/** @var list<string> Columns that a client never sets */
	private const PROTECTED = array('rowid', 'entity', 'ref', 'status', 'tms', 'date_creation', 'fk_user_creat', 'fk_user_modif', 'fk_user_approve', 'date_approve',
		'approval_comment', 'self_approved', 'self_approval_justification', 'import_key', 'last_main_doc', 'model_pdf', 'note_private');

	/**
	 * Constructor
	 *
	 * @url     GET /
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
		BeezicmsAuditTrail::$defaultOrigin = 'api';
		if (function_exists('beezicmsLoadLangs')) {
			beezicmsLoadLangs();
		}
	}

	// ------------------------------------------------------------------ helpers

	/**
	 * @param  string $resource Resource name
	 * @return BeezicmsCommonObject
	 * @throws RestException 404 Unknown resource
	 */
	private function make(string $resource)
	{
		$slug = self::RESOURCES[$resource] ?? '';
		$obj = $slug !== '' ? BeezicmsRegistry::make($slug, $this->db) : null;
		if ($obj === null) {
			throw new RestException(404, 'Unknown resource '.$resource);
		}
		return $obj;
	}

	/**
	 * Right check: 403 without the right.
	 *
	 * @param  BeezicmsCommonObject $obj  Object
	 * @param  string               $perm read, write, delete or approve
	 * @return void
	 * @throws RestException 403
	 */
	private function allow($obj, string $perm): void
	{
		if (!$obj->can(DolibarrApiAccess::$user, $perm)) {
			throw new RestException(403, 'Missing right beezicms/'.$obj->family.'/'.$perm);
		}
	}

	/**
	 * Turns an error key of a class into the right HTTP status.
	 *
	 * @param  BeezicmsCommonObject $obj Object that failed
	 * @return void
	 * @throws RestException
	 */
	private function failure($obj): void
	{
		global $langs;
		$key = (string) ($obj->error !== '' ? $obj->error : 'BeezicmsErrorDatabase');
		$msg = $key.': '.$langs->transnoentitiesnoconv($key);
		if ($key === 'BeezicmsErrorRights') {
			throw new RestException(403, $msg);
		}
		if ($key === 'BeezicmsErrorNotFound') {
			throw new RestException(404, $msg);
		}
		if (in_array($key, array('BeezicmsErrorFrozen', 'BeezicmsErrorBadTransition', 'BeezicmsErrorFileSealed', 'BeezicmsErrorIncidentClosed', 'BeezicmsErrorTrainingClosed', 'BeezicmsErrorIncidentHasNc'), true)) {
			throw new RestException(409, $msg);
		}
		throw new RestException($key === 'BeezicmsErrorDatabase' ? 503 : 422, $msg);
	}

	/**
	 * Output of a record: the declared fields (never the private note unless the caller may write), with id, reference and status.
	 *
	 * @param  BeezicmsCommonObject $obj Object
	 * @return array<string,mixed>
	 */
	private function out($obj): array
	{
		$out = array('id' => (int) $obj->id, 'ref' => (string) $obj->ref, 'status' => (int) $obj->status);
		foreach ($obj->fields as $name => $def) {
			if (in_array($name, array('rowid', 'entity', 'ref', 'status'), true) || (int) ($def['visible'] ?? 0) === -2 && $name === 'tms') {
				continue;
			}
			if ($name === 'note_private' && !$obj->can(DolibarrApiAccess::$user, 'write')) {
				continue;
			}
			$out[$name] = $obj->$name ?? null;
		}
		return $out;
	}

	/**
	 * Copies the values of a request body onto an object, only for the fields a client may set. Dates are accepted as YYYY-MM-DD,
	 * YYYY-MM-DD HH:MM or a timestamp; a multi-select is an array of codes.
	 *
	 * @param  BeezicmsCommonObject $obj  Object
	 * @param  array<string,mixed>  $data Body
	 * @return void
	 * @throws RestException 400 Unknown or read-only field
	 */
	private function fill($obj, array $data): void
	{
		foreach ($data as $name => $value) {
			$def = $obj->fields[$name] ?? null;
			if ($def === null || in_array($name, self::PROTECTED, true) || !empty($def['noteditable'])) {
				throw new RestException(400, 'Field not accepted: '.$name);
			}
			$type = (string) ($def['type'] ?? '');
			if (is_array($value)) {
				$value = implode(',', array_map('strval', $value));
			}
			if ($value === '' || $value === null) {
				$obj->$name = null;
			} elseif (strpos($type, 'date') === 0 && !is_int($value) && !ctype_digit((string) $value)) {
				$s = trim((string) $value);
				if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/', $s, $m)) {
					throw new RestException(400, 'Not a date: '.$name);
				}
				$obj->$name = $type === 'datetime' ? dol_mktime((int) ($m[4] ?? 0), (int) ($m[5] ?? 0), 0, (int) $m[2], (int) $m[3], (int) $m[1]) : dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
			} else {
				$obj->$name = $value;
			}
		}
	}

	/**
	 * @param  string $resource Resource
	 * @param  int    $id       Id
	 * @param  string $perm     Right needed
	 * @return BeezicmsCommonObject
	 * @throws RestException 403, 404
	 */
	private function load(string $resource, int $id, string $perm = 'read')
	{
		$obj = $this->make($resource);
		$this->allow($obj, $perm);
		if ($obj->fetch($id) <= 0) {
			throw new RestException(404, ucfirst($resource).' '.$id.' not found');
		}
		return $obj;
	}

	// ------------------------------------------------------------------ generic resources

	/**
	 * List the records of a register
	 *
	 * Resources: scopes, issues, parties, processes, documents, docversions, assets, risks, rtps, soas, aisystems, aiimpacts, objectives,
	 * auditprogrammes, audits, findings, nonconformities, actions, mreviews, roles, competences, trainings, hrchecks, suppliers, incidents,
	 * changes, legals.
	 *
	 * @param  string $resource   Resource name, for example risks
	 * @param  string $sortfield  Sort field
	 * @param  string $sortorder  Sort order
	 * @param  int    $limit      Limit for list
	 * @param  int    $page       Page number
	 * @param  string $sqlfilters Filter, Dolibarr syntax, for example (t.status:=:2)
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET {resource}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Unknown resource
	 */
	public function index($resource, $sortfield = 't.rowid', $sortorder = 'ASC', $limit = 100, $page = 0, $sqlfilters = '')
	{
		$obj = $this->make((string) $resource);
		$this->allow($obj, 'read');
		$sortfield = preg_match('/^t\.[a-z_]+$/', (string) $sortfield) ? (string) $sortfield : 't.rowid';
		$sortorder = strtoupper((string) $sortorder) === 'DESC' ? 'DESC' : 'ASC';
		$sql = "SELECT t.rowid FROM ".MAIN_DB_PREFIX.$obj->table_element." AS t WHERE t.entity IN (".getEntity($obj->element).")";
		if ((string) $sqlfilters !== '') {
			$err = '';
			if (!function_exists('forgeSQLFromUniversalSearchCriteria')) {
				throw new RestException(400, 'sqlfilters not supported by this Dolibarr');
			}
			$sql .= forgeSQLFromUniversalSearchCriteria((string) $sqlfilters, $err);
			if ($err !== '') {
				throw new RestException(400, 'Error when validating parameter sqlfilters: '.$err);
			}
		}
		$sql .= " ORDER BY ".$sortfield." ".$sortorder.$this->db->plimit(max(1, min(1000, (int) $limit)), max(0, (int) $page) * max(1, min(1000, (int) $limit)));
		$r = $this->db->query($sql);
		if (!$r) {
			throw new RestException(503, 'Error when retrieving the list');
		}
		$ids = array();
		while ($o = $this->db->fetch_object($r)) {
			$ids[] = (int) $o->rowid;
		}
		$out = array();
		foreach ($ids as $id) {
			$one = $this->make((string) $resource);
			if ($one->fetch($id) > 0) {
				$out[] = $this->out($one);
			}
		}
		return $out;
	}

	/**
	 * Get a record
	 *
	 * @param  string $resource Resource name
	 * @param  int    $id       Id of the record
	 * @return array<string,mixed>
	 *
	 * @url GET {resource}/{id}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function get($resource, $id)
	{
		return $this->out($this->load((string) $resource, (int) $id));
	}

	/**
	 * Create a record
	 *
	 * The body holds the fields of the register (see GET of an existing record for the names). A reference is generated.
	 *
	 * @param  string              $resource     Resource name
	 * @param  array<string,mixed> $request_data Fields
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}
	 *
	 * @throws RestException 400 Bad field
	 * @throws RestException 403 Not allowed
	 * @throws RestException 422 Validation failed
	 */
	public function post($resource, $request_data = null)
	{
		$obj = $this->make((string) $resource);
		$this->allow($obj, 'write');
		$this->fill($obj, (array) $request_data);
		if ($obj->create(DolibarrApiAccess::$user, 'api') < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Update a record (409 when it is frozen)
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id of the record
	 * @param  array<string,mixed> $request_data Fields to change
	 * @return array<string,mixed>
	 *
	 * @url PUT {resource}/{id}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Frozen
	 */
	public function put($resource, $id, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'write');
		$data = (array) $request_data;
		if ($obj->isFrozen() && array_diff(array_keys($data), $obj->alwaysEditable)) {
			throw new RestException(409, 'The record is frozen: BeezicmsErrorFrozen');
		}
		$this->fill($obj, $data);
		if ($obj->update(DolibarrApiAccess::$user, 'api') < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Delete a record (only a draft; 409 otherwise)
	 *
	 * @param  string $resource Resource name
	 * @param  int    $id       Id of the record
	 * @param  string $reason   Reason (written to the trail)
	 * @return array<string,mixed>
	 *
	 * @url DELETE {resource}/{id}
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not a draft
	 */
	public function delete($resource, $id, $reason = 'deleted through the API')
	{
		$obj = $this->load((string) $resource, (int) $id, 'delete');
		if ((int) $obj->status !== 0) {
			throw new RestException(409, 'Only a draft can be deleted: BeezicmsErrorBadTransition');
		}
		if ($obj->delete(DolibarrApiAccess::$user, (string) $reason, 'api') < 0) {
			$this->failure($obj);
		}
		return array('success' => array('code' => 200, 'message' => 'Record deleted'));
	}

	/**
	 * Send an approvable record for review
	 *
	 * @param  string $resource Resource name
	 * @param  int    $id       Id
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/submit
	 */
	public function submit($resource, $id)
	{
		$obj = $this->load((string) $resource, (int) $id, 'write');
		if ($obj->submit(DolibarrApiAccess::$user) < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Approve a record (separation of duties applies: a self-approval needs a justification)
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id
	 * @param  array<string,mixed> $request_data comment, justification
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/approve
	 */
	public function approve($resource, $id, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'approve');
		$d = (array) $request_data;
		if ($obj->approve(DolibarrApiAccess::$user, (string) ($d['comment'] ?? ''), (string) ($d['justification'] ?? '')) < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Withdraw (approvable) or archive (other registers) a record, with a reason
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id
	 * @param  array<string,mixed> $request_data reason
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/withdraw
	 */
	public function withdraw($resource, $id, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'read');
		if ($obj->withdraw(DolibarrApiAccess::$user, (string) (((array) $request_data)['reason'] ?? '')) < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Bring an archived record back
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id
	 * @param  array<string,mixed> $request_data reason
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/reactivate
	 */
	public function reactivate($resource, $id, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'read');
		if ($obj->reactivate(DolibarrApiAccess::$user, (string) (((array) $request_data)['reason'] ?? '')) < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Start the next version of an approved versioned record (a draft copy)
	 *
	 * @param  string $resource Resource name
	 * @param  int    $id       Id
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/newversion
	 */
	public function newversion($resource, $id)
	{
		$obj = $this->load((string) $resource, (int) $id, 'write');
		$new = $obj->newVersion(DolibarrApiAccess::$user);
		if ($new < 0) {
			$this->failure($obj);
		}
		return $this->load((string) $resource, (int) $new) ? $this->out($this->load((string) $resource, (int) $new)) : array();
	}

	/**
	 * Record the periodic review of a reviewable record
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id
	 * @param  array<string,mixed> $request_data comment
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/markreviewed
	 */
	public function markreviewed($resource, $id, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'write');
		if ($obj->markReviewed(DolibarrApiAccess::$user, (string) (((array) $request_data)['comment'] ?? '')) < 0) {
			$this->failure($obj);
		}
		return $this->out($obj);
	}

	/**
	 * Run a workflow action of a record, for example start, report, close (audits), accept, assess (risks), verify (nonconformities),
	 * assemble (management reviews). The actions offered to the caller for the record in its current state are listed by
	 * GET {resource}/{id}/workflow.
	 *
	 * @param  string              $resource     Resource name
	 * @param  int                 $id           Id
	 * @param  string              $name         Action name
	 * @param  array<string,mixed> $request_data Values asked by the action (for example reason, result, evidence, date)
	 * @return array<string,mixed>
	 *
	 * @url POST {resource}/{id}/workflow/{name}
	 */
	public function workflow($resource, $id, $name, $request_data = null)
	{
		$obj = $this->load((string) $resource, (int) $id, 'read');
		$known = array();
		foreach ($obj->workflowActions(DolibarrApiAccess::$user) as $wa) {
			$known[$wa['action']] = true;
		}
		if (!isset($known[(string) $name])) {
			throw new RestException(409, 'Action not available for this record in its state or for this user: '.$name);
		}
		if ($obj->runWorkflow((string) $name, DolibarrApiAccess::$user, (array) $request_data) < 0) {
			$this->failure($obj);
		}
		$obj->fetch((int) $id);
		return $this->out($obj);
	}

	/**
	 * Workflow actions available to the caller for a record in its current state
	 *
	 * @param  string $resource Resource name
	 * @param  int    $id       Id
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET {resource}/{id}/workflow
	 */
	public function workflows($resource, $id)
	{
		$obj = $this->load((string) $resource, (int) $id);
		$out = array();
		foreach ($obj->workflowActions(DolibarrApiAccess::$user) as $wa) {
			$fields = array();
			foreach ($wa['fields'] as $f) {
				$fields[] = array('name' => $f[0], 'type' => $f[1], 'required' => !empty($f[3]));
			}
			$out[] = array('action' => $wa['action'], 'fields' => $fields);
		}
		return $out;
	}

	// ------------------------------------------------------------------ extra endpoints of the spec

	/**
	 * Lines of a Statement of Applicability
	 *
	 * @param  int $id Id of the SoA
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET soas/{id}/lines
	 */
	public function soaLines($id)
	{
		global $langs;
		$soa = $this->load('soas', (int) $id);
		$out = array();
		foreach ($soa->getLines() as $l) {
			$out[] = array('control' => $l->req_key, 'title' => beezicmsRequirementTitle($this->db, (int) $l->fk_requirement, (string) $l->title, (string) $langs->defaultlang), 'applicable' => $l->applicable === null ? null : (int) $l->applicable, 'reasons' => $l->inclusion_reasons, 'justification' => $l->justification, 'implementation_status' => $l->implementation_status, 'risks' => $l->risk_refs, 'evidence' => (int) $l->evidence);
		}
		return $out;
	}

	/**
	 * Inputs of a management review
	 *
	 * @param  int $id Id of the review
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET mreviews/{id}/inputs
	 */
	public function mreviewInputs($id)
	{
		$mr = $this->load('mreviews', (int) $id);
		$out = array();
		foreach ($mr->inputs() as $in) {
			$out[] = array('input' => $in->input_code, 'standards' => $in->standards_list, 'snapshot' => json_decode((string) $in->snapshot_json, true), 'snapshot_sha256' => $in->snapshot_sha256, 'discussion' => $in->discussion);
		}
		return $out;
	}

	/**
	 * Append an entry to the timeline of an incident (entries are never edited)
	 *
	 * @param  int                 $id           Id of the incident
	 * @param  array<string,mixed> $request_data entry
	 * @return array<string,mixed>
	 *
	 * @url POST incidents/{id}/log
	 */
	public function incidentLog($id, $request_data = null)
	{
		$inc = $this->load('incidents', (int) $id, 'write');
		$entry = (string) (((array) $request_data)['entry'] ?? '');
		if ($inc->addLog(DolibarrApiAccess::$user, $entry) < 0) {
			$this->failure($inc);
		}
		return array('timeline' => $inc->timeline());
	}

	/**
	 * Raise a nonconformity from an incident (the links are carried over)
	 *
	 * @param  int $id Id of the incident
	 * @return array<string,mixed>
	 *
	 * @url POST incidents/{id}/raise-nc
	 */
	public function incidentRaiseNc($id)
	{
		$inc = $this->load('incidents', (int) $id, 'write');
		$nc = $inc->raiseNc(DolibarrApiAccess::$user);
		if ($nc < 0) {
			$this->failure($inc);
		}
		return array('nonconformity' => (int) $nc);
	}

	/**
	 * Add a measurement to an objective
	 *
	 * @param  int                 $id           Id of the objective
	 * @param  array<string,mixed> $request_data value, date (YYYY-MM-DD, default today), comment
	 * @return array<string,mixed>
	 *
	 * @url POST objectives/{id}/measurements
	 */
	public function objectiveMeasure($id, $request_data = null)
	{
		$obj = $this->load('objectives', (int) $id, 'write');
		$d = (array) $request_data;
		$date = dol_now();
		if (!empty($d['date']) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $d['date'], $m)) {
			$date = dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		}
		$mid = $obj->addMeasurement(DolibarrApiAccess::$user, (int) $date, $d['value'] ?? '', (string) ($d['comment'] ?? ''));
		if ($mid < 0) {
			$this->failure($obj);
		}
		return array('measurement' => (int) $mid);
	}

	/**
	 * Heat map of the risks: counts per likelihood and impact
	 *
	 * @param  int $residual 1 for the residual scores, 0 for the inherent ones
	 * @return array<string,mixed>
	 *
	 * @url GET risks/heatmap
	 */
	public function heatmap($residual = 0)
	{
		$obj = $this->make('risks');
		$this->allow($obj, 'read');
		$map = BeezicmsRisk::heatmap($this->db, (int) $residual === 1, array('kind' => 'risk'));
		return array('residual' => (int) $residual === 1, 'cells' => $map);
	}

	/**
	 * Standards of the catalog
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET standards
	 */
	public function standards()
	{
		$this->needRight('catalog', 'read');
		$out = array();
		foreach ((new BeezicmsCatalog($this->db))->listStandards() as $s) {
			$out[] = array('id' => (int) $s->rowid, 'code' => $s->code, 'edition' => $s->edition, 'label' => $s->label, 'status' => (int) $s->status, 'requirements' => (int) $s->nb_req, 'controls' => (int) $s->nb_controls, 'catalog_version' => $s->catalog_version);
		}
		return $out;
	}

	/**
	 * Requirements (clauses and controls) of a standard, with their paraphrased titles. Official text is never returned.
	 *
	 * @param  int    $id   Id of the standard
	 * @param  string $kind clause, control_group, control or empty
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET standards/{id}/requirements
	 */
	public function standardRequirements($id, $kind = '')
	{
		global $langs;
		$this->needRight('catalog', 'read');
		$out = array();
		foreach ((new BeezicmsCatalog($this->db))->listRequirements((int) $id, preg_replace('/[^a-z_]/', '', (string) $kind), '', 5000, 0)['rows'] as $r) {
			$out[] = array('id' => (int) $r->rowid, 'key' => $r->req_key, 'kind' => $r->kind, 'title' => beezicmsRequirementTitle($this->db, (int) $r->rowid, (string) $r->title, (string) $langs->defaultlang), 'is_paraphrase' => (int) $r->is_paraphrase);
		}
		return $out;
	}

	/**
	 * Mappings of a requirement to the Harmonized Structure and to other standards
	 *
	 * @param  int $id Id of the requirement
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET requirements/{id}/mappings
	 */
	public function requirementMappings($id)
	{
		$this->needRight('catalog', 'read');
		$out = array();
		$r = $this->db->query("SELECT m.fk_req_from, m.fk_req_to, m.map_type, f.req_key AS from_key, t.req_key AS to_key FROM ".MAIN_DB_PREFIX."beezicms_requirement_map m JOIN ".MAIN_DB_PREFIX."beezicms_requirement f ON f.rowid = m.fk_req_from JOIN ".MAIN_DB_PREFIX."beezicms_requirement t ON t.rowid = m.fk_req_to WHERE m.fk_req_from = ".(int) $id." OR m.fk_req_to = ".(int) $id);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('from' => (int) $o->fk_req_from, 'from_key' => $o->from_key, 'to' => (int) $o->fk_req_to, 'to_key' => $o->to_key, 'type' => $o->map_type);
		}
		return $out;
	}

	/**
	 * Records that evidence a requirement: the default evidence of the object types and the links added by hand
	 *
	 * @param  int $id Id of the requirement
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET requirements/{id}/evidence
	 */
	public function requirementEvidence($id)
	{
		$this->needRight('catalog', 'read');
		$out = array();
		$r = $this->db->query("SELECT object_type, object_id, link_mode, comment FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE fk_requirement = ".(int) $id." AND entity IN (".getEntity('beezicms_evidence_link').") AND link_mode <> 'excluded' ORDER BY rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('object_type' => $o->object_type, 'object_id' => (int) $o->object_id, 'mode' => $o->link_mode, 'comment' => $o->comment);
		}
		$r = $this->db->query("SELECT object_type FROM ".MAIN_DB_PREFIX."beezicms_objtype_requirement WHERE fk_requirement = ".(int) $id);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('object_type' => $o->object_type, 'object_id' => null, 'mode' => 'default', 'comment' => null);
		}
		return $out;
	}

	/**
	 * Export of the catalog in the import format (file name => CSV content, with the translated titles)
	 *
	 * @return array<string,string>
	 *
	 * @url GET catalog/export
	 */
	public function catalogExport()
	{
		$this->needRight('catalog', 'read');
		return (new BeezicmsImporter($this->db))->exportFiles();
	}

	/**
	 * Import a catalog package given as JSON ({"manifest":{},"standards":[],"requirements":{"CODE|EDITION":[]},"mapping":[],...}).
	 * dry_run is 1 by default: the report only says what would change (rules R1 to R8: idempotent, never deletes).
	 *
	 * @param  array<string,mixed> $request_data package (the JSON package) and dry_run (default 1)
	 * @return array<string,mixed>
	 *
	 * @url POST catalog/import
	 */
	public function catalogImport($request_data = null)
	{
		$this->needRight('catalog', 'write');
		$d = (array) $request_data;
		$tmp = DOL_DATA_ROOT.'/beezicms/temp';
		dol_mkdir($tmp);
		$file = tempnam($tmp, 'api');
		file_put_contents($file, json_encode($d['package'] ?? array()));
		$imp = new BeezicmsImporter($this->db);
		$pkg = $imp->loadFromJson($file);
		@unlink($file);
		return $imp->run($pkg, !isset($d['dry_run']) || !empty($d['dry_run']), DolibarrApiAccess::$user, array('input_type' => 'json', 'filename' => 'api', 'origin' => 'api'));
	}

	/**
	 * Read the audit trail (read only)
	 *
	 * @param  string $object_type Filter, for example beezicms_risk
	 * @param  int    $object_id   Filter
	 * @param  string $date_from   YYYY-MM-DD
	 * @param  string $date_to     YYYY-MM-DD
	 * @param  int    $limit       Limit for list
	 * @param  int    $page        Page number
	 * @return array<int,array<string,mixed>>
	 *
	 * @url GET audittrail
	 */
	public function auditTrail($object_type = '', $object_id = 0, $date_from = '', $date_to = '', $limit = 100, $page = 0)
	{
		$this->needRight('trail', 'read');
		global $conf;
		$limit = max(1, min(1000, (int) $limit));
		$sql = "SELECT seq, event_code, object_type, object_id, object_ref, user_login, date_event_utc, origin, reason, diff_json, row_hash FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE entity = ".(int) $conf->entity;
		if ((string) $object_type !== '') {
			$sql .= " AND object_type = '".$this->db->escape(preg_replace('/[^a-z_]/', '', (string) $object_type))."'";
		}
		if ((int) $object_id > 0) {
			$sql .= " AND object_id = ".(int) $object_id;
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date_from)) {
			$sql .= " AND date_event_utc >= '".$this->db->escape((string) $date_from)." 00:00:00'";
		}
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date_to)) {
			$sql .= " AND date_event_utc <= '".$this->db->escape((string) $date_to)." 23:59:59'";
		}
		$sql .= " ORDER BY seq DESC".$this->db->plimit($limit, max(0, (int) $page) * $limit);
		$out = array();
		$r = $this->db->query($sql);
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('seq' => (int) $o->seq, 'event' => $o->event_code, 'object_type' => $o->object_type, 'object_id' => (int) $o->object_id, 'object_ref' => $o->object_ref, 'user' => $o->user_login, 'date_utc' => $o->date_event_utc, 'origin' => $o->origin, 'reason' => $o->reason, 'diff' => json_decode((string) $o->diff_json, true), 'row_hash' => $o->row_hash);
		}
		return $out;
	}

	/**
	 * Verify the audit trail chain now and return the result with the current anchor
	 *
	 * @return array<string,mixed>
	 *
	 * @url GET audittrail/verify
	 */
	public function auditTrailVerify()
	{
		if (!DolibarrApiAccess::$user->hasRight('beezicms', 'trail', 'verify')) {
			throw new RestException(403, 'Missing right beezicms/trail/verify');
		}
		$t = new BeezicmsAuditTrail($this->db);
		$v = $t->verify(null, true);
		return array('valid' => $v['valid'], 'rows' => $v['count'], 'broken_seq' => $v['broken_seq'], 'reason' => $v['reason'], 'anchor' => $t->anchor());
	}

	/**
	 * Figures of the dashboard as JSON
	 *
	 * @return array<string,mixed>
	 *
	 * @url GET dashboard
	 */
	public function dashboard()
	{
		$u = DolibarrApiAccess::$user;
		$out = array();
		$count = function (string $sql): int {
			$r = $this->db->query($sql);
			$o = $r ? $this->db->fetch_object($r) : null;
			return $o ? (int) $o->n : 0;
		};
		$now = "'".$this->db->idate(dol_now())."'";
		if ($u->hasRight('beezicms', 'risk', 'read')) {
			$out['risks_awaiting_acceptance'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE entity IN (".getEntity('beezicms_risk').") AND status = 2");
			$out['assets'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_asset WHERE entity IN (".getEntity('beezicms_asset').") AND status = 1");
		}
		if ($u->hasRight('beezicms', 'improvement', 'read')) {
			$out['actions_overdue'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_action WHERE entity IN (".getEntity('beezicms_action').") AND status IN (0, 1) AND date_due < ".$now);
			$out['nonconformities_open'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE entity IN (".getEntity('beezicms_nc').") AND status IN (0, 1, 2, 3, 4)");
			$out['changes_proposed'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_change WHERE entity IN (".getEntity('beezicms_change').") AND status = 0");
		}
		if ($u->hasRight('beezicms', 'objective', 'read')) {
			$out['objectives_active'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_objective WHERE entity IN (".getEntity('beezicms_objective').") AND status = 1");
			$out['objectives_late'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_objective WHERE entity IN (".getEntity('beezicms_objective').") AND status = 1 AND date_next_measure < ".$now);
		}
		if ($u->hasRight('beezicms', 'incident', 'read')) {
			$out['incidents_open'] = $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_incident WHERE entity IN (".getEntity('beezicms_incident').") AND status IN (0, 1, 2, 3)");
		}
		if ($u->hasRight('beezicms', 'ai', 'read')) {
			$out['ai_systems_without_assessment'] = count(BeezicmsAiSystem::withoutAssessment($this->db));
		}
		if ($u->hasRight('beezicms', 'catalog', 'read')) {
			$out['requirements_unverified'] = (new BeezicmsCatalog($this->db))->countUnverified();
		}
		if ($u->hasRight('beezicms', 'trail', 'read')) {
			$out['audit_trail_anchor'] = (new BeezicmsAuditTrail($this->db))->anchor();
		}
		return $out;
	}

	/**
	 * Request an evidence package. Small packages are built at once, large ones by the scheduled job: read the status with GET exports/{id}.
	 *
	 * @param  array<string,mixed> $request_data standard (code such as ISO27001 or empty for all active), date_from, date_to (YYYY-MM-DD), files, private_notes, personal, trail (0 or 1)
	 * @return array<string,mixed>
	 *
	 * @url POST exports
	 */
	public function exportRequest($request_data = null)
	{
		$this->needRight('export', 'create');
		$d = (array) $request_data;
		$std = 0;
		if (!empty($d['standard'])) {
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND code = '".$this->db->escape(preg_replace('/[^A-Za-z0-9]/', '', (string) $d['standard']))."' ORDER BY edition DESC LIMIT 1");
			$o = $r ? $this->db->fetch_object($r) : null;
			if (!$o) {
				throw new RestException(404, 'Unknown standard');
			}
			$std = (int) $o->rowid;
		}
		$ts = function ($v) {
			return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m) ? dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) : 0;
		};
		$job = new BeezicmsExportPkg($this->db);
		$opts = array('files' => !isset($d['files']) || !empty($d['files']), 'private_notes' => !empty($d['private_notes']), 'personal' => !empty($d['personal']), 'trail' => !isset($d['trail']) || !empty($d['trail']));
		if ($job->request(DolibarrApiAccess::$user, $std, $ts($d['date_from'] ?? ''), $ts($d['date_to'] ?? ''), $opts, 'api') < 0) {
			$this->failure($job);
		}
		return $this->packageOut($job);
	}

	/**
	 * Status of an evidence package
	 *
	 * @param  int $id Id of the package
	 * @return array<string,mixed>
	 *
	 * @url GET exports/{id}
	 */
	public function exportGet($id)
	{
		$this->needRight('export', 'read');
		$job = new BeezicmsExportPkg($this->db);
		if ($job->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Package not found');
		}
		return $this->packageOut($job);
	}

	/**
	 * Download a ready evidence package (the zip file, base64 encoded; the download is written to the audit trail)
	 *
	 * @param  int $id Id of the package
	 * @return array<string,mixed>
	 *
	 * @url GET exports/{id}/download
	 */
	public function exportDownload($id)
	{
		$this->needRight('export', 'read');
		$job = new BeezicmsExportPkg($this->db);
		if ($job->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Package not found');
		}
		$file = BeezicmsExportPkg::fileOf($job);
		if ((int) $job->status !== 2 || $file === '' || !is_file($file)) {
			throw new RestException(409, 'The package is not ready');
		}
		$audit = new BeezicmsAuditTrail($this->db);
		if ($audit->record(DolibarrApiAccess::$user, $job->eventBase().'_DOWNLOAD', (string) $job->element, (int) $job->id, (string) $job->ref, array(array('field' => 'sha256', 'old' => null, 'new' => (string) $job->sha256))) < 0) {
			throw new RestException(503, 'Trail error');
		}
		return array('filename' => $job->filename, 'sha256' => $job->sha256, 'size' => (int) $job->size, 'content_base64' => base64_encode((string) file_get_contents($file)));
	}

	/**
	 * @param  BeezicmsExportPkg $job Package
	 * @return array<string,mixed>
	 */
	private function packageOut(BeezicmsExportPkg $job): array
	{
		return array('id' => (int) $job->id, 'ref' => $job->ref, 'status' => (int) $job->status, 'filename' => $job->filename, 'size' => $job->size, 'sha256' => $job->sha256, 'anchor_seq' => $job->anchor_seq, 'anchor_hash' => $job->anchor_hash, 'error' => $job->error_message);
	}

	/**
	 * Acknowledge a document version in force ("I have read and understood"). With a user_id and a comment, and the write right, the
	 * acknowledgement is recorded for that user.
	 *
	 * @param  int                 $id           Id of the document version
	 * @param  array<string,mixed> $request_data user_id, comment
	 * @return array<string,mixed>
	 *
	 * @url POST docversions/{id}/acknowledge
	 */
	public function acknowledge($id, $request_data = null)
	{
		$d = (array) $request_data;
		$ack = BeezicmsAck::acknowledge($this->db, DolibarrApiAccess::$user, (int) $id, (int) ($d['user_id'] ?? 0), (string) ($d['comment'] ?? ''));
		if ($ack === null) {
			$key = (string) $GLOBALS['beezicmsAckError'];
			throw new RestException(in_array($key, array('BeezicmsErrorRights'), true) ? 403 : (in_array($key, array('BeezicmsErrorAckAlready', 'BeezicmsErrorAckNotInForce'), true) ? 409 : 422), $key);
		}
		return array('id' => (int) $ack->id, 'user' => (int) $ack->fk_user, 'method' => $ack->method, 'date' => (int) $ack->date_ack);
	}

	/**
	 * Right check for the catalog and trail services.
	 *
	 * @param  string $family Right family
	 * @param  string $perm   Permission
	 * @return void
	 * @throws RestException 403
	 */
	private function needRight(string $family, string $perm): void
	{
		if (!DolibarrApiAccess::$user->hasRight('beezicms', $family, $perm)) {
			throw new RestException(403, 'Missing right beezicms/'.$family.'/'.$perm);
		}
	}
}
