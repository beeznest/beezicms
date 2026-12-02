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
 * \file    core/modules/modBeezicms.class.php
 * \ingroup beezicms
 * \brief   Descriptor of BeezICMS, the Integrated Compliance Management System module (ISO/IEC 27001, ISO 9001, ISO/IEC 42001).
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * BeezICMS. The technical name is lowercase because Dolibarr derives paths and constants from it.
 */
class modBeezicms extends DolibarrModules
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;
		$this->db = $db;

		// TEMPORARY module number (spec decision D2): the maintainer reserves the official one on the Dolibarr wiki
		// (https://wiki.dolibarr.org/index.php/List_of_modules_id). It is the only place the number is written; the right
		// ids below and the language keys Module<number>Name/Desc follow it.
		$this->numero = 500100;
		$this->rights_class = 'beezicms';
		$this->family = 'other';
		$this->module_position = '90';
		$this->name = 'beezicms';
		$this->description = 'Integrated Compliance Management System (ISO/IEC 27001, ISO 9001, ISO/IEC 42001) and audit management';
		$this->descriptionlong = 'BeezICMS holds the documented information of one management system that answers to several standards: catalog, registers, audits, nonconformities, management review and evidence packages, with a tamper-evident audit trail.';
		$this->editor_name = 'BeezNest Belgium SRL';
		$this->editor_url = 'https://www.beeznest.com';
		$this->version = '0.1.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-shield-alt';

		$this->module_parts = array(
			'triggers' => 1,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(),
			'js' => array(),
			'hooks' => array('data' => array('thirdpartycard'), 'entity' => '0'),
			'moduleforexternal' => 0,
		);

		$this->dirs = array('/beezicms/temp');
		$this->config_page_url = array('setup.php@beezicms');
		$this->hidden = false;
		$this->depends = array('modSociete', 'modAgenda', 'modCron', 'modECM');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('beezicms@beezicms');
		$this->phpmin = array(8, 1);
		// Built for Dolibarr 24.0 and 25 (the spec said 25 only: the maintainer asked for both). Anything newer than 24.0
		// must be guarded in the code (see AGENTS.md, "Core compatibility").
		$this->need_dolibarr_version = array(24, 0);
		$this->need_javascript_ajax = 0;
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array(
			array('BEEZICMS_APPROVAL_SEPARATION', 'chaine', '1', 'Self-approval: 0 allowed, 1 justification required, 2 refused', 0, 'current', 0),
			array('BEEZICMS_REMINDER_LEAD_DAYS', 'chaine', '14', 'Days before a due date when a reminder is created', 0, 'current', 0),
			array('BEEZICMS_ESCALATION_DAYS', 'chaine', '14', 'Days after the due date when the manager is told', 0, 'current', 0),
			array('BEEZICMS_REMINDER_EMAIL', 'chaine', '0', 'Daily e-mail digest (0 = agenda events only)', 0, 'current', 0),
			array('BEEZICMS_DEFAULT_REVIEW_MONTHS', 'chaine', '12', 'Default review interval in months', 0, 'current', 0),
			array('BEEZICMS_MEASUREMENT_EDIT_DAYS', 'chaine', '7', 'Days during which a measurement can be edited freely', 0, 'current', 0),
			array('BEEZICMS_EXPORT_SYNC_MAX_FILES', 'chaine', '200', 'Above this, evidence packages are built by cron', 0, 'current', 0),
			array('BEEZICMS_EXPORT_OFFICIAL_TEXT', 'chaine', '0', 'Allow licensed official text in exports', 0, 'current', 0),
			array('BEEZICMS_ALLOW_OFFICIAL_TEXT_IMPORT', 'chaine', '0', 'Allow importing official text', 0, 'current', 0),
			array('BEEZICMS_RISK_ACCEPT_THRESHOLD', 'chaine', 'low', 'Highest residual risk level accepted without confirmation (a code of the risk level dictionary)', 0, 'current', 0),
			array('BEEZICMS_RISK_ACCEPT_DELEGATE', 'chaine', '0', 'Let a user with the approve right accept a residual risk for its owner', 0, 'current', 0),
			array('BEEZICMS_MAX_FILE_MB', 'chaine', '20', 'Maximum size of an uploaded file in MB', 0, 'current', 0),
			array('BEEZICMS_TRAIL_HMAC', 'chaine', '1', 'Add an HMAC to every audit trail row', 0, 'current', 0),
			array('BEEZICMS_AI_TRANSLATE', 'chaine', '0', 'Allow translating catalog titles with the AI service of Dolibarr', 0, 'current', 0),
			array('BEEZICMS_AI_TIMEOUT', 'chaine', '120', 'Time limit in seconds of one call to the AI service', 0, 'current', 0),
		);

		$this->tabs = array(
			'user:+beezicmsuser:BeezICMS:beezicms@beezicms:isModEnabled("beezicms") && $user->hasRight("beezicms", "people", "read"):/beezicms/user_tab.php?id=__ID__',
			'thirdparty:+beezicmsai:BeezicmsAiTab:beezicms@beezicms:isModEnabled("beezicms") && getDolGlobalInt("BEEZICMS_AI_ACTIVE") && $user->hasRight("beezicms", "ai", "read"):/beezicms/ai_tab.php?socid=__ID__',
			'thirdparty:+beezicmssupplier:BeezicmsSupplierTab:beezicms@beezicms:isModEnabled("beezicms") && $user->hasRight("beezicms", "supplier", "read"):/beezicms/supplier_tab.php?socid=__ID__',
		);

		$this->dictionaries = array(
			'langs' => 'beezicms@beezicms',
			'tabname' => array(),
			'tablib' => array(),
			'tabsql' => array(),
			'tabsqlsort' => array(),
			'tabfield' => array(),
			'tabfieldvalue' => array(),
			'tabfieldinsert' => array(),
			'tabrowid' => array(),
			'tabcond' => array(),
			'tabhelp' => array(),
		);
		$dicts = array(
			'likelihood' => array('BeezicmsDictLikelihood', 'code,label,value,position', 'f.value'),
			'impact' => array('BeezicmsDictImpact', 'code,label,value,position', 'f.value'),
			'risklevel' => array('BeezicmsDictRiskLevel', 'code,label,value_min,value_max,position', 'f.value_min'),
			'classification' => array('BeezicmsDictClassification', 'code,label,description,position', 'f.position'),
			'issue_category' => array('BeezicmsDictIssueCategory', 'code,label,description,position', 'f.position'),
			'party_category' => array('BeezicmsDictPartyCategory', 'code,label,description,position', 'f.position'),
			'doc_type' => array('BeezicmsDictDocType', 'code,label,description,position', 'f.position'),
			'asset_type' => array('BeezicmsDictAssetType', 'code,label,description,position', 'f.position'),
			'ai_role' => array('BeezicmsDictAiRole', 'code,label,description,position', 'f.position'),
			'supplier_criteria' => array('BeezicmsDictSupplierCriteria', 'code,label,description,position', 'f.position'),
			'incident_category' => array('BeezicmsDictIncidentCategory', 'code,label,description,position', 'f.position'),
			'nc_source' => array('BeezicmsDictNcSource', 'code,label,description,position', 'f.position'),
		);
		foreach ($dicts as $name => $d) {
			$table = MAIN_DB_PREFIX.'c_beezicms_'.$name;
			$fields = explode(',', $d[1]);
			$this->dictionaries['tabname'][] = $table;
			$this->dictionaries['tablib'][] = $d[0];
			$this->dictionaries['tabsql'][] = 'SELECT f.rowid as rowid, f.'.implode(', f.', $fields).', f.active FROM '.$table.' as f';
			$this->dictionaries['tabsqlsort'][] = $d[2].' ASC';
			$this->dictionaries['tabfield'][] = $d[1];
			$this->dictionaries['tabfieldvalue'][] = $d[1];
			$this->dictionaries['tabfieldinsert'][] = $d[1];
			$this->dictionaries['tabrowid'][] = 'rowid';
			$this->dictionaries['tabcond'][] = isModEnabled('beezicms');
			$this->dictionaries['tabhelp'][] = array('code' => 'BeezicmsDictCodeHelp');
		}

		$this->boxes = array(
			0 => array('file' => 'beezicmsmyactions.php@beezicms', 'note' => 'BeezicmsBoxMyActionsNote', 'enabledbydefaulton' => 'Home'),
			1 => array('file' => 'beezicmsoverdue.php@beezicms', 'note' => 'BeezicmsBoxOverdueNote', 'enabledbydefaulton' => 'Home'),
			2 => array('file' => 'beezicmsopennc.php@beezicms', 'note' => 'BeezicmsBoxOpenNcsNote', 'enabledbydefaulton' => 'Home'),
		);

		$this->cronjobs = array(
			0 => array(
				'label' => 'BeezicmsCronVerifyTrail',
				'jobtype' => 'method',
				'class' => '/beezicms/class/beezicmsaudittrail.class.php',
				'objectname' => 'BeezicmsAuditTrail',
				'method' => 'verifyChain',
				'parameters' => '',
				'comment' => 'Recomputes the hash chain of the audit trail and stores the result',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'status' => 1,
				'test' => 'isModEnabled("beezicms")',
				'priority' => 50,
			),
		);

		$this->cronjobs[1] = array(
			'label' => 'BeezicmsCronVerifySeals',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsfiles.class.php',
			'objectname' => 'BeezicmsFiles',
			'method' => 'verifyAll',
			'parameters' => '',
			'comment' => 'Recomputes the SHA-256 of every sealed file and reports the ones that no longer match',
			'frequency' => 1,
			'unitfrequency' => 86400,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 51,
		);

		$this->cronjobs[2] = array(
			'label' => 'BeezicmsCronReminders',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsreminder.class.php',
			'objectname' => 'BeezicmsReminder',
			'method' => 'runDaily',
			'parameters' => '',
			'comment' => 'Creates agenda events for review dates, actions, audits, measurements, trainings and expiring competences that are due or overdue',
			'frequency' => 1,
			'unitfrequency' => 86400,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 52,
		);

		$this->cronjobs[3] = array(
			'label' => 'BeezicmsCronExports',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsexportpkg.class.php',
			'objectname' => 'BeezicmsExportPkg',
			'method' => 'processQueue',
			'parameters' => '',
			'comment' => 'Builds the queued evidence packages',
			'frequency' => 5,
			'unitfrequency' => 60,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 53,
		);

		$this->cronjobs[4] = array(
			'label' => 'BeezicmsCronAuditorExpiry',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsauditoraccess.class.php',
			'objectname' => 'BeezicmsAuditorAccess',
			'method' => 'expireDue',
			'parameters' => '',
			'comment' => 'Ends the temporary external auditor accesses whose expiry date has passed',
			'frequency' => 1,
			'unitfrequency' => 86400,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 54,
		);

		$this->cronjobs[5] = array(
			'label' => 'BeezicmsCronKpi',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmskpi.class.php',
			'objectname' => 'BeezicmsKpi',
			'method' => 'snapshot',
			'parameters' => '',
			'comment' => 'Stores the dashboard figures once a month so that trends can be shown',
			'frequency' => 30,
			'unitfrequency' => 86400,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 55,
		);

		$this->cronjobs[6] = array(
			'label' => 'BeezicmsCronAssistantPurge',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsassistant.class.php',
			'objectname' => 'BeezicmsAssistant',
			'method' => 'purgeOld',
			'parameters' => '',
			'comment' => 'Deletes the stored assistant conversations older than the retention',
			'frequency' => 1,
			'unitfrequency' => 86400,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 56,
		);

		$this->cronjobs[7] = array(
			'label' => 'BeezicmsCronImportTrail',
			'jobtype' => 'method',
			'class' => '/beezicms/class/beezicmsimporttrail.class.php',
			'objectname' => 'BeezicmsImportTrail',
			'method' => 'run',
			'parameters' => '',
			'comment' => 'Writes the audit trail rows of the records loaded with the Dolibarr Import module',
			'frequency' => 1,
			'unitfrequency' => 3600,
			'status' => 1,
			'test' => 'isModEnabled("beezicms")',
			'priority' => 57,
		);

		// Permissions (spec 9.3). Ids are numero + a three-digit suffix: family index * 10 + permission index.
		$families = array(
			'catalog' => array(array('read', 'Read the standards catalog', 1), array('write', 'Import and edit the standards catalog and its translations', 0)),
			'context' => array(array('read', 'Read scope, issues, interested parties and processes', 1), array('write', 'Create and update scope, issues, interested parties and processes', 0), array('delete', 'Delete draft context records', 0), array('approve', 'Approve the scope', 0)),
			'docs' => array(array('read', 'Read the documented information register', 1), array('write', 'Create and update documented information', 0), array('delete', 'Delete draft documents', 0), array('approve', 'Approve document versions', 0)),
			'risk' => array(array('read', 'Read assets, risks and treatment plans', 0), array('write', 'Create and update assets, risks and treatment plans', 0), array('delete', 'Delete draft risks and assets', 0), array('approve', 'Accept residual risks and approve treatment plans', 0)),
			'soa' => array(array('read', 'Read Statements of Applicability', 0), array('write', 'Edit Statements of Applicability', 0), array('approve', 'Approve Statements of Applicability', 0)),
			'ai' => array(array('read', 'Read AI systems and impact assessments', 0), array('write', 'Create and update AI systems and impact assessments', 0), array('delete', 'Delete draft AI records', 0), array('approve', 'Approve AI system impact assessments', 0)),
			'objective' => array(array('read', 'Read objectives and measurements', 1), array('write', 'Create and update objectives and measurements', 0), array('approve', 'Edit old measurements and approve objectives', 0)),
			'audit' => array(array('read', 'Read audits', 0), array('write', 'Plan audits and record findings', 0), array('delete', 'Delete planned audits', 0), array('approve', 'Approve audit programmes and reports', 0)),
			'improvement' => array(array('read', 'Read nonconformities, actions and changes', 1), array('write', 'Create and update nonconformities, actions and changes', 0), array('delete', 'Delete draft nonconformities and actions', 0), array('approve', 'Verify effectiveness and close nonconformities', 0)),
			'incident' => array(array('report', 'Report an incident', 1), array('read', 'Read incidents', 0), array('write', 'Handle incidents', 0), array('approve', 'Close incidents', 0)),
			'review' => array(array('read', 'Read management reviews', 0), array('write', 'Prepare management reviews', 0), array('approve', 'Approve management reviews', 0)),
			'people' => array(array('read', 'Read roles, competence and training records', 0), array('write', 'Edit roles, competence and training records', 0), array('delete', 'Delete draft people records', 0)),
			'supplier' => array(array('read', 'Read supplier evaluations', 0), array('write', 'Evaluate suppliers', 0), array('delete', 'Delete draft supplier evaluations', 0), array('approve', 'Approve supplier evaluations', 0)),
			'legal' => array(array('read', 'Read the legal and contractual register', 0), array('write', 'Edit the legal and contractual register', 0), array('delete', 'Delete draft legal entries', 0)),
			'export' => array(array('create', 'Build evidence packages', 0), array('read', 'Download evidence packages', 0), array('delete', 'Delete evidence packages', 0)),
			'trail' => array(array('read', 'Read the audit trail', 0), array('verify', 'Verify the audit trail chain', 0)),
			'setup' => array(array('write', 'Configure BeezICMS', 0)),
			'assistant' => array(array('use', 'Use the optional AI assistant', 0)),
		);
		$this->rights = array();
		$r = 0;
		$o = 0;
		foreach ($families as $family => $perms) {
			$n = 1;
			foreach ($perms as $p) {
				$this->rights[$r][0] = (int) ($this->numero.sprintf('%03d', ($o * 10) + $n));
				$this->rights[$r][1] = $p[1];
				$this->rights[$r][2] = 'a';
				$this->rights[$r][3] = $p[2];
				$this->rights[$r][4] = $family;
				$this->rights[$r][5] = $p[0];
				$r++;
				$n++;
			}
			$o++;
		}

		$this->menu = array();
		$m = 0;
		$mod = 'isModEnabled("beezicms")';
		$this->menu[$m++] = array('fk_menu' => '', 'type' => 'top', 'titre' => 'BeezicmsCompliance', 'prefix' => img_picto('', $this->picto, 'class="pictofixedwidth valignmiddle"'), 'mainmenu' => 'beezicms', 'leftmenu' => '', 'url' => '/beezicms/beezicmsindex.php', 'langs' => 'beezicms@beezicms', 'position' => 1100 + $this->numero % 100, 'enabled' => $mod, 'perms' => '1', 'target' => '', 'user' => 2);
		$left = array(
			array('BeezicmsDashboard', 'beezicms_dashboard', '/beezicms/beezicmsindex.php', '1', 10),
			array('BeezicmsContext', 'beezicms_context', '/beezicms/register_list.php?object=scope', '$user->hasRight("beezicms", "context", "read")', 20),
			array('BeezicmsScopes', 'beezicms_scope', '/beezicms/register_list.php?object=scope', '$user->hasRight("beezicms", "context", "read")', 21, 'beezicms_context'),
			array('BeezicmsIssues', 'beezicms_issue', '/beezicms/register_list.php?object=issue', '$user->hasRight("beezicms", "context", "read")', 22, 'beezicms_context'),
			array('BeezicmsParties', 'beezicms_party', '/beezicms/register_list.php?object=party', '$user->hasRight("beezicms", "context", "read")', 23, 'beezicms_context'),
			array('BeezicmsProcesses', 'beezicms_process', '/beezicms/register_list.php?object=process', '$user->hasRight("beezicms", "context", "read")', 24, 'beezicms_context'),
			array('BeezicmsRiskGroup', 'beezicms_riskgrp', '/beezicms/register_list.php?object=risk', '$user->hasRight("beezicms", "risk", "read")', 40),
			array('BeezicmsAssets', 'beezicms_asset', '/beezicms/register_list.php?object=asset', '$user->hasRight("beezicms", "risk", "read")', 41, 'beezicms_riskgrp'),
			array('BeezicmsRisks', 'beezicms_risk', '/beezicms/register_list.php?object=risk', '$user->hasRight("beezicms", "risk", "read")', 42, 'beezicms_riskgrp'),
			array('BeezicmsHeatMap', 'beezicms_heatmap', '/beezicms/risk_heatmap.php', '$user->hasRight("beezicms", "risk", "read")', 43, 'beezicms_riskgrp'),
			array('BeezicmsRtps', 'beezicms_rtp', '/beezicms/register_list.php?object=rtp', '$user->hasRight("beezicms", "risk", "read")', 44, 'beezicms_riskgrp'),
			array('BeezicmsActions', 'beezicms_action', '/beezicms/register_list.php?object=action', '$user->hasRight("beezicms", "improvement", "read")', 45, 'beezicms_riskgrp'),
			array('BeezicmsSoas', 'beezicms_soa', '/beezicms/register_list.php?object=soa', '$user->hasRight("beezicms", "soa", "read")', 46, 'beezicms_riskgrp'),
			array('BeezicmsObjectives', 'beezicms_objective', '/beezicms/register_list.php?object=objective', '$user->hasRight("beezicms", "objective", "read")', 50),
			array('BeezicmsAuditGroup', 'beezicms_auditgrp', '/beezicms/register_list.php?object=audit', '$user->hasRight("beezicms", "audit", "read")', 52),
			array('BeezicmsAuditProgs', 'beezicms_auditprog', '/beezicms/register_list.php?object=auditprog', '$user->hasRight("beezicms", "audit", "read")', 53, 'beezicms_auditgrp'),
			array('BeezicmsAudits', 'beezicms_audit', '/beezicms/register_list.php?object=audit', '$user->hasRight("beezicms", "audit", "read")', 54, 'beezicms_auditgrp'),
			array('BeezicmsFindings', 'beezicms_finding', '/beezicms/register_list.php?object=finding', '$user->hasRight("beezicms", "audit", "read")', 55, 'beezicms_auditgrp'),
			array('BeezicmsImprovementGroup', 'beezicms_impgrp', '/beezicms/register_list.php?object=nc', '$user->hasRight("beezicms", "improvement", "read")', 56),
			array('BeezicmsNcs', 'beezicms_nc', '/beezicms/register_list.php?object=nc', '$user->hasRight("beezicms", "improvement", "read")', 57, 'beezicms_impgrp'),
			array('BeezicmsChanges', 'beezicms_change', '/beezicms/register_list.php?object=change', '$user->hasRight("beezicms", "improvement", "read")', 5701, 'beezicms_impgrp'),
			array('BeezicmsChangeExport', 'beezicms_changeexport', '/beezicms/change_export.php', '$user->hasRight("beezicms", "improvement", "read")', 5702, 'beezicms_impgrp'),
			array('BeezicmsMreviews', 'beezicms_mreview', '/beezicms/register_list.php?object=mreview', '$user->hasRight("beezicms", "review", "read")', 58),
			array('BeezicmsExportPackage', 'beezicms_export', '/beezicms/export_package.php', '$user->hasRight("beezicms", "export", "read")', 95),
			array('BeezicmsDocuments', 'beezicms_docs', '/beezicms/register_list.php?object=doc', '$user->hasRight("beezicms", "docs", "read")', 30),
			array('BeezicmsDocs', 'beezicms_doc', '/beezicms/register_list.php?object=doc', '$user->hasRight("beezicms", "docs", "read")', 31, 'beezicms_docs'),
			array('BeezicmsAckToDo', 'beezicms_ack', '/beezicms/ack_list.php', '$user->hasRight("beezicms", "docs", "read")', 33, 'beezicms_docs'),
			array('BeezicmsDocVersions', 'beezicms_docversion', '/beezicms/register_list.php?object=docversion', '$user->hasRight("beezicms", "docs", "read")', 32, 'beezicms_docs'),
			array('BeezicmsPeopleGroup', 'beezicms_people', '/beezicms/register_list.php?object=role', '$user->hasRight("beezicms", "people", "read")', 59),
			array('BeezicmsRoles', 'beezicms_role', '/beezicms/register_list.php?object=role', '$user->hasRight("beezicms", "people", "read")', 591, 'beezicms_people'),
			array('BeezicmsCompetences', 'beezicms_competence', '/beezicms/register_list.php?object=competence', '$user->hasRight("beezicms", "people", "read")', 592, 'beezicms_people'),
			array('BeezicmsCompetenceMatrix', 'beezicms_matrix', '/beezicms/competence_matrix.php', '$user->hasRight("beezicms", "people", "read")', 593, 'beezicms_people'),
			array('BeezicmsTrainings', 'beezicms_training', '/beezicms/register_list.php?object=training', '$user->hasRight("beezicms", "people", "read")', 594, 'beezicms_people'),
			array('BeezicmsHrChecks', 'beezicms_hrcheck', '/beezicms/register_list.php?object=hrcheck', '$user->hasRight("beezicms", "people", "read")', 595, 'beezicms_people'),
			array('BeezicmsIncidentGroup', 'beezicms_incidentgrp', '/beezicms/incident_report.php', '$user->hasRight("beezicms", "incident", "report")', 61),
			array('BeezicmsIncidentReport', 'beezicms_incidentreport', '/beezicms/incident_report.php', '$user->hasRight("beezicms", "incident", "report")', 611, 'beezicms_incidentgrp'),
			array('BeezicmsIncidents', 'beezicms_incident', '/beezicms/register_list.php?object=incident', '$user->hasRight("beezicms", "incident", "read")', 612, 'beezicms_incidentgrp'),
			array('BeezicmsAiGroup', 'beezicms_aigrp', '/beezicms/register_list.php?object=aisystem', '$user->hasRight("beezicms", "ai", "read")', 62, '', 'ai'),
			array('BeezicmsAiSystems', 'beezicms_aisystem', '/beezicms/register_list.php?object=aisystem', '$user->hasRight("beezicms", "ai", "read")', 621, 'beezicms_aigrp', 'ai'),
			array('BeezicmsAiias', 'beezicms_aiia', '/beezicms/register_list.php?object=aiia', '$user->hasRight("beezicms", "ai", "read")', 622, 'beezicms_aigrp', 'ai'),
			array('BeezicmsSuppliers', 'beezicms_supplier', '/beezicms/register_list.php?object=supplier', '$user->hasRight("beezicms", "supplier", "read")', 595),
			array('BeezicmsLegals', 'beezicms_legal', '/beezicms/register_list.php?object=legal', '$user->hasRight("beezicms", "legal", "read")', 60),
			array('BeezicmsCatalog', 'beezicms_catalog', '/beezicms/catalog_standards.php', '$user->hasRight("beezicms", "catalog", "read")', 100),
			array('BeezicmsStandards', 'beezicms_standards', '/beezicms/catalog_standards.php', '$user->hasRight("beezicms", "catalog", "read")', 110, 'beezicms_catalog'),
			array('BeezicmsRequirements', 'beezicms_requirements', '/beezicms/catalog_requirements.php', '$user->hasRight("beezicms", "catalog", "read")', 120, 'beezicms_catalog'),
			array('BeezicmsCatalogImport', 'beezicms_import', '/beezicms/catalog_import.php', '$user->hasRight("beezicms", "catalog", "write")', 130, 'beezicms_catalog'),
			array('BeezicmsCatalogTranslations', 'beezicms_translations', '/beezicms/catalog_translate.php', '$user->hasRight("beezicms", "catalog", "write")', 140, 'beezicms_catalog'),
			array('BeezicmsAuditTrail', 'beezicms_trail', '/beezicms/trail_list.php', '$user->hasRight("beezicms", "trail", "read")', 900),
		);
		foreach ($left as $l) {
			$parent = !empty($l[5]) ? 'fk_mainmenu=beezicms,fk_leftmenu='.$l[5] : 'fk_mainmenu=beezicms';
			$enabled = isset($l[6]) && $l[6] === 'ai' ? $mod.' && getDolGlobalInt("BEEZICMS_AI_ACTIVE")' : $mod;
			$this->menu[$m++] = array('fk_menu' => $parent, 'type' => 'left', 'titre' => $l[0], 'mainmenu' => 'beezicms', 'leftmenu' => $l[1], 'url' => $l[2], 'langs' => 'beezicms@beezicms', 'position' => 1000 + $l[4], 'enabled' => $enabled, 'perms' => $l[3], 'target' => '', 'user' => 2);
		}

		// Profiles of Dolibarr's Export and Import modules (spec 8.4), built from the register classes (lib/beezicmsprofiles.lib.php).
		// The import profiles are offered only to a user who may write the register: the core importer checks no module right.
		global $user;
		require_once dirname(__DIR__, 2).'/lib/beezicmsprofiles.lib.php';
		$this->export_code = array();
		$r = 0;
		foreach (beezicmsExportProfiles($db) as $p) {
			$this->export_code[$r] = $p['code'];
			$this->export_label[$r] = $p['label'];
			$this->export_icon[$r] = 'generic';
			$this->export_permission[$r] = $p['permission'];
			$this->export_fields_array[$r] = $p['fields'];
			$this->export_TypeFields_array[$r] = $p['types'];
			$this->export_entities_array[$r] = array();
			$this->export_sql_start[$r] = 'SELECT DISTINCT ';
			$this->export_sql_end[$r] = $p['sql_end'];
			$r++;
		}
		$this->import_code = array();
		$r = 0;
		foreach (beezicmsImportProfiles($db, $user ?? null) as $p) {
			$this->import_code[$r] = $p['code'];
			$this->import_label[$r] = $p['label'];
			$this->import_icon[$r] = 'generic';
			$this->import_entities_array[$r] = array();
			$this->import_tables_array[$r] = array('t' => $p['table']);
			$this->import_tables_creator_array[$r] = array('t' => $p['creator']);
			$this->import_fields_array[$r] = $p['fields'];
			$this->import_fieldshidden_array[$r] = $p['hidden'];
			$this->import_regex_array[$r] = $p['regex'];
			$this->import_examplevalues_array[$r] = $p['example'];
			$this->import_convertvalue_array[$r] = $p['convert'];
			$this->import_updatekeys_array[$r] = array();
			$this->import_run_sql_after_array[$r] = array();
			$r++;
		}
	}

	/**
	 * Enables the module: creates the tables, the dictionaries' seeds, registers rights, menus and cron jobs, then loads the
	 * default catalog (idempotent: existing rows are updated, never duplicated; HS and ISO/IEC 27001 are made active when created).
	 *
	 * @param  string $options Options
	 * @return int             1 if OK, 0 or -1 if KO
	 */
	public function init($options = '')
	{
		global $conf, $user, $langs;

		$result = $this->_load_tables('/beezicms/sql/');
		if ($result < 0) {
			return -1;
		}
		$this->remove($options);
		$sql = array();
		$ret = $this->_init($sql, $options);
		if ($ret <= 0) {
			return $ret;
		}

		dol_include_once('/beezicms/class/beezicmsauditoraccess.class.php');
		(new BeezicmsAuditorAccess($this->db))->ensureGroup($this->rights);
		dol_include_once('/beezicms/class/beezicmsodt.class.php');
		BeezicmsOdtTemplate::installDefaults();
		$dir = dol_buildpath('/beezicms/catalog', 0);
		if (is_dir($dir) && is_object($user)) {
			dol_include_once('/beezicms/class/beezicmsimporter.class.php');
			$importer = new BeezicmsImporter($this->db);
			$pkg = $importer->loadFromDirectory($dir);
			$report = $importer->run($pkg, false, $user, array('input_type' => 'csv', 'filename' => 'catalog/', 'activate' => array('HS|2022', 'ISO27001|2022'), 'origin' => 'import'));
			dol_include_once('/beezicms/class/beezicmscatalog.class.php');
			(new BeezicmsCatalog($this->db))->refreshAiFlag();
			if (!empty($report['errors'])) {
				$this->error = 'Default catalog not loaded: see the BeezICMS catalog import page';
				dol_syslog(__METHOD__.' '.json_encode($report['errors']), LOG_ERR);
			}
		}
		return 1;
	}

	/**
	 * Disables the module. Menus, rights and boxes go away. Tables and data stay (never dropped).
	 *
	 * @param  string $options Options
	 * @return int             1 if OK, 0 or -1 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
