<?php
declare(strict_types=1);

/**
 * \file    test/cli/topmgmt_check.php
 * \ingroup beezicms
 * \brief   BEEZICMS_TOP_MANAGEMENT_GROUP_ID (spec D6): approval of top management records is reserved to the group when it is set.
 *          Runs in a transaction rolled back.
 * Usage: php test/cli/topmgmt_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX;
$now = dol_now();
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
beezicmsCliBegin();

$mk = static function (string $login) use ($db, $conf, $now): User {
	$db->query("INSERT INTO ".MAIN_DB_PREFIX."user (login, entity, statut, datec, lastname, admin) VALUES ('".$db->escape($login)."', ".(int) $conf->entity.", 1, '".$db->idate($now)."', 'Test', 0)");
	$u = new User($db);
	$u->fetch((int) $db->last_insert_id(MAIN_DB_PREFIX.'user'));
	$u->rights = new stdClass();
	$u->rights->beezicms = new stdClass();
	foreach (array('context', 'docs', 'risk', 'improvement', 'soa') as $f) {
		$u->rights->beezicms->$f = new stdClass();
		$u->rights->beezicms->$f->read = 1;
		$u->rights->beezicms->$f->write = 1;
		$u->rights->beezicms->$f->approve = 1;
	}
	return $u;
};
$boss = $mk('beez_top_boss');
$other = $mk('beez_top_other');
$db->query("INSERT INTO ".$P."usergroup (nom, entity, datec) VALUES ('Top test group', ".(int) $conf->entity.", '".$db->idate($now)."')");
$gid = (int) $db->last_insert_id($P.'usergroup');
$db->query("INSERT INTO ".$P."usergroup_user (entity, fk_user, fk_usergroup) VALUES (".(int) $conf->entity.", ".(int) $boss->id.", ".$gid.")");

$newScope = static function () use ($db, $user) {
	$s = BeezicmsRegistry::make('scope', $db);
	$s->statement = 'Top management test scope';
	$s->fk_user_owner = 1;
	$s->create($user);
	$s->submit($user);
	return $s;
};

$conf->global->BEEZICMS_TOP_MANAGEMENT_GROUP_ID = '0';
beezicmsCliCheck('without a group anybody with the right approves', beezicmsIsTopManagement($other) === true);
$s = $newScope();
beezicmsCliCheck('the scope is approved by a user outside any group when none is set', $s->approve($other) > 0);

$conf->global->BEEZICMS_TOP_MANAGEMENT_GROUP_ID = (string) $gid;
beezicmsCliCheck('a member of the group is top management, another user is not', beezicmsIsTopManagement($boss) === true && beezicmsIsTopManagement($other) === false);
$s = $newScope();
beezicmsCliCheck('the scope cannot be approved outside the group', $s->approve($other) < 0 && $s->error === 'BeezicmsErrorTopManagement');
$chk = $s;
beezicmsCliCheck("the scope is still waiting for approval (status ".$chk->status.")", (int) $chk->status === 1);
beezicmsCliCheck('a member of the group approves it', $s->approve($boss) > 0);
$s2 = $newScope();
beezicmsCliCheck('an administrator outside the group is not exempt', $s2->approve($user) < 0 && $s2->error === 'BeezicmsErrorTopManagement');

$soa = BeezicmsRegistry::make('soa', $db);
$std = (int) $db->fetch_object($db->query("SELECT rowid FROM ".$P."beezicms_standard WHERE code = 'ISO27001' AND entity = 0 LIMIT 1"))->rowid;
$soa->fk_standard = $std;
$soa->create($user);
$soa->status = 1; // in review: the readiness rules of the lines are not what this check is about
beezicmsCliCheck("the Statement of Applicability is reserved too (".$soa->error.")", $soa->approve($other) < 0 && $soa->error === "BeezicmsErrorTopManagement");

$doc = BeezicmsRegistry::make('doc', $db);
$doc->label = 'Top policy';
$doc->doc_type = 'policy';
$doc->fk_user_owner = 1;
$doc->create($user);
$vid = $doc->addVersion($user, '1.0');
$v = BeezicmsRegistry::make('docversion', $db);
$v->fetch($vid);
$v->external_uri = 'https://example.invalid/policy';
$v->update($user);
$v->submit($user);
beezicmsCliCheck('a policy version is reserved to the group', $v->approve($other) < 0 && $v->error === 'BeezicmsErrorTopManagement');
$doc2 = BeezicmsRegistry::make('doc', $db);
$doc2->label = 'Top procedure';
$doc2->doc_type = 'procedure';
$doc2->fk_user_owner = 1;
$doc2->create($user);
$vid2 = $doc2->addVersion($user, '1.0');
$v2 = BeezicmsRegistry::make('docversion', $db);
$v2->fetch($vid2);
$v2->external_uri = 'https://example.invalid/procedure';
$v2->update($user);
$v2->submit($user);
beezicmsCliCheck('a procedure version is not reserved', $v2->approve($other) > 0);

beezicmsCliFinish();
