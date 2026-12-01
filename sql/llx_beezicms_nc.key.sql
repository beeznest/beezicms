-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_nc ADD UNIQUE INDEX uk_beezicms_nc_1 (ref, entity);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_2 (entity);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_3 (status);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_4 (fk_finding);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_5 (fk_incident);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_6 (fk_soc);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_7 (fk_requirement);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_8 (fk_user_effectiveness);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_9 (fk_nc_origin);
ALTER TABLE llx_beezicms_nc ADD INDEX idx_beezicms_nc_10 (fk_user_owner);
