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
 * \file    class/beezicmsexport.class.php
 * \ingroup beezicms
 * \brief   Builder of the evidence package (spec 8.3): a zip with the registers as CSV, PDFs of approved documents, the files of the
 *          documents in force, a static evidence index, the audit trail of the range and SHA256SUMS.txt, with the audit trail anchor.
 *          Records tagged with another standard are left out; private notes, personal data of training and HR records, chat logs and
 *          official standard text are left out unless the request says otherwise.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/beezicmsregistry.class.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';
require_once __DIR__.'/beezicmsfiles.class.php';
require_once __DIR__.'/beezicmspdf.class.php';
require_once __DIR__.'/beezicmsexportpkg.class.php';

/**
 * Builds one evidence package.
 */
class BeezicmsExport
{
	/** @var array<string,list<string>> Columns left out of the CSV unless personal data is asked for (training and HR records) */
	private const PERSONAL = array('hrcheck' => array('result', 'external_person'), 'competence' => array('description', 'external_person'), 'training' => array('effectiveness_result'));

	/**
	 * Registers exported as CSV: folder, file name, register slug and, when it has a date, the SQL condition for the range ({f} and {t}
	 * stand for the first and last day).
	 *
	 * @return list<array{0:string,1:string,2:string,3:string}>
	 */
	private static function plan(): array
	{
		return array(
			array('01_scope_context', 'scopes.csv', 'scope', ''), array('01_scope_context', 'issues.csv', 'issue', ''), array('01_scope_context', 'parties.csv', 'party', ''), array('01_scope_context', 'processes.csv', 'process', ''),
			array('02_documented_information', 'register.csv', 'doc', ''),
			array('03_risk', 'assets.csv', 'asset', ''), array('03_risk', 'risks.csv', 'risk', ''), array('03_risk', 'rtps.csv', 'rtp', ''),
			array('03_risk', 'actions_risk.csv', 'action', "t.action_type = 'risk_treatment' AND DATE(t.date_creation) <= {t} AND (t.date_due >= {f} OR t.status IN (0, 1))"),
			array('05_objectives', 'objectives.csv', 'objective', ''),
			array('06_people', 'roles.csv', 'role', ''), array('06_people', 'competence.csv', 'competence', ''), array('06_people', 'trainings.csv', 'training', "(t.date_training IS NULL OR (t.date_training >= {f} AND t.date_training <= {t}))"), array('06_people', 'hr_checks.csv', 'hrcheck', ''),
			array('07_suppliers', 'suppliers.csv', 'supplier', ''),
			array('08_legal', 'legal_register.csv', 'legal', ''),
			array('09_operations', 'incidents.csv', 'incident', "DATE(t.date_detected) <= {t} AND (t.status IN (0, 1, 2, 3) OR DATE(t.date_detected) >= {f})"),
			array('09_operations', 'changes.csv', 'change', "DATE(t.date_creation) <= {t} AND (t.status IN (0, 1, 2) OR COALESCE(t.date_done, t.date_planned, DATE(t.date_creation)) >= {f})"),
			array('10_internal_audit', 'programmes.csv', 'auditprog', ''),
			array('10_internal_audit', 'audits.csv', 'audit', "t.date_planned_start <= {t} AND t.date_planned_end >= {f}"),
			array('10_internal_audit', 'findings.csv', 'finding', "DATE(t.date_creation) <= {t} AND (t.status NOT IN (2, 9) OR DATE(t.date_creation) >= {f})"),
			array('11_improvement', 'nonconformities.csv', 'nc', "DATE(t.date_creation) <= {t} AND (t.status IN (0, 1, 2, 3, 4) OR DATE(t.date_creation) >= {f})"),
			array('11_improvement', 'actions.csv', 'action', "DATE(t.date_creation) <= {t} AND (t.date_due >= {f} OR t.status IN (0, 1))"),
			array('12_management_review', 'mreviews.csv', 'mreview', "t.date_review >= {f} AND t.date_review <= {t}"),
			array('13_ai', 'ai_systems.csv', 'aisystem', ''), array('13_ai', 'aiimpacts.csv', 'aiia', ''),
		);
	}

