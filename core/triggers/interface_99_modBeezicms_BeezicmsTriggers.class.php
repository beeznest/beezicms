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
 * \file    core/triggers/interface_99_modBeezicms_BeezicmsTriggers.class.php
 * \ingroup beezicms
 * \brief   Triggers (spec 9.4). The audit trail is not written by triggers: the object classes write it in the same transaction as the
 *          change and then call the integration trigger BEEZICMS_<OBJECT>_<EVENT>, so that other modules, notifications and webhooks
 *          can react. This file listens to a few core events:
 *          COMPANY_DELETE   refuses the deletion of a third party that a supplier evaluation, an interested party, an AI system or a
 *                           legal requirement uses (the history must stay readable);
 *          USER_DISABLE     writes the records the user owns to the audit trail, so they can be reassigned;
 *          TICKET_CREATE    proposes an incident when the Ticket module is enabled and the ticket category is the one set in the setup.
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Class of triggers of the BeezICMS module
 */
class InterfaceBeezicmsTriggers extends DolibarrTriggers
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->family = 'beezicms';
		$this->description = 'BeezICMS triggers.';
		$this->version = self::VERSIONS['dev'];
		$this->picto = 'fa-shield-alt';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 *
	 * @param  string       $action Event action code
	 * @param  CommonObject $object Object
	 * @param  User         $user   User
	 * @param  Translate    $langs  Language object
	 * @param  Conf         $conf   Configuration
	 * @return int                  Less than 0 refuses the action, 0 nothing done, more than 0 done
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('beezicms')) {
			return 0;
		}
		dol_include_once('/beezicms/class/beezicmsownership.class.php');
		switch ($action) {
			case 'COMPANY_DELETE':
				$langs->load('beezicms@beezicms');
				$use = BeezicmsOwnership::thirdpartyUse($this->db, (int) $object->id);
				$blocking = array_intersect_key($use, array_flip(array('supplier', 'party', 'aisystem', 'legal')));
				if ($blocking) {
					$parts = array();
					foreach ($blocking as $k => $n) {
						$parts[] = $n.' '.$langs->trans('BeezicmsUse_'.$k);
					}
					$this->errors[] = $langs->trans('BeezicmsErrorThirdpartyUsed', implode(', ', $parts));
					return -1;
				}
				return 0;
			case 'USER_DISABLE':
				dol_include_once('/beezicms/class/beezicmsaudittrail.class.php');
				$owned = BeezicmsOwnership::ownedBy($this->db, (int) $object->id);
				if ($owned) {
					$diff = array();
					foreach ($owned as $slug => $n) {
						$diff[] = array('field' => $slug, 'old' => $n, 'new' => null);
					}
					(new BeezicmsAuditTrail($this->db))->record($user, 'BEEZICMS_OWNER_DISABLED', 'user', (int) $object->id, (string) $object->login, $diff, 'The user was disabled while owning these records');
				}
				return 0;
			case 'TICKET_CREATE':
				if (!isModEnabled('ticket') || getDolGlobalString('BEEZICMS_TICKET_CATEGORY') === '' || (string) ($object->category_code ?? '') !== getDolGlobalString('BEEZICMS_TICKET_CATEGORY')) {
					return 0;
				}
				dol_include_once('/beezicms/class/beezicmsincident.class.php');
				$i = new BeezicmsIncident($this->db);
				$i->title = dol_trunc((string) ($object->subject ?? ''), 200);
				$i->category = 'other';
				$i->description = trim((string) ($object->message ?? '')) !== '' ? (string) $object->message : (string) $object->subject;
				$i->date_detected = dol_now();
				$i->reported_by = 'ticket '.(string) ($object->ref ?? '');
				return $i->create($user, 'ui') > 0 ? 1 : 0;
		}
		return 0;
	}
}
