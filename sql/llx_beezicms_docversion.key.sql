-- Copyright (C) 2026 BeezNest Belgium SRL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--

ALTER TABLE llx_beezicms_docversion ADD UNIQUE INDEX uk_beezicms_docversion_1 (ref, entity);
ALTER TABLE llx_beezicms_docversion ADD INDEX idx_beezicms_docversion_2 (entity);
ALTER TABLE llx_beezicms_docversion ADD INDEX idx_beezicms_docversion_3 (status);
ALTER TABLE llx_beezicms_docversion ADD INDEX idx_beezicms_docversion_4 (fk_doc);
ALTER TABLE llx_beezicms_docversion ADD INDEX idx_beezicms_docversion_5 (fk_ecm_file);
ALTER TABLE llx_beezicms_docversion ADD INDEX idx_beezicms_docversion_6 (fk_user_approve);
ALTER TABLE llx_beezicms_docversion ADD UNIQUE INDEX uk_beezicms_docversion_7 (fk_doc, version_label);
