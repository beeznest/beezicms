-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_legal ADD UNIQUE INDEX uk_beezicms_legal_1 (ref, entity);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_2 (entity);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_3 (status);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_4 (fk_soc);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_5 (fk_contrat);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_6 (fk_user_owner);
ALTER TABLE llx_beezicms_legal ADD INDEX idx_beezicms_legal_7 (date_next_review);
