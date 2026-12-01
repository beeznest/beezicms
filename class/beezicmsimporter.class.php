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
 * \file    class/beezicmsimporter.class.php
 * \ingroup beezicms
 * \brief   Standards importer for the module's own CSV, JSON and zip package (spec 4.2, 4.3, 4.5; phase 1), with the
 *          translated titles (columns title_<lang>, summary_<lang>, label_<lang> for a standard). Dry run first, idempotent,
 *          never deletes. NISO STS and PDF input are phase 2 and feed the same package structure.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsaudittrail.class.php';

/**
 * Catalog importer and exporter.
 */
class BeezicmsImporter
{
	/** @var string Error key (language key suffix) of the last failed call */
	public $error = '';

	/** @var DoliDB */
	private $db;

	/** @var list<string> */
	private const KINDS = array('clause', 'control_group', 'control');

	/** @var list<string> */
	private const MAP_TYPES = array('equivalent', 'extends', 'related', 'split');

	/** @var list<string> */
	private const DOC_INFO = array('', 'M', 'R', 'MR');

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	// ---------------------------------------------------------------- reading a package

	/**
	 * Reads a package folder (standard.csv, requirements_<code>_<edition>.csv, mapping.csv, objtype_requirement.csv,
	 * mr_inputs.csv, manifest.json).
	 *
	 * @param  string $dir Folder
	 * @return array<string,mixed>  Package; 'errors' lists the problems found while reading (with file and line)
	 */
	public function loadFromDirectory(string $dir): array
	{
		$pkg = $this->emptyPackage();
		$hash = array();
		$read = function (string $name) use ($dir, &$pkg, &$hash): array {
			$file = $dir.'/'.$name;
			if (!is_file($file)) {
				return array();
			}
			$hash[$name] = hash_file('sha256', $file);
			return $this->readCsv($file, $name, $pkg['errors']);
		};
		$pkg['standards'] = $read('standard.csv');
		foreach ($pkg['standards'] as $s) {
			$key = $s['code'].'|'.$s['edition'];
			$pkg['requirements'][$key] = $read('requirements_'.$s['code'].'_'.$s['edition'].'.csv');
		}
		$pkg['mapping'] = $read('mapping.csv');
		$pkg['objtype'] = $read('objtype_requirement.csv');
		$pkg['mr_inputs'] = $read('mr_inputs.csv');
		if (is_file($dir.'/manifest.json')) {
			$m = json_decode((string) file_get_contents($dir.'/manifest.json'), true);
			$pkg['manifest'] = is_array($m) ? $m : array();
			$hash['manifest.json'] = hash_file('sha256', $dir.'/manifest.json');
		}
		if (!$pkg['standards']) {
			$pkg['errors'][] = array('file' => 'standard.csv', 'line' => 0, 'message' => 'BeezicmsErrorImportNoStandard');
		}
		ksort($hash);
		$pkg['sha256'] = hash('sha256', json_encode($hash));
		return $pkg;
	}

	/**
	 * Reads a JSON package: {"manifest":{},"standards":[],"requirements":{"CODE|EDITION":[]},"mapping":[],"objtype":[],"mr_inputs":[]}.
	 *
	 * @param  string $file JSON file
	 * @return array<string,mixed>
	 */
	public function loadFromJson(string $file): array
	{
		$pkg = $this->emptyPackage();
		$data = json_decode((string) file_get_contents($file), true);
		if (!is_array($data)) {
			$pkg['errors'][] = array('file' => basename($file), 'line' => 0, 'message' => 'BeezicmsErrorImportBadJson');
			return $pkg;
		}
		$pkg['sha256'] = (string) hash_file('sha256', $file);
		$pkg['manifest'] = is_array($data['manifest'] ?? null) ? $data['manifest'] : array();
		foreach (array('standards', 'mapping', 'objtype', 'mr_inputs') as $k) {
			$pkg[$k] = $this->normalizeRows($data[$k] ?? array());
		}
		foreach ((array) ($data['requirements'] ?? array()) as $key => $rows) {
			$pkg['requirements'][(string) $key] = $this->normalizeRows($rows);
		}
		if (!$pkg['standards']) {
			$pkg['errors'][] = array('file' => basename($file), 'line' => 0, 'message' => 'BeezicmsErrorImportNoStandard');
		}
		return $pkg;
	}

