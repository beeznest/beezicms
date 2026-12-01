-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_external_ref(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	object_type varchar(64) NOT NULL,
	object_id integer NOT NULL,
	label varchar(255) NOT NULL,
	uri varchar(512) NOT NULL,
	sha256 char(64),
	date_checked date,
	fk_user_creat integer,
	date_creation datetime
) ENGINE=innodb;
