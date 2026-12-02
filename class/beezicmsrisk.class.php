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
 * \file    class/beezicmsrisk.class.php
 * \ingroup beezicms
 * \brief   Risk and opportunity register (spec 6.4). Scores come from the scales of the dictionaries (default 5x5, D7); the method
 *          version is a fingerprint of those scales, stored on every risk so an old assessment can be read with the scales in force
 *          at the time (RK2). Status: 0 identified, 1 assessed, 2 treatment planned, 3 treated (residual risk accepted by a named
 *          person), 4 monitored, 9 closed (reason required).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Risk or opportunity with owner, assessment, treatment and acceptance.
 */
class BeezicmsRisk extends BeezicmsCommonObject
{
	public $element = 'beezicms_risk';
	public $table_element = 'beezicms_risk';
	public $picto = 'fa-exclamation-triangle';
	public $family = 'risk';
	public $refPrefix = 'RSK';
	public $reviewable = true;
	public $initialStatus = 0;
	public $frozenStatuses = array(3, 4);
	public $titleField = 'label';
	public $listFields = array('ref', 'kind', 'label', 'fk_user_owner', 'inherent_level', 'residual_level', 'date_next_review', 'status');
	public $filterFields = array('kind', 'domain', 'fk_user_owner', 'inherent_likelihood', 'inherent_impact', 'residual_likelihood', 'residual_impact', 'acceptance_status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusIdentified', 'status0'),
		1 => array('BeezicmsStatusAssessed', 'status1'),
		2 => array('BeezicmsStatusTreatmentPlanned', 'status3'),
		3 => array('BeezicmsStatusTreated', 'status4'),
		4 => array('BeezicmsStatusMonitored', 'status4'),
		9 => array('BeezicmsStatusClosed', 'status9'),
	);
	public $transitions = array(0 => array(1, 9), 1 => array(2, 9), 2 => array(1, 3, 9), 3 => array(1, 4, 9), 4 => array(1, 9), 9 => array());

	/** @var string|null */
	public $kind;
	/** @var string|null */
	public $label;
	/** @var string|null */
	public $domain;
	/** @var string|null */
	public $threat;
	/** @var string|null */
	public $vulnerability;
	/** @var string|null */
	public $consequence;
	/** @var int|string|null */
	public $fk_user_owner;
	/** @var string|null */
	public $method_version;
	/** @var int|string|null */
	public $inherent_likelihood;
	/** @var int|string|null */
	public $inherent_impact;
	/** @var int|string|null */
	public $inherent_score;
	/** @var string|null */
	public $inherent_level;
	/** @var string|null */
	public $treatment_option;
	/** @var string|null */
	public $treatment_rationale;
	/** @var int|string|null */
	public $residual_likelihood;
	/** @var int|string|null */
	public $residual_impact;
	/** @var int|string|null */
	public $residual_score;
	/** @var string|null */
	public $residual_level;
	/** @var int|string|null */
	public $acceptance_status;
	/** @var int|string|null */
	public $fk_user_accept;
	/** @var int|string|null */
	public $date_accept;
	/** @var string|null */
	public $accept_comment;
	/** @var int|string|null */
	public $date_identified;
	/** @var int|string|null */
	public $date_last_review;
	/** @var int|string|null */
	public $review_interval_months;
	/** @var int|string|null */
	public $date_next_review;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		$domains = array('information_security' => 'BeezicmsDomainInfoSec', 'quality' => 'BeezicmsDomainQuality', 'ai' => 'BeezicmsDomainAi', 'privacy' => 'BeezicmsDomainPrivacy', 'continuity' => 'BeezicmsDomainContinuity', 'other' => 'BeezicmsLegalOther');
		$treat = array('modify' => 'BeezicmsTreatModify', 'retain' => 'BeezicmsTreatRetain', 'avoid' => 'BeezicmsTreatAvoid', 'share' => 'BeezicmsTreatShare', 'pursue' => 'BeezicmsTreatPursue', 'ignore' => 'BeezicmsTreatIgnore');
		$accept = array('0' => 'BeezicmsAcceptNotDecided', '1' => 'BeezicmsAcceptAccepted', '2' => 'BeezicmsAcceptNotAccepted');
		return array(
			'kind' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_kind', 'enabled' => 1, 'position' => 20, 'notnull' => 0, 'visible' => 1, 'input' => 'select', 'options' => array('risk' => 'BeezicmsKindRisk', 'opportunity' => 'BeezicmsKindOpportunity'), 'required' => 1, 'default' => 'risk'),
			'label' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_label', 'enabled' => 1, 'position' => 30, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'required' => 1, 'searchall' => 1),
			'domain' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_domain', 'enabled' => 1, 'position' => 40, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => $domains),
			'threat' => array('type' => 'text', 'label' => 'BeezicmsField_threat', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'searchall' => 1),
			'vulnerability' => array('type' => 'text', 'label' => 'BeezicmsField_vulnerability', 'enabled' => 1, 'position' => 51, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'consequence' => array('type' => 'text', 'label' => 'BeezicmsField_consequence', 'enabled' => 1, 'position' => 52, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'fk_user_owner' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_owner', 'enabled' => 1, 'position' => 60, 'notnull' => -1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'method_version' => array('type' => 'varchar(32)', 'label' => 'BeezicmsField_method_version', 'enabled' => 1, 'position' => 65, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'text'),
			'inherent_likelihood' => array('type' => 'smallint', 'label' => 'BeezicmsField_inherent_likelihood', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'dict' => 'likelihood'),
			'inherent_impact' => array('type' => 'smallint', 'label' => 'BeezicmsField_inherent_impact', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'dict' => 'impact'),
			'inherent_score' => array('type' => 'integer', 'label' => 'BeezicmsField_inherent_score', 'enabled' => 1, 'position' => 72, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'number'),
			'inherent_level' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_inherent_level', 'enabled' => 1, 'position' => 73, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'select', 'dict' => 'risklevel'),
			'treatment_option' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_treatment_option', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'select', 'options' => $treat),
			'treatment_rationale' => array('type' => 'text', 'label' => 'BeezicmsField_treatment_rationale', 'enabled' => 1, 'position' => 81, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea'),
			'residual_likelihood' => array('type' => 'smallint', 'label' => 'BeezicmsField_residual_likelihood', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'dict' => 'likelihood'),
			'residual_impact' => array('type' => 'smallint', 'label' => 'BeezicmsField_residual_impact', 'enabled' => 1, 'position' => 91, 'notnull' => -1, 'visible' => 3, 'input' => 'select', 'dict' => 'impact'),
			'residual_score' => array('type' => 'integer', 'label' => 'BeezicmsField_residual_score', 'enabled' => 1, 'position' => 92, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'number'),
			'residual_level' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_residual_level', 'enabled' => 1, 'position' => 93, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'select', 'dict' => 'risklevel'),
			'acceptance_status' => array('type' => 'smallint', 'label' => 'BeezicmsField_acceptance_status', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'select', 'options' => $accept, 'default' => '0'),
			'fk_user_accept' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user_accept', 'enabled' => 1, 'position' => 101, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'user'),
			'date_accept' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_accept', 'enabled' => 1, 'position' => 102, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
			'accept_comment' => array('type' => 'text', 'label' => 'BeezicmsField_accept_comment', 'enabled' => 1, 'position' => 103, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'input' => 'textarea'),
			'date_identified' => array('type' => 'date', 'label' => 'BeezicmsField_date_identified', 'enabled' => 1, 'position' => 110, 'notnull' => -1, 'visible' => 3, 'input' => 'date'),
			'date_last_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_last_review', 'enabled' => 1, 'position' => 120, 'notnull' => -1, 'visible' => 4, 'input' => 'date'),
			'review_interval_months' => array('type' => 'integer', 'label' => 'BeezicmsField_review_interval_months', 'enabled' => 1, 'position' => 121, 'notnull' => -1, 'visible' => 3, 'input' => 'number'),
			'date_next_review' => array('type' => 'date', 'label' => 'BeezicmsField_date_next_review', 'enabled' => 1, 'position' => 122, 'notnull' => -1, 'visible' => 5, 'noteditable' => 1, 'input' => 'date'),
		);
	}

	// ------------------------------------------------------------------ method (scales, bands, version)

	/**
	 * Level bands of the dictionary (code, min, max), lowest first. Falls back to the default 5x5 bands.
	 *
	 * @param  DoliDB $db Database
	 * @return list<array{min:int,max:int,code:string}>
	 */
	public static function bands(DoliDB $db): array
	{
		$out = array();
		$r = $db->query("SELECT code, value_min, value_max FROM ".MAIN_DB_PREFIX."c_beezicms_risklevel WHERE active = 1 AND entity IN (0, ".(int) $GLOBALS['conf']->entity.") ORDER BY value_min");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[] = array('min' => (int) $o->value_min, 'max' => (int) $o->value_max, 'code' => (string) $o->code);
		}
		return $out ?: beezicmsDefaultRiskBands();
	}

	/**
	 * Highest value of a scale (likelihood or impact dictionary).
	 *
	 * @param  DoliDB $db   Database
	 * @param  string $dict likelihood or impact
	 * @return int
	 */
	public static function scaleMax(DoliDB $db, string $dict): int
	{
		$r = $db->query("SELECT MAX(value) AS m FROM ".MAIN_DB_PREFIX."c_beezicms_".($dict === 'impact' ? 'impact' : 'likelihood')." WHERE active = 1");
		$o = $r ? $db->fetch_object($r) : null;
		return $o && (int) $o->m > 0 ? (int) $o->m : 5;
	}

	/**
	 * Method version: a fingerprint of the scales and bands in force (RK2). It changes when a scale is edited in the dictionaries.
	 *
	 * @param  DoliDB $db Database
	 * @return string     For example M-3f9a1c20
	 */
	public static function methodVersion(DoliDB $db): string
	{
		$parts = array();
		foreach (array('likelihood' => 'code, label, value', 'impact' => 'code, label, value', 'risklevel' => 'code, label, value_min, value_max') as $dict => $cols) {
			$r = $db->query("SELECT ".$cols." FROM ".MAIN_DB_PREFIX."c_beezicms_".$dict." WHERE active = 1 ORDER BY rowid");
			while ($r && ($o = $db->fetch_row($r))) {
				$parts[] = $dict.'|'.implode('|', $o);
			}
		}
		return 'M-'.substr(hash('sha256', implode("\n", $parts)), 0, 8);
	}

	/**
	 * Rank of a level code in the bands (0 = lowest).
	 *
	 * @param  DoliDB $db   Database
	 * @param  string $code Level code
	 * @return int          -1 when unknown
	 */
	public static function levelRank(DoliDB $db, string $code): int
	{
		foreach (self::bands($db) as $i => $b) {
			if ($b['code'] === $code) {
				return $i;
			}
		}
		return -1;
	}

	/**
	 * Whether a residual level is above the acceptance threshold (BEEZICMS_RISK_ACCEPT_THRESHOLD, default "low").
	 *
	 * @return bool
	 */
	public function residualAboveThreshold(): bool
	{
		$thr = self::levelRank($this->db, getDolGlobalString('BEEZICMS_RISK_ACCEPT_THRESHOLD', 'low'));
		return self::levelRank($this->db, (string) $this->residual_level) > $thr;
	}

	/**
	 * Computes the scores. A stored score is kept when its likelihood and impact did not change, so editing the scales later never
	 * rewrites an old assessment (RK2); when they change the score is recomputed and the record takes the current method version.
	 *
	 * @return void
	 */
	protected function prepareSave(): void
	{
		$bands = self::bands($this->db);
		$stored = null;
		if ((int) $this->id > 0) {
			$r = $this->db->query("SELECT inherent_likelihood, inherent_impact, inherent_score, inherent_level, residual_likelihood, residual_impact, residual_score, residual_level FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".(int) $this->id);
			$stored = $r ? $this->db->fetch_object($r) : null;
		}
		$changed = false;
		foreach (array('inherent', 'residual') as $p) {
			$l = $p.'_likelihood';
			$i = $p.'_impact';
			$s = $p.'_score';
			$lv = $p.'_level';
			if ($this->$l === null || $this->$l === '' || $this->$i === null || $this->$i === '') {
				$this->$s = null;
				$this->$lv = null;
				continue;
			}
			if ($stored && (string) $stored->$l === (string) $this->$l && (string) $stored->$i === (string) $this->$i && $stored->$s !== null) {
				$this->$s = (int) $stored->$s;
				$this->$lv = (string) $stored->$lv;
				continue;
			}
			$res = beezicmsRiskScore((int) $this->$l, (int) $this->$i, $bands);
			$this->$s = $res['score'];
			$this->$lv = $res['level'];
			$changed = true;
		}
		if (empty($this->method_version) || $changed) {
			$this->method_version = self::methodVersion($this->db);
		}
	}

	/**
	 * Values must be on the scales; the treatment option must fit the kind (opportunities pursue or ignore).
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		foreach (array('inherent', 'residual') as $p) {
			foreach (array('likelihood' => self::scaleMax($this->db, 'likelihood'), 'impact' => self::scaleMax($this->db, 'impact')) as $axis => $max) {
				$f = $p.'_'.$axis;
				if ($this->$f !== null && $this->$f !== '' && ((int) $this->$f < 1 || (int) $this->$f > $max)) {
					return 'BeezicmsErrorRiskScale';
				}
			}
		}
		$opt = (string) $this->treatment_option;
		if ($opt !== '') {
			$allowed = ($this->kind === 'opportunity') ? array('pursue', 'ignore') : array('modify', 'retain', 'avoid', 'share');
			if (!in_array($opt, $allowed, true)) {
				return 'BeezicmsErrorRiskTreatmentKind';
			}
		}
		return '';
	}

	// ------------------------------------------------------------------ workflow

	/**
	 * Identified to assessed: needs inherent likelihood, impact and an owner.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function assess($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->inherent_likelihood === null || $this->inherent_likelihood === '' || $this->inherent_impact === null || $this->inherent_impact === '' || (int) $this->fk_user_owner <= 0) {
			return $this->fail('BeezicmsErrorRiskAssess');
		}
		return $this->changeStatus($user, 1, 'ASSESS');
	}

	/**
	 * Assessed to treatment planned: needs a treatment option and, unless the risk is retained (or the opportunity ignored), at
	 * least one control link or action.
	 *
	 * @param  User $user User (right write)
	 * @return int
	 */
	public function planTreatment($user)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$opt = (string) $this->treatment_option;
		if ($opt === '') {
			return $this->fail('BeezicmsErrorRiskTreatmentOption');
		}
		if (!in_array($opt, array('retain', 'ignore'), true) && count($this->getControls()) === 0 && $this->countActions() === 0) {
			return $this->fail('BeezicmsErrorRiskNeedControl');
		}
		return $this->changeStatus($user, 2, 'PLAN');
	}

	/**
	 * Acceptance of the residual risk by a named person (RK1): the owner, or a delegate with the approve right when
	 * BEEZICMS_RISK_ACCEPT_DELEGATE is on. A residual level above the threshold must be confirmed.
	 *
	 * @param  User   $user         Acceptor (right approve)
	 * @param  string $comment      Comment
	 * @param  bool   $confirmAbove Confirmation that the residual risk is above the acceptance threshold
	 * @return int
	 */
	public function accept($user, $comment = '', $confirmAbove = false)
	{
		if ((int) $this->status !== 2) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ((int) $this->fk_user_owner !== (int) $user->id && !getDolGlobalInt('BEEZICMS_RISK_ACCEPT_DELEGATE', 0)) {
			return $this->fail('BeezicmsErrorRiskAcceptOwner');
		}
		if ($this->residual_likelihood === null || $this->residual_likelihood === '' || $this->residual_impact === null || $this->residual_impact === '') {
			return $this->fail('BeezicmsErrorRiskResidual');
		}
		if ($this->residualAboveThreshold() && !$confirmAbove) {
			return $this->fail('BeezicmsErrorRiskAboveThreshold');
		}
		if ($this->residualAboveThreshold() && !beezicmsIsTopManagement($user)) {
			return $this->fail('BeezicmsErrorTopManagement');
		}
		$now = dol_now();
		$esc = $comment === '' ? 'NULL' : "'".$this->db->escape((string) $comment)."'";
		$this->pendingColumnsSql = ", acceptance_status = 1, fk_user_accept = ".(int) $user->id.", date_accept = '".$this->db->idate($now)."', accept_comment = ".$esc;
		$extra = array(array('field' => 'acceptance_status', 'old' => 0, 'new' => 1), array('field' => 'fk_user_accept', 'old' => null, 'new' => (int) $user->id), array('field' => 'residual_level', 'old' => null, 'new' => (string) $this->residual_level));
		$res = $this->changeStatus($user, 3, 'ACCEPT', (string) $comment, $extra);
		if ($res > 0) {
			$this->acceptance_status = 1;
			$this->fk_user_accept = (int) $user->id;
			$this->date_accept = $now;
			$this->accept_comment = (string) $comment;
		}
		return $res;
	}

	/**
	 * A review of an accepted risk either confirms the assessment (next review date computed, risk monitored) or reopens it.
	 *
	 * @param  User   $user    User (right write)
	 * @param  string $comment Comment
	 * @return int
	 */
	public function confirmReview($user, $comment = '')
	{
		if (!in_array((int) $this->status, array(3, 4), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		if ($this->markReviewed($user, (string) $comment) < 0) {
			return -1;
		}
		return (int) $this->status === 3 ? $this->changeStatus($user, 4, 'MONITOR') : 1;
	}

	/**
	 * Reopens an accepted risk to "assessed" with a reason; the acceptance is cleared (it stays in the trail).
	 *
	 * @param  User   $user   User (right approve)
	 * @param  string $reason Reason (required)
	 * @return int
	 */
	public function reopen($user, $reason)
	{
		if (!$this->can($user, 'approve')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (trim((string) $reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		$this->pendingColumnsSql = ", acceptance_status = 0, fk_user_accept = NULL, date_accept = NULL, accept_comment = NULL";
		$res = $this->changeStatus($user, 1, 'REOPEN', (string) $reason, array(array('field' => 'acceptance_status', 'old' => 1, 'new' => 0)));
		if ($res > 0) {
			$this->acceptance_status = 0;
			$this->fk_user_accept = null;
			$this->date_accept = null;
		}
		return $res;
	}

	/**
	 * Closing needs a reason.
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
		return $this->changeStatus($user, 9, 'CLOSE', (string) $reason);
	}

	/**
	 * @param  User $user User
	 * @return list<array<string,mixed>>
	 */
	public function workflowActions($user): array
	{
		$st = (int) $this->status;
		$out = array();
		if ($st === 0 && $this->can($user, 'write')) {
			$out[] = array('action' => 'assess', 'label' => 'BeezicmsRiskAssess', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 1 && $this->can($user, 'write')) {
			$out[] = array('action' => 'plan', 'label' => 'BeezicmsRiskPlan', 'css' => 'butAction', 'fields' => array());
		}
		if ($st === 2 && $this->can($user, 'approve')) {
			$out[] = array('action' => 'accept', 'label' => 'BeezicmsRiskAccept', 'css' => 'butAction', 'fields' => array(array('comment', 'text', 'BeezicmsComment', 0), array('confirm', 'check', 'BeezicmsRiskConfirmAbove', 0)));
		}
		if (in_array($st, array(3, 4), true) && $this->can($user, 'write')) {
			$out[] = array('action' => 'confirmreview', 'label' => 'BeezicmsRiskConfirmReview', 'css' => 'butAction', 'fields' => array(array('comment', 'text', 'BeezicmsComment', 0)));
		}
		if (in_array($st, array(3, 4), true) && $this->can($user, 'approve')) {
			$out[] = array('action' => 'reopen', 'label' => 'BeezicmsRiskReopen', 'css' => 'butActionDelete', 'fields' => array(array('reason', 'text', 'BeezicmsReason', 1)));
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
			case 'assess':
				return $this->assess($user);
			case 'plan':
				return $this->planTreatment($user);
			case 'accept':
				return $this->accept($user, (string) ($args['comment'] ?? ''), !empty($args['confirm']));
			case 'confirmreview':
				return $this->confirmReview($user, (string) ($args['comment'] ?? ''));
			case 'reopen':
				return $this->reopen($user, (string) ($args['reason'] ?? ''));
		}
		return parent::runWorkflow($action, $user, $args);
	}

	// ------------------------------------------------------------------ links

	/**
	 * @return list<array{id:int,ref:string,label:string}> Assets concerned by the risk
	 */
	public function getAssets(): array
	{
		$out = array();
		$r = $this->db->query("SELECT a.rowid, a.ref, a.label FROM ".MAIN_DB_PREFIX."beezicms_asset a INNER JOIN ".MAIN_DB_PREFIX."beezicms_risk_asset l ON l.fk_asset = a.rowid WHERE l.fk_risk = ".(int) $this->id." ORDER BY a.rowid");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('id' => (int) $o->rowid, 'ref' => (string) $o->ref, 'label' => (string) $o->label);
		}
		return $out;
	}

	/**
	 * Replaces the assets of the risk. Refused on a frozen risk. One trail row.
	 *
	 * @param  User      $user  User (right write)
	 * @param  list<int> $ids   Asset ids
	 * @return int
	 */
	public function setAssets($user, array $ids)
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen() || (int) $this->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$ids = array_values(array_unique(array_map('intval', $ids)));
		sort($ids);
		$valid = array();
		foreach ($ids as $a) {
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_asset WHERE rowid = ".$a." AND entity IN (".getEntity('beezicms_asset').")");
			if ($r && $this->db->num_rows($r) > 0) {
				$valid[] = $a;
			}
		}
		$current = array_map(static function ($x) {
			return $x['id'];
		}, $this->getAssets());
		if ($valid === $current) {
			return 0;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_risk_asset WHERE fk_risk = ".(int) $this->id);
		foreach ($valid as $a) {
			$ok = $ok && $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_risk_asset (entity, fk_risk, fk_asset) VALUES (".(int) $conf->entity.", ".(int) $this->id.", ".$a.")");
		}
		if (!$ok || $audit->record($user, $this->eventBase().'_ASSETS', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'assets', 'old' => implode(',', $current), 'new' => implode(',', $valid))), '') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @return list<array{link:int,req:int,key:string,standard:string,title:string,role:string}> Controls linked to the risk
	 */
	public function getControls(): array
	{
		$out = array();
		$r = $this->db->query("SELECT l.rowid AS link, l.role, r.rowid AS req, r.req_key, r.title, s.code, s.edition FROM ".MAIN_DB_PREFIX."beezicms_risk_control l INNER JOIN ".MAIN_DB_PREFIX."beezicms_requirement r ON r.rowid = l.fk_requirement INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard WHERE l.fk_risk = ".(int) $this->id." ORDER BY s.code, r.position");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = array('link' => (int) $o->link, 'req' => (int) $o->req, 'key' => (string) $o->req_key, 'standard' => $o->code.' '.$o->edition, 'title' => (string) $o->title, 'role' => (string) $o->role);
		}
		return $out;
	}

	/**
	 * Links a control (an Annex A requirement) to the risk, as existing or planned. The SoA proposes it as applicable (SA3).
	 *
	 * @param  User   $user User (right write)
	 * @param  int    $req  Requirement id (kind control)
	 * @param  string $role existing or planned
	 * @return int          Link id, or -1
	 */
	public function addControl($user, int $req, string $role = 'planned')
	{
		global $conf;
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen() || (int) $this->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		if (!in_array($role, array('existing', 'planned'), true)) {
			return $this->fail('BeezicmsErrorBadValue');
		}
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE rowid = ".$req." AND entity = 0 AND kind = 'control' AND status <> 9");
		if (!$r || $this->db->num_rows($r) === 0) {
			return $this->fail('BeezicmsErrorRiskControl');
		}
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_risk_control WHERE fk_risk = ".(int) $this->id." AND fk_requirement = ".$req." AND role = '".$role."'");
		if ($r && ($o = $this->db->fetch_object($r))) {
			return (int) $o->rowid;
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_risk_control (entity, fk_risk, fk_requirement, role) VALUES (".(int) $conf->entity.", ".(int) $this->id.", ".$req.", '".$role."')");
		$id = $ok ? (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_risk_control') : 0;
		if (!$ok || $audit->record($user, $this->eventBase().'_CONTROL_ADD', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_requirement', 'old' => null, 'new' => $req), array('field' => 'role', 'old' => null, 'new' => $role)), '') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return $id;
	}

	/**
	 * @param  User $user User (right write)
	 * @param  int  $link Link id
	 * @return int
	 */
	public function removeControl($user, int $link)
	{
		if (!$this->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($this->isFrozen() || (int) $this->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$r = $this->db->query("SELECT fk_requirement FROM ".MAIN_DB_PREFIX."beezicms_risk_control WHERE rowid = ".$link." AND fk_risk = ".(int) $this->id);
		$o = $r ? $this->db->fetch_object($r) : null;
		if (!$o) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		if (!$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_risk_control WHERE rowid = ".$link)
			|| $audit->record($user, $this->eventBase().'_CONTROL_REMOVE', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'fk_requirement', 'old' => (int) $o->fk_requirement, 'new' => null)), '') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @return int Number of actions (not cancelled) that treat this risk
	 */
	public function countActions(): int
	{
		$r = $this->db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_action WHERE fk_risk = ".(int) $this->id." AND status <> 9 AND entity IN (".getEntity('beezicms_action').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		return $o ? (int) $o->n : 0;
	}

	/**
	 * Counts of risks per likelihood and impact for the heat map (RK5): the same filters as the list, so a cell equals its list.
	 *
	 * @param  DoliDB               $db       Database
	 * @param  bool                 $residual Residual values instead of inherent
	 * @param  array<string,string> $filters  kind, domain, fk_user_owner, standard (id of a standard tag)
	 * @return array<int,array<int,int>>      [likelihood][impact] => count
	 */
	public static function heatmap(DoliDB $db, bool $residual, array $filters = array()): array
	{
		$p = $residual ? 'residual' : 'inherent';
		$sql = "SELECT t.".$p."_likelihood AS l, t.".$p."_impact AS i, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_risk t WHERE t.entity IN (".getEntity('beezicms_risk').") AND t.status <> 9 AND t.".$p."_likelihood IS NOT NULL AND t.".$p."_impact IS NOT NULL";
		foreach (array('kind', 'domain', 'fk_user_owner') as $f) {
			if (!empty($filters[$f])) {
				$sql .= " AND t.".$f." = '".$db->escape((string) $filters[$f])."'";
			}
		}
		$sql .= " GROUP BY t.".$p."_likelihood, t.".$p."_impact";
		$out = array();
		$r = $db->query($sql);
		while ($r && ($o = $db->fetch_object($r))) {
			$out[(int) $o->l][(int) $o->i] = (int) $o->n;
		}
		return $out;
	}
}
