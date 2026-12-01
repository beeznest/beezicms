-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_legal(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	label varchar(255),
	req_type varchar(16) NOT NULL,
	jurisdiction varchar(64),
	reference varchar(255),
	source_uri varchar(512),
	fk_soc integer,
	fk_contrat integer,
	obligations_summary text,
	how_met text,
	compliance_status varchar(16) DEFAULT 'not_assessed',
	date_last_evaluation date,
	fk_user_owner integer,
	date_last_review date,
	review_interval_months integer,
	date_next_review date,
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
