-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_kpi_snapshot(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	date_snapshot date NOT NULL,
	kpi_code varchar(64) NOT NULL,
	fk_standard integer,
	value double NOT NULL
) ENGINE=innodb;
