-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_requirement_map(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 0 NOT NULL,
	fk_req_from integer NOT NULL,
	fk_req_to integer NOT NULL,
	map_type varchar(16) NOT NULL,
	note varchar(255),
	source varchar(255)
) ENGINE=innodb;
