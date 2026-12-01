-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_audittrail_check ADD INDEX idx_beezicms_audittrail_check_1 (entity);
ALTER TABLE llx_beezicms_audittrail_check ADD INDEX idx_beezicms_audittrail_check_2 (entity, date_check);
