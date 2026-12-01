-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_scope ADD UNIQUE INDEX uk_beezicms_scope_1 (ref, entity);
ALTER TABLE llx_beezicms_scope ADD INDEX idx_beezicms_scope_2 (entity);
ALTER TABLE llx_beezicms_scope ADD INDEX idx_beezicms_scope_3 (status);
ALTER TABLE llx_beezicms_scope ADD INDEX idx_beezicms_scope_4 (fk_doc);
ALTER TABLE llx_beezicms_scope ADD INDEX idx_beezicms_scope_5 (fk_user_approve);