	/**
	 * Rough number of files, to decide between building now and queueing.
	 *
	 * @param  DoliDB            $db  Database
	 * @param  BeezicmsExportPkg $job Package request
	 * @return int
	 */
	public static function estimateFiles(DoliDB $db, BeezicmsExportPkg $job): int
	{
		$n = 40;
		if ($job->options()['files']) {
			$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."ecm_files WHERE filepath LIKE 'beezicms/docs/%' AND entity IN (".getEntity('beezicms_doc').")");
			$o = $r ? $db->fetch_object($r) : null;
			$n += $o ? (int) $o->n : 0;
		}
		return $n;
	}

	/**
	 * Tag filter: records tagged with the standard, or untagged (shared).
	 *
	 * @param  DoliDB $db      Database
	 * @param  string $element Element of the object
	 * @param  int    $std     Standard id, 0 for all
	 * @return string          SQL starting with AND, or ''
	 */
	private static function tagWhere(DoliDB $db, string $element, int $std): string
	{
		if ($std <= 0) {
			return '';
		}
		$base = "FROM ".MAIN_DB_PREFIX."beezicms_record_standard rs WHERE rs.object_type = '".$db->escape($element)."' AND rs.object_id = t.rowid";
		return " AND (NOT EXISTS (SELECT 1 ".$base.") OR EXISTS (SELECT 1 ".$base." AND rs.fk_standard = ".(int) $std."))";
	}

	/**
	 * CSV of one register: the declared fields and the reference, status, without the private note unless asked, and without the
	 * personal columns of training and HR records unless asked. User fields are written as logins, dates as ISO 8601.
	 *
	 * @param  DoliDB            $db   Database
	 * @param  string            $slug Register
	 * @param  string            $cond Extra condition on t (already with the dates)
	 * @param  int               $std  Standard id, 0 for all
	 * @param  array<string,bool> $opt Options
	 * @return string                  CSV (UTF-8), or '' when the register has no rows
	 */
	public static function registerCsv(DoliDB $db, string $slug, string $cond, int $std, array $opt): string
	{
		$obj = BeezicmsRegistry::make($slug, $db);
		if ($obj === null) {
			return '';
		}
		$skip = array('rowid', 'entity', 'tms', 'import_key', 'last_main_doc', 'model_pdf', 'fk_user_modif', 'date_creation', 'fk_user_creat', 'self_approval_justification');
		if (empty($opt['private_notes'])) {
			$skip[] = 'note_private';
		}
		if (empty($opt['personal'])) {
			$skip = array_merge($skip, self::PERSONAL[$slug] ?? array());
		}
		$cols = array('ref', 'status');
		foreach ($obj->fields as $name => $def) {
			if (!in_array($name, $skip, true) && !in_array($name, $cols, true) && $name !== 'note_public') {
				$cols[] = $name;
			}
		}
		if ($obj->refPrefix === '') {
			$cols = array_values(array_diff($cols, array('ref')));
		}
		$sql = "SELECT t.* FROM ".MAIN_DB_PREFIX.$obj->table_element." t WHERE t.entity IN (".getEntity($obj->element).")".self::tagWhere($db, (string) $obj->element, $std).($cond !== '' ? " AND ".$cond : '')." ORDER BY t.rowid";
		$r = $db->query($sql);
		if (!$r) {
			return '';
		}
		$users = array();
		$h = fopen('php://temp', 'r+');
		fputcsv($h, $cols, ',', '"', '\\');
		$n = 0;
		while ($o = $db->fetch_object($r)) {
			$row = array();
			foreach ($cols as $c) {
				$def = $obj->fields[$c] ?? array();
				$v = $o->$c ?? null;
				$type = (string) ($def['type'] ?? '');
				$input = (string) ($def['input'] ?? '');
				if ($v === null || $v === '') {
					$row[] = '';
				} elseif ($input === 'user' && (int) $v > 0) {
					if (!isset($users[(int) $v])) {
						$u = new User($db);
						$users[(int) $v] = $u->fetch((int) $v) > 0 ? (string) $u->login : '#'.(int) $v;
					}
					$row[] = $users[(int) $v];
				} elseif (strpos($type, 'date') === 0) {
					$ts = (int) $db->jdate($v);
					$row[] = $type === 'datetime' ? dol_print_date($ts, '%Y-%m-%dT%H:%M:%S', 'gmt') : dol_print_date($ts, '%Y-%m-%d', 'gmt');
				} else {
					$s = (string) $v;
					$row[] = ($s !== '' && strpos('=+-@', $s[0]) !== false && !is_numeric($s)) ? "'".$s : $s;
				}
			}
			fputcsv($h, $row, ',', '"', '\\');
			$n++;
		}
		rewind($h);
		$csv = (string) stream_get_contents($h);
		fclose($h);
		return $n > 0 ? $csv : '';
	}

	/**
	 * Builds the package of a request: the zip file in the files of the request, then the record is marked ready (or failed).
	 *
	 * @param  DoliDB            $db   Database
	 * @param  User              $user User
	 * @param  BeezicmsExportPkg $job  Package request (queued)
	 * @return bool
	 */
	public static function build(DoliDB $db, $user, BeezicmsExportPkg $job): bool
	{
		global $conf, $langs, $mysoc;
		if ((int) $job->status !== 0 && (int) $job->status !== 3) {
			return false;
		}
		if ((int) $job->status === 3 && $job->requeue($user) < 0) {
			return false;
		}
		if ($job->markBuilding($user) < 0) {
			return false;
		}
		$tmp = BeezicmsFiles::root().'/temp/export_'.(int) $job->id;
		try {
			dol_delete_dir_recursive($tmp);
			dol_mkdir($tmp);
			$files = self::collect($db, $user, $job, $tmp);
			$std = (int) $job->fk_standard;
			$code = 'all';
			if ($std > 0) {
				$r = $db->query("SELECT code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".$std);
				$s = $r ? $db->fetch_object($r) : null;
				$code = $s ? $s->code.'-'.$s->edition : 'standard';
			}
			$name = dol_sanitizeFileName($job->ref.'_'.$code.'_'.dol_print_date((int) $job->date_from, '%Y-%m-%d').'_'.dol_print_date((int) $job->date_to, '%Y-%m-%d')).'.zip';
			$dir = BeezicmsFiles::dirOf($job);
			dol_mkdir($dir);
			$zip = $dir.'/'.$name;
			if (is_file($zip)) {
				@unlink($zip);
			}
			if (dol_compress_dir($tmp, $zip, 'zip') < 0 || !is_file($zip)) {
				throw new RuntimeException('Zip could not be written');
			}
			$anchor = $files['anchor'];
			$job->markReady($user, $name, (int) filesize($zip), (string) hash_file('sha256', $zip), (int) $anchor['seq'], (string) $anchor['hash']);
			dol_delete_dir_recursive($tmp);
			return true;
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			dol_delete_dir_recursive($tmp);
			$job->markFailed($user, $e->getMessage());
			return false;
		}
	}

	/**
	 * Writes every file of the package into the temporary folder, then the manifest and the sums.
	 *
	 * @param  DoliDB            $db   Database
	 * @param  User              $user User
	 * @param  BeezicmsExportPkg $job  Request
	 * @param  string            $tmp  Temporary folder
	 * @return array{anchor:array{seq:int,hash:string,short:string}} Anchor used
	 */
	private static function collect(DoliDB $db, $user, BeezicmsExportPkg $job, string $tmp): array
	{
		global $conf, $langs, $mysoc;
		$opt = $job->options();
		$std = (int) $job->fk_standard;
		$from = (int) $job->date_from;
		$to = (int) $job->date_to;
		$f = "'".$db->idate($from)."'";
		$t = "'".$db->idate($to)."'";
		$trail = new BeezicmsAuditTrail($db);
		$anchor = $trail->anchor();
		$put = static function (string $rel, string $content) use ($tmp): void {
			$path = $tmp.'/'.$rel;
			dol_mkdir(dirname($path));
			file_put_contents($path, $content);
		};
		$optBool = array('private_notes' => $opt['private_notes'], 'personal' => $opt['personal']);
		$have = array();
		foreach (self::plan() as $p) {
			if ($p[2] === 'aisystem' || $p[2] === 'aiia') {
				$aiStd = true;
				if ($std > 0) {
					$r = $db->query("SELECT has_ai_features AS n FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".$std);
					$o = $r ? $db->fetch_object($r) : null;
					$aiStd = $o && (int) $o->n === 1;
				}
				if (!$aiStd) {
					continue;
				}
			}
			$cond = str_replace(array('{f}', '{t}'), array($f, $t), $p[3]);
			$csv = self::registerCsv($db, $p[2], $cond, $std, $optBool);
			if ($csv !== '') {
				$put($p[0].'/'.$p[1], $csv);
				$have[$p[2]] = $p[0].'/'.$p[1];
			}
		}
		// Measurements of the objectives in the range
		$r = $db->query("SELECT m.date_measure, o.ref AS objective, m.value, m.rag, m.comment FROM ".MAIN_DB_PREFIX."beezicms_measurement m JOIN ".MAIN_DB_PREFIX."beezicms_objective o ON o.rowid = m.fk_objective WHERE m.entity IN (".getEntity('beezicms_measurement').") AND m.date_measure >= ".$f." AND m.date_measure <= ".$t." ORDER BY m.date_measure, m.rowid");
		$h = fopen('php://temp', 'r+');
		fputcsv($h, array('date', 'objective', 'value', 'status', 'comment'), ',', '"', '\\');
		$n = 0;
		while ($r && ($o = $db->fetch_object($r))) {
			fputcsv($h, array(dol_print_date((int) $db->jdate($o->date_measure), '%Y-%m-%d', 'gmt'), $o->objective, $o->value, $o->rag, $o->comment), ',', '"', '\\');
			$n++;
		}
		rewind($h);
		if ($n > 0) {
			$put('05_objectives/measurements.csv', (string) stream_get_contents($h));
		}
		fclose($h);
		// Acknowledgements of the documents in the range
		$r = $db->query("SELECT d.ref AS docref, v.version_label, u.login, a.date_ack, a.method, a.comment FROM ".MAIN_DB_PREFIX."beezicms_ack a JOIN ".MAIN_DB_PREFIX."beezicms_docversion v ON v.rowid = a.fk_docversion JOIN ".MAIN_DB_PREFIX."beezicms_doc d ON d.rowid = v.fk_doc LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = a.fk_user WHERE a.entity IN (".getEntity('beezicms_ack').") AND DATE(a.date_ack) >= ".$f." AND DATE(a.date_ack) <= ".$t.str_replace('t.rowid', 'd.rowid', self::tagWhere($db, 'beezicms_doc', $std))." ORDER BY a.date_ack, a.rowid");
		$h = fopen('php://temp', 'r+');
		fputcsv($h, array('document', 'version', 'user', 'date', 'method', 'comment'), ',', '"', '\\');
		$n = 0;
		while ($r && ($o = $db->fetch_object($r))) {
			fputcsv($h, array($o->docref, $o->version_label, $o->login, dol_print_date((int) $db->jdate($o->date_ack), '%Y-%m-%dT%H:%M:%S', 'gmt'), $o->method, $o->comment), ',', '"', '\\');
			$n++;
		}
		rewind($h);
		if ($n > 0) {
			$put('06_people/acknowledgements.csv', (string) stream_get_contents($h));
		}
		fclose($h);
		// Risk method (scales and bands)
		$h = fopen('php://temp', 'r+');
		fputcsv($h, array('scale', 'code', 'label', 'value'), ',', '"', '\\');
		foreach (array('likelihood', 'impact', 'risklevel') as $dict) {
			$r = $db->query("SELECT code, label, ".($dict === 'risklevel' ? "'' AS value" : "value")." FROM ".MAIN_DB_PREFIX."c_beezicms_".$dict." WHERE active = 1 AND entity IN (0, ".(int) $conf->entity.") ORDER BY position");
			while ($r && ($o = $db->fetch_object($r))) {
				fputcsv($h, array($dict, $o->code, $o->label, $o->value), ',', '"', '\\');
			}
		}
		rewind($h);
		$put('03_risk/method.csv', (string) stream_get_contents($h));
		fclose($h);
		// PDFs of the registers and of the approved documents
		$pdf = BeezicmsPdf::generate($db, $user, 'riskregister', null);
		if ($pdf !== null) {
			$put('03_risk/risk_register.pdf', $pdf);
		}
		$pdf = BeezicmsPdf::generate($db, $user, 'docregister', null);
		if ($pdf !== null) {
			$put('02_documented_information/register.pdf', $pdf);
		}
		$pdf = BeezicmsPdf::generate($db, $user, 'legal', null);
		if ($pdf !== null) {
			$put('08_legal/legal_register.pdf', $pdf);
		}
		self::objectPdfs($db, $user, $job, $put, $f, $t, $std);
		// Files of the documents in force
		if ($opt['files']) {
			self::documentFiles($db, $put, $tmp, $t, $std);
		}
		// Evidence index
		$put('90_evidence_index/evidence_links.csv', self::evidenceCsv($db, $std));
		$put('90_evidence_index/index.html', self::indexHtml($db, $std, $have));
		// Official text only when the setting and the licence allow it
		if (getDolGlobalInt('BEEZICMS_EXPORT_OFFICIAL_TEXT', 0) === 1) {
			$h = fopen('php://temp', 'r+');
			fputcsv($h, array('requirement', 'licence_holder', 'licence_reference', 'text'), ',', '"', '\\');
			$r = $db->query("SELECT q.req_key, x.licence_holder, x.licence_reference, x.official_text_private FROM ".MAIN_DB_PREFIX."beezicms_requirement_text x JOIN ".MAIN_DB_PREFIX."beezicms_requirement q ON q.rowid = x.fk_requirement WHERE x.verified_by IS NOT NULL AND x.entity IN (".getEntity('beezicms_requirement_text').")");
			while ($r && ($o = $db->fetch_object($r))) {
				fputcsv($h, array($o->req_key, $o->licence_holder, $o->licence_reference, $o->official_text_private), ',', '"', '\\');
			}
			rewind($h);
			$put('90_evidence_index/official_text.csv', (string) stream_get_contents($h));
			fclose($h);
		}
		// Audit trail of the range
		if ($opt['trail']) {
			$h = fopen('php://temp', 'r+');
			fputcsv($h, array('seq', 'date_utc', 'event', 'object_type', 'object_ref', 'user', 'origin', 'reason', 'diff', 'row_hash'), ',', '"', '\\');
			$r = $db->query("SELECT seq, date_event_utc, event_code, object_type, object_ref, user_login, origin, reason, diff_json, row_hash FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND date_event_utc >= '".$db->escape(dol_print_date($from, '%Y-%m-%d', 'gmt'))." 00:00:00' AND date_event_utc <= '".$db->escape(dol_print_date($to, '%Y-%m-%d', 'gmt'))." 23:59:59' ORDER BY seq");
			while ($r && ($o = $db->fetch_object($r))) {
				$diff = (string) $o->diff_json;
				if (!$opt['private_notes'] && strpos($diff, 'note_private') !== false) {
					$diff = '[note_private left out]';
				}
				if (!$opt['personal'] && in_array((string) $o->object_type, array('beezicms_hr_check', 'beezicms_competence', 'beezicms_training', 'beezicms_training_user'), true)) {
					$diff = '[personal data left out]';
				}
				fputcsv($h, array($o->seq, $o->date_event_utc, $o->event_code, $o->object_type, $o->object_ref, $o->user_login, $o->origin, $o->reason, $diff, $o->row_hash), ',', '"', '\\');
			}
			rewind($h);
			$put('99_audit_trail/audittrail.csv', (string) stream_get_contents($h));
			fclose($h);
			$v = $trail->verify(null, false);
			$put('99_audit_trail/chain_check.txt', "chain valid: ".($v['valid'] ? 'yes' : 'no')."\nrows checked: ".$v['count']."\nfirst broken seq: ".($v['broken_seq'] ?? 'none')."\nreason: ".$v['reason']."\nanchor seq: ".$anchor['seq']."\nanchor hash: ".$anchor['hash']."\n");
		}
		// Assistant chat logs, only when the request asks for them (default: no)
		if ($opt['chat']) {
			$h = fopen('php://temp', 'r+');
			fputcsv($h, array('date_utc', 'user', 'object_type', 'object_id', 'model', 'messages'), ',', '"', '\\');
			$r = $db->query("SELECT c.date_creation, u.login, c.object_type, c.object_id, c.model, c.messages FROM ".MAIN_DB_PREFIX."beezicms_aichat c LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid = c.fk_user WHERE c.entity IN (".getEntity('beezicms_aichat').") AND DATE(c.date_creation) >= ".$f." AND DATE(c.date_creation) <= ".$t." ORDER BY c.rowid");
			while ($r && ($o = $db->fetch_object($r))) {
				fputcsv($h, array($o->date_creation, $o->login, $o->object_type, $o->object_id, $o->model, $o->messages), ',', '"', '\\');
			}
			rewind($h);
			$put('99_audit_trail/assistant_chat.csv', (string) stream_get_contents($h));
			fclose($h);
		}
		// README, manifest and sums
		$std_label = 'all active standards';
		if ($std > 0) {
			$r = $db->query("SELECT code, edition FROM ".MAIN_DB_PREFIX."beezicms_standard WHERE rowid = ".$std);
			$s = $r ? $db->fetch_object($r) : null;
			$std_label = $s ? $s->code.' '.$s->edition : 'standard '.$std;
		}
		$put('README.txt', self::readme($job, $std_label, $user, $anchor));
		$list = array();
		$all = dol_dir_list($tmp, 'files', 1, '', null, 'name', SORT_ASC, 0, 1);
		foreach ($all as $fi) {
			$rel = ltrim(str_replace($tmp, '', (string) $fi['fullname']), '/');
			$list[$rel] = array('sha256' => (string) hash_file('sha256', (string) $fi['fullname']), 'size' => (int) $fi['size']);
		}
		ksort($list);
		$manifest = array('package' => $job->ref, 'standard' => $std_label, 'date_from' => dol_print_date($from, '%Y-%m-%d', 'gmt'), 'date_to' => dol_print_date($to, '%Y-%m-%d', 'gmt'),
			'generated_utc' => dol_print_date(dol_now(), '%Y-%m-%dT%H:%M:%SZ', 'gmt'), 'generated_by' => (string) $user->login, 'options' => $opt,
			'anchor' => array('seq' => $anchor['seq'], 'row_hash' => $anchor['hash']), 'files' => array());
		foreach ($list as $rel => $info) {
			$manifest['files'][] = array('path' => $rel, 'sha256' => $info['sha256'], 'size' => $info['size']);
		}
		$put('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
		$list['manifest.json'] = array('sha256' => (string) hash_file('sha256', $tmp.'/manifest.json'), 'size' => 0);
		ksort($list);
		$sums = '';
		foreach ($list as $rel => $info) {
			$sums .= $info['sha256'].'  '.$rel."\n";
		}
		$put('SHA256SUMS.txt', $sums);
		return array('anchor' => $anchor);
	}

	/**
	 * PDFs of the approved SoA versions (in the range, plus the one in force at its start), audit reports, management review
	 * minutes and AI impact assessments.
	 *
	 * @param  DoliDB            $db   Database
	 * @param  User              $user User
	 * @param  BeezicmsExportPkg $job  Request
	 * @param  callable          $put  Writer (relative path, content)
	 * @param  string            $f    First day, SQL quoted
	 * @param  string            $t    Last day, SQL quoted
	 * @param  int               $std  Standard id
	 * @return void
	 */
	private static function objectPdfs(DoliDB $db, $user, BeezicmsExportPkg $job, callable $put, string $f, string $t, int $std): void
	{
		$make = static function (string $slug, string $folder, string $sql, string $suffix = '') use ($db, $user, $put): void {
			$r = $db->query($sql);
			$ids = array();
			while ($r && ($o = $db->fetch_object($r))) {
				$ids[] = (int) $o->rowid;
			}
			foreach ($ids as $id) {
				$obj = BeezicmsRegistry::make($slug, $db);
				if ($obj !== null && $obj->fetch($id) > 0) {
					$bytes = BeezicmsPdf::generate($db, $user, $slug, $obj);
					if ($bytes !== null) {
						$put($folder.'/'.dol_sanitizeFileName((string) $obj->ref).$suffix.'.pdf', $bytes);
					}
				}
			}
		};
		// SoA: approved in the range, plus the latest approved before it, per standard
		$r = $db->query("SELECT rowid, fk_standard, date_approve FROM ".MAIN_DB_PREFIX."beezicms_soa WHERE entity IN (".getEntity('beezicms_soa').") AND status IN (2, 3) AND DATE(date_approve) <= ".$t.($std > 0 ? " AND fk_standard = ".(int) $std : '')." ORDER BY date_approve DESC");
		$take = array();
		$seenBefore = array();
		while ($r && ($o = $db->fetch_object($r))) {
			if (strtotime((string) $o->date_approve) >= strtotime(trim($f, "'"))) {
				$take[] = (int) $o->rowid;
			} elseif (!isset($seenBefore[(int) $o->fk_standard])) {
				$seenBefore[(int) $o->fk_standard] = true;
				$take[] = (int) $o->rowid;
			}
		}
		foreach ($take as $id) {
			$obj = BeezicmsRegistry::make('soa', $db);
			if ($obj !== null && $obj->fetch($id) > 0) {
				$bytes = BeezicmsPdf::generate($db, $user, 'soa', $obj);
				if ($bytes !== null) {
					$put('04_soa/soa_v'.(int) $obj->version.'_'.dol_sanitizeFileName((string) $obj->ref).'.pdf', $bytes);
				}
				$put('04_soa/soa_v'.(int) $obj->version.'_'.dol_sanitizeFileName((string) $obj->ref).'.csv', $obj->toCsv((string) $GLOBALS['langs']->defaultlang));
			}
		}
		$make('audit', '10_internal_audit', "SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_audit WHERE entity IN (".getEntity('beezicms_audit').") AND status IN (3, 4) AND date_planned_start <= ".$t." AND date_planned_end >= ".$f);
		$make('mreview', '12_management_review', "SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_mreview WHERE entity IN (".getEntity('beezicms_mreview').") AND status IN (2, 3) AND date_review >= ".$f." AND date_review <= ".$t);
		$make('aiia', '13_ai', "SELECT rowid FROM ".MAIN_DB_PREFIX."beezicms_aiia WHERE entity IN (".getEntity('beezicms_aiia').") AND status IN (2, 3)");
	}

	/**
	 * Copies the files of the document versions that were in force: every approved or superseded version approved by the end of the range.
	 *
	 * @param  DoliDB   $db  Database
	 * @param  callable $put Writer
	 * @param  string   $tmp Temporary folder
	 * @param  string   $t   Last day, SQL quoted
	 * @param  int      $std Standard id
	 * @return void
	 */
	private static function documentFiles(DoliDB $db, callable $put, string $tmp, string $t, int $std): void
	{
		$files = new BeezicmsFiles($db);
		$tag = str_replace('t.rowid', 'd.rowid', self::tagWhere($db, 'beezicms_doc', $std));
		$r = $db->query("SELECT v.rowid, v.version_label, d.ref AS docref FROM ".MAIN_DB_PREFIX."beezicms_docversion v JOIN ".MAIN_DB_PREFIX."beezicms_doc d ON d.rowid = v.fk_doc WHERE v.entity IN (".getEntity('beezicms_docversion').") AND v.status IN (2, 3) AND DATE(v.date_approve) <= ".$t.$tag);
		$rows = array();
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = $o;
		}
		foreach ($rows as $o) {
			$v = BeezicmsRegistry::make('docversion', $db);
			if ($v === null || $v->fetch((int) $o->rowid) <= 0) {
				continue;
			}
			foreach ($files->listFiles($v) as $fi) {
				$src = BeezicmsFiles::dirOf($v).'/'.$fi['name'];
				if (is_file($src)) {
					$ext = pathinfo((string) $fi['name'], PATHINFO_EXTENSION);
					$put('02_documented_information/files/'.dol_sanitizeFileName((string) $o->docref).'_v'.dol_sanitizeFileName((string) $o->version_label).($ext !== '' ? '.'.$ext : ''), (string) file_get_contents($src));
				}
			}
		}
	}

	/**
	 * @param  DoliDB $db  Database
	 * @param  int    $std Standard id (0 = all)
	 * @return string      CSV of the links that tie records to requirements (default by type and added by hand)
	 */
	private static function evidenceCsv(DoliDB $db, int $std): string
	{
		$h = fopen('php://temp', 'r+');
		fputcsv($h, array('standard', 'requirement', 'object_type', 'object_id', 'mode', 'note'), ',', '"', '\\');
		$where = $std > 0 ? " AND q.fk_standard = ".(int) $std : '';
		$r = $db->query("SELECT s.code, q.req_key, x.object_type, 0 AS object_id, 'default' AS mode, x.note FROM ".MAIN_DB_PREFIX."beezicms_objtype_requirement x JOIN ".MAIN_DB_PREFIX."beezicms_requirement q ON q.rowid = x.fk_requirement JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = q.fk_standard WHERE 1 = 1".$where
			." UNION ALL SELECT s.code, q.req_key, l.object_type, l.object_id, l.link_mode, l.comment FROM ".MAIN_DB_PREFIX."beezicms_evidence_link l JOIN ".MAIN_DB_PREFIX."beezicms_requirement q ON q.rowid = l.fk_requirement JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = q.fk_standard WHERE l.entity IN (".getEntity('beezicms_evidence_link').") AND l.link_mode <> 'excluded'".$where." ORDER BY 1, 2");
		while ($r && ($o = $db->fetch_object($r))) {
			fputcsv($h, array($o->code, $o->req_key, $o->object_type, $o->object_id, $o->mode, $o->note), ',', '"', '\\');
		}
		rewind($h);
		$csv = (string) stream_get_contents($h);
		fclose($h);
		return $csv;
	}

	/**
	 * Static evidence index: requirement, then the registers that evidence it, with relative links, no script, readable offline.
	 *
	 * @param  DoliDB                $db   Database
	 * @param  int                   $std  Standard id (0 = all)
	 * @param  array<string,string>  $have Register slug => file of the package
	 * @return string                      HTML
	 */
	private static function indexHtml(DoliDB $db, int $std, array $have): string
	{
		global $langs;
		$typeFile = array();
		foreach ($have as $slug => $file) {
			$typeFile['beezicms_'.($slug === 'doc' ? 'doc' : $slug)] = $file;
		}
		$locale = (string) $langs->defaultlang;
		$e = static function ($s): string {
			return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
		};
		$html = '<!doctype html><html><head><meta charset="utf-8"><title>Evidence index</title><style>body{font-family:sans-serif;margin:2em}td,th{border:1px solid #ccc;padding:4px 8px;vertical-align:top}table{border-collapse:collapse}</style></head><body><h1>Evidence index</h1><p>'.$e($langs->transnoentitiesnoconv('BeezicmsParaphraseNotice')).'</p><table><tr><th>Standard</th><th>Requirement</th><th>Title</th><th>Evidence</th></tr>';
		$types = array();
		$r = $db->query("SELECT fk_requirement, object_type FROM ".MAIN_DB_PREFIX."beezicms_objtype_requirement");
		while ($r && ($o = $db->fetch_object($r))) {
			$types[(int) $o->fk_requirement][$o->object_type] = true;
		}
		$manual = array();
		$r = $db->query("SELECT fk_requirement, object_type, object_id FROM ".MAIN_DB_PREFIX."beezicms_evidence_link WHERE link_mode = 'manual' AND entity IN (".getEntity('beezicms_evidence_link').")");
		while ($r && ($o = $db->fetch_object($r))) {
			$manual[(int) $o->fk_requirement][] = $o->object_type.' #'.(int) $o->object_id;
		}
		$r = $db->query("SELECT q.rowid, q.req_key, q.title, s.code FROM ".MAIN_DB_PREFIX."beezicms_requirement q JOIN ".MAIN_DB_PREFIX."beezicms_standard s ON s.rowid = q.fk_standard WHERE q.entity = 0 AND q.status <> 9".($std > 0 ? " AND q.fk_standard = ".(int) $std : " AND s.status IN (1, 2)")." ORDER BY s.code, q.position, q.rowid");
		$rows = array();
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = $o;
		}
		foreach ($rows as $q) {
			$ev = array();
			foreach (array_keys($types[(int) $q->rowid] ?? array()) as $ty) {
				$ev[] = isset($typeFile[$ty]) ? '<a href="../'.$e($typeFile[$ty]).'">'.$e($ty).'</a>' : $e($ty);
			}
			foreach ($manual[(int) $q->rowid] ?? array() as $m) {
				$ev[] = $e($m);
			}
			if (!$ev) {
				continue;
			}
			$html .= '<tr><td>'.$e($q->code).'</td><td>'.$e($q->req_key).'</td><td>'.$e(beezicmsRequirementTitle($db, (int) $q->rowid, (string) $q->title, $locale)).'</td><td>'.implode('<br>', $ev).'</td></tr>';
		}
		return $html.'</table></body></html>';
	}

	/**
	 * @param  BeezicmsExportPkg      $job    Request
	 * @param  string                 $label  Standard
	 * @param  User                   $user   User
	 * @param  array{seq:int,hash:string,short:string} $anchor Anchor
	 * @return string
	 */
	private static function readme(BeezicmsExportPkg $job, string $label, $user, array $anchor): string
	{
		global $langs, $mysoc;
		return "BeezICMS evidence package ".$job->ref."\n\n"
			."Organisation: ".(string) $mysoc->name."\n"
			."Standard: ".$label."\n"
			."Period: ".dol_print_date((int) $job->date_from, '%Y-%m-%d', 'gmt')." to ".dol_print_date((int) $job->date_to, '%Y-%m-%d', 'gmt')."\n"
			."Generated: ".dol_print_date(dol_now(), '%Y-%m-%d %H:%M UTC', 'gmt')." by ".(string) $user->login."\n"
			."Audit trail anchor: seq ".$anchor['seq']." hash ".$anchor['hash']."\n\n"
			.$langs->transnoentitiesnoconv('BeezicmsParaphraseNotice')."\n\n"
			."How to verify: unzip the package and run `sha256sum -c SHA256SUMS.txt` in the folder; every line must say OK. manifest.json lists every file with its SHA-256 and size and repeats the audit trail anchor. Compare the anchor with the audit trail of the system (seq and row_hash) to detect a later rewrite of the chain.\n\n"
			."Limit: someone with full control of the server and its configuration could rewrite the whole audit trail chain; the anchors printed here, kept outside the database, are what makes such a rewrite detectable.\n\n"
			."Private notes, personal data of training and HR records, assistant chat logs and official standard text are left out unless the request asked for them (and, for official text, the licence allows it).\n";
	}
}
