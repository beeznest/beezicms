-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_mr_input_def(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 0 NOT NULL,
	fk_standard integer NOT NULL,
	fk_requirement integer,
	input_code varchar(64) NOT NULL,
	label varchar(255) NOT NULL,
	data_source varchar(64) NOT NULL,
	position integer DEFAULT 0
) ENGINE=innodb;
