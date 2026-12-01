-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_incident(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	title varchar(255) NOT NULL,
	category varchar(32) NOT NULL,
	date_detected datetime NOT NULL,
	date_occurred datetime,
	reported_by varchar(255),
	fk_user_report integer,
	fk_user_owner integer,
	description text NOT NULL,
	cia_impact varchar(8),
	severity smallint,
	decision varchar(16),
	decision_reason text,
	containment text,
	eradication text,
	recovery text,
	notification_needed smallint,
	notification_deadline datetime,
	notifications_done text,
	lessons_learned text,
	evidence_note text,
	fk_nc integer,
	fk_aisystem integer,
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
