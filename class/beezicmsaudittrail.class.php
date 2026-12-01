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
 * \file    class/beezicmsaudittrail.class.php
 * \ingroup beezicms
 * \brief   Append-only, hash-chained audit trail (spec 5.1). Written by BeezicmsCommonObject inside the transaction of
 *          the business change; nothing in the module updates or deletes a trail row.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/../lib/beezicms.lib.php';

/**
 * Audit trail of BeezICMS.
 */
class BeezicmsAuditTrail
{
	/** @var string Origin written for the rows recorded without an explicit one: 'ui' on the pages, 'api' during a REST request (spec 8.5, API3) */
	public static $defaultOrigin = 'ui';

	/** @var string */
	public $error = '';

	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Writes one trail row. Must be called inside the transaction of the business change: the head row of the entity is
	 * locked with SELECT ... FOR UPDATE, so two concurrent writers get consecutive sequence numbers. The caller rolls
	 * back its change when this returns a negative value.
	 *
	 * @param  User                          $user       Acting user (id 0 / empty for cron)
	 * @param  string                        $eventCode  E.g. BEEZICMS_RISK_CREATE
	 * @param  string                        $objectType Element of the object (beezicms_risk)
	 * @param  int                           $objectId   Object id
	 * @param  string                        $objectRef  Reference, copied so the trail stays readable
	 * @param  list<array<string,mixed>>|null $diff      Field differences (beezicmsDiff()), null when there is none
	 * @param  string                        $reason     Reason (required by the caller for approvals, reopenings, withdrawals)
	 * @param  string                        $origin     ui, api, cron, import or ai
	 * @param  int|null                      $entity     Entity, current one by default
	 * @return int                                       seq written, or -1 on error ($this->error)
	 */
	public function record($user, string $eventCode, string $objectType = '', int $objectId = 0, string $objectRef = '', ?array $diff = null, string $reason = '', string $origin = 'ui', ?int $entity = null): int
	{
		global $conf;
		$entity = $entity ?? (int) $conf->entity;
		$this->error = '';
		if ($origin === 'ui') {
			$origin = self::$defaultOrigin;
		}

		$prevHash = BEEZICMS_GENESIS_HASH;
		$lastSeq = 0;
		$resql = $this->db->query("SELECT last_seq, last_hash FROM ".MAIN_DB_PREFIX."beezicms_audittrail_head WHERE entity = ".$entity." FOR UPDATE");
		if (!$resql) {
			$this->error = 'BeezicmsErrorDatabase';
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return -1;
		}
		$head = $this->db->fetch_object($resql);
		if ($head) {
			$lastSeq = (int) $head->last_seq;
			$prevHash = (string) $head->last_hash;
		} else {
			// First row of this entity. A concurrent first writer makes this insert fail on the primary key: the
			// caller's transaction is rolled back and the action can be repeated.
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_audittrail_head (entity, last_seq, last_hash) VALUES (".$entity.", 0, '".BEEZICMS_GENESIS_HASH."')";
			if (!$this->db->query($sql)) {
				$this->error = 'BeezicmsErrorDatabase';
				dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
				return -1;
			}
		}

		$seq = $lastSeq + 1;
		$userId = is_object($user) ? (int) $user->id : 0;
		$fullname = (is_object($user) && $userId > 0) ? trim((string) $user->getFullName($GLOBALS['langs'])) : '';
		$ip = function_exists('getUserRemoteIP') ? (string) getUserRemoteIP() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
		$now = dol_now();
		$none = static function ($v) {
			return ($v === null || $v === '') ? null : $v;
		};
		$row = array(
			'seq' => $seq,
			'entity' => $entity,
			'event_code' => $eventCode,
			'object_type' => $none($objectType),
			'object_id' => $objectId > 0 ? $objectId : null,
			'object_ref' => $none(dol_substr($objectRef, 0, 128)),
			'fk_user' => $userId,
			'user_login' => $none(is_object($user) ? (string) $user->login : ''),
			'user_fullname' => $none($fullname),
			'date_event_utc' => beezicmsIsoUtc($now),
			'ip_address' => $none(dol_substr($ip, 0, 64)),
			'origin' => $origin,
			'diff_json' => $diff === null || $diff === array() ? null : beezicmsCanonicalJson($diff),
			'reason' => $none($reason),
		);
		$rowHash = beezicmsRowHash($row, $prevHash);
		$hmac = null;
		$secret = beezicmsInstanceSecret();
		if (getDolGlobalInt('BEEZICMS_TRAIL_HMAC', 1) && $secret !== '') {
			$hmac = beezicmsRowHmac($rowHash, $secret);
		}

		$e = function ($v) {
			return $v === null ? 'NULL' : "'".$this->db->escape((string) $v)."'";
		};
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_audittrail (entity, seq, event_code, object_type, object_id, object_ref, fk_user, user_login, user_fullname, date_event_utc, ip_address, origin, diff_json, reason, prev_hash, row_hash, hmac) VALUES (";
		$sql .= $entity.", ".$seq.", ".$e($row['event_code']).", ".$e($row['object_type']).", ".($row['object_id'] === null ? 'NULL' : (int) $row['object_id']).", ".$e($row['object_ref']).", ".$userId.", ".$e($row['user_login']).", ".$e($row['user_fullname']).", '".gmdate('Y-m-d H:i:s', $now)."', ".$e($row['ip_address']).", ".$e($row['origin']).", ".$e($row['diff_json']).", ".$e($row['reason']).", '".$prevHash."', '".$rowHash."', ".$e($hmac).")";
		if (!$this->db->query($sql)) {
			$this->error = 'BeezicmsErrorDatabase';
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return -1;
		}
		$sql = "UPDATE ".MAIN_DB_PREFIX."beezicms_audittrail_head SET last_seq = ".$seq.", last_hash = '".$rowHash."' WHERE entity = ".$entity;
		if (!$this->db->query($sql)) {
			$this->error = 'BeezicmsErrorDatabase';
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return -1;
		}
		return $seq;
	}

	/**
	 * Recomputes the whole chain of an entity and stores the result in llx_beezicms_audittrail_check.
	 * Used by the daily cron job (BeezicmsAuditTrail::verifyChain) and the trail page.
	 *
	 * @param  int|null $entity Entity, current by default
	 * @param  bool     $store  Write the result in the check table
	 * @return array{valid:bool,count:int,broken_seq:?int,reason:string,last_hash:string,last_seq:int}
	 */
	public function verify(?int $entity = null, bool $store = true): array
	{
		global $conf;
		$entity = $entity ?? (int) $conf->entity;
		$secret = beezicmsInstanceSecret();
		$prev = BEEZICMS_GENESIS_HASH;
		$next = 1;
		$total = 0;
		$result = array('valid' => true, 'count' => 0, 'broken_seq' => null, 'reason' => '', 'last_hash' => $prev, 'last_seq' => 0);
		$after = 0;
		do {
			$rows = array();
			$sql = "SELECT * FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE entity = ".$entity." AND seq > ".$after." ORDER BY seq ASC LIMIT 2000";
			$resql = $this->db->query($sql);
			if (!$resql) {
				$result = array('valid' => false, 'count' => $total, 'broken_seq' => null, 'reason' => 'database error', 'last_hash' => $prev, 'last_seq' => $next - 1);
				break;
			}
			while ($obj = $this->db->fetch_object($resql)) {
				$rows[] = $this->rowFromObject($obj);
			}
			if (!$rows) {
				break;
			}
			$result = beezicmsVerifyChain($rows, $secret !== '' ? $secret : null, $prev, $next);
			$total += $result['count'];
			$result['count'] = $total;
			if (!$result['valid']) {
				break;
			}
			$prev = $result['last_hash'];
			$next = $result['last_seq'] + 1;
			$after = $result['last_seq'];
		} while (count($rows) === 2000);

		if ($result['valid']) {
			// The head must agree with the last row: a deleted tail would otherwise go unnoticed.
			$resql = $this->db->query("SELECT last_seq, last_hash FROM ".MAIN_DB_PREFIX."beezicms_audittrail_head WHERE entity = ".$entity);
			$head = $resql ? $this->db->fetch_object($resql) : null;
			if ($head && ((int) $head->last_seq !== (int) $result['last_seq'] || (string) $head->last_hash !== (string) $result['last_hash'])) {
				$result['valid'] = false;
				$result['broken_seq'] = (int) $result['last_seq'] + 1;
				$result['reason'] = 'head does not match the last row (rows deleted at the end)';
			}
		}
		$result['count'] = $total;
		if ($store) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_audittrail_check (entity, date_check, rows_checked, valid, broken_seq, reason, anchor_seq, anchor_hash) VALUES (";
			$sql .= $entity.", '".$this->db->idate(dol_now())."', ".$total.", ".($result['valid'] ? 1 : 0).", ".($result['broken_seq'] === null ? 'NULL' : (int) $result['broken_seq']).", ".($result['reason'] === '' ? 'NULL' : "'".$this->db->escape($result['reason'])."'").", ".(int) $result['last_seq'].", '".$this->db->escape($result['last_hash'])."')";
			$this->db->query($sql);
		}
		return $result;
	}

	/**
	 * Converts a database row to the array that was hashed (date in ISO 8601 UTC, empty values null).
	 *
	 * @param  object $obj Row of llx_beezicms_audittrail
	 * @return array<string,mixed>
	 */
	private function rowFromObject($obj): array
	{
		$dt = (string) $obj->date_event_utc;
		$ts = (int) strtotime($dt.' UTC');
		return array(
			'rowid' => (int) $obj->rowid,
			'seq' => (int) $obj->seq,
			'entity' => (int) $obj->entity,
			'event_code' => $obj->event_code,
			'object_type' => $obj->object_type,
			'object_id' => $obj->object_id === null ? null : (int) $obj->object_id,
			'object_ref' => $obj->object_ref,
			'fk_user' => (int) $obj->fk_user,
			'user_login' => $obj->user_login,
			'user_fullname' => $obj->user_fullname,
			'date_event_utc' => beezicmsIsoUtc($ts),
			'ip_address' => $obj->ip_address,
			'origin' => $obj->origin,
			'diff_json' => $obj->diff_json,
			'reason' => $obj->reason,
			'prev_hash' => $obj->prev_hash,
			'row_hash' => $obj->row_hash,
			'hmac' => $obj->hmac,
		);
	}

	/**
	 * Anchor of the latest trail row of an entity, printed on exported files and PDF (spec 5.1): seq and the first
	 * 16 characters of row_hash.
	 *
	 * @param  int|null $entity Entity, current by default
	 * @return array{seq:int,hash:string,short:string}
	 */
	public function anchor(?int $entity = null): array
	{
		global $conf;
		$entity = $entity ?? (int) $conf->entity;
		$resql = $this->db->query("SELECT last_seq, last_hash FROM ".MAIN_DB_PREFIX."beezicms_audittrail_head WHERE entity = ".$entity);
		$head = $resql ? $this->db->fetch_object($resql) : null;
		if (!$head) {
			return array('seq' => 0, 'hash' => BEEZICMS_GENESIS_HASH, 'short' => substr(BEEZICMS_GENESIS_HASH, 0, 16));
		}
		return array('seq' => (int) $head->last_seq, 'hash' => (string) $head->last_hash, 'short' => substr((string) $head->last_hash, 0, 16));
	}

	/**
	 * Cron entry point (spec 9.6): daily chain verification. Returns 0 on success, as Dolibarr's cron expects.
	 *
	 * @return int
	 */
	public function verifyChain(): int
	{
		$this->output = '';
		$entities = array();
		$resql = $this->db->query("SELECT entity FROM ".MAIN_DB_PREFIX."beezicms_audittrail_head ORDER BY entity");
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$entities[] = (int) $obj->entity;
		}
		$parts = array();
		foreach ($entities as $entity) {
			$r = $this->verify($entity, true);
			$parts[] = 'entity '.$entity.': '.($r['valid'] ? 'valid, '.$r['count'].' rows' : 'BROKEN at seq '.$r['broken_seq'].' ('.$r['reason'].')');
			if (!$r['valid']) {
				dol_syslog(__METHOD__.' entity '.$entity.' broken at seq '.$r['broken_seq'], LOG_ERR);
				$this->alertBroken($entity, $r);
			}
		}
		$this->output = $parts ? implode('; ', $parts) : 'No trail yet';
		return 0;
	}

