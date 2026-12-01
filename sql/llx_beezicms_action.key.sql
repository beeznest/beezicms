-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_action ADD UNIQUE INDEX uk_beezicms_action_1 (ref, entity);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_2 (entity);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_3 (status);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_4 (fk_risk);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_5 (fk_rtp);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_6 (fk_nc);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_7 (fk_finding);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_8 (fk_mreview);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_9 (fk_objective);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_10 (fk_change);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_11 (fk_incident);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_12 (fk_requirement);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_13 (fk_project_task);
ALTER TABLE llx_beezicms_action ADD INDEX idx_beezicms_action_14 (fk_user_owner);
