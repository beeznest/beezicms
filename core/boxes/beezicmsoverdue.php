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
 * \file    core/boxes/beezicmsoverdue.php
 * \ingroup beezicms
 * \brief   Home box (spec 8.1): items that are overdue (reviews, actions, audits, measurements, trainings, certificates), computed live.
 */

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';
dol_include_once('/beezicms/lib/beezicms.lib.php');

/**
 * The filename is the lowercase class name, which is how Dolibarr finds the box.
 */
class beezicmsoverdue extends ModeleBoxes
{
	/** @var string */
	public $boxcode = 'beezicmsoverdue';
	/** @var string */
	public $boximg = 'fa-shield-alt';
	/** @var string */
	public $boxlabel = 'BeezicmsBoxOverdue';
	/** @var string */
	public $lang = 'beezicms@beezicms';
	/** @var string[] */
	public $depends = array('beezicms');

	/**
	 * @param DoliDB $db    Database handler
	 * @param string $param More parameters
	 */
	public function __construct(DoliDB $db, $param = '')
	{
		global $user;
		parent::__construct($db, $param);
		$this->param = $param;
		$this->hidden = !$user->hasRight('beezicms', 'context', 'read') || $user->hasRight('beezicms', 'improvement', 'read');
	}

	/**
	 * Loads the lines of the box.
	 *
	 * @param  int $max Maximum number of lines
	 * @return void
	 */
	public function loadBox($max = 5)
	{
		global $langs, $user;
		$langs->load('beezicms@beezicms');
		$this->max = $max;
		$this->info_box_head = array('text' => $langs->trans('BeezicmsBoxOverdue', $max), 'sublink' => dol_buildpath('/beezicms/beezicmsindex.php', 1), 'subpicto' => 'fa-arrow-right', 'subtext' => $langs->trans('BeezicmsOpen'));
		$this->info_box_contents = array();
		$line = 0;
		dol_include_once('/beezicms/class/beezicmsreminder.class.php');
		$rem = new BeezicmsReminder($this->db);
		$items = array_filter($rem->collect(dol_now()), static function ($i) {
			return $i['level'] >= 2;
		});
		usort($items, static function ($a, $b) {
			return $a['due'] <=> $b['due'];
		});
		foreach (array_slice($items, 0, $max) as $i) {
			$this->info_box_contents[$line][0] = array('td' => 'class="tdoverflowmax200"', 'text' => dol_escape_htmltag($langs->trans('BeezicmsReminderKind_'.$i['kind']).': '.trim($i['ref'].' '.$i['label'])), 'url' => dol_buildpath('/beezicms/register_card.php', 1).'?object='.urlencode($i['slug']).'&id='.(int) $i['id']);
			$this->info_box_contents[$line][1] = array('td' => 'class="right nowraponall error"', 'text' => dol_print_date($i['due'], 'day'));
			$line++;
		}
		if ($line === 0) {
			$this->info_box_contents[0][0] = array('tr' => 'class="oddeven"', 'td' => 'class="center opacitymedium"', 'text' => $langs->trans('BeezicmsNone'));
		}
	}

	/**
	 * @param  array<int,mixed>|null $head      Head
	 * @param  array<int,mixed>|null $contents  Contents
	 * @param  int                   $nooutput  No print
	 * @return string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
