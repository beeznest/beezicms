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
 * \file    class/beezicmsmreviewassembler.class.php
 * \ingroup beezicms
 * \brief   Data sources of the management review inputs (spec 6.12): each one returns a structured snapshot for a period, taken from
 *          the registers. A source whose register is not built yet, or that has nothing in the period, returns an explicit "no data"
 *          marker (message_key) so that no required input is ever empty. The list of inputs per standard is catalog data (mr_inputs).
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}

/**
 * Snapshots of the inputs of a management review.
 */
class BeezicmsMreviewAssembler
{
	/** Data sources implemented in code. */
	public const SOURCES = array('prev_actions', 'issues_changes', 'parties_changes', 'nc_trends', 'monitoring_results', 'audit_results', 'objectives_status', 'party_feedback', 'risk_status', 'opportunities', 'resources', 'supplier_performance', 'incidents', 'ai_systems', 'soa_status', 'free', 'self_approvals');

	/**
	 * Snapshot of one source.
	 *
	 * @param  DoliDB $db     Database
	 * @param  string $source Data source code
	 * @param  int    $from   Start of the period (timestamp)
	 * @param  int    $to     End of the period (timestamp)
	 * @param  int    $mrId   Id of the review being assembled (excluded from "previous" lists)
	 * @return array<string,mixed> Structured data, or array('no_data' => true, 'message_key' => ...)
	 */
	public static function snapshot(DoliDB $db, string $source, int $from, int $to, int $mrId): array
	{
		$method = 'src'.str_replace(' ', '', ucwords(str_replace('_', ' ', $source)));
		if (!in_array($source, self::SOURCES, true) || !method_exists(__CLASS__, $method)) {
			return array('no_data' => true, 'message_key' => 'BeezicmsMrNotAvailable');
		}
		$data = self::$method($db, $from, $to, $mrId);
		return $data === array() ? array('no_data' => true, 'message_key' => 'BeezicmsMrNoData') : $data;
	}

