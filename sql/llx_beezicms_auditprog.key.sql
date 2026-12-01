-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_auditprog ADD UNIQUE INDEX uk_beezicms_auditprog_1 (ref, entity);
ALTER TABLE llx_beezicms_auditprog ADD INDEX idx_beezicms_auditprog_2 (entity);
ALTER TABLE llx_beezicms_auditprog ADD INDEX idx_beezicms_auditprog_3 (status);
ALTER TABLE llx_beezicms_auditprog ADD INDEX idx_beezicms_auditprog_4 (fk_user_approve);
