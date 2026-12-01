-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_change(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	change_type varchar(16) NOT NULL,
	label varchar(255) NOT NULL,
	purpose text,
	consequences text,
	integrity text,
	resources text,
	fk_user_owner integer,
	responsibilities text,
	communication text,
	effectiveness_monitoring text,
	date_planned date,
	date_done date,
	review_result text,
	external_uri varchar(512),
	fk_nc integer,
	fk_mreview integer,
	fk_user_approve integer,
	date_approve datetime,
	approval_comment text,
	self_approved smallint DEFAULT 0,
	self_approval_justification text,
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
