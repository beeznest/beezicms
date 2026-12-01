-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_audittrail_head(
	entity integer NOT NULL PRIMARY KEY,
	last_seq bigint NOT NULL DEFAULT 0,
	last_hash char(64) NOT NULL
) ENGINE=innodb;
