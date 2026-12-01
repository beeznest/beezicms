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
 * \file    class/beezicmsack.class.php
 * \ingroup beezicms
 * \brief   Acknowledgement of a document version by a user (spec 6.2, DI3 and CP3). A user acknowledges a version in force for
 *          themselves ("I have read and understood"); the manager can record an acknowledgement for someone, with a comment.
 *          The audience is the members of the document's user group, or every active internal user when no group is set.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * One acknowledgement.
 */
class BeezicmsAck extends BeezicmsCommonObject
{
	public $element = 'beezicms_ack';
	public $table_element = 'beezicms_ack';
	public $picto = 'fa-check-double';
	public $family = 'docs';
	public $refPrefix = '';
	public $initialStatus = 1;
	public $frozenStatuses = array(1);
	public $titleField = 'fk_docversion';
	public $statusDefs = array(1 => array('BeezicmsStatusRecorded', 'status4'));

	/** @var mixed */
	public $fk_docversion;
	/** @var mixed */
	public $fk_user;
	/** @var mixed */
	public $date_ack;
	/** @var mixed */
	public $method;
	/** @var mixed */
	public $comment;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_docversion' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_docversion', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'input' => 'object', 'objtable' => 'beezicms_docversion', 'objlabel' => 'version_label', 'required' => 1),
			'fk_user' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_user', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 1, 'input' => 'user', 'required' => 1),
			'date_ack' => array('type' => 'datetime', 'label' => 'BeezicmsField_date_ack', 'enabled' => 1, 'position' => 40, 'notnull' => 1, 'visible' => 1, 'input' => 'datetime'),
			'method' => array('type' => 'varchar(16)', 'label' => 'BeezicmsField_method', 'enabled' => 1, 'position' => 50, 'notnull' => 1, 'visible' => 1, 'input' => 'text'),
			'comment' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_comment', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 1, 'input' => 'text'),
		);
	}

	/**
	 * Any user who can read documents may acknowledge for themselves; recording for someone else needs the write right.
	 *
	 * @param  User   $user User
	 * @param  string $perm Right asked
	 * @return bool
	 */
	public function can($user, string $perm): bool
	{
		if ($perm === 'write') {
			return $user->hasRight('beezicms', 'docs', 'write') || ($this->method === 'ui' && (int) $this->fk_user === (int) $user->id && $user->hasRight('beezicms', 'docs', 'read'));
		}
		return parent::can($user, $perm);
	}

	/**
	 * @param  DoliDB $db  Database
	 * @param  int    $doc Document id
	 * @return list<int> Users who must acknowledge the document: the members of its group, or every active internal user
	 */
	public static function audience(DoliDB $db, int $doc): array
	{
		$out = array();
		$r = $db->query("SELECT fk_usergroup FROM ".MAIN_DB_PREFIX."beezicms_doc WHERE rowid = ".(int) $doc);
		$d = $r ? $db->fetch_object($r) : null;
		if ($d && (int) $d->fk_usergroup > 0) {
			$q = $db->query("SELECT u.rowid FROM ".MAIN_DB_PREFIX."usergroup_user g JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = g.fk_user WHERE g.fk_usergroup = ".(int) $d->fk_usergroup." AND u.statut = 1 ORDER BY u.rowid");
		} else {
			$q = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."user WHERE statut = 1 AND (fk_soc IS NULL OR fk_soc = 0) AND entity IN (0, ".(int) $GLOBALS['conf']->entity.") ORDER BY rowid");
		}
		while ($q && ($o = $db->fetch_object($q))) {
			$out[] = (int) $o->rowid;
		}
		return $out;
	}

	/**
	 * The versions in force that need an acknowledgement from a user and that the user has not acknowledged.
	 *
	 * @param  DoliDB $db  Database
	 * @param  int    $uid User id
	 * @return list<object> rowid of the version, version_label, ref of the document, label, doc id
	 */
	public static function pendingFor(DoliDB $db, int $uid): array
	{
		$out = array();
		$r = $db->query("SELECT v.rowid, v.version_label, d.rowid AS docid, d.ref, d.label, d.fk_usergroup FROM ".MAIN_DB_PREFIX."beezicms_doc d JOIN ".MAIN_DB_PREFIX."beezicms_docversion v ON v.rowid = d.current_version_id"
			." WHERE d.entity IN (".getEntity('beezicms_doc').") AND d.status = 1 AND d.requires_ack = 1 AND v.status = 2"
			." AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_ack a WHERE a.fk_docversion = v.rowid AND a.fk_user = ".(int) $uid.") ORDER BY d.ref");
		$rows = array();
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = $o;
		}
		foreach ($rows as $o) {
			if (in_array($uid, self::audience($db, (int) $o->docid), true)) {
				$out[] = $o;
			}
		}
		return $out;
	}

	/**
	 * Acknowledgement status of a document version in force: who acknowledged, who did not, and the rate.
	 *
	 * @param  DoliDB $db      Database
	 * @param  int    $doc     Document id
	 * @param  int    $version Version id
	 * @return array{audience:int,done:int,rate:float,missing:list<int>}
	 */
	public static function status(DoliDB $db, int $doc, int $version): array
	{
		$aud = self::audience($db, $doc);
		$done = array();
		$r = $db->query("SELECT fk_user FROM ".MAIN_DB_PREFIX."beezicms_ack WHERE fk_docversion = ".(int) $version);
		while ($r && ($o = $db->fetch_object($r))) {
			$done[(int) $o->fk_user] = true;
		}
		$missing = array();
		$n = 0;
		foreach ($aud as $u) {
			if (isset($done[$u])) {
				$n++;
			} else {
				$missing[] = $u;
			}
		}
		return array('audience' => count($aud), 'done' => $n, 'rate' => count($aud) > 0 ? round($n / count($aud) * 100, 1) : 0.0, 'missing' => $missing);
	}

	/**
	 * Acknowledges a version in force: for oneself ("ui") or, with the write right and a comment, for another user ("recorded").
	 * One acknowledgement per version and user; the version must be the one in force of a document that asks for it; the user must be
	 * in the audience.
	 *
	 * @param  DoliDB $db      Database
	 * @param  User   $user    User acting
	 * @param  int    $version Version id
	 * @param  int    $uid     User who acknowledges (0 = the acting user)
	 * @param  string $comment Comment (required to record for someone else)
	 * @return BeezicmsAck|null The acknowledgement, or null with the error in $GLOBALS['beezicmsAckError']
	 */
	public static function acknowledge(DoliDB $db, $user, int $version, int $uid = 0, string $comment = '')
	{
		$GLOBALS['beezicmsAckError'] = '';
		$uid = $uid > 0 ? $uid : (int) $user->id;
		$a = new self($db);
		$a->fk_docversion = $version;
		$a->fk_user = $uid;
		$a->date_ack = dol_now();
		$a->method = $uid === (int) $user->id ? 'ui' : 'recorded';
		$a->comment = trim($comment) !== '' ? trim($comment) : null;
		if ($a->create($user) < 0) {
			$GLOBALS['beezicmsAckError'] = $a->error;
			return null;
		}
		return $a;
	}

	/**
	 * The version is in force and asks for an acknowledgement; the user is in the audience and has not acknowledged it; recording for
	 * someone else needs a comment.
	 *
	 * @param  bool $creating Creation
	 * @return string
	 */
	protected function validateRules(bool $creating): string
	{
		$r = $this->db->query("SELECT d.rowid AS docid, d.requires_ack, d.current_version_id, d.status AS dstatus, v.status AS vstatus FROM ".MAIN_DB_PREFIX."beezicms_docversion v JOIN ".MAIN_DB_PREFIX."beezicms_doc d ON d.rowid = v.fk_doc WHERE v.rowid = ".(int) $this->fk_docversion." AND v.entity IN (".getEntity('beezicms_docversion').")");
		$o = $r ? $this->db->fetch_object($r) : null;
		if (!$o) {
			return 'BeezicmsErrorNotFound';
		}
		if ((int) $o->vstatus !== 2 || (int) $o->current_version_id !== (int) $this->fk_docversion || (int) $o->dstatus !== 1) {
			return 'BeezicmsErrorAckNotInForce';
		}
		if ((int) $o->requires_ack !== 1) {
			return 'BeezicmsErrorAckNotRequired';
		}
		if (!in_array((int) $this->fk_user, self::audience($this->db, (int) $o->docid), true)) {
			return 'BeezicmsErrorAckNotAudience';
		}
		if ($this->method === 'recorded' && trim((string) $this->comment) === '') {
			return 'BeezicmsErrorAckComment';
		}
		if ($creating) {
			$e = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_ack WHERE fk_docversion = ".(int) $this->fk_docversion." AND fk_user = ".(int) $this->fk_user);
			if ($e && $this->db->fetch_object($e)) {
				return 'BeezicmsErrorAckAlready';
			}
		}
		return '';
	}

	/**
	 * Acknowledgements cannot be changed or removed: a mistake is corrected by the next version.
	 *
	 * @param  User   $user   User
	 * @param  string $origin Origin
	 * @return int
	 */
	public function update($user, $origin = 'ui')
	{
		return $this->fail('BeezicmsErrorAppendOnly');
	}

	/**
	 * @param  User   $user   User
	 * @param  string $reason Reason
	 * @param  string $origin Origin
	 * @return int
	 */
	public function delete($user, $reason = '', $origin = 'ui')
	{
		return $this->fail('BeezicmsErrorAppendOnly');
	}
}
