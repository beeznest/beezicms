-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_asset ADD UNIQUE INDEX uk_beezicms_asset_1 (ref, entity);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_2 (entity);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_3 (status);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_4 (fk_soc_supplier);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_5 (fk_soc_client);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_6 (fk_product);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_7 (fk_process);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_8 (fk_user_owner);
ALTER TABLE llx_beezicms_asset ADD INDEX idx_beezicms_asset_9 (date_next_review);
