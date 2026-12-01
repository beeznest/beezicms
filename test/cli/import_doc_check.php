<?php
declare(strict_types=1);

/**
 * \file    test/cli/import_doc_check.php
 * \ingroup beezicms
 * \brief   Standards importer, phase 2 (spec 4.5, IMP2, IMP3, IMP5): NISO STS XML and best-effort PDF, with synthetic fixtures written for
 *          the module (numbered clauses and fake Annex A identifiers, no standard wording). Runs in a transaction rolled back.
 * Usage: php test/cli/import_doc_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once __DIR__.'/../../class/beezicmsimporter.class.php';
require_once __DIR__.'/../../class/beezicmsstructureparser.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$P = MAIN_DB_PREFIX;
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$tmp = sys_get_temp_dir().'/beezdoc_'.getmypid();
mkdir($tmp);

// ---- STS fixture (synthetic)
$sts = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<standard>
 <front><title-wrap><title>Synthetic management standard</title></title-wrap></front>
 <body>
  <sec id="s4"><label>4</label><title>Context of the synthetic organisation</title>
   <sec id="s41"><label>4.1</label><title>Understanding things</title><p>Body text that is not imported.</p></sec>
   <sec id="s42"><label>4.2.</label><title>Interested parties</title></sec>
  </sec>
  <sec id="s5"><label>5</label><title>Leadership of the synthetic organisation</title>
   <sec id="s51"><label>5.1</label><title>Commitment</title></sec>
   <sec id="sx"><title>A section without a number</title></sec>
   <sec id="s51b"><label>5.1</label><title>A duplicated number</title></sec>
  </sec>
 </body>
 <back>
  <app-group><app id="aA"><label>Annex A (normative)</label><title>Synthetic controls</title>
   <sec id="a5"><label>A.5</label><title>Organisational synthetic controls</title>
    <sec id="a51"><label>A.5.1</label><title>Synthetic policies</title></sec>
    <sec id="a52"><label>A.5.2</label><title>Synthetic roles</title></sec>
   </sec>
  </app></app-group>
 </back>
</standard>
XML;
file_put_contents($tmp.'/s.xml', $sts);
$r = BeezicmsStructureParser::parseSts($tmp.'/s.xml');
$byKey = array();
foreach ($r['rows'] as $row) {
	$byKey[$row['key']] = $row;
}
beezicmsCliCheck('STS: the numbered sections, the annex and its controls are read', array_map('strval', array_keys($byKey)) === array('4', '4.1', '4.2', '5', '5.1', 'A', 'A.5', 'A.5.1', 'A.5.2'));
beezicmsCliCheck('STS: the parents follow the nesting', $byKey['4.1']['parent'] === '4' && $byKey['4.2']['parent'] === '4' && $byKey['A.5']['parent'] === 'A' && $byKey['A.5.1']['parent'] === 'A.5' && $byKey['4']['parent'] === '');
beezicmsCliCheck('STS: the kinds come from the Annex A numbering', $byKey['4']['kind'] === 'clause' && $byKey['A.5']['kind'] === 'control_group' && $byKey['A.5.1']['kind'] === 'control');
beezicmsCliCheck('STS: a trailing dot is removed from the number', isset($byKey['4.2']));
beezicmsCliCheck('STS: a section without a number and a duplicate are reported, not imported', count($r['warnings']) === 2 && $r['error'] === '');
file_put_contents($tmp.'/bad.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><standard><body/></standard>');
beezicmsCliCheck('STS: a file that declares entities is refused', BeezicmsStructureParser::parseSts($tmp.'/bad.xml')['error'] === 'BeezicmsErrorImportXmlEntity');
file_put_contents($tmp.'/notxml.xml', 'this is not xml <<<');
beezicmsCliCheck('STS: a file that is not XML is refused', BeezicmsStructureParser::parseSts($tmp.'/notxml.xml')['error'] === 'BeezicmsErrorImportBadXml');
file_put_contents($tmp.'/empty.xml', '<standard><body><p>nothing</p></body></standard>');
beezicmsCliCheck('STS: a file with no numbered section gives an error', BeezicmsStructureParser::parseSts($tmp.'/empty.xml')['error'] === 'BeezicmsErrorImportNoStructure');

beezicmsCliBegin();

// ---- IMP2: STS and the equivalent CSV give the same tree
$rowsSts = $r['rows'];
$pkgSts = BeezicmsStructureParser::toPackage('SYNTHSTS', '1', 'Synthetic standard from STS', $rowsSts, array(), '', 'sts');
$csvDir = $tmp.'/csv';
mkdir($csvDir);
file_put_contents($csvDir.'/standard.csv', "code,edition,label,amendments,has_soa,has_ai_features,is_pseudo,catalog_version\nSYNTHCSV,1,Synthetic standard from CSV,,0,0,0,test\n");
$h = fopen($csvDir.'/requirements_SYNTHCSV_1.csv', 'w');
fputcsv($h, array('req_key', 'parent_key', 'kind', 'title', 'is_paraphrase', 'doc_info', 'soa_line', 'auditable', 'position'), ',', '"', '\\');
foreach ($pkgSts['requirements']['SYNTHSTS|1'] as $q) {
	fputcsv($h, array($q['req_key'], $q['parent_key'], $q['kind'], $q['title'], $q['is_paraphrase'], $q['doc_info'], $q['soa_line'], $q['auditable'], $q['position']), ',', '"', '\\');
}
fclose($h);
$imp = new BeezicmsImporter($db);
file_put_contents($tmp.'/pkg.json', json_encode($pkgSts));
$pkgA = $imp->loadFromJson($tmp.'/pkg.json');
$dry = $imp->run($pkgA, true, $user, array('input_type' => 'json'));
beezicmsCliCheck('IMP2: the preview of the STS import has no error and writes nothing', empty($dry['errors']) && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_standard WHERE code = 'SYNTHSTS'") === 0);
$done = $imp->run($pkgA, false, $user, array('input_type' => 'json', 'filename' => 'test'));
beezicmsCliCheck('IMP2: after the confirmation the STS structure is in the catalog', !empty($done['applied']) && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = 'SYNTHSTS'") === 9);
$pkgB = $imp->loadFromDirectory($csvDir);
$imp->run($pkgB, false, $user, array('input_type' => 'csv', 'filename' => 'test'));
$tree = static function (string $code) use ($db, $P): array {
	$out = array();
	$q = $db->query("SELECT q.req_key, p.req_key AS parent_key, q.kind, q.title, q.soa_line, q.auditable, q.position FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard LEFT JOIN ".$P."beezicms_requirement p ON p.rowid = q.fk_parent WHERE s.code = '".$db->escape($code)."' ORDER BY q.position, q.rowid");
	while ($q && ($o = $db->fetch_object($q))) {
		$out[] = array($o->req_key, (string) $o->parent_key, $o->kind, $o->title, (int) $o->soa_line, (int) $o->auditable, (int) $o->position);
	}
	return $out;
};
beezicmsCliCheck('IMP2: the tree from the STS file equals the tree from the equivalent CSV', $tree('SYNTHSTS') === $tree('SYNTHCSV') && count($tree('SYNTHSTS')) === 9);
$again = $imp->run($pkgA, false, $user, array('input_type' => 'json', 'filename' => 'test'));
beezicmsCliCheck('the import is idempotent', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = 'SYNTHSTS'") === 9);

// ---- IMP3: a PDF with numbered headings, a table of contents and fake Annex A identifiers
$pdfObj = pdf_getInstance('A4');
$pdfObj->setPrintHeader(false);
$pdfObj->setPrintFooter(false);
$pdfObj->SetFont('helvetica', '', 10);
$pdfObj->AddPage();
foreach (array('Contents', '4 Context of the synthetic organisation ........ 3', '4.1 Understanding things ........ 3', '5 Leadership ........ 4') as $line) {
	$pdfObj->MultiCell(0, 6, $line, 0, 'L');
}
$pdfObj->AddPage();
foreach (array('4 Context of the synthetic organisation', 'Some body text that is not a heading, with a year 2022 inside.', '4.1 Understanding things', '4.2 Interested parties', '5 Leadership', '5.1 Commitment', 'A.5 Organisational synthetic controls', 'A.5.1 Synthetic policies', 'A.5.2 Synthetic roles', '7.4.2.9.1 Fifth level is not a heading', '12 2022') as $line) {
	$pdfObj->MultiCell(0, 6, $line, 0, 'L');
}
file_put_contents($tmp.'/s.pdf', $pdfObj->Output('', 'S'));
if (BeezicmsStructureParser::pdfAvailable()) {
	$pr = BeezicmsStructureParser::parsePdf($tmp.'/s.pdf');
	$pk = array_column($pr['rows'], 'key');
	beezicmsCliCheck('IMP3: the PDF headings and the Annex A identifiers are found once, the contents lines are skipped', $pk === array('4', '4.1', '4.2', '5', '5.1', 'A.5', 'A.5.1', 'A.5.2'));
	$pm = array();
	foreach ($pr['rows'] as $row) {
		$pm[$row['key']] = $row;
	}
	beezicmsCliCheck('IMP3: the kinds follow the numbering and a missing parent is reported', $pm['A.5.1']['kind'] === 'control' && $pm['A.5']['kind'] === 'control_group' && $pm['4.1']['parent'] === '4' && $pm['A.5']['parent'] === '' && count($pr['warnings']) >= 1);
	// the user corrects an identifier in the preview, then confirms
	$rows = $pr['rows'];
	foreach ($rows as $i => $row) {
		if ($row['key'] === 'A.5.2') {
			$rows[$i]['key'] = 'A.5.9';
		}
	}
	$pkg = BeezicmsStructureParser::toPackage('SYNTHPDF', '1', 'Synthetic standard from PDF', $rows, array(), '', 'pdf');
	file_put_contents($tmp.'/pdf.json', json_encode($pkg));
	$pkgP = $imp->loadFromJson($tmp.'/pdf.json');
	$imp->run($pkgP, true, $user, array('input_type' => 'json'));
	beezicmsCliCheck('IMP3: nothing is saved before the confirmation', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_standard WHERE code = 'SYNTHPDF'") === 0);
	$imp->run($pkgP, false, $user, array('input_type' => 'json', 'filename' => 'test'));
	beezicmsCliCheck('IMP3: the corrected identifier is what is stored', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = 'SYNTHPDF' AND q.req_key = 'A.5.9'") === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = 'SYNTHPDF' AND q.req_key = 'A.5.2'") === 0);
} else {
	beezicmsCliCheck('IMP3: pdftotext is missing, so the PDF path says so and refuses', BeezicmsStructureParser::parsePdf($tmp.'/s.pdf')['error'] === 'BeezicmsErrorImportNoPdftotext');
}
$tx = BeezicmsStructureParser::parseText("5 Leadership\n5.1 Commitment\n99 Not a clause number\nA.8.13 Synthetic backup\n");
beezicmsCliCheck('the heading detector ignores numbers above 30 and finds an Annex A control', array_column($tx['rows'], 'key') === array('5', '5.1', 'A.8.13'));

// ---- IMP5: a second edition is a new standard, the first stays, matching numbers are mapped
$ed2rows = $rowsSts;
$ed2rows[] = array('key' => '9', 'parent' => '', 'kind' => 'clause', 'title' => 'A new clause of edition 2', 'position' => 900);
$same = array();
foreach ($ed2rows as $row) {
	if (isset($byKey[$row['key']])) {
		$same[] = $row['key'];
	}
}
$pkg2 = BeezicmsStructureParser::toPackage('SYNTHSTS', '2', 'Synthetic standard, second edition', $ed2rows, $same, '1', 'sts');
file_put_contents($tmp.'/ed2.json', json_encode($pkg2));
$p2 = $imp->loadFromJson($tmp.'/ed2.json');
$rep2 = $imp->run($p2, false, $user, array('input_type' => 'json', 'filename' => 'test'));
beezicmsCliCheck('IMP5: the second edition is a new standard row and the first edition stays', !empty($rep2['applied']) && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_standard WHERE code = 'SYNTHSTS' AND edition IN ('1', '2')") === 2 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement q JOIN ".$P."beezicms_standard s ON s.rowid = q.fk_standard WHERE s.code = 'SYNTHSTS' AND s.edition = '1'") === 9);
beezicmsCliCheck('IMP5: the matching numbers are mapped between the editions', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_requirement_map m JOIN ".$P."beezicms_requirement f ON f.rowid = m.fk_req_from JOIN ".$P."beezicms_standard fs ON fs.rowid = f.fk_standard WHERE fs.code = 'SYNTHSTS' AND fs.edition = '1'") === 9);
shell_exec('rm -rf '.escapeshellarg($tmp));
beezicmsCliFinish();
