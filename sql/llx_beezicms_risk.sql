-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_risk(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	label varchar(255),
	kind varchar(16) NOT NULL DEFAULT 'risk',
	domain varchar(32),
	threat text,
	vulnerability text,
	consequence text,
	method_version varchar(32) NOT NULL,
	inherent_likelihood smallint,
	inherent_impact smallint,
	inherent_score integer,
	inherent_level varchar(16),
	treatment_option varchar(16),
	treatment_rationale text,
	residual_likelihood smallint,
	residual_impact smallint,
	residual_score integer,
	residual_level varchar(16),
	acceptance_status smallint DEFAULT 0,
	fk_user_accept integer,
	date_accept datetime,
	accept_comment text,
	date_identified date,
	frozen smallint DEFAULT 0,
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