	/**
	 * Reads a zip of a CSV package. The zip is extracted in a new folder under $tmpDir, which the caller deletes.
	 *
	 * @param  string $zipFile Zip file
	 * @param  string $tmpDir  Empty folder to extract into
	 * @return array<string,mixed>
	 */
	public function loadFromZip(string $zipFile, string $tmpDir): array
	{
		$pkg = $this->emptyPackage();
		if (!class_exists('ZipArchive')) {
			$pkg['errors'][] = array('file' => basename($zipFile), 'line' => 0, 'message' => 'BeezicmsErrorImportNoZip');
			return $pkg;
		}
		$zip = new ZipArchive();
		if ($zip->open($zipFile) !== true) {
			$pkg['errors'][] = array('file' => basename($zipFile), 'line' => 0, 'message' => 'BeezicmsErrorImportBadZip');
			return $pkg;
		}
		// Only the expected flat file names are extracted: no path from the archive is ever used. The unpacked size is limited (the zip
		// itself is already limited by the upload size), because a small archive can expand to gigabytes: Dolibarr has no such limit to reuse.
		$budget = max(1, getDolGlobalInt('BEEZICMS_IMPORT_MAX_UNPACKED_MB', 20)) * 1024 * 1024;
		if ($zip->numFiles > 200) {
			$zip->close();
			$pkg['errors'][] = array('file' => basename($zipFile), 'line' => 0, 'message' => 'BeezicmsErrorImportTooBig');
			return $pkg;
		}
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = basename((string) $zip->getNameIndex($i));
			if (preg_match('/^(standard|mapping|objtype_requirement|mr_inputs)\.csv$|^requirements_[A-Za-z0-9]+_[A-Za-z0-9]+\.csv$|^manifest\.json$/', $name)) {
				$data = (string) $zip->getFromIndex($i, $budget + 1);
				$budget -= strlen($data);
				if ($budget < 0) {
					$zip->close();
					$pkg['errors'][] = array('file' => basename($zipFile), 'line' => 0, 'message' => 'BeezicmsErrorImportTooBig');
					return $pkg;
				}
				file_put_contents($tmpDir.'/'.$name, $data);
			}
		}
		$zip->close();
		return $this->loadFromDirectory($tmpDir);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function emptyPackage(): array
	{
		return array('manifest' => array(), 'standards' => array(), 'requirements' => array(), 'mapping' => array(), 'objtype' => array(), 'mr_inputs' => array(), 'sha256' => '', 'errors' => array());
	}

	/**
	 * @param  mixed $rows Rows of a JSON file
	 * @return list<array<string,string>>
	 */
	private function normalizeRows($rows): array
	{
		$out = array();
		foreach ((array) $rows as $r) {
			if (is_array($r)) {
				$out[] = array_map(static function ($v) {
					return is_scalar($v) || $v === null ? (string) $v : '';
				}, $r);
			}
		}
		return $out;
	}

