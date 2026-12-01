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
 * \file    class/beezicmsstructureparser.class.php
 * \ingroup beezicms
 * \brief   Structure of a standard read from a file the user owns (spec 4.5, phase 2): NISO STS XML (numbered sections, annexes and annex
 *          controls) or a PDF (best effort, with pdftotext only: no Composer library). Both give the same list of rows, which the
 *          import page shows as an editable preview before anything is written. No text of a standard is kept by the module itself.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}

/**
 * Reads the numbering tree of a standard.
 */
class BeezicmsStructureParser
{
	/**
	 * Row of the preview: key, parent key, kind (clause, control_group, control), title and order.
	 *
	 * @param  string $key    Identifier
	 * @param  string $parent Parent identifier or ''
	 * @param  string $title  Title as read
	 * @param  int    $pos    Position
	 * @return array{key:string,parent:string,kind:string,title:string,position:int}
	 */
	private static function row(string $key, string $parent, string $title, int $pos): array
	{
		return array('key' => $key, 'parent' => $parent, 'kind' => 'clause', 'title' => $title, 'position' => $pos);
	}

	/**
	 * Fixes the kind of every row from its identifier: an Annex A identifier with three parts (A.5.23) is a control, with two parts
	 * (A.5) a control group; everything else is a clause.
	 *
	 * @param  list<array{key:string,parent:string,kind:string,title:string,position:int}> $rows Rows
	 * @return list<array{key:string,parent:string,kind:string,title:string,position:int}>
	 */
	public static function classify(array $rows): array
	{
		foreach ($rows as $i => $r) {
			$parts = explode('.', $r['key']);
			if (preg_match('/^A\.\d+\.\d+/', $r['key'])) {
				$rows[$i]['kind'] = 'control';
			} elseif (preg_match('/^A\.\d+$/', $r['key'])) {
				$rows[$i]['kind'] = 'control_group';
			} else {
				$rows[$i]['kind'] = 'clause';
			}
		}
		return $rows;
	}

	/**
	 * Normalizes a section label into an identifier: "5.2." gives 5.2, "Annex A (normative)" gives A, "A.5.23" stays.
	 *
	 * @param  string $label Label text
	 * @return string        Identifier, or ''
	 */
	public static function normalizeKey(string $label): string
	{
		$label = trim(preg_replace('/\s+/', ' ', $label));
		if (preg_match('/^(?:annex|annexe|anexo)\s+([A-Z])\b/i', $label, $m)) {
			return strtoupper($m[1]);
		}
		$label = rtrim($label, ". \t");
		return preg_match('/^([A-Z]\.)?\d+(\.\d+)*$|^[A-Z]$/', $label) ? $label : '';
	}

	/**
	 * Reads a NISO STS XML file (or the older ISOSTS vocabulary: the compatible parts are read, the rest is reported).
	 *
	 * @param  string $file Path of the XML file
	 * @return array{rows:list<array{key:string,parent:string,kind:string,title:string,position:int}>,warnings:list<string>,error:string}
	 */
	public static function parseSts(string $file): array
	{
		$out = array('rows' => array(), 'warnings' => array(), 'error' => '');
		$xml = (string) @file_get_contents($file);
		if ($xml === '') {
			$out['error'] = 'BeezicmsErrorImportBadUpload';
			return $out;
		}
		if (stripos($xml, '<!ENTITY') !== false) {
			$out['error'] = 'BeezicmsErrorImportXmlEntity';
			return $out;
		}
		$xml = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/is', '', $xml);
		$prev = libxml_use_internal_errors(true);
		$dom = new DOMDocument();
		$ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		if (!$ok || !$dom->documentElement) {
			$out['error'] = 'BeezicmsErrorImportBadXml';
			return $out;
		}
		$pos = 0;
		$seen = array();
		$walk = function (DOMElement $el, string $parent) use (&$walk, &$out, &$pos, &$seen): void {
			foreach ($el->childNodes as $c) {
				if (!($c instanceof DOMElement) || !in_array($c->localName, array('sec', 'app', 'app-group', 'body', 'back'), true)) {
					continue;
				}
				if (in_array($c->localName, array('app-group', 'body', 'back'), true)) {
					$walk($c, $parent);
					continue;
				}
				$label = '';
				$title = '';
				foreach ($c->childNodes as $cc) {
					if ($cc instanceof DOMElement && $cc->localName === 'label' && $label === '') {
						$label = (string) $cc->textContent;
					}
					if ($cc instanceof DOMElement && $cc->localName === 'title' && $title === '') {
						$title = trim((string) preg_replace('/\s+/', ' ', (string) $cc->textContent));
					}
				}
				$key = self::normalizeKey($label);
				if ($key === '') {
					$out['warnings'][] = 'No usable number for a section titled "'.dol_trunc($title, 60).'" (label "'.dol_trunc(trim($label), 30).'"): its content is not imported';
					continue;
				}
				if (isset($seen[$key])) {
					$out['warnings'][] = 'The number '.$key.' appears twice: the second one is ignored';
					continue;
				}
				$seen[$key] = true;
				$pos += 10;
				$out['rows'][] = self::row($key, $parent, $title, $pos);
				$walk($c, $key);
			}
		};
		$walk($dom->documentElement, '');
		$out['rows'] = self::classify($out['rows']);
		if (!$out['rows']) {
			$out['error'] = 'BeezicmsErrorImportNoStructure';
		}
		return $out;
	}

	/**
	 * Whether the system tool pdftotext (poppler-utils) is available.
	 *
	 * @return bool
	 */
	public static function pdfAvailable(): bool
	{
		if (!function_exists('shell_exec') || stripos((string) ini_get('disable_functions'), 'shell_exec') !== false) {
			return false;
		}
		return trim((string) @shell_exec('command -v pdftotext 2>/dev/null')) !== '';
	}

