# ChangeLog

All notable changes of BeezICMS. The format follows [Keep a Changelog](https://keepachangelog.com); the module follows semantic versioning once it reaches 1.0.

## 0.1.0 (in progress)

### Added
- Module descriptor `modBeezicms` (temporary module number 500100), rights of the spec (18 families), 12 dictionaries with seeds, menus, daily audit trail verification job.
- Shared standards catalog loaded on activation: Harmonized Structure, ISO/IEC 27001:2022 (93 controls), ISO 9001:2026, ISO/IEC 42001:2023 (38 controls), with mappings, default evidence links and management review inputs. Titles are paraphrases.
- Catalog importer (CSV, JSON and zip package; dry run, confirmation, idempotent, never deletes) and export in the same format. Pages: standards, requirements, import and export.
- Hash-chained audit trail with optional HMAC, daily verification, viewer, CSV export ending with the anchor.
- Translation flow: language files for every locale Dolibarr supplies (`en_US` is the source; `fr_FR` and `nl_NL` were written by the AI assistant that built the module, the others are machine translations; none has been reviewed by a native speaker), translated catalog titles (`title_<lang>` columns, locale fallback), a translation page with optional AI translation (off by default, preview, review), `test/cli/lang_check.php`.
- Setup page and dashboard (catalog and trail tiles).
- Checks: `catalog_files_check.php`, `logic_check.php`, `catalog_check.php`, `lang_check.php`.

- `BeezicmsCommonObject` and the first registers: scope (versioned, approved then frozen, new version supersedes), issues with the climate question, interested parties, processes, legal and contractual requirements. Generic list and card pages with tabs for history and for the standards and evidence of a record, dashboard block with overdue reviews and the climate warning.
- `test/cli/register_check.php`: 55 checks (trail row per action, trail failure rolls back, freeze, self-approval, new version, evidence links, rights, entity isolation).

- Documented information register: documents and versions (draft, in review, approved, superseded), files stored outside the web root and served by `document.php`, SHA-256 seals written at approval (a sealed file cannot be removed or replaced), the register entry points to the version in force, an external address can replace a file, daily verification of sealed files (`BeezicmsFiles::verifyAll`). `test/cli/doc_check.php`: 42 checks.

- Risk chain: assets (disposal needs a date and a method), actions (result required to be done, the owner can progress his own), risks (scores from the likelihood and impact dictionaries, method version fingerprint, assess, plan, accept by the owner or a delegate with confirmation above the threshold, reopen, review, close; controls and assets links; heat map whose cells equal the filtered lists), risk treatment plan (every risk owner approves before the approver), Statement of Applicability (93 lines for ISO/IEC 27001:2022, 38 for ISO/IEC 42001:2023, controls linked to risks proposed as applicable, one-form line editor with filters and progress, readiness rules, CSV export, new versions copy the lines). `test/cli/risk_check.php`: 69 checks.
- Generic card additions: workflow buttons declared by the class (`workflowActions()`), list filters (`filter_<field>`, `open=1`), input types `object` and `standard`.

- Improvement chain: objectives and measurements (RAG, SVG chart), audit programmes, audits (independence warning), findings (create nonconformities), nonconformities (corrective actions, correction, effectiveness verification), management reviews (inputs assembled as snapshots from 17 data sources, discussion, outputs). `test/cli/improve_check.php`: 76 checks. Dashboard tiles and 32 menu entries.
- Explicit help on every page behind a "?" button (`beezicmsHelp()`, `beezicmsHelpToggle()`, keys `BeezicmsHelp_<slug>_list|_create|_card|_s<status>`; steps separated by " | "), like BeezCRM. Translations (machine, not reviewed) for all 73 locales.

- People: roles (ROL) with holders (start and end dates, history kept) and required competences (level 1 to 5), competence evidence (CMP, user or external person, optional expiry, files), competence matrix page (present, expiring within `BEEZICMS_COMPETENCE_WARN_DAYS` days, expired, missing), trainings (TRN: planned, done, effectiveness evaluated, cancelled; attendees, attendance and score), HR checks (HRC: the fact and a result word, never the content, files). 7 new tables. Dashboard tiles for competence gaps and trainings awaiting evaluation. `test/cli/people_check.php`: 45 checks.

- Reminders (spec 5.5): cron job `BeezicmsReminder::runDaily` (daily), agenda event per item, due date and level, de-duplication in `llx_beezicms_reminder_log`, escalation copy to `BEEZICMS_MANAGER_USER_ID`, optional digest e-mail (`BEEZICMS_REMINDER_EMAIL`, off), live dashboard tile; settings for the manager user and the competence warning window. `test/cli/reminder_check.php`: 17 checks (RM1 to RM3).

- Suppliers (spec 6.14): evaluations (SUP) of third parties with service, criticality, data access, cloud shared responsibility and exit plan, certificates, DPA fact, scores by dictionary criterion and total, result, conditions; draft, review, approved (frozen), superseded, withdrawn; tab "BeezICMS evaluation" on the third party card; certificate expiry reminders (SU2). `test/cli/supplier_check.php`: 30 checks.

- Incidents (spec 6.15): register (INC) with report form for any user holding the report right (IN1), assessment (decision, severity, personal data breach notification decision), response, resolution, closing with lessons learned (IN3), append-only timeline with automatic status entries (IN2), affected assets and clients, one-click nonconformity carrying the links (IN4), notification deadline reminders, dashboard tile. Input type `datetime`. `test/cli/incident_check.php`: 44 checks.

- Changes (spec 6.16): register (CHG) with the clause 6.3 fields, approval with separation of duties, implementation (date) and review (result), implementation actions (type change), creation from a nonconformity or a management review with the link kept, CSV export of the change log, reminders for the planned date. `test/cli/change_check.php`: 32 checks.

- AI systems (AIS) and AI system impact assessments (AIA, versioned, approved, frozen) of spec 6.7: roles from a dictionary (multi-select input type), life cycle, human oversight, client third parties (AI4) with a tab on the third party card, dashboard flag (AI2), menus conditioned by the AI standard (AI1), incident link to an AI system.
- Audit checklists (spec 6.9): generation from clauses, from a Statement of Applicability or from a seeded random sample, free questions, evidence and results per item, findings raised from items (a nonconformity raises the nonconformity), reusable templates. `test/cli/aichecklist_check.php`: 55 checks.

### Notes
- Built for Dolibarr 24.0 and 25 (the spec said 25 only).

- Outputs: PDF models for the SoA, audit report, management review minutes, AI impact assessment, risk register, documented information register and legal register, each also as an editable ODT; the file is stored with the record (trail event `_FILE_GENERATE`, never replaced). `test/cli/pdf_check.php`: 18 checks.
- REST API (class `Beezicms`, base path `/api/index.php/beezicms/`) (read and write, workflow, catalog, trail, dashboard, exports, acknowledgements). `test/cli/api_check.php`.
- Evidence package (zip with `SHA256SUMS.txt` and the trail anchor), queue cron job and download through `document.php`. `test/cli/export_check.php`.
- Three home boxes, hook on the third party card, trigger forwarding module events, external auditor accounts with expiry and view logging, KPI snapshot cron job, user tab. `test/cli/integration_check.php`.
- Document acknowledgements with rate per document. `test/cli/ack_check.php`.
- Phase 2 structure importer: NISO STS XML and best-effort PDF. `test/cli/import_doc_check.php`.
- Phase 4 in-module AI assistant (off by default). `test/cli/assistant_check.php`.
- Translations: the keys of these features exist in `en_US`, `fr_FR`, `nl_NL`; the other locales are machine translations that no native speaker has reviewed.

### Security
- CSV exports of the change log and of the catalog neutralise cells that a spreadsheet would run as a formula (`beezicmsCsvSafe()`).
- AI assistant endpoint: a public endpoint must use https; an address of the local or private network is refused unless an administrator ticks "Allow a local endpoint" (`BEEZICMS_ASSISTANT_ALLOW_LOCAL`); calls to a public host verify the certificate and cannot reach the internal network.
- Catalog zip import: limit of 200 entries and of `BEEZICMS_IMPORT_MAX_UNPACKED_MB` (default 20) megabytes once unpacked, enforced while reading (Dolibarr has no such limit to reuse).

### Added (profiles, templates, top management)
- Dolibarr Export profiles for 16 registers and Import profiles for assets, risks, parties, issues, legal requirements and suppliers (spec 8.4), with the audit trail row written afterwards (`BeezicmsImportTrail`, hourly cron job) and before any later change of the record. `test/cli/profiles_check.php`.
- ODT templates for the SoA, the risk register, the audit report and the management review minutes (Dolibarr ODF engine, default files copied when the module is enabled, administration page Setup > ODT templates, Dolibarr model classes `doc_generic_beezicms_*_odt`).
- `BEEZICMS_TOP_MANAGEMENT_GROUP_ID`: approval of the top management records is reserved to the members of a Dolibarr user group (spec D6). `test/cli/topmgmt_check.php`.
- Translations of these strings are machine translations (`fr_FR` and `nl_NL` included) that no native speaker has reviewed.

