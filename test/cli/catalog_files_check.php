<?php
declare(strict_types=1);

/**
 * \file    test/cli/catalog_files_check.php
 * \ingroup beezicms
 * \brief   Checks the default catalog package in catalog/ (no Dolibarr, no database): the counts of spec section 11
 *          (93 controls for ISO27001 2022, 38 for ISO42001 2023), unique keys, parents that exist, every mapped or
 *          referenced key exists, is_paraphrase = 1 everywhere, object types carry the beezicms_ prefix.
 *
 * Usage: php test/cli/catalog_files_check.php   (exit 1 on a failure)
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

$dir = dirname(__DIR__, 2).'/catalog';
$fail = 0;
$check = static function (bool $ok, string $label) use (&$fail): void {
	print ($ok ? 'PASS ' : 'FAIL ').$label."\n";
	if (!$ok) {
		$fail++;
	}
};
$read = static function (string $file) use ($dir): array {
	$rows = array();
	$h = fopen($dir.'/'.$file, 'r');
	$head = fgetcsv($h, 0, ',', '"', '\\');
	while (($r = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
		if ($r === array(null)) {
			continue;
		}
		$rows[] = array_combine($head, array_pad($r, count($head), ''));
	}
	fclose($h);
	return $rows;
};

$standards = $read('standard.csv');
$check(count($standards) === 4, 'standard.csv has 4 standards');
$keys = array();
foreach ($standards as $s) {
	$code = $s['code'].'|'.$s['edition'];
	$rows = $read('requirements_'.$s['code'].'_'.$s['edition'].'.csv');
	$set = array();
	$dup = 0;
	foreach ($rows as $r) {
		if (isset($set[$r['req_key']])) {
			$dup++;
		}
		$set[$r['req_key']] = $r;
	}
	$keys[$code] = $set;
	$check($dup === 0, $code.': no duplicate req_key');
	$orphans = 0;
	$notParaphrase = 0;
	foreach ($rows as $r) {
		if ($r['parent_key'] !== '' && !isset($set[$r['parent_key']])) {
			$orphans++;
		}
		if ($r['is_paraphrase'] !== '1') {
			$notParaphrase++;
		}
	}
	$check($orphans === 0, $code.': every parent_key exists');
	$check($notParaphrase === 0, $code.': is_paraphrase = 1 on every row');
	$controls = count(array_filter($rows, static fn ($r) => $r['kind'] === 'control'));
	$expected = array('ISO27001|2022' => 93, 'ISO42001|2023' => 38);
	if (isset($expected[$code])) {
		$check($controls === $expected[$code], $code.': '.$expected[$code].' controls (found '.$controls.')');
		$soa = count(array_filter($rows, static fn ($r) => $r['soa_line'] === '1'));
		$check($soa === $expected[$code], $code.': soa_line = 1 on exactly those controls');
	} else {
		$check($controls === 0, $code.': no control rows');
	}
}

$bad = 0;
foreach ($read('mapping.csv') as $m) {
	foreach (array('from', 'to') as $side) {
		if (!isset($keys[$m[$side.'_standard'].'|'.$m[$side.'_edition']][$m[$side.'_key']])) {
			$bad++;
			print '  unknown '.$side.': '.$m[$side.'_standard'].' '.$m[$side.'_edition'].' '.$m[$side.'_key']."\n";
		}
	}
	if (!in_array($m['map_type'], array('equivalent', 'extends', 'related', 'split'), true)) {
		$bad++;
	}
}
$check($bad === 0, 'mapping.csv: every key exists, map_type is valid');

$bad = 0;
foreach ($read('objtype_requirement.csv') as $o) {
	if (strpos($o['object_type'], 'beezicms_') !== 0 || !isset($keys[$o['standard'].'|'.$o['edition']][$o['req_key']])) {
		$bad++;
		print '  bad row: '.implode(',', $o)."\n";
	}
}
$check($bad === 0, 'objtype_requirement.csv: beezicms_ prefix, every key exists');

$bad = 0;
foreach ($read('mr_inputs.csv') as $o) {
	if (!isset($keys[$o['standard'].'|'.$o['edition']][$o['req_key']])) {
		$bad++;
	}
}
$check($bad === 0, 'mr_inputs.csv: every key exists');
$check(json_decode((string) file_get_contents($dir.'/manifest.json'), true) !== null, 'manifest.json is valid JSON');

exit($fail > 0 ? 1 : 0);
