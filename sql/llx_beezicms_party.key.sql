-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_party ADD UNIQUE INDEX uk_beezicms_party_1 (ref, entity);
ALTER TABLE llx_beezicms_party ADD INDEX idx_beezicms_party_2 (entity);
ALTER TABLE llx_beezicms_party ADD INDEX idx_beezicms_party_3 (status);
ALTER TABLE llx_beezicms_party ADD INDEX idx_beezicms_party_4 (fk_soc);
ALTER TABLE llx_beezicms_party ADD INDEX idx_beezicms_party_5 (fk_legal);
ALTER TABLE llx_beezicms_party ADD INDEX idx_beezicms_party_6 (date_next_review);
