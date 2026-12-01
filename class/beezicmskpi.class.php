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
 * \file    class/beezicmskpi.class.php
 * \ingroup beezicms
 * \brief   Dashboard figures and their monthly snapshots (spec 9.6): the cron job stores the figures so that trends can be shown, for
 *          example in the management review.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once __DIR__.'/beezicmsaudittrail.class.php';

/**
 * KPI figures and snapshots.
 */
class BeezicmsKpi
{
	/** @var string Output of the last cron run */
	public $output = '';

	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * The figures of the dashboard, all of them (no right is checked: for the stored snapshots and for callers that check rights).
	 *
	 * @return array<string,int|float>
	 */
	public function figures(): array
	{
		$now = "'".$this->db->idate(dol_now())."'";
		$c = function (string $sql): int {
			$r = $this->db->query($sql);
			$o = $r ? $this->db->fetch_object($r) : null;
			return $o ? (int) $o->n : 0;
		};
		$P = MAIN_DB_PREFIX;
		$ent = static function (string $el): string {
			return " entity IN (".getEntity($el).")";
		};
		$out = array(
			'risks_awaiting_acceptance' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_risk WHERE".$ent('beezicms_risk')." AND status = 2"),
			'assets' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_asset WHERE".$ent('beezicms_asset')." AND status = 1"),
			'actions_overdue' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_action WHERE".$ent('beezicms_action')." AND status IN (0, 1) AND date_due < ".$now),
			'nonconformities_open' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_nc WHERE".$ent('beezicms_nc')." AND status IN (0, 1, 2, 3, 4)"),
			'changes_proposed' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_change WHERE".$ent('beezicms_change')." AND status = 0"),
			'objectives_active' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_objective WHERE".$ent('beezicms_objective')." AND status = 1"),
			'objectives_late' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_objective WHERE".$ent('beezicms_objective')." AND status = 1 AND date_next_measure < ".$now),
			'incidents_open' => $c("SELECT COUNT(*) AS n FROM ".$P."beezicms_incident WHERE".$ent('beezicms_incident')." AND status IN (0, 1, 2, 3)"),
			'requirements_unverified' => 0,
		);
		require_once __DIR__.'/beezicmscatalog.class.php';
		$out['requirements_unverified'] = (new BeezicmsCatalog($this->db))->countUnverified();
		if (getDolGlobalInt('BEEZICMS_AI_ACTIVE')) {
			require_once __DIR__.'/beezicmsaisystem.class.php';
			$out['ai_systems_without_assessment'] = count(BeezicmsAiSystem::withoutAssessment($this->db));
		}
		return $out;
	}

	/**
	 * Cron job (monthly): stores today's figures. Running it twice the same day replaces the day's figures.
	 *
	 * @return int 0 as Dolibarr's cron expects; the result is in $this->output
	 */
	public function snapshot(): int
	{
		global $conf;
		$today = dol_print_date(dol_now(), '%Y-%m-%d');
		$this->db->begin();
		$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."beezicms_kpi_snapshot WHERE entity = ".(int) $conf->entity." AND date_snapshot = '".$this->db->escape($today)."'");
		$n = 0;
		foreach ($this->figures() as $code => $value) {
			if ($this->db->query("INSERT INTO ".MAIN_DB_PREFIX."beezicms_kpi_snapshot (entity, date_snapshot, kpi_code, fk_standard, value) VALUES (".(int) $conf->entity.", '".$this->db->escape($today)."', '".$this->db->escape($code)."', NULL, ".(float) $value.")")) {
				$n++;
			}
		}
		$this->db->commit();
		$this->output = $n.' figure(s) stored for '.$today;
		return 0;
	}

	/**
	 * History of one figure, oldest first.
	 *
	 * @param  string $code  KPI code
	 * @param  int    $limit Number of snapshots
	 * @return list<array{date:string,value:float}>
	 */
	public function history(string $code, int $limit = 24): array
	{
		global $conf;
		$out = array();
		$r = $this->db->query("SELECT date_snapshot, value FROM ".MAIN_DB_PREFIX."beezicms_kpi_snapshot WHERE entity = ".(int) $conf->entity." AND kpi_code = '".$this->db->escape(preg_replace('/[^a-z_]/', '', $code))."' ORDER BY date_snapshot DESC".$this->db->plimit(max(1, min(120, $limit))));
		while ($r && ($o = $this->db->fetch_object($r))) {
			array_unshift($out, array('date' => (string) $o->date_snapshot, 'value' => (float) $o->value));
		}
		return $out;
	}
}
