-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_mreview ADD UNIQUE INDEX uk_beezicms_mreview_1 (ref, entity);
ALTER TABLE llx_beezicms_mreview ADD INDEX idx_beezicms_mreview_2 (entity);
ALTER TABLE llx_beezicms_mreview ADD INDEX idx_beezicms_mreview_3 (status);
ALTER TABLE llx_beezicms_mreview ADD INDEX idx_beezicms_mreview_4 (fk_user_chair);
ALTER TABLE llx_beezicms_mreview ADD INDEX idx_beezicms_mreview_5 (fk_user_approve);
