-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_1 (entity);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_2 (status);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_3 (fk_audit);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_4 (fk_auditcheck);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_5 (fk_requirement);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_6 (fk_nc);
ALTER TABLE llx_beezicms_finding ADD INDEX idx_beezicms_finding_7 (fk_action);
