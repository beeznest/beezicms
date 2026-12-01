-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_standard(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 0 NOT NULL,
	code varchar(32) NOT NULL,
	edition varchar(16) NOT NULL,
	label varchar(255),
	amendments varchar(255),
	has_soa smallint DEFAULT 0,
	has_ai_features smallint DEFAULT 0,
	is_pseudo smallint DEFAULT 0,
	status integer NOT NULL DEFAULT 0,
	certification_target_date date,
	catalog_version varchar(32),
	catalog_sha256 char(64),
	date_creation datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer,
	fk_user_modif integer,
	import_key varchar(14)
) ENGINE=innodb;
