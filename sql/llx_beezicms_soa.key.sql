-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_soa ADD UNIQUE INDEX uk_beezicms_soa_1 (ref, entity);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_2 (entity);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_3 (status);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_4 (fk_standard);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_5 (fk_scope);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_6 (fk_rtp);
ALTER TABLE llx_beezicms_soa ADD INDEX idx_beezicms_soa_7 (fk_user_approve);
