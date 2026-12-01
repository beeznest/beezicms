-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_requirement_i18n(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 0 NOT NULL,
	fk_requirement integer NOT NULL,
	lang varchar(8) NOT NULL,
	title varchar(255) NOT NULL,
	summary text,
	origin varchar(8) NOT NULL DEFAULT 'import',
	reviewed_by integer,
	reviewed_on datetime,
	date_creation datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer
) ENGINE=innodb;
