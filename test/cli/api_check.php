<?php
declare(strict_types=1);

/**
 * \file    test/cli/api_check.php
 * \ingroup beezicms
 * \brief   REST API (spec 8.5, API2 to API4) called as PHP methods with a stub of Dolibarr's API access class, against a real database.
 *          Runs in a transaction rolled back.
 * Usage: php test/cli/api_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/includes/restler/framework/Luracast/Restler/AutoLoader.php';
return_restler_autoloader();
/** Registers Restler's autoloader as api/index.php does. */
function return_restler_autoloader(): void
{
	$loader = Luracast\Restler\AutoLoader::instance();
	spl_autoload_register($loader);
}
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
if (!class_exists('DolibarrApiAccess', false)) {
	/** Stand-in for Dolibarr's authentication class: only the logged user matters here. */
	class DolibarrApiAccess
	{
		/** @var User */
		public static $user;
	}
}
require_once __DIR__.'/../../class/api_beezicms.class.php';
use Luracast\Restler\RestException;

/** @var DoliDB $db */
/** @var User $user */
global $conf;
$P = MAIN_DB_PREFIX;
$day = 86400;
$count = static function (string $sql) use ($db): int {
	$r = $db->query($sql);
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (int) $o->n : -1;
};
$stub = static function (int $id, array $families) use ($db): User {
	$u = new User($db);
	$u->id = $id;
	$u->login = 'apistub'.$id;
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
/** Calls a callable and returns the HTTP code of the RestException it throws (0 when none). */
$code = static function (callable $f): int {
	try {
		$f();
		return 0;
	} catch (RestException $e) {
		return (int) $e->getCode();
	}
};
$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
beezicmsCliBegin();
$writer = $stub(871, array('context' => array('read', 'write', 'delete', 'approve'), 'risk' => array('read'), 'incident' => array('read', 'write'), 'trail' => array('read'), 'catalog' => array('read')));
$nobody = $stub(872, array());
$api = new BeezicmsApi();
DolibarrApiAccess::$user = $writer;

// ---- API2: rights
DolibarrApiAccess::$user = $nobody;
beezicmsCliCheck('API2: a user without any right gets 403 on a list', $code(fn () => $api->index('scopes')) === 403);
beezicmsCliCheck('API2: a user without any right gets 403 on a create', $code(fn () => $api->post('scopes', array('scope_text' => 'x'))) === 403);
beezicmsCliCheck('API2: a user without any right gets 403 on the dashboard figures of other families (they are left out)', $api->dashboard() === array());
beezicmsCliCheck('API2: the audit trail needs its own right', $code(fn () => $api->auditTrail()) === 403);
beezicmsCliCheck('API2: the catalog needs its own right', $code(fn () => $api->standards()) === 403);
DolibarrApiAccess::$user = $writer;
beezicmsCliCheck('an unknown resource is a 404', $code(fn () => $api->index('nonsense')) === 404);
beezicmsCliCheck('a user with read only gets 403 on a write of risks', $code(fn () => $api->post('risks', array('label' => 'x'))) === 403);

// ---- create, read, update (API3 origin)
$s = $api->post('scopes', array('scope_text' => 'Hosting and support of the portals', 'boundaries' => 'EU data centres'));
beezicmsCliCheck('a scope is created through the API with a reference', $s['id'] > 0 && strpos($s['ref'], 'SCP-') === 0 && $s['status'] === 0);
beezicmsCliCheck('API3: the trail row of the creation has the origin api', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_SCOPE_CREATE' AND object_id = ".$s['id']." AND origin = 'api'") === 1);
$g = $api->get('scopes', $s['id']);
beezicmsCliCheck('the record is read back', $g['scope_text'] === 'Hosting and support of the portals' && $g['boundaries'] === 'EU data centres');
beezicmsCliCheck('the list holds the record', in_array($s['id'], array_column($api->index('scopes', 't.rowid', 'DESC', 5), 'id'), true));
beezicmsCliCheck('a filter narrows the list', count($api->index('scopes', 't.rowid', 'ASC', 100, 0, "(t.rowid:=:".$s['id'].")")) === 1);
beezicmsCliCheck('a bad filter is a 400', $code(fn () => $api->index('scopes', 't.rowid', 'ASC', 100, 0, "(t.nonsense_field:=:1)")) >= 400);
beezicmsCliCheck('an unknown field is a 400', $code(fn () => $api->post('scopes', array('nonsense' => 1))) === 400);
beezicmsCliCheck('a protected field (status) is a 400', $code(fn () => $api->post('scopes', array('scope_text' => 'x', 'status' => 2))) === 400);
beezicmsCliCheck('a missing required field is a 422', $code(fn () => $api->post('scopes', array('boundaries' => 'x'))) === 422);
$u = $api->put('scopes', $s['id'], array('exclusions' => 'Office IT'));
beezicmsCliCheck('the record is updated', $u['exclusions'] === 'Office IT');
beezicmsCliCheck('API3: the update has the origin api', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_SCOPE_MODIFY' AND object_id = ".$s['id']." AND origin = 'api'") === 1);

// ---- workflow and API4
$api->submit('scopes', $s['id']);
$a = $api->approve('scopes', $s['id'], array('comment' => 'ok'));
beezicmsCliCheck('the record is submitted and approved through the API', $a['status'] === 2);
beezicmsCliCheck('API3: the approval has the origin api', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_SCOPE_APPROVE' AND object_id = ".$s['id']." AND origin = 'api'") === 1);
beezicmsCliCheck('API4: an approved record cannot be updated (409)', $code(fn () => $api->put('scopes', $s['id'], array('boundaries' => 'changed'))) === 409);
beezicmsCliCheck('API4: an approved record cannot be deleted (409)', $code(fn () => $api->delete('scopes', $s['id'])) === 409);
$nv = $api->newversion('scopes', $s['id']);
beezicmsCliCheck('a new version is a draft with the next number', $nv['status'] === 0 && (int) $nv['version'] === 2);
$d = $api->delete('scopes', $nv['id']);
beezicmsCliCheck('a draft can be deleted', $d['success']['code'] === 200 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_scope WHERE rowid = ".$nv['id']) === 0);
beezicmsCliCheck('self-approval needs the justification (separation of duties applies through the API)', (function () use ($api, $conf, $code) {
	$conf->global->BEEZICMS_APPROVAL_SEPARATION = '1';
	$x = $api->post('scopes', array('scope_text' => 'Second scope'));
	$api->submit('scopes', $x['id']);
	$c = $code(fn () => $api->approve('scopes', $x['id'], array('comment' => 'self')));
	$conf->global->BEEZICMS_APPROVAL_SEPARATION = '0';
	return $c === 422;
})());

// ---- incidents: timeline, raise nc
$inc = $api->post('incidents', array('title' => 'API reported outage', 'category' => 'service_outage', 'description' => 'The portal was down', 'date_detected' => '2026-11-30 10:15'));
beezicmsCliCheck('an incident is created with a date and time', $inc['id'] > 0 && (int) $inc['date_detected'] > 0);
$tl = $api->incidentLog($inc['id'], array('entry' => 'Restarted the service'));
beezicmsCliCheck('a timeline entry is appended', count($tl['timeline']) === 2);
beezicmsCliCheck('an empty timeline entry is refused', $code(fn () => $api->incidentLog($inc['id'], array('entry' => ''))) >= 400);
beezicmsCliCheck('the workflow actions of the record are listed', in_array('assess', array_column($api->workflows('incidents', $inc['id']), 'action'), true));
beezicmsCliCheck('an action that is not available is a 409', $code(fn () => $api->workflow('incidents', $inc['id'], 'resolve')) === 409);

// ---- catalog, trail, dashboard
$st = $api->standards();
beezicmsCliCheck('the standards are listed', count($st) >= 3);
$iso = 0;
foreach ($st as $x) {
	if ($x['code'] === 'ISO27001') {
		$iso = $x['id'];
	}
}
$reqs = $api->standardRequirements($iso, 'control');
beezicmsCliCheck('the 93 controls of ISO/IEC 27001:2022 are returned with their titles', count($reqs) === 93 && $reqs[0]['title'] !== '');
beezicmsCliCheck('the catalog output has no official text', strpos(json_encode($reqs), 'official_text') === false);
$m = $api->requirementMappings($reqs[0]['id']);
beezicmsCliCheck('the mappings of a control are returned', is_array($m));
beezicmsCliCheck('the audit trail is readable with a filter', count($api->auditTrail('beezicms_scope', $s['id'])) >= 3);
beezicmsCliCheck('API2: the catalog import needs the write right', $code(fn () => $api->catalogImport(array('package' => array()))) === 403);
beezicmsCliCheck('the dashboard figures follow the rights', isset($api->dashboard()['incidents_open']) && !isset($api->dashboard()['ai_systems_without_assessment']));
DolibarrApiAccess::$user = $user;
$exp = $api->catalogExport();
beezicmsCliCheck('the catalog export gives the CSV files', is_array($exp) && count($exp) >= 4);
$imp = $api->catalogImport(array('package' => array('manifest' => array(), 'standards' => array(), 'requirements' => array(), 'mapping' => array(), 'objtype' => array(), 'mr_inputs' => array())));
beezicmsCliCheck('the catalog import is a dry run by default', isset($imp['dry_run']) && $imp['dry_run'] === true && $imp['applied'] === false);
$vr = $api->auditTrailVerify();
beezicmsCliCheck('the trail verification returns the result and the anchor', array_key_exists('valid', $vr) && isset($vr['anchor']['short']));
// ---- evidence package through the API
DolibarrApiAccess::$user = $writer;
beezicmsCliCheck('API2: a package needs the export create right', $code(fn () => $api->exportRequest(array('standard' => 'ISO27001', 'date_from' => '2026-01-01', 'date_to' => '2026-06-30'))) === 403);
DolibarrApiAccess::$user = $user;
$pk = $api->exportRequest(array('standard' => 'ISO27001', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'files' => 0, 'trail' => 0));
beezicmsCliCheck('a package is requested and built through the API', $pk['id'] > 0 && $pk['status'] === 2 && strlen((string) $pk['sha256']) === 64);
$dl = $api->exportDownload($pk['id']);
beezicmsCliCheck('the package is downloaded as base64 with the same SHA-256, and the download is in the trail', hash('sha256', (string) base64_decode($dl['content_base64'])) === $pk['sha256'] && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE event_code = 'BEEZICMS_EXPORT_DOWNLOAD' AND object_id = ".$pk['id']." AND origin = 'api'") === 1);
beezicmsCliCheck('an unknown standard is a 404', $code(fn () => $api->exportRequest(array('standard' => 'NOPE', 'date_from' => '2026-01-01', 'date_to' => '2026-02-01'))) === 404);
beezicmsCliCheck('a bad period is refused', $code(fn () => $api->exportRequest(array('standard' => 'ISO27001', 'date_from' => '2026-05-01', 'date_to' => '2026-02-01'))) >= 400);
$jobObj = new BeezicmsExportPkg($db);
$jobObj->fetch($pk['id']);
@unlink(BeezicmsExportPkg::fileOf($jobObj));
@rmdir(dirname(BeezicmsExportPkg::fileOf($jobObj)));
beezicmsCliFinish();
