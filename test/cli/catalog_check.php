<?php
declare(strict_types=1);

/**
 * \file    test/cli/catalog_check.php
 * \ingroup beezicms
 * \brief   Catalog importer, translation flow and audit trail against a real database, in a transaction rolled back.
 *          Spec acceptance: IMP1 (counts, idempotency), R4 (dry run writes nothing), R2 (changed title writes the trail), R5,
 *          line-numbered refusal of a malformed file, AT3 (tampering is reported), translation rules of AGENTS.md.
 * Usage: php test/cli/catalog_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsimporter.class.php';
require_once __DIR__.'/../../class/beezicmscatalogtranslator.class.php';
require_once __DIR__.'/../../class/beezicmscatalog.class.php';

/** @var DoliDB $db */
/** @var User $user */
$importer = new BeezicmsImporter($db);
$translator = new BeezicmsCatalogTranslator($db);
$trail = new BeezicmsAuditTrail($db);
$catalogDir = dirname(__DIR__, 2).'/catalog';
$scratch = DOL_DATA_ROOT.'/beezicms/temp/check'.bin2hex(random_bytes(4));
dol_mkdir($scratch);

$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$copy = static function () use ($catalogDir, $scratch): void {
	foreach (glob($catalogDir.'/*') as $f) {
		copy($f, $scratch.'/'.basename($f));
	}
};
$P = MAIN_DB_PREFIX.'beezicms_';

beezicmsCliBegin();

// IMP1: the shipped catalog has the expected counts and loading it again changes nothing
$controls27 = $count("SELECT COUNT(*) AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO27001' AND s.edition = '2022' AND r.kind = 'control' AND r.status <> 9");
$controls42 = $count("SELECT COUNT(*) AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'ISO42001' AND s.edition = '2023' AND r.kind = 'control' AND r.status <> 9");
beezicmsCliCheck('ISO/IEC 27001:2022 has 93 controls in the database (found '.$controls27.')', $controls27 === 93);
beezicmsCliCheck('ISO/IEC 42001:2023 has 38 controls in the database (found '.$controls42.')', $controls42 === 38);
$pkg = $importer->loadFromDirectory($catalogDir);
$report = $importer->run($pkg, false, $user, array('input_type' => 'csv'));
$added = 0;
$changed = 0;
foreach ($report['counts'] as $c) {
	$added += $c['added'];
	$changed += $c['changed'];
}
beezicmsCliCheck('re-importing the shipped catalog adds and changes nothing (added '.$added.', changed '.$changed.')', empty($report['errors']) && $added === 0 && $changed === 0);

// R4: a dry run writes nothing. Change one title in a copy of the package.
$copy();
$csv = (string) file_get_contents($scratch.'/requirements_ISO27001_2022.csv');
$csv = str_replace('Scope of the ISMS,', 'Scope of the ISMS (edited),', $csv);
file_put_contents($scratch.'/requirements_ISO27001_2022.csv', $csv);
$edited = $importer->loadFromDirectory($scratch);
$trailBefore = $count("SELECT COUNT(*) AS n FROM ".$P."audittrail");
$dry = $importer->run($edited, true, $user);
beezicmsCliCheck('dry run reports one changed requirement', $dry['counts']['requirement']['changed'] === 1 && $dry['dry_run'] === true);
beezicmsCliCheck('dry run wrote nothing', $count("SELECT COUNT(*) AS n FROM ".$P."requirement WHERE title = 'Scope of the ISMS (edited)'") === 0 && $count("SELECT COUNT(*) AS n FROM ".$P."audittrail") === $trailBefore);

// R2: applying writes the change and one trail row with old and new values
$real = $importer->run($edited, false, $user, array('input_type' => 'csv'));
beezicmsCliCheck('apply updates the title', !empty($real['applied']) && $count("SELECT COUNT(*) AS n FROM ".$P."requirement WHERE title = 'Scope of the ISMS (edited)'") === 1);
$r = $db->query("SELECT diff_json FROM ".$P."audittrail WHERE event_code = 'BEEZICMS_REQUIREMENT_MODIFY' ORDER BY seq DESC".$db->plimit(1));
$o = $r ? $db->fetch_object($r) : null;
beezicmsCliCheck('the trail row holds the old and the new title', $o && strpos((string) $o->diff_json, 'Scope of the ISMS (edited)') !== false && strpos((string) $o->diff_json, '"old":"Scope of the ISMS"') !== false);
$again = $importer->run($edited, false, $user);
beezicmsCliCheck('applying the same file again changes nothing', $again['counts']['requirement']['changed'] === 0 && $again['counts']['requirement']['added'] === 0);

