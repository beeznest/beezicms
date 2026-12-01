-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_requirement ADD UNIQUE INDEX uk_beezicms_requirement_1 (fk_standard, req_key);
ALTER TABLE llx_beezicms_requirement ADD INDEX idx_beezicms_requirement_2 (fk_standard);
ALTER TABLE llx_beezicms_requirement ADD INDEX idx_beezicms_requirement_3 (fk_parent);
ALTER TABLE llx_beezicms_requirement ADD INDEX idx_beezicms_requirement_4 (kind);
