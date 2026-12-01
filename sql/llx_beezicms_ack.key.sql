-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_ack ADD UNIQUE INDEX uk_beezicms_ack_1 (fk_docversion, fk_user);
ALTER TABLE llx_beezicms_ack ADD INDEX idx_beezicms_ack_2 (entity);
ALTER TABLE llx_beezicms_ack ADD INDEX idx_beezicms_ack_3 (fk_user);
ALTER TABLE llx_beezicms_ack ADD INDEX idx_beezicms_ack_4 (date_ack);
