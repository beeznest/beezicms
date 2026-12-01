-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_reminder_log(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	object_type varchar(64) NOT NULL,
	object_id integer NOT NULL,
	due_date date NOT NULL,
	level smallint NOT NULL,
	date_sent datetime NOT NULL,
	fk_actioncomm integer
) ENGINE=innodb;
