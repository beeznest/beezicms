<?php
declare(strict_types=1);

/* Copyright (C) 2026 BeezNest Belgium SRL
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    lib/beezicmslogic.lib.php
 * \ingroup beezicms
 * \brief   Pure rules of BeezICMS: no Dolibarr, no database, so they can be unit tested (test/phpunit, test/cli).
 */

/** Hash of the "previous row" of the first row of a chain (64 zeros). */
const BEEZICMS_GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

/**
 * Canonical JSON of the audit trail (spec 5.1): keys sorted alphabetically at every level, UTF-8, no insignificant
 * whitespace, no escaped slash. Numbers and booleans are written as strings by beezicmsCanonicalValue(), so the
 * result does not depend on the PHP version or on the database driver.
 *
 * @param  mixed $data Scalar, null or (nested) array
 * @return string
 */
function beezicmsCanonicalJson($data): string
{
	return json_encode(beezicmsCanonicalValue($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/**
 * @param  mixed $v Value
 * @return mixed    Same structure, keys sorted, scalars normalised
 */
function beezicmsCanonicalValue($v)
{
	if (is_array($v)) {
		if (array_keys($v) === range(0, count($v) - 1) || $v === array()) {
			return array_map('beezicmsCanonicalValue', $v);
		}
		ksort($v, SORT_STRING);
		return array_map('beezicmsCanonicalValue', $v);
	}
	if ($v === null) {
		return null;
	}
	if (is_bool($v)) {
		return $v ? '1' : '0';
	}
	if (is_int($v)) {
		return (string) $v;
	}
	if (is_float($v)) {
		$s = rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
		return $s === '' || $s === '-0' ? '0' : $s;
	}
	return (string) $v;
}

/**
 * Date of an event in the canonical form of the trail: ISO 8601, UTC, "Z".
 *
 * @param  int $timestamp Unix timestamp
 * @return string
 */
function beezicmsIsoUtc(int $timestamp): string
{
	return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
}

/**
 * Hash of one audit trail row: SHA-256 over the canonical JSON of the content columns plus prev_hash. The columns
 * row_hash and hmac are never part of the content.
 *
 * @param  array<string,mixed> $row      Content columns of the row
 * @param  string              $prevHash row_hash of the previous row of the same entity
 * @return string                        64 hexadecimal characters
 */
function beezicmsRowHash(array $row, string $prevHash): string
{
	unset($row['row_hash'], $row['hmac'], $row['rowid']);
	$row['prev_hash'] = $prevHash;
	return hash('sha256', beezicmsCanonicalJson($row));
}

/**
 * HMAC-SHA256 of a row hash, keyed with a secret derived from the instance (spec 5.1, decision D10).
 *
 * @param  string $rowHash Hash of the row
 * @param  string $secret  Instance secret (never logged)
 * @return string
 */
function beezicmsRowHmac(string $rowHash, string $secret): string
{
	return hash_hmac('sha256', $rowHash, hash('sha256', 'beezicms-trail|'.$secret, true));
}

/**
 * Walks a chain of rows ordered by seq and returns the first broken sequence number. Can be resumed: pass the
 * last_hash and last_seq of the previous call to verify the next batch.
 *
 * @param  list<array<string,mixed>> $rows     Rows ordered by seq, each with seq, prev_hash, row_hash and the content columns
 * @param  string|null               $secret   If not null, the hmac column is verified too
 * @param  string                    $prevHash row_hash expected as prev_hash of the first row (genesis by default)
 * @param  int                       $nextSeq  seq expected for the first row (1 by default)
 * @return array{valid:bool,count:int,broken_seq:?int,reason:string,last_hash:string,last_seq:int}
 */
function beezicmsVerifyChain(array $rows, ?string $secret = null, string $prevHash = BEEZICMS_GENESIS_HASH, int $nextSeq = 1): array
{
	$prev = $prevHash;
	$expectedSeq = $nextSeq;
	$n = 0;
	$fail = static function (int $seq, string $reason) use (&$n, &$prev, &$expectedSeq) {
		return array('valid' => false, 'count' => $n, 'broken_seq' => $seq, 'reason' => $reason, 'last_hash' => $prev, 'last_seq' => $expectedSeq - 1);
	};
	foreach ($rows as $row) {
		$n++;
		$seq = (int) $row['seq'];
		if ($seq !== $expectedSeq) {
			return $fail($expectedSeq, 'gap in sequence');
		}
		if ((string) $row['prev_hash'] !== $prev) {
			return $fail($seq, 'prev_hash does not match');
		}
		$content = $row;
		unset($content['row_hash'], $content['hmac'], $content['prev_hash'], $content['rowid']);
		if (!hash_equals(beezicmsRowHash($content, $prev), (string) $row['row_hash'])) {
			return $fail($seq, 'row_hash does not match');
		}
		if ($secret !== null && !empty($row['hmac']) && !hash_equals(beezicmsRowHmac((string) $row['row_hash'], $secret), (string) $row['hmac'])) {
			return $fail($seq, 'hmac does not match');
		}
		$prev = (string) $row['row_hash'];
		$expectedSeq = $seq + 1;
	}
	return array('valid' => true, 'count' => $n, 'broken_seq' => null, 'reason' => '', 'last_hash' => $prev, 'last_seq' => $expectedSeq - 1);
}

/**
 * Field-level difference between two states of a record (spec 5.1, diff_json).
 *
 * @param  array<string,mixed>|null $old    Previous values, null for a creation
 * @param  array<string,mixed>      $new    New values
 * @param  list<string>             $ignore Fields never compared (tms, fk_user_modif...)
 * @return list<array{field:string,old:mixed,new:mixed}>
 */
function beezicmsDiff(?array $old, array $new, array $ignore = array('tms', 'fk_user_modif', 'last_main_doc', 'model_pdf')): array
{
	$diff = array();
	ksort($new, SORT_STRING);
	foreach ($new as $field => $value) {
		if (in_array($field, $ignore, true)) {
			continue;
		}
		$before = $old === null ? null : ($old[$field] ?? null);
		if ($old !== null && (string) $before === (string) $value) {
			continue;
		}
		if ($old === null && ($value === null || $value === '')) {
			continue;
		}
		$diff[] = array('field' => (string) $field, 'old' => $before, 'new' => $value);
	}
	return $diff;
}

/**
 * Risk score and level (spec 6.4). The level is the label of the band that contains the score.
 *
 * @param  int                                              $likelihood Likelihood (scale value)
 * @param  int                                              $impact     Impact (scale value)
 * @param  list<array{min:int,max:int,code:string}>         $bands      Level bands
 * @param  string                                           $formula    'multiply' (default) or 'add'
 * @return array{score:int,level:string}
 */
function beezicmsRiskScore(int $likelihood, int $impact, array $bands, string $formula = 'multiply'): array
{
	$score = $formula === 'add' ? $likelihood + $impact : $likelihood * $impact;
	$level = '';
	foreach ($bands as $band) {
		if ($score >= $band['min'] && $score <= $band['max']) {
			$level = $band['code'];
			break;
		}
	}
	return array('score' => $score, 'level' => $level);
}

/**
 * Default level bands of the 5x5 seed (spec 6.4, D7): 1-4 low, 5-9 medium, 10-16 high, 17-25 critical.
 * (The spec lists 20-25 for critical and leaves 17-19 undefined: they are put with critical here, the
 * smallest choice that leaves no gap; see "Decisions taken by the implementer" in README.md.)
 *
 * @return list<array{min:int,max:int,code:string}>
 */
function beezicmsDefaultRiskBands(): array
{
	return array(
		array('min' => 1, 'max' => 4, 'code' => 'low'),
		array('min' => 5, 'max' => 9, 'code' => 'medium'),
		array('min' => 10, 'max' => 16, 'code' => 'high'),
		array('min' => 17, 'max' => 1000, 'code' => 'critical'),
	);
}

/**
 * Next review date: last review plus the interval in months, same day of month clipped to the month length.
 *
 * @param  int $lastReview     Unix timestamp (UTC midday of the day) of the last review
 * @param  int $intervalMonths Interval in months (0 or less: no review planned, returns 0)
 * @return int                 Unix timestamp or 0
 */
function beezicmsNextReview(int $lastReview, int $intervalMonths): int
{
	if ($intervalMonths <= 0 || $lastReview <= 0) {
		return 0;
	}
	$y = (int) gmdate('Y', $lastReview);
	$m = (int) gmdate('n', $lastReview) + $intervalMonths;
	$d = (int) gmdate('j', $lastReview);
	$y += intdiv($m - 1, 12);
	$m = (($m - 1) % 12) + 1;
	$d = min($d, (int) gmdate('t', gmmktime(12, 0, 0, $m, 1, $y)));
	return gmmktime(12, 0, 0, $m, $d, $y);
}

/**
 * Reminder level of a due date (spec 5.5): 0 nothing yet, 1 due within the lead time, 2 overdue,
 * 3 overdue beyond the escalation delay.
 *
 * @param  int $due            Due date (timestamp)
 * @param  int $now            Now (timestamp)
 * @param  int $leadDays       Lead time in days
 * @param  int $escalationDays Escalation delay in days after the due date
 * @return int
 */
function beezicmsReminderLevel(int $due, int $now, int $leadDays, int $escalationDays): int
{
	if ($due <= 0) {
		return 0;
	}
	if ($now > $due + $escalationDays * 86400) {
		return 3;
	}
	if ($now > $due) {
		return 2;
	}
	return $now >= $due - $leadDays * 86400 ? 1 : 0;
}

/**
 * Red, amber, green of a measurement (spec 6.8).
 *
 * @param  float  $value     Measured value
 * @param  float  $target    Target value
 * @param  float  $amber     Amber threshold
 * @param  string $direction 'up' (higher is better) or 'down'
 * @return string            'green', 'amber' or 'red'
 */
function beezicmsRag(float $value, float $target, float $amber, string $direction): string
{
	if ($direction === 'down') {
		return $value <= $target ? 'green' : ($value <= $amber ? 'amber' : 'red');
	}
	return $value >= $target ? 'green' : ($value >= $amber ? 'amber' : 'red');
}

/**
 * Approval rule with separation of duties (spec 5.4, decision D5).
 *
 * @param  int    $setting       BEEZICMS_APPROVAL_SEPARATION (0 silent, 1 justification, 2 refuse)
 * @param  bool   $approverIsAuthor Whether the approver created the record
 * @param  string $justification Text typed by the approver
 * @return array{ok:bool,self:bool,error:string} error is a language key suffix ('' when ok)
 */
function beezicmsApprovalCheck(int $setting, bool $approverIsAuthor, string $justification): array
{
	if (!$approverIsAuthor) {
		return array('ok' => true, 'self' => false, 'error' => '');
	}
	if ($setting >= 2) {
		return array('ok' => false, 'self' => true, 'error' => 'ApprovalSelfRefused');
	}
	if ($setting === 1 && trim($justification) === '') {
		return array('ok' => false, 'self' => true, 'error' => 'ApprovalJustificationRequired');
	}
	return array('ok' => true, 'self' => true, 'error' => '');
}

/**
 * Locale fallback of a translated text of the catalog: exact locale (fr_BE), then main language (fr_FR, fr),
 * then English. $translations is keyed by locale as stored (fr_FR, nl_NL, de...).
 *
 * @param  string               $locale       Wanted locale, e.g. fr_BE
 * @param  array<string,string> $translations Stored translations of one field, keyed by locale
 * @param  string               $english      The English text of the main row
 * @return string
 */
function beezicmsPickTranslation(string $locale, array $translations, string $english): string
{
	if ($locale === '' || strpos($locale, 'en') === 0) {
		return $english;
	}
	if (isset($translations[$locale]) && $translations[$locale] !== '') {
		return $translations[$locale];
	}
	$main = strtolower(substr($locale, 0, 2));
	foreach ($translations as $loc => $text) {
		if (strtolower(substr((string) $loc, 0, 2)) === $main && $text !== '') {
			return $text;
		}
	}
	return $english;
}

/**
 * Validates the answer of a translation of catalog titles (AI or any generator): same keys, one non-empty
 * single-line text per key, no markup. Returns the cleaned map or null.
 *
 * @param  mixed                $decoded  Decoded JSON answer: map key => text
 * @param  list<string>         $expected The keys that were sent
 * @param  int                  $maxLen   Maximum length of one text
 * @return array<string,string>|null
 */
function beezicmsValidateTranslation($decoded, array $expected, int $maxLen = 255): ?array
{
	if (!is_array($decoded) || count($decoded) !== count($expected)) {
		return null;
	}
	$out = array();
	foreach ($expected as $key) {
		if (!isset($decoded[$key]) || !is_string($decoded[$key])) {
			return null;
		}
		$text = trim(preg_replace('/\s+/u', ' ', strip_tags($decoded[$key])) ?? '');
		if ($text === '' || mb_strlen($text) > $maxLen) {
			return null;
		}
		$out[$key] = $text;
	}
	return $out;
}

/**
 * State of one competence for one person (spec 6.13, CP1): present, expiring (within the warning days), expired or missing.
 *
 * @param  int|null $expiry   Expiry date of the best evidence, 0 or null when it does not expire
 * @param  bool     $hasEvid  Whether an active evidence exists
 * @param  int      $now      Current time
 * @param  int      $warnDays Warning window in days
 * @return string             'missing', 'present', 'expiring' or 'expired'
 */
function beezicmsCompetenceState(?int $expiry, bool $hasEvid, int $now, int $warnDays = 60): string
{
	if (!$hasEvid) {
		return 'missing';
	}
	if (empty($expiry)) {
		return 'present';
	}
	if ($expiry < $now) {
		return 'expired';
	}
	return $expiry <= $now + $warnDays * 86400 ? 'expiring' : 'present';
}

/**
 * Total score of a supplier evaluation (spec 6.14): the average of the criteria scores, each from 1 (poor) to 5 (excellent).
 *
 * @param  array<string,int|string> $scores Score by criterion code
 * @return float|null                       Average with two decimals, or null when there is no score or a score is out of range
 */
function beezicmsSupplierScore(array $scores): ?float
{
	if (!$scores) {
		return null;
	}
	$sum = 0;
	foreach ($scores as $v) {
		if (!is_numeric($v) || (int) $v != $v || (int) $v < 1 || (int) $v > 5) {
			return null;
		}
		$sum += (int) $v;
	}
	return round($sum / count($scores), 2);
}

/**
 * Neutralises a text cell of a CSV export so that a spreadsheet does not run it as a formula (OWASP CSV injection): a value that starts
 * with =, @, a tab or a carriage return, or with + or - and is not a plain number, gets a leading apostrophe.
 *
 * @param  mixed $v Cell value
 * @return string
 */
function beezicmsCsvSafe($v): string
{
	$s = $v === null ? '' : (string) $v;
	if ($s === '') {
		return '';
	}
	$c = $s[0];
	if ($c === '=' || $c === '@' || $c === "\t" || $c === "\r" || (($c === '+' || $c === '-') && !is_numeric($s))) {
		return "'".$s;
	}
	return $s;
}

/**
 * Where an endpoint URL points: 'external' (a public host), 'local' (loopback, private or reserved address, localhost, a name without
 * a dot or ending in .local, .internal, .lan, .home.arpa) or '' (not an http(s) URL). Used so that the assistant never reaches the internal
 * network unless the administrator allowed it, and never sends its key in clear over the internet.
 *
 * @param  string $url Endpoint URL
 * @return string      external, local or empty
 */
function beezicmsEndpointKind(string $url): string
{
	if (!preg_match('#^https?://[^\s<>"\']+$#i', $url)) {
		return '';
	}
	$host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
	if ($host === '') {
		return '';
	}
	if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
		return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false ? 'local' : 'external';
	}
	if ($host === 'localhost' || strpos($host, '.') === false || preg_match('/\.(local|internal|lan|localhost|home\.arpa)$/', $host)) {
		return 'local';
	}
	return 'external';
}
