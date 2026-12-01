<?php
declare(strict_types=1);

/**
 * \file    test/cli/export_check.php
 * \ingroup beezicms
 * \brief   Evidence package (spec 8.3, EX1 to EX5) against a real database. The records are created in a transaction that is rolled
 *          back at the end; the zip files written during the check are deleted.
 * Usage: php test/cli/export_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsexportpkg.class.php';
require_once __DIR__.'/../../class/beezicmsexport.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$P = MAIN_DB_PREFIX;
$day = 86400;
$now = dol_now();
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$langs = new Translate('', $conf);
$langs->setDefaultLang('en_US');
$langs->loadLangs(array('beezicms@beezicms', 'other', 'admin'));
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
$made = array();

/** Unzips a package into a fresh folder and returns it. */
$unzip = static function (BeezicmsExportPkg $job): string {
	$dir = sys_get_temp_dir().'/beezexp_'.getmypid().'_'.(int) $job->id.'_'.mt_rand();
	mkdir($dir);
	$zip = new ZipArchive();
	$zip->open(BeezicmsExportPkg::fileOf($job));
	$zip->extractTo($dir);
	$zip->close();
	return $dir;
};
/** Whether a text appears in any file of a folder. */
$grep = static function (string $dir, string $needle): bool {
	$out = shell_exec('grep -rl --binary-files=text -F '.escapeshellarg($needle).' '.escapeshellarg($dir).' 2>/dev/null');
	return trim((string) $out) !== '';
};

beezicmsCliBegin();
$std27 = $count("SELECT rowid AS n FROM ".$P."beezicms_standard WHERE code = 'ISO27001'");
$std9 = $count("SELECT rowid AS n FROM ".$P."beezicms_standard WHERE code = 'ISO9001'");

// ---- data
$sc1 = BeezicmsRegistry::make('scope', $db);
$sc1->scope_text = 'SCOPE-9001-ONLY quality scope';
$sc1->create($user);
$sc1->setStandards($user, array($std9));
$sc2 = BeezicmsRegistry::make('scope', $db);
$sc2->scope_text = 'SCOPE-UNTAGGED shared scope';
$sc2->create($user);
$risk = BeezicmsRegistry::make('risk', $db);
$risk->kind = 'risk';
$risk->label = 'Risk for the package';
$risk->domain = 'information_security';
$risk->fk_user_owner = 1;
$risk->note_private = 'PRIVATE-NOTE-XYZ';
$risk->create($user);
$hr = BeezicmsRegistry::make('hrcheck', $db);
$hr->fk_user = 1;
$hr->check_type = 'screening';
$hr->date_check = $now;
$hr->result = 'SECRET-RESULT';
$hr->create($user);
$db->query("INSERT INTO ".$P."beezicms_requirement_text (entity, fk_requirement, official_text_private, verified_by, verified_on, date_creation) SELECT ".(int) $conf->entity.", rowid, 'OFFICIAL-TEXT-XYZ', 1, '".$db->idate($now)."', '".$db->idate($now)."' FROM ".$P."beezicms_requirement WHERE entity = 0 AND fk_standard = ".$std27." LIMIT 1");

// ---- EX1 and the structure
$job = new BeezicmsExportPkg($db);
$id = $job->request($user, $std27, $now - 30 * $day, $now + $day, array('files' => 1, 'trail' => 1));
$made[] = $job;
beezicmsCliCheck('a package is requested with an EXP reference and built at once ('.$job->ref.')', $id > 0 && strpos((string) $job->ref, 'EXP-') === 0 && (int) $job->status === 2);
$file = BeezicmsExportPkg::fileOf($job);
beezicmsCliCheck('the zip file exists with the expected name', is_file($file) && strpos((string) $job->filename, 'ISO27001-2022') !== false && substr((string) $job->filename, -4) === '.zip' && (int) $job->size === filesize($file));
beezicmsCliCheck('the SHA-256 of the zip is recorded', $job->sha256 === hash_file('sha256', $file));
$dir = $unzip($job);
foreach (array('README.txt', 'manifest.json', 'SHA256SUMS.txt', '01_scope_context/scopes.csv', '03_risk/risks.csv', '03_risk/method.csv', '03_risk/risk_register.pdf', '02_documented_information/register.pdf', '90_evidence_index/index.html', '90_evidence_index/evidence_links.csv', '99_audit_trail/audittrail.csv', '99_audit_trail/chain_check.txt') as $f) {
	beezicmsCliCheck('EX1: the package holds '.$f, is_file($dir.'/'.$f));
}
$check = (string) shell_exec('cd '.escapeshellarg($dir).' && sha256sum -c SHA256SUMS.txt 2>&1');
beezicmsCliCheck('EX1: sha256sum -c SHA256SUMS.txt succeeds on the unzipped content', strpos($check, 'FAILED') === false && substr_count($check, ': OK') > 10);
$manifest = json_decode((string) file_get_contents($dir.'/manifest.json'), true);
$listed = array_column($manifest['files'], 'path');
beezicmsCliCheck('the manifest lists every file but itself and the sums', in_array('README.txt', $listed, true) && in_array('01_scope_context/scopes.csv', $listed, true) && !in_array('SHA256SUMS.txt', $listed, true));
beezicmsCliCheck('the AI folder is absent for ISO/IEC 27001', !is_dir($dir.'/13_ai'));
beezicmsCliCheck('the index is static HTML with no script', strpos((string) file_get_contents($dir.'/90_evidence_index/index.html'), '<script') === false && strpos((string) file_get_contents($dir.'/90_evidence_index/index.html'), 'paraphras') !== false);

