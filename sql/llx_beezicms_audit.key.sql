-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_audit ADD UNIQUE INDEX uk_beezicms_audit_1 (ref, entity);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_2 (entity);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_3 (status);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_4 (fk_auditprog);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_5 (fk_user_lead);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_6 (fk_soc_auditor);
ALTER TABLE llx_beezicms_audit ADD INDEX idx_beezicms_audit_7 (fk_user_report_to);
