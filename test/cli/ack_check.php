<?php
declare(strict_types=1);

/**
 * \file    test/cli/ack_check.php
 * \ingroup beezicms
 * \brief   Document acknowledgements (spec 6.2, DI3, DI4, CP3) against a real database. Runs in a transaction rolled back.
 * Usage: php test/cli/ack_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/usergroup.class.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsack.class.php';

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
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
beezicmsCliBegin();

$mkUser = static function (string $login) use ($db, $conf, $now): User {
	$db->query("INSERT INTO ".MAIN_DB_PREFIX."user (login, entity, statut, datec, lastname, admin) VALUES ('".$db->escape($login)."', ".(int) $conf->entity.", 1, '".$db->idate($now)."', 'Test', 0)");
	$u = new User($db);
	$u->fetch((int) $db->last_insert_id(MAIN_DB_PREFIX.'user'));
	$u->rights = new stdClass();
	$u->rights->beezicms = new stdClass();
	$u->rights->beezicms->docs = new stdClass();
	$u->rights->beezicms->docs->read = 1;
	return $u;
};
$alice = $mkUser('beez_ack_alice');
$bob = $mkUser('beez_ack_bob');
$carol = $mkUser('beez_ack_carol');
$db->query("INSERT INTO ".$P."usergroup (nom, entity, datec) VALUES ('Ack test group', ".(int) $conf->entity.", '".$db->idate($now)."')");
$gid = (int) $db->last_insert_id($P.'usergroup');
foreach (array($alice, $bob) as $m) {
	$db->query("INSERT INTO ".$P."usergroup_user (entity, fk_user, fk_usergroup) VALUES (".(int) $conf->entity.", ".(int) $m->id.", ".$gid.")");
}

// ---- a document that asks for acknowledgements, with a version in force
$doc = BeezicmsRegistry::make('doc', $db);
$doc->label = 'Acceptable use policy';
$doc->doc_type = 'policy';
$doc->fk_user_owner = 1;
$doc->requires_ack = 1;
$doc->fk_usergroup = $gid;
$doc->create($user);
$vid = $doc->addVersion($user, '1.0');
$v = BeezicmsRegistry::make('docversion', $db);
$v->fetch($vid);
$v->external_uri = 'https://example.invalid/aup';
$v->update($user);
beezicmsCliCheck('the draft version cannot be acknowledged', (function () use ($db, $alice, $vid) {
	return BeezicmsAck::acknowledge($db, $alice, (int) $vid) === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckNotInForce';
})());
$v->submit($user);
$v->approve($user);
$doc->fetch((int) $doc->id);
beezicmsCliCheck('the version is in force', (int) $doc->status === 1 && (int) $doc->current_version_id === (int) $vid);

// ---- audience
$aud = BeezicmsAck::audience($db, (int) $doc->id);
beezicmsCliCheck('the audience is the members of the group', in_array((int) $alice->id, $aud, true) && in_array((int) $bob->id, $aud, true) && !in_array((int) $carol->id, $aud, true) && count($aud) === 2);
$pending = BeezicmsAck::pendingFor($db, (int) $alice->id);
beezicmsCliCheck('DI3: the document is on the to acknowledge list of a member', count($pending) === 1 && (int) $pending[0]->rowid === (int) $vid);
beezicmsCliCheck('a user outside the audience has nothing to acknowledge', BeezicmsAck::pendingFor($db, (int) $carol->id) === array());

// ---- acknowledging
beezicmsCliCheck('a user outside the audience cannot acknowledge', BeezicmsAck::acknowledge($db, $carol, (int) $vid) === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckNotAudience');
$a = BeezicmsAck::acknowledge($db, $alice, (int) $vid);
beezicmsCliCheck('DI3: a member acknowledges for themselves', $a !== null && $a->method === 'ui' && (int) $a->fk_user === (int) $alice->id);
beezicmsCliCheck('DI3: one acknowledgement row and one trail row', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_ack WHERE fk_docversion = ".$vid) === 1 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_ACK_CREATE' AND object_id = ".(int) $a->id) === 1);
beezicmsCliCheck('acknowledging twice is refused', BeezicmsAck::acknowledge($db, $alice, (int) $vid) === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckAlready');
beezicmsCliCheck('the document leaves the list of the member', BeezicmsAck::pendingFor($db, (int) $alice->id) === array());
beezicmsCliCheck('an acknowledgement cannot be changed or removed', $a->update($user) < 0 && $a->delete($user, 'x') < 0 && $a->error === 'BeezicmsErrorAppendOnly');
beezicmsCliCheck('a member cannot record for someone else without the write right', BeezicmsAck::acknowledge($db, $alice, (int) $vid, (int) $bob->id, 'read on paper') === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorRights');
beezicmsCliCheck('recording for someone else needs a comment', BeezicmsAck::acknowledge($db, $user, (int) $vid, (int) $bob->id, '') === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckComment');

// ---- DI4 rate, recorded method
$st = BeezicmsAck::status($db, (int) $doc->id, (int) $vid);
beezicmsCliCheck('DI4: the rate is 1 of 2, 50 percent, and Bob is missing', $st['audience'] === 2 && $st['done'] === 1 && $st['rate'] === 50.0 && $st['missing'] === array((int) $bob->id));
$b = BeezicmsAck::acknowledge($db, $user, (int) $vid, (int) $bob->id, 'Read on paper at the March meeting');
beezicmsCliCheck('the manager records an acknowledgement for Bob with a comment', $b !== null && $b->method === 'recorded' && $b->comment === 'Read on paper at the March meeting');
$st = BeezicmsAck::status($db, (int) $doc->id, (int) $vid);
beezicmsCliCheck('DI4: the rate is now 100 percent', $st['rate'] === 100.0 && $st['missing'] === array());

// ---- a new version restarts the acknowledgements
$v2id = $doc->addVersion($user, '1.1', 'Clarified the rules for personal devices');
$v2 = BeezicmsRegistry::make('docversion', $db);
$v2->fetch($v2id);
$v2->external_uri = 'https://example.invalid/aup2';
$v2->update($user);
$v2->submit($user);
$v2->approve($user);
$doc->fetch((int) $doc->id);
beezicmsCliCheck('the new version in force asks everyone again', (int) $doc->current_version_id === (int) $v2id && count(BeezicmsAck::pendingFor($db, (int) $alice->id)) === 1 && BeezicmsAck::status($db, (int) $doc->id, (int) $v2id)['done'] === 0);
beezicmsCliCheck('the old version can no longer be acknowledged', BeezicmsAck::acknowledge($db, $bob, (int) $vid) === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckNotInForce');

// ---- a document that does not ask for it, and the default audience
$doc2 = BeezicmsRegistry::make('doc', $db);
$doc2->label = 'No acknowledgement needed';
$doc2->doc_type = 'procedure';
$doc2->fk_user_owner = 1;
$doc2->create($user);
$w = $doc2->addVersion($user, '1.0');
$vv = BeezicmsRegistry::make('docversion', $db);
$vv->fetch($w);
$vv->external_uri = 'https://example.invalid/x';
$vv->update($user);
$vv->submit($user);
$vv->approve($user);
beezicmsCliCheck('a document without the option cannot be acknowledged', BeezicmsAck::acknowledge($db, $alice, (int) $w) === null && $GLOBALS['beezicmsAckError'] === 'BeezicmsErrorAckNotRequired');
$doc2->requires_ack = 1;
$doc2->update($user);
$doc2->fetch((int) $doc2->id);
$all = BeezicmsAck::audience($db, (int) $doc2->id);
beezicmsCliCheck('without a group the audience is every active internal user', in_array((int) $alice->id, $all, true) && in_array((int) $carol->id, $all, true) && count($all) >= 4);
$db->query("UPDATE ".$P."user SET statut = 0 WHERE rowid = ".(int) $carol->id);
beezicmsCliCheck('a disabled user is not in the audience', !in_array((int) $carol->id, BeezicmsAck::audience($db, (int) $doc2->id), true));
beezicmsCliFinish();