	/**
	 * @param  string $table Table without prefix
	 * @return string        Entity condition
	 */
	private static function ent(string $table): string
	{
		return "entity IN (".getEntity($table).")";
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcPrevActions(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		$r = $db->query("SELECT ref, label, status, date_due, fk_mreview FROM ".MAIN_DB_PREFIX."beezicms_action WHERE action_type = 'mr_output' AND fk_mreview IS NOT NULL AND fk_mreview <> ".$mrId." AND ".self::ent('beezicms_action')." ORDER BY rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = array('ref' => $o->ref, 'label' => $o->label, 'status' => (int) $o->status, 'date_due' => $o->date_due ? dol_print_date($db->jdate($o->date_due), 'dayrfc') : null);
		}
		return $rows ? array('actions' => $rows) : array();
	}

	/**
	 * Counts of trail events of an object type in the period.
	 *
	 * @param  DoliDB $db   Database
	 * @param  string $type Element
	 * @param  int    $from Start
	 * @param  int    $to   End
	 * @return array<string,int>
	 */
	private static function trailCounts(DoliDB $db, string $type, int $from, int $to): array
	{
		$out = array();
		$r = $db->query("SELECT event_code, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_audittrail WHERE ".self::ent('beezicms_audittrail')." AND object_type = '".$db->escape($type)."' AND date_event_utc BETWEEN '".gmdate('Y-m-d H:i:s', $from)."' AND '".gmdate('Y-m-d H:i:s', $to + 86399)."' GROUP BY event_code");
		while ($r && ($o = $db->fetch_object($r))) {
			$out[(string) $o->event_code] = (int) $o->n;
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcIssuesChanges(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$c = self::trailCounts($db, 'beezicms_issue', $from, $to);
		return $c ? array('events' => $c) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcPartiesChanges(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$c = self::trailCounts($db, 'beezicms_party', $from, $to);
		return $c ? array('events' => $c) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcNcTrends(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$opened = array();
		$open = 0;
		$byStatus = array();
		$r = $db->query("SELECT source, status, date_creation FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE ".self::ent('beezicms_nc'));
		while ($r && ($o = $db->fetch_object($r))) {
			$t = (int) $db->jdate($o->date_creation);
			if ($t >= $from && $t <= $to + 86399) {
				$q = dol_print_date($t, '%Y').'-Q'.(int) ceil((int) dol_print_date($t, '%m') / 3);
				$opened[$q][(string) $o->source] = ($opened[$q][(string) $o->source] ?? 0) + 1;
			}
			if (in_array((int) $o->status, array(0, 1, 2, 3, 4), true)) {
				$open++;
			}
			$byStatus[(int) $o->status] = ($byStatus[(int) $o->status] ?? 0) + 1;
		}
		$eff = self::trailCounts($db, 'beezicms_nc', $from, $to);
		$res = array();
		$r = $db->query("SELECT effectiveness_result, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE ".self::ent('beezicms_nc')." AND effectiveness_result IS NOT NULL AND date_effectiveness_check BETWEEN '".$db->idate($from)."' AND '".$db->idate($to)."' GROUP BY effectiveness_result");
		while ($r && ($o = $db->fetch_object($r))) {
			$res[(string) $o->effectiveness_result] = (int) $o->n;
		}
		if (!$opened && !$open && !$res && !$byStatus) {
			return array();
		}
		return array('opened_per_quarter_and_source' => $opened, 'open_now' => $open, 'by_status' => $byStatus, 'effectiveness_results' => $res, 'closed_events' => (int) ($eff['BEEZICMS_NC_EFFECTIVENESS'] ?? 0));
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcMonitoringResults(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		$r = $db->query("SELECT o.rowid, o.ref, o.label, o.status, o.target_value, o.unit, (SELECT m.value FROM ".MAIN_DB_PREFIX."beezicms_measurement m WHERE m.fk_objective = o.rowid ORDER BY m.date_measure DESC, m.rowid DESC LIMIT 1) AS last_value, (SELECT m.rag FROM ".MAIN_DB_PREFIX."beezicms_measurement m WHERE m.fk_objective = o.rowid ORDER BY m.date_measure DESC, m.rowid DESC LIMIT 1) AS last_rag FROM ".MAIN_DB_PREFIX."beezicms_objective o WHERE o.status IN (1, 2, 3) AND ".self::ent('beezicms_objective')." ORDER BY o.rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = array('ref' => $o->ref, 'label' => $o->label, 'status' => (int) $o->status, 'target' => $o->target_value, 'unit' => $o->unit, 'last_value' => $o->last_value, 'rag' => $o->last_rag);
		}
		return $rows ? array('objectives' => $rows) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcObjectivesStatus(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$by = array();
		$r = $db->query("SELECT status, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_objective WHERE ".self::ent('beezicms_objective')." GROUP BY status");
		while ($r && ($o = $db->fetch_object($r))) {
			$by[(int) $o->status] = (int) $o->n;
		}
		$rag = array();
		$r = $db->query("SELECT m.rag, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_objective o INNER JOIN ".MAIN_DB_PREFIX."beezicms_measurement m ON m.rowid = (SELECT m2.rowid FROM ".MAIN_DB_PREFIX."beezicms_measurement m2 WHERE m2.fk_objective = o.rowid ORDER BY m2.date_measure DESC, m2.rowid DESC LIMIT 1) WHERE o.status = 1 AND ".self::ent('beezicms_objective')." GROUP BY m.rag");
		while ($r && ($o = $db->fetch_object($r))) {
			$rag[(string) $o->rag] = (int) $o->n;
		}
		return $by ? array('by_status' => $by, 'active_by_rag' => $rag) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcAuditResults(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		$r = $db->query("SELECT a.rowid, a.ref, a.label, a.status, a.date_report FROM ".MAIN_DB_PREFIX."beezicms_audit a WHERE a.status IN (3, 4) AND a.date_report BETWEEN '".$db->idate($from)."' AND '".$db->idate($to)."' AND ".self::ent('beezicms_audit')." ORDER BY a.date_report");
		$audits = array();
		while ($r && ($o = $db->fetch_object($r))) {
			$audits[] = $o;
		}
		foreach ($audits as $a) {
			$types = array();
			$f = $db->query("SELECT finding_type, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_finding WHERE fk_audit = ".(int) $a->rowid." AND status <> 9 GROUP BY finding_type");
			while ($f && ($o = $db->fetch_object($f))) {
				$types[(string) $o->finding_type] = (int) $o->n;
			}
			$rows[] = array('ref' => $a->ref, 'label' => $a->label, 'status' => (int) $a->status, 'findings' => $types);
		}
		return $rows ? array('audits' => $rows) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcPartyFeedback(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		$r = $db->query("SELECT ref, description, status FROM ".MAIN_DB_PREFIX."beezicms_nc WHERE source = 'client_complaint' AND date_creation BETWEEN '".$db->idate($from)."' AND '".$db->idate($to + 86399)."' AND ".self::ent('beezicms_nc')." ORDER BY rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$rows[] = array('ref' => $o->ref, 'description' => dol_trunc((string) $o->description, 160), 'status' => (int) $o->status);
		}
		return $rows ? array('complaints' => $rows) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcRiskStatus(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$inh = array();
		$res = array();
		$r = $db->query("SELECT inherent_level, residual_level FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE kind = 'risk' AND status <> 9 AND ".self::ent('beezicms_risk'));
		$n = 0;
		while ($r && ($o = $db->fetch_object($r))) {
			$n++;
			if ($o->inherent_level !== null) {
				$inh[(string) $o->inherent_level] = ($inh[(string) $o->inherent_level] ?? 0) + 1;
			}
			if ($o->residual_level !== null) {
				$res[(string) $o->residual_level] = ($res[(string) $o->residual_level] ?? 0) + 1;
			}
		}
		if ($n === 0) {
			return array();
		}
		$new = 0;
		$r = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE kind = 'risk' AND date_creation BETWEEN '".$db->idate($from)."' AND '".$db->idate($to + 86399)."' AND ".self::ent('beezicms_risk'));
		if ($r && ($o = $db->fetch_object($r))) {
			$new = (int) $o->n;
		}
		$ev = self::trailCounts($db, 'beezicms_risk', $from, $to);
		$plan = null;
		$r = $db->query("SELECT ref, status FROM ".MAIN_DB_PREFIX."beezicms_rtp WHERE status IN (1, 2) AND ".self::ent('beezicms_rtp')." ORDER BY rowid DESC LIMIT 1");
		if ($r && ($o = $db->fetch_object($r))) {
			$plan = array('ref' => $o->ref, 'status' => (int) $o->status);
		}
		return array('risks' => $n, 'inherent_levels' => $inh, 'residual_levels' => $res, 'new_in_period' => $new, 'accepted_in_period' => (int) ($ev['BEEZICMS_RISK_ACCEPT'] ?? 0), 'treatment_plan' => $plan);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcOpportunities(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$opp = array();
		$r = $db->query("SELECT ref, label, status FROM ".MAIN_DB_PREFIX."beezicms_risk WHERE kind = 'opportunity' AND status <> 9 AND ".self::ent('beezicms_risk')." ORDER BY rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$opp[] = array('ref' => $o->ref, 'label' => $o->label, 'status' => (int) $o->status);
		}
		$act = array();
		$r = $db->query("SELECT ref, label, status FROM ".MAIN_DB_PREFIX."beezicms_action WHERE action_type = 'improvement' AND status <> 9 AND ".self::ent('beezicms_action')." ORDER BY rowid");
		while ($r && ($o = $db->fetch_object($r))) {
			$act[] = array('ref' => $o->ref, 'label' => $o->label, 'status' => (int) $o->status);
		}
		return ($opp || $act) ? array('opportunities' => $opp, 'improvement_actions' => $act) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcSoaStatus(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		$r = $db->query("SELECT s.rowid, s.ref, s.status, st.code, st.edition FROM ".MAIN_DB_PREFIX."beezicms_soa s INNER JOIN ".MAIN_DB_PREFIX."beezicms_standard st ON st.rowid = s.fk_standard WHERE s.status IN (0, 1, 2) AND ".self::ent('beezicms_soa')." AND s.rowid = (SELECT MAX(s2.rowid) FROM ".MAIN_DB_PREFIX."beezicms_soa s2 WHERE s2.fk_standard = s.fk_standard AND s2.status IN (0, 1, 2) AND s2.entity = s.entity) ORDER BY st.code");
		$list = array();
		while ($r && ($o = $db->fetch_object($r))) {
			$list[] = $o;
		}
		foreach ($list as $s) {
			$by = array();
			$q = $db->query("SELECT implementation_status AS st, COUNT(*) AS n FROM ".MAIN_DB_PREFIX."beezicms_soaline WHERE fk_soa = ".(int) $s->rowid." GROUP BY implementation_status");
			while ($q && ($o = $db->fetch_object($q))) {
				$by[(string) $o->st] = (int) $o->n;
			}
			$rows[] = array('ref' => $s->ref, 'standard' => $s->code.' '.$s->edition, 'status' => (int) $s->status, 'lines_by_implementation' => $by);
		}
		return $rows ? array('soa' => $rows) : array();
	}

	/**
	 * Records approved by their own author in the period, with the justification (decision D5).
	 *
	 * @return array<string,mixed>
	 */
	private static function srcSelfApprovals(DoliDB $db, int $from, int $to, int $mrId): array
	{
		$rows = array();
		foreach (array('scope', 'docversion', 'rtp', 'soa', 'auditprog', 'mreview') as $t) {
			$r = $db->query("SELECT ref, fk_user_approve, date_approve, self_approval_justification FROM ".MAIN_DB_PREFIX."beezicms_".$t." WHERE self_approved = 1 AND date_approve BETWEEN '".$db->idate($from)."' AND '".$db->idate($to + 86399)."' AND ".self::ent('beezicms_'.$t));
			while ($r && ($o = $db->fetch_object($r))) {
				$rows[] = array('ref' => $o->ref, 'approver' => (int) $o->fk_user_approve, 'date' => dol_print_date($db->jdate($o->date_approve), 'dayrfc'), 'justification' => (string) $o->self_approval_justification);
			}
		}
		return $rows ? array('self_approvals' => $rows) : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcFree(DoliDB $db, int $from, int $to, int $mrId): array
	{
		return array('free_text' => true);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcResources(DoliDB $db, int $from, int $to, int $mrId): array
	{
		return array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcSupplierPerformance(DoliDB $db, int $from, int $to, int $mrId): array
	{
		return array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcIncidents(DoliDB $db, int $from, int $to, int $mrId): array
	{
		return array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function srcAiSystems(DoliDB $db, int $from, int $to, int $mrId): array
	{
		return array();
	}
}