// Malformed file: line-numbered refusal, nothing written
$copy();
$csv = (string) file_get_contents($scratch.'/requirements_ISO27001_2022.csv');
$csv = str_replace('4.1,4,clause,', '4.1,4,chapter,', $csv);
file_put_contents($scratch.'/requirements_ISO27001_2022.csv', $csv);
$bad = $importer->run($importer->loadFromDirectory($scratch), false, $user);
$line = $bad['errors'][0]['line'] ?? 0;
beezicmsCliCheck('a bad kind is refused with a line number (line '.$line.')', !empty($bad['errors']) && $bad['errors'][0]['message'] === 'BeezicmsErrorImportBadKind' && $line > 1 && empty($bad['applied']));

// R5: a row that is not a paraphrase is refused unless the setup allows it
$copy();
$csv = (string) file_get_contents($scratch.'/requirements_ISO27001_2022.csv');
$csv = str_replace('4.2,4,clause,Needs and expectations of interested parties,1,', '4.2,4,clause,Needs and expectations of interested parties,0,', $csv);
file_put_contents($scratch.'/requirements_ISO27001_2022.csv', $csv);
$off = $importer->run($importer->loadFromDirectory($scratch), true, $user);
beezicmsCliCheck('a non-paraphrase row is refused by default (R5)', !empty($off['errors']) && $off['errors'][0]['message'] === 'BeezicmsErrorImportOfficialText');

// Translations through the import columns title_<lang>
$copy();
$csv = (string) file_get_contents($scratch.'/requirements_HS_2022.csv');
$lines = explode("\n", rtrim($csv));
$lines[0] .= ',title_fr_FR';
foreach ($lines as $i => $l) {
	if ($i === 1) {
		$lines[$i] .= ',Contexte de l\'organisme';
	} elseif ($i > 1) {
		$lines[$i] .= ',';
	}
}
file_put_contents($scratch.'/requirements_HS_2022.csv', implode("\n", $lines)."\n");
$tr = $importer->run($importer->loadFromDirectory($scratch), false, $user);
beezicmsCliCheck('a title_fr_FR column creates one translation', !empty($tr['applied']) && $tr['counts']['requirement_i18n']['added'] === 1);
$id = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'HS' AND r.req_key = '4'");
beezicmsCliCheck('the title is shown in French with a fr_BE locale (same language fallback)', beezicmsRequirementTitle($db, $id, 'Context of the organisation', 'fr_BE') === 'Contexte de l\'organisme');
beezicmsCliCheck('another language falls back to English', beezicmsRequirementTitle($db, $id, 'Context of the organisation', 'de_DE') === 'Context of the organisation');
$exported = $importer->exportFiles();
beezicmsCliCheck('the export carries the title_fr_FR column (rule R8)', isset($exported['requirements_HS_2022.csv']) && strpos($exported['requirements_HS_2022.csv'], 'title_fr_FR') !== false && strpos($exported['requirements_HS_2022.csv'], 'Contexte de l\'organisme') !== false);

// A typed translation is protected from import and from AI
beezicmsCliCheck('manual correction is saved', $translator->saveManual($id, 'fr_FR', 'Contexte de l\'entreprise', $user));
$lines = explode("\n", rtrim((string) file_get_contents($scratch.'/requirements_HS_2022.csv')));
$again = $importer->run($importer->loadFromDirectory($scratch), false, $user);
beezicmsCliCheck('import does not overwrite a typed translation', count($again['skipped_reviewed']) === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."requirement_i18n WHERE fk_requirement = ".$id." AND lang = 'fr_FR' AND title = 'Contexte de l\\'entreprise'") === 1);

