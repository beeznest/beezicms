-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_aichat(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	object_type varchar(64),
	object_id integer,
	fk_user integer NOT NULL,
	date_creation datetime NOT NULL,
	model varchar(128),
	messages mediumtext
) ENGINE=innodb;
