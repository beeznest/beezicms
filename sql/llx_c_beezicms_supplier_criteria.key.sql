-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_c_beezicms_supplier_criteria ADD UNIQUE INDEX uk_c_beezicms_supplier_criteria_1 (code, entity);
ALTER TABLE llx_c_beezicms_supplier_criteria ADD INDEX idx_c_beezicms_supplier_criteria_2 (entity);
