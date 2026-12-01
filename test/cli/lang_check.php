<?php
declare(strict_types=1);

/**
 * \file    test/cli/lang_check.php
 * \ingroup beezicms
 * \brief   Checks the language files of BeezICMS against en_US, which is the source: the same keys, the same
 *          placeholders, no empty value, no duplicate key, no line that is neither a comment nor key=value. Also checks
 *          that every key the code uses is defined in en_US. It does not load Dolibarr.
 *
 * Usage: php test/cli/lang_check.php   (exit 1 when something is wrong)
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$root = dirname(__DIR__, 2);
$failures = 0;

/**
 * @return array{keys:array<string,string>,problems:list<string>}
 */
function beezicmsLangRead(string $file): array
{
	$keys = array();
	$problems = array();
	foreach (file($file, FILE_IGNORE_NEW_LINES) ?: array() as $n => $line) {
		$line = rtrim($line, "\r");
		if (trim($line) === '' || $line[0] === '#') {
			continue;
		}
		if (strpos($line, '=') === false) {
			$problems[] = 'line '.($n + 1).' has no "="';
			continue;
		}
		[$k, $v] = explode('=', $line, 2);
		if (!preg_match('/^[A-Za-z0-9_]+$/', $k)) {
			$problems[] = 'line '.($n + 1).' has a bad key "'.$k.'"';
		}
		if (array_key_exists($k, $keys)) {
			$problems[] = 'duplicate key '.$k;
		}
		if (trim($v) === '') {
			$problems[] = 'empty value for '.$k;
		}
		// Dolibarr runs a value through sprintf() when it has arguments: a stray % raises an error in PHP 8.
		if (preg_match('/%(?!(?:\d+\$)?[sd]|%)/', $v)) {
			$problems[] = 'stray % in '.$k;
		}
		$keys[$k] = $v;
	}
	return array('keys' => $keys, 'problems' => $problems);
}

/**
 * @return list<string> The placeholders of a text, sorted
 */
function beezicmsLangPlaceholders(string $text): array
{
	preg_match_all('/%(?:\d+\$)?[sd]/', $text, $m);
	$out = $m[0];
	sort($out);
	return $out;
}

$source = beezicmsLangRead($root.'/langs/en_US/beezicms.lang');
foreach ($source['problems'] as $p) {
	print "FAIL en_US: $p\n";
	$failures++;
}

$locales = array();
foreach (glob($root.'/langs/*', GLOB_ONLYDIR) ?: array() as $dir) {
	$locale = basename($dir);
	if ($locale === 'en_US' || !is_file($dir.'/beezicms.lang')) {
		continue;
	}
	$locales[] = $locale;
	$lang = beezicmsLangRead($dir.'/beezicms.lang');
	$problems = $lang['problems'];
	$missing = array_diff(array_keys($source['keys']), array_keys($lang['keys']));
	$extra = array_diff(array_keys($lang['keys']), array_keys($source['keys']));
	if ($missing) {
		$problems[] = count($missing).' missing key(s): '.implode(', ', array_slice($missing, 0, 5));
	}
	if ($extra) {
		$problems[] = count($extra).' extra key(s): '.implode(', ', array_slice($extra, 0, 5));
	}
	foreach ($source['keys'] as $k => $v) {
		if (isset($lang['keys'][$k]) && beezicmsLangPlaceholders($v) !== beezicmsLangPlaceholders($lang['keys'][$k])) {
			$problems[] = 'placeholders of '.$k.' differ from en_US';
		}
	}
	if ($problems) {
		print "FAIL $locale: ".implode('; ', array_slice($problems, 0, 6)).(count($problems) > 6 ? ' (+'.(count($problems) - 6).')' : '')."\n";
		$failures++;
	}
}
if ($failures === 0) {
	print 'PASS '.count($locales).' locale(s) match en_US'."\n";
}

// Every key the code uses is defined in en_US. A quoted literal "Beezicms..." is a key (or a prefix when it ends with "_"
// or is followed by a concatenation), wherever it appears: trans(), error keys returned by a class, descriptor labels.
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$missingInCode = array();
$prefixes = array();
foreach ($iterator as $file) {
	$path = $file->getPathname();
	if (substr($path, -4) !== '.php' || strpos($path, '/test/') !== false || strpos($path, '/.git/') !== false) {
		continue;
	}
	$code = (string) file_get_contents($path);
	$code = (string) preg_replace('/\'(objectname|class)\' => \'Beezicms[A-Za-z0-9_]*\'/', "'\\1' => ''", $code); // cron and register class names are not keys
	if (preg_match_all('/\'(Beezicms[A-Za-z0-9_]*)\'(\s*\.)?/', $code, $m, PREG_SET_ORDER)) {
		foreach ($m as $hit) {
			if (!empty($hit[2]) || substr($hit[1], -1) === '_') {
				$prefixes[$hit[1]] = true;
			} elseif (!isset($source['keys'][$hit[1]])) {
				$missingInCode[$hit[1]] = basename($path);
			}
		}
	}
}
foreach (array_keys($prefixes) as $prefix) {
	$n = 0;
	foreach ($source['keys'] as $k => $v) {
		$n += strpos($k, $prefix) === 0 ? 1 : 0;
	}
	if ($n === 0) {
		$missingInCode[$prefix.'*'] = 'dynamic key';
	}
}
// Every register of the registry has its explanations (list, create form, card): they are printed when the "?" button is clicked.
$registry = (string) file_get_contents($root.'/class/beezicmsregistry.class.php');
if (preg_match_all("/'([a-z]+)' => array\\('class'/", $registry, $mm)) {
	foreach ($mm[1] as $slug) {
		foreach (array('list', 'create', 'card') as $part) {
			if (!isset($source['keys']['BeezicmsHelp_'.$slug.'_'.$part])) {
				$missingInCode['BeezicmsHelp_'.$slug.'_'.$part] = 'help of the register '.$slug;
			}
		}
	}
}
foreach ($missingInCode as $k => $where) {
	print "FAIL the code uses $k ($where) and en_US does not define it\n";
	$failures++;
}
if (!$missingInCode) {
	print "PASS every key used by the code is defined in en_US\n";
}
print $failures === 0 ? "All checks passed\n" : $failures." check(s) failed\n";
exit($failures === 0 ? 0 : 1);
