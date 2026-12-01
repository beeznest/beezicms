-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_change ADD UNIQUE INDEX uk_beezicms_change_1 (ref, entity);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_2 (entity);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_3 (status);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_4 (fk_user_owner);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_5 (date_planned);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_6 (fk_nc);
ALTER TABLE llx_beezicms_change ADD INDEX idx_beezicms_change_7 (fk_mreview);
