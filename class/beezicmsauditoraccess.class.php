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
 * \file    class/beezicmsauditoraccess.class.php
 * \ingroup beezicms
 * \brief   Temporary read-only access for an external auditor (spec 9.3, decision D11): a Dolibarr user in the group "BeezICMS
 *          external auditors (read only)" until an expiry date, optionally tied to an audit. A daily job removes the user from the
 *          group and disables the account when the date has passed; every grant, revoke, expiry and every view of a record by a
 *          member of the group is written to the audit trail.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';

/**
 * Auditor access records and the group they use.
 */
class BeezicmsAuditorAccess
{
	/** Name of the group (the module's name for the external auditor profile). */
	public const GROUP_NAME = 'BeezICMS external auditors (read only)';

	/** @var string Error key of the last failure */
	public $error = '';
	/** @var string Output of the last cron run */
	public $output = '';

	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Creates the group of external auditors and gives it every read right of the module, the audit trail read right and the export read
	 * right, and nothing else. Idempotent: rights already given are left, rights that should not be there (anything but read) are removed.
	 *
	 * @param  list<array<int,mixed>> $rights Rights of the module descriptor (id, label, type, default, family, permission)
	 * @return int                            Id of the group, or -1
	 */
	public function ensureGroup(array $rights): int
	{
		global $conf;
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."usergroup WHERE nom = '".$this->db->escape(self::GROUP_NAME)."' AND entity IN (0, ".(int) $conf->entity.")");
		$o = $r ? $this->db->fetch_object($r) : null;
		$g = new UserGroup($this->db);
		if ($o) {
			$g->fetch((int) $o->rowid);
		} else {
			$g->name = self::GROUP_NAME;
			$g->nom = self::GROUP_NAME;
			$g->note = 'Temporary read-only access for external auditors (BeezICMS). Members are managed on the BeezICMS setup page.';
			if ($g->create(1) <= 0) {
				return $this->fail('BeezicmsErrorDatabase');
			}
		}
		$allowed = array();
		foreach ($rights as $rt) {
			if (isset($rt[4], $rt[5]) && $rt[5] === 'read') {
				$allowed[(int) $rt[0]] = true;
			}
		}
		$have = array();
		$q = $this->db->query("SELECT fk_id FROM ".MAIN_DB_PREFIX."usergroup_rights WHERE fk_usergroup = ".(int) $g->id." AND entity = ".(int) $conf->entity);
		while ($q && ($x = $this->db->fetch_object($q))) {
			$have[(int) $x->fk_id] = true;
		}
		foreach (array_keys($allowed) as $rid) {
			if (!isset($have[$rid])) {
				$g->addrights($rid, '', '', (int) $conf->entity);
			}
		}
		foreach (array_keys($have) as $rid) {
			if (!isset($allowed[$rid]) && intdiv($rid, 1000) === 500100) {
				$g->delrights($rid, '', '', (int) $conf->entity);
			}
		}
		dolibarr_set_const($this->db, 'BEEZICMS_AUDITOR_GROUP_ID', (string) $g->id, 'chaine', 0, '', $conf->entity);
		return (int) $g->id;
	}

	/**
	 * @return int Id of the group of external auditors, 0 when it does not exist
	 */
	public static function groupId(): int
	{
		return getDolGlobalInt('BEEZICMS_AUDITOR_GROUP_ID', 0);
	}

	/**
	 * Whether a user is a member of the external auditor group (so that what they view is logged).
	 *
	 * @param  DoliDB $db   Database
	 * @param  int    $uid  User id
	 * @return bool
	 */
	public static function isAuditor(DoliDB $db, int $uid): bool
	{
		$gid = self::groupId();
		if ($gid <= 0 || $uid <= 0) {
			return false;
		}
		$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."usergroup_user WHERE fk_usergroup = ".$gid." AND fk_user = ".(int) $uid);
		$o = $r ? $db->fetch_object($r) : null;
		return $o && (int) $o->n > 0;
	}

	/**
	 * Writes the view of a record or a page by an external auditor to the trail. Does nothing for other users.
	 *
	 * @param  DoliDB $db   Database
	 * @param  User   $user User
	 * @param  string $what What was viewed (an object reference or a page name)
	 * @param  string $type Object type (element) or 'page'
	 * @param  int    $id   Object id
	 * @return void
	 */
	public static function logView(DoliDB $db, $user, string $what, string $type = 'page', int $id = 0): void
	{
		if (!self::isAuditor($db, (int) $user->id)) {
			return;
		}
		(new BeezicmsAuditTrail($db))->record($user, 'BEEZICMS_AUDITOR_VIEW', $type, $id, $what, null, '', 'ui');
	}

	/**
	 * Gives a user the external auditor access until a date.
	 *
	 * @param  User $user     Administrator (right setup write or admin)
	 * @param  int  $uid      Dolibarr user who becomes an auditor
	 * @param  int  $expiry   Last day of the access (timestamp)
	 * @param  int  $auditId  Audit the access is tied to (0 = none)
	 * @return int            Id of the access record, or -1
	 */
	public function grant($user, int $uid, int $expiry, int $auditId = 0): int
	{
		global $conf;
		if (!$user->admin && !$user->hasRight('beezicms', 'setup', 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($expiry < dol_now() - 86400) {
			return $this->fail('BeezicmsErrorAuditorExpiry');
		}
		$target = new User($this->db);
		if ($target->fetch($uid) <= 0) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		if ((int) $target->admin === 1) {
			return $this->fail('BeezicmsErrorAuditorAdmin');
		}
		$gid = self::groupId();
		if ($gid <= 0) {
			return $this->fail('BeezicmsErrorAuditorGroup');
		}
		$this->db->begin();
		$g = new UserGroup($this->db);
		$g->fetch($gid);
		$audit = new BeezicmsAuditTrail($this->db);
		$ins = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_auditor_access (entity, fk_user, fk_audit, date_start, date_expiry, date_creation, fk_user_creat, status) VALUES ("
			.(int) $conf->entity.", ".(int) $uid.", ".($auditId > 0 ? (int) $auditId : 'NULL').", '".$this->db->idate(dol_now())."', '".$this->db->idate($expiry)."', '".$this->db->idate(dol_now())."', ".(int) $user->id.", 1)";
		if (!$this->db->query($ins)) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_auditor_access');
		$ok = $target->SetInGroup($gid, (int) $conf->entity) >= 0;
		if ((int) $target->statut !== 1) {
			$ok = $ok && $target->setstatus(1) >= 0;
		}
		if (!$ok || $audit->record($user, 'BEEZICMS_AUDITOR_GRANT', 'beezicms_auditor_access', $id, (string) $target->login, array(array('field' => 'date_expiry', 'old' => null, 'new' => dol_print_date($expiry, '%Y-%m-%d', 'gmt')), array('field' => 'fk_audit', 'old' => null, 'new' => $auditId > 0 ? $auditId : null))) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return $id;
	}

	/**
	 * Ends an access now (revoked), or because the date passed (expired).
	 *
	 * @param  User   $user   User doing it
	 * @param  int    $id     Access record
	 * @param  int    $status 2 expired, 9 revoked
	 * @return int
	 */
	public function end($user, int $id, int $status = 9): int
	{
		global $conf;
		if ($status === 9 && !$user->admin && !$user->hasRight('beezicms', 'setup', 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$r = $this->db->query("SELECT fk_user FROM ".MAIN_DB_PREFIX."beezicms_auditor_access WHERE rowid = ".(int) $id." AND status = 1 AND entity IN (".getEntity('beezicms_auditor_access').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		if (!$o) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$target = new User($this->db);
		$target->fetch((int) $o->fk_user);
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ok = $this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_auditor_access SET status = ".(int) $status.", fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $id);
		if ($ok) {
			$ok = $target->RemoveFromGroup(self::groupId(), (int) $conf->entity) >= 0;
		}
		if ($ok && $status === 2) {
			$ok = $target->setstatus(0) >= 0;
		}
		if (!$ok || $audit->record($user, $status === 2 ? 'BEEZICMS_AUDITOR_EXPIRE' : 'BEEZICMS_AUDITOR_REVOKE', 'beezicms_auditor_access', $id, (string) $target->login, array(array('field' => 'status', 'old' => 1, 'new' => $status)), '', $status === 2 ? 'cron' : 'ui') < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Cron job (daily): ends the accesses whose expiry date has passed (the user leaves the group and the account is disabled).
	 *
	 * @return int 0 as Dolibarr's cron expects; the result is in $this->output
	 */
	public function expireDue(): int
	{
		global $user;
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_auditor_access WHERE status = 1 AND date_expiry < '".$this->db->idate(dol_now() - 86400)."'");
		$ids = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$ids[] = (int) $o->rowid;
		}
		$n = 0;
		foreach ($ids as $id) {
			$n += $this->end($user, $id, 2) > 0 ? 1 : 0;
		}
		$this->output = $n.' auditor access(es) expired';
		return 0;
	}

	/**
	 * @return list<object> Accesses, newest first (rowid, fk_user, login, fk_audit, date_start, date_expiry, status)
	 */
	public function listAll(): array
	{
		$out = array();
		$r = $this->db->query("SELECT a.rowid, a.fk_user, u.login, a.fk_audit, a.date_start, a.date_expiry, a.status FROM ".MAIN_DB_PREFIX."beezicms_auditor_access a LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = a.fk_user WHERE a.entity IN (".getEntity('beezicms_auditor_access').") ORDER BY a.rowid DESC");
		while ($r && ($o = $this->db->fetch_object($r))) {
			$out[] = $o;
		}
		return $out;
	}

	/**
	 * @param  string $key Error key
	 * @return int         -1
	 */
	private function fail(string $key): int
	{
		$this->error = $key;
		return -1;
	}
}
