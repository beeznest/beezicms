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
 * \file    class/beezicmspdf.class.php
 * \ingroup beezicms
 * \brief   Builder of the PDF documents (spec 8.2): Dolibarr's PDF library (TCPDF), the company header defined in Dolibarr, and a
 *          footer on every page with the reference, version, approval status, generation date and user, the audit trail anchor
 *          and the page number. The models live in core/modules/beezicms/doc/pdf_beezicms_<model>.modules.php.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once __DIR__.'/beezicmsaudittrail.class.php';
require_once __DIR__.'/beezicmsregistry.class.php';

/**
 * Collects content as simple HTML (headings, key/value blocks, tables, notices) and renders it as a PDF.
 */
class BeezicmsPdf
{
	/** @var string Error key of the last failure */
	public $error = '';

	/** @var DoliDB */
	private $db;
	/** @var User */
	private $user;
	/** @var string */
	private $html = '';
	/** @var string */
	private $title = '';
	/** @var string */
	private $footerRef = '';
	/** @var string */
	private $footerStatus = '';

	/**
	 * Model name (the model file) of each document, by object slug or register name.
	 *
	 * @return array<string,string> slug => model
	 */
	public static function models(): array
	{
		return array('soa' => 'soa', 'audit' => 'auditreport', 'mreview' => 'mreview', 'aiia' => 'aiia', 'riskregister' => 'riskregister', 'docregister' => 'docregister', 'legal' => 'legal');
	}

	/**
	 * Builds the PDF of an object or of a whole register with the model of the slug and returns its bytes.
	 *
	 * @param  DoliDB                    $db   Database
	 * @param  User                      $user User
	 * @param  string                    $slug Object slug (soa, audit, mreview, aiia) or register (riskregister, docregister, legal)
	 * @param  BeezicmsCommonObject|null $obj  The object (null for a register)
	 * @param  string                    $format pdf or odt (the same content as an editable document)
	 * @return string|null                     PDF content, or null with the error in $GLOBALS['beezicmsPdfError']
	 */
	public static function generate(DoliDB $db, $user, string $slug, $obj = null, string $format = 'pdf'): ?string
	{
		$GLOBALS['beezicmsPdfError'] = '';
		$models = self::models();
		if (!isset($models[$slug])) {
			$GLOBALS['beezicmsPdfError'] = 'BeezicmsErrorNotFound';
			return null;
		}
		$file = dol_buildpath('/beezicms/core/modules/beezicms/doc/pdf_beezicms_'.$models[$slug].'.modules.php', 0);
		if (!is_file($file)) {
			$GLOBALS['beezicmsPdfError'] = 'BeezicmsErrorNotFound';
			return null;
		}
		require_once $file;
		$class = 'pdf_beezicms_'.$models[$slug];
		$model = new $class($db);
		$p = new self($db, $user);
		try {
			$model->build($p, $obj);
			if ($format === 'odt') {
				require_once __DIR__.'/beezicmsodt.class.php';
				$tpl = BeezicmsOdtTemplate::file($slug);
				return $tpl !== '' ? BeezicmsOdtTemplate::fill($db, $user, $p, $obj, $tpl) : $p->renderOdt();
			}
			return $p->render();
		} catch (Throwable $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			$GLOBALS['beezicmsPdfError'] = 'BeezicmsErrorPdf';
			return null;
		}
	}

	/** @var array{title:string,ref:string,status:string,kv:array<string,string>,tables:list<array{section:string,head:list<string>,rows:list<list<string>>}>,sections:list<array{title:string,text:string}>} What was written, as data, for the ODT templates */
	public $captured = array('title' => '', 'ref' => '', 'status' => '', 'kv' => array(), 'tables' => array(), 'sections' => array());

	/** @var string Title of the section being written */
	private $curSection = '';

	/**
	 * @param DoliDB $db   Database
	 * @param User   $user User generating the document
	 */
	public function __construct(DoliDB $db, $user)
	{
		$this->db = $db;
		$this->user = $user;
	}

	/**
	 * Starts the document.
	 *
	 * @param  string $title  Title (a language key is translated)
	 * @param  string $ref    Reference shown in the footer (with the version)
	 * @param  string $status Approval status shown in the footer
	 * @return void
	 */
	public function open(string $title, string $ref = '', string $status = ''): void
	{
		global $langs;
		$this->title = preg_match('/^Beezicms[A-Za-z_]+$/', $title) === 1 ? $langs->transnoentities($title) : $title;
		$this->footerRef = $ref;
		$this->footerStatus = $status;
		$this->captured['title'] = $this->title;
		$this->captured['ref'] = $ref;
		$this->captured['status'] = $status;
		$this->html = '<h1 style="font-size:16pt">'.dol_escape_htmltag($this->title).'</h1>';
		if ($ref !== '') {
			$this->html .= '<p style="color:#555555">'.dol_escape_htmltag($ref).($status !== '' ? ' - '.dol_escape_htmltag($status) : '').'</p>';
		}
	}

