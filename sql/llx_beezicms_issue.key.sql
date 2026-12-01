-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_issue ADD UNIQUE INDEX uk_beezicms_issue_1 (ref, entity);
ALTER TABLE llx_beezicms_issue ADD INDEX idx_beezicms_issue_2 (entity);
ALTER TABLE llx_beezicms_issue ADD INDEX idx_beezicms_issue_3 (status);
ALTER TABLE llx_beezicms_issue ADD INDEX idx_beezicms_issue_4 (date_next_review);
