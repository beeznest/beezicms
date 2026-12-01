-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_mr_input_def ADD UNIQUE INDEX uk_beezicms_mr_input_def_1 (fk_standard, input_code);
ALTER TABLE llx_beezicms_mr_input_def ADD INDEX idx_beezicms_mr_input_def_2 (fk_requirement);
