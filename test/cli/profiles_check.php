<?php
declare(strict_types=1);

/**
 * \file    test/cli/profiles_check.php
 * \ingroup beezicms
 * \brief   Profiles of Dolibarr's Export and Import modules (spec 8.4): the core importer is run on a synthetic row, as the import
 *          page does. Runs in a transaction rolled back.
 * Usage: php test/cli/profiles_check.php /path/to/dolibarr/htdocs
 */

require_once __DIR__.'/beezicms_cli_bootstrap.inc.php';
require_once DOL_DOCUMENT_ROOT.'/imports/class/import.class.php';
require_once DOL_DOCUMENT_ROOT.'/exports/class/export.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/import/import_csv.modules.php';
require_once __DIR__.'/../../class/beezicmsregistry.class.php';
require_once __DIR__.'/../../class/beezicmsimporttrail.class.php';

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
$langs->load('beezicms@beezicms');
beezicmsCliBegin();

// ---- export profiles
$exp = new Export($db);
$exp->load_arrays($user, 'beezicms_asset');
beezicmsCliCheck('the asset export profile exists with its fields and the read right of the register', isset($exp->array_export_code[0]) && $exp->array_export_code[0] === 'beezicms_asset' && isset($exp->array_export_fields[0]['t.label']) && !isset($exp->array_export_fields[0]['t.note_private']) && !empty($exp->array_export_perms[0]));
$all = new Export($db);
$all->load_arrays($user);
$codes = array();
foreach ($all->array_export_code as $c) {
	$codes[] = $c;
}
beezicmsCliCheck('the registers without personal data have an export profile, the people registers have none', in_array('beezicms_risk', $codes, true) && in_array('beezicms_supplier', $codes, true) && !in_array('beezicms_hrcheck', $codes, true) && !in_array('beezicms_training', $codes, true));

// ---- import profile, run by the core importer
$imp = new Import($db);
$imp->load_arrays($user, 'beezicms_asset');
beezicmsCliCheck('the asset import profile exists, inserts only (no update key) and is offered to a writer', isset($imp->array_import_code[0]) && $imp->array_import_code[0] === 'beezicms_asset' && $imp->array_import_updatekeys[0] === array() && isset($imp->array_import_fields[0]['t.asset_type']) && !isset($imp->array_import_fields[0]['t.status']) && !isset($imp->array_import_fields[0]['t.ref']));
$csv = new ImportCsv($db, 'csv');
$match = array(1 => 't.label', 2 => 't.asset_type', 3 => 't.fk_user_owner');
$rec = array(array('val' => 'Imported laptop', 'type' => 1), array('val' => 'hardware', 'type' => 1), array('val' => $user->login, 'type' => 1));

$before = $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_asset");
$res = $csv->import_insert($rec, $match, $imp, 3, 'beeztest', array());
$after = $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_asset");
beezicmsCliCheck('the core importer inserted one row ('.json_encode($csv->errors).')', $res >= 0 && $after === $before + 1);
$row = $db->fetch_object($db->query("SELECT * FROM ".$P."beezicms_asset WHERE label = 'Imported laptop' ORDER BY rowid DESC LIMIT 1"));
beezicmsCliCheck('the row has a reference from the numbering mask, the entity, the creator and the creation date', $row && preg_match('/^AST-[0-9]{4}-[0-9]+$/', (string) $row->ref) === 1 && (int) $row->entity === (int) $conf->entity && (int) $row->fk_user_creat === (int) $user->id && !empty($row->date_creation));
beezicmsCliCheck('the status is the initial one of the register', $row && (int) $row->status === (int) (new BeezicmsAsset($db))->initialStatus);
beezicmsCliCheck('no trail row exists yet', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE object_type = 'beezicms_asset' AND object_id = ".(int) $row->rowid) === 0);

// ---- trail row written afterwards, before the next change
$cron = new BeezicmsImportTrail($db);
beezicmsCliCheck('the cron job writes the missing trail row', $cron->run() === 0 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE object_type = 'beezicms_asset' AND object_id = ".(int) $row->rowid." AND event_code = 'BEEZICMS_ASSET_IMPORT' AND origin = 'import' AND fk_user = ".(int) $user->id) === 1);
beezicmsCliCheck('the review dates were set as for a created record', $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_asset WHERE rowid = ".(int) $row->rowid." AND date_next_review IS NOT NULL AND review_interval_months > 0") === 1);
$res = $csv->import_insert(array(array('val' => 'Second imported asset', 'type' => 1), array('val' => 'hardware', 'type' => 1), array('val' => $user->login, 'type' => 1)), $match, $imp, 3, 'beeztest', array());
$row2 = $db->fetch_object($db->query("SELECT rowid FROM ".$P."beezicms_asset WHERE label = 'Second imported asset' ORDER BY rowid DESC LIMIT 1"));
$a2 = BeezicmsRegistry::make('asset', $db);
$a2->fetch((int) $row2->rowid);
$a2->label = 'Second imported asset (edited)';
$up = $a2->update($user);
beezicmsCliCheck('editing an imported record writes its import row first, then the update row', $up > 0 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_audittrail WHERE object_type = 'beezicms_asset' AND object_id = ".(int) $row2->rowid." AND event_code IN ('BEEZICMS_ASSET_IMPORT', 'BEEZICMS_ASSET_MODIFY')") === 2 && $count("SELECT COUNT(*) AS n FROM ".$P."beezicms_asset WHERE rowid = ".(int) $row2->rowid." AND label = 'Second imported asset (edited)'") === 1);
$tr = new BeezicmsAuditTrail($db);
$v = $tr->verify(null, false);
beezicmsCliCheck('the trail chain is valid', !empty($v['valid']));

// ---- a user without the write right: no profile, and the computed column refuses the row
$reader = new User($db);
$reader->id = 862;
$reader->rights = new stdClass();
$reader->rights->beezicms = new stdClass();
$reader->rights->beezicms->risk = new stdClass();
$reader->rights->beezicms->risk->write = 1;
require_once __DIR__.'/../../lib/beezicmsprofiles.lib.php';
$ro = array_map(static function ($p) {
	return $p['code'];
}, beezicmsImportProfiles($db, $reader));
beezicmsCliCheck('a user sees only the import profiles of the registers they may write', $ro === array('beezicms_asset', 'beezicms_risk'));
$GLOBALS['user'] = $reader;
$helper = new BeezicmsImportHelperParty($db);
$dummy = array();
beezicmsCliCheck('the computed reference refuses a user without the write right', $helper->ref($dummy, array(), 0) === '' && $helper->error !== '');
$GLOBALS['user'] = $user;

beezicmsCliFinish();
