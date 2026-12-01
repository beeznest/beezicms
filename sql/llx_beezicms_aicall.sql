-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_aicall(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_user integer NOT NULL,
	date_call datetime NOT NULL,
	model varchar(128),
	endpoint varchar(255),
	object_type varchar(64),
	prompt_tokens integer,
	completion_tokens integer,
	ok smallint DEFAULT 1
) ENGINE=innodb;
