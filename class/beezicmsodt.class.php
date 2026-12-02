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
 * \file    class/beezicmsodt.class.php
 * \ingroup beezicms
 * \brief   ODT templates (spec 8.2): a document is filled from an .odt template with Dolibarr's own ODF engine (odtphp), the same
 *          substitution conventions ({object_ref}, {mysoc_name}...) and repeating segments ([!-- BEGIN row.lines --]). The values
 *          come from what the PDF model of the document writes (BeezicmsPdf::$captured), so a template always shows the same content
 *          as the PDF. Templates live in DOL_DATA_ROOT/doctemplates/beezicms (setting BEEZICMS_<SLUG>_ADDON_PDF_ODT_PATH); the module
 *          ships defaults in doctemplates/beezicms/ and copies them there when it is enabled, never over an existing file.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}

/**
 * Fills ODT templates.
 */
class BeezicmsOdtTemplate
{
	/** Documents that have an ODT template: PDF model slug => ODT model name (doc_generic_beezicms_<name>_odt) */
	public const MODELS = array('soa' => 'soa', 'riskregister' => 'rtp', 'audit' => 'audit', 'mreview' => 'mreview');

	/**
	 * Directory of the templates of a document.
	 *
	 * @param  string $slug PDF model slug
	 * @return string
	 */
	public static function dir(string $slug): string
	{
		global $conf;
		$default = (empty($conf->entity) || (int) $conf->entity === 1 ? DOL_DATA_ROOT : DOL_DATA_ROOT.'/'.(int) $conf->entity).'/doctemplates/beezicms';
		return rtrim(getDolGlobalString('BEEZICMS_'.strtoupper($slug).'_ADDON_PDF_ODT_PATH', $default), '/');
	}

	/**
	 * @param  string $slug PDF model slug
	 * @return string       Path of the template, or '' when there is none
	 */
	public static function file(string $slug): string
	{
		if (!isset(self::MODELS[$slug])) {
			return '';
		}
		$f = self::dir($slug).'/template_'.$slug.'.odt';
		return is_file($f) ? $f : '';
	}

	/**
	 * Copies the default templates shipped with the module into the template directory, leaving existing files alone.
	 *
	 * @return int Number of files copied
	 */
	public static function installDefaults(): int
	{
		$n = 0;
		$src = dol_buildpath('/beezicms/doctemplates/beezicms', 0);
		foreach (array_keys(self::MODELS) as $slug) {
			$from = $src.'/template_'.$slug.'.odt';
			$dir = self::dir($slug);
			if (is_file($from) && !is_file($dir.'/template_'.$slug.'.odt') && dol_mkdir($dir) >= 0 && @copy($from, $dir.'/template_'.$slug.'.odt')) {
				dolChmod($dir.'/template_'.$slug.'.odt');
				$n++;
			}
		}
		return $n;
	}

	/**
	 * Keys a template can use, for the administration page.
	 *
	 * @return list<string>
	 */
	public static function keys(): array
	{
		return array('{doc_title}', '{object_ref}', '{object_status}', '{object_<field>}', '{mysoc_name}', '{mysoc_address}', '{mysoc_zip}', '{mysoc_town}', '{mysoc_email}', '{current_date}', '{current_user}', '{anchor_seq}', '{anchor_hash}', '{paraphrase_notice}', '{kv1_label} {kv1_value} ...', '{head_c1} {head2_c1} ... (column titles)', '{table1_title} {table2_title} ...', 'row.lines: {line_c1} {line_c2} ...', 'row.lines2: {line2_c1} ...', 'row.sections: {section_title} {section_text}');
	}