	/**
	 * @param  string $title Heading (a language key is translated)
	 * @return void
	 */
	public function section(string $title): void
	{
		global $langs;
		$title = preg_match('/^Beezicms[A-Za-z_]+$/', $title) === 1 ? $langs->transnoentities($title) : $title;
		$this->curSection = $title;
		$this->captured['sections'][] = array('title' => $title, 'text' => '');
		$this->html .= '<h2 style="font-size:12pt">'.dol_escape_htmltag($title).'</h2>';
	}

	/**
	 * @param  string $text Paragraph (plain text; line breaks are kept)
	 * @return void
	 */
	public function text(string $text): void
	{
		$this->captureText($text);
		$this->html .= '<p>'.dol_escape_htmltag($text, 0, 1).'</p>';
	}

	/**
	 * @param  string $text Text to add to the section being written (for the ODT templates)
	 * @return void
	 */
	private function captureText(string $text): void
	{
		if (!$this->captured['sections']) {
			$this->captured['sections'][] = array('title' => '', 'text' => '');
		}
		$i = count($this->captured['sections']) - 1;
		$this->captured['sections'][$i]['text'] .= ($this->captured['sections'][$i]['text'] === '' ? '' : "\n").$text;
	}

	/**
	 * A notice box (for example the paraphrase notice).
	 *
	 * @param  string $text Plain text
	 * @return void
	 */
	public function notice(string $text): void
	{
		$this->html .= '<p style="color:#7a4b00;border:1px solid #cccccc"><i>'.dol_escape_htmltag($text).'</i></p>';
	}

	/**
	 * @param  array<string,string> $pairs Label => value (plain text)
	 * @return void
	 */
	public function keyValues(array $pairs): void
	{
		foreach ($pairs as $k => $v) {
			if (trim((string) $v) !== '') {
				$this->captured['kv'][(string) $k] = (string) $v;
				$this->captureText($k.': '.$v);
			}
		}
		$this->html .= '<table cellpadding="3" border="0">';
		foreach ($pairs as $k => $v) {
			if (trim((string) $v) === '') {
				continue;
			}
			$this->html .= '<tr><td width="32%"><b>'.dol_escape_htmltag($k).'</b></td><td width="68%">'.dol_escape_htmltag((string) $v, 0, 1).'</td></tr>';
		}
		$this->html .= '</table>';
	}

	/**
	 * Prints the visible fields of an object that have a value, with their labels.
	 *
	 * @param  BeezicmsCommonObject $obj    Object
	 * @param  list<string>         $skip   Fields to leave out
	 * @return void
	 */
	public function objectFields($obj, array $skip = array()): void
	{
		global $langs;
		$pairs = array();
		foreach ($obj->fields as $name => $def) {
			if (in_array($name, $skip, true) || (int) ($def['visible'] ?? 0) === 0 || in_array($name, array('rowid', 'entity', 'ref', 'status', 'note_public', 'note_private', 'date_creation', 'tms', 'fk_user_creat', 'fk_user_modif'), true)) {
				continue;
			}
			$v = $obj->$name ?? null;
			if ($v === null || $v === '') {
				continue;
			}
			$pairs[$langs->transnoentities((string) $def['label'])] = trim(html_entity_decode(strip_tags((string) beezicmsFieldValue($this->db, $def, $v)), ENT_QUOTES));
		}
		$this->keyValues($pairs);
	}

	/**
	 * @param  list<string>        $headers Column titles (plain text)
	 * @param  list<list<string>>  $rows    Rows of plain text cells
	 * @param  list<int>           $widths  Column widths in percent (optional)
	 * @return void
	 */
	public function table(array $headers, array $rows, array $widths = array()): void
	{
		global $langs;
		$this->captured['tables'][] = array('section' => $this->curSection, 'head' => array_map('strval', $headers), 'rows' => array_map(static function ($r) {
			return array_map('strval', $r);
		}, $rows));
		$n = count($headers);
		$w = $widths ?: array_fill(0, $n, (int) floor(100 / max(1, $n)));
		$this->html .= '<table cellpadding="3" border="1" style="font-size:8pt"><thead><tr style="background-color:#e8e8e8">';
		foreach ($headers as $i => $h) {
			$this->html .= '<th width="'.(int) $w[$i].'%"><b>'.dol_escape_htmltag($h).'</b></th>';
		}
		$this->html .= '</tr></thead>';
		foreach ($rows as $row) {
			$this->html .= '<tr nobr="true">';
			foreach ($row as $i => $c) {
				$this->html .= '<td width="'.(int) $w[$i].'%">'.dol_escape_htmltag((string) $c, 0, 1).'</td>';
			}
			$this->html .= '</tr>';
		}
		if (!$rows) {
			$this->html .= '<tr><td colspan="'.$n.'">'.dol_escape_htmltag($langs->transnoentities('NoRecordFound')).'</td></tr>';
		}
		$this->html .= '</table>';
	}

