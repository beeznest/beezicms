-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_audittrail_check(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer NOT NULL,
	date_check datetime NOT NULL,
	rows_checked integer,
	valid smallint NOT NULL,
	broken_seq bigint,
	reason varchar(255),
	anchor_seq bigint,
	anchor_hash char(64)
) ENGINE=innodb;
