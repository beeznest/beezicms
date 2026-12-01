-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_soaline ADD INDEX idx_beezicms_soaline_1 (entity);
ALTER TABLE llx_beezicms_soaline ADD INDEX idx_beezicms_soaline_2 (status);
ALTER TABLE llx_beezicms_soaline ADD INDEX idx_beezicms_soaline_3 (fk_soa);
ALTER TABLE llx_beezicms_soaline ADD INDEX idx_beezicms_soaline_4 (fk_requirement);
ALTER TABLE llx_beezicms_soaline ADD INDEX idx_beezicms_soaline_5 (fk_user_owner);
ALTER TABLE llx_beezicms_soaline ADD UNIQUE INDEX uk_beezicms_soaline_6 (fk_soa, fk_requirement);
