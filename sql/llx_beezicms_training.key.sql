-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_training ADD UNIQUE INDEX uk_beezicms_training_1 (ref, entity);
ALTER TABLE llx_beezicms_training ADD INDEX idx_beezicms_training_2 (entity);
ALTER TABLE llx_beezicms_training ADD INDEX idx_beezicms_training_3 (status);
ALTER TABLE llx_beezicms_training ADD INDEX idx_beezicms_training_4 (date_training);
ALTER TABLE llx_beezicms_training ADD INDEX idx_beezicms_training_5 (fk_soc);
ALTER TABLE llx_beezicms_training ADD INDEX idx_beezicms_training_6 (fk_user_owner);
