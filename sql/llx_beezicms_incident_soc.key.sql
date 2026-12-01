-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_incident_soc ADD INDEX idx_beezicms_incident_soc_1 (entity);
ALTER TABLE llx_beezicms_incident_soc ADD INDEX idx_beezicms_incident_soc_2 (status);
ALTER TABLE llx_beezicms_incident_soc ADD INDEX idx_beezicms_incident_soc_3 (fk_incident);
ALTER TABLE llx_beezicms_incident_soc ADD INDEX idx_beezicms_incident_soc_4 (fk_soc);