	/**
	 * Fills a template with the content the PDF model wrote.
	 *
	 * @param  DoliDB                    $db       Database
	 * @param  User                      $user     User generating
	 * @param  BeezicmsPdf               $p        Builder after the model's build()
	 * @param  BeezicmsCommonObject|null $obj      Object (null for a register)
	 * @param  string                    $template Template path
	 * @return string|null                         ODT content, null on error ($GLOBALS['beezicmsPdfError'])
	 */
	public static function fill(DoliDB $db, $user, BeezicmsPdf $p, $obj, string $template): ?string
	{
		global $langs, $mysoc;
		require_once ODTPHP_PATH.'odf.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$tmpdir = sys_get_temp_dir().'/beezodt'.bin2hex(random_bytes(6));
		dol_mkdir($tmpdir);
		$cap = $p->captured;
		$anchor = (new BeezicmsAuditTrail($db))->anchor();
		$vars = array(
			'doc_title' => $cap['title'], 'object_ref' => $cap['ref'], 'object_status' => $cap['status'],
			'mysoc_name' => (string) $mysoc->name, 'mysoc_address' => (string) $mysoc->address, 'mysoc_zip' => (string) $mysoc->zip, 'mysoc_town' => (string) $mysoc->town, 'mysoc_email' => (string) $mysoc->email,
			'current_date' => dol_print_date(dol_now(), 'dayhour'), 'current_user' => (string) $user->login,
			'anchor_seq' => (string) $anchor['seq'], 'anchor_hash' => (string) $anchor['short'],
			'paraphrase_notice' => $langs->transnoentities('BeezicmsParaphraseNotice'),
		);
		if ($obj) {
			foreach ($obj->fields as $name => $def) {
				$v = $obj->$name ?? null;
				if ($v === null || $v === '' || in_array($name, array('note_private', 'rowid', 'entity'), true)) {
					continue;
				}
				$vars['object_'.$name] = trim(html_entity_decode(strip_tags((string) beezicmsFieldValue($db, $def, $v)), ENT_QUOTES));
			}
			$vars['object_ref'] = $cap['ref'] !== '' ? $cap['ref'] : (string) $obj->ref;
		}
		for ($i = 1; $i <= 12; $i++) {
			$vars['kv'.$i.'_label'] = '';
			$vars['kv'.$i.'_value'] = '';
		}
		$i = 0;
		foreach ($cap['kv'] as $k => $v) {
			$i++;
			$vars['kv'.$i.'_label'] = (string) $k;
			$vars['kv'.$i.'_value'] = (string) $v;
		}
		foreach ($cap['tables'] as $ti => $tb) {
			foreach ($tb['head'] as $ci => $h) {
				$vars['head'.($ti === 0 ? '' : (string) ($ti + 1)).'_c'.($ci + 1)] = $h;
			}
			$vars['table'.($ti + 1).'_title'] = (string) $tb['section'];
		}
		try {
			$odf = new Odf($template, array('PATH_TO_TMP' => $tmpdir, 'ZIP_PROXY' => 'PhpZipProxy', 'DELIMITER_LEFT' => '{', 'DELIMITER_RIGHT' => '}'));
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			dol_delete_dir_recursive($tmpdir);
			$GLOBALS['beezicmsPdfError'] = 'BeezicmsErrorPdf';
			return null;
		}
		foreach ($vars as $k => $v) {
			try {
				$odf->setVars($k, (string) $v, true, 'UTF-8');
			} catch (Throwable $e) {
				// the template does not use this key
			}
		}
		$segments = array();
		foreach ($cap['tables'] as $ti => $tb) {
			$pre = $ti === 0 ? 'line' : 'line'.($ti + 1);
			$rows = array();
			foreach ($tb['rows'] as $row) {
				$r = array();
				foreach ($row as $ci => $c) {
					$r[$pre.'_c'.($ci + 1)] = (string) $c;
				}
				$rows[] = $r;
			}
			$segments[$ti === 0 ? 'lines' : 'lines'.($ti + 1)] = $rows;
		}
		$rows = array();
		foreach ($cap['sections'] as $s) {
			if (trim((string) $s['text']) === '') {
				continue;
			}
			$rows[] = array('section_title' => (string) $s['title'], 'section_text' => (string) $s['text']);
		}
		$segments['sections'] = $rows;
		foreach ($segments as $name => $rows) {
			try {
				$seg = $odf->setSegment($name);
			} catch (Throwable $e) {
				continue; // the template has no such segment
			}
			foreach ($rows as $r) {
				foreach ($r as $k => $v) {
					try {
						$seg->setVars($k, $v, true, 'UTF-8');
					} catch (Throwable $e) {
						// the row of the template does not use this key
					}
				}
				$seg->merge();
			}
			try {
				$odf->mergeSegment($seg);
			} catch (Throwable $e) {
				dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_WARNING);
			}
		}
		$out = $tmpdir.'/out.odt';
		try {
			$odf->saveToDisk($out);
			$bytes = (string) file_get_contents($out);
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			$GLOBALS['beezicmsPdfError'] = 'BeezicmsErrorPdf';
			$bytes = null;
		}
		dol_delete_dir_recursive($tmpdir);
		return $bytes;
	}
}