	/**
	 * Reads a CSV (UTF-8, comma, double quotes, header row). Rows keep their line number in the key '_line'.
	 *
	 * @param  string                  $file   File
	 * @param  string                  $name   Name shown in reports
	 * @param  list<array<string,mixed>> $errors Receives read errors
	 * @return list<array<string,string>>
	 */
	private function readCsv(string $file, string $name, array &$errors): array
	{
		$rows = array();
		$h = fopen($file, 'r');
		if (!$h) {
			return $rows;
		}
		$line = 1;
		$head = fgetcsv($h, 0, ',', '"', '\\');
		if ($head === false || $head === array(null)) {
			$errors[] = array('file' => $name, 'line' => 1, 'message' => 'BeezicmsErrorImportNoHeader');
			fclose($h);
			return $rows;
		}
		$head = array_map(static function ($v) {
			return trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $v));
		}, $head);
		while (($r = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
			$line++;
			if ($r === array(null)) {
				continue;
			}
			if (count($r) > count($head)) {
				$errors[] = array('file' => $name, 'line' => $line, 'message' => 'BeezicmsErrorImportColumns');
				continue;
			}
			$row = array_combine($head, array_pad($r, count($head), ''));
			$row['_line'] = (string) $line;
			$rows[] = $row;
		}
		fclose($h);
		return $rows;
	}

	// ---------------------------------------------------------------- running an import

	/**
	 * Dry run or real import of a package into the shared catalog (entity 0). A dry run writes nothing. A real run writes
	 * everything in one transaction, and only when the package has no error.
	 *
	 * @param  array<string,mixed> $pkg     Package from one of the loaders
	 * @param  bool                $dryRun  true: report only (rule R4)
	 * @param  User                $user    User who confirms (needs catalog->write, checked by the caller)
	 * @param  array<string,mixed> $options input_type (csv, json, zip), filename, activate (list of "CODE|EDITION" to set active when created), origin (import)
	 * @return array<string,mixed>          Report: counts per section, 'changes' (list), 'obsolete', 'review', 'errors'
	 */
	public function run(array $pkg, bool $dryRun, $user, array $options = array()): array
	{
		global $conf;
		$report = array('dry_run' => $dryRun, 'applied' => false, 'errors' => $pkg['errors'], 'changes' => array(), 'obsolete' => array(), 'review' => array(), 'skipped_reviewed' => array(),
			'counts' => array());
		foreach (array('standard', 'requirement', 'requirement_i18n', 'standard_i18n', 'mapping', 'objtype', 'mr_input') as $k) {
			$report['counts'][$k] = array('added' => 0, 'changed' => 0, 'same' => 0, 'obsolete' => 0);
		}
		$this->validate($pkg, $report);
		if ($report['errors']) {
			return $report;
		}
		$write = !$dryRun;
		if ($write) {
			$this->db->begin();
		}
		$audit = new BeezicmsAuditTrail($this->db);
		$origin = (string) ($options['origin'] ?? 'import');
		$version = (string) ($pkg['manifest']['catalog_version'] ?? '');
		$ok = true;

		// Standards
		$stdIds = array();
		foreach ($pkg['standards'] as $s) {
			$key = $s['code'].'|'.$s['edition'];
			$row = array('label' => (string) ($s['label'] ?? ''), 'amendments' => (string) ($s['amendments'] ?? ''), 'has_soa' => (int) ($s['has_soa'] ?? 0), 'has_ai_features' => (int) ($s['has_ai_features'] ?? 0), 'is_pseudo' => (int) ($s['is_pseudo'] ?? 0),
				'catalog_version' => (string) ($s['catalog_version'] ?? $version), 'catalog_sha256' => (string) $pkg['sha256']);
			$existing = $this->findStandard($s['code'], $s['edition']);
			if (!$existing) {
				$report['counts']['standard']['added']++;
				$report['changes'][] = array('section' => 'standard', 'key' => $key, 'action' => 'add');
				$stdIds[$key] = -1;
				if ($write) {
					$status = in_array($key, (array) ($options['activate'] ?? array()), true) ? 1 : 0;
					$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_standard (entity, code, edition, label, amendments, has_soa, has_ai_features, is_pseudo, status, catalog_version, catalog_sha256, date_creation, fk_user_creat) VALUES (0, '".$this->db->escape($s['code'])."', '".$this->db->escape($s['edition'])."', ".$this->q($row['label']).", ".$this->q($row['amendments']).", ".$row['has_soa'].", ".$row['has_ai_features'].", ".$row['is_pseudo'].", ".$status.", ".$this->q($row['catalog_version']).", '".$this->db->escape($row['catalog_sha256'])."', '".$this->db->idate(dol_now())."', ".(int) $user->id.")";
					if (!$this->db->query($sql)) {
						$ok = false;
						break;
					}
					$stdIds[$key] = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_standard');
				}
			} else {
				$stdIds[$key] = (int) $existing->rowid;
				$diff = array();
				foreach ($row as $f => $v) {
					if ($f === 'catalog_sha256' || $f === 'catalog_version') {
						continue;
					}
					if ((string) $existing->$f !== (string) $v) {
						$diff[] = array('field' => $f, 'old' => $existing->$f, 'new' => $v);
					}
				}
				if ($diff) {
					$report['counts']['standard']['changed']++;
					$report['changes'][] = array('section' => 'standard', 'key' => $key, 'action' => 'change', 'diff' => $diff);
					if ($write) {
						$set = array();
						foreach ($row as $f => $v) {
							$set[] = $f.' = '.(is_int($v) ? $v : $this->q((string) $v));
						}
						$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_standard SET ".implode(', ', $set).", fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $existing->rowid);
						if ($audit->record($user, 'BEEZICMS_STANDARD_MODIFY', 'beezicms_standard', (int) $existing->rowid, $key, $diff, '', $origin) < 0) {
							$ok = false;
							break;
						}
					}
				} else {
					$report['counts']['standard']['same']++;
					if ($write) {
						$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_standard SET catalog_version = ".$this->q($row['catalog_version']).", catalog_sha256 = '".$this->db->escape($row['catalog_sha256'])."' WHERE rowid = ".(int) $existing->rowid);
					}
				}
			}
			if ($ok && $write) {
				$ok = $this->importTranslations('standard', (int) $stdIds[$key], $s, $report, $user, $audit, $origin);
			} elseif ($ok) {
				$this->countTranslations('standard', $existing ? (int) $existing->rowid : 0, $s, $report);
			}
		}

		// Requirements (two passes: rows first, parents after, so the order of the file does not matter)
		$reqIds = array();
		if ($ok) {
			foreach ($pkg['requirements'] as $stdKey => $rows) {
				$stdId = (int) ($stdIds[$stdKey] ?? 0);
				$present = array();
				$existingRows = $stdId > 0 ? $this->loadRequirements($stdId) : array();
				foreach ($rows as $r) {
					$present[$r['req_key']] = true;
					$new = array('kind' => $r['kind'], 'title' => $r['title'], 'is_paraphrase' => (int) $r['is_paraphrase'], 'doc_info' => (string) ($r['doc_info'] ?? ''), 'soa_line' => (int) ($r['soa_line'] ?? 0), 'auditable' => (int) ($r['auditable'] ?? 1), 'position' => (int) ($r['position'] ?? 0), 'summary' => (string) ($r['summary'] ?? ''));
					$ex = $existingRows[$r['req_key']] ?? null;
					if (!$ex) {
						$report['counts']['requirement']['added']++;
						$report['changes'][] = array('section' => 'requirement', 'key' => $stdKey.' '.$r['req_key'], 'action' => 'add');
						$reqIds[$stdKey][$r['req_key']] = -1;
						if ($write) {
							$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_requirement (entity, fk_standard, req_key, kind, title, is_paraphrase, summary, doc_info, soa_line, auditable, position, status, date_creation, fk_user_creat) VALUES (0, ".$stdId.", '".$this->db->escape($r['req_key'])."', '".$this->db->escape($new['kind'])."', ".$this->q($new['title']).", ".$new['is_paraphrase'].", ".$this->q($new['summary']).", ".$this->q($new['doc_info']).", ".$new['soa_line'].", ".$new['auditable'].", ".$new['position'].", 1, '".$this->db->idate(dol_now())."', ".(int) $user->id.")";
							if (!$this->db->query($sql)) {
								$ok = false;
								break 2;
							}
							$reqIds[$stdKey][$r['req_key']] = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'beezicms_requirement');
						}
					} else {
						$reqIds[$stdKey][$r['req_key']] = (int) $ex->rowid;
						$diff = array();
						foreach ($new as $f => $v) {
							if ((string) $ex->$f !== (string) $v) {
								$diff[] = array('field' => $f, 'old' => $ex->$f, 'new' => $v);
							}
						}
						if ($ex->status == 9) {
							$diff[] = array('field' => 'status', 'old' => 9, 'new' => 1);
						}
						if ($diff) {
							$report['counts']['requirement']['changed']++;
							$report['changes'][] = array('section' => 'requirement', 'key' => $stdKey.' '.$r['req_key'], 'action' => 'change', 'diff' => $diff);
							if ($write) {
								$set = array();
								foreach ($new as $f => $v) {
									$set[] = $f.' = '.(is_int($v) ? $v : $this->q((string) $v));
								}
								$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_requirement SET ".implode(', ', $set).", status = 1, fk_user_modif = ".(int) $user->id." WHERE rowid = ".(int) $ex->rowid);
								if ($audit->record($user, 'BEEZICMS_REQUIREMENT_MODIFY', 'beezicms_requirement', (int) $ex->rowid, $stdKey.' '.$r['req_key'], $diff, '', $origin) < 0) {
									$ok = false;
									break 2;
								}
							}
						} else {
							$report['counts']['requirement']['same']++;
						}
					}
					if ($write) {
						if (!$this->importTranslations('requirement', (int) $reqIds[$stdKey][$r['req_key']], $r, $report, $user, $audit, $origin)) {
							$ok = false;
							break 2;
						}
					} else {
						$this->countTranslations('requirement', $ex ? (int) $ex->rowid : 0, $r, $report);
					}
				}
				// Parents
				if ($write) {
					foreach ($rows as $r) {
						$parent = $r['parent_key'] !== '' ? (int) ($reqIds[$stdKey][$r['parent_key']] ?? 0) : 0;
						$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_requirement SET fk_parent = ".($parent > 0 ? $parent : 'NULL')." WHERE rowid = ".(int) $reqIds[$stdKey][$r['req_key']]." AND (fk_parent IS NULL OR fk_parent <> ".max($parent, 0).")");
					}
				}
				// Rule R3: a requirement missing from the import is never deleted
				foreach ($existingRows as $key => $ex) {
					if (!isset($present[$key]) && (int) $ex->status !== 9) {
						if ($this->requirementIsUsed((int) $ex->rowid)) {
							$report['review'][] = $stdKey.' '.$key;
						} else {
							$report['obsolete'][] = $stdKey.' '.$key;
							$report['counts']['requirement']['obsolete']++;
							if ($write) {
								$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_requirement SET status = 9 WHERE rowid = ".(int) $ex->rowid);
								if ($audit->record($user, 'BEEZICMS_REQUIREMENT_OBSOLETE', 'beezicms_requirement', (int) $ex->rowid, $stdKey.' '.$key, null, '', $origin) < 0) {
									$ok = false;
									break 2;
								}
							}
						}
					}
				}
			}
		}

		// Mapping, default evidence, review inputs
		if ($ok) {
			$ok = $this->importLinks($pkg, $stdIds, $reqIds, $write, $report);
		}

		if ($ok && $write) {
			$summary = array(array('field' => 'sha256', 'old' => null, 'new' => $pkg['sha256']), array('field' => 'catalog_version', 'old' => null, 'new' => $version),
				array('field' => 'input_type', 'old' => null, 'new' => (string) ($options['input_type'] ?? 'csv')), array('field' => 'added_requirements', 'old' => null, 'new' => $report['counts']['requirement']['added']));
			if ($audit->record($user, 'BEEZICMS_CATALOG_IMPORT', 'beezicms_standard', 0, $version, $summary, '', $origin) < 0) {
				$ok = false;
			}
		}
		if ($ok && $write) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."beezicms_import (entity, ref, input_type, filename, sha256, catalog_version, mode, report_json, status, date_creation, fk_user_creat) VALUES (".(int) $conf->entity.", '".$this->db->escape('IMP-'.date('YmdHis').'-'.substr((string) $pkg['sha256'], 0, 6))."', '".$this->db->escape((string) ($options['input_type'] ?? 'csv'))."', ".$this->q((string) ($options['filename'] ?? '')).", '".$this->db->escape((string) $pkg['sha256'])."', ".$this->q($version).", 'apply', ".$this->q((string) json_encode($report['counts'])).", 1, '".$this->db->idate(dol_now())."', ".(int) $user->id.")";
			$ok = (bool) $this->db->query($sql);
		}
		if ($write) {
			if ($ok) {
				$this->db->commit();
				$report['applied'] = true;
			} else {
				$this->db->rollback();
				$this->error = 'BeezicmsErrorDatabase';
				dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
				$report['errors'][] = array('file' => '', 'line' => 0, 'message' => 'BeezicmsErrorDatabase');
			}
		}
		return $report;
	}

	/**
	 * Checks the package (rules of spec 4.2 and 4.3): columns, kinds, flags, paraphrase rule R5, parents, mapped keys.
	 *
	 * @param  array<string,mixed> $pkg    Package
	 * @param  array<string,mixed> $report Report to append errors to
	 * @return void
	 */
	private function validate(array $pkg, array &$report): void
	{
		$err = static function (string $file, string $line, string $msg, string $detail = '') use (&$report): void {
			$report['errors'][] = array('file' => $file, 'line' => (int) $line, 'message' => $msg, 'detail' => $detail);
		};
		$std = array();
		foreach ($pkg['standards'] as $s) {
			foreach (array('code', 'edition') as $c) {
				if (!isset($s[$c]) || trim((string) $s[$c]) === '') {
					$err('standard.csv', $s['_line'] ?? '0', 'BeezicmsErrorImportMissingValue', $c);
				}
			}
			if (isset($s['code'], $s['edition'])) {
				$std[$s['code'].'|'.$s['edition']] = true;
			}
		}
		$allowOfficial = getDolGlobalInt('BEEZICMS_ALLOW_OFFICIAL_TEXT_IMPORT', 0) === 1;
		$keys = array();
		foreach ($pkg['requirements'] as $stdKey => $rows) {
			if (!isset($std[$stdKey])) {
				$err('requirements_'.$stdKey, '0', 'BeezicmsErrorImportUnknownStandard', $stdKey);
			}
			$seen = array();
			foreach ($rows as $r) {
				$file = 'requirements_'.str_replace('|', '_', $stdKey).'.csv';
				$line = $r['_line'] ?? '0';
				foreach (array('req_key', 'kind', 'title') as $c) {
					if (!isset($r[$c]) || trim((string) $r[$c]) === '') {
						$err($file, $line, 'BeezicmsErrorImportMissingValue', $c);
					}
				}
				if (!isset($r['req_key'])) {
					continue;
				}
				if (isset($seen[$r['req_key']])) {
					$err($file, $line, 'BeezicmsErrorImportDuplicateKey', $r['req_key']);
				}
				$seen[$r['req_key']] = true;
				if (!in_array($r['kind'] ?? '', self::KINDS, true)) {
					$err($file, $line, 'BeezicmsErrorImportBadKind', (string) ($r['kind'] ?? ''));
				}
				if (!in_array((string) ($r['doc_info'] ?? ''), self::DOC_INFO, true)) {
					$err($file, $line, 'BeezicmsErrorImportBadDocInfo', (string) $r['doc_info']);
				}
				if ((string) ($r['is_paraphrase'] ?? '1') !== '1' && !$allowOfficial) {
					$err($file, $line, 'BeezicmsErrorImportOfficialText', $r['req_key']);
				}
				if (mb_strlen((string) ($r['title'] ?? '')) > 255) {
					$err($file, $line, 'BeezicmsErrorImportTooLong', $r['req_key']);
				}
			}
			foreach ($rows as $r) {
				if (($r['parent_key'] ?? '') !== '' && !isset($seen[$r['parent_key']])) {
					$err('requirements_'.str_replace('|', '_', $stdKey).'.csv', $r['_line'] ?? '0', 'BeezicmsErrorImportUnknownParent', $r['parent_key']);
				}
			}
			$keys[$stdKey] = $seen;
		}
		foreach ($pkg['mapping'] as $m) {
			foreach (array('from', 'to') as $side) {
				$k = ($m[$side.'_standard'] ?? '').'|'.($m[$side.'_edition'] ?? '');
				if (!isset($keys[$k][$m[$side.'_key'] ?? ''])) {
					if (!$this->existingRequirementId((string) ($m[$side.'_standard'] ?? ''), (string) ($m[$side.'_edition'] ?? ''), (string) ($m[$side.'_key'] ?? ''))) {
						$err('mapping.csv', $m['_line'] ?? '0', 'BeezicmsErrorImportUnknownKey', $k.' '.($m[$side.'_key'] ?? ''));
					}
				}
			}
			if (!in_array($m['map_type'] ?? '', self::MAP_TYPES, true)) {
				$err('mapping.csv', $m['_line'] ?? '0', 'BeezicmsErrorImportBadMapType', (string) ($m['map_type'] ?? ''));
			}
		}
		foreach ($pkg['objtype'] as $o) {
			$k = ($o['standard'] ?? '').'|'.($o['edition'] ?? '');
			if (strpos((string) ($o['object_type'] ?? ''), 'beezicms_') !== 0) {
				$err('objtype_requirement.csv', $o['_line'] ?? '0', 'BeezicmsErrorImportBadObjectType', (string) ($o['object_type'] ?? ''));
			}
			if (!isset($keys[$k][$o['req_key'] ?? '']) && !$this->existingRequirementId((string) ($o['standard'] ?? ''), (string) ($o['edition'] ?? ''), (string) ($o['req_key'] ?? ''))) {
				$err('objtype_requirement.csv', $o['_line'] ?? '0', 'BeezicmsErrorImportUnknownKey', $k.' '.($o['req_key'] ?? ''));
			}
		}
		foreach ($pkg['mr_inputs'] as $o) {
			$k = ($o['standard'] ?? '').'|'.($o['edition'] ?? '');
			if (!isset($std[$k]) && !$this->findStandard((string) ($o['standard'] ?? ''), (string) ($o['edition'] ?? ''))) {
				$err('mr_inputs.csv', $o['_line'] ?? '0', 'BeezicmsErrorImportUnknownStandard', $k);
			}
		}
	}

	/**
	 * Mapping, default evidence and review inputs: inserted when missing, note/source/label updated when changed, never deleted.
	 *
	 * @param  array<string,mixed> $pkg    Package
	 * @param  array<string,int>   $stdIds Standard ids by "CODE|EDITION" (-1 in a dry run for a new one)
	 * @param  array<string,array<string,int>> $reqIds Requirement ids by standard key then req_key
	 * @param  bool                $write  false in a dry run
	 * @param  array<string,mixed> $report Report
	 * @return bool                        false on a database error
	 */
	private function importLinks(array $pkg, array $stdIds, array $reqIds, bool $write, array &$report): bool
	{
		$id = function (string $std, string $ed, string $key) use ($reqIds): int {
			$k = $std.'|'.$ed;
			if (isset($reqIds[$k][$key])) {
				return (int) $reqIds[$k][$key];
			}
			return (int) $this->existingRequirementId($std, $ed, $key);
		};
		foreach ($pkg['mapping'] as $m) {
			$from = $id($m['from_standard'], $m['from_edition'], $m['from_key']);
			$to = $id($m['to_standard'], $m['to_edition'], $m['to_key']);
			$ex = ($from > 0 && $to > 0) ? $this->db->fetch_object($this->db->query("SELECT rowid, note, source FROM ".MAIN_DB_PREFIX."beezicms_requirement_map WHERE fk_req_from = ".$from." AND fk_req_to = ".$to." AND map_type = '".$this->db->escape($m['map_type'])."'")) : null;
			if (!$ex) {
				$report['counts']['mapping']['added']++;
				if ($write && !$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_requirement_map (entity, fk_req_from, fk_req_to, map_type, note, source) VALUES (0, ".$from.", ".$to.", '".$this->db->escape($m['map_type'])."', ".$this->q((string) ($m['note'] ?? '')).", ".$this->q((string) ($m['source'] ?? '')).")")) {
					return false;
				}
			} elseif ((string) $ex->note !== (string) ($m['note'] ?? '') || (string) $ex->source !== (string) ($m['source'] ?? '')) {
				$report['counts']['mapping']['changed']++;
				if ($write) {
					$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_requirement_map SET note = ".$this->q((string) ($m['note'] ?? '')).", source = ".$this->q((string) ($m['source'] ?? ''))." WHERE rowid = ".(int) $ex->rowid);
				}
			} else {
				$report['counts']['mapping']['same']++;
			}
		}
		foreach ($pkg['objtype'] as $o) {
			$req = $id($o['standard'], $o['edition'], $o['req_key']);
			$ex = $req > 0 ? $this->db->fetch_object($this->db->query("SELECT rowid, note FROM ".MAIN_DB_PREFIX."beezicms_objtype_requirement WHERE object_type = '".$this->db->escape($o['object_type'])."' AND fk_requirement = ".$req)) : null;
			if (!$ex) {
				$report['counts']['objtype']['added']++;
				if ($write && !$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_objtype_requirement (entity, object_type, fk_requirement, note) VALUES (0, '".$this->db->escape($o['object_type'])."', ".$req.", ".$this->q((string) ($o['note'] ?? '')).")")) {
					return false;
				}
			} elseif ((string) $ex->note !== (string) ($o['note'] ?? '')) {
				$report['counts']['objtype']['changed']++;
				if ($write) {
					$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_objtype_requirement SET note = ".$this->q((string) ($o['note'] ?? ''))." WHERE rowid = ".(int) $ex->rowid);
				}
			} else {
				$report['counts']['objtype']['same']++;
			}
		}
		foreach ($pkg['mr_inputs'] as $o) {
			$k = $o['standard'].'|'.$o['edition'];
			$stdId = (int) ($stdIds[$k] ?? 0);
			if ($stdId === 0) {
				$e = $this->findStandard($o['standard'], $o['edition']);
				$stdId = $e ? (int) $e->rowid : 0;
			}
			$req = $id($o['standard'], $o['edition'], (string) ($o['req_key'] ?? ''));
			$ex = $stdId > 0 ? $this->db->fetch_object($this->db->query("SELECT rowid, label, data_source, position, fk_requirement FROM ".MAIN_DB_PREFIX."beezicms_mr_input_def WHERE fk_standard = ".$stdId." AND input_code = '".$this->db->escape($o['input_code'])."'")) : null;
			if (!$ex) {
				$report['counts']['mr_input']['added']++;
				if ($write && !$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_mr_input_def (entity, fk_standard, fk_requirement, input_code, label, data_source, position) VALUES (0, ".$stdId.", ".($req > 0 ? $req : 'NULL').", '".$this->db->escape($o['input_code'])."', ".$this->q($o['label']).", '".$this->db->escape($o['data_source'])."', ".(int) $o['position'].")")) {
					return false;
				}
			} elseif ((string) $ex->label !== $o['label'] || (string) $ex->data_source !== $o['data_source'] || (int) $ex->position !== (int) $o['position']) {
				$report['counts']['mr_input']['changed']++;
				if ($write) {
					$this->db->query("UPDATE ".MAIN_DB_PREFIX."beezicms_mr_input_def SET label = ".$this->q($o['label']).", data_source = '".$this->db->escape($o['data_source'])."', position = ".(int) $o['position'].", fk_requirement = ".($req > 0 ? $req : 'NULL')." WHERE rowid = ".(int) $ex->rowid);
				}
			} else {
				$report['counts']['mr_input']['same']++;
			}
		}
		return true;
	}

	// ---------------------------------------------------------------- translations

	/**
	 * Languages found in the columns title_<lang> / label_<lang> of a row.
	 *
	 * @param  array<string,string> $row    Row of the package
	 * @param  string               $prefix 'title', 'label' or 'summary'
	 * @return array<string,string>         Map lang => text (non-empty only)
	 */
	private function translationsOf(array $row, string $prefix): array
	{
		$out = array();
		foreach ($row as $col => $val) {
			if (preg_match('/^'.$prefix.'_([a-z]{2,3}(?:_[A-Z]{2})?)$/', (string) $col, $m) && trim((string) $val) !== '') {
				$out[$m[1]] = trim((string) $val);
			}
		}
		return $out;
	}

	/**
	 * Dry-run counting of the translated texts of a row.
	 *
	 * @param  string               $type   'standard' or 'requirement'
	 * @param  int                  $id     Existing id or 0
	 * @param  array<string,string> $row    Package row
	 * @param  array<string,mixed>  $report Report
	 * @return void
	 */
	private function countTranslations(string $type, int $id, array $row, array &$report): void
	{
		$field = $type === 'standard' ? 'label' : 'title';
		foreach ($this->translationsOf($row, $field) as $lang => $text) {
			$ex = $id > 0 ? $this->fetchTranslation($type, $id, $lang) : null;
			$k = $type.'_i18n';
			if (!$ex) {
				$report['counts'][$k]['added']++;
			} elseif ((string) $ex->$field !== $text) {
				if ($this->isProtected($ex)) {
					$report['skipped_reviewed'][] = $type.' '.$id.' '.$lang;
				} else {
					$report['counts'][$k]['changed']++;
				}
			} else {
				$report['counts'][$k]['same']++;
			}
		}
	}

	/**
	 * Writes the translated texts of one row. A text that a person has reviewed or typed is never overwritten by an import
	 * (listed in 'skipped_reviewed'): the file can still be exported to keep it under version control.
	 *
	 * @param  string               $type   'standard' or 'requirement'
	 * @param  int                  $id     Id of the row
	 * @param  array<string,string> $row    Package row
	 * @param  array<string,mixed>  $report Report
	 * @param  User                 $user   User
	 * @param  BeezicmsAuditTrail   $audit  Trail
	 * @param  string               $origin Origin written in the trail
	 * @return bool                         false on a database error
	 */
	private function importTranslations(string $type, int $id, array $row, array &$report, $user, BeezicmsAuditTrail $audit, string $origin): bool
	{
		$field = $type === 'standard' ? 'label' : 'title';
		$table = MAIN_DB_PREFIX.'beezicms_'.$type.'_i18n';
		$fk = $type === 'standard' ? 'fk_standard' : 'fk_requirement';
		$summaries = $type === 'requirement' ? $this->translationsOf($row, 'summary') : array();
		foreach ($this->translationsOf($row, $field) as $lang => $text) {
			$ex = $this->fetchTranslation($type, $id, $lang);
			$k = $type.'_i18n';
			if (!$ex) {
				$sum = $summaries[$lang] ?? '';
				$cols = $type === 'requirement' ? ', summary' : '';
				$vals = $type === 'requirement' ? ', '.$this->q($sum) : '';
				$sql = "INSERT INTO ".$table." (entity, ".$fk.", lang, ".$field.$cols.", origin, date_creation, fk_user_creat) VALUES (0, ".$id.", '".$this->db->escape($lang)."', ".$this->q($text).$vals.", 'import', '".$this->db->idate(dol_now())."', ".(int) $user->id.")";
				if (!$this->db->query($sql)) {
					return false;
				}
				$report['counts'][$k]['added']++;
				$old = null;
			} elseif ((string) $ex->$field !== $text) {
				if ($this->isProtected($ex)) {
					$report['skipped_reviewed'][] = $type.' '.$id.' '.$lang;
					continue;
				}
				if (!$this->db->query("UPDATE ".$table." SET ".$field." = ".$this->q($text).", origin = 'import' WHERE rowid = ".(int) $ex->rowid)) {
					return false;
				}
				$report['counts'][$k]['changed']++;
				$old = $ex->$field;
			} else {
				$report['counts'][$k]['same']++;
				continue;
			}
			if ($audit->record($user, 'BEEZICMS_'.strtoupper($type).'_TRANSLATE', 'beezicms_'.$type, $id, $lang, array(array('field' => $field.'_'.$lang, 'old' => $old, 'new' => $text)), '', $origin) < 0) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param  string $type 'standard' or 'requirement'
	 * @param  int    $id   Row id
	 * @param  string $lang Locale
	 * @return object|null
	 */
	private function fetchTranslation(string $type, int $id, string $lang)
	{
		$fk = $type === 'standard' ? 'fk_standard' : 'fk_requirement';
		$resql = $this->db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_".$type."_i18n WHERE ".$fk." = ".$id." AND lang = '".$this->db->escape($lang)."'");
		$o = $resql ? $this->db->fetch_object($resql) : null;
		return $o ?: null;
	}

	/**
	 * A translation is protected from import when a person typed it or marked it reviewed.
	 *
	 * @param  object $ex Row of an _i18n table
	 * @return bool
	 */
	private function isProtected($ex): bool
	{
		return $ex->origin === 'manual' || !empty($ex->reviewed_by);
	}

	// ---------------------------------------------------------------- export (rule R8)

	/**
	 * Writes the current catalog back in the import format, with the translations as title_<lang> columns, so that
	 * corrections made in the interface can be kept under version control.
	 *
	 * @return array<string,string> File name => content (CSV, UTF-8)
	 */
	public function exportFiles(): array
	{
		$files = array();
		$stds = array();
		$resql = $this->db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 ORDER BY code, edition");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$stds[(int) $o->rowid] = $o;
		}
		$langs = array();
		$resql = $this->db->query("SELECT DISTINCT lang FROM ".MAIN_DB_PREFIX."beezicms_requirement_i18n WHERE entity = 0 ORDER BY lang");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$langs[] = (string) $o->lang;
		}
		$stdLangs = array();
		$resql = $this->db->query("SELECT DISTINCT lang FROM ".MAIN_DB_PREFIX."beezicms_standard_i18n WHERE entity = 0 ORDER BY lang");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$stdLangs[] = (string) $o->lang;
		}
		$head = array('code', 'edition', 'label', 'amendments', 'has_soa', 'has_ai_features', 'is_pseudo', 'catalog_version');
		foreach ($stdLangs as $l) {
			$head[] = 'label_'.$l;
		}
		$rows = array();
		foreach ($stds as $id => $s) {
			$t = $this->translationMap('standard', array($id));
			$row = array($s->code, $s->edition, $s->label, $s->amendments, $s->has_soa, $s->has_ai_features, $s->is_pseudo, $s->catalog_version);
			foreach ($stdLangs as $l) {
				$row[] = $t[$id][$l] ?? '';
			}
			$rows[] = $row;
		}
		$files['standard.csv'] = $this->csvString($head, $rows);

		foreach ($stds as $id => $s) {
			$reqs = array();
			$parents = array();
			$resql = $this->db->query("SELECT r.*, p.req_key AS parent_key FROM ".MAIN_DB_PREFIX."beezicms_requirement r LEFT JOIN ".MAIN_DB_PREFIX."beezicms_requirement p ON p.rowid = r.fk_parent WHERE r.fk_standard = ".$id." AND r.status <> 9 ORDER BY r.position, r.rowid");
			while ($resql && ($o = $this->db->fetch_object($resql))) {
				$reqs[(int) $o->rowid] = $o;
			}
			$tr = $this->translationMap('requirement', array_keys($reqs));
			$head = array('req_key', 'parent_key', 'kind', 'title', 'is_paraphrase', 'doc_info', 'soa_line', 'auditable', 'position');
			foreach ($langs as $l) {
				$head[] = 'title_'.$l;
			}
			$rows = array();
			foreach ($reqs as $rid => $o) {
				$row = array($o->req_key, $o->parent_key, $o->kind, $o->title, $o->is_paraphrase, $o->doc_info, $o->soa_line, $o->auditable, $o->position);
				foreach ($langs as $l) {
					$row[] = $tr[$rid][$l] ?? '';
				}
				$rows[] = $row;
			}
			$files['requirements_'.$s->code.'_'.$s->edition.'.csv'] = $this->csvString($head, $rows);
		}
		return $files;
	}

	/**
	 * @param  string    $type 'standard' or 'requirement'
	 * @param  list<int> $ids  Ids
	 * @return array<int,array<string,string>> id => (lang => text)
	 */
	private function translationMap(string $type, array $ids): array
	{
		$map = array();
		if (!$ids) {
			return $map;
		}
		$fk = $type === 'standard' ? 'fk_standard' : 'fk_requirement';
		$field = $type === 'standard' ? 'label' : 'title';
		$resql = $this->db->query("SELECT ".$fk." AS id, lang, ".$field." AS text FROM ".MAIN_DB_PREFIX."beezicms_".$type."_i18n WHERE ".$fk." IN (".implode(',', array_map('intval', $ids)).")");
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$map[(int) $o->id][(string) $o->lang] = (string) $o->text;
		}
		return $map;
	}

	/**
	 * @param  list<string>        $head Header
	 * @param  list<array<mixed>>  $rows Rows
	 * @return string
	 */
	private function csvString(array $head, array $rows): string
	{
		$h = fopen('php://temp', 'r+');
		fputcsv($h, $head, ',', '"', '\\');
		foreach ($rows as $r) {
			fputcsv($h, array_map('beezicmsCsvSafe', $r), ',', '"', '\\');
		}
		rewind($h);
		$s = (string) stream_get_contents($h);
		fclose($h);
		return $s;
	}

	// ---------------------------------------------------------------- database helpers

	/**
	 * @param  string $v Value
	 * @return string    Quoted SQL string, NULL for an empty one
	 */
	private function q(string $v): string
	{
		return $v === '' ? 'NULL' : "'".$this->db->escape($v)."'";
	}

	/**
	 * @param  string $code    Standard code
	 * @param  string $edition Edition
	 * @return object|null
	 */
	private function findStandard(string $code, string $edition)
	{
		$resql = $this->db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE entity = 0 AND code = '".$this->db->escape($code)."' AND edition = '".$this->db->escape($edition)."'");
		$o = $resql ? $this->db->fetch_object($resql) : null;
		return $o ?: null;
	}

	/**
	 * @param  int $standardId Standard id
	 * @return array<string,object> Requirements of a standard by req_key
	 */
	private function loadRequirements(int $standardId): array
	{
		$out = array();
		$resql = $this->db->query("SELECT * FROM ".MAIN_DB_PREFIX."beezicms_requirement WHERE fk_standard = ".$standardId);
		while ($resql && ($o = $this->db->fetch_object($resql))) {
			$out[(string) $o->req_key] = $o;
		}
		return $out;
	}

	/**
	 * @param  string $code    Standard code
	 * @param  string $edition Edition
	 * @param  string $key     Requirement key
	 * @return int             Id or 0
	 */
	private function existingRequirementId(string $code, string $edition, string $key): int
	{
		$sql = "SELECT r.rowid FROM ".MAIN_DB_PREFIX."beezicms_requirement r INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = r.fk_standard WHERE s.entity = 0 AND s.code = '".$this->db->escape($code)."' AND s.edition = '".$this->db->escape($edition)."' AND r.req_key = '".$this->db->escape($key)."'";
		$resql = $this->db->query($sql);
		$o = $resql ? $this->db->fetch_object($resql) : null;
		return $o ? (int) $o->rowid : 0;
	}

	/**
	 * Whether any record points at a requirement (rule R3: such a requirement is flagged for review, not obsoleted).
	 *
	 * @param  int $id Requirement id
	 * @return bool
	 */
	private function requirementIsUsed(int $id): bool
	{
		foreach (array('evidence_link', 'risk_control', 'soaline', 'finding', 'nc', 'action') as $t) {
			$col = 'fk_requirement';
			$resql = $this->db->query("SELECT 1 FROM ".MAIN_DB_PREFIX."beezicms_".$t." WHERE ".$col." = ".$id." LIMIT 1");
			if ($resql && $this->db->num_rows($resql) > 0) {
				return true;
			}
		}
		return false;
	}
}
