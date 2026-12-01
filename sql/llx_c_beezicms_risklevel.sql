-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_c_beezicms_risklevel(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	code varchar(32) NOT NULL,
	label varchar(255) NOT NULL,
	value_min integer NOT NULL,
	value_max integer NOT NULL,
	description varchar(255),
	position integer DEFAULT 0,
	active smallint DEFAULT 1 NOT NULL
) ENGINE=innodb;
