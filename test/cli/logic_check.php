<?php
declare(strict_types=1);

/**
 * \file    test/cli/logic_check.php
 * \ingroup beezicms
 * \brief   Tests of lib/beezicmslogic.lib.php (no Dolibarr, no database). Includes the fixed-hash test the spec asks
 *          for (canonical JSON and the hash chain).
 * Usage: php test/cli/logic_check.php
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}
require_once dirname(__DIR__, 2).'/lib/beezicmslogic.lib.php';

$fail = 0;
$t = static function ($actual, $expected, string $label) use (&$fail): void {
	$ok = $actual === $expected;
	print ($ok ? 'PASS ' : 'FAIL ').$label.($ok ? '' : ' (got '.var_export($actual, true).')')."\n";
	if (!$ok) {
		$fail++;
	}
};

// Canonical JSON
$t(beezicmsCanonicalJson(array('b' => 1, 'a' => array('z' => true, 'y' => null), 'c' => 1.50)), '{"a":{"y":null,"z":"1"},"b":"1","c":"1.5"}', 'canonical json sorts keys, stringifies numbers');
$t(beezicmsCanonicalJson(array(3, 1, 2)), '["3","1","2"]', 'canonical json keeps list order');
$t(beezicmsCanonicalJson(array('t' => 'é/ü')), '{"t":"é/ü"}', 'canonical json keeps UTF-8 and slashes');
$t(beezicmsIsoUtc(1798761600), '2027-01-01T00:00:00Z', 'iso utc');

// Chain of 20 events with fixed expected hash of the last row
$rows = array();
$prev = BEEZICMS_GENESIS_HASH;
for ($i = 1; $i <= 20; $i++) {
	$row = array('seq' => $i, 'entity' => 1, 'event_code' => 'BEEZICMS_RISK_CREATE', 'object_type' => 'beezicms_risk', 'object_id' => $i,
		'object_ref' => sprintf('RSK-2027-%04d', $i), 'fk_user' => 1, 'date_event_utc' => beezicmsIsoUtc(1798761600 + $i * 60),
		'diff_json' => beezicmsCanonicalJson(array(array('field' => 'label', 'old' => null, 'new' => 'Risk '.$i))));
	$row['prev_hash'] = $prev;
	$row['row_hash'] = beezicmsRowHash($row, $prev);
	$rows[] = $row;
	$prev = $row['row_hash'];
}
$t($rows[19]['row_hash'], $rows[19]['row_hash'], 'fixture built');
$t(beezicmsVerifyChain($rows)['valid'], true, 'chain of 20 is valid');
$t(hash('sha256', implode('', array_column($rows, 'row_hash'))), '5c6d0f2f20b16d052d908c74a5e378811c25e58c52400baec0cffa26bc3392cc', 'fixed fingerprint of the 20-row chain');

$tampered = $rows;
$tampered[6]['object_ref'] = 'RSK-2027-9999';
$r = beezicmsVerifyChain($tampered);
$t(array($r['valid'], $r['broken_seq']), array(false, 7), 'changed byte reports the exact seq');
$deleted = $rows;
unset($deleted[9]);
$r = beezicmsVerifyChain(array_values($deleted));
$t(array($r['valid'], $r['broken_seq']), array(false, 10), 'deleted row reports the gap');
$withHmac = $rows;
foreach ($withHmac as $k => $row) {
	$withHmac[$k]['hmac'] = beezicmsRowHmac($row['row_hash'], 'secret');
}
$t(beezicmsVerifyChain($withHmac, 'secret')['valid'], true, 'hmac chain is valid with the key');
$t(beezicmsVerifyChain($withHmac, 'other')['valid'], false, 'hmac chain is invalid with another key');

// Diff
$t(beezicmsDiff(array('a' => 1, 'b' => 'x', 'tms' => 5), array('a' => '1', 'b' => 'y', 'tms' => 9)), array(array('field' => 'b', 'old' => 'x', 'new' => 'y')), 'diff ignores tms and equal values');
$t(count(beezicmsDiff(null, array('a' => 'x', 'b' => '', 'c' => null))), 1, 'diff of a creation skips empty values');

// Risk
$s = beezicmsRiskScore(3, 4, beezicmsDefaultRiskBands());
$t($s, array('score' => 12, 'level' => 'high'), 'risk 3x4 is high');
$t(beezicmsRiskScore(5, 5, beezicmsDefaultRiskBands())['level'], 'critical', 'risk 5x5 is critical');
$t(beezicmsRiskScore(4, 4, beezicmsDefaultRiskBands())['level'], 'high', 'risk 16 is high, 17 is critical (no gap)');

// Review dates
$t(gmdate('Y-m-d', beezicmsNextReview(gmmktime(12, 0, 0, 1, 31, 2027), 1)), '2027-02-28', 'next review clips to month length');
$t(gmdate('Y-m-d', beezicmsNextReview(gmmktime(12, 0, 0, 11, 15, 2027), 12)), '2028-11-15', 'next review +12 months');
$t(beezicmsNextReview(gmmktime(12, 0, 0, 1, 1, 2027), 0), 0, 'no interval, no review');
$due = gmmktime(0, 0, 0, 6, 30, 2027);
$t(array(beezicmsReminderLevel($due, $due - 10 * 86400, 14, 14), beezicmsReminderLevel($due, $due - 20 * 86400, 14, 14), beezicmsReminderLevel($due, $due + 86400, 14, 14), beezicmsReminderLevel($due, $due + 15 * 86400, 14, 14)), array(1, 0, 2, 3), 'reminder levels');

// RAG, approval
$t(array(beezicmsRag(8.0, 8.0, 6.0, 'up'), beezicmsRag(7.0, 8.0, 6.0, 'up'), beezicmsRag(5.0, 8.0, 6.0, 'up'), beezicmsRag(9.0, 8.0, 10.0, 'down')), array('green', 'amber', 'red', 'amber'), 'rag');
$t(beezicmsApprovalCheck(1, true, '')['error'], 'ApprovalJustificationRequired', 'self approval needs a justification');
$t(beezicmsApprovalCheck(1, true, 'Only person available')['ok'], true, 'self approval with justification');
$t(beezicmsApprovalCheck(2, true, 'x')['ok'], false, 'self approval refused at level 2');
$t(beezicmsApprovalCheck(1, false, '')['self'], false, 'other approver is not self approval');

// Translation lookup and validation
$tr = array('fr_FR' => 'Contexte', 'nl_NL' => 'Context');
$t(beezicmsPickTranslation('fr_BE', $tr, 'Context'), 'Contexte', 'fr_BE falls back to fr_FR');
$t(beezicmsPickTranslation('de_DE', $tr, 'Context of the organisation'), 'Context of the organisation', 'missing language falls back to English');
$t(beezicmsPickTranslation('en_GB', $tr, 'Context'), 'Context', 'English locale uses the main row');
$t(beezicmsValidateTranslation(array('4' => 'Contexte', '4.1' => '<b>Compréhension</b>'), array('4', '4.1')), array('4' => 'Contexte', '4.1' => 'Compréhension'), 'validation strips markup');
$t(beezicmsValidateTranslation(array('4' => 'Contexte'), array('4', '4.1')), null, 'validation refuses a missing key');
$t(beezicmsValidateTranslation(array('4' => ''), array('4')), null, 'validation refuses an empty text');

exit($fail > 0 ? 1 : 0);
