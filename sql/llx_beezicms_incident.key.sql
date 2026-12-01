-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_incident ADD UNIQUE INDEX uk_beezicms_incident_1 (ref, entity);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_2 (entity);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_3 (status);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_4 (category);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_5 (date_detected);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_6 (notification_deadline);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_7 (fk_user_owner);
ALTER TABLE llx_beezicms_incident ADD INDEX idx_beezicms_incident_8 (fk_nc);
