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
 * \file    change_export.php
 * \ingroup beezicms
 * \brief   Export of the change log as CSV (spec 6.16, CH3). It is also part of the evidence package once that exists.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmschange.class.php';

beezicmsStartPage('improvement', 'read');
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="change_log_'.dol_print_date(dol_now(), '%Y%m%d').'.csv"');
print BeezicmsChange::exportCsv($db);
exit;
