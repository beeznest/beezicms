-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_risk_control ADD UNIQUE INDEX uk_beezicms_risk_control_1 (fk_risk, fk_requirement, role);
ALTER TABLE llx_beezicms_risk_control ADD INDEX idx_beezicms_risk_control_2 (fk_requirement);
