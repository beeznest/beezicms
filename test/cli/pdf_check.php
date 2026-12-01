<?php
declare(strict_types=1);

/**
 * \file    test/cli/pdf_check.php
 * \ingroup beezicms
 * \brief   PDF models (spec 8.2): each model builds a valid PDF whose text holds the expected content and whose footer prints the
 *          audit trail anchor; generated files are stored without touching approved or sealed ones. Runs in a transaction rolled back.
 * Usage: php test/cli/pdf_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmspdf.class.php';
require_once __DIR__.'/../../class/beezicmsfiles.class.php';
require_once __DIR__.'/../../class/beezicmsaisystem.class.php';
require_once __DIR__.'/../../class/beezicmsaiia.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$P = MAIN_DB_PREFIX;
$day = 86400;
$today = dol_mktime(12, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'));
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
/** Extracts the text of a PDF with pdftotext. */
$text = static function (string $pdf): string {
	$f = tempnam(sys_get_temp_dir(), 'beezpdf');
	file_put_contents($f, $pdf);
	$out = (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' - 2>/dev/null');
	@unlink($f);
	return (string) preg_replace('/[ \t]*\n[ \t]*/', ' ', preg_replace('/[ \t]+/', ' ', $out));
};
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
$langs = new Translate('', $conf);
$langs->setDefaultLang('en_US');
$langs->loadLangs(array('beezicms@beezicms', 'other', 'admin'));
beezicmsCliBegin();
$anchor = (new BeezicmsAuditTrail($db))->anchor();

// ---- SoA
$std = $count("SELECT rowid AS n FROM ".$P."beezicms_standard WHERE code = 'ISO27001'");
$soa = BeezicmsRegistry::make('soa', $db);
$soa->fk_standard = $std;
$sid = $soa->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'soa', $soa);
beezicmsCliCheck('the SoA model builds a PDF', is_string($pdf) && strpos($pdf, '%PDF') === 0 && strlen($pdf) > 2000);
$t = is_string($pdf) ? $text($pdf) : '';
beezicmsCliCheck('the SoA PDF holds the reference, a control and the paraphrase notice', strpos($t, (string) $soa->ref) !== false && strpos($t, 'A.5.1') !== false && stripos($t, 'paraphras') !== false);
$latest = (new BeezicmsAuditTrail($db))->anchor();
beezicmsCliCheck('the footer prints the audit trail anchor', preg_match('/\b'.$latest['seq'].'\b\s+'.$latest['short'].'/', preg_replace('/\s+/', ' ', $t)) === 1 || strpos(preg_replace('/\s+/', '', $t), (string) $latest['short']) !== false);

// ---- the same content as an editable ODT
$odt = BeezicmsPdf::generate($db, $user, 'soa', $soa, 'odt');
$tmpOdt = tempnam(sys_get_temp_dir(), 'beezchk');
file_put_contents($tmpOdt, (string) $odt);
$z = new ZipArchive();
$zopen = $z->open($tmpOdt) === true;
beezicmsCliCheck('the SoA model also builds an ODT zip with the mimetype first', $zopen && $z->getNameIndex(0) === 'mimetype' && $z->getFromName('mimetype') === 'application/vnd.oasis.opendocument.text');
$cx = $zopen ? (string) $z->getFromName('content.xml') : '';
beezicmsCliCheck('the ODT content is well formed and holds the reference, a control and the anchor', $cx !== '' && @simplexml_load_string($cx) !== false && strpos($cx, (string) $soa->ref) !== false && strpos($cx, 'A.5.1') !== false && strpos($cx, (string) $latest['short']) !== false);
if ($zopen) {
	$z->close();
}
@unlink($tmpOdt);

