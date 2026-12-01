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
 * \file    register_csv.php
 * \ingroup beezicms
 * \brief   CSV export of a whole register (spec 8.4): UTF-8, header row, ISO 8601 dates, user fields as logins. The private note is
 *          included only for a user who may write the register. A cell that starts with = + - @ is prefixed with a quote.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmsexport.class.php';

$slug = GETPOST('object', 'aZ09');
$obj = BeezicmsRegistry::make($slug, $db);
if ($obj === null || $slug === 'export') {
	accessforbidden();
}
beezicmsStartPage($obj->family, 'read');
require_once __DIR__.'/class/beezicmsauditoraccess.class.php';
BeezicmsAuditorAccess::logView($db, $user, 'register_csv.php '.GETPOST('register', 'aZ09').GETPOST('object', 'aZ09'));
$csv = BeezicmsExport::registerCsv($db, $slug, '', 0, array('private_notes' => $obj->can($user, 'write'), 'personal' => $user->hasRight('beezicms', 'people', 'read')));
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName($slug.'_'.dol_print_date(dol_now(), '%Y%m%d')).'.csv"');
print "\xEF\xBB\xBF".($csv !== '' ? $csv : 'ref'."\n");
exit;
