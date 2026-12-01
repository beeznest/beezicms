-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_aisuggestion(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	object_type varchar(64) NOT NULL,
	object_id integer NOT NULL,
	field_name varchar(64) NOT NULL,
	model varchar(128),
	endpoint varchar(255),
	fk_user integer NOT NULL,
	date_accepted datetime NOT NULL
) ENGINE=innodb;
