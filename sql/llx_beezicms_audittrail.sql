-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_audittrail(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer NOT NULL,
	seq bigint NOT NULL,
	event_code varchar(64) NOT NULL,
	object_type varchar(64),
	object_id integer,
	object_ref varchar(128),
	fk_user integer,
	user_login varchar(128),
	user_fullname varchar(255),
	date_event_utc datetime NOT NULL,
	ip_address varchar(64),
	origin varchar(16),
	diff_json mediumtext,
	reason text,
	prev_hash char(64) NOT NULL,
	row_hash char(64) NOT NULL,
	hmac char(64)
) ENGINE=innodb;
