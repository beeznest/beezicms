-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_asset(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	label varchar(255),
	description text,
	asset_type varchar(32) NOT NULL,
	classification varchar(32),
	confidentiality smallint,
	integrity smallint,
	availability smallint,
	contains_personal_data smallint DEFAULT 0,
	location varchar(255),
	fk_soc_supplier integer,
	fk_soc_client integer,
	fk_product integer,
	fk_process integer,
	fk_user_owner integer,
	date_disposal date,
	disposal_method varchar(64),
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