// AI translation flow with an injected generator (no provider is called)
beezicmsCliCheck('AI translation refuses when the setting is off and no generator is injected', $translator->translate(array(array('id' => $id, 'title' => 'x')), 'nl_NL') === null && $translator->error === 'BeezicmsErrorAiTranslateOff');
$items = array(array('id' => 111, 'title' => 'Leadership'), array('id' => 112, 'title' => 'Planning'));
$good = $translator->translate($items, 'nl_NL', static function (string $text): string {
	return "```json\n{\"1\":\"Leiderschap\",\"2\":\"<b>Planning</b>\"}\n```";
});
beezicmsCliCheck('a valid answer is accepted, markup removed', $good === array(111 => 'Leiderschap', 112 => 'Planning'));
beezicmsCliCheck('the instructions name the language in English and carry the titles only', strpos($translator->lastInstructions, 'into Dutch') !== false && strpos($translator->lastInstructions, 'Leadership') !== false && strpos($translator->lastInstructions, 'official_text') === false);
$badAnswer = $translator->translate($items, 'nl_NL', static function (string $text): string {
	return '{"1":"Leiderschap"}';
});
beezicmsCliCheck('an answer with a missing item is refused as a whole', $badAnswer === null && $translator->error === 'BeezicmsErrorAiTranslateFormat');
$hostile = $translator->translate($items, 'nl_NL', static function (string $text): array {
	return array('message' => 'No http received');
});
beezicmsCliCheck('a service failure is reported, nothing saved', $hostile === null && $translator->error === 'No http received');
$idc = $count("SELECT r.rowid AS n FROM ".$P."requirement r INNER JOIN ".$P."standard s ON s.rowid = r.fk_standard WHERE s.code = 'HS' AND r.req_key = '5'");
$saved = $translator->save(array($idc => 'Leiderschap', $id => 'Context'), 'nl_NL', $user);
beezicmsCliCheck('confirmed translations are saved as machine translations', $saved === 2 && $count("SELECT COUNT(*) AS n FROM ".$P."requirement_i18n WHERE lang = 'nl_NL' AND origin = 'machine' AND reviewed_by IS NULL AND fk_requirement IN (".$id.",".$idc.")") === 2);
beezicmsCliCheck('marking reviewed records the reviewer', $translator->markReviewed($idc, 'nl_NL', $user) && $count("SELECT COUNT(*) AS n FROM ".$P."requirement_i18n WHERE fk_requirement = ".$idc." AND lang = 'nl_NL' AND reviewed_by = ".(int) $user->id) === 1);
$saved2 = $translator->save(array($idc => 'Overschreven'), 'nl_NL', $user);
beezicmsCliCheck('AI save does not overwrite a reviewed translation', $saved2 === 0);

// Audit trail: chain valid, then tampering is reported at the exact seq (AT3)
$v = $trail->verify(null, false);
beezicmsCliCheck('the trail chain is valid after these operations ('.$v['count'].' rows)', $v['valid'] === true);
$r = $db->query("SELECT seq FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." ORDER BY seq DESC".$db->plimit(1, 1));
$o = $r ? $db->fetch_object($r) : null;
$seq = $o ? (int) $o->seq : 0;
$db->query("UPDATE ".$P."audittrail SET object_ref = 'TAMPERED' WHERE entity = ".(int) $conf->entity." AND seq = ".$seq);
$v = $trail->verify(null, false);
beezicmsCliCheck('changing one row is reported at its seq ('.$seq.')', $v['valid'] === false && $v['broken_seq'] === $seq);

dol_delete_dir_recursive($scratch);

// ---- an archive that expands beyond the limit is refused, and nothing is written
$bombDir = sys_get_temp_dir().'/beezbomb'.bin2hex(random_bytes(4));
mkdir($bombDir);
$bombZip = $bombDir.'/b.zip';
$bz = new ZipArchive();
$bz->open($bombZip, ZipArchive::CREATE);
$bz->addFromString('standard.csv', str_repeat('a,b,c'."\n", 600000));
$bz->close();
$conf->global->BEEZICMS_IMPORT_MAX_UNPACKED_MB = '1';
$bp = $importer->loadFromZip($bombZip, $bombDir);
beezicmsCliCheck('a zip that unpacks beyond the limit is refused', ($bp['errors'][0]['message'] ?? '') === 'BeezicmsErrorImportTooBig' && !is_file($bombDir.'/standard.csv'));
$conf->global->BEEZICMS_IMPORT_MAX_UNPACKED_MB = '20';
@unlink($bombZip);
@rmdir($bombDir);

beezicmsCliFinish();
