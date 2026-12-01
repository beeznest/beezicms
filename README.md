# BeezICMS

**BeezICMS** is an Integrated Compliance Management System and audit management module for [Dolibarr](https://www.dolibarr.org): one management system that answers to several standards at once (ISO/IEC 27001:2022 first, then ISO 9001:2026 and ISO/IEC 42001:2023). Standards, clauses and controls are data in a shared catalog; the registers (risks, documents, audits, nonconformities, management review...) are shared by all standards and tagged with the standards they serve. Every change is written to a hash-chained audit trail in the same transaction.

Developed by BeezNest Belgium SRL. Licence: GNU General Public License version 3 or later (`LICENSE`).

The functional and technical specification is `10-dolibarr-icms-module-spec.md` (v1.2). `AGENTS.md` is the guide for AI agents (and a good map for people): name mapping, conventions, translation flow, how to verify.

- Technical name `beezicms`: directory `htdocs/custom/beezicms/`, tables `llx_beezicms_*`, constants `BEEZICMS_*`, rights class `beezicms`. Top menu: **Compliance**.
- Dolibarr **24.0 and 25** (the spec said 25 only; the maintainer asked for both), PHP 8.1+.
- Module number: **temporary placeholder `500100`** until the official number is reserved on the Dolibarr wiki (spec decision D2).

## Status

Phase 1 of the spec (MVP for an ISO/IEC 27001 Stage 1 audit) is under construction. Built and checked so far:

| Area | State |
| --- | --- |
| Descriptor (rights of spec 9.3, dictionaries, cron job, menus, constants), 67 tables, dictionary seeds | done |
| Shared catalog: Harmonized Structure, ISO/IEC 27001:2022 (93 controls), ISO 9001:2026, ISO/IEC 42001:2023 (38 controls), mappings, default evidence links, management review inputs | done, loaded when the module is enabled |
| Importer (CSV/JSON/zip package, dry run first, idempotent, never deletes) and export back to the same format | done |
| Audit trail (hash chain, HMAC, daily verification, viewer, CSV export with anchor) | done |
| Translation flow: language files in all locales, translated catalog titles, optional AI translation with review | done (see below) |
| Setup page, dashboard (catalog and trail tiles) | done |
| `BeezicmsCommonObject`: create/edit/delete with the trail row in one transaction, freeze, approval with separation of duties (D5), new versions, review dates, scope tags, evidence links, numbering by masks | done (files and seals not yet) |
| Registers with generic list/card pages (history, standards and evidence tabs): scope, issues, interested parties, processes, legal and contractual | done (spec 6.1 and 6.17) |
| Documented information register (spec 6.2): documents and versions, files with SHA-256 seals at approval, supersede, external address, daily seal verification | done (acknowledgements, PDF/CSV register not yet) |
| Risk chain: assets (with disposal), risks (scoring on the dictionary scales, method version, assess/plan/accept workflow, controls and assets links, heat map), actions, risk treatment plan (owner approvals), Statement of Applicability (lines created per control, risk proposals, one-form line editor, readiness rules, CSV, versions) | done (PDF models not yet) |
| Improvement chain: objectives with measurements and RAG chart, audit programmes, audits (independence warning), findings that create nonconformities, nonconformities with corrective actions and effectiveness check, management review with inputs assembled from the registers (17 data sources), discussion and outputs | done (audit checklists, PDF minutes not yet) |
| Explicit help on every page, hidden until the "?" button next to the page title is clicked (the choice is remembered in the browser) | done |
| People (spec 6.13): roles with holders and required competences, competence evidence with expiry, competence matrix (CP1), trainings with several attendees and an effectiveness evaluation (CP2), HR checks (fact only, never the content), two dashboard tiles | done (document acknowledgements, CP3, and reminders for expiring items not yet) |
| Supplier evaluation (spec 6.14): evaluations of Dolibarr third parties flagged as suppliers, scored on the dictionary criteria, cloud shared responsibility and exit plan, review, approval, freeze, new versions superseding the previous one of the same service, certificate expiry reminders, tab on the third party card | done (links to assets, risks, AI systems and incidents not yet) |
| Incidents (spec 6.15): any user with the report right can report (short form, no other right needed), assessment with decision and severity, response, resolution, closing with lessons learned, append-only timeline, affected assets and clients, one-click nonconformity, notification deadline reminders, dashboard tile | done (AI system link, ticket link and evidence package not yet) |
| Changes (spec 6.16, clause 6.3): proposed, approved (with the separation of duties), implemented, reviewed or rejected; purpose and consequences required for a change to the management system (CH1); started from a nonconformity or a management review and kept linked (CH2); implementation actions; change log CSV export (CH3); planned date reminders | done (evidence package not yet) |
| AI systems and AI system impact assessments (spec 6.7): inventory with roles, life cycle, data, human oversight and the client third parties that use each system, versioned impact assessments approved and frozen, menus shown only when an AI standard is active or planned (AI1), dashboard flag for an active system without an approved assessment (AI2), AI tab on the third party card (AI4), incident link to an AI system | done (the assessment PDF, AI3, waits for the PDF models) |
| Audit checklists (spec 6.9): questions generated from clauses, from the applicable controls of a Statement of Applicability or from a reproducible random sample, free questions, evidence and result per item, findings raised from items, reusable templates | done (the audit report PDF is not built yet) |
| Reminders (spec 5.5): daily cron creating one agenda event per item, due date and level (due soon, overdue, overdue beyond the escalation delay with the manager copied), optional digest e-mail (off), live dashboard tile | done |
| PDF models (SoA, audit report, management review minutes, AI impact assessment, risk register, documented information register, legal register) and the same content as an editable ODT, stored as a generated file of the record with a trail row | done (Dolibarr `doc_generic_*_odt` template files are not used: the ODT is generated without a template) |
| REST API (`/api/index.php/beezicms/...`): generic resources for every register, workflow, SoA lines, review inputs, incident log, measurements, heat map, catalog, trail and its verification, dashboard, evidence package requests, acknowledgements | done (tested by direct calls and route resolution; the Dolibarr "Api" module is not enabled on the dev instance, so the REST explorer was not exercised live) |
| Evidence package (zip with manifest, `SHA256SUMS.txt`, trail anchor, register CSVs and PDFs, files, evidence links; built by a cron queue; options for private notes, personal data, official text) | done |
| Home boxes (my actions, overdue items, open nonconformities), hooks (third party card tabs), trigger forwarding the module events, external auditor accounts (group, expiry, every view logged), KPI snapshot cron, user tab | done |
| Document acknowledgements (spec 6.2, 6.13): who must read a version, one-click acknowledgement, rate per document, list page | done |
| Structure importer, phase 2: NISO STS XML and best-effort PDF (`pdftotext` only) to a catalog package, reviewed before import | done |
| In-module AI assistant (phase 4): suggestions and chat, off by default, endpoint and key in the setup, data levels, redaction, daily limit, retention, trail row per accepted suggestion | done (off until an administrator turns it on) |
| Phases 2 and 3 as a whole, rest of phase 4 | partly covered by the rows above; see "Known limits" |

## Try it

`doc/POC_WALKTHROUGH.md` walks through a first ISO/IEC 27001 cycle in the interface, in about 20 minutes.

## Translations

- Interface: `langs/<locale>/beezicms.lang`. `en_US` is the source; `fr_FR` and `nl_NL` are written by hand; every other locale is a **machine translation that no native speaker has reviewed**. `php test/cli/lang_check.php` checks every file against `en_US`.
- Coverage: 74 language folders, the same set as the CRM and Chamilo modules. `ar_DZ`, `ar_EG`, `ar_IQ`, `ar_JO`, `ar_SY` are copies of `ar_SA`, `bn_IN` of `bn_BD`, `el_CY` of `el_GR`, `zh_HK` of `zh_TW`. The 63 other locales were translated by parallel translators working from `en_US` with common usage, **without consulting Dolibarr's own `main.lang` wording**, so words such as Save or Status may differ from the core's. `br_FR` (Breton) and `tg_TJ` (Tajik) are the lowest-confidence files.
- Terms that deserve a native review in most locales: "control" (a security measure), "nonconformity", "audit trail", "management review", "interested party", "documented information", "Statement of Applicability" (written out in full except where the abbreviation is common), "incident" (Urdu, Chinese variants, Uzbek) and the loanwords "anchor" and "hash". Some count sentences were reworded in Czech, Greek, Polish, Russian, Slovak and Slovenian to fit the grammar; the `%s` order is unchanged.
- Second batch (registers, 130 keys): the translators kept the wording of the first batch and flagged for native review, in most locales, "issue" (a context issue, not an incident), "interested party", "scope", "register", "tender", "superseded", "retired" and "no longer relevant/applicable", and "self-approval". `mn_MN` "Context" is probably too literal, `br_FR` is again the weakest file, and several locales have no established ISO term for "interested party".
- Third batch (documents, 46 keys): the translators flagged "seal/sealed" (a new concept, rendered with the word for a stamp or seal), "in force", "retention", "disposal method" and "audience" (rendered as "spectators" in Burmese and Mongolian) for native review. `km_KH` uses the same word for "file" and "document", `tg_TJ` the same word for "draft" and "version", and `br_FR` and `am_ET` remain the least checked. Several agents first appended malformed lines; every file was re-verified (414 lines, no duplicate key, no line without `=`) and seven were repaired by hand.
- Fourth batch (risk chain, 187 keys): flagged for native review in most locales are "Statement of Applicability", "residual/inherent risk", "heat map", "risk treatment" and the treatment options (modify, retain, avoid, share, pursue, ignore), "asset" and "action". `zh_TW` was written without a converter and may contain Simplified-style wording; `br_FR` ("Gwerzh" for asset is a guess) and `am_ET` remain the least checked. A blank line left by one translator was removed, and every file was re-verified (601 lines, no duplicate key, no line without `=`).
- Fifth batch (objectives, audits, nonconformities, management review, help texts, 326 keys): about 110 of them are the explanatory help texts shown behind the "?" button; they name the buttons, tabs and statuses of the page, so a locale whose button wording changes needs its help texts revised. Terms flagged for native review in most locales: "finding" (audit finding, often confused with "result"), "nonconformity", "corrective action", "management review" and its "inputs/outputs", the status "handled", the colour "amber" (rendered yellow in several), and "confirmed" kept apart from "approved". `br_FR`, `am_ET`, `cy_GB` and `ne_NP` are the least checked. A first launch of the last eight translators hit a usage limit before writing anything; they were resumed and every file was re-verified (927 lines, no duplicate key, no blank line, no line without `=`, same `%s` and " | " counts as English).
- Sixth batch (people, 107 keys): flagged for native review in most locales are "role", "evidence of competence", "screening" (the HR check) and "offboarding"/"onboarding" (often rendered by a descriptive phrase), "authorities" (a role's powers) and "effectiveness" of a training. `br_FR` is again the weakest; `ne_NP`, `cy_GB` and `eu_ES` need a careful read. Every file was re-verified (1034 lines, same keys in the same order as `en_US`, no blank line, no line without `=`).
- Seventh and eighth batches (reminders 20 keys, suppliers 52 keys): flagged for native review in most locales are "criticality", "exit plan", "shared responsibility", "data processing agreement", the escalation wording ("overdue, manager informed", "escalated") and "manager" as the person responsible for the management system. `br_FR`, `am_ET`, `my_MM`, `lo_LA`, `ku_IQ`, `ne_NP` and `cy_GB` are the least checked. Every file was re-verified (1106 lines, same keys in the same order as `en_US`, no blank line, no line without `=`).
- Ninth batch (incidents, 74 keys): flagged for native review in most locales are "event only" versus "incident" (two distinct words are needed), "containment", "eradication", "lessons learned", "suspected personal data breach", "chain of custody", and the locale initials chosen for confidentiality, integrity and availability. `am_ET`, `br_FR`, `cy_GB`, `lo_LA`, `my_MM`, `mn_MN`, `ne_NP` and `ku_IQ` are the least checked; `fi_FI` uses "Poikkeustilanne" for incident while its dictionary says "Tietoturvapoikkeama". Every file was re-verified (1180 lines, same keys in the same order as `en_US`, no blank line, no line without `=`).
- Tenth batch (changes, 32 keys): flagged for native review in most locales are "change to the management system" versus "operational change" (a planned change, not a text edit), "implemented" versus "reviewed" versus "assessed", and "purpose" and "consequences" of a change. `br_FR`, `am_ET`, `cy_GB`, `lo_LA`, `my_MM`, `ne_NP`, `mn_MN` and `ku_IQ` are the least checked. Every file was re-verified (1212 lines, same keys in the same order as `en_US`, no blank line, no line without `=`).
- Eleventh batch (AI systems, impact assessments and audit checklists, 79 keys): flagged for native review in most locales are "AI system" and "AI impact assessment" (the abbreviation chosen for AI differs per language), "human oversight", "life cycle stage", "seed" (the starting number of a reproducible random sample), "checklist" and "template". `am_ET`, `br_FR`, `cy_GB`, `lo_LA`, `my_MM`, `mn_MN`, `ne_NP` and `ku_IQ` are the least checked. Every file was re-verified (1291 lines, same keys in the same order as `en_US`, no blank line, no line without `=`).
- Catalog titles are data: table `llx_beezicms_requirement_i18n`, import columns `title_<lang>`, shown in the language of the user with a locale fallback (`fr_BE` to `fr_FR` to English). The page **Compliance > Catalog > Translations** finds missing titles, can translate them with the AI service configured in Dolibarr (**off by default**, setting `BEEZICMS_AI_TRANSLATE`), shows the result before saving, saves as "machine translation", and lets a person correct and mark them reviewed. See `doc/ADMIN_GUIDE.md` for exactly what is sent.

## Install

1. Copy or clone this folder to `htdocs/custom/beezicms/` (or link it).
2. Home, Setup, Modules: enable **BeezICMS**. Dependencies: Third parties, Agenda, Scheduled jobs, ECM (enabled automatically if needed). Enabling creates the tables, loads the default catalog (Harmonized Structure and ISO/IEC 27001 are made active) and registers the daily audit trail verification job.
3. Give users the rights in Users, Permissions (family BeezICMS). Only catalog read, context read, documents read, objectives read, improvement read and incident report are granted by default.
4. Make sure Dolibarr's cron (`scripts/cron/cron_run_jobs.php`) runs from the system crontab.

Disabling the module never drops tables or data.

## Verify

```text
php test/cli/lang_check.php
php test/cli/catalog_files_check.php
php test/cli/logic_check.php
php test/cli/catalog_check.php /path/to/dolibarr/htdocs     # needs the module enabled; rolls back
php test/cli/register_check.php /path/to/dolibarr/htdocs    # registers, approval, freeze, evidence, trail; rolls back
php test/cli/doc_check.php /path/to/dolibarr/htdocs         # documents, files, seals, supersede; rolls back and removes its files
php test/cli/risk_check.php /path/to/dolibarr/htdocs        # assets, risks, actions, treatment plan, SoA; rolls back
```

## Decisions taken by the implementer

Where the spec is silent or ambiguous (spec 13.3):

- **Names**: `beezicms` everywhere instead of `icms` (see `AGENTS.md`). Two spec column names that contained `icms` were renamed: `addressed_by_icms` is `addressed_by_system` (interested party) and `icms_change_needed` is `system_change_needed` (nonconformity).
- **Dolibarr 24 and 25**: `need_dolibarr_version = array(24, 0)`.
- **Risk level bands**: the spec lists critical as 20 to 25, leaving 17 to 19 undefined. They are put in "critical" (17 and above), so no score has no level.
- **Catalog entity**: catalog queries use `entity IN (0, <getEntity>)` because `getEntity()` alone returns only the current entity for a custom element.
- **Status of imported standards**: new standards are created as draft (0); Harmonized Structure and ISO/IEC 27001 are made active by the default load. ISO 9001 and ISO/IEC 42001 stay draft until a person activates them (decision D12 on the 9001 edition is still open).
- **Translations of the catalog** were brought forward from phase 4 (maintainer's request); a text typed or reviewed by a person is never overwritten by an import or by the AI.
- **Generic register pages** (`register_list.php`, `register_card.php`) instead of one card/list/note/agenda page per object, and **numbering with the core mask engine** (`BEEZICMS_<SLUG>_MASK`) instead of one `mod_<object>_standard.php` per object. The document and note tabs come with the first register that has files.
- **First review date**: a new reviewable record counts its creation date as its first review, so the next one is creation plus 12 months.
- **Default evidence links** shown on a record are those of the standards it is tagged with, or of the active standards when untagged. The HS (pseudo-standard) has no default links in the seed; its view of mapped evidence comes with the requirement page.
- **Rows without a reference**: line-like tables (`soaline`, `measurement`, `mrinput`, `mroutput`, `finding`) have no `ref` column.
- **Spec points still open**: D10 (HMAC key is on by default), D12, D15 (the module stays private).

- **Reminders**: the digest e-mail, when turned on, lists only the items reminded in that run (a rerun the same day sends nothing, RM1), not everything outstanding. Items without an owner go to the manager user (`BEEZICMS_MANAGER_USER_ID`) or are skipped. The sources are actions, audits (lead), management reviews (chair), objectives (next measurement), trainings (planned date), competence evidence (expiry, unless newer evidence exists) and every reviewable register with an owner. Supplier certificates, incidents and changes are added with those registers.
- **Suppliers**: the third party must already be flagged as a supplier in Dolibarr (the module refuses otherwise and says so, it never edits the third party). The third party name is copied into the evaluation so the evidence stays readable if the third party is deleted (SU1). The total score is the plain average of the criteria scores (1 to 5). An evaluation is identified by supplier and service description: approving a newer version supersedes the older approved one of the same service only.
- **Incidents**: the date fields of an incident carry the time (a new `datetime` input type). A reporter who only holds the report right sees a short form and cannot read the register; any assessment, decision or notification field they fill in is dropped. An event decided as "event only" can be closed right after the assessment without lessons learned; a decided "incident" needs them, and who was notified when a notification was decided. The timeline stores automatic entries as language keys so each reader sees them in their own language; free entries are stored as typed. The notification fields record a decision by the organisation, not legal advice.
- **Changes**: the spec's change type `icms` is called `system` here (no bare `icms` in a value). Approval uses the module's usual approval (right `approve` of the improvement family, separation of duties, trail): a proposed change is approved directly, there is no review step; the approved change is frozen except its planned date and external link, and the implementation date and the review result are recorded by the workflow actions. Rejecting uses the Withdraw button with a reason.
- **AI systems**: the AI menus and the third party tab read the setting `BEEZICMS_AI_ACTIVE`, which the catalog keeps up to date (1 when a standard with AI features, ISO/IEC 42001 in the default catalog, is active or planned); the module sets it when it is enabled and whenever a standard changes status. The regulatory notes are internal notes, labelled as not legal advice. AI roles are chosen from the dictionary (several can be ticked) and stored as a comma separated list of codes.
- **Audit checklists**: questions are neutral prompts ("Show evidence for 9.2.1: title") built from the paraphrased titles in the language of the user who generates them, then stored as written. The checklist can change while the audit is planned, in preparation or in progress; once reported it is frozen with the audit.

- **External auditors**: a Dolibarr user placed in the group "BeezICMS external auditors (read only)" with an expiry date; the group carries read rights only and every page view is written to the trail (`BEEZICMS_AUDITOR_VIEW`). The group id is kept in `BEEZICMS_AUDITOR_GROUP_ID`.
- **REST API**: the base path is `/api/index.php/beezicms/`; the resource is the register slug in the plural (`/risks`, `/incidents`...). Writes check the same rights as the pages and write the trail row with origin `api`; a frozen record answers 409. Personal-data columns are not returned unless the key holder has the right.
- **ODT**: generated by the module without a template file (headings, paragraphs, tables, footer with reference, status, date, user and trail anchor). A Dolibarr ODT template per object is not provided.
- **Evidence package**: requests are queued and built by the cron job (or from the page); a package is never replaced, only deleted by a user with the right, and the official text of a standard is excluded unless `BEEZICMS_EXPORT_OFFICIAL_TEXT` is set and the text was verified.
- **Assistant**: off by default; it talks to an OpenAI-compatible endpoint set by the administrator (not Dolibarr's `Ai` class, because it needs the data-level and redaction controls). It never writes a record by itself: a person accepts each suggested field.
- **Not done**: Dolibarr Export/Import profiles, the setting `BEEZICMS_TOP_MANAGEMENT_GROUP_ID`, CSV import profiles of spec 8.4, live REST explorer test.

## Known limits

The audit trail cannot stop someone who controls the whole server and `conf.php` from rewriting the entire chain. The anchors (sequence and hash) printed on exported files are what make that detectable.
