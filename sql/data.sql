-- Seeds of the BeezICMS dictionaries (entity 1). Labels are English: the interface shows them through the language
-- keys BeezicmsDict_<dictionary>_<code> (beezicmsDictLabel()). Running this file again fails on the unique index and is ignored.

INSERT INTO llx_c_beezicms_likelihood (entity, code, label, value, position, active) VALUES (1, '1', 'Rare', 1, 10, 1);
INSERT INTO llx_c_beezicms_likelihood (entity, code, label, value, position, active) VALUES (1, '2', 'Unlikely', 2, 20, 1);
INSERT INTO llx_c_beezicms_likelihood (entity, code, label, value, position, active) VALUES (1, '3', 'Possible', 3, 30, 1);
INSERT INTO llx_c_beezicms_likelihood (entity, code, label, value, position, active) VALUES (1, '4', 'Likely', 4, 40, 1);
INSERT INTO llx_c_beezicms_likelihood (entity, code, label, value, position, active) VALUES (1, '5', 'Almost certain', 5, 50, 1);

INSERT INTO llx_c_beezicms_impact (entity, code, label, value, position, active) VALUES (1, '1', 'Negligible', 1, 10, 1);
INSERT INTO llx_c_beezicms_impact (entity, code, label, value, position, active) VALUES (1, '2', 'Minor', 2, 20, 1);
INSERT INTO llx_c_beezicms_impact (entity, code, label, value, position, active) VALUES (1, '3', 'Moderate', 3, 30, 1);
INSERT INTO llx_c_beezicms_impact (entity, code, label, value, position, active) VALUES (1, '4', 'Major', 4, 40, 1);
INSERT INTO llx_c_beezicms_impact (entity, code, label, value, position, active) VALUES (1, '5', 'Severe', 5, 50, 1);

INSERT INTO llx_c_beezicms_risklevel (entity, code, label, value_min, value_max, position, active) VALUES (1, 'low', 'Low', 1, 4, 10, 1);
INSERT INTO llx_c_beezicms_risklevel (entity, code, label, value_min, value_max, position, active) VALUES (1, 'medium', 'Medium', 5, 9, 20, 1);
INSERT INTO llx_c_beezicms_risklevel (entity, code, label, value_min, value_max, position, active) VALUES (1, 'high', 'High', 10, 16, 30, 1);
INSERT INTO llx_c_beezicms_risklevel (entity, code, label, value_min, value_max, position, active) VALUES (1, 'critical', 'Critical', 17, 1000, 40, 1);

INSERT INTO llx_c_beezicms_classification (entity, code, label, position, active) VALUES (1, 'public', 'Public', 10, 1);
INSERT INTO llx_c_beezicms_classification (entity, code, label, position, active) VALUES (1, 'internal', 'Internal', 20, 1);
INSERT INTO llx_c_beezicms_classification (entity, code, label, position, active) VALUES (1, 'confidential', 'Confidential', 30, 1);

INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'legal', 'Legal', 10, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'technological', 'Technological', 20, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'market', 'Market', 30, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'social', 'Social', 40, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'environmental', 'Environmental', 50, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'climate', 'Climate', 60, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'organisational', 'Organisational', 70, 1);
INSERT INTO llx_c_beezicms_issue_category (entity, code, label, position, active) VALUES (1, 'cultural', 'Cultural', 80, 1);

INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'client', 'Client', 10, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'end_user', 'End user', 20, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'employee', 'Employee', 30, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'supplier', 'Supplier', 40, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'regulator', 'Regulator', 50, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'shareholder', 'Shareholder', 60, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'community', 'Community', 70, 1);
INSERT INTO llx_c_beezicms_party_category (entity, code, label, position, active) VALUES (1, 'other', 'Other', 80, 1);

INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'policy', 'Policy', 10, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'procedure', 'Procedure', 20, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'plan', 'Plan', 30, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'form', 'Form or template', 40, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'record', 'Record', 50, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'external', 'External document', 60, 1);
INSERT INTO llx_c_beezicms_doc_type (entity, code, label, position, active) VALUES (1, 'other', 'Other', 70, 1);

INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'information', 'Information', 10, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'software', 'Software', 20, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'hardware', 'Hardware', 30, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'service', 'Service (cloud or hosting)', 40, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'people', 'People', 50, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'site', 'Site', 60, 1);
INSERT INTO llx_c_beezicms_asset_type (entity, code, label, position, active) VALUES (1, 'other', 'Other', 70, 1);

INSERT INTO llx_c_beezicms_ai_role (entity, code, label, position, active) VALUES (1, 'provider', 'AI provider', 10, 1);
INSERT INTO llx_c_beezicms_ai_role (entity, code, label, position, active) VALUES (1, 'producer', 'AI producer', 20, 1);
INSERT INTO llx_c_beezicms_ai_role (entity, code, label, position, active) VALUES (1, 'customer', 'AI customer or user', 30, 1);
INSERT INTO llx_c_beezicms_ai_role (entity, code, label, position, active) VALUES (1, 'partner', 'AI partner', 40, 1);

INSERT INTO llx_c_beezicms_supplier_criteria (entity, code, label, position, active) VALUES (1, 'security', 'Security posture', 10, 1);
INSERT INTO llx_c_beezicms_supplier_criteria (entity, code, label, position, active) VALUES (1, 'reliability', 'Reliability', 20, 1);
INSERT INTO llx_c_beezicms_supplier_criteria (entity, code, label, position, active) VALUES (1, 'compliance', 'Compliance and certifications', 30, 1);
INSERT INTO llx_c_beezicms_supplier_criteria (entity, code, label, position, active) VALUES (1, 'exit', 'Ability to exit', 40, 1);
INSERT INTO llx_c_beezicms_supplier_criteria (entity, code, label, position, active) VALUES (1, 'support', 'Support quality', 50, 1);

INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'security_event', 'Security event', 10, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'security_incident', 'Security incident', 20, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'personal_data_breach_suspected', 'Suspected personal data breach', 30, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'ai_incident', 'AI incident', 40, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'service_outage', 'Service outage', 50, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'quality', 'Quality', 60, 1);
INSERT INTO llx_c_beezicms_incident_category (entity, code, label, position, active) VALUES (1, 'other', 'Other', 70, 1);

INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'internal_audit', 'Internal audit', 10, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'certification_audit', 'Certification audit', 20, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'incident', 'Incident', 30, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'client_complaint', 'Client complaint', 40, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'supplier', 'Supplier', 50, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'process_monitoring', 'Process monitoring', 60, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'management_review', 'Management review', 70, 1);
INSERT INTO llx_c_beezicms_nc_source (entity, code, label, position, active) VALUES (1, 'other', 'Other', 80, 1);

