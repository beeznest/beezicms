-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_checklist_tpl_item ADD INDEX idx_beezicms_checklist_tpl_item_1 (entity);
ALTER TABLE llx_beezicms_checklist_tpl_item ADD INDEX idx_beezicms_checklist_tpl_item_2 (status);
ALTER TABLE llx_beezicms_checklist_tpl_item ADD INDEX idx_beezicms_checklist_tpl_item_3 (fk_tpl);
