-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_auditcheck ADD INDEX idx_beezicms_auditcheck_1 (entity);
ALTER TABLE llx_beezicms_auditcheck ADD INDEX idx_beezicms_auditcheck_2 (status);
ALTER TABLE llx_beezicms_auditcheck ADD INDEX idx_beezicms_auditcheck_3 (fk_audit);
ALTER TABLE llx_beezicms_auditcheck ADD INDEX idx_beezicms_auditcheck_4 (fk_requirement);
