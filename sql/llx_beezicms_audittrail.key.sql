-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_audittrail ADD UNIQUE INDEX uk_beezicms_audittrail_1 (entity, seq);
ALTER TABLE llx_beezicms_audittrail ADD INDEX idx_beezicms_audittrail_2 (object_type, object_id);
ALTER TABLE llx_beezicms_audittrail ADD INDEX idx_beezicms_audittrail_3 (event_code);
ALTER TABLE llx_beezicms_audittrail ADD INDEX idx_beezicms_audittrail_4 (date_event_utc);
ALTER TABLE llx_beezicms_audittrail ADD INDEX idx_beezicms_audittrail_5 (fk_user);
