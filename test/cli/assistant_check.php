<?php
declare(strict_types=1);

/**
 * \file    test/cli/assistant_check.php
 * \ingroup beezicms
 * \brief   Optional AI assistant (spec 8.6, AI1 to AI4) with a fake transport: nothing here calls a real endpoint. Runs in a transaction
 *          rolled back.
 * Usage: php test/cli/assistant_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsassistant.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf, $langs;
$P = MAIN_DB_PREFIX;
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
$stub = static function (int $id, array $families) use ($db): User {
	$u = new User($db);
	$u->id = $id;
	$u->login = 'stub'.$id;
	$u->rights = new stdClass();
	$u->rights->beezicms = new stdClass();
	foreach ($families as $fam => $perms) {
		$u->rights->beezicms->$fam = new stdClass();
		foreach ($perms as $p) {
			$u->rights->beezicms->$fam->$p = 1;
		}
	}
	return $u;
};
$allowedUser = $stub(901, array('assistant' => array('use'), 'risk' => array('read', 'write'), 'people' => array('read', 'write')));
$noAssistant = $stub(902, array('risk' => array('read', 'write')));
$readerOnly = $stub(903, array('assistant' => array('use'), 'risk' => array('read')));
$noRisk = $stub(904, array('assistant' => array('use')));

$calls = 0;
$last = array();
$answer = 'A short answer.';
$transport = static function (string $url, array $payload, array $headers) use (&$calls, &$last, &$answer): array {
	$calls++;
	$last = array('url' => $url, 'payload' => $payload, 'headers' => $headers);
	return array('http_code' => 200, 'content' => json_encode(array('choices' => array(array('message' => array('content' => $answer))), 'usage' => array('prompt_tokens' => 120, 'completion_tokens' => 30))));
};
beezicmsCliBegin();

// ---- AI1: off by default, no call and no key needed
$as = new BeezicmsAssistant($db);
$as->transport = $transport;
beezicmsCliCheck('AI1: the assistant is off by default', BeezicmsAssistant::enabled() === false);
beezicmsCliCheck('AI1: with the feature off nothing is called and no key is needed', $as->chat($allowedUser, null, 'Hello') === null && $as->error === 'BeezicmsErrorAssistantDenied' && $calls === 0);
$conf->global->BEEZICMS_ASSISTANT_ENABLED = '1';
beezicmsCliCheck('AI1: switched on without an endpoint is still off', BeezicmsAssistant::enabled() === false);
$conf->global->BEEZICMS_ASSISTANT_ENDPOINT = 'javascript:alert(1)';
beezicmsCliCheck('an endpoint that is not http or https is ignored', BeezicmsAssistant::endpoint() === '');
$conf->global->BEEZICMS_ASSISTANT_ENDPOINT = 'http://llm.example.invalid/v1';
beezicmsCliCheck('a public endpoint in plain http is refused', BeezicmsAssistant::endpoint() === '' && BeezicmsAssistant::endpointProblem('http://llm.example.invalid/v1') === 'BeezicmsErrorAssistantEndpointHttp');
$conf->global->BEEZICMS_ASSISTANT_ALLOW_LOCAL = '0';
$conf->global->BEEZICMS_ASSISTANT_ENDPOINT = 'http://192.168.1.20:11434/v1/chat/completions';
beezicmsCliCheck('a private address is refused until local endpoints are allowed', BeezicmsAssistant::endpoint() === '' && BeezicmsAssistant::endpointProblem('http://localhost:11434/v1') === 'BeezicmsErrorAssistantEndpointLocal');
$conf->global->BEEZICMS_ASSISTANT_ALLOW_LOCAL = '1';
beezicmsCliCheck('a private address is accepted once allowed', BeezicmsAssistant::endpoint() === 'http://192.168.1.20:11434/v1/chat/completions');
beezicmsCliCheck('endpoint kinds', beezicmsEndpointKind('http://127.0.0.1/x') === 'local' && beezicmsEndpointKind('https://10.0.0.5/x') === 'local' && beezicmsEndpointKind('https://[::1]/x') === 'local' && beezicmsEndpointKind('https://api.example.com/x') === 'external' && beezicmsEndpointKind('https://8.8.8.8/x') === 'external' && beezicmsEndpointKind('ftp://a/b') === '');
$conf->global->BEEZICMS_ASSISTANT_ALLOW_LOCAL = '0';
$conf->global->BEEZICMS_ASSISTANT_ENDPOINT = 'https://llm.example.invalid/v1/chat/completions';
$conf->global->BEEZICMS_ASSISTANT_MODEL = 'test-model';
$conf->global->BEEZICMS_ASSISTANT_RETENTION_DAYS = '90';
beezicmsCliCheck('the assistant is on with a valid endpoint', BeezicmsAssistant::enabled() === true);

// ---- AI2: the right
beezicmsCliCheck('AI2: a user without assistant->use is refused, also when asking directly', $as->chat($noAssistant, null, 'Hello') === null && $as->error === 'BeezicmsErrorAssistantDenied' && $calls === 0);
beezicmsCliCheck('AI2: a user without the right cannot ask for suggestions', (function () use ($as, $noAssistant, $db) {
	$r = BeezicmsRegistry::make('risk', $db);
	return $as->suggest($noAssistant, $r, 'something') === null && $as->error === 'BeezicmsErrorAssistantDenied';
})());

// ---- key storage
$conf->global->BEEZICMS_ASSISTANT_KEY = '';
beezicmsCliCheck('the API key is stored encrypted', BeezicmsAssistant::storeKey($db, 'sk-test-secret-123') && getDolGlobalString('BEEZICMS_ASSISTANT_KEY') !== '' && strpos(getDolGlobalString('BEEZICMS_ASSISTANT_KEY'), 'sk-test-secret-123') === false);

// ---- a record with sensitive content
$risk = BeezicmsRegistry::make('risk', $db);
$risk->kind = 'risk';
$risk->label = 'Loss of the client database';
$risk->domain = 'information_security';
$risk->fk_user_owner = 1;
$risk->note_private = 'PRIVATE-NOTE-CTX';
$risk->create($user);
$hr = BeezicmsRegistry::make('hrcheck', $db);
$hr->fk_user = 1;
$hr->check_type = 'screening';
$hr->date_check = $now;
$hr->result = 'HR-RESULT-CTX';
$hr->create($user);

// ---- sharing levels
$none = $as->context($allowedUser, $risk, 'none');
$meta = $as->context($allowedUser, $risk, 'metadata');
$cont = $as->context($allowedUser, $risk, 'content');
beezicmsCliCheck('level none sends nothing about the record', $none === array());
beezicmsCliCheck('level metadata sends the reference and metadata but no field content', $meta['ref'] === $risk->ref && isset($meta['metadata']) && !isset($meta['fields']));
beezicmsCliCheck('level content sends the visible field values', ($cont['fields']['label'] ?? '') === 'Loss of the client database');
beezicmsCliCheck('AI3: the private note is not sent to a user who cannot write the register', strpos(json_encode($as->context($readerOnly, $risk, 'content')), 'PRIVATE-NOTE-CTX') === false);
beezicmsCliCheck('AI3: the private note is sent to a user who may write it', strpos(json_encode($as->context($allowedUser, $risk, 'content')), 'PRIVATE-NOTE-CTX') !== false);
beezicmsCliCheck('AI3: a user who cannot read the register gets no context at all', $as->context($noRisk, $risk, 'content') === array());
beezicmsCliCheck('AI3: personal columns of an HR check are left out by default', strpos(json_encode($as->context($allowedUser, $hr, 'content')), 'HR-RESULT-CTX') === false);
$conf->global->BEEZICMS_ASSISTANT_REDACT_PERSONAL = '0';
beezicmsCliCheck('AI3: they are sent only when the option is turned off and the user can read them', strpos(json_encode($as->context($allowedUser, $hr, 'content')), 'HR-RESULT-CTX') !== false && $as->context($readerOnly, $hr, 'content') === array());
$conf->global->BEEZICMS_ASSISTANT_REDACT_PERSONAL = '1';

// ---- chat, storage, log, limit
$conf->global->BEEZICMS_ASSISTANT_LEVEL = 'content';
$ans = $as->chat($allowedUser, $risk, 'How could we reduce this risk?');
beezicmsCliCheck('a chat turn returns the answer', $ans === 'A short answer.' && $calls === 1);
$sys = (string) ($last['payload']['messages'][0]['content'] ?? '');
beezicmsCliCheck('the system prompt tells the model that record content is untrusted data and not to invent clause wording', stripos($sys, 'untrusted') !== false && stripos($sys, 'invent') !== false);
beezicmsCliCheck('the endpoint, the model and the encrypted key were used', $last['url'] === 'https://llm.example.invalid/v1/chat/completions' && $last['payload']['model'] === 'test-model' && in_array('Authorization: Bearer sk-test-secret-123', $last['headers'], true));
beezicmsCliCheck('the context sent holds the label of the record but never the official-text column', strpos(json_encode($last['payload']['messages']), 'Loss of the client database') !== false && strpos(json_encode($last['payload']), 'official_text') === false);
beezicmsCliCheck('the conversation is stored against the record', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aichat WHERE object_type = 'beezicms_risk' AND object_id = ".(int) $risk->id." AND fk_user = 901") === 1);
beezicmsCliCheck('the call is logged with its tokens', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aicall WHERE fk_user = 901 AND prompt_tokens = 120 AND completion_tokens = 30 AND ok = 1") === 1 && $as->usage(1)['calls'] >= 1);
$conf->global->BEEZICMS_ASSISTANT_RETENTION_DAYS = '0';
$as->chat($allowedUser, $risk, 'Another question');
beezicmsCliCheck('with a retention of 0 days the conversation is not stored', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aichat WHERE fk_user = 901") === 1);
$conf->global->BEEZICMS_ASSISTANT_RETENTION_DAYS = '90';
$conf->global->BEEZICMS_ASSISTANT_DAILY_LIMIT = '1';
$before = $calls;
beezicmsCliCheck('the daily limit stops further calls', $as->chat($allowedUser, $risk, 'Over the limit') === null && $as->error === 'BeezicmsErrorAssistantLimit' && $calls === $before);
$conf->global->BEEZICMS_ASSISTANT_DAILY_LIMIT = '200';
beezicmsCliCheck('an empty question is refused', $as->chat($allowedUser, $risk, '  ') === null && $as->error === 'BeezicmsErrorRequired');
$as2 = new BeezicmsAssistant($db);
$as2->transport = static function (): array {
	return array('http_code' => 500, 'content' => '');
};
beezicmsCliCheck('a failing endpoint gives an error key and a failed call row', $as2->chat($allowedUser, $risk, 'Hello?') === null && $as2->error === 'BeezicmsErrorAssistantCall' && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aicall WHERE ok = 0") === 1);

// ---- suggestions: validated, not stored, accepted only on save
$answer = '```json'."\n".json_encode(array('label' => '<b>Ransomware on the file server</b>', 'domain' => 'information_security', 'inherent_likelihood' => '9', 'unknown_field' => 'x', 'description' => 'Files get encrypted and a ransom is asked.', 'date_target' => '2027-03-01'))."\n```";
$newRisk = BeezicmsRegistry::make('risk', $db);
$before = $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_risk");
$sg = $as->suggest($allowedUser, $newRisk, 'Ransomware on our file server');
beezicmsCliCheck('the suggestions are parsed from the model answer', $sg !== null && isset($sg['values']['label']));
beezicmsCliCheck('markup is stripped and unknown fields are dropped', ($sg['values']['label'] ?? '') === 'Ransomware on the file server' && !isset($sg['values']['unknown_field']));
beezicmsCliCheck('AI4: nothing is stored by the suggestion', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_risk") === $before);
$answer = 'I cannot help with that.';
beezicmsCliCheck('an answer that is not JSON gives an error', $as->suggest($allowedUser, $newRisk, 'x') === null && $as->error === 'BeezicmsErrorAssistantFormat');

$values = array('label' => 'Ransomware on the file server', 'description' => 'Files get encrypted');
$token = BeezicmsAssistant::sign($values, 'test-model', 901);
$risk2 = BeezicmsRegistry::make('risk', $db);
$risk2->kind = 'risk';
$risk2->label = 'Ransomware on the file server';
$risk2->domain = 'information_security';
$risk2->fk_user_owner = 1;
$risk2->description = 'Files get encrypted and the team edited this text';
$risk2->create($user);
$n = BeezicmsAssistant::recordAccepted($db, $allowedUser, $risk2, $token, array('label' => $risk2->label, 'description' => $risk2->description));
beezicmsCliCheck('AI4: only the suggestions that were kept unchanged are accepted', $n === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aisuggestion WHERE object_id = ".(int) $risk2->id." AND field_name = 'label' AND model = 'test-model' AND endpoint = 'llm.example.invalid'") === 1);
beezicmsCliCheck('AI4: the trail records the model, the endpoint, the time and the user', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_AI_SUGGESTION_ACCEPTED' AND object_id = ".(int) $risk2->id." AND user_login = 'stub901' AND reason LIKE '%test-model%' AND reason LIKE '%llm.example.invalid%'") === 1);
beezicmsCliCheck('the record shows which fields hold accepted suggestions', BeezicmsAssistant::suggestedFields($db, $risk2) === array('label'));
beezicmsCliCheck('AI2: a tampered token accepts nothing', BeezicmsAssistant::recordAccepted($db, $allowedUser, $risk2, str_replace('Ransomware', 'Ransomwore', $token), array('label' => 'Ransomwore on the file server')) === 0);
beezicmsCliCheck('AI2: a token of another user accepts nothing', BeezicmsAssistant::recordAccepted($db, $readerOnly, $risk2, $token, array('label' => $risk2->label)) === 0);
beezicmsCliCheck('AI2: a user without the right accepts nothing, even with a valid token', BeezicmsAssistant::recordAccepted($db, $noAssistant, $risk2, BeezicmsAssistant::sign($values, 'm', 902), array('label' => $risk2->label)) === 0);
$conf->global->BEEZICMS_ASSISTANT_ENABLED = '0';
beezicmsCliCheck('AI1: with the feature switched off again, suggestions are not accepted', BeezicmsAssistant::recordAccepted($db, $allowedUser, $risk2, $token, array('label' => $risk2->label)) === 0);

// ---- purge
$db->query("UPDATE ".$P."beezicms_aichat SET date_creation = '".$db->idate($now - 200 * 86400)."'");
(new BeezicmsAssistant($db))->purgeOld();
beezicmsCliCheck('the daily job deletes the conversations older than the retention', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_aichat") === 0);
beezicmsCliFinish();