	/**
	 * Renders the same content as an OpenDocument text file (.odt), editable in LibreOffice or Word: headings, paragraphs and tables,
	 * with the reference, status, generation date, user and audit trail anchor at the end. No template is needed.
	 *
	 * @return string ODT content (a zip file)
	 */
	public function renderOdt(): string
	{
		global $langs, $mysoc;
		$prev = libxml_use_internal_errors(true);
		$dom = new DOMDocument();
		$dom->loadHTML('<?xml encoding="UTF-8"><body>'.$this->html.'</body>', LIBXML_NOWARNING | LIBXML_NOERROR);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$e = static function (string $s): string {
			return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
		};
		$body = '<text:p text:style-name="Company">'.$e((string) $mysoc->name).'</text:p>';
		$cell = static function (DOMElement $c, bool $head) use ($e): string {
			return '<table:table-cell table:style-name="Cell" office:value-type="string"><text:p text:style-name="'.($head ? 'CellHead' : 'CellText').'">'.$e(trim((string) preg_replace('/\s+/', ' ', $c->textContent))).'</text:p></table:table-cell>';
		};
		foreach ($dom->getElementsByTagName('body')->item(0)->childNodes as $n) {
			if (!($n instanceof DOMElement)) {
				continue;
			}
			$txt = trim((string) $n->textContent);
			if ($n->tagName === 'h1') {
				$body .= '<text:h text:style-name="Heading1" text:outline-level="1">'.$e($txt).'</text:h>';
			} elseif ($n->tagName === 'h2') {
				$body .= '<text:h text:style-name="Heading2" text:outline-level="2">'.$e($txt).'</text:h>';
			} elseif ($n->tagName === 'p') {
				foreach (preg_split('/\R/', $txt) ?: array() as $line) {
					$body .= '<text:p text:style-name="Text">'.$e($line).'</text:p>';
				}
			} elseif ($n->tagName === 'table') {
				$rows = array();
				foreach ($n->getElementsByTagName('tr') as $tr) {
					$cells = array();
					$head = false;
					foreach ($tr->childNodes as $c) {
						if ($c instanceof DOMElement && in_array($c->tagName, array('td', 'th'), true)) {
							$cells[] = $c;
							$head = $head || $c->tagName === 'th';
						}
					}
					if ($cells) {
						$rows[] = array($cells, $head);
					}
				}
				$cols = 1;
				foreach ($rows as $r) {
					$cols = max($cols, count($r[0]));
				}
				$body .= '<table:table table:name="T'.mt_rand(1000, 9999).'" table:style-name="Table"><table:table-column table:number-columns-repeated="'.$cols.'"/>';
				foreach ($rows as $r) {
					$body .= '<table:table-row>';
					foreach ($r[0] as $c) {
						$body .= $cell($c, $r[1]);
					}
					for ($i = count($r[0]); $i < $cols; $i++) {
						$body .= '<table:table-cell office:value-type="string"><text:p/></table:table-cell>';
					}
					$body .= '</table:table-row>';
				}
				$body .= '</table:table>';
			}
		}
		$anchor = (new BeezicmsAuditTrail($this->db))->anchor();
		$foot = trim($this->footerRef.($this->footerStatus !== '' ? ' - '.$this->footerStatus : '')).' | '.$langs->transnoentities('BeezicmsPdfGeneratedBy', dol_print_date(dol_now(), 'dayhour'), (string) $this->user->login).' | '.$langs->transnoentities('BeezicmsPdfAnchor').' '.$anchor['seq'].' '.$anchor['short'];
		$body .= '<text:p text:style-name="Foot">'.$e($foot).'</text:p>';
		$ns = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0"';
		$styles = '<office:automatic-styles>'
			.'<style:style style:name="Table" style:family="table"><style:table-properties style:width="17cm" table:align="left"/></style:style>'
			.'<style:style style:name="Cell" style:family="table-cell"><style:table-cell-properties fo:padding="0.1cm" fo:border="0.5pt solid #000000"/></style:style>'
			.'<style:style style:name="CellHead" style:family="paragraph"><style:text-properties fo:font-weight="bold" fo:font-size="9pt"/></style:style>'
			.'<style:style style:name="CellText" style:family="paragraph"><style:text-properties fo:font-size="9pt"/></style:style>'
			.'<style:style style:name="Heading1" style:family="paragraph"><style:paragraph-properties fo:margin-top="0.3cm" fo:margin-bottom="0.2cm"/><style:text-properties fo:font-size="18pt" fo:font-weight="bold"/></style:style>'
			.'<style:style style:name="Heading2" style:family="paragraph"><style:paragraph-properties fo:margin-top="0.3cm" fo:margin-bottom="0.1cm"/><style:text-properties fo:font-size="13pt" fo:font-weight="bold"/></style:style>'
			.'<style:style style:name="Text" style:family="paragraph"><style:paragraph-properties fo:margin-bottom="0.15cm"/></style:style>'
			.'<style:style style:name="Company" style:family="paragraph"><style:paragraph-properties fo:text-align="end"/><style:text-properties fo:font-weight="bold"/></style:style>'
			.'<style:style style:name="Foot" style:family="paragraph"><style:paragraph-properties fo:margin-top="0.6cm"/><style:text-properties fo:font-size="7pt" fo:color="#555555"/></style:style>'
			.'</office:automatic-styles>';
		$content = '<?xml version="1.0" encoding="UTF-8"?><office:document-content '.$ns.' office:version="1.2">'.$styles.'<office:body><office:text>'.$body.'</office:text></office:body></office:document-content>';
		$stylesXml = '<?xml version="1.0" encoding="UTF-8"?><office:document-styles '.$ns.' office:version="1.2"><office:styles><style:default-style style:family="paragraph"><style:text-properties fo:font-size="10pt"/></style:default-style></office:styles></office:document-styles>';
		$manifest = '<?xml version="1.0" encoding="UTF-8"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2"><manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/><manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/></manifest:manifest>';
		$tmp = tempnam(sys_get_temp_dir(), 'beezodt');
		$zip = new ZipArchive();
		$zip->open($tmp, ZipArchive::OVERWRITE);
		$zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');
		$zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
		$zip->addFromString('META-INF/manifest.xml', $manifest);
		$zip->addFromString('content.xml', $content);
		$zip->addFromString('styles.xml', $stylesXml);
		$zip->close();
		$bytes = (string) file_get_contents($tmp);
		@unlink($tmp);
		return $bytes;
	}