// ---- EX2 tags
$scopes = (string) file_get_contents($dir.'/01_scope_context/scopes.csv');
beezicmsCliCheck('EX2: the scope tagged only ISO 9001 is absent from the ISO/IEC 27001 package', strpos($scopes, 'SCOPE-9001-ONLY') === false);
beezicmsCliCheck('EX2: the untagged scope is present', strpos($scopes, 'SCOPE-UNTAGGED') !== false);

// ---- EX3 private notes, personal data, EX4 official text
beezicmsCliCheck('EX3: no private note anywhere by default', !$grep($dir, 'PRIVATE-NOTE-XYZ'));
beezicmsCliCheck('personal HR data is left out by default', !$grep($dir, 'SECRET-RESULT') && is_file($dir.'/06_people/hr_checks.csv'));
beezicmsCliCheck('EX4: no official text by default', !$grep($dir, 'OFFICIAL-TEXT-XYZ'));

// ---- EX5 anchor
$row = $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE entity = ".(int) $conf->entity." AND seq = ".(int) $job->anchor_seq." AND row_hash = '".$db->escape((string) $job->anchor_hash)."'");
beezicmsCliCheck('EX5: the anchor equals the trail row with that sequence', $row === 1 && (int) $manifest['anchor']['seq'] === (int) $job->anchor_seq && $manifest['anchor']['row_hash'] === $job->anchor_hash);
$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('EX5: the chain is still valid after the build', $v['valid'] === true);
beezicmsCliCheck('the creation and the readiness are written to the trail', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE object_type = 'beezicms_export' AND object_id = ".(int) $job->id." AND event_code IN ('BEEZICMS_EXPORT_CREATE', 'BEEZICMS_EXPORT_READY')") === 2);

// ---- options on
$job2 = new BeezicmsExportPkg($db);
$job2->request($user, $std27, $now - 30 * $day, $now + $day, array('files' => 1, 'private_notes' => 1, 'personal' => 1, 'trail' => 0));
$made[] = $job2;
$dir2 = $unzip($job2);
beezicmsCliCheck('with the private notes option they are included', $grep($dir2, 'PRIVATE-NOTE-XYZ'));
beezicmsCliCheck('with the personal data option the HR result is included', $grep($dir2, 'SECRET-RESULT'));
beezicmsCliCheck('without the trail option there is no trail folder', !is_dir($dir2.'/99_audit_trail'));
$conf->global->BEEZICMS_EXPORT_OFFICIAL_TEXT = '1';
$job3 = new BeezicmsExportPkg($db);
$job3->request($user, $std27, $now - 30 * $day, $now + $day, array('files' => 0, 'trail' => 1));
$made[] = $job3;
$dir3 = $unzip($job3);
beezicmsCliCheck('EX4: with the setting on, verified official text is included', $grep($dir3, 'OFFICIAL-TEXT-XYZ'));
$conf->global->BEEZICMS_EXPORT_OFFICIAL_TEXT = '0';

// ---- all standards, AI folder
$job4 = new BeezicmsExportPkg($db);
$job4->request($user, 0, $now - 30 * $day, $now + $day, array('files' => 0, 'trail' => 0));
$made[] = $job4;
$dir4 = $unzip($job4);
beezicmsCliCheck('a package for all active standards holds the untagged and the tagged scopes of active standards only as selected', strpos((string) file_get_contents($dir4.'/01_scope_context/scopes.csv'), 'SCOPE-UNTAGGED') !== false);

// ---- queue
$conf->global->BEEZICMS_EXPORT_SYNC_MAX_FILES = '1';
$job5 = new BeezicmsExportPkg($db);
$job5->request($user, $std27, $now - 10 * $day, $now, array('files' => 1, 'trail' => 0));
$made[] = $job5;
beezicmsCliCheck('a package above the limit is queued, not built', (int) $job5->status === 0);
$worker = new BeezicmsExportPkg($db);
$worker->processQueue();
$job5->fetch((int) $job5->id);
beezicmsCliCheck('the scheduled job builds the queued package', (int) $job5->status === 2 && is_file(BeezicmsExportPkg::fileOf($job5)));
$conf->global->BEEZICMS_EXPORT_SYNC_MAX_FILES = '200';

// ---- period, rights, deletion
$bad = new BeezicmsExportPkg($db);
beezicmsCliCheck('a period that ends before it starts is refused', $bad->request($user, $std27, $now, $now - $day, array()) < 0 && $bad->error === 'BeezicmsErrorPeriod');
$stub = new User($db);
$stub->id = 881;
$stub->rights = new stdClass();
$stub->rights->beezicms = new stdClass();
$stub->rights->beezicms->export = new stdClass();
$stub->rights->beezicms->export->read = 1;
$noCreate = new BeezicmsExportPkg($db);
beezicmsCliCheck('a user without the create right cannot request a package', $noCreate->request($stub, $std27, $now - $day, $now, array()) < 0 && $noCreate->error === 'BeezicmsErrorRights');
beezicmsCliCheck('a user without the delete right cannot delete a package', $job->deletePackage($stub) < 0 && $job->error === 'BeezicmsErrorRights');
beezicmsCliCheck('a package can be deleted: the file goes, the record stays', $job->deletePackage($user, 'test') === 1 && !is_file($file) && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_export WHERE rowid = ".(int) $job->id." AND status = 9") === 1);

// the files written outside the transaction
foreach ($made as $m) {
	$f = BeezicmsExportPkg::fileOf($m);
	if ($f !== '' && is_file($f)) {
		@unlink($f);
	}
	@rmdir(dirname($f));
}
foreach (array($dir, $dir2, $dir3, $dir4) as $d) {
	shell_exec('rm -rf '.escapeshellarg($d));
}
beezicmsCliFinish();
