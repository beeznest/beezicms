-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_evidence_link(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	object_type varchar(64) NOT NULL,
	object_id integer NOT NULL,
	fk_requirement integer NOT NULL,
	link_mode varchar(8) NOT NULL DEFAULT 'manual',
	comment varchar(255),
	fk_user_creat integer,
	date_creation datetime
) ENGINE=innodb;
