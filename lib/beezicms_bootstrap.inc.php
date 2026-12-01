<?php
declare(strict_types=1);

/**
 * Load Dolibarr (BeezICMS). The module directory is outside htdocs and reached through a symlink,
 * so a relative include from the real path does not find main.inc.php.
 */

if (defined('DOL_DOCUMENT_ROOT')) {
	require_once __DIR__.'/beezicms.lib.php';
	return;
}

$beezicmsCandidates = array();
if (!empty($_SERVER['DOCUMENT_ROOT'])) {
	$beezicmsCandidates[] = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/').'/main.inc.php';
}
if (!empty($_SERVER['SCRIPT_FILENAME'])) {
	$beezicmsWalk = (string) $_SERVER['SCRIPT_FILENAME'];
	for ($beezicmsI = 0; $beezicmsI < 8; $beezicmsI++) {
		$beezicmsDir = dirname($beezicmsWalk);
		if ($beezicmsDir === $beezicmsWalk) {
			break;
		}
		$beezicmsCandidates[] = $beezicmsDir.'/main.inc.php';
		$beezicmsWalk = $beezicmsDir;
	}
}
$beezicmsWalk = __DIR__;
for ($beezicmsI = 0; $beezicmsI < 8; $beezicmsI++) {
	$beezicmsCandidates[] = $beezicmsWalk.'/main.inc.php';
	$beezicmsParent = dirname($beezicmsWalk);
	if ($beezicmsParent === $beezicmsWalk) {
		break;
	}
	$beezicmsWalk = $beezicmsParent;
}

$beezicmsLoaded = false;
foreach ($beezicmsCandidates as $beezicmsCandidate) {
	if ($beezicmsCandidate !== '' && is_file($beezicmsCandidate)) {
		require $beezicmsCandidate;
		$beezicmsLoaded = true;
		break;
	}
}
if (!$beezicmsLoaded) {
	print 'Include of main fails';
	exit(1);
}
require_once __DIR__.'/beezicms.lib.php';
