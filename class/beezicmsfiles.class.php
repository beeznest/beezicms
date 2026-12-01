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
 * \file    class/beezicmsfiles.class.php
 * \ingroup beezicms
 * \brief   Files of the registers (spec 5.7, decision D4): stored under DOL_DATA_ROOT/beezicms/<family>/<ref>/, outside the web
 *          root, indexed in llx_ecm_files, served only by htdocs/document.php with modulepart=beezicms (the first directory
 *          segment is the right family, so Dolibarr's generic check applies the module rights), sealed with a SHA-256 when the
 *          record is approved, and verified every day. A sealed file can no longer be removed or replaced.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';

/**
 * Files, seals and their verification.
 */
class BeezicmsFiles
{
	/** @var string Error key (language key BeezicmsError...) of the last failed call */
	public $error = '';

	/** @var string Output of the last cron run */
	public $output = '';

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
	 * Root of the module files of an entity.
	 *
	 * @param  int|null $entity Entity, current by default
	 * @return string
	 */
	public static function root(?int $entity = null): string
	{
		global $conf;
		$entity = $entity ?? (int) $conf->entity;
		if (!empty($conf->beezicms->multidir_output[$entity])) {
			return (string) $conf->beezicms->multidir_output[$entity];
		}
		return !empty($conf->beezicms->dir_output) ? (string) $conf->beezicms->dir_output : DOL_DATA_ROOT.'/beezicms';
	}

	/**
	 * Folder of the files of an object: <root>/<family>/<ref>.
	 *
	 * @param  BeezicmsCommonObject $obj Object (with a reference)
	 * @return string                    '' when the object has no safe reference
	 */
	public static function dirOf(BeezicmsCommonObject $obj): string
	{
		$ref = (string) $obj->ref;
		if ($ref === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $ref) || $obj->family === '') {
			return '';
		}
		return self::root((int) $obj->entity ?: null).'/'.$obj->family.'/'.$ref;
	}

	/**
	 * Path given to document.php (parameter file): <family>/<ref>/<filename>.
	 *
	 * @param  BeezicmsCommonObject $obj  Object
	 * @param  string               $name File name
	 * @return string
	 */
	public static function relPath(BeezicmsCommonObject $obj, string $name): string
	{
		return $obj->family.'/'.$obj->ref.'/'.$name;
	}

	/**
	 * Download address (through document.php, which checks the rights and the path).
	 *
	 * @param  BeezicmsCommonObject $obj  Object
	 * @param  string               $name File name
	 * @return string
	 */
	public static function downloadUrl(BeezicmsCommonObject $obj, string $name): string
	{
		return DOL_URL_ROOT.'/document.php?modulepart=beezicms&entity='.(int) $obj->entity.'&file='.urlencode(self::relPath($obj, $name));
	}

	/**
	 * Files of an object with their seal.
	 *
	 * @param  BeezicmsCommonObject $obj Object
	 * @return list<array{name:string,size:int,sha256:string,sealed:bool,seal_sha256:string,ecm:int}>
	 */
	public function listFiles(BeezicmsCommonObject $obj): array
	{
		$dir = self::dirOf($obj);
		$out = array();
		if ($dir === '' || !is_dir($dir)) {
			return $out;
		}
		$seals = array();
		$resql = $this->db->query("SELECT filename, sha256, fk_ecm_file FROM ".MAIN_DB_PREFIX."beezicms_file_seal WHERE entity = ".(int) $obj->entity." AND object_type = '".$this->db->escape((string) $obj->element)."' AND object_id = ".(int) $obj->id);
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$seals[(string) $o->filename] = $o;
		}
		foreach (dol_dir_list($dir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC, 0) as $f) {
			$name = (string) $f['name'];
			$out[] = array('name' => $name, 'size' => (int) filesize($dir.'/'.$name), 'sha256' => (string) hash_file('sha256', $dir.'/'.$name), 'sealed' => isset($seals[$name]), 'seal_sha256' => isset($seals[$name]) ? (string) $seals[$name]->sha256 : '', 'ecm' => isset($seals[$name]) ? (int) $seals[$name]->fk_ecm_file : 0);
		}
		return $out;
	}

	/**
	 * Whether a file of the object is sealed.
	 *
	 * @param  BeezicmsCommonObject $obj  Object
	 * @param  string               $name File name ('' for any file)
	 * @return bool
	 */
	public function isSealed(BeezicmsCommonObject $obj, string $name = ''): bool
	{
		$sql = "SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_file_seal WHERE entity = ".(int) $obj->entity." AND object_type = '".$this->db->escape((string) $obj->element)."' AND object_id = ".(int) $obj->id;
		if ($name !== '') {
			$sql .= " AND filename = '".$this->db->escape($name)."'";
		}
		$resql = $this->db->query($sql);
		$o = $resql ? $this->db->fetch_object($resql) : null;
		return $o && (int) $o->n > 0;
	}

	/**
	 * Adds an uploaded file to an object. Needs the write right, an object that is not frozen, and refuses to replace a sealed
	 * file. The upload is written to the trail with its SHA-256 (spec 5.1). The first file of an object becomes its main file.
	 *
	 * @param  BeezicmsCommonObject $obj     Object
	 * @param  User                 $user    User
	 * @param  string               $tmpFile Uploaded temporary file
	 * @param  string               $name    Name given by the browser (cleaned here)
	 * @param  string               $origin  Origin written in the trail
	 * @param  bool                 $uploaded true for a file of an HTTP upload, false for a local file (cron, API, import)
	 * @return int                           1 or -1 (error key in ->error)
	 */
	public function add(BeezicmsCommonObject $obj, $user, string $tmpFile, string $name, string $origin = 'ui', bool $uploaded = true): int
	{
		if (!$obj->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($obj->isFrozen() || (int) $obj->status === 9) {
			return $this->fail('BeezicmsErrorFrozen');
		}
		$dir = self::dirOf($obj);
		if ($dir === '') {
			return $this->fail('BeezicmsErrorBadValue');
		}
		$name = dol_sanitizeFileName(basename(str_replace('\\', '/', $name)));
		if ($name === '' || $name[0] === '.' || preg_match('/\.(php\d?|phtml|phar|htaccess|sh|pl|cgi)$/i', $name)) {
			return $this->fail('BeezicmsErrorFileName');
		}
		$max = max(1, getDolGlobalInt('BEEZICMS_MAX_FILE_MB', 20)) * 1024 * 1024;
		if (!is_file($tmpFile) || filesize($tmpFile) > $max) {
			return $this->fail('BeezicmsErrorFileSize');
		}
		if ($this->isSealed($obj, $name)) {
			return $this->fail('BeezicmsErrorFileSealed');
		}
		if (dol_mkdir($dir) < 0) {
			return $this->fail('BeezicmsErrorFileWrite');
		}
		$replacing = is_file($dir.'/'.$name);
		$oldHash = $replacing ? (string) hash_file('sha256', $dir.'/'.$name) : null;
		$res = dol_move_uploaded_file($tmpFile, $dir.'/'.$name, 1, 0, 0, 1, 'addedfile', $dir, $uploaded ? 0 : 1);
		if (!is_int($res) || $res <= 0) {
			return $this->fail(is_string($res) && $res === 'ErrorFileIsInfectedWithAVirus' ? 'BeezicmsErrorFileVirus' : 'BeezicmsErrorFileWrite');
		}
		if ($res === 2) {
			// Dolibarr renamed a file with executable content (html, js...) to *.noexe
			$name .= '.noexe';
		}
		$hash = (string) hash_file('sha256', $dir.'/'.$name);
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$ecm = addFileIntoDatabaseIndex($dir, $name, $name, 'uploaded', 0, $obj);
		$diff = array(array('field' => 'file', 'old' => $oldHash, 'new' => $name.' sha256:'.$hash));
		if ($audit->record($user, $obj->eventBase().'_FILE_'.($replacing ? 'REPLACE' : 'ADD'), (string) $obj->element, (int) $obj->id, (string) $obj->ref, $diff, '', $origin) < 0
			|| ($ecm < 0)) {
			$this->db->rollback();
			if (!$replacing) {
				dol_delete_file($dir.'/'.$name);
			}
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Stores a generated document (a PDF) as a new file of an object. Anyone who can read the object can generate it, also when the
	 * object is approved: the file is new and never replaces an existing one. The file is indexed as generated and written to the
	 * trail with its SHA-256.
	 *
	 * @param  BeezicmsCommonObject $obj     Object
	 * @param  User                 $user    User (right read)
	 * @param  string               $content Content of the file
	 * @param  string               $name    File name (cleaned here)
	 * @param  string               $origin  Origin written in the trail
	 * @return int                           1 or -1 (error key in ->error)
	 */
	public function addGenerated(BeezicmsCommonObject $obj, $user, string $content, string $name, string $origin = 'ui'): int
	{
		if (!$obj->can($user, 'read')) {
			return $this->fail('BeezicmsErrorRights');
		}
		$dir = self::dirOf($obj);
		$name = dol_sanitizeFileName(basename(str_replace('\\', '/', $name)));
		if ($dir === '' || $name === '' || $name[0] === '.' || !preg_match('/\.(pdf|odt)$/i', $name)) {
			return $this->fail('BeezicmsErrorFileName');
		}
		if ($this->isSealed($obj, $name) || is_file($dir.'/'.$name)) {
			return $this->fail('BeezicmsErrorFileSealed');
		}
		if (dol_mkdir($dir) < 0 || file_put_contents($dir.'/'.$name, $content) === false) {
			return $this->fail('BeezicmsErrorFileWrite');
		}
		$hash = (string) hash_file('sha256', $dir.'/'.$name);
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		addFileIntoDatabaseIndex($dir, $name, $name, 'generated', 0, $obj);
		if ($audit->record($user, $obj->eventBase().'_FILE_GENERATE', (string) $obj->element, (int) $obj->id, (string) $obj->ref, array(array('field' => 'file', 'old' => null, 'new' => $name.' sha256:'.$hash)), '', $origin) < 0) {
			$this->db->rollback();
			@unlink($dir.'/'.$name);
			return $this->fail($audit->error !== '' ? $audit->error : 'BeezicmsErrorDatabase');
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Removes an unsealed file of an object that is not frozen. A reason is required and written to the trail.
	 *
	 * @param  BeezicmsCommonObject $obj    Object
	 * @param  User                 $user   User
	 * @param  string               $name   File name
	 * @param  string               $reason Reason
	 * @param  string               $origin Origin
	 * @return int                          1 or -1
	 */
	public function remove(BeezicmsCommonObject $obj, $user, string $name, string $reason, string $origin = 'ui'): int
	{
		if (!$obj->can($user, 'write')) {
			return $this->fail('BeezicmsErrorRights');
		}
		if ($obj->isFrozen() || $this->isSealed($obj, $name)) {
			return $this->fail('BeezicmsErrorFileSealed');
		}
		if (trim($reason) === '') {
			return $this->fail('BeezicmsErrorReasonRequired');
		}
		$dir = self::dirOf($obj);
		$name = basename($name);
		if ($dir === '' || !is_file($dir.'/'.$name)) {
			return $this->fail('BeezicmsErrorNotFound');
		}
		$hash = (string) hash_file('sha256', $dir.'/'.$name);
		$this->db->begin();
		$audit = new BeezicmsAuditTrail($this->db);
		$rel = preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'\/?/', '', $dir);
		$ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."ecm_files WHERE filepath = '".$this->db->escape((string) $rel)."' AND filename = '".$this->db->escape($name)."' AND entity = ".(int) $obj->entity);
		if (!$ok || $audit->record($user, $obj->eventBase().'_FILE_REMOVE', (string) $obj->element, (int) $obj->id, (string) $obj->ref, array(array('field' => 'file', 'old' => $name.' sha256:'.$hash, 'new' => null)), $reason, $origin) < 0) {
			$this->db->rollback();
			return $this->fail('BeezicmsErrorDatabase');
		}
		$this->db->commit();
		dol_delete_file($dir.'/'.$name);
		return 1;
	}

	/**
	 * Seals every file of the object with its SHA-256 (called inside the transaction of an approval). The hashes are written to
	 * the seal table and to the trail.
	 *
	 * @param  BeezicmsCommonObject $obj    Object
	 * @param  User                 $user   User
	 * @param  string               $origin Origin
	 * @return array<string,string>|null    File name => sha256 sealed, or null on a database error
	 */
	public function seal(BeezicmsCommonObject $obj, $user, string $origin = 'ui'): ?array
	{
		$dir = self::dirOf($obj);
		$sealed = array();
		if ($dir === '' || !is_dir($dir)) {
			return $sealed;
		}
		$rel = preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'\/?/', '', $dir);
		foreach (dol_dir_list($dir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC, 0) as $f) {
			$name = (string) $f['name'];
			$hash = (string) hash_file('sha256', $dir.'/'.$name);
			$r = $this->db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."ecm_files WHERE filepath = '".$this->db->escape((string) $rel)."' AND filename = '".$this->db->escape($name)."' AND entity = ".(int) $obj->entity);
			$e = $r ? $this->db->fetch_object($r) : null;
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_file_seal (entity, object_type, object_id, fk_ecm_file, filename, sha256, size, date_seal, fk_user) VALUES (".(int) $obj->entity.", '".$this->db->escape((string) $obj->element)."', ".(int) $obj->id.", ".($e ? (int) $e->rowid : 'NULL').", '".$this->db->escape($name)."', '".$hash."', ".(int) filesize($dir.'/'.$name).", '".$this->db->idate(dol_now())."', ".(int) $user->id.")";
			if (!$this->db->query($sql)) {
				return null;
			}
			$sealed[$name] = $hash;
		}
		if ($sealed) {
			$diff = array();
			foreach ($sealed as $n => $h) {
				$diff[] = array('field' => 'seal', 'old' => null, 'new' => $n.' sha256:'.$h);
			}
			$audit = new BeezicmsAuditTrail($this->db);
			if ($audit->record($user, $obj->eventBase().'_SEAL', (string) $obj->element, (int) $obj->id, (string) $obj->ref, $diff, '', $origin) < 0) {
				return null;
			}
		}
		return $sealed;
	}

	/**
	 * Compares the sealed files of an object with the files on disk.
	 *
	 * @param  BeezicmsCommonObject $obj Object
	 * @return list<array{name:string,problem:string}> problem is 'missing' or 'changed'
	 */
	public function verify(BeezicmsCommonObject $obj): array
	{
		$dir = self::dirOf($obj);
		$bad = array();
		$resql = $this->db->query("SELECT filename, sha256 FROM ".MAIN_DB_PREFIX."beezicms_file_seal WHERE entity = ".(int) $obj->entity." AND object_type = '".$this->db->escape((string) $obj->element)."' AND object_id = ".(int) $obj->id);
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$path = $dir.'/'.$o->filename;
			if ($dir === '' || !is_file($path)) {
				$bad[] = array('name' => (string) $o->filename, 'problem' => 'missing');
			} elseif (!hash_equals((string) $o->sha256, (string) hash_file('sha256', $path))) {
				$bad[] = array('name' => (string) $o->filename, 'problem' => 'changed');
			}
		}
		return $bad;
	}

	/**
	 * Cron entry point (spec 5.7): verifies every sealed file and records a trail row for each object whose files no longer
	 * match. Returns 0, as Dolibarr's cron expects.
	 *
	 * @return int
	 */
	public function verifyAll(): int
	{
		require_once __DIR__.'/beezicmsregistry.class.php';
		$this->output = '';
		$checked = 0;
		$problems = 0;
		$resql = $this->db->query("SELECT DISTINCT entity, object_type, object_id FROM ".MAIN_DB_PREFIX."beezicms_file_seal ORDER BY entity, object_type, object_id");
		$todo = array();
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$todo[] = $o;
		}
		$audit = new BeezicmsAuditTrail($this->db);
		foreach ($todo as $t) {
			$slug = (string) preg_replace('/^beezicms_/', '', (string) $t->object_type);
			$obj = BeezicmsRegistry::make($slug, $this->db);
			if ($obj === null) {
				continue;
			}
			$obj->entity = (int) $t->entity;
			$res = $this->db->query("SELECT ref FROM ".MAIN_DB_PREFIX.$obj->table_element." WHERE rowid = ".(int) $t->object_id);
			$row = $res ? $this->db->fetch_object($res) : null;
			if (!$row) {
				continue;
			}
			$obj->id = (int) $t->object_id;
			$obj->ref = (string) $row->ref;
			$checked++;
			$bad = $this->verify($obj);
			if ($bad) {
				$problems += count($bad);
				$diff = array();
				foreach ($bad as $b) {
					$diff[] = array('field' => 'seal', 'old' => $b['name'], 'new' => $b['problem']);
				}
				$audit->record(null, 'BEEZICMS_SEAL_CHECK_FAILED', (string) $obj->element, (int) $obj->id, (string) $obj->ref, $diff, '', 'cron', (int) $t->entity);
				dol_syslog(__METHOD__.' '.$obj->ref.' has sealed files that no longer match', LOG_ERR);
			}
		}
		$this->output = $checked.' sealed object(s) checked, '.$problems.' file(s) no longer match';
		return 0;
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
