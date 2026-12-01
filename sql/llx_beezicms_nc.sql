-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_nc(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	description text,
	source varchar(32) NOT NULL,
	fk_finding integer,
	fk_incident integer,
	fk_soc integer,
	fk_requirement integer,
	severity varchar(16),
	correction text,
	date_correction date,
	consequences text,
	root_cause_method varchar(32),
	root_cause text,
	similar_check text,
	ca_needed smallint DEFAULT 1,
	ca_needed_justification text,
	effectiveness_criteria text,
	date_effectiveness_due date,
	effectiveness_result varchar(16),
	effectiveness_evidence text,
	fk_user_effectiveness integer,
	date_effectiveness_check date,
	system_change_needed smallint DEFAULT 0,
	fk_nc_origin integer,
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
