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
 * \file    class/beezicmsregistry.class.php
 * \ingroup beezicms
 * \brief   Map from the short name of an object (the "object" parameter of the generic list and card pages) to its class.
 *          Adding a register is: a class, a line here, menu entries, language keys.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}

/**
 * Registers served by the generic pages register_list.php and register_card.php.
 */
class BeezicmsRegistry
{
	/**
	 * @return array<string,array{class:string,file:string,title:string,intro:string}> slug => definition; title is a language key
	 */
	public static function all(): array
	{
		return array(
			'scope' => array('class' => 'BeezicmsScope', 'file' => 'beezicmsscope.class.php', 'title' => 'BeezicmsScopes', 'intro' => ''),
			'issue' => array('class' => 'BeezicmsIssue', 'file' => 'beezicmsissue.class.php', 'title' => 'BeezicmsIssues', 'intro' => ''),
			'party' => array('class' => 'BeezicmsParty', 'file' => 'beezicmsparty.class.php', 'title' => 'BeezicmsParties', 'intro' => ''),
			'process' => array('class' => 'BeezicmsProcess', 'file' => 'beezicmsprocess.class.php', 'title' => 'BeezicmsProcesses', 'intro' => ''),
			'doc' => array('class' => 'BeezicmsDoc', 'file' => 'beezicmsdoc.class.php', 'title' => 'BeezicmsDocs', 'intro' => ''),
			'docversion' => array('class' => 'BeezicmsDocVersion', 'file' => 'beezicmsdocversion.class.php', 'title' => 'BeezicmsDocVersions', 'intro' => ''),
			'asset' => array('class' => 'BeezicmsAsset', 'file' => 'beezicmsasset.class.php', 'title' => 'BeezicmsAssets', 'intro' => ''),
			'risk' => array('class' => 'BeezicmsRisk', 'file' => 'beezicmsrisk.class.php', 'title' => 'BeezicmsRisks', 'intro' => ''),
			'action' => array('class' => 'BeezicmsAction', 'file' => 'beezicmsaction.class.php', 'title' => 'BeezicmsActions', 'intro' => ''),
			'rtp' => array('class' => 'BeezicmsRtp', 'file' => 'beezicmsrtp.class.php', 'title' => 'BeezicmsRtps', 'intro' => ''),
			'soa' => array('class' => 'BeezicmsSoa', 'file' => 'beezicmssoa.class.php', 'title' => 'BeezicmsSoas', 'intro' => 'BeezicmsParaphraseNotice'),
			'objective' => array('class' => 'BeezicmsObjective', 'file' => 'beezicmsobjective.class.php', 'title' => 'BeezicmsObjectives', 'intro' => ''),
			'auditprog' => array('class' => 'BeezicmsAuditProg', 'file' => 'beezicmsauditprog.class.php', 'title' => 'BeezicmsAuditProgs', 'intro' => ''),
			'audit' => array('class' => 'BeezicmsAudit', 'file' => 'beezicmsaudit.class.php', 'title' => 'BeezicmsAudits', 'intro' => ''),
			'finding' => array('class' => 'BeezicmsFinding', 'file' => 'beezicmsfinding.class.php', 'title' => 'BeezicmsFindings', 'intro' => ''),
			'nc' => array('class' => 'BeezicmsNc', 'file' => 'beezicmsnc.class.php', 'title' => 'BeezicmsNcs', 'intro' => ''),
			'mreview' => array('class' => 'BeezicmsMreview', 'file' => 'beezicmsmreview.class.php', 'title' => 'BeezicmsMreviews', 'intro' => ''),
			'export' => array('class' => 'BeezicmsExportPkg', 'file' => 'beezicmsexportpkg.class.php', 'title' => 'BeezicmsExports', 'intro' => ''),
			'aisystem' => array('class' => 'BeezicmsAiSystem', 'file' => 'beezicmsaisystem.class.php', 'title' => 'BeezicmsAiSystems', 'intro' => 'BeezicmsAiNotice'),
			'aiia' => array('class' => 'BeezicmsAiia', 'file' => 'beezicmsaiia.class.php', 'title' => 'BeezicmsAiias', 'intro' => ''),
			'change' => array('class' => 'BeezicmsChange', 'file' => 'beezicmschange.class.php', 'title' => 'BeezicmsChanges', 'intro' => ''),
			'incident' => array('class' => 'BeezicmsIncident', 'file' => 'beezicmsincident.class.php', 'title' => 'BeezicmsIncidents', 'intro' => ''),
			'supplier' => array('class' => 'BeezicmsSupplier', 'file' => 'beezicmssupplier.class.php', 'title' => 'BeezicmsSuppliers', 'intro' => ''),
			'role' => array('class' => 'BeezicmsRole', 'file' => 'beezicmsrole.class.php', 'title' => 'BeezicmsRoles', 'intro' => ''),
			'competence' => array('class' => 'BeezicmsCompetence', 'file' => 'beezicmscompetence.class.php', 'title' => 'BeezicmsCompetences', 'intro' => ''),
			'training' => array('class' => 'BeezicmsTraining', 'file' => 'beezicmstraining.class.php', 'title' => 'BeezicmsTrainings', 'intro' => ''),
			'hrcheck' => array('class' => 'BeezicmsHrCheck', 'file' => 'beezicmshrcheck.class.php', 'title' => 'BeezicmsHrChecks', 'intro' => 'BeezicmsHrNotice'),
			'legal' => array('class' => 'BeezicmsLegal', 'file' => 'beezicmslegal.class.php', 'title' => 'BeezicmsLegals', 'intro' => 'BeezicmsLegalNotice'),
		);
	}

	/**
	 * @param  string $slug Short name
	 * @param  DoliDB $db   Database
	 * @return BeezicmsCommonObject|null Null for an unknown name (the caller refuses the request)
	 */
	public static function make(string $slug, DoliDB $db)
	{
		$all = self::all();
		if (!isset($all[$slug])) {
			return null;
		}
		require_once __DIR__.'/'.$all[$slug]['file'];
		$class = $all[$slug]['class'];
		return new $class($db);
	}
}
