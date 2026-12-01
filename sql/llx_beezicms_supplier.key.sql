-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_supplier ADD UNIQUE INDEX uk_beezicms_supplier_1 (ref, entity);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_2 (entity);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_3 (status);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_4 (fk_soc);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_5 (date_cert_expiry);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_6 (date_next_review);
ALTER TABLE llx_beezicms_supplier ADD INDEX idx_beezicms_supplier_7 (fk_user_evaluator);
