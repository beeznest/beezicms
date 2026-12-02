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
 * \file    class/beezicmscommonobject.class.php
 * \ingroup beezicms
 * \brief   Base class of every BeezICMS business object (spec 13.2): create, update, delete and status changes inside one
 *          transaction that also writes the audit trail row (spec 5.1) and calls the integration trigger; freeze rule,
 *          approval with separation of duties (5.4), new versions, review dates (5.5), scope tags (5.3) and evidence
 *          links (5.2). Subclasses only declare their fields, statuses and the few rules that are specific to them.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';
require_once __DIR__.'/../lib/beezicms.lib.php';
require_once __DIR__.'/beezicmsimporttrail.class.php';

/**
 * Base of the BeezICMS objects.
 */
#[\AllowDynamicProperties]
abstract class BeezicmsCommonObject extends CommonObject
{
	public const STATUS_DRAFT = 0;
	public const STATUS_REVIEW = 1;
	public const STATUS_APPROVED = 2;
	public const STATUS_SUPERSEDED = 3;
	public const STATUS_WITHDRAWN = 9;

	/** @var string */
	public $module = 'beezicms';

	/** @var int<0,1>|string */
	public $ismultientitymanaged = 1;

	/** @var int<0,1> */
	public $isextrafieldmanaged = 0;

	/** @var string Right family of $user->hasRight('beezicms', family, perm) */
	public $family = '';

	/** @var string Prefix of the reference mask (RSK, DOC...), empty when the object has no reference */
	public $refPrefix = '';

	/** @var bool Whether the object carries date_last_review, review_interval_months, date_next_review */
	public $reviewable = false;

	/** @var bool Whether the object goes draft, in review, approved (spec 5.4) */
	public $approvable = false;

	/** @var int|null Status that counts as "in use" on the dashboard (default: approved for approvable objects, else the initial status) */
	public $activeStatus;

	/** @var array<string,string> Right to use instead of another one (a family without a delete right uses write) */
	public $rightMap = array();

	/** @var int|null Id of the record this one is a new version of (set by newVersion before create) */
	public $sourceId;

	/** @var list<string> Fields the generic list can filter on (parameter filter_<field>) */
	public $filterFields = array();

	/** @var bool Whether the object has a Files tab (uploads, seals) */
	public $hasFiles = false;

	/** @var int Status an object must be in to be approved */
	public $approveFrom = 1;

	/** @var int Status an approved object moves to */
	public $approveTo = 2;

	/** @var bool Whether the object has the "submit for review" step before approval */
	public $hasReviewStep = true;

	/** @var bool Whether an approved object is changed by creating the next version */
	public $versioned = false;

	/** @var list<int> Statuses in which the content is frozen */
	public $frozenStatuses = array();

	/** @var list<string> Fields that can still be changed when frozen */
	public $alwaysEditable = array();

	/** @var int Status given at creation */
	public $initialStatus = 0;

	/** @var array<int,array{0:string,1:string}> status => language key, badge type (statusN) */
	public $statusDefs = array();

	/** @var array<int,list<int>> Allowed status changes through changeStatus() */
	public $transitions = array();

	/** @var string Field printed as the title of the object */
	public $titleField = 'label';

	/** @var list<string> Fields shown in the generic list */
	public $listFields = array();

	/** @var int|string|null Status, kept as in Dolibarr */
	public $status;

	/** @var int|null */
	public $entity;

	/** @var string|null */
	public $ref;

	/** @var object|null Copy of the object before an update */
	public $oldcopy;

