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
 * \file    class/beezicmsexportpkg.class.php
 * \ingroup beezicms
 * \brief   Request for an evidence package (spec 8.3): who asked for which standard and date range, with which options, and the result
 *          (file, size, SHA-256, audit trail anchor). The package itself is built by BeezicmsExport.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmscommonobject.class.php';

/**
 * Evidence package request and result.
 */
class BeezicmsExportPkg extends BeezicmsCommonObject
{
	public $element = 'beezicms_export';
	public $table_element = 'beezicms_export';
	public $picto = 'fa-file-archive';
	public $family = 'export';
	public $refPrefix = 'EXP';
	public $rightMap = array('write' => 'create', 'approve' => 'create');
	public $initialStatus = 0;
	public $frozenStatuses = array(0, 1, 2, 3, 9);
	public $titleField = 'filename';
	public $listFields = array('ref', 'fk_standard', 'date_from', 'date_to', 'filename', 'size', 'status');
	public $statusDefs = array(
		0 => array('BeezicmsStatusQueued', 'status0'),
		1 => array('BeezicmsStatusBuilding', 'status1'),
		2 => array('BeezicmsStatusReady', 'status4'),
		3 => array('BeezicmsStatusFailed', 'status8'),
		9 => array('BeezicmsStatusDeleted', 'status9'),
	);
	public $transitions = array(0 => array(1, 3, 9), 1 => array(2, 3), 2 => array(9), 3 => array(0, 9));

