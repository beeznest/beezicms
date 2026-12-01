-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_action(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	label varchar(255),
	description text,
	action_type varchar(32) NOT NULL,
	fk_risk integer,
	fk_rtp integer,
	fk_nc integer,
	fk_finding integer,
	fk_mreview integer,
	fk_objective integer,
	fk_change integer,
	fk_incident integer,
	fk_requirement integer,
	date_due date NOT NULL,
	date_done date,
	result text,
	fk_project_task integer,
	fk_user_owner integer,
	note_public text,
	note_private text,
	date_creation datetime NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer,
	last_main_doc varchar(255),
	model_pdf varchar(255),
	import_key varchar(14),
	status integer NOT NULL DEFAULT 0
) ENGINE=innodb;
