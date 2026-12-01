-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_aisystem ADD UNIQUE INDEX uk_beezicms_aisystem_1 (ref, entity);
ALTER TABLE llx_beezicms_aisystem ADD INDEX idx_beezicms_aisystem_2 (entity);
ALTER TABLE llx_beezicms_aisystem ADD INDEX idx_beezicms_aisystem_3 (status);
ALTER TABLE llx_beezicms_aisystem ADD INDEX idx_beezicms_aisystem_4 (fk_soc_supplier);
ALTER TABLE llx_beezicms_aisystem ADD INDEX idx_beezicms_aisystem_5 (fk_user_owner);
ALTER TABLE llx_beezicms_aisystem ADD INDEX idx_beezicms_aisystem_6 (date_next_review);
