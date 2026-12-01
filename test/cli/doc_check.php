<?php
declare(strict_types=1);

/**
 * \file    test/cli/doc_check.php
 * \ingroup beezicms
 * \brief   Documented information register against a real database and file system. Spec acceptance: DI1 (approval seals the files,
 *          freezes the version, supersedes the previous one, the SHA-256 matches), DI2 (one approved version per document), DI6
 *          (external address without a file), sealed files cannot be removed or replaced, tampering is detected, safe file names,
 *          the document.php access rule. Runs in a transaction rolled back; files created are removed at the end.
 * Usage: php test/cli/doc_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsfiles.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX.'beezicms_';
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$trailCount = static function (string $like = '%') use ($count, $P, $conf): int {
	return $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE entity = ".(int) $conf->entity." AND event_code LIKE '".$like."'");
};
$nobody = new User($db);
$nobody->id = 999999;
$nobody->rights = new stdClass();
$tmpDir = DOL_DATA_ROOT.'/beezicms/temp';
dol_mkdir($tmpDir);
$made = array();
$tmpFile = static function (string $content) use ($tmpDir, &$made): string {
	$f = $tmpDir.'/chk'.bin2hex(random_bytes(4)).'.dat';
	file_put_contents($f, $content);
	$made[] = $f;
	return $f;
};
$dirs = array();
$files = new BeezicmsFiles($db);
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';

beezicmsCliBegin();

// ---- the document and its first version
$doc = BeezicmsRegistry::make('doc', $db);
$doc->label = 'Information security policy';
$doc->doc_type = 'policy';
$doc->fk_user_owner = 1;
$docId = $doc->create($user);
beezicmsCliCheck('a document is created in draft with a DOC reference ('.$doc->ref.')', $docId > 0 && (int) $doc->status === 0 && strpos((string) $doc->ref, 'DOC-') === 0);
beezicmsCliCheck('a document in draft cannot yet have a current version', empty($doc->current_version_id));

$v1id = $doc->addVersion($user, '1.0');
$v1 = BeezicmsRegistry::make('docversion', $db);
$v1->fetch($v1id);
$dirs[] = BeezicmsFiles::dirOf($v1);
beezicmsCliCheck('the first version needs no change summary ('.$v1->ref.')', $v1id > 0 && strpos((string) $v1->ref, 'DVR-') === 0 && (int) $v1->status === 0);
beezicmsCliCheck('a version label is unique per document', $doc->addVersion($user, '1.0', 'again') < 0 && $doc->error === 'BeezicmsErrorDocVersionLabelUsed');
beezicmsCliCheck('the second version needs a change summary', $doc->addVersion($user, '1.1') < 0 && $doc->error === 'BeezicmsErrorDocChangeSummary');
beezicmsCliCheck('a document that has versions cannot be deleted', $doc->delete($user, 'x') < 0 && $doc->error === 'BeezicmsErrorDocHasVersions');

// ---- files: safe names, size, trail
beezicmsCliCheck('a version without file or address cannot go to review', $v1->submit($user) < 0 && $v1->error === 'BeezicmsErrorDocNoContent');
$t = $trailCount('BEEZICMS_DOCVERSION_FILE_%');
$content1 = "Policy v1.0\nThe information security policy of BeezNest.\n";
beezicmsCliCheck('a file is added to a draft version', $files->add($v1, $user, $tmpFile($content1), 'Policy v1.0.txt', 'ui', false) === 1);
beezicmsCliCheck('the upload is in the trail with its SHA-256', $trailCount('BEEZICMS_DOCVERSION_FILE_%') === $t + 1 && $count("SELECT COUNT(*) AS n FROM ".$P."audittrail WHERE event_code = 'BEEZICMS_DOCVERSION_FILE_ADD' AND diff_json LIKE '%".hash('sha256', $content1)."%'") === 1);
beezicmsCliCheck('a php file name is refused', $files->add($v1, $user, $tmpFile('<?php echo 1;'), 'shell.php', 'ui', false) < 0 && $files->error === 'BeezicmsErrorFileName');
beezicmsCliCheck('a hidden file name is refused', $files->add($v1, $user, $tmpFile('x'), '.htaccess', 'ui', false) < 0);
beezicmsCliCheck('a path in the file name is reduced to the name', $files->add($v1, $user, $tmpFile('evil'), '../../evil.txt', 'ui', false) === 1 && is_file(BeezicmsFiles::dirOf($v1).'/evil.txt') && !is_file(DOL_DATA_ROOT.'/evil.txt'));
$conf->global->BEEZICMS_MAX_FILE_MB = '1';
beezicmsCliCheck('a file above the size limit is refused', $files->add($v1, $user, $tmpFile(str_repeat('a', 1024 * 1024 + 10)), 'big.txt', 'ui', false) < 0 && $files->error === 'BeezicmsErrorFileSize');
unset($conf->global->BEEZICMS_MAX_FILE_MB);
beezicmsCliCheck('a user without the write right cannot add a file', $files->add($v1, $nobody, $tmpFile('x'), 'x.txt', 'ui', false) < 0 && $files->error === 'BeezicmsErrorRights');
beezicmsCliCheck('an unsealed file can be removed with a reason, and it is logged', $files->remove($v1, $user, 'evil.txt', '') < 0 && $files->remove($v1, $user, 'evil.txt', 'wrong file') === 1 && !is_file(BeezicmsFiles::dirOf($v1).'/evil.txt') && $trailCount('BEEZICMS_DOCVERSION_FILE_REMOVE') >= 1);
$listed = $files->listFiles($v1);
beezicmsCliCheck('the file list shows the file with its hash, not sealed', count($listed) === 1 && $listed[0]['sha256'] === hash('sha256', $content1) && $listed[0]['sealed'] === false && $listed[0]['size'] === strlen($content1));

// ---- DI1: approve seals, freezes, sets the register entry
beezicmsCliCheck('the version goes to review', $v1->submit($user) === 1);
$t = $trailCount();
beezicmsCliCheck('DI1: approving works (self-approval allowed at level 0)', $v1->approve($user, 'Policy v1.0 approved') === 1 && (int) $v1->status === 2);
$seal = $count("SELECT COUNT(*) AS n FROM ".$P."file_seal WHERE object_type = 'beezicms_docversion' AND object_id = ".$v1id." AND sha256 = '".hash('sha256', $content1)."' AND filename = 'Policy v1.0.txt'");
beezicmsCliCheck('DI1: the file is sealed with its SHA-256 and size', $seal === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."file_seal WHERE object_id = ".$v1id." AND object_type = 'beezicms_docversion' AND size = ".strlen($content1)) === 1);
$vv = BeezicmsRegistry::make('docversion', $db);
$vv->fetch($v1id);
beezicmsCliCheck('DI1: the version holds the hash and an effective date', $vv->sha256 === hash('sha256', $content1) && !empty($vv->date_effective));
$d = BeezicmsRegistry::make('doc', $db);
$d->fetch($docId);
beezicmsCliCheck('DI1: the register entry is in force and points to the version', (int) $d->status === 1 && (int) $d->current_version_id === $v1id);
beezicmsCliCheck('DI1: the file on disk still matches the seal', $files->verify($v1) === array() && hash_file('sha256', BeezicmsFiles::dirOf($v1).'/Policy v1.0.txt') === hash('sha256', $content1));
beezicmsCliCheck('a sealed file cannot be removed', $files->remove($v1, $user, 'Policy v1.0.txt', 'oops') < 0 && $files->error === 'BeezicmsErrorFileSealed');
beezicmsCliCheck('a sealed file cannot be replaced', $files->add($v1, $user, $tmpFile('other'), 'Policy v1.0.txt', 'ui', false) < 0 && $files->error === 'BeezicmsErrorFrozen');
$v1->version_label = '9.9';
beezicmsCliCheck('an approved version cannot be edited', $v1->update($user) < 0 && $v1->error === 'BeezicmsErrorFrozen');
beezicmsCliCheck('trail: the seal and the register entry change are recorded', $trailCount('BEEZICMS_DOCVERSION_SEAL') >= 1 && $trailCount('BEEZICMS_DOC_VERSION_IN_FORCE') >= 1);

// ---- tampering is detected
$path = BeezicmsFiles::dirOf($v1).'/Policy v1.0.txt';
file_put_contents($path, $content1.'tampered');
$bad = $files->verify($v1);
beezicmsCliCheck('a changed sealed file is reported', count($bad) === 1 && $bad[0]['problem'] === 'changed');
$t = $trailCount('BEEZICMS_SEAL_CHECK_FAILED');
$files->verifyAll();
beezicmsCliCheck('the daily job records a trail row for it', $trailCount('BEEZICMS_SEAL_CHECK_FAILED') > $t);
file_put_contents($path, $content1);
rename($path, $path.'.bak');
$bad = $files->verify($v1);
beezicmsCliCheck('a missing sealed file is reported', count($bad) === 1 && $bad[0]['problem'] === 'missing');
rename($path.'.bak', $path);
beezicmsCliCheck('after restoring the file the seal is valid again', $files->verify($v1) === array());

// ---- DI2: second version supersedes the first, only one approved
$v2id = $doc->addVersion($user, '1.1', 'Added remote working rules');
$v2 = BeezicmsRegistry::make('docversion', $db);
$v2->fetch($v2id);
$dirs[] = BeezicmsFiles::dirOf($v2);
$content2 = $content1."Remote working rules.\n";
$files->add($v2, $user, $tmpFile($content2), 'Policy v1.1.txt', 'ui', false);
$v2->submit($user);
$v2->approve($user, 'v1.1');
$old = BeezicmsRegistry::make('docversion', $db);
$old->fetch($v1id);
beezicmsCliCheck('DI2: approving 1.1 supersedes 1.0 and keeps exactly one approved version', (int) $v2->status === 2 && (int) $old->status === 3 && $count("SELECT COUNT(*) AS n FROM ".$P."docversion WHERE fk_doc = ".$docId." AND status = 2") === 1);
$d->fetch($docId);
beezicmsCliCheck('the register entry now points to 1.1', (int) $d->current_version_id === $v2id);
beezicmsCliCheck('the superseded version keeps its seal', $files->verify($old) === array() && $files->isSealed($old, 'Policy v1.0.txt'));

// ---- withdrawing the version in force sends the document back to draft
beezicmsCliCheck('withdrawing the version in force', $v2->withdraw($user, 'Found an error') === 1);
$d->fetch($docId);
beezicmsCliCheck('the document is back in draft without a current version', (int) $d->status === 0 && empty($d->current_version_id) && $trailCount('BEEZICMS_DOC_VERSION_WITHDRAWN') === 1);

// ---- DI6: external address, no file
$doc2 = BeezicmsRegistry::make('doc', $db);
$doc2->label = 'Hosting provider security white paper';
$doc2->doc_type = 'external';
$doc2->origin = 'external';
$doc2->fk_user_owner = 1;
$doc2->create($user);
$bad = BeezicmsRegistry::make('docversion', $db);
$bad->fk_doc = $doc2->id;
$bad->version_label = '2026';
$bad->external_uri = 'ftp://example.org/x';
beezicmsCliCheck('an external address must be http or https', $bad->create($user) < 0 && $bad->error === 'BeezicmsErrorBadUri');
$ext = $doc2->addVersion($user, '2026');
$e = BeezicmsRegistry::make('docversion', $db);
$e->fetch($ext);
$e->external_uri = 'https://example.org/whitepaper.pdf';
$e->update($user);
$dirs[] = BeezicmsFiles::dirOf($e);
beezicmsCliCheck('DI6: a version with only an external address can be reviewed and approved', $e->submit($user) === 1 && $e->approve($user, 'ok') === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."file_seal WHERE object_type = 'beezicms_docversion' AND object_id = ".$ext) === 0);

// ---- draft version deletion removes its files
$v3id = $doc2->addVersion($user, '2027', 'Next');
$v3 = BeezicmsRegistry::make('docversion', $db);
$v3->fetch($v3id);
$dirs[] = BeezicmsFiles::dirOf($v3);
$files->add($v3, $user, $tmpFile('draft'), 'draft.txt', 'ui', false);
$dir3 = BeezicmsFiles::dirOf($v3);
beezicmsCliCheck('deleting a draft version removes its files and index rows', $v3->delete($user, 'not needed') === 1 && !is_dir($dir3) && $count("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."ecm_files WHERE filename = 'draft.txt' AND filepath LIKE '%".$v3->ref."'") === 0);

// ---- document.php access rule (modulepart=beezicms, first segment is the right family)
$rel = BeezicmsFiles::relPath($v1, 'Policy v1.0.txt');
$ok = dol_check_secure_access_document('beezicms', $rel, (int) $conf->entity, $user, '', 'read');
$no = dol_check_secure_access_document('beezicms', $rel, (int) $conf->entity, $nobody, '', 'read');
beezicmsCliCheck('document.php lets a user with the docs read right download the file', !empty($ok['accessallowed']) && $ok['original_file'] === BeezicmsFiles::dirOf($v1).'/Policy v1.0.txt');
beezicmsCliCheck('document.php refuses a user without the right', empty($no['accessallowed']));
beezicmsCliCheck('the download address goes through document.php', strpos(BeezicmsFiles::downloadUrl($v1, 'Policy v1.0.txt'), 'document.php?modulepart=beezicms') !== false);

$v = (new BeezicmsAuditTrail($db))->verify(null, false);
beezicmsCliCheck('the trail chain is valid after all these operations ('.$v['count'].' rows)', $v['valid'] === true);

foreach ($made as $f) {
	if (is_file($f)) {
		unlink($f);
	}
}
foreach (array_unique($dirs) as $dir) {
	if ($dir !== '' && is_dir($dir)) {
		dol_delete_dir_recursive($dir);
	}
}
beezicmsCliFinish();
