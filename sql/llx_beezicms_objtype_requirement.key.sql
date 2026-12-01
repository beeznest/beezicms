-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_objtype_requirement ADD UNIQUE INDEX uk_beezicms_objtype_requirement_1 (object_type, fk_requirement);
ALTER TABLE llx_beezicms_objtype_requirement ADD INDEX idx_beezicms_objtype_requirement_2 (fk_requirement);
