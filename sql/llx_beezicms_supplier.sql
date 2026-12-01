-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

CREATE TABLE llx_beezicms_supplier(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	ref varchar(128) NOT NULL,
	version integer NOT NULL DEFAULT 1,
	fk_soc integer NOT NULL,
	supplier_name varchar(255),
	service_description text NOT NULL,
	criticality varchar(16),
	data_access varchar(32),
	is_cloud_service smallint DEFAULT 0,
	shared_responsibility text,
	exit_plan text,
	exit_plan_recorded smallint DEFAULT 0,
	certifications text,
	date_cert_expiry date,
	contract_ref varchar(255),
	dpa_signed smallint DEFAULT 0,
	criteria_scores text,
	total_score double,
	result varchar(24),
	conditions text,
	date_evaluation date NOT NULL,
	fk_user_evaluator integer,
	date_last_review date,
	review_interval_months integer,
	date_next_review date,
	fk_user_approve integer,
	date_approve datetime,
	approval_comment text,
	self_approved smallint DEFAULT 0,
	self_approval_justification text,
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