	/** @var list<string> Error keys of the last failed call (also in $error, first one) */
	public $errors = array();

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$specific = $this->defineFields();
		$head = array(
			'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'position' => 1, 'notnull' => 1, 'visible' => -1, 'noteditable' => 1),
			'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => '1', 'enabled' => 1, 'visible' => 0, 'notnull' => 1, 'position' => 5),
		);
		if ($this->refPrefix !== '') {
			$head['ref'] = array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'position' => 10, 'notnull' => 1, 'visible' => 1, 'noteditable' => 1);
		}
		$tail = array(
			'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'position' => 900, 'notnull' => 0, 'visible' => 0),
			'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'position' => 901, 'notnull' => 0, 'visible' => 0),
			'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'position' => 910, 'notnull' => 1, 'visible' => -2),
			'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'position' => 911, 'notnull' => 0, 'visible' => -2),
			'fk_user_creat' => array('type' => 'integer', 'label' => 'UserAuthor', 'enabled' => 1, 'position' => 912, 'notnull' => 1, 'visible' => -2),
			'fk_user_modif' => array('type' => 'integer', 'label' => 'UserModif', 'enabled' => 1, 'position' => 913, 'notnull' => -1, 'visible' => -2),
			'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'position' => 1000, 'notnull' => 1, 'visible' => 1, 'default' => '0'),
		);
		$this->fields = array_merge($head, $specific, $tail);
		if ($this->reviewable) {
			$this->alwaysEditable = array_merge($this->alwaysEditable, array('date_last_review', 'review_interval_months', 'date_next_review'));
		}
	}

	/**
	 * @return int Status that counts as "in use"
	 */
	public function inUseStatus(): int
	{
		return $this->activeStatus !== null ? (int) $this->activeStatus : ($this->approvable ? self::STATUS_APPROVED : (int) $this->initialStatus);
	}

	/**
	 * Fields of the object, in Dolibarr's $fields format plus the keys used by the generic pages: 'input'
	 * (text, textarea, select, date, yesno, user, thirdparty, number), 'options' (code => language key), 'required' (1),
	 * 'list' (1: column of the list). The standard head and tail fields are added by the constructor.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	abstract protected function defineFields(): array;

	// ------------------------------------------------------------------ identity

	/**
	 * @return string Short name of the object (risk, scope...): the element without the prefix
	 */
	public function slug(): string
	{
		return (string) preg_replace('/^beezicms_/', '', (string) $this->element);
	}

	/**
	 * @return string Prefix of the trail event codes (BEEZICMS_RISK)
	 */
	public function eventBase(): string
	{
		return strtoupper((string) $this->element);
	}

	/**
	 * Text of the object for titles and links.
	 *
	 * @return string
	 */
	public function title(): string
	{
		$f = $this->titleField;
		return trim((string) ($this->ref ?? '').' '.(string) ($this->$f ?? ''));
	}

	/**
	 * Link to the card.
	 *
	 * @param  int $withpicto 1 to add the picto
	 * @return string
	 */
	public function getNomUrl($withpicto = 0)
	{
		$url = dol_buildpath('/beezicms/register_card.php', 1).'?object='.urlencode($this->slug()).'&id='.(int) $this->id;
		$label = $this->ref ?: ('#'.$this->id);
		return '<a href="'.$url.'">'.($withpicto ? img_picto('', $this->picto, 'class="pictofixedwidth"') : '').dol_escape_htmltag((string) $label).'</a>';
	}

	// ------------------------------------------------------------------ rights

	/**
	 * @param  User   $user User
	 * @param  string $perm read, write, delete or approve
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		$perm = $this->rightMap[$perm] ?? $perm;
		return $this->family !== '' && $user->hasRight('beezicms', $this->family, $perm);
	}

	/**
	 * Whether approving this record is reserved to the top management group (BEEZICMS_TOP_MANAGEMENT_GROUP_ID, spec D6).
	 *
	 * @return bool
	 */
	public function requiresTopManagement(): bool
	{
		return false;
	}

	/**
	 * Whether a record is frozen (approved or superseded: content changes need a new version).
	 *
	 * @return bool
	 */
	public function isFrozen(): bool
	{
		return in_array((int) $this->status, $this->frozenStatuses, true);
	}

	/**
	 * @param  string $key Error key (language key BeezicmsError...)
	 * @return int         -1, so that a method can write return $this->fail('...')
	 */
	protected function fail(string $key): int
	{
		$this->error = $key;
		$this->errors = array($key);
		return -1;
	}

	// ------------------------------------------------------------------ reading

	/**
	 * @param  int         $id  Id
	 * @param  string|null $ref Reference
	 * @return int              1 found, 0 not found (or other entity), -1 error
	 */
	public function fetch($id, $ref = null)
	{
		$more = ' AND entity IN ('.getEntity($this->element).')';
		$res = $this->fetchCommon((int) $id, $ref, $more);
		return $res;
	}

	/**
	 * Values of the object as written in the trail: one entry per field, dates in a stable text form.
	 *
	 * @return array<string,mixed>
	 */
	public function trailValues(): array
	{
		$out = array();
		foreach ($this->fields as $name => $def) {
			if (in_array($name, array('rowid', 'tms'), true)) {
				continue;
			}
			$v = $this->$name ?? null;
			$type = (string) ($def['type'] ?? '');
			if (($type === 'date' || $type === 'datetime') && $v !== null && $v !== '' && is_numeric($v)) {
				$v = dol_print_date((int) $v, $type === 'date' ? 'dayrfc' : 'standard', 'gmt');
			}
			$out[$name] = $v;
		}
		return $out;
	}

	/**
	 * Rows for the generic list.
	 *
	 * @param  string $search Text searched in the fields marked 'searchall'
	 * @param  string $status A status, or '' for every one
	 * @param  int    $limit  Page size
	 * @param  int    $offset Offset
	 * @param  array<string,string> $filters Exact-match filters by field name (only fields of $filterFields)
	 * @return array{rows:list<object>,total:int}
	 */
	public function listRows(string $search, string $status, int $limit, int $offset, array $filters = array()): array
	{
		$where = " WHERE t.entity IN (".getEntity($this->element).")";
		if (!empty($filters['_open'])) {
			$where .= " AND t.status <> 9";
		}
		foreach ($filters as $field => $value) {
			if (in_array($field, $this->filterFields, true) && isset($this->fields[$field]) && $value !== '') {
				$where .= " AND t.".$field." = '".$this->db->escape((string) $value)."'";
			}
		}
		if ($status !== '' && is_numeric($status)) {
			$where .= " AND t.status = ".(int) $status;
		}
		if ($search !== '') {
			$like = $this->db->escape($this->db->escapeforlike($search));
			$parts = array();
			foreach ($this->fields as $name => $def) {
				if (!empty($def['searchall'])) {
					$parts[] = "t.".$name." LIKE '%".$like."%'";
				}
			}
			if ($this->refPrefix !== '') {
				$parts[] = "t.ref LIKE '%".$like."%'";
			}
			if ($parts) {
				$where .= " AND (".implode(' OR ', array_unique($parts)).")";
			}
		}
		$from = " FROM ".MAIN_DB_PREFIX.$this->table_element." as t";
		$resql = $this->db->query("SELECT COUNT(*) AS n".$from.$where);
		$total = ($resql && ($o = $this->db->fetch_object($resql))) ? (int) $o->n : 0;
		$rows = array();
		$resql = $this->db->query("SELECT t.*".$from.$where." ORDER BY t.rowid DESC".$this->db->plimit($limit, $offset));
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$rows[] = $o;
		}
		return array('rows' => $rows, 'total' => $total);
	}

	// ------------------------------------------------------------------ rules hooks for subclasses

	/**
	 * Rule that a subclass adds before a record is saved. Return an error key or ''.
	 *
	 * @param  bool $creating true on creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		return '';
	}

	/**
	 * Rule that a subclass adds before the move to review. Return an error key or ''.
	 *
	 * @return string
	 */
	protected function canSubmitRules(): string
	{
		return '';
	}

	/**
	 * Called after approval to supersede the previous approved version (versioned objects).
	 *
	 * @param  User $user User
	 * @return bool       false on a database error
	 */
	protected function supersedeSiblings($user): bool
	{
		return true;
	}

	/**
	 * Values a subclass resets in a copy made for a new version.
	 *
	 * @return void
	 */
	protected function prepareNewVersion(): void
	{
	}

	/**
	 * Called inside the transaction of create(), after the record and its trail row exist (a subclass creates its child rows here).
	 *
	 * @param  User $user User
	 * @return bool       false on a database error (the whole creation is rolled back)
	 */
	protected function afterCreate($user): bool
	{
		return true;
	}

	/**
	 * Fills what the object derives from its other fields before saving (for example the name of a third party).
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
	}

	/**
	 * @return string Error key or '' for the fields marked required that are empty
	 */
	protected function checkRequired(): string
	{
		foreach ($this->fields as $name => $def) {
			if (!empty($def['required'])) {
				$v = $this->$name ?? null;
				if ($v === null || $v === '' || (($def['input'] ?? '') === 'user' && (int) $v <= 0)) {
					return 'BeezicmsErrorRequired';
				}
			}
		}
		return '';
	}

	// ------------------------------------------------------------------ create, update, delete

	/**
	 * Reference of the next record, from the mask BEEZICMS_<SLUG>_MASK (default PREFIX-{yyyy}-{0000}).
	 *
	 * @return string|int Reference, or a negative number on error
	 */
	public function getNextRef()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
		$mask = getDolGlobalString('BEEZICMS_'.strtoupper($this->slug()).'_MASK', $this->refPrefix.'-{yyyy}-{0000}');
		return get_next_value($this->db, $mask, $this->table_element, 'ref', '', null, dol_now());
	}

	/**
	 * Creates the record, its trail row and the integration trigger in one transaction.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $origin ui, api, cron, import or ai
	 * @return int            Id, or -1 (error key in $error)
	 */
	public function create($user, $origin = 'ui')
	{
		global $conf;
		$this->error = '';
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$this->prepareSave();
		if (($e = $this->checkRequired()) !== '' || ($e = $this->validateRules(true)) !== '') {
			return $this->fail($e);
		}
		if ($this->status === null || $this->status === '') {
			$this->status = $this->initialStatus;
		}
		$this->entity = (int) $conf->entity;
		foreach ($this->fields as $name => $def) {
			if (isset($def['default']) && $def['default'] !== 'null' && ($this->$name ?? null) === null && !in_array($name, array('status', 'entity'), true)) {
				$this->$name = $def['default'];
			}
		}
		if ($this->reviewable) {
			if (empty($this->review_interval_months)) {
				$this->review_interval_months = getDolGlobalInt('BEEZICMS_DEFAULT_REVIEW_MONTHS', 12);
			}
			if (empty($this->date_last_review)) {
				$this->date_last_review = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
			}
			$this->date_next_review = beezicmsNextReview((int) $this->date_last_review, (int) $this->review_interval_months);
		}
		$this->db->begin();
		if ($this->refPrefix !== '') {
			$ref = $this->getNextRef();
			if (!is_string($ref) || $ref === '') {
				$this->db->rollback();
				return $this->fail('BeezicmsErrorNumbering');
			}
			$this->ref = $ref;
		}
		$id = $this->createCommon($user, 1);
		if ($id <= 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$audit = new BeezicmsAuditTrail($this->db);
		if ($audit->record($user, $this->eventBase().'_CREATE', (string) $this->element, (int) $this->id, (string) $this->ref, beezicmsDiff(null, $this->trailValues()), '', (string) $origin) < 0
			|| !$this->afterCreate($user)
			|| $this->call_trigger($this->eventBase().'_CREATE', $user) < 0) {
			$this->db->rollback();
			return $this->fail($audit->error !== '' ? $audit->error : ($this->error !== '' ? $this->error : 'BeezicmsErrorDatabase'));
		}
		$this->db->commit();
		// Bring in the defaults given by the database (status, version, flags).
		$this->fetch((int) $this->id);
		return (int) $this->id;
	}

	/**
	 * Saves the values now in the object. A frozen record only accepts the fields of $alwaysEditable.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $origin ui, api, cron, import or ai
	 * @return int            1 saved, 0 nothing changed, -1 error
	 */
	public function update($user, $origin = 'ui')
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!BeezicmsImportTrail::ensure($this)) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		$class = get_class($this);
		$old = new $class($this->db);
		if ($old->fetch((int) $this->id) <= 0) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		// The status never comes from a form: it is changed only by the workflow methods.
		$this->status = $old->status;
		foreach (array('ref', 'entity', 'fk_user_creat', 'date_creation') as $keep) {
			if (property_exists($old, $keep) && array_key_exists($keep, $this->fields)) {
				$this->$keep = $old->$keep;
			}
		}
		$this->prepareSave();
		if (($e = $this->checkRequired()) !== '' || ($e = $this->validateRules(false)) !== '') {
			return $this->fail($e);
		}
		if ($this->reviewable && !empty($this->date_last_review) && !empty($this->review_interval_months)) {
			$this->date_next_review = beezicmsNextReview((int) $this->date_last_review, (int) $this->review_interval_months);
		}
		$diff = beezicmsDiff($old->trailValues(), $this->trailValues());
		if ($diff === array()) {
			return 0;
		}
		if ($old->isFrozen()) {
			foreach ($diff as $d) {
				if (!in_array($d['field'], $this->alwaysEditable, true)) {
					return $this->fail('BeezicmsErrorFrozen');
				}
			}
		}
		$this->fk_user_modif = $user->id;
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		if ($this->updateCommon($user, 1) <= 0
			|| $audit->record($user, $this->eventBase().'_MODIFY', (string) $this->element, (int) $this->id, (string) $this->ref, $diff, '', (string) $origin) < 0
			|| $this->call_trigger($this->eventBase().'_MODIFY', $user) < 0) {
			$this->db->rollback();
			return $this->fail($audit->error !== '' ? $audit->error : 'BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Deletes a draft (spec 5.8). Past the draft status nothing is ever deleted: the record is withdrawn or archived.
	 * The reason is required and logged.
	 *
	 * @param  User   $user   User (right delete)
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int            1 deleted, -1 error
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		if (!$this->can($user, 'delete')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->status !== self::STATUS_DRAFT) {
			return $this->fail('BeezicmsErrorDeleteNotDraft');
		}
		if (!BeezicmsImportTrail::ensure($this)) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		if ($audit->record($user, $this->eventBase().'_DELETE', (string) $this->element, (int) $this->id, (string) $this->ref, beezicmsDiff($this->trailValues(), array()), (string) $reason, (string) $origin) < 0
			|| $this->call_trigger($this->eventBase().'_DELETE', $user) < 0) {
			$this->db->rollback();
			return $this->fail($audit->error !== '' ? $audit->error : 'BeezicmsErrorDatabase');
		}
		$ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_record_standard WHERE object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id)
			&& $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id)
			&& $this->deleteCommon($user, 1) > 0;
		if (!$ok) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	// ------------------------------------------------------------------ status and workflow

	/**
	 * Changes the status inside a transaction, with the trail row.
	 *
	 * @param  User                          $user      User
	 * @param  int                           $new       New status
	 * @param  string                        $event     Event suffix (APPROVE, WITHDRAW...)
	 * @param  string                        $reason    Reason, logged
	 * @param  list<array<string,mixed>>     $extraDiff Fields written besides the status (already in the object)
	 * @param  string                        $origin    Origin
	 * @return int                                      1, or -1 with the error key
	 */
	protected function changeStatus($user, int $new, string $event, string $reason = '', array $extraDiff = array(), string $origin = 'ui'): int
	{
		$old = (int) $this->status;
		if ($new !== $old && !in_array($new, $this->transitions[$old] ?? array(), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (!BeezicmsImportTrail::ensure($this)) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		$extra = $this->extraColumnsSql();
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = ".$new.", fk_user_modif = ".(int) $user->id.$extra." WHERE rowid = ".(int) $this->id;
		$diff = array_merge(array(array('field' => 'status', 'old' => $old, 'new' => $new)), $extraDiff);
		if (!$this->db->query($sql)
			|| $audit->record($user, $this->eventBase().'_'.$event, (string) $this->element, (int) $this->id, (string) $this->ref, $diff, $reason, $origin) < 0) {
			$this->db->rollback();
			return $this->fail($audit->error !== '' ? $audit->error : 'BeezicmsErrorDatabase');
		}
		$this->status = $new;
		if (!$this->afterStatusChange($user, $new, $event)) {
			$this->db->rollback();
			$this->status = $old;
			return $this->fail('BeezicmsErrorDatabase');
		}
		if ($this->call_trigger($this->eventBase().'_'.$event, $user) < 0) {
			$this->db->rollback();
			$this->status = $old;
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Extra "col = value" assignments added to the status update (approval columns), set by approve().
	 *
	 * @var string
	 */
	protected $pendingColumnsSql = '';

	/**
	 * @return string SQL starting with a comma, or ''
	 */
	private function extraColumnsSql(): string
	{
		$s = $this->pendingColumnsSql;
		$this->pendingColumnsSql = '';
		return $s;
	}

	/**
	 * Called inside the transaction after the status was written.
	 *
	 * @param  User   $user  User
	 * @param  int    $new   New status
	 * @param  string $event Event suffix
	 * @return bool          false on a database error
	 */
	protected function afterStatusChange($user, int $new, string $event): bool
	{
		return $event === 'APPROVE' ? $this->supersedeSiblings($user) : true;
	}

	/**
	 * Draft to in review (spec 5.4). Notifies the approver through the trigger.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function submit($user)
	{
		if (!$this->approvable || !$this->hasReviewStep || !$this->can($user, 'write')) {
			return $this->fail($this->approvable && $this->hasReviewStep ? 'BeezicmsErrorRights' : 'BeezicmsErrorBadTransition');
		}
		if (($e = $this->canSubmitRules()) !== '') {
			return $this->fail($e);
		}
		return $this->changeStatus($user, self::STATUS_REVIEW, 'SUBMIT');
	}

	/**
	 * Approval: freezes the record. When the approver is also the author the setting BEEZICMS_APPROVAL_SEPARATION decides
	 * (decision D5): a written justification is required by default, and it is written to the trail.
	 *
	 * @param  User   $user          Approver (right approve)
	 * @param  string $comment       Approval comment
	 * @param  string $justification Written justification of a self-approval
	 * @return int
	 */
	public function approve($user, $comment = '', $justification = '')
	{
		if (!$this->approvable || (int) $this->status !== $this->approveFrom) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->requiresTopManagement() && !beezicmsIsTopManagement($user)) {
			return $this->fail('BeezicmsErrorTopManagement');
		}
		$check = beezicmsApprovalCheck(getDolGlobalInt('BEEZICMS_APPROVAL_SEPARATION', 1), (int) $this->fk_user_creat === (int) $user->id, (string) $justification);
		if (!$check['ok']) {
			return $this->fail('BeezicmsError'.$check['error']);
		}
		$now = dol_now();
		$esc = function ($v) {
			return $v === '' ? 'NULL' : "'".$this->db->escape($v)."'";
		};
		$this->pendingColumnsSql = ", fk_user_approve = ".(int) $user->id.", date_approve = '".$this->db->idate($now)."', approval_comment = ".$esc((string) $comment).", self_approved = ".($check['self'] ? 1 : 0).", self_approval_justification = ".$esc($check['self'] ? (string) $justification : '');
		$extra = array(array('field' => 'fk_user_approve', 'old' => null, 'new' => (int) $user->id), array('field' => 'fk_user_creat', 'old' => null, 'new' => (int) $this->fk_user_creat));
		if ($check['self']) {
			$extra[] = array('field' => 'self_approved', 'old' => 0, 'new' => 1);
			$extra[] = array('field' => 'self_approval_justification', 'old' => null, 'new' => (string) $justification);
		}
		$res = $this->changeStatus($user, $this->approveTo, 'APPROVE', (string) $comment, $extra);
		if ($res > 0) {
			$this->fk_user_approve = (int) $user->id;
			$this->date_approve = $now;
			$this->approval_comment = (string) $comment;
			$this->self_approved = $check['self'] ? 1 : 0;
			$this->self_approval_justification = $check['self'] ? (string) $justification : '';
		}
		return $res;
	}

	/**
	 * Withdraws a record (status 9) with a reason. It stays visible and is never deleted.
	 *
	 * @param  User   $user   User (right approve for approvable objects, write otherwise)
	 * @param  string $reason Reason (required)
	 * @return int
	 */
	public function withdraw($user, $reason)
	{
		if (!$this->can($user, $this->approvable ? 'approve' : 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, self::STATUS_WITHDRAWN, 'WITHDRAW', (string) $reason);
	}

	/**
	 * Buttons a subclass adds to the card, in addition to the generic ones. Each entry: action (name), label (language key), css
	 * (butAction or butActionDelete), fields (list of array(name, type text|date|check|textarea, label key, required)).
	 *
	 * @param  User $user User looking at the card
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		return array();
	}

	/**
	 * Runs one of the workflowActions() with the posted values.
	 *
	 * @param  string               $action Action name
	 * @param  User                 $user   User
	 * @param  array<string,mixed>  $args   Cleaned values by field name
	 * @return int                          1, 0 or -1 with the error key
	 */
	public function runWorkflow(string $action, $user, array $args)
	{
		return $this->fail('BeezicmsErrorBadTransition');
	}

	/**
	 * Brings a withdrawn or archived record of a non-approvable object back to its initial status.
	 *
	 * @param  User   $user   User (right write)
	 * @param  string $reason Reason (required)
	 * @return int
	 */
	public function reactivate($user, $reason)
	{
		if ($this->approvable || !$this->can($user, 'write')) {
			return $this->fail($this->approvable ? 'BeezicmsErrorBadTransition' : 'BeezicmsErrorRights');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		return $this->changeStatus($user, $this->initialStatus, 'REACTIVATE', (string) $reason);
	}

	/**
	 * Starts the next version of an approved (or superseded) versioned record: a copy in draft with version + 1 and the
	 * same standard tags. The approved one stays as it is until the new one is approved.
	 *
	 * @param  User $user User (right write)
	 * @return int        Id of the new version, or -1
	 */
	public function newVersion($user)
	{
		if (!$this->versioned || !in_array((int) $this->status, array(self::STATUS_APPROVED, self::STATUS_SUPERSEDED), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		// The copy is made from the stored record, never from unsaved values held by this object.
		$class = get_class($this);
		$src = new $class($this->db);
		if ($src->fetch((int) $this->id) <= 0) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$new = $src;
		$new->sourceId = (int) $this->id;
		foreach (array('id', 'rowid', 'ref', 'fk_user_approve', 'date_approve', 'approval_comment', 'self_approval_justification', 'fk_user_creat', 'fk_user_modif', 'date_creation', 'tms', 'last_main_doc') as $p) {
			$new->$p = null;
		}
		$new->self_approved = 0;
		$new->status = self::STATUS_DRAFT;
		$new->version = (int) $src->version + 1;
		$new->prepareNewVersion();
		$id = $new->create($user);
		if ($id < 0) {
			return $this->fail($new->error);
		}
		$new->setStandards($user, $this->getStandards(), '');
		return $id;
	}

	/**
	 * Review of a reviewable record (spec 5.5): sets the last review to today and computes the next one. Allowed on a frozen
	 * record, since it changes no content.
	 *
	 * @param  User   $user    User (right write)
	 * @param  string $comment Comment
	 * @return int
	 */
	public function markReviewed($user, $comment = '')
	{
		if (!$this->reviewable || !$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
		$next = beezicmsNextReview($today, (int) ($this->review_interval_months ?: getDolGlobalInt('BEEZICMS_DEFAULT_REVIEW_MONTHS', 12)));
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$diff = array(array('field' => 'date_last_review', 'old' => $this->date_last_review, 'new' => $today), array('field' => 'date_next_review', 'old' => $this->date_next_review, 'new' => $next));
		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET date_last_review = '".$this->db->idate($today)."', date_next_review = ".($next ? "'".$this->db->idate($next)."'" : 'NULL').", fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $this->id;
		if (!$this->db->query($sql) || $audit->record($user, $this->eventBase().'_REVIEW', (string) $this->element, (int) $this->id, (string) $this->ref, $diff, (string) $comment) < 0) {
			$this->db->rollback();
			return $this->fail($audit->error !== '' ? $audit->error : 'BeezicmsErrorDatabase');
		}
		$this->date_last_review = $today;
		$this->date_next_review = $next;
		$this->db->commit();
		return 1;
	}

	// ------------------------------------------------------------------ status labels

	/**
	 * @param  int $mode Dolibarr status mode (0 long label, 5 badge with label...)
	 * @return string
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut((int) $this->status, $mode);
	}

	/**
	 * @param  int $status Status
	 * @param  int $mode   Mode
	 * @return string
	 */
	public function LibStatut($status, $mode = 0)
	{
		global $langs;
		$def = $this->statusDefs[(int) $status] ?? array('BeezicmsStatusDraft', 'status0');
		$label = $langs->transnoentitiesnoconv($def[0]);
		return dolGetStatus($label, $label, '', $def[1], $mode);
	}

	// ------------------------------------------------------------------ scope tags (spec 5.3)

	/**
	 * Standards the record serves. An empty list means every active standard.
	 *
	 * @return list<int>
	 */
	public function getStandards(): array
	{
		$out = array();
		$resql = $this->db->query("SELECT fk_standard FROM ".MAIN_DB_PREFIX."beezicms_record_standard WHERE entity = ".(int) $GLOBALS['conf']->entity." AND object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id." ORDER BY fk_standard");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$out[] = (int) $o->fk_standard;
		}
		return $out;
	}

	/**
	 * Replaces the tags. The trail records the old and the new list. A frozen record keeps its tags: they are part of what
	 * was approved.
	 *
	 * @param  User      $user      User (right write)
	 * @param  list<int> $standards Standard ids
	 * @param  string    $reason    Reason
	 * @return int
	 */
	public function setStandards($user, array $standards, string $reason = '')
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen()) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$standards = array_values(array_unique(array_map('intval', $standards)));
		sort($standards);
		$current = $this->getStandards();
		if ($standards === $current) {
			return 0;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_record_standard WHERE entity = ".(int) $conf->entity." AND object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id);
		foreach ($standards as $s) {
			$ok = $ok && $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_record_standard (entity, object_type, object_id, fk_standard) VALUES (".(int) $conf->entity.", '".$this->db->escape((string) $this->element)."', ".(int) $this->id.", ".$s.")");
		}
		if (!$ok || $audit->record($user, $this->eventBase().'_STANDARDS', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'standards', 'old' => implode(',', $current), 'new' => implode(',', $standards))), $reason) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	// ------------------------------------------------------------------ evidence links (spec 5.2)

	/**
	 * Requirements this record evidences: the defaults of its object type (computed at read time, so a better seed improves
	 * every record), minus the ones excluded on this record, plus the manual ones.
	 *
	 * @return list<array{req:int,key:string,standard:string,title:string,mode:string,link:int}> mode is default or manual
	 */
	public function getEvidence(): array
	{
		global $conf;
		$type = $this->db->escape((string) $this->element);
		$sel = "r.rowid AS req, r.req_key, r.title, s.code, s.edition";
		$join = " INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = %s INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard";
		$excluded = array();
		$resql = $this->db->query("SELECT fk_requirement FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE entity = ".(int) $conf->entity." AND object_type = '".$type."' AND object_id = ".(int) $this->id." AND link_mode = 'excluded'");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$excluded[(int) $o->fk_requirement] = true;
		}
		$out = array();
		// A record serves the standards it is tagged with, or every active standard when it has no tag (spec 5.3).
		$tags = $this->getStandards();
		$served = $tags ? " AND s.rowid IN (".implode(',', array_map('intval', $tags)).")" : " AND s.status = 1";
		$resql = $this->db->query("SELECT ".$sel.", 0 AS link FROM ".MAIN_DB_PREFIX."beezicms_objtype_requirement d".sprintf($join, 'd.fk_requirement')." WHERE d.object_type = '".$type."' AND r.status <> 9".$served." ORDER BY s.code, r.position");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			if (!isset($excluded[(int) $o->req])) {
				$out[] = array('req' => (int) $o->req, 'key' => (string) $o->req_key, 'standard' => $o->code.' '.$o->edition, 'title' => (string) $o->title, 'mode' => 'default', 'link' => 0);
			}
		}
		$resql = $this->db->query("SELECT ".$sel.", l.rowid AS link FROM ".MAIN_DB_PREFIX."beezicms_evidence_link l".sprintf($join, 'l.fk_requirement')." WHERE l.entity = ".(int) $conf->entity." AND l.object_type = '".$type."' AND l.object_id = ".(int) $this->id." AND l.link_mode = 'manual' ORDER BY s.code, r.position");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$out[] = array('req' => (int) $o->req, 'key' => (string) $o->req_key, 'standard' => $o->code.' '.$o->edition, 'title' => (string) $o->title, 'mode' => 'manual', 'link' => (int) $o->link);
		}
		return $out;
	}

	/**
	 * Adds a manual link, or excludes a default link for this record only (EV3).
	 *
	 * @param  User   $user    User (right write)
	 * @param  int    $req     Requirement id
	 * @param  string $mode    manual or excluded
	 * @param  string $comment Comment
	 * @return int             Link id, or -1
	 */
	public function addEvidenceLink($user, int $req, string $mode = 'manual', string $comment = '')
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!in_array($mode, array('manual', 'excluded'), true) || $req <= 0) {
			return $this->fail('BeezicmsErrorBadValue');
		}
		$resql = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE rowid = ".$req." AND entity = 0 AND status <> 9");
		if (!$resql || $this->db->num_rows($resql) === 0) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$resql = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE entity = ".(int) $conf->entity." AND object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id." AND fk_requirement = ".$req." AND link_mode = '".$mode."'");
		if ($resql && ($o = $this->db->fetch_object($resql))) {
			return (int) $o->rowid;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_evidence_link (entity, object_type, object_id, fk_requirement, link_mode, comment, fk_user_creat, date_creation) VALUES (".(int) $conf->entity.", '".$this->db->escape((string) $this->element)."', ".(int) $this->id.", ".$req.", '".$mode."', ".($comment === '' ? 'NULL' : "'".$this->db->escape($comment)."'").", ".(int) $user->id.", '".$this->db->idate(dol_now())."')");
		$id = $ok ? (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_evidence_link') : 0;
		if (!$ok || $audit->record($user, $this->eventBase().'_EVIDENCE_'.strtoupper($mode === 'manual' ? 'ADD' : 'EXCLUDE'), (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_requirement', 'old' => null, 'new' => $req)), $comment) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return $id;
	}

	/**
	 * Removes a manual link or lifts an exclusion (the default link comes back).
	 *
	 * @param  User $user User (right write)
	 * @param  int  $link Link id (from getEvidence() or the exclusion row)
	 * @return int
	 */
	public function removeEvidenceLink($user, int $link)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$resql = $this->db->query("SELECT rowid, fk_requirement, link_mode FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE rowid = ".$link." AND entity = ".(int) $conf->entity." AND object_type = '".$this->db->escape((string) $this->element)."' AND object_id = ".(int) $this->id);
		$o = $resql ? $this->db->fetch_object($resql) : null;
		if (!$o) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE rowid = ".$link)
			|| $audit->record($user, $this->eventBase().'_EVIDENCE_REMOVE', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_requirement', 'old' => (int) $o->fk_requirement, 'new' => null)), (string) $o->link_mode) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}
}
