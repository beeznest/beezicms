-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_objective_extrafields(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	tms timestamp,
	fk_object integer NOT NULL,
	import_key varchar(14)
) ENGINE=innodb;