	/**
	 * Best-effort read of a PDF: numbered clause headings (5.2, 6.1.3) and Annex A identifiers (A.5.23). Lines of a table of contents
	 * (dot leaders, page numbers) are skipped and a number is kept once, at its first heading. The result is only a proposal: the
	 * import page always shows it for correction before saving.
	 *
	 * @param  string $file Path of the PDF
	 * @return array{rows:list<array{key:string,parent:string,kind:string,title:string,position:int}>,warnings:list<string>,error:string}
	 */
	public static function parsePdf(string $file): array
	{
		$out = array('rows' => array(), 'warnings' => array(), 'error' => '');
		if (!self::pdfAvailable()) {
			$out['error'] = 'BeezicmsErrorImportNoPdftotext';
			return $out;
		}
		$text = (string) shell_exec('pdftotext -layout '.escapeshellarg($file).' - 2>/dev/null');
		if (trim($text) === '') {
			$out['error'] = 'BeezicmsErrorImportPdfEmpty';
			return $out;
		}
		return self::parseText($text);
	}

	/**
	 * Heading detection on plain text (the part of parsePdf that needs no tool).
	 *
	 * @param  string $text Text of the document
	 * @return array{rows:list<array{key:string,parent:string,kind:string,title:string,position:int}>,warnings:list<string>,error:string}
	 */
	public static function parseText(string $text): array
	{
		$out = array('rows' => array(), 'warnings' => array(), 'error' => '');
		$seen = array();
		$pos = 0;
		foreach (preg_split('/\R/', $text) ?: array() as $line) {
			$line = trim((string) preg_replace('/\s+/', ' ', $line));
			if (!preg_match('/^((?:A\.\d+(?:\.\d+){0,2})|(?:\d{1,2}(?:\.\d+){0,3}))\.?\s+([^\s].{2,180})$/u', $line, $m)) {
				continue;
			}
			$key = $m[1];
			$title = trim($m[2]);
			if (preg_match('/(\.{3,}|…|\s\d{1,3}$)/u', $title) || preg_match('/^\d+$/', $title) || mb_strlen($title) < 3 || !preg_match('/\p{L}/u', $title)) {
				continue;
			}
			if (!preg_match('/^A\./', $key) && (int) explode('.', $key)[0] > 30) {
				continue;
			}
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$parts = explode('.', $key);
			array_pop($parts);
			$parent = implode('.', $parts);
			if ($parent === 'A') {
				$parent = 'A';
			}
			$pos += 10;
			$out['rows'][] = self::row($key, $parent, $title, $pos);
		}
		$keys = array_column($out['rows'], 'key');
		foreach ($out['rows'] as $i => $r) {
			if ($r['parent'] !== '' && !in_array($r['parent'], $keys, true)) {
				$out['warnings'][] = 'Parent '.$r['parent'].' of '.$r['key'].' was not found: check the parent in the preview';
				$out['rows'][$i]['parent'] = '';
			}
		}
		$out['rows'] = self::classify($out['rows']);
		if (!$out['rows']) {
			$out['error'] = 'BeezicmsErrorImportNoStructure';
		}
		return $out;
	}

	/**
	 * Builds the JSON package of the importer from the rows the user confirmed in the preview.
	 *
	 * @param  string                                                                      $code    Standard code
	 * @param  string                                                                      $edition Edition
	 * @param  string                                                                      $label   Label of the standard
	 * @param  list<array{key:string,parent:string,kind:string,title:string,position:int}> $rows    Rows
	 * @param  list<string>                                                                $sameKeys Keys also present in the previous edition (mapped as equivalent)
	 * @param  string                                                                      $prevEdition Previous edition, '' for none
	 * @param  string                                                                      $format  sts, pdf
	 * @param  string                                                                      $titleMode paraphrase (the titles are the user's own words) or official (licensed wording: the importer refuses it unless the setting allows it)
	 * @return array<string,mixed>
	 */
	public static function toPackage(string $code, string $edition, string $label, array $rows, array $sameKeys = array(), string $prevEdition = '', string $format = 'sts', string $titleMode = 'paraphrase'): array
	{
		$reqs = array();
		foreach ($rows as $r) {
			$reqs[] = array('req_key' => $r['key'], 'parent_key' => $r['parent'], 'kind' => $r['kind'], 'title' => $r['title'], 'is_paraphrase' => $titleMode === 'official' ? '0' : '1', 'doc_info' => '', 'soa_line' => $r['kind'] === 'control' ? '1' : '0', 'auditable' => $r['kind'] === 'control_group' ? '0' : '1', 'position' => (string) $r['position']);
		}
		$map = array();
		foreach ($sameKeys as $k) {
			$map[] = array('from_standard' => $code, 'from_edition' => $prevEdition, 'from_key' => $k, 'to_standard' => $code, 'to_edition' => $edition, 'to_key' => $k, 'map_type' => 'equivalent', 'note' => 'same number in both editions, confirmed in the import preview', 'source' => 'import '.$format);
		}
		return array(
			'manifest' => array('catalog_version' => 'import-'.dol_print_date(dol_now(), '%Y-%m-%d'), 'source_format' => $format),
			'standards' => array(array('code' => $code, 'edition' => $edition, 'label' => $label, 'amendments' => '', 'has_soa' => '0', 'has_ai_features' => '0', 'is_pseudo' => '0', 'catalog_version' => 'import-'.dol_print_date(dol_now(), '%Y-%m-%d'))),
			'requirements' => array($code.'|'.$edition => $reqs),
			'mapping' => $map,
			'objtype' => array(),
			'mr_inputs' => array(),
		);
	}
}
