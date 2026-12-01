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
 * \file    register_pdf.php
 * \ingroup beezicms
 * \brief   PDF of a whole register (risk register, documented information register, legal register): built on request and sent to
 *          the browser; the footer prints the audit trail anchor. Needs the read right of the register.
 */

require_once __DIR__.'/lib/beezicms_bootstrap.inc.php';
require_once __DIR__.'/class/beezicmspdf.class.php';

$rights = array('riskregister' => 'risk', 'docregister' => 'docs', 'legal' => 'legal');
$reg = GETPOST('register', 'aZ09');
if (!isset($rights[$reg])) {
	accessforbidden();
}
beezicmsStartPage($rights[$reg], 'read');
require_once __DIR__.'/class/beezicmsauditoraccess.class.php';
BeezicmsAuditorAccess::logView($db, $user, 'register_pdf.php '.GETPOST('register', 'aZ09').GETPOST('object', 'aZ09'));
$bytes = BeezicmsPdf::generate($db, $user, $reg, null);
if ($bytes === null) {
	setEventMessages(beezicmsErrorText((string) $GLOBALS['beezicmsPdfError']), null, 'errors');
	header('Location: '.dol_buildpath('/beezicms/beezicmsindex.php', 1));
	exit;
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName($reg.'_'.dol_print_date(dol_now(), '%Y%m%d')).'.pdf"');
header('Content-Length: '.strlen($bytes));
print $bytes;
exit;
