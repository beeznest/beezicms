-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_hr_check ADD UNIQUE INDEX uk_beezicms_hr_check_1 (ref, entity);
ALTER TABLE llx_beezicms_hr_check ADD INDEX idx_beezicms_hr_check_2 (entity);
ALTER TABLE llx_beezicms_hr_check ADD INDEX idx_beezicms_hr_check_3 (status);
ALTER TABLE llx_beezicms_hr_check ADD INDEX idx_beezicms_hr_check_4 (fk_user);
ALTER TABLE llx_beezicms_hr_check ADD INDEX idx_beezicms_hr_check_5 (date_retention_end);