	/**
	 * Renders the document.
	 *
	 * @return string PDF content
	 */
	public function render(): string
	{
		global $conf, $langs, $mysoc;
		$pdf = pdf_getInstance('A4');
		$font = pdf_getPDFFont($langs);
		$size = pdf_getPDFFontSize($langs);
		$pdf->SetCreator('BeezICMS');
		$pdf->SetAuthor((string) $this->user->login);
		$pdf->SetTitle($this->title);
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetMargins(15, 15, 15);
		$pdf->SetAutoPageBreak(true, 26);
		$pdf->SetFont($font, '', $size);
		$pdf->AddPage();
		// Company header defined in Dolibarr: logo, name, address.
		$y = 15;
		$logo = !empty($mysoc->logo) ? $conf->mycompany->dir_output.'/logos/'.$mysoc->logo : '';
		if ($logo !== '' && is_readable($logo)) {
			$pdf->Image($logo, 15, $y, 0, 14);
		}
		$pdf->SetXY(70, $y);
		$pdf->SetFont($font, 'B', $size + 1);
		$pdf->MultiCell(125, 5, (string) $mysoc->name, 0, 'R');
		$pdf->SetFont($font, '', $size - 2);
		$pdf->SetXY(70, $pdf->GetY());
		$pdf->MultiCell(125, 4, trim(implode(' ', array_filter(array((string) $mysoc->address, (string) $mysoc->zip, (string) $mysoc->town)))), 0, 'R');
		$pdf->SetY(max($pdf->GetY(), $y + 16) + 3);
		$pdf->SetFont($font, '', $size);
		$pdf->writeHTML($this->html, true, false, true, false, '');
		// Footer on every page, now that the number of pages is known.
		$anchor = (new BeezicmsAuditTrail($this->db))->anchor();
		$total = $pdf->getNumPages();
		for ($i = 1; $i <= $total; $i++) {
			$pdf->setPage($i);
			$pdf->SetAutoPageBreak(false, 0);
			$pdf->SetFont($font, '', 7);
			$pdf->SetXY(15, 276);
			$line1 = trim($this->footerRef.($this->footerStatus !== '' ? ' - '.$this->footerStatus : ''));
			$line2 = $langs->transnoentities('BeezicmsPdfGeneratedBy', dol_print_date(dol_now(), 'dayhour'), (string) $this->user->login).' - '.$langs->transnoentities('BeezicmsPdfAnchor').' '.$anchor['seq'].' '.$anchor['short'];
			$pdf->MultiCell(150, 3.5, $line1."\n".$line2, 0, 'L');
			$pdf->SetXY(165, 276);
			$pdf->MultiCell(30, 3.5, $langs->transnoentities('BeezicmsPdfPage', $i, $total), 0, 'R');
		}
		return $pdf->Output('', 'S');
	}
}