	/**
	 * A broken chain is reported: the trigger BEEZICMS_TRAIL_CHECK_FAILED is run for other modules, and the manager (setting
	 * BEEZICMS_MANAGER_USER_ID) gets an e-mail through Dolibarr's own mail class when mail is configured.
	 *
	 * @param  int                 $entity Entity
	 * @param  array<string,mixed> $result Result of verify()
	 * @return void
	 */
	private function alertBroken(int $entity, array $result): void
	{
		global $conf, $langs, $user;
		$langs->load('beezicms@beezicms');
		require_once DOL_DOCUMENT_ROOT.'/core/class/interfaces.class.php';
		$o = new stdClass();
		$o->element = 'beezicms_audittrail';
		$o->id = 0;
		$o->ref = 'entity '.$entity;
		$o->broken_seq = $result['broken_seq'];
		$o->reason = $result['reason'];
		(new Interfaces($this->db))->run_triggers('BEEZICMS_TRAIL_CHECK_FAILED', $o, $user, $langs, $conf);
		$mid = getDolGlobalInt('BEEZICMS_MANAGER_USER_ID', 0);
		if ($mid > 0 && getDolGlobalString('MAIN_MAIL_EMAIL_FROM') !== '') {
			require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
			require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
			$u = new User($this->db);
			if ($u->fetch($mid) > 0 && trim((string) $u->email) !== '') {
				$m = new CMailFile($langs->transnoentities('BeezicmsTrailBrokenSubject'), (string) $u->email, getDolGlobalString('MAIN_MAIL_EMAIL_FROM'), $langs->transnoentities('BeezicmsTrailBrokenBody', (string) $result['broken_seq'], (string) $result['reason']), array(), array(), array(), '', '', 0, 0);
				$m->sendfile();
			}
		}
	}

	/** @var string Output of the last cron run */
	public $output = '';
}
