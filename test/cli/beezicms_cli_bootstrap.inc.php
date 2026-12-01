<?php
declare(strict_types=1);

/**
 * \file    test/cli/beezicms_cli_bootstrap.inc.php
 * \ingroup beezicms
 * \brief   Shared start of the command-line checks that need Dolibarr: loads it without a login, runs as user 1, counts results.
 *          Each check opens its own transaction with beezicmsCliBegin() and everything is rolled back by beezicmsCliFinish().
 *
 * Usage: php test/cli/<check>.php /path/to/dolibarr/htdocs   (or set DOLIBARR_HTDOCS; DOLIBARR_HOST sets the host name).
 * The module must be enabled and the database reachable. Run on a development instance.
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$beezicmsCliHtdocs = (string) ($argv[1] ?? getenv('DOLIBARR_HTDOCS') ?: '');
if ($beezicmsCliHtdocs === '' || !is_file(rtrim($beezicmsCliHtdocs, '/').'/main.inc.php')) {
	fwrite(STDERR, "Usage: php ".basename((string) $argv[0])." /path/to/dolibarr/htdocs (or set DOLIBARR_HTDOCS)\n");
	exit(2);
}
$beezicmsCliHtdocs = rtrim($beezicmsCliHtdocs, '/');

foreach (array('NOLOGIN', 'NOSESSION', 'NOCSRFCHECK', 'NOREQUIREMENU', 'NOREQUIREHTML', 'NOREQUIREAJAX') as $beezicmsCliConst) {
	define($beezicmsCliConst, 1);
}
$_SERVER['DOCUMENT_ROOT'] = $beezicmsCliHtdocs;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_HOST'] = (string) (getenv('DOLIBARR_HOST') ?: 'localhost');
chdir($beezicmsCliHtdocs);
require $beezicmsCliHtdocs.'/main.inc.php';

require_once __DIR__.'/../../lib/beezicms.lib.php';
beezicmsLoadLangs();

/** @var DoliDB $db */
$user = new User($db);
$user->fetch(1);
$user->loadRights();

$beezicmsCliFailures = 0;

/**
 * Prints one result.
 *
 * @param  string $name Name of the check
 * @param  bool   $ok   Result
 * @return void
 */
function beezicmsCliCheck(string $name, bool $ok): void
{
	global $beezicmsCliFailures;
	print ($ok ? 'PASS ' : 'FAIL ').$name."\n";
	if (!$ok) {
		$beezicmsCliFailures++;
	}
}

/**
 * Starts the transaction of the check.
 *
 * @return void
 */
function beezicmsCliBegin(): void
{
	global $db;
	$db->begin();
}

/**
 * Undoes everything the check did and exits with a status for the shell.
 *
 * @return void
 */
function beezicmsCliFinish(): void
{
	global $db, $beezicmsCliFailures;
	$db->rollback();
	print ($beezicmsCliFailures === 0 ? 'All checks passed' : $beezicmsCliFailures.' check(s) failed')."\n";
	exit($beezicmsCliFailures === 0 ? 0 : 1);
}
