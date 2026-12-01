-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_requirement(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 0 NOT NULL,
	fk_standard integer NOT NULL,
	req_key varchar(64) NOT NULL,
	fk_parent integer,
	kind varchar(16) NOT NULL,
	title varchar(255) NOT NULL,
	is_paraphrase smallint DEFAULT 1 NOT NULL,
	summary text,
	doc_info varchar(8),
	soa_line smallint DEFAULT 0,
	auditable smallint DEFAULT 1,
	attributes text,
	position integer DEFAULT 0,
	status integer NOT NULL DEFAULT 1,
	date_creation datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer,
	fk_user_modif integer,
	import_key varchar(14)
) ENGINE=innodb;
