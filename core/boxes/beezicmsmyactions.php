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
 * \file    core/boxes/beezicmsmyactions.php
 * \ingroup beezicms
 * \brief   Home box (spec 8.1): the current user's open actions, nearest due date first.
 */

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';
dol_include_once('/beezicms/lib/beezicms.lib.php');

/**
 * The filename is the lowercase class name, which is how Dolibarr finds the box.
 */
class beezicmsmyactions extends ModeleBoxes
{
	/** @var string */
	public $boxcode = 'beezicmsmyactions';
	/** @var string */
	public $boximg = 'fa-shield-alt';
	/** @var string */
	public $boxlabel = 'BeezicmsBoxMyActions';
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
		$this->hidden = !$user->hasRight('beezicms', 'improvement', 'read');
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
		$this->info_box_head = array('text' => $langs->trans('BeezicmsBoxMyActions', $max), 'sublink' => dol_buildpath('/beezicms/register_list.php?object=action&open=1', 1), 'subpicto' => 'fa-arrow-right', 'subtext' => $langs->trans('BeezicmsOpen'));
		$this->info_box_contents = array();
		$line = 0;
		$r = $this->db->query("SELECT rowid, ref, label, date_due FROM ".MAIN_DB_PREFIX."beezicms_action WHERE entity IN (".getEntity('beezicms_action').") AND status IN (0, 1) AND fk_user_owner = ".(int) $user->id." ORDER BY date_due, rowid".$this->db->plimit($max));
		while ($r && ($o = $this->db->fetch_object($r))) {
			$late = $this->db->jdate($o->date_due) < dol_now();
			$this->info_box_contents[$line][0] = array('td' => 'class="tdoverflowmax200"', 'text' => dol_escape_htmltag(trim($o->ref.' '.$o->label)), 'url' => dol_buildpath('/beezicms/register_card.php', 1).'?object=action&id='.(int) $o->rowid);
			$this->info_box_contents[$line][1] = array('td' => 'class="right nowraponall'.($late ? ' error' : '').'"', 'text' => dol_print_date($this->db->jdate($o->date_due), 'day'));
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
