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
 * \file    core/modules/beezicms/doc/doc_generic_beezicms_rtp_odt.modules.php
 * \ingroup beezicms
 * \brief   ODT model of the document "Risk register and treatment actions" (spec 8.2): fills template_riskregister.odt of the template directory.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
	exit;
}
require_once dol_buildpath('/beezicms/class/beezicmspdf.class.php', 0);
require_once dol_buildpath('/beezicms/class/beezicmsodt.class.php', 0);

/**
 * ODT model (Dolibarr naming: doc_generic_<module>_<object>_odt).
 */
class doc_generic_beezicms_rtp_odt
{
	/** @var string */
	public $name = 'ODT templates';
	/** @var string */
	public $description = 'Risk register and treatment actions, from an ODT template';
	/** @var string */
	public $type = 'odt';
	/** @var string */
	public $slug = 'riskregister';
	/** @var string */
	public $error = '';
	/** @var array<string,string> */
	public $result = array();
	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Description for the administration page: the template in use.
	 *
	 * @param  Translate $langs Language object
	 * @return string
	 */
	public function info($langs)
	{
		$f = BeezicmsOdtTemplate::file($this->slug);
		return $this->description.' - '.($f !== '' ? $f : BeezicmsOdtTemplate::dir($this->slug).'/template_'.$this->slug.'.odt (missing)');
	}

	/**
	 * Writes the document file from the template (Dolibarr's model interface).
	 *
	 * @param  BeezicmsCommonObject|null $object          Object (null for a register)
	 * @param  Translate                 $outputlangs     Language (unused: the user's language is used)
	 * @param  string                    $srctemplatepath Template path ('' = the one of the template directory)
	 * @return int                                         1 on success ('fullpath' in $result), -1 on error
	 */
	public function write_file($object, $outputlangs, $srctemplatepath = '')
	{
		global $user;
		$tpl = $srctemplatepath !== '' ? $srctemplatepath : BeezicmsOdtTemplate::file($this->slug);
		if ($tpl === '' || !is_file($tpl)) {
			$this->error = 'ErrorFileNotFound';
			return -1;
		}
		$models = BeezicmsPdf::models();
		$file = dol_buildpath('/beezicms/core/modules/beezicms/doc/pdf_beezicms_'.$models[$this->slug].'.modules.php', 0);
		require_once $file;
		$class = 'pdf_beezicms_'.$models[$this->slug];
		$model = new $class($this->db);
		$p = new BeezicmsPdf($this->db, $user);
		$model->build($p, $object);
		$bytes = BeezicmsOdtTemplate::fill($this->db, $user, $p, $object, $tpl);
		if ($bytes === null) {
			$this->error = 'BeezicmsErrorPdf';
			return -1;
		}
		$out = sys_get_temp_dir().'/beezicms_'.$this->slug.'_'.bin2hex(random_bytes(4)).'.odt';
		file_put_contents($out, $bytes);
		$this->result = array('fullpath' => $out);
		return 1;
	}
}
