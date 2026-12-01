-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_objective ADD UNIQUE INDEX uk_beezicms_objective_1 (ref, entity);
ALTER TABLE llx_beezicms_objective ADD INDEX idx_beezicms_objective_2 (entity);
ALTER TABLE llx_beezicms_objective ADD INDEX idx_beezicms_objective_3 (status);
ALTER TABLE llx_beezicms_objective ADD INDEX idx_beezicms_objective_4 (fk_policy_doc);
ALTER TABLE llx_beezicms_objective ADD INDEX idx_beezicms_objective_5 (fk_user_analyse);
ALTER TABLE llx_beezicms_objective ADD INDEX idx_beezicms_objective_6 (fk_user_owner);