// ---- stored as a generated file, also when the record is approved
$files = new BeezicmsFiles($db);
$name = dol_sanitizeFileName((string) $soa->ref).'_soa_test.pdf';
beezicmsCliCheck('a generated PDF is stored as a file of the SoA', $files->addGenerated($soa, $user, (string) $pdf, $name) === 1);
$list = $files->listFiles($soa);
beezicmsCliCheck('the file is listed and not sealed yet', count($list) === 1 && $list[0]['name'] === $name && $list[0]['sealed'] === false);
beezicmsCliCheck('the same name is never replaced', $files->addGenerated($soa, $user, 'x', $name) < 0 && $files->error === 'BeezicmsErrorFileSealed');
beezicmsCliCheck('an ODT name is accepted', $files->addGenerated($soa, $user, (string) $odt, dol_sanitizeFileName((string) $soa->ref).'_soa_test.odt') === 1);
beezicmsCliCheck('only a PDF or ODT name is accepted', $files->addGenerated($soa, $user, 'x', 'bad.php') < 0 && $files->error === 'BeezicmsErrorFileName');
$reader = new User($db);
$reader->id = 861;
$reader->rights = new stdClass();
$reader->rights->beezicms = new stdClass();
beezicmsCliCheck('a user without the read right cannot store one', $files->addGenerated($soa, $reader, 'x', 'other.pdf') < 0 && $files->error === 'BeezicmsErrorRights');
beezicmsCliCheck('the generation wrote a trail row with the hash', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_SOA_FILE_GENERATE' AND object_id = ".(int) $sid) === 2);

// ---- audit report
$prog = BeezicmsRegistry::make('auditprog', $db);
$prog->label = 'PDF programme';
$prog->period_start = $today;
$prog->period_end = $today + 100 * $day;
$pid = $prog->create($user);
$aud = BeezicmsRegistry::make('audit', $db);
$aud->fk_auditprog = $pid;
$aud->label = 'PDF audit of the backup process';
$aud->scope = 'Backup and restore of the hosting platform';
$aud->date_planned_start = $today + $day;
$aud->date_planned_end = $today + 2 * $day;
$aud->fk_user_lead = 1;
$aud->create($user);
$aud->generateChecklist($user, 'clauses', array('standard' => 'HS', 'key' => '9.2'));
$pdf = BeezicmsPdf::generate($db, $user, 'audit', $aud);
$t = is_string($pdf) ? $text($pdf) : '';
beezicmsCliCheck('the audit report holds the scope, the checklist and the reference', is_string($pdf) && strpos($pdf, '%PDF') === 0 && strpos($t, 'Backup and restore') !== false && strpos($t, '9.2.1') !== false && strpos($t, (string) $aud->ref) !== false);

// ---- management review
$mr = BeezicmsRegistry::make('mreview', $db);
$mr->label = 'PDF management review';
$mr->date_review = $today + 30 * $day;
$mr->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'mreview', $mr);
$t = is_string($pdf) ? $text($pdf) : '';
beezicmsCliCheck('the management review minutes hold the label and the reference', is_string($pdf) && strpos($pdf, '%PDF') === 0 && strpos($t, 'PDF management review') !== false && strpos($t, (string) $mr->ref) !== false);

// ---- AI impact assessment
$ai = new BeezicmsAiSystem($db);
$ai->label = 'PDF test AI helper';
$ai->fk_user_owner = 1;
$ai->description = 'Generates exercises';
$ai->create($user);
$ia = new BeezicmsAiia($db);
$ia->fk_aisystem = $ai->id;
$ia->affected_parties = 'Learners and teachers';
$ia->impacts_individuals = 'Wrong exercises';
$ia->conclusion = 'Acceptable with review';
$ia->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'aiia', $ia);
$t = is_string($pdf) ? $text($pdf) : '';
beezicmsCliCheck('the AI impact assessment holds the system, the parties and the conclusion', is_string($pdf) && strpos($t, 'PDF test AI helper') !== false && strpos($t, 'Learners and teachers') !== false && strpos($t, 'Acceptable with review') !== false);

// ---- registers
$risk = BeezicmsRegistry::make('risk', $db);
$risk->kind = 'risk';
$risk->label = 'PDF test risk of data loss';
$risk->domain = 'information_security';
$risk->fk_user_owner = 1;
$risk->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'riskregister', null);
beezicmsCliCheck('the risk register PDF lists the risk', is_string($pdf) && strpos($text($pdf), 'PDF test risk of data loss') !== false);
$doc = BeezicmsRegistry::make('doc', $db);
$doc->label = 'PDF test policy';
$doc->doc_type = 'policy';
$doc->fk_user_owner = 1;
$doc->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'docregister', null);
beezicmsCliCheck('the documented information register PDF lists the document', is_string($pdf) && strpos($text($pdf), 'PDF test policy') !== false);
$leg = BeezicmsRegistry::make('legal', $db);
$leg->label = 'PDF test legal requirement';
$leg->req_type = 'law';
$leg->fk_user_owner = 1;
$leg->create($user);
$pdf = BeezicmsPdf::generate($db, $user, 'legal', null);
$t = is_string($pdf) ? $text($pdf) : '';
beezicmsCliCheck('the legal register PDF lists the requirement and says it is not legal advice', strpos($t, 'PDF test legal requirement') !== false && stripos($t, 'legal advice') !== false);
beezicmsCliCheck('an unknown model gives no PDF and an error', BeezicmsPdf::generate($db, $user, 'nonsense', null) === null && $GLOBALS['beezicmsPdfError'] === 'BeezicmsErrorNotFound');

// clean up the generated test file, which the rollback of the database cannot remove
$dir = BeezicmsFiles::dirOf($soa);
foreach ((array) glob($dir.'/*_soa_test.{pdf,odt}', GLOB_BRACE) as $f) {
	@unlink($f);
}
@rmdir($dir);
beezicmsCliFinish();