	/** @var mixed */
	public $fk_standard;
	/** @var mixed */
	public $date_from;
	/** @var mixed */
	public $date_to;
	/** @var mixed */
	public $options_json;
	/** @var mixed */
	public $filename;
	/** @var mixed */
	public $size;
	/** @var mixed */
	public $sha256;
	/** @var mixed */
	public $anchor_seq;
	/** @var mixed */
	public $anchor_hash;
	/** @var mixed */
	public $error_message;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function defineFields(): array
	{
		return array(
			'fk_standard' => array('type' => 'integer', 'label' => 'BeezicmsField_fk_standard', 'enabled' => 1, 'position' => 20, 'notnull' => -1, 'visible' => 1, 'input' => 'standard'),
			'date_from' => array('type' => 'date', 'label' => 'BeezicmsField_date_from', 'enabled' => 1, 'position' => 30, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'date_to' => array('type' => 'date', 'label' => 'BeezicmsField_date_to', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => 1, 'input' => 'date'),
			'options_json' => array('type' => 'text', 'label' => 'BeezicmsField_options_json', 'enabled' => 1, 'position' => 50, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'noteditable' => 1),
			'filename' => array('type' => 'varchar(255)', 'label' => 'BeezicmsField_filename', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'visible' => 1, 'input' => 'text', 'noteditable' => 1),
			'size' => array('type' => 'bigint', 'label' => 'BeezicmsField_size', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 1, 'input' => 'number', 'noteditable' => 1),
			'sha256' => array('type' => 'varchar(64)', 'label' => 'SHA-256', 'enabled' => 1, 'position' => 80, 'notnull' => 0, 'visible' => 3, 'input' => 'text', 'noteditable' => 1),
			'anchor_seq' => array('type' => 'bigint', 'label' => 'BeezicmsField_anchor_seq', 'enabled' => 1, 'position' => 90, 'notnull' => -1, 'visible' => 3, 'input' => 'number', 'noteditable' => 1),
			'anchor_hash' => array('type' => 'varchar(64)', 'label' => 'BeezicmsField_anchor_hash', 'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 3, 'input' => 'text', 'noteditable' => 1),
			'error_message' => array('type' => 'text', 'label' => 'BeezicmsField_error_message', 'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 3, 'input' => 'textarea', 'noteditable' => 1),
		);
	}

	/**
	 * Options of the request with their defaults: files yes, private notes no, personal data of training and HR "names only", the
	 * trail for the range yes, assistant chat logs no.
	 *
	 * @return array{files:bool,private_notes:bool,personal:bool,trail:bool,chat:bool}
	 */
	public function options(): array
	{
		$o = json_decode((string) $this->options_json, true);
		$o = is_array($o) ? $o : array();
		return array('files' => !isset($o['files']) || !empty($o['files']), 'private_notes' => !empty($o['private_notes']), 'personal' => !empty($o['personal']), 'trail' => !isset($o['trail']) || !empty($o['trail']), 'chat' => !empty($o['chat']));
	}

	/**
	 * Asks for a package: a record with a reference and a trail row. Small packages are built at once; a package with more than
	 * BEEZICMS_EXPORT_SYNC_MAX_FILES files waits for the cron job.
	 *
	 * @param  User                $user    User (right create)
	 * @param  int                 $std     Standard id, 0 for all active standards
	 * @param  int                 $from    First day (timestamp)
	 * @param  int                 $to      Last day (timestamp)
	 * @param  array<string,mixed> $options files, private_notes, personal, trail, chat
	 * @param  string              $origin  ui or api
	 * @return int                          Id, or -1
	 */
	public function request($user, int $std, int $from, int $to, array $options, string $origin = 'ui')
	{
		if ($from <= 0 || $to <= 0 || $to < $from) {
			return $this->fail('BeezicmsErrorPeriod');
		}
		$this->fk_standard = $std > 0 ? $std : null;
		$this->date_from = $from;
		$this->date_to = $to;
		$this->options_json = json_encode(array('files' => !empty($options['files']), 'private_notes' => !empty($options['private_notes']), 'personal' => !empty($options['personal']), 'trail' => !empty($options['trail']), 'chat' => !empty($options['chat'])));
		$id = $this->create($user, $origin);
		if ($id < 0) {
			return -1;
		}
		require_once __DIR__.'/beezicmsexport.class.php';
		if (BeezicmsExport::estimateFiles($this->db, $this) <= getDolGlobalInt('BEEZICMS_EXPORT_SYNC_MAX_FILES', 200)) {
			BeezicmsExport::build($this->db, $user, $this);
		}
		return $id;
	}

	/**
	 * Cron job (every 5 minutes): builds the queued packages, one at a time, oldest first.
	 *
	 * @return int 0 as Dolibarr's cron expects; the result is in $this->output
	 */
	public function processQueue(): int
	{
		global $user;
		require_once __DIR__.'/beezicmsexport.class.php';
		$done = 0;
		$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_export WHERE status = 0 ORDER BY rowid LIMIT 3");
		$ids = array();
		while ($r && ($o = $this->db->fetch_object($r))) {
			$ids[] = (int) $o->rowid;
		}
		foreach ($ids as $id) {
			$job = new self($this->db);
			if ($job->fetch($id) > 0 && BeezicmsExport::build($this->db, $user, $job)) {
				$done++;
			}
		}
		$this->output = $done.' package(s) built';
		return 0;
	}

	/**
	 * A failed package goes back to the queue.
	 *
	 * @param  User $user User
	 * @return int
	 */
	public function requeue($user)
	{
		return $this->changeStatus($user, 0, 'REQUEUE');
	}

	/**
	 * The build starts (status building).
	 *
	 * @param  User $user User
	 * @return int
	 */
	public function markBuilding($user)
	{
		return $this->changeStatus($user, 1, 'BUILD');
	}

	/**
	 * The package is ready: file, size, SHA-256 and the audit trail anchor are recorded (and written to the trail, EX5).
	 *
	 * @param  User   $user      User
	 * @param  string $filename  Name of the zip file
	 * @param  int    $size      Size in bytes
	 * @param  string $sha256    SHA-256 of the zip file
	 * @param  int    $anchorSeq Sequence of the trail row used as anchor
	 * @param  string $anchorHash Hash of that row
	 * @return int
	 */
	public function markReady($user, string $filename, int $size, string $sha256, int $anchorSeq, string $anchorHash)
	{
		$this->pendingColumnsSql = ", filename = '".$this->db->escape($filename)."', size = ".(int) $size.", sha256 = '".$this->db->escape($sha256)."', anchor_seq = ".(int) $anchorSeq.", anchor_hash = '".$this->db->escape($anchorHash)."', error_message = NULL";
		$r = $this->changeStatus($user, 2, 'READY', '', array(array('field' => 'filename', 'old' => null, 'new' => $filename), array('field' => 'sha256', 'old' => null, 'new' => $sha256), array('field' => 'anchor_seq', 'old' => null, 'new' => $anchorSeq), array('field' => 'anchor_hash', 'old' => null, 'new' => $anchorHash)));
		$this->pendingColumnsSql = '';
		if ($r > 0) {
			$this->filename = $filename;
			$this->size = $size;
			$this->sha256 = $sha256;
			$this->anchor_seq = $anchorSeq;
			$this->anchor_hash = $anchorHash;
		}
		return $r;
	}

	/**
	 * The build failed.
	 *
	 * @param  User   $user    User
	 * @param  string $message What went wrong
	 * @return int
	 */
	public function markFailed($user, string $message)
	{
		$this->pendingColumnsSql = ", error_message = '".$this->db->escape(dol_trunc($message, 1000))."'";
		$r = $this->changeStatus($user, 3, 'FAIL', dol_trunc($message, 200));
		$this->pendingColumnsSql = '';
		return $r;
	}

	/**
	 * Marks a ready package as deleted: the file goes, the record and the trail stay.
	 *
	 * @param  User   $user   User (right delete)
	 * @param  string $reason Reason
	 * @return int
	 */
	public function deletePackage($user, string $reason = '')
	{
		if (!$user->hasRight('beezicms', 'export', 'delete')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if (!in_array((int) $this->status, array(2, 3), true)) {
			return $this->fail('BeezicmsErrorBadTransition');
		}
		$file = self::fileOf($this);
		$this->status = (int) $this->status;
		$old = (int) $this->status;
		$r = $this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = 9 WHERE rowid = ".(int) $this->id);
		if (!$r) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		$audit = new BeezicmsAuditTrail($this->db);
		if ($audit->record($user, $this->eventBase().'_DELETE', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'status', 'old' => $old, 'new' => 9)), $reason) < 0) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		if ($file !== '' && is_file($file)) {
			@unlink($file);
		}
		$this->status = 9;
		return 1;
	}

	/**
	 * @param  BeezicmsExportPkg $job Package
	 * @return string               Path of the zip file, or ''
	 */
	public static function fileOf(BeezicmsExportPkg $job): string
	{
		require_once __DIR__.'/beezicmsfiles.class.php';
		$dir = BeezicmsFiles::dirOf($job);
		return ($dir !== '' && (string) $job->filename !== '') ? $dir.'/'.$job->filename : '';
	}

	/**
	 * Streams a ready package to the browser and writes the download to the trail.
	 *
	 * @param  User $user User (right read)
	 * @return int        -1 on error; does not return on success
	 */
	public function download($user)
	{
		if (!$user->hasRight('beezicms', 'export', 'read')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$file = self::fileOf($this);
		if ((int) $this->status !== 2 || $file === '' || !is_file($file)) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$audit = new BeezicmsAuditTrail($this->db);
		if ($audit->record($user, $this->eventBase().'_DOWNLOAD', (string) $this->element, (int) $this->id, (string) $this->ref, array(array('field' => 'sha256', 'old' => null, 'new' => (string) $this->sha256))) < 0) {
			return $this->fail('BeezicmsErrorDatabase');
		}
		header('Content-Type: application/zip');
		header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName((string) $this->filename).'"');
		header('Content-Length: '.filesize($file));
		readfile($file);
		exit;
	}
}
