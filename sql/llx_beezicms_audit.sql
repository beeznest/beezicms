-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_audit(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	label varchar(255),
	fk_auditprog integer NOT NULL,
	audit_type varchar(16) DEFAULT 'internal',
	scope text NOT NULL,
	criteria text,
	date_planned_start date NOT NULL,
	date_planned_end date NOT NULL,
	date_actual_start date,
	date_actual_end date,
	fk_user_lead integer,
	external_auditor_name varchar(255),
	fk_soc_auditor integer,
	auditees text,
	independence_statement text,
	independence_warning smallint DEFAULT 0,
	summary text,
	conclusion text,
	fk_user_report_to integer,
	date_report date,
	note_public text,
	note_private text,
	date_creation datetime NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer,
	last_main_doc varchar(255),
	model_pdf varchar(255),
	import_key varchar(14),
	status integer NOT NULL DEFAULT 0
) ENGINE=innodb;
