# Dolibarr module "ICMS" (Integrated Compliance Management System): functional and technical specification

An Integrated Compliance Management System and audit management module for Dolibarr ERP, written for BeezNest Belgium SRL. The top menu label in Dolibarr is "Compliance".

Prepared 4 November 2026 for Yannick. Version 1.2 of this specification (updated 24 November 2026). Version 1.1 is kept as `/workspace/iso/10-dolibarr-icms-module-spec.v1.1.md`.

Status on 24 November 2026: the 27001-first sequencing (groundwork file `01-sequencing-recommendation.md`, option B) was accepted on 9 November 2026. Production Dolibarr will be upgraded to the stable version 25 release before ICMS is installed there. The module is developed on a local instance that tracks the current git state of version 25. Decisions recorded in section 16 now include D1 and its production-deployment sub-choice, D2, D3, D4, D5, D8, D11 and D14. Decisions D6, D7, D9 and D13 are configuration settings with defaults, and do not have to be settled before a coding tool starts. The decisions that remain open are D10 (how the audit trail is keyed), D12 (which ISO 9001 edition to load) and D15 (whether to publish the module). D12 should be settled before the ISO 9001 catalog is loaded in phase 3. D10 and D15 do not have to be settled before coding starts.

This document is written so that a coding agent (Grok Build or Claude Code) can build the module from it alone. It is also written so that Yannick can read it, decide the remaining open points in section 16, and hand it over.

## Contents

- 0. How to read this document
- 1. Goals, non-goals and design principles
- 2. Target platform
- 3. Architecture overview
- 4. Standards catalog, including the standards importer in section 4.5
- 5. Cross-cutting services
- 6. Business objects
- 7. Data model
- 8. Outputs, including the optional AI assistant in section 8.6
- 9. Dolibarr integration details
- 10. Phased delivery plan
- 11. Test plan
- 12. Non-functional requirements
- 13. Instructions to the coding agent
- 14. Summary of certification-evidence and nice-to-have features
- 15. Sources
- 16. Decisions for Yannick
- 17. Changelog
- Appendix A. Seed data for the default catalog

## 0. How to read this document

### 0.1 Abbreviations used

Every abbreviation is explained the first time it appears. For convenience, the main ones are also listed here.

| Abbreviation | Meaning |
|---|---|
| ICMS | Integrated Compliance Management System: one management system that answers to several standards at once, with compliance evidence as the focus. In this document it is also the name of the Dolibarr module. |
| HS | Harmonized Structure: the common clause structure (clauses 4 to 10) and common text that ISO uses for all its management system standards. It replaced what was called Annex SL. |
| ISMS | Information security management system (ISO/IEC 27001). |
| QMS | Quality management system (ISO 9001). |
| AIMS | Artificial intelligence management system (ISO/IEC 42001). |
| AI | Artificial intelligence. |
| SoA | Statement of Applicability: the list of every reference control of a standard's annex, saying whether it applies, why, and whether it is implemented. |
| NC | Nonconformity: a requirement that is not fulfilled. |
| CA | Corrective action: an action that removes the cause of a nonconformity so that it does not happen again. |
| OFI | Opportunity for improvement: an auditor's suggestion that is not a nonconformity. |
| CB | Certification body: the company that performs the certification audit. |
| ERP | Enterprise resource planning software; here, Dolibarr. |
| ECM | Electronic content management: Dolibarr's document management feature and its file index table `llx_ecm_files`. |
| API | Application programming interface. In Dolibarr, the REST API (an HTTP and JSON interface) under `/api/index.php/`. |
| CRUD | Create, read, update and delete. |
| PDF | Portable Document Format. |
| ODT | OpenDocument Text, the LibreOffice text format that Dolibarr can fill in as a document template. |
| CSV | Comma-separated values, a plain-text table format. |
| JSON | JavaScript Object Notation, a plain-text data format. |
| YAML | "YAML Ain't Markup Language", a plain-text data format. |
| ER diagram | Entity-relationship diagram: a picture of tables and how they link. |
| GPL | GNU General Public License. Dolibarr is licensed under GPL version 3 or later ("GPLv3+"). |
| PHP | The programming language Dolibarr is written in. |
| SQL | Structured Query Language, used to talk to the database. |
| UTC | Coordinated Universal Time. |
| SHA-256 | A standard cryptographic hash function that turns any data into a fixed 64-character fingerprint. |
| HMAC | Hash-based message authentication code: a hash computed with a secret key, so that only someone with the key can produce a valid value. |
| RAG | Red, amber, green: a three-colour status display. |
| GDPR | General Data Protection Regulation, the EU data protection law (Regulation (EU) 2016/679). |
| MVP | Minimum viable product: the smallest first delivery that is useful on its own. |
| STS | Standards Tag Suite: a published XML format for the full text and metadata of standards documents, defined by ANSI/NISO Z39.102 (see section 4.5). |
| NISO | National Information Standards Organization, the body that publishes the Standards Tag Suite. |
| XML | Extensible Markup Language, a structured text format. |
| MCP | Model Context Protocol: a way for coding and chat agents to call tools, including a Dolibarr REST API (an HTTP and JSON interface). |

### 0.2 Marking of features: certification evidence versus nice-to-have

Every feature in this document carries one of two tags:

- **[CERT]** means the feature produces or protects evidence that a certification auditor is likely to ask for, because it supports a requirement of at least one of the three standards. If it is missing, BeezNest would have to keep that evidence somewhere else (a spreadsheet or a Word file).
- **[NICE]** means the feature saves time or improves comfort, but the certification does not depend on it.

Note that no standard requires a software tool. A certification auditor checks that the required documented information exists and is controlled, not where it is stored. The [CERT] tag therefore means "this is where the evidence will live", not "the standard requires this software".

### 0.3 About the standards and copyright

The texts of ISO 9001, ISO/IEC 27001 and ISO/IEC 42001 are sold by ISO and protected by copyright. This specification and the module therefore never contain the wording of a requirement or a control. Clause numbers and control identifiers are used as references, and every title shipped in the seed data is a short paraphrase written for this project. Each seed row carries a flag `is_paraphrase = 1`. Users who own a licensed copy of a standard may import or type the official wording into a private, per-entity store (`llx_icms_requirement_text`, section 4.5), but it is never shipped, exported in the evidence package, or exposed through the API by default.

Where this document describes what a clause asks for, it is a paraphrase. Where the paraphrase comes from a public summary rather than from the standard itself, this is stated. Sources used:

- For ISO/IEC 27001:2022 clauses and Annex A: the groundwork file `03-iso27001-2022-refresher.md`, which relies on IAF MD 26 (https://iaf.nu/iaf_system/uploads/documents/IAF_MD26_Issue_2_15012023.pdf), the Alcumus gap analysis (https://www.alcumus.com/wp-content/uploads/2022/12/ISO-27001-2022-Transition-Gap-Analysis.pdf), the SGS white paper on ISO/IEC 27002:2022 and the Advisera list of controls (https://advisera.com/27001academy/iso-27001-controls/).
- For ISO 9001:2026: the table of contents in the free preview published by iTeh/SIST (https://cdn.standards.iteh.ai/sist-preview/iso/iso-9001-2026/f019c820593640a0a84140a0acb8be6d/iso-9001-2026.pdf), ISO's own summary (https://www.iso.org/quality-management/iso-9001-2026) and a commercial transition guide (https://isomanaged.com/alphazdocuments/downloads/ISO9001-2026-Transition-Guidance.pdf). The 9001 catalog is at table-of-contents depth only; deeper subdivisions (for example 5.2.1 and 5.2.2, mentioned in the transition guide) are not listed in the preview and must be added by Yannick from the purchased copy.
- For ISO/IEC 42001:2023: the table of contents in the free preview (https://cdn.standards.iteh.ai/samples/81230/4c1911ebc9a641fcb6ee21aa09c28ad3/ISO-IEC-42001-2023.pdf) and public lists of the 38 Annex A controls (for example https://policymint.ai/iso-42001-controls/ and https://mindsetcyber.com.au/iso-42001-controls-list/).

All seed data must be checked by the licence holder against the licensed copies before it is used as evidence (decision D14, 24 November 2026). The module makes this easy: the standards importer and the `verified_by` / `verified_on` workflow in section 4.5 record who checked each requirement against the licensed copy, and the dashboard shows how many seed rows are still unverified.

### 0.4 Context: why this module and what it must serve

BeezNest Belgium SRL has three people. It develops Chamilo, an open-source learning management system, and hosts client portals. It already uses Dolibarr for clients and invoicing. The plan (groundwork file `01-sequencing-recommendation.md`, option B), accepted by Yannick on 9 November 2026, is one integrated management system built on the Harmonized Structure from the start, certified first to ISO/IEC 27001:2022 (initial audit around mid-2027), then extended to ISO 9001:2026 and ISO/IEC 42001:2023 at the first surveillance audit.

Three facts from the groundwork shape the design:

1. **Integration lowers audit cost only if it is real.** Under Global ACI-TECH-3-008 (formerly IAF MD 11), a certification body may reduce combined audit time by up to 20 percent, depending on how integrated the system is: one set of documents, one management review, one internal audit approach, one set of policies and objectives, one improvement process (groundwork file 01, section 2.4). The module therefore keeps one register per topic, shared by all standards, and tags records with the standards they serve. It never duplicates a risk, a document or an audit per standard.
2. **Standards are added later.** ISO 9001 and ISO/IEC 42001 come after ISO/IEC 27001. Adding a standard must therefore be a data import, not a software release.
3. **Three people means impartiality is tight.** ISO/IEC 27001 clause 9.2.2 requires auditors to be selected so that the audit is objective and impartial (paraphrase, groundwork file 03, section 2.3). The module must record who audits what and warn when someone audits their own work.

## 1. Goals, non-goals and design principles

### 1.1 Goals

- G1. Hold, in Dolibarr, the documented information that BeezNest's ICMS needs for ISO/IEC 27001:2022 certification, and later ISO 9001:2026 and ISO/IEC 42001:2023.
- G2. Treat standards, clauses, controls and the mappings between them as data that can be imported, versioned and corrected without changing code.
- G3. Make every record traceable: who created or changed it, when, and what changed, in a trail that cannot be silently altered.
- G4. Let Yannick produce, in a few clicks, an evidence package for an auditor for a given standard and date range.
- G5. Remind owners before review dates are missed.
- G6. Reuse Dolibarr's own building blocks (users, third parties, contracts, ECM files, agenda, cron, document models, REST API, extrafields) rather than rebuilding them.

### 1.2 Non-goals

- The module does not give legal advice. The legal and contractual register records what BeezNest has identified and decided; it does not tell anyone what the law requires.
- The module does not contain the text of any ISO standard.
- The module is not a generic workflow engine or a full document editor. Documents are written in LibreOffice, Markdown or similar, and uploaded.
- The module does not call any external software-as-a-service (SaaS). No cloud AI, no external analytics, no external font or script hosting.
- The module does not replace the certification body's own audit tools.

### 1.3 Design principles

- P1. **One register per topic, many standards.** Records are shared; a many-to-many "scope tag" says which standards a record serves.
- P2. **Data, not code, for standards.** Any behaviour that depends on a clause (for example, which management review inputs a standard requires) is driven by catalog data.
- P3. **Approve, then freeze.** Records that serve as evidence (approved documents, accepted risks, approved SoA versions, closed audits, signed-off management reviews) become read-only once approved. A change creates a new version or a new record; it never overwrites the approved one.
- P4. **Soft delete only for evidence.** Once a record has left draft status it cannot be physically deleted; it can only be withdrawn or archived, with a reason.
- P5. **Dolibarr conventions first.** Follow the ModuleBuilder template and Dolibarr's coding rules (section 9). Where Dolibarr has a function, call it.
- P6. **Small-company proportionality.** Few mandatory fields; sensible defaults; no feature that needs a fourth person to operate.

## 2. Target platform

### 2.1 Dolibarr version

**Decision D1 (9 November 2026).** Production Dolibarr at BeezNest runs version 24 (stable **24.0.2**, released on 2 October 2026; sources: the Dolibarr wiki release list, https://wiki.dolibarr.org/index.php/List_of_releases,_change_log_and_compatibilities, and the `24.0.2` tag on GitHub, https://github.com/Dolibarr/dolibarr/tags). Development of this module happens on a local Dolibarr instance that tracks the current git `develop` branch, which will become version 25. That choice gives more flexibility with MCP agent permissions during coding.

On 9 November 2026, the develop branch defines `DOL_MAJOR_VERSION` as `25` and `DOL_MINOR_VERSION` as `0.0-alpha`, so `DOL_VERSION` is **`25.0.0-alpha`** (source: https://raw.githubusercontent.com/Dolibarr/dolibarr/develop/htdocs/version.inc.php; `htdocs/filefunc.inc.php` now includes that file with `require_once 'version.inc.php'` rather than defining the version itself). The wiki lists Dolibarr 24 as supporting PHP 7.2 to PHP 8.5, and MySQL 5.7.7 or later, MariaDB 10.3 or later, or PostgreSQL 9.1 or later; confirm the develop PHP and database ranges in the ModuleBuilder template of the develop tree when coding starts.

**Build target.** The module is built and tested against current Dolibarr `develop` (the future 25.x line). The module descriptor declares `need_dolibarr_version = array(25, 0)` from the start, including during alpha development on the develop tree. The module is not supported on Dolibarr 24.

**Production deployment — decided (9 November 2026), decision D1 sub-choice.** Production will be upgraded to a stable Dolibarr 25 release first, and ICMS will be installed there only after that upgrade. Certification evidence must not sit on an unreleased develop build in production. Development continues on the local develop (version 25) instance, which also avoids fighting MCP permission limits on the older production tree. The rejected alternative was to keep production on 24.0.2 and constrain the module to interfaces that exist in both trees.

The PHP minimum declared in the module follows the ModuleBuilder template of the tree being built against. Development and tests should run on PHP 8.2 or later.

### 2.2 Dolibarr conventions this module follows, with sources

The conventions below were checked against the Dolibarr 24.0.2 source tree and the Dolibarr wiki on 4 November 2026. Document delivery names (`document.php`, `dol_check_secure_access_document`, `FormFile::showdocuments`, `restrictedArea`) were re-checked against the develop tree on 9 November 2026 (sources cited in section 5.7). Where develop differs from 24.0.2 in a way that matters for this module, the coding agent must note it in the module README and follow the develop / version 25 behaviour, because production will run stable 25 before ICMS is installed (section 2.1).

| Convention | What it means here | Source |
|---|---|---|
| ModuleBuilder template | The module is generated with Dolibarr's ModuleBuilder (a standard module since Dolibarr 9.0) and then extended. The template is the reference for file layout. | https://wiki.dolibarr.org/index.php/Module_development ; https://wiki.dolibarr.org/index.php?title=Module_ModuleBuilder ; https://github.com/Dolibarr/dolibarr/tree/24.0.2/htdocs/modulebuilder/template |
| Agent rules shipped with the template | Dolibarr 24 ships an `AGENTS.md` inside the ModuleBuilder template, with rules for coding agents (tabs not spaces, PSR-12 otherwise, `GETPOST()` with a type, `newToken()` in forms, `getDolGlobalString()`, `isModEnabled()`, `dol_syslog()`, no direct curl, no new external dependencies, use core functions). These rules are binding for this module. | https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/modulebuilder/template/AGENTS.md |
| Module descriptor | Class `modIcms` in `core/modules/modIcms.class.php`, extending `DolibarrModules`, declaring `numero`, `rights_class`, `module_parts`, `dirs`, `config_page_url`, `langfiles`, `phpmin`, `need_dolibarr_version`, `const`, `tabs`, `dictionaries`, `boxes`, `cronjobs`, `rights`, `menu`. | template `core/modules/modMyModule.class.php` (link above) |
| Module number | Numbers 0 to 94999 are reserved for core modules, 95000 to 99999 for community modules in the Dolibarr community repository, 100000 to 499999 for editors who reserve a range on the wiki page, and the template's placeholder 500000 is for private use. | https://wiki.dolibarr.org/index.php/List_of_modules_id |
| Tables | One SQL file per table in `sql/`, named `llx_<module>_<object>.sql`, plus `llx_<module>_<object>.key.sql` for indexes and foreign keys, plus `llx_<module>_<object>_extrafields.sql` where extrafields are supported. Every table uses the `llx_` prefix, `rowid` as primary key, and an `entity` column for multi-company. | template `sql/` folder |
| Object classes | Each object class extends `CommonObject`, declares `$module`, `$element`, `$table_element`, `$picto`, `$isextrafieldmanaged`, `$ismultientitymanaged`, status constants, and a `$fields` array that drives forms, lists and SQL. CRUD uses `createCommon()`, `fetchCommon()`, `updateCommon()`, `deleteCommon()` and `setStatusCommon()`. | template `class/myobject.class.php`; https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/core/class/commonobject.class.php |
| Linked objects | Dolibarr's generic link table `llx_element_element` (`fk_source`, `sourcetype`, `fk_target`, `targettype`, `relationtype`) with `add_object_linked()` and `fetchObjectLinked()`. | https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/install/mysql/tables/llx_element_element.sql |
| Permissions | `$this->rights[]` entries with an id built from the module number, a label, an object key and a permission key; checked in code with `$user->hasRight('icms', '<object>', '<perm>')`. | template descriptor, lines on `$this->rights` |
| Menus | `$this->menu[]` entries with `fk_menu`, `type` (top or left), `titre`, `mainmenu`, `leftmenu`, `url`, `langs`, `position`, `enabled`, `perms`, `user`. | template descriptor |
| Triggers | A class `InterfaceIcmsTriggers` extending `DolibarrTriggers` in `core/triggers/interface_50_modIcms_IcmsTriggers.class.php`, with a `runTrigger($action, $object, User $user, Translate $langs, Conf $conf)` method. Business events are named in capitals, for example `ICMS_RISK_CREATE`. | https://wiki.dolibarr.org/index.php/Triggers ; template `core/triggers/` |
| Hooks | Use Dolibarr's hook system, for example to add a block on the third-party card. | https://wiki.dolibarr.org/index.php/Hooks_system |
| Extrafields | Objects with `$isextrafieldmanaged = 1` get an `admin/<object>_extrafields.php` page and a `_extrafields` table, so users can add their own fields without code. | https://wiki.dolibarr.org/index.php/Extrafields ; template `admin/myobject_extrafields.php` |
| Scheduled jobs (cron) | `$this->cronjobs[]` entries of `jobtype` `method`, pointing to a class and method, with `frequency` and `unitfrequency` (60 for minute, 3600 for hour, 86400 for day, 604800 for week). They run through Dolibarr's "Scheduled jobs" module. | template descriptor, cron section |
| REST API | A file `class/api_icms.class.php` with a class extending `DolibarrApi`, methods annotated with `@url GET ...`, `@url POST ...` and so on. Services appear in the API explorer at `/api/index.php/explorer`. Clients authenticate with the HTTP header `DOLAPIKEY`; with multi-company, the header `DOLAPIENTITY` selects the entity. | https://wiki.dolibarr.org/index.php/Module_Web_Services_API_REST_(developer) ; template `class/api_mymodule.class.php` |
| PDF models | Classes in `core/modules/icms/doc/pdf_<name>.modules.php`, selected per object type, generated through `generateDocument()`. | https://wiki.dolibarr.org/index.php/Create_a_PDF_document_template ; template `core/modules/mymodule/doc/` |
| ODT models | Class `doc_generic_<object>_odt` that fills user-supplied ODT templates stored in `DOL_DATA_ROOT/doctemplates/<module>/`, with the template path in a constant such as `ICMS_SOA_ADDON_PDF_ODT_PATH`. | https://wiki.dolibarr.org/index.php/Create_an_ODT_or_ODS_document_template ; template `doc_generic_myobject_odt.modules.php` |
| Numbering models | `mod_<object>_standard.php` giving references such as `RSK-2027-0001`. | template `core/modules/mymodule/mod_myobject_standard.php` |
| Files | Uploaded files are stored under the module's document directory and indexed in `llx_ecm_files` (with `src_object_type`, `src_object_id`, `filepath`, `filename`, `gen_or_uploaded`). Use `dol_add_file_process()` and `addFileIntoDatabaseIndex()`; use `dol_compress_dir()` to build zip files. | https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/install/mysql/tables/llx_ecm_files.sql ; https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/core/lib/files.lib.php |
| Multi-company | The MultiCompany module is an external module (sold on Dolistore) and is used at BeezNest (decision D3, 9 November 2026). Core Dolibarr keeps an `entity` column everywhere; module SQL must filter with `entity IN (getEntity(...))`. The standards catalog is shared across companies (rows stored with `entity = 0`, and `getEntity()` for catalog objects must include that shared entity). Registers and evidence files belong to one company: queries use the current entity, and files go under `$conf->icms->multidir_output[$entity]`. | https://wiki.dolibarr.org/index.php/Module_MultiCompany ; AGENTS.md "Multi-entity compatibility" |
| Tamper-evident log pattern | Dolibarr's core "Unalterable logs" module (`blockedlog`) chains a signature over the previous record's hash. It only tracks financial events, so the ICMS module implements its own chain following the same idea. | https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/blockedlog/class/blockedlog.class.php |
| Language and coding rules | Dolibarr's development rules. | https://wiki.dolibarr.org/index.php/Language_and_development_rules |

One discrepancy in the 24.0.2 template is worth knowing: the template SQL file names the creator column `fk_user_create`, while the template class and `CommonObject` use `fk_user_creat`. This module uses **`fk_user_creat`** everywhere, consistent with the class `$fields` arrays.

### 2.3 Module identity

- Directory: `htdocs/custom/icms/` (installed as an external module).
- Module class: `modIcms`; `rights_class = 'icms'`; language file `icms@icms`.
- Table prefix: `llx_icms_`.
- Module number: **placeholder `numero = 500100`**, clearly marked as temporary in the descriptor comment and the module README, until Yannick reserves an official number on the Dolibarr wiki list of module identifiers (https://wiki.dolibarr.org/index.php/List_of_modules_id). Decision D2 (9 November 2026) is to reserve that official number; Yannick does the wiki edit himself. Before any publication (decision D15, still open), also search Dolistore (https://www.dolistore.com/) for a name clash with "ICMS" or an `icms` directory.
- Top menu label: **Compliance** (`mainmenu = icms`). The module technical name remains `icms` / `Icms`; only the human-facing top menu title is "Compliance".
- Family: `other` (or a custom family "Compliance" / "ICMS" via `familyinfo`; this is cosmetic).
- Licence: GPL version 3 or later (section 13.4).

## 3. Architecture overview

### 3.1 Building blocks

The module has five layers. Each is described in detail later.

1. **Standards catalog** (section 4). Standards, their clauses and controls, the Harmonized Structure clauses, and the mappings between them. Loaded through the standards importer (section 4.5) from the module's own CSV or JSON format, from NISO STS XML, or from a purchased PDF. The catalog is shared across companies; licensed official text is stored privately per company. Read-only for most users.
2. **Cross-cutting services** (section 5). Audit trail, evidence links, scope tags (which standards a record serves), approval and versioning, review-date reminders, numbering, file attachments.
3. **Business objects** (section 6). The registers and records of the ICMS: context, documents, assets, risks, SoA, AI systems, objectives, audits, nonconformities, management reviews, competence, suppliers, incidents, changes and legal requirements. These registers belong to one company (one MultiCompany entity) at a time.
4. **Outputs** (section 8). Dashboards and widgets, PDF and ODT documents, evidence export packages, CSV exports, REST API. An optional AI assistant (section 8.6) can be switched on later; it is off by default and is not required for certification.
5. **Setup** (section 9.7). Risk scales, acceptance thresholds, reminder lead times, numbering masks, document templates, and, when used, the AI assistant connection.

### 3.2 How a standard-agnostic design works in practice

The module never contains a line such as `if ($standard == '27001')`. Instead:

- Each standard is a row in `llx_icms_standard`, with a `code` (for example `ISO27001`), an `edition` (`2022`) and flags saying which features it uses, such as `has_soa` (has an annex of reference controls that needs a Statement of Applicability) and `has_ai_impact` (needs AI system impact assessments).
- Each clause or control is a row in `llx_icms_requirement`, with a reference (`6.1.3`, `A.5.23`), a `kind` (`clause` or `control`), a parent, a paraphrased title and flags such as `doc_info` (whether documented information is to be maintained or retained) and `soa_line` (whether it must appear in the SoA).
- The Harmonized Structure is itself loaded as a pseudo-standard with code `HS`. Each standard clause maps to an HS clause through `llx_icms_requirement_map`. Shared clauses are therefore mapped once (to HS), and evidence attached to an HS-mapped clause can be shown for every standard that maps to it.
- The management review inputs that a standard requires are rows in `llx_icms_mr_input_def`, each pointing to a clause and to a named data source (section 6.12). Adding ISO 9001 later adds rows, not code.
- The default "which clauses does this object type evidence" table is data (`llx_icms_objtype_requirement`), loaded with the seed.

### 3.3 One record, many standards

Every business record can be tagged with one or more standards through `llx_icms_record_standard`. A risk about client data leaking from a Chamilo portal is tagged `ISO27001`; a risk about a language model giving wrong answers in a Chamilo AI helper is tagged `ISO27001` and `ISO42001`. Dashboards, SoA views and evidence packages filter on these tags. A record with no tag is treated as serving every active standard (this is the normal case for shared processes such as document control and management review).

## 4. Standards catalog [CERT]

The catalog is the foundation for the SoA, the audit checklists, the evidence links and the evidence packages. It is tagged [CERT] because the SoA and the audit programme cannot be built without it.

### 4.1 Tables

**`llx_icms_standard`**: one row per standard edition.

| Column | Type | Notes |
|---|---|---|
| rowid | integer, primary key | |
| entity | integer, default 0 | Shared catalog. Catalog rows are stored with `entity = 0` so every company in a MultiCompany installation sees the same standards, clauses and controls (decision D3, 9 November 2026). Queries use `entity IN (getEntity('icms_standard'))`, and sharing for these elements must include entity 0. |
| code | varchar(32), required | For example `ISO27001`, `ISO9001`, `ISO42001`, `HS`. Unique together with `edition` and `entity`. |
| edition | varchar(16), required | For example `2022`, `2026`, `2023`. |
| label | varchar(255) | Paraphrased short name, for example "Information security management systems". |
| amendments | varchar(255) | Free text, for example "Amd 1:2024 (climate)". |
| has_soa | smallint, default 0 | 1 if the standard has an annex of reference controls that needs an SoA (27001, 42001). |
| has_ai_features | smallint, default 0 | 1 shows AI inventory and AI impact assessment menus (42001). |
| is_pseudo | smallint, default 0 | 1 for `HS`, which is a structure, not a certifiable standard. |
| status | integer | 0 = draft (imported, not active), 1 = active (in the ICMS scope), 2 = planned (used for gap analysis, not yet certified), 9 = withdrawn. |
| certification_target_date | date | Optional; used on the dashboard. |
| catalog_version | varchar(32) | Version string of the imported seed file, for example `beeznest-2026-11-04`. |
| catalog_sha256 | char(64) | Hash of the imported file, for traceability. |
| C | | Common columns, section 7.1. |

**`llx_icms_requirement`**: one row per clause, sub-clause, control group or control.

| Column | Type | Notes |
|---|---|---|
| rowid | integer, primary key | |
| entity | integer, default 0 | Shared with the parent standard (decision D3). |
| fk_standard | integer, required | Points to `llx_icms_standard`. |
| req_key | varchar(64), required | Stable key, unique per standard: for example `6.1.3`, `A.5.23`, `A.6.2.8`. Never reused. |
| fk_parent | integer | Parent requirement (for example `6.1` for `6.1.3`; `A.5` for `A.5.23`). |
| kind | varchar(16), required | `clause`, `control_group` or `control`. |
| title | varchar(255), required | **Paraphrased** short title. |
| is_paraphrase | smallint, default 1 | Must be 1 for shipped seed data. |
| summary | text | Optional paraphrased summary written by BeezNest. Never official text. |
| official_text_private | (removed from this shared table) | Official wording is not stored on the shared catalog row. It lives in the per-entity table `llx_icms_requirement_text` (section 4.5), so one company's licensed text is never visible to another company. |
| doc_info | varchar(8) | `M` if documented information must be maintained, `R` if it must be retained, `MR` for both, empty otherwise. Seed values come from public summaries and must be verified. |
| soa_line | smallint, default 0 | 1 if the requirement must appear as a line in the SoA (all Annex A controls of 27001 and 42001). |
| auditable | smallint, default 1 | 1 if it can appear in an audit checklist (leaf clauses and controls). |
| attributes | text (JSON) | Optional tags, for example the ISO/IEC 27002:2022 attributes (control type, security properties, cybersecurity concepts), entered by the user. Not seeded. [NICE] |
| position | integer | Sort order. |
| status | integer | 1 = active, 9 = obsolete (kept for history, hidden in new SoA versions). |
| verified_by, verified_on | (on the per-entity text table) | Who checked the paraphrase, numbering and, where stored, the official wording against a licensed copy, and when. See `llx_icms_requirement_text` in section 4.5. A dashboard widget still counts unverified requirements. |
| tms, date_creation, fk_user_creat, fk_user_modif, import_key | | Standard Dolibarr columns. |

**`llx_icms_requirement_map`**: links between requirements of different standards.

| Column | Type | Notes |
|---|---|---|
| rowid | integer, primary key | |
| entity | integer, default 0 | Shared catalog (decision D3). |
| fk_req_from | integer, required | Usually a clause of a real standard. |
| fk_req_to | integer, required | Usually an HS clause, or a control of another standard. |
| map_type | varchar(16), required | `equivalent` (same HS requirement), `extends` (the standard adds specific requirements on top of the HS clause), `related` (topic overlap, a judgement), `split` (one HS clause corresponds to several sub-clauses in this standard). |
| note | varchar(255) | Short explanation. |
| source | varchar(255) | Where the mapping comes from: `HS structure`, `BeezNest judgement`, or a URL. |

**`llx_icms_objtype_requirement`**: default evidence mapping per object type (section 5.2).

| Column | Type | Notes |
|---|---|---|
| rowid | integer | |
| entity | integer, default 0 | Shared catalog (decision D3). |
| object_type | varchar(64) | `$element` of the object class, for example `icms_risk`. |
| fk_requirement | integer | |
| note | varchar(255) | Why this object type evidences this requirement. |

### 4.2 Import format (module CSV and JSON)

The first input of the standards importer (section 4.5) is the module's own format. The import accepts **CSV** (UTF-8, comma separator, double-quote enclosure, header row) and **JSON** in phase 1. YAML import is [NICE] and only allowed if a GPL-compatible pure-PHP parser is already available in the Dolibarr tree; the coding agent must not add a Composer dependency for it (see section 13). The seed files shipped in `/workspace/iso/icms-catalog/` (and copied into the module's `catalog/` directory) are CSV. NISO STS XML and a best-effort PDF parser are added in phase 2 and are described in section 4.5; all three inputs feed the same catalog tables.

A catalog package is a folder or zip with these files:

| File | Content | Columns |
|---|---|---|
| `standard.csv` | One line per standard | `code,edition,label,amendments,has_soa,has_ai_features,is_pseudo,catalog_version` |
| `requirements_<code>_<edition>.csv` | One line per requirement | `req_key,parent_key,kind,title,is_paraphrase,doc_info,soa_line,auditable,position` |
| `mapping.csv` | One line per mapping | `from_standard,from_edition,from_key,to_standard,to_edition,to_key,map_type,note,source` |
| `objtype_requirement.csv` | Default evidence mapping | `object_type,standard,edition,req_key,note` |
| `mr_inputs.csv` | Management review inputs | `standard,edition,req_key,input_code,label,data_source,position` |
| `manifest.json` | Package metadata | `{"catalog_version": "...", "created": "...", "author": "...", "licence": "...", "paraphrase_notice": "..."}` |

### 4.3 Import rules

- R1. Import is idempotent: importing the same file twice changes nothing. Rows are matched on (`code`, `edition`) for standards and (`standard`, `req_key`) for requirements.
- R2. A changed title or flag updates the row and writes an audit trail entry (section 5.1) showing old and new values.
- R3. A requirement missing from a new import is never deleted. It is set to status 9 (obsolete) if no record links to it, and flagged for review on the import report if records do link to it.
- R4. Import runs first as a dry run that shows a report (rows added, changed, obsoleted, errors) and asks for confirmation.
- R5. Rows with `is_paraphrase` other than 1 are refused unless setup constant `ICMS_ALLOW_OFFICIAL_TEXT_IMPORT` is 1, which displays a warning about copyright.
- R6. The SHA-256 hash of each imported file is stored in `catalog_sha256` and in the audit trail.
- R7. Import requires the permission `icms->catalog->write`.
- R8. An export function writes the current catalog back to the same CSV format, so that corrections made in the user interface can be kept under version control.

### 4.4 Cross-standard mapping

Shared HS clauses are mapped once. Each standard's clause 4.1 maps to `HS 4.1` with `map_type = equivalent` or `extends`. The user interface then shows, on any HS clause, all standard clauses that map to it and all evidence linked to any of them. This is what lets one management review or one internal audit serve all standards.

Where a standard splits an HS clause (for example ISO 9001:2026 splits 6.1 into 6.1.1, 6.1.2 and 6.1.3, according to the preview table of contents), each sub-clause maps to `HS 6.1` with `map_type = split`. Where a standard adds topic-specific clauses that do not exist in the HS (for example ISO/IEC 27001 clauses 6.1.2 and 6.1.3 on information security risk assessment and treatment, or ISO/IEC 42001 clause 6.1.4 on AI system impact assessment), they map to the nearest HS clause with `map_type = extends`.

Mappings between Annex A controls of ISO/IEC 27001 and ISO/IEC 42001 (for example supplier controls) are `related` and are BeezNest's own judgement. They are optional seed data and are clearly labelled as such.

The seed mapping table is in Appendix A.6.

### 4.5 Standards importer [CERT for CSV and JSON in phase 1; STS and PDF in phase 2]

**Purpose.** Load a standard's structure (and, when the licence allows, its official wording) into the shared catalog, from one of three inputs, without writing a software release each time a standard or edition is added. Decision D14 (24 November 2026) is that this importer, together with the `verified_by` workflow below, is how licensed copies are brought into ICMS. The licence holder is the person who verifies the import against the licensed copy.

**Three inputs, one catalog.** Every successful import, after the user has previewed and confirmed it, writes to the same tables (`llx_icms_standard`, `llx_icms_requirement`, `llx_icms_requirement_map`, and the related catalog tables). The three inputs are:

1. **The module's own CSV or JSON format**, described in section 4.2. This is the format of the seed catalog in `/workspace/iso/icms-catalog/`. It is the safe baseline, it works for any standard, and it is the only importer required in phase 1. Phase 1 can load ISO/IEC 27001:2022 from the seed files and is enough for a Stage 1 audit.
2. **NISO STS XML.** The Standards Tag Suite is a common XML format for publishing and exchanging the full text and metadata of standards. The current official standard is ANSI/NISO Z39.102-2022, STS version 1.2, published in November 2022 (sources: the NISO list of information standards, https://www.niso.org/publications/standards; the STS committee page, https://www.niso.org/standards-committees/sts; and the non-normative tag library and samples at https://niso-sts.org/). The importer maps numbered sections and clauses, annexes and annex controls onto catalog requirements (identifiers, paraphrased or official titles, parent relationships and sort order). Buyers of ISO and national standards do not always receive the XML; the importer must tolerate that and must not assume every licensed copy is STS. Where a file uses the older ISOSTS vocabulary that NISO STS grew out of, the importer should accept the compatible parts and report anything it cannot map.
3. **A best-effort PDF parser**, used only on a PDF that the user already owns. The module extracts text (preferring the system tool `pdftotext` from poppler-utils when it is installed; if it is missing, the import page says so clearly and refuses the PDF path rather than adding a new Composer library). It then detects numbered clause headings (for example `5.2`, `6.1.3`) and Annex A control identifiers (for example `A.5.23`, `A.8.13`). Because layout varies between publishers, this path is never silent: the user always sees a preview and can correct the tree before anything is saved. The parser must not be advertised as a substitute for a structured STS or CSV import.

**Import flow.** The user uploads a file (or a zip of the module CSV format), chooses the input type if it cannot be detected, and runs a parse. The module shows a preview tree of the standard, clauses and controls it found, with a difference report against any catalog version already stored for the same `code` and `edition` (rows that would be added, changed, or marked obsolete, following the rules in section 4.3). The user corrects labels, numbering, parent relationships and kind (`clause`, `control_group`, `control`) in that preview, then confirms. Only the confirm step writes to the catalog. Import is permission `icms->catalog->write`. Each confirmed import is a new catalog version: a new edition of a standard (for example ISO/IEC 27001:2022 and a later edition) is a new `llx_icms_standard` row, and `llx_icms_requirement_map` keeps the mapping between editions as well as the mapping to the Harmonized Structure. The SHA-256 of each imported file, the importer type, the catalog version string and the user who confirmed are written to the audit trail.

**Licensing and official text.** Full official wording is stored only privately, in the current company (the current MultiCompany entity), never on the shared catalog row. Table `llx_icms_requirement_text` holds, per entity and per requirement: `official_text_private`, `licence_holder` (name or organisation), `licence_reference` (for example an invoice or licence number), `source_format` (`typed`, `sts`, `pdf`, `csv`), `verified_by` (Dolibarr user), `verified_on` (date), and the usual creation stamps. The official text is never written into evidence packages or into the REST API by default (`ICMS_EXPORT_OFFICIAL_TEXT` stays 0). A requirement is not treated as verified until a user who is allowed to write the catalog has confirmed that they checked it against the licensed copy and has set `verified_by` and `verified_on`. The dashboard shows how many requirements are still unverified. Seed paraphrases stay flagged `is_paraphrase = 1` and are never presented as official text.

**Test fixtures for the proof of concept, not stored in the repository.** The module repository and this workspace must not contain the text of ISO standards, even free ones. Tests use small synthetic CSV, JSON, STS XML and PDF fixtures written for the module (numbered clauses and fake Annex A identifiers, no ISO wording). For a manual proof of concept on real typography, Yannick can himself download these legally free documents and run the importer; the coding agent must not download or commit them:

- ISO/IEC 29110-5-1-1:2025, the Entry profile of the software engineering standard for very small entities (organisations of up to 25 people), free from ISO, https://www.iso.org/standard/85420.html, used to exercise the PDF parser.
- ISO/IEC 29110-5-1-2:2025, the Basic profile, listed at CHF 0 on the IEC webstore, https://webstore.iec.ch/en/publication/105848, also for the PDF parser.
- ISO/IEC 27000:2026, Information security management systems — Overview, the sixth edition, published on 3 July 2026. Checked on 24 November 2026: the IEC webstore lists it at CHF 0.- (https://webstore.iec.ch/en/publication/114782) and the ISO "Security, safety and risk" sector page lists "ISO/IEC 27000 … Published in 2026 CHF 0" (https://www.iso.org/sectors/security-safety-risk). The standard's ISO page is https://www.iso.org/standard/27000 (the fetched page did not itself show a price; the sector page and the IEC store are the sources for the zero price). ISO's former list of freely available standards (https://standards.iso.org/ittf/PubliclyAvailableStandards/index.html) now redirects to the ISO and IEC webstores. This edition is an overview of concepts and relationships rather than a vocabulary list (ISO's own description on that standard page). It is still a legally obtainable PDF from the 27000 family, suitable for exercising the parser on real ISO typography.

**Why STS and PDF wait until phase 2.** Phase 1 already imports the seed catalog in CSV and JSON, which is enough to load ISO/IEC 27001:2022 and sit a Stage 1 audit. Parsing NISO STS and real PDFs, building the preview and difference screen, and storing licensed text safely are substantially more work and are not required for that audit. They are therefore delivered in phase 2, in time for day-to-day operation and Stage 2, when the purchased copies should be in the catalog.

**Acceptance criteria.**

- IMP1. Importing the seed CSV package creates the expected catalog counts (Appendix A) and is idempotent (section 4.3).
- IMP2. A synthetic NISO STS fixture with numbered sections and an annex of controls produces the same requirement tree, after the user confirms the preview, as the equivalent CSV.
- IMP3. A synthetic PDF with numbered clause headings and Annex A identifiers is parsed into a preview the user can correct; nothing is saved until confirm; a corrected identifier is what gets stored.
- IMP4. Official text stored for entity 1 is invisible to entity 2, is absent from a default evidence package and from the default API output, and is marked with licence holder, licence reference, `verified_by` and `verified_on`.
- IMP5. Importing a second edition of the same standard creates a new catalog version and leaves the previous edition in place, with a mapping between matching requirement keys where the user confirmed one.

## 5. Cross-cutting services

### 5.1 Immutable audit trail [CERT]

**Why.** Several clauses ask for documented information to be controlled, including protection against unintended alteration and control of changes (ISO/IEC 27001, ISO 9001 and ISO/IEC 42001 clause 7.5.3, paraphrased). ISO/IEC 27001 Annex A control 5.33 (protection of records) and 8.15 (logging) also apply to the ICMS records themselves. An auditor will ask how BeezNest knows that a risk acceptance or an approval was not changed afterwards. The trail answers that question.

**What is recorded.** Every create, update, status change, approval, version change, withdrawal, deletion of a draft, file upload or removal, evidence link change, catalog import, evidence package export, self-approval justification, accepted AI suggestion (section 8.6), and access by a user in the external-auditor group (page views of ICMS records, file downloads and package downloads) on any ICMS object.

**Table `llx_icms_audittrail`** (append-only):

| Column | Type | Notes |
|---|---|---|
| rowid | integer, primary key | |
| entity | integer | |
| seq | bigint, required | Strictly increasing per entity, without gaps. |
| event_code | varchar(64), required | For example `ICMS_RISK_CREATE`, `ICMS_RISK_MODIFY`, `ICMS_RISK_ACCEPT`, `ICMS_DOCVERSION_APPROVE`, `ICMS_EXPORT_CREATE`. |
| object_type | varchar(64) | `$element` of the object. |
| object_id | integer | |
| object_ref | varchar(128) | Copied, so the trail stays readable if the object is archived. |
| fk_user | integer | Dolibarr user who acted. 0 for cron. |
| user_login, user_fullname | varchar(128), varchar(255) | Copied at the time of the event, so renaming a user later does not change history. |
| date_event_utc | datetime, required | UTC. Displayed in the user's time zone. |
| ip_address | varchar(64) | From Dolibarr's `getUserRemoteIP()`. |
| origin | varchar(16) | `ui`, `api`, `cron`, `import`, `ai`. |
| diff_json | mediumtext | JSON array of `{"field": ..., "old": ..., "new": ...}`. For a creation, `old` is null. Long text fields are stored in full. Extrafields are included with the prefix `options_`. |
| reason | text | Required for approvals, acceptances, reopenings, withdrawals and deletions of drafts. Optional otherwise. |
| prev_hash | char(64) | `row_hash` of the previous row of the same entity (64 zeros for the first). |
| row_hash | char(64), required | SHA-256 over the canonical JSON of all the columns above plus `prev_hash`. |
| hmac | char(64) | Optional HMAC-SHA256 of `row_hash`, keyed with a secret derived from `$dolibarr_main_instance_unique_id` (from `conf.php`). Makes it harder for someone with database access but without the configuration file to rebuild a valid chain. |

A small helper table `llx_icms_audittrail_head` (`entity`, `last_seq`, `last_hash`) is locked with `SELECT ... FOR UPDATE` inside the same database transaction as the business change, so that two concurrent writes cannot produce the same sequence number.

**Canonical JSON.** Keys sorted alphabetically, UTF-8, no insignificant whitespace, dates in ISO 8601 UTC (`2027-03-01T09:15:00Z`), numbers as strings with a dot decimal separator. The exact canonicalisation function is part of the code and must have a unit test with fixed expected hashes.

**How it is written.** All ICMS object classes extend one base class, `IcmsCommonObject extends CommonObject` (section 13.2). Its `create()`, `update()`, `delete()`, `setStatusCommon()` wrappers load the previous state (into `$this->oldcopy`, as Dolibarr core does), perform the change, compute the diff, and call `IcmsAuditTrail::record()` inside the same transaction. If writing the trail fails, the whole transaction is rolled back. The trail is therefore not written by the trigger class (which can be disabled); the trigger class is used only for integrations (section 9.4).

**How tampering is made evident.**

- The application has no code path that updates or deletes trail rows, and no user interface to do so. The API is read-only for the trail.
- A daily cron job recomputes the whole chain and writes the result (valid, or the first broken `seq`) to `llx_icms_audittrail_check`. A broken chain shows a red banner on the ICMS dashboard and sends an email to the ICMS manager.
- Every evidence package and every PDF of a management review or SoA prints the `seq` and `row_hash` of the latest trail row at the time of generation. These printed "anchors" live outside the database (in files given to the auditor), so a later rewrite of the chain would no longer match them.
- [NICE] A setup button installs database triggers on MySQL or MariaDB (and an equivalent on PostgreSQL) that refuse `UPDATE` and `DELETE` on `llx_icms_audittrail`. This needs the database `TRIGGER` privilege and is therefore optional.

**Honest limit.** Someone with full control of the server and the configuration file can still rewrite the whole chain. The anchors in exported files are what make such a rewrite detectable. This limit must be stated in the module's documentation.

**Acceptance criteria.**

- AT1. Creating, editing, approving and withdrawing any ICMS object each create exactly one trail row with the correct user, UTC time, event code and field-level diff.
- AT2. A failure to write the trail rolls back the business change.
- AT3. Changing any byte of any trail row directly in the database makes the next verification run report that row's `seq` as broken.
- AT4. Two concurrent edits (simulated in a test) produce consecutive `seq` numbers and a valid chain.
- AT5. The trail of an object is visible on a tab "History (ICMS)" of its card, newest first, with old and new values.
- AT6. The trail can be exported as CSV for a date range, with a final line giving the anchor hash.

### 5.2 Evidence links: which clauses a record evidences [CERT]

Every object type has default links to the clauses and controls it usually evidences, loaded from `objtype_requirement.csv` (Appendix A.7). In addition, users can add or exclude links on a single record.

**Table `llx_icms_evidence_link`**: `rowid`, `entity`, `object_type`, `object_id`, `fk_requirement`, `link_mode` (`manual` adds a link, `excluded` removes a default link for this record), `comment`, `fk_user_creat`, `date_creation`.

Default links are computed at read time and not stored, so that improving the seed mapping improves all records at once.

On every requirement page (for example "ISO/IEC 27001 A.8.13, information backup"), the module shows: the SoA line for it, every record that evidences it (default and manual links, minus exclusions), filtered by standard tags and optionally by date range, and the evidence of every requirement mapped to it through `llx_icms_requirement_map`.

**Acceptance criteria.** EV1: a new risk shows the default links of `icms_risk` without any user action. EV2: a manual link appears in the requirement's evidence view and in the evidence package index. EV3: excluding a default link on one record does not affect other records. EV4: every link change writes an audit trail row.

### 5.3 Scope tags: which standards a record serves [CERT]

**Table `llx_icms_record_standard`**: `rowid`, `entity`, `object_type`, `object_id`, `fk_standard`. A record with no row serves all active standards. The card shows the tags as coloured badges; lists can be filtered by them.

### 5.4 Approval, versioning and freezing [CERT]

Clause 7.5.2 of all three standards asks for documented information to be reviewed and approved for suitability and adequacy (paraphrase). The module implements a small, uniform approval model:

- Objects that are **documents of the ICMS** (scope statement, documented information versions, SoA, risk treatment plan, audit programme, audit report, management review minutes) have versions. A version moves from Draft to In review to Approved. Approving freezes it. Changing it means creating the next version, which starts as a copy in Draft. The previous approved version becomes Superseded when the new one is approved.
- Objects that are **records** (risks, NCs, incidents, trainings, measurements, and so on) do not have versions. They move through their own workflow. Fields that carry a decision (for example a risk acceptance) are frozen once set; changing them requires an explicit "reopen" action with a reason, which is logged.
- Each approval stores `fk_user_approve`, `date_approve` and `approval_comment`. When the approver is also the author, it also stores `self_approved = 1` and a mandatory `self_approval_justification`.
- Setup constant `ICMS_APPROVAL_SEPARATION` decides what happens when the approver is also the author. Decision D5 (9 November 2026) sets the default to `1`: the module shows a warning and will not complete the approval until the user has typed a written justification. That justification, the two user identifiers and the fact of self-approval are written to the audit trail. Self-approvals in the period are listed automatically as a management review input (section 6.12), so they are reviewed again by top management. The other values remain available in setup: `0` allows self-approval silently, and `2` refuses it outright.

### 5.5 Review dates and reminders [CERT for the dates, NICE for the e-mail]

Many records must be reviewed periodically (for example the policy, the risk assessment, supplier evaluations, legal requirements). Clauses 6.1.2 (risk assessments at planned intervals, in 27001 clause 8.2), 9.1, 9.2 and 9.3 all imply planned intervals (paraphrase). The module stores, on every reviewable object, `date_last_review`, `review_interval_months` and `date_next_review` (computed, but editable). The default interval is 12 months (`ICMS_DEFAULT_REVIEW_MONTHS`), and can be changed in setup (decision D9, recorded as a configuration default on 9 November 2026). Reminders create Dolibarr agenda events by default. The optional daily e-mail digest is off until outgoing mail is known to work and an administrator turns `ICMS_REMINDER_EMAIL` on.

**Cron job `IcmsReminder::runDaily`** (declared in `$this->cronjobs`, `unitfrequency` 86400, `frequency` 1):

1. Collects all items due within `ICMS_REMINDER_LEAD_DAYS` (default 14) or overdue: review dates, action due dates, audit dates, management review dates, supplier certificate expiry dates, training due dates, measurement due dates.
2. For each item and owner, creates at most one Dolibarr agenda event (`ActionComm`) per due date and reminder level, using a de-duplication table `llx_icms_reminder_log` (`object_type`, `object_id`, `due_date`, `level`, `date_sent`).
3. If `ICMS_REMINDER_EMAIL` is 1, sends one digest email per owner through Dolibarr's own mail sending (`CMailFile`), using the email settings already configured in Dolibarr. No external mail service is called. The default is 0, so this step is skipped until an administrator turns the digest on (decision D9).
4. When an item is overdue by more than `ICMS_ESCALATION_DAYS` (default 14), copies the ICMS manager (`ICMS_MANAGER_USER_ID`) on the agenda event (and on the digest, if the digest is on).

**Cron job `IcmsAuditTrail::verifyChain`**: daily, see section 5.1.

**Cron job `IcmsKpi::snapshot`** [NICE]: weekly, stores dashboard figures in `llx_icms_kpi_snapshot` (`date_snapshot`, `kpi_code`, `fk_standard`, `value`) so that trends can be shown in the management review.

**Acceptance criteria.** RM1: an item due in 10 days with a 14-day lead time creates one agenda event on the first run, and nothing on the second run the same day; if `ICMS_REMINDER_EMAIL` is 1, it also sends one digest email on that first run, and none if the setting is 0. RM2: an overdue item escalates after the configured delay. RM3: with the cron module disabled, the dashboard still shows overdue items (computed live).

### 5.6 References and numbering

Each object has a `ref` generated by a numbering model (`mod_<object>_standard.php`) using a prefix and the year: for example `CTX-` (context issue), `IP-` (interested party), `DOC-` (documented information), `AST-` (asset), `RSK-` (risk), `RTP-` (risk treatment plan), `SOA-`, `AIS-` (AI system), `AIA-` (AI impact assessment), `OBJ-` (objective), `AUP-` (audit programme), `AUD-` (audit), `FND-` (finding), `NC-`, `ACT-` (action), `MR-` (management review), `TRN-` (training), `SUP-` (supplier evaluation), `INC-` (incident), `CHG-` (change), `LEG-` (legal or contractual requirement), `PRC-` (process), `EXP-` (evidence package). Masks are editable in setup.

### 5.7 File attachments and Dolibarr ECM [CERT]

**Decision D4 (9 November 2026).** Evidence files live in the standard Dolibarr module documents directory, with Dolibarr access control. Yannick's requirement is that they sit wherever Dolibarr module files normally live, as long as there is access control. External URI references remain available as an optional extra (see below), not as the primary store.

**Where files are stored.** Uploaded evidence is written under `$conf->icms->dir_output`, which resolves to `DOL_DATA_ROOT/icms/` (outside the web document root). Per object the path is `$conf->icms->dir_output/<object type>/<ref>/`, for example `DOL_DATA_ROOT/icms/icms_risk/RSK-2026-0001/`. With the MultiCompany module enabled, use `$conf->icms->multidir_output[$entity]` the same way core modules do. The module descriptor declares `$this->dirs = array("/icms/temp");` so Dolibarr creates the tree under the data root on activation (ModuleBuilder pattern: https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/modulebuilder/template/core/modules/modMyModule.class.php). Permanent files must never be stored under `htdocs/`.

**How files are served.** Downloads go only through `htdocs/document.php` with `modulepart=icms` (and the relative path). That script calls `dol_check_secure_access_document($modulepart, $original_file, $entity, $user, $refname, 'read')` in `htdocs/core/lib/files.lib.php` (develop tree, https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/core/lib/files.lib.php) and refuses the file when access is denied. Object cards also call `restrictedArea()` from `htdocs/core/lib/security.lib.php` before showing or changing a record. The module must register the `icms` modulepart so the permission check maps to `$user->hasRight('icms', '<object>', 'read'|'write'|'delete')` (and the evidence-specific rights below).

**User interface.** Every object card has a "Files" (documents) tab built from the ModuleBuilder template `myobject_document.php`. The tab uses `FormFile` from `htdocs/core/class/html.formfile.class.php` (https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/core/class/html.formfile.class.php): `showdocuments($modulepart, $modulesubdir, $filedir, ...)` builds the documents box, and `list_of_documents(...)` renders the file list inside it (the older `show_documents` wrapper is deprecated; prefer `showdocuments`). Uploads go through Dolibarr's standard file process so each file is indexed in `llx_ecm_files` with `src_object_type` and `src_object_id` set, and therefore also appears in Dolibarr's electronic content management (ECM) module if that module is enabled.

**Access control.** Rights are module rights per user group: at least `read`, `write` and `delete` on evidence files (mapped either as object-level `read`/`write`/`delete` or as a dedicated `evidence` permission family; the coding agent picks one pattern and uses it consistently). Decision D11 (24 November 2026) requires a dedicated external-auditor group with ICMS-only read rights (list, card, documents tab, evidence package download, and no write or delete, and no rights on invoicing or other modules). Temporary auditor accounts have an expiry date and all of their ICMS access is logged; details are in section 8.3 and section 9.3. Direct filesystem access to `DOL_DATA_ROOT` is denied to the web server's public users; only the PHP process reads the files after the permission check.

**Integrity.** When a documented information version or any other record is approved, the module computes the SHA-256 of each attached file and stores it in `llx_icms_file_seal` (`rowid`, `entity`, `object_type`, `object_id`, `fk_ecm_file`, `filename`, `sha256`, `size`, `date_seal`, `fk_user`). The same hash is written into the hash-chained audit trail (section 5.1) on upload, replace and seal events. A sealed file can no longer be deleted or replaced from the ICMS user interface. The evidence package includes these hashes, and the verification job reports any sealed file whose content no longer matches.

**Optional external references.** The module still supports an "external evidence reference" (`llx_icms_external_ref`: `object_type`, `object_id`, `label`, `uri`, `sha256` optional, `date_checked`), shown on the same tab, for pointers to a Git repository or a file share when a master copy genuinely lives elsewhere. The primary store for certification evidence remains `DOL_DATA_ROOT/icms/` (and, with MultiCompany, the per-entity path under `$conf->icms->multidir_output[$entity]`). Decision D8 (24 November 2026) is that ICMS runs inside the existing production Dolibarr, with strict module permissions, rather than in a separate instance. That has consequences that are operational, not code: the production Dolibarr application and its database become an asset in the ISO/IEC 27001 scope; anyone with Dolibarr administrator rights can reach ICMS data, so administrator accounts must be kept to a minimum and reviewed; and backup, monitoring and encryption at rest of `DOL_DATA_ROOT/icms/` (and of the database) are points for the information security risk register.

### 5.8 Status conventions

All status values are integer constants on each class, displayed with Dolibarr's `LibStatut()` badges. Common meanings across objects: `0` draft, `1` validated or active, `2` to `8` object-specific steps, `9` cancelled or withdrawn. Withdrawn records stay visible with a filter. Physical deletion is only allowed in status 0 (draft) and requires the `delete` permission; it is logged.

## 6. Business objects

Each object below is described with: its purpose; the clauses and controls it evidences by default (paraphrased; these become the seed rows of `objtype_requirement.csv`); its table or tables (columns beyond the common columns of section 7.1); its statuses and workflow; its links; its permission family (section 9.3); and its acceptance criteria. Clause numbers without a standard name refer to the shared HS clause, which has the same number in all three standards.

### 6.1 Scope, context, interested parties and processes [CERT]

**Purpose.** Record the context of the organisation, the interested parties and their requirements, the scope of each management system, and the processes of the ICMS with their interactions.

**Clauses evidenced.** 4.1 (internal and external issues; for ISO/IEC 27001:2022 with Amd 1:2024 and for ISO 9001:2026, whether climate change is a relevant issue); 4.2 (interested parties, their relevant requirements, and which of them are addressed through the management system); 4.3 (scope, which must be available as documented information; ISO/IEC 27001 also asks to consider interfaces and dependencies with activities performed by others; ISO 9001 asks to justify any requirement determined as not applicable); 4.4 (the management system including the processes needed and their interactions); 8.1 (criteria for processes). Sources: groundwork file 03 and the ISO 9001:2026 transition guide cited in section 0.3.

**Tables.**

`llx_icms_scope` (element `icms_scope`, versioned per section 5.4). One row per scope statement version per standard; a single integrated scope may be tagged with several standards.

| Column | Type | Notes |
|---|---|---|
| version | integer | 1, 2, 3 ... |
| scope_text | text, required | The scope statement as it will appear on the certificate request. |
| boundaries | text | Organisational, physical (offices, home offices, data centres) and technical boundaries. |
| interfaces | text | Interfaces and dependencies with activities performed by other organisations (hosting provider, email provider). |
| exclusions | text | For ISO 9001: requirements determined as not applicable, with justification. |
| fk_doc | integer | Optional link to the controlled document that contains the scope. |
| status | integer | 0 draft, 1 in review, 2 approved, 3 superseded, 9 withdrawn. |

`llx_icms_issue` (element `icms_issue`): internal or external issue.

| Column | Type | Notes |
|---|---|---|
| issue_type | varchar(16), required | `internal` or `external`. |
| category | varchar(32) | Free list from a dictionary: legal, technological, market, social, environmental, climate, organisational, cultural... |
| description | text, required | |
| effect | text | Effect on the intended results of the management system. |
| is_climate | smallint | 1 if this row is the answer to the climate change question. The dashboard warns if no row with `is_climate = 1` exists for an active standard that needs it. |
| climate_relevant | smallint | 1 relevant, 0 judged not relevant (with the reason in `effect`). |
| date_identified, date_last_review, review_interval_months, date_next_review | date, integer | |
| status | integer | 1 active, 9 no longer relevant. |

`llx_icms_party` (element `icms_party`): interested party.

| Column | Type | Notes |
|---|---|---|
| fk_soc | integer | Optional link to a Dolibarr third party (client, supplier, authority). |
| party_name | varchar(255), required | Used when there is no third party, for example "Learners on client portals" or "Belgian data protection authority". |
| party_category | varchar(32) | Client, end user, employee, supplier, regulator, shareholder, community, other. |
| requirements | text, required | Relevant needs and expectations, in BeezNest's own words. |
| addressed_by_icms | smallint, required | 1 if addressed through the management system, 0 if not; required by clause 4.2 c) in the current HS. |
| addressed_note | text | How or why not. |
| fk_legal | integer | Optional link to a legal or contractual requirement (section 6.17). |
| date_last_review, review_interval_months, date_next_review | | |
| status | integer | 1 active, 9 archived. |

`llx_icms_process` (element `icms_process`): process of the ICMS.

| Column | Type | Notes |
|---|---|---|
| label | varchar(255), required | For example sales, onboarding a client portal, hosting operations, support, development, offboarding (examples from groundwork file 03). |
| fk_user_owner | integer, required | Process owner. |
| inputs, outputs | text | |
| criteria | text | Criteria for the process and how it is controlled (clause 8.1). |
| kpi_note | text | Optional link to objectives and measurements. |
| status | integer | 1 active, 9 retired. |

`llx_icms_process_link` (`fk_process_from`, `fk_process_to`, `label`) records interactions between processes. The module draws a simple process map from it with a Mermaid diagram rendered locally (the Mermaid JavaScript file must be bundled in the module, not loaded from the internet) [NICE].

**Workflow.** Scope: versioned approval (section 5.4). Issues, parties, processes: active or archived, with periodic review.

**Links.** Party to Dolibarr third party; party to legal requirement; issue and party to risks (`llx_element_element`); process to assets, risks and objectives.

**Permissions.** Family `context`: read, write, delete, approve.

**Acceptance criteria.**

- CX1. A scope version can be approved, after which it is read-only; a new version starts as a copy of the approved one.
- CX2. The context page lists issues grouped by internal and external, and shows a warning when the climate question has not been answered for ISO/IEC 27001 or ISO 9001.
- CX3. Every interested party has the "addressed through the ICMS" flag set (yes or no) before it can be saved as active.
- CX4. Selecting a Dolibarr third party fills the name and category automatically; the party card appears as a block on the third party's card through a hook.
- CX5. The process list can be exported as CSV and included in the evidence package.

### 6.2 Documented information register [CERT]

**Purpose.** Control every policy, procedure, plan and record template of the ICMS: identification, versions, review and approval, distribution, retention, and links to files.

**Clauses evidenced.** 7.5.1 (documented information required by the standard and determined necessary by the organisation), 7.5.2 (identification, format, review and approval), 7.5.3 (availability, protection, distribution, access, storage, change control, retention and disposition, documents of external origin); 5.2 (policy available as documented information); ISO/IEC 27001 Annex A 5.1 (policies, including acknowledgement by relevant people, per groundwork file 03, section 4.3) and 5.37 (documented operating procedures); ISO/IEC 42001 Annex A A.2.2 to A.2.4 (AI policy and its review).

**Tables.**

`llx_icms_doc` (element `icms_doc`): the register entry, one per document.

| Column | Type | Notes |
|---|---|---|
| ref | varchar(128) | For example `DOC-POL-001`. |
| label | varchar(255), required | For example "Information security policy". |
| doc_type | varchar(32), required | Policy, procedure, plan, form or template, record, external document, other. |
| origin | varchar(16) | `internal` or `external` (documents of external origin, for example a hosting provider's security whitepaper). |
| fk_user_owner | integer, required | |
| classification | varchar(32) | Public, internal, confidential (from a dictionary aligned with Annex A 5.12). |
| storage_location | varchar(255) | Where the master lives if not in Dolibarr (D4 decided: primary store is Dolibarr `DOL_DATA_ROOT/icms/`; this field is for optional external masters only). |
| retention_months | integer | Retention period for records produced under this document. |
| retention_basis | varchar(255) | Why: contract, law (named, no legal advice), business need. |
| disposal_method | varchar(64) | Delete, archive, return to client... |
| requires_ack | smallint | 1 if each relevant user must acknowledge the current version. |
| audience | varchar(255) | Users or groups who must read it; uses Dolibarr user groups (`fk_usergroup`) when set. |
| current_version_id | integer | Points to the approved version in force. |
| date_last_review, review_interval_months (default 12), date_next_review | | |
| status | integer | 0 draft (no approved version yet), 1 in force, 9 withdrawn. |

`llx_icms_docversion` (element `icms_docversion`, versioned per section 5.4).

| Column | Type | Notes |
|---|---|---|
| fk_doc | integer, required | |
| version_label | varchar(16), required | For example `1.0`, `1.1`. Must be unique per document. |
| change_summary | text, required from version 2 | |
| fk_ecm_file | integer | The file in `llx_ecm_files`; sealed with SHA-256 at approval (section 5.7). |
| external_uri | varchar(512) | Alternative to an uploaded file. |
| sha256 | char(64) | Copied from the seal for display. |
| date_effective | date | |
| status | integer | 0 draft, 1 in review, 2 approved (in force), 3 superseded, 9 withdrawn. |
| fk_user_approve, date_approve, approval_comment | | |

`llx_icms_ack` (element `icms_ack`): acknowledgement of a document version by a user.

| Column | Type | Notes |
|---|---|---|
| fk_docversion | integer, required | |
| fk_user | integer, required | |
| date_ack | datetime, required | |
| method | varchar(16) | `ui` (user clicked "I have read and understood") or `recorded` (entered by the ICMS manager, with a comment). |

**Workflow.** Draft version, then In review (notifies the approver), then Approved (frozen, file sealed, previous version Superseded, register `current_version_id` updated, acknowledgement requests created for the audience), then Superseded when a newer one is approved. A document can be withdrawn with a reason.

**Links.** Version to ECM file; document to the requirements it addresses (manual evidence links); document to processes; acknowledgement to users. Records of other objects can reference the document that governs them.

**Permissions.** Family `docs`: read, write, delete, approve. Every internal user with `docs->read` can acknowledge documents addressed to them.

**Acceptance criteria.**

- DI1. Approving a version seals its file, freezes the version, supersedes the previous one and writes the trail; downloading the version afterwards returns a file whose SHA-256 matches the seal.
- DI2. A document cannot have two versions in status Approved at the same time.
- DI3. A user in the audience sees a "to acknowledge" list on the ICMS home page; acknowledging writes one `icms_ack` row and one trail row.
- DI4. The register list shows, for each document, the version in force, the approval date and approver, the next review date (red if overdue) and the acknowledgement rate.
- DI5. The register can be printed as PDF and exported as CSV.
- DI6. A document of external origin can be registered with an external URI and a review date, without an uploaded file.

### 6.3 Assets and the processes they support [CERT]

**Purpose.** Inventory of information and other associated assets, so that risks can be assessed on them.

**Clauses evidenced.** ISO/IEC 27001 Annex A 5.9 (inventory of information and other associated assets), 5.10 (acceptable use), 5.11 (return of assets), 5.12 (classification); ISO/IEC 42001 Annex A A.4.2 to A.4.6 (documentation of resources for AI systems: data, tools, computing, people), when the asset is linked to an AI system.

**Table `llx_icms_asset`** (element `icms_asset`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| label | varchar(255), required | For example "Production database server for client portals". |
| asset_type | varchar(32), required | Information, software, hardware, service (cloud or hosting), people, site, other. |
| fk_user_owner | integer, required | |
| classification | varchar(32) | From the classification dictionary. |
| confidentiality, integrity, availability | smallint | Value 1 to N on the configured scale. |
| contains_personal_data | smallint | |
| location | varchar(255) | |
| fk_soc_supplier | integer | Dolibarr third party that provides it (hosting company, cloud provider). |
| fk_soc_client | integer | Client concerned, for client-specific portals. |
| fk_product | integer | Optional link to a Dolibarr product or service (for example the hosting offer). |
| fk_process | integer | Main supporting process. |
| date_last_review, review_interval_months, date_next_review | | |
| status | integer | 1 in use, 2 being disposed of, 9 disposed or returned (with date and method, linked to Annex A 7.14 and 8.10 evidence). |

**Acceptance criteria.** AS1: assets can be imported from CSV (Dolibarr's standard import if the coding agent declares an import profile in the descriptor, otherwise a module import page). AS2: disposing of an asset requires a disposal date and method. AS3: the asset card lists its risks.

### 6.4 Risk register [CERT]

**Purpose.** Identify, analyse and evaluate risks (and, for ISO 9001, opportunities), each with an owner, using a documented method; record the treatment decision, the residual risk and its acceptance by a named person with a date.

**Clauses evidenced.** 6.1.1 (actions to address risks and opportunities); ISO/IEC 27001 6.1.2 (information security risk assessment: criteria for acceptance and for performing assessments, consistent and comparable results, risk owners, analysis of consequences and likelihood, evaluation against criteria) and 8.2 (perform risk assessments at planned intervals or when significant changes occur, and retain the results); ISO 9001:2026 6.1.1 to 6.1.3 (determining risks and opportunities, and actions on each, which the 2026 edition separates according to the public summaries); ISO/IEC 42001 6.1.2 and 8.2 (AI risk assessment). Sources: groundwork file 03, ISO's 9001:2026 summary and the transition guide.

**Method (setup, versioned).** The risk method is documented information in itself. Decision D7 (9 November 2026) is that the scale is a configuration setting, not a decision that has to be taken before the module is built. The seed ships a 5×5 example (likelihood 1 to 5, impact 1 to 5) and a configurable acceptance threshold. Setup holds:

- A likelihood scale and an impact scale (default 1 to 5 each, with a label and a description per level), stored in dictionary tables `llx_c_icms_likelihood` and `llx_c_icms_impact`.
- A scoring formula (default likelihood × impact) and level bands (default: 1 to 4 low, 5 to 9 medium, 10 to 16 high, 20 to 25 critical), stored in `llx_c_icms_risklevel`.
- A risk acceptance threshold (default: low is acceptable without further treatment; anything above requires treatment or explicit acceptance by the risk owner).
- A method version label and a link to the methodology document in the documented information register.

Every risk stores the method version used, so that results stay comparable (6.1.2 b in 27001, paraphrase) and an old assessment can be re-read with the scales in force at the time.

**Table `llx_icms_risk`** (element `icms_risk`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| ref | varchar(128) | `RSK-2027-0001`. |
| label | varchar(255), required | Short risk statement. |
| kind | varchar(16), required | `risk` or `opportunity`. |
| domain | varchar(32) | Information security, quality, AI, privacy, business continuity, other. Combined with the scope tags. |
| threat | text | Threat or risk source (for AI, see ISO/IEC 42001 Annex C, which lists potential risk sources; not seeded because it is ISO text). |
| vulnerability | text | |
| consequence | text | What happens if it materialises. |
| fk_user_owner | integer, required | Risk owner (clause 6.1.2 c in 27001, paraphrase). |
| method_version | varchar(32), required | Copied from setup at creation. |
| inherent_likelihood, inherent_impact, inherent_score, inherent_level | smallint, smallint, integer, varchar(16) | Before treatment. Score and level are computed. |
| treatment_option | varchar(16) | `modify` (reduce with controls), `retain` (accept), `avoid`, `share` (transfer, for example insurance or contract); for opportunities: `pursue`, `ignore`. |
| treatment_rationale | text | |
| residual_likelihood, residual_impact, residual_score, residual_level | | After planned treatment. |
| acceptance_status | smallint | 0 not decided, 1 accepted, 2 not accepted (more treatment needed). |
| fk_user_accept | integer | The named person who accepts the residual risk. Must be the risk owner unless setup allows a delegate. |
| date_accept | datetime | |
| accept_comment | text | |
| date_identified, date_last_review, review_interval_months (default 12), date_next_review | | |
| status | integer | 0 identified (draft), 1 assessed, 2 treatment planned, 3 treated (residual accepted), 4 monitored, 9 closed (no longer applicable, with reason). |

`llx_icms_risk_asset` (`fk_risk`, `fk_asset`) and `llx_icms_risk_control` (`fk_risk`, `fk_requirement` (an Annex A control), `role` = `existing` or `planned`) link risks to assets and to controls. The control links feed the SoA (section 6.6): a control linked to a risk is proposed as applicable with "selected to treat risk RSK-..." as justification.

**Workflow and rules.**

- Identified (0) to Assessed (1) requires inherent likelihood, impact and an owner.
- Assessed to Treatment planned (2) requires a treatment option and, unless the option is `retain`, at least one control link or one action in a risk treatment plan.
- Treatment planned to Treated (3) requires residual values and an acceptance decision by the named person. The person clicks "Accept residual risk", which records `fk_user_accept`, `date_accept`, the comment and a trail row with event `ICMS_RISK_ACCEPT`. Only the risk owner (or a delegate if `ICMS_RISK_ACCEPT_DELEGATE` is 1) can do this. A residual level above the acceptance threshold shows a warning that must be confirmed.
- After acceptance, the risk fields are frozen. A review (button "Review risk") either confirms the assessment (updates `date_last_review`, writes the trail) or reopens it to Assessed with a reason.
- Closing requires a reason.

**Heat map.** The dashboard and the risk list show a likelihood × impact grid with counts, for inherent and residual values, filterable by standard tag, domain and owner. Clicking a cell opens the list of risks in it. It is rendered server-side as an HTML table with CSS colours (no external chart library). [CERT for the register, NICE for the heat map]

**Permissions.** Family `risk`: read, write, delete, approve (the approve right is needed to accept a residual risk or approve a risk treatment plan).

**Acceptance criteria.**

- RK1. A risk cannot reach status Treated without a residual score and an acceptance by a named user; the acceptance date and user appear on the card, in the register PDF and in the trail.
- RK2. Changing a scale in setup creates a new method version and does not change the scores of existing risks.
- RK3. The register exports as CSV and PDF with: reference, label, kind, owner, assets, inherent and residual scores and levels, treatment option, linked controls, acceptance (who, when), next review date.
- RK4. A user without the `risk->approve` right does not see the accept button; a call through the API to accept is refused with HTTP 403.
- RK5. The heat map counts equal the counts of the filtered list.
- RK6. Risks of kind `opportunity` appear separately in the ISO 9001 views and are excluded from the ISO/IEC 27001 risk treatment plan by default.

### 6.5 Risk treatment plan [CERT]

**Purpose.** A plan that groups the treatment actions for risks, with owners and dates, approved by the risk owners, whose implementation results are retained.

**Clauses evidenced.** ISO/IEC 27001 6.1.3 (formulate a treatment plan; obtain the risk owners' approval of the plan and their acceptance of the residual risks, paraphrase) and 8.3 (implement the plan and retain the results); ISO/IEC 42001 6.1.3 and 8.3.

**Tables.**

`llx_icms_rtp` (element `icms_rtp`, versioned): plan header.

| Column | Type | Notes |
|---|---|---|
| version | integer | |
| label | varchar(255) | For example "ISMS risk treatment plan 2027". |
| period_start, period_end | date | |
| summary | text | |
| status | integer | 0 draft, 1 in review, 2 approved, 3 superseded, 9 withdrawn. |
| fk_user_approve, date_approve, approval_comment | | The approval is by the risk owners. For a plan with several owners, `llx_icms_rtp_approval` (`fk_rtp`, `fk_user`, `date_approve`, `comment`) holds one row per owner; the plan becomes Approved when all owners of included risks have approved. |

Plan lines are the actions (section 6.11) of type `risk_treatment` linked to the plan (`fk_rtp`) and to a risk (`fk_risk`), optionally to a control (`fk_requirement`).

**Acceptance criteria.** TP1: the plan card lists every risk in status Treatment planned or later, with their actions, owners, due dates and status. TP2: approval requires each risk owner concerned to approve; the PDF shows each approval with name and date. TP3: progress (actions done out of total) is shown, and overdue actions are red. TP4: a new version can be started from an approved plan; completed actions remain linked to the version under which they were completed.

### 6.6 Statement of Applicability, per standard [CERT]

**Purpose.** For each standard with `has_soa = 1` (ISO/IEC 27001 and ISO/IEC 42001), list every reference control with: applicable or not, the justification for including or excluding it, whether it is implemented, and links to the evidence.

**Clauses evidenced.** ISO/IEC 27001 6.1.3 c) and d) (compare the selected controls with Annex A so that no necessary control is overlooked, and produce an SoA containing the necessary controls, the justification for inclusions, whether they are implemented, and the justification for exclusions; paraphrase based on groundwork file 03, section 2.2); ISO/IEC 42001 6.1.3 (the same logic for its Annex A, according to the public summaries).

**Tables.**

`llx_icms_soa` (element `icms_soa`, versioned).

| Column | Type | Notes |
|---|---|---|
| fk_standard | integer, required | One SoA per standard. Several versions over time. |
| version | integer | |
| fk_scope | integer | Scope version it applies to. |
| fk_rtp | integer | Risk treatment plan it is consistent with. |
| status | integer | 0 draft, 1 in review, 2 approved, 3 superseded, 9 withdrawn. |
| fk_user_approve, date_approve, approval_comment | | |

`llx_icms_soaline` (element `icms_soaline`), one row per requirement with `soa_line = 1`, created automatically when the SoA is created (or copied from the previous version).

| Column | Type | Notes |
|---|---|---|
| fk_soa | integer, required | |
| fk_requirement | integer, required | Unique per SoA. |
| applicable | smallint | 1 yes, 0 no. Must be set before the SoA can go to In review. |
| inclusion_reasons | varchar(255) | Multi-select codes: `risk` (treats a risk, with the risk references computed from `llx_icms_risk_control`), `legal`, `contract`, `client_requirement`, `best_practice`, `other`. |
| justification | text | Required if not applicable, and required if applicable with no automatic reason. |
| implementation_status | varchar(16) | `not_started`, `planned`, `partial`, `implemented`, `not_applicable`. |
| implementation_note | text | How it is implemented, in BeezNest's words (for example "Restore test of one client portal every quarter"). |
| fk_user_owner | integer | |
| target_date | date | For planned or partial. |
| status | integer | Mirrors the SoA. |

Evidence for each line is the union of: evidence links to that requirement (section 5.2), risks that reference the control, actions that reference it, documents that reference it, and files attached to the line.

**User interface.** A single editable table of all 93 (or 38) lines, grouped by theme, with inline editing, filters (not decided yet, applicable but not implemented, without evidence) and a progress bar. A side panel shows the evidence of the selected line.

**Document models.** PDF model `pdf_icms_soa` (required) and ODT model `doc_generic_icms_soa_odt` (optional). The PDF shows, for each control: identifier, paraphrased title, applicable, reasons, justification, implementation status, owner, references to evidence (document refs and versions, risk refs). The header shows standard and edition, SoA version, approval name and date, scope version, and the audit trail anchor (section 5.1). The paraphrase notice is printed in the footer.

**Acceptance criteria.**

- SA1. Creating the ISO/IEC 27001:2022 SoA creates exactly 93 lines, in Annex A order; creating the ISO/IEC 42001:2023 SoA creates exactly 38 lines.
- SA2. The SoA cannot go to In review while any line has no applicability decision or lacks a required justification.
- SA3. A control linked to at least one risk is proposed as applicable with reason `risk`, and the list of risk references is shown.
- SA4. An approved SoA is frozen; a new version copies all lines, and the PDF of each version can be regenerated identically from the data (except the generation date).
- SA5. The SoA can be exported as CSV and PDF; both include the paraphrase notice.
- SA6. A dashboard tile shows, per standard, the counts per implementation status.

### 6.7 AI system inventory and AI system impact assessment (ISO/IEC 42001) [CERT for 42001; not needed for the 27001 MVP]

**Purpose.** Keep an inventory of AI systems that BeezNest develops, provides or uses (for example AI helper features in Chamilo that call external language models, as mentioned in groundwork file 01, section 2.2), with the role BeezNest plays, and assess their impacts on individuals, groups and society.

**Clauses evidenced.** ISO/IEC 42001 4.1 (the organisation determines its roles with respect to AI systems, according to public summaries), 6.1.4 and 8.4 (AI system impact assessment and retaining its results), A.4.2 to A.4.6 (resources), A.5.2 to A.5.5 (impact assessment process, documentation, impacts on individuals or groups, societal impacts), A.6.1.2 to A.6.2.8 (life cycle), A.7.2 to A.7.6 (data), A.8.2 to A.8.5 (information for interested parties), A.9.2 to A.9.4 (use), A.10.2 to A.10.4 (third parties and customers). Control identifiers come from public lists (section 0.3).

**Tables.**

`llx_icms_aisystem` (element `icms_aisystem`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| label | varchar(255), required | For example "Chamilo AI helper: exercise generation". |
| description | text | Purpose and intended use. |
| ai_roles | varchar(128) | Multi-select of BeezNest's roles for this system, from a dictionary seeded with role names commonly used with ISO/IEC 42001 (for example AI provider, AI producer, AI customer or user, AI partner). The exact list must be checked by Yannick against ISO/IEC 22989 and 42001; this matters because the certification body's audit time depends on the role (groundwork file 01, section 5). |
| lifecycle_stage | varchar(32) | Idea, design, development, verification, deployed, operating, retired. |
| fk_soc_supplier | integer | Model or platform provider (Dolibarr third party). |
| model_info | text | Models used, versions, hosting location. |
| data_inputs | text | Data processed, including whether personal data or client content is sent to a third party. |
| contains_personal_data | smallint | |
| human_oversight | text | How a person can check or override outputs. |
| logging_note | text | What is logged and where (A.6.2.8). |
| intended_use, foreseeable_misuse | text | |
| clients_concerned | text, or link table to `fk_soc` | Clients whose portals use it. |
| regulatory_note | text | BeezNest's own classification notes, for example under the EU AI Act. The field label says "Internal notes, not legal advice". |
| fk_user_owner | integer, required | |
| date_last_review, review_interval_months, date_next_review | | |
| status | integer | 0 proposed, 1 active, 2 suspended, 9 retired. |

`llx_icms_aiia` (element `icms_aiia`, versioned): AI system impact assessment.

| Column | Type | Notes |
|---|---|---|
| fk_aisystem | integer, required | |
| version | integer | |
| assessment_date | date | |
| affected_parties | text | Individuals and groups who may be affected (learners, teachers, client staff). |
| impacts_individuals | text | Potential consequences for individuals or groups (for example unfair grading, wrong information, exposure of personal data). |
| impacts_society | text | Potential societal impacts, where relevant. |
| severity, likelihood | smallint | Using the risk scales. |
| mitigations | text | Measures, with links to risks and actions. |
| conclusion | text | |
| status | integer | 0 draft, 1 in review, 2 approved, 3 superseded. |
| fk_user_approve, date_approve, approval_comment | | |

**Links.** AI system to assets, risks (domain AI), suppliers, incidents, legal requirements, the 42001 SoA lines, and to documents (technical documentation, user information).

**Acceptance criteria.** AI1: the AI menus appear only when a standard with `has_ai_features = 1` is active or planned. AI2: an AI system in status Active without an approved impact assessment is flagged on the dashboard. AI3: the impact assessment PDF can be generated. AI4: an AI system can be linked to one or more client third parties, and the client card shows the AI systems used on its portals.

### 6.8 Objectives and measurements [CERT]

**Purpose.** Record objectives at relevant functions and levels, with what will be done, resources, who is responsible, when it will be completed, how results are evaluated, and their monitoring; and record measurement results.

**Clauses evidenced.** 6.2 (objectives and planning to achieve them; ISO/IEC 27001:2022 adds explicit monitoring and availability as documented information, groundwork file 03, section 2.2); 9.1 (monitoring, measurement, analysis and evaluation, including what is monitored, methods, when, and who analyses, with results retained as evidence); ISO 9001:2026 9.1.2 (customer satisfaction) and 9.1.3 (analysis and evaluation).

**Tables.**

`llx_icms_objective` (element `icms_objective`).

| Column | Type | Notes |
|---|---|---|
| label | varchar(255), required | For example "Restore any client portal within 8 hours". |
| fk_policy_doc | integer | Policy it is consistent with. |
| what_will_be_done | text | |
| resources | text | |
| fk_user_owner | integer, required | |
| date_target | date | |
| evaluation_method | text | |
| indicator_label | varchar(255) | For example "Measured restore time in the quarterly restore test, hours". |
| unit | varchar(32) | |
| target_value, threshold_amber | double | |
| direction | varchar(8) | `up` (higher is better) or `down`. |
| frequency_months | integer | How often a measurement is expected. |
| date_next_measure | date | Computed. |
| fk_user_analyse | integer | Who analyses and evaluates the results (clause 9.1, paraphrase). |
| status | integer | 0 draft, 1 active, 2 achieved, 3 not achieved, 9 cancelled. |

`llx_icms_measurement` (element `icms_measurement`).

| Column | Type | Notes |
|---|---|---|
| fk_objective | integer, required | |
| date_measure | date, required | |
| value | double, required | |
| rag | varchar(8) | Computed: green, amber, red. |
| comment | text | |
| fk_user_creat | integer | |

Measurements are records; they cannot be edited after 7 days except by the `objective->approve` right, and any edit is logged.

**Acceptance criteria.** OB1: the objective card shows a small table and a simple line chart (server-side SVG, no external library) of its measurements. OB2: a missing measurement after `date_next_measure` appears as overdue on the dashboard and in reminders. OB3: the objectives summary is an automatic input of the management review (section 6.12).

### 6.9 Internal audit: programme, plans, checklists and findings [CERT]

**Purpose.** Plan, perform and report internal audits at planned intervals, according to a programme that takes into account the importance of the processes and the results of previous audits, with objective and impartial auditors, and retain the programme and the results.

**Clauses evidenced.** 9.2.1 (internal audits at planned intervals, against the organisation's own requirements and the standard) and 9.2.2 (audit programme including frequency, methods, responsibilities, planning requirements and reporting; criteria and scope of each audit; selection of auditors for objectivity and impartiality; reporting to relevant management; documented information as evidence; paraphrase from the HS and groundwork file 03). ISO/IEC 27001 Annex A 5.35 (independent review of information security) can be partly evidenced by an audit performed by an external, independent auditor.

**Tables.**

`llx_icms_auditprog` (element `icms_auditprog`, versioned): audit programme.

| Column | Type | Notes |
|---|---|---|
| label | varchar(255) | For example "ICMS internal audit programme 2027". |
| period_start, period_end | date, required | |
| methods | text | On site, remote, document review, interviews, sampling. |
| responsibilities | text | |
| criteria_note | text | How importance of processes and previous results were taken into account. |
| status | integer | 0 draft, 1 approved, 2 in progress, 3 completed, 9 cancelled. |
| fk_user_approve, date_approve | | |

`llx_icms_audit` (element `icms_audit`): an audit plan and its report.

| Column | Type | Notes |
|---|---|---|
| fk_auditprog | integer, required | |
| label | varchar(255), required | |
| audit_type | varchar(16) | `internal`, `external_internal` (internal audit bought from an independent auditor), `supplier`, `certification` (to record CB audits and their findings, [NICE]). |
| scope | text, required | Processes, sites, clauses. |
| criteria | text | Standards and internal documents. Requirements are also linked through checklist items. |
| date_planned_start, date_planned_end | date, required | |
| date_actual_start, date_actual_end | date | |
| fk_user_lead | integer | Lead auditor if a Dolibarr user. |
| external_auditor_name | varchar(255) | If the auditor is external; `fk_soc_auditor` links the company. |
| auditees | text, or link table to users | |
| independence_statement | text | Why the auditor is objective and impartial for this scope. Required before the audit can start. |
| independence_warning | smallint | Computed: 1 if the lead auditor is owner of any process, document, risk or action in scope. |
| summary, conclusion | text | Report content. |
| fk_user_report_to | integer | Management to whom results are reported. |
| date_report | date | |
| status | integer | 0 planned, 1 in preparation, 2 in progress, 3 reported (frozen), 4 closed (all findings handled), 9 cancelled. |

`llx_icms_auditcheck` (element `icms_auditcheck`): checklist items.

| Column | Type | Notes |
|---|---|---|
| fk_audit | integer, required | |
| fk_requirement | integer | Optional; generated from selected clauses and controls. Can also be a free question. |
| question | text | Written by the auditor; the module proposes a neutral prompt ("Show evidence for clause {ref}: {paraphrased title}"), never ISO text. |
| evidence_seen | text | Records seen, people interviewed, samples. |
| result | varchar(16) | `conform`, `nc_major`, `nc_minor`, `observation`, `ofi`, `not_audited`. |
| position | integer | |

Checklists can be generated from requirements (all clauses of an HS area, all SoA-applicable controls, a random sample of controls with a seed for reproducibility [NICE]) and saved as reusable templates (`llx_icms_checklist_tpl`, `llx_icms_checklist_tpl_item`).

`llx_icms_finding` (element `icms_finding`).

| Column | Type | Notes |
|---|---|---|
| fk_audit | integer, required | |
| fk_auditcheck | integer | |
| finding_type | varchar(16), required | `nc_major`, `nc_minor`, `observation`, `ofi`, `positive`. |
| fk_requirement | integer | |
| statement | text, required | |
| evidence | text | |
| fk_nc | integer | Created automatically for `nc_major` and `nc_minor`. |
| fk_action | integer | Optional improvement action for `ofi` or `observation`. |
| status | integer | 0 draft, 1 confirmed, 2 handled, 9 withdrawn. |

The words "major" and "minor" follow common certification practice; the standards themselves only speak of nonconformity. The labels are configurable.

**Document model.** PDF `pdf_icms_auditreport` (required), ODT `doc_generic_icms_audit_odt` (optional): audit identification, scope, criteria, auditor and independence statement, dates, auditees, checklist with results, findings, conclusion, distribution, anchor hash.

**Acceptance criteria.**

- IA1. The programme card shows a calendar table of planned audits with status colours, and shows which processes and active standards' clauses are not covered by any audit in the period (coverage check). Coverage uses the HS mapping, so auditing HS clause 9.3 once covers 9.3 of every standard mapped to it.
- IA2. An audit cannot move to In progress without scope, criteria, auditor and independence statement. If `independence_warning` is 1, the user must confirm, and the confirmation is logged.
- IA3. Recording a finding of type `nc_major` or `nc_minor` creates a linked nonconformity in status Open, with source "internal audit".
- IA4. An audit in status Reported is frozen; the report PDF can be generated and is sealed.
- IA5. An audit can be Closed only when all its findings are handled.
- IA6. Results of audits closed since the previous management review are an automatic input of the next review.

### 6.10 Nonconformities and corrective actions [CERT]

**Purpose.** React to nonconformities, evaluate the need for action to eliminate their causes, implement actions, review their effectiveness, and retain evidence of the nature of the nonconformities, the actions taken and the results.

**Clauses evidenced.** 10.2 (nonconformity and corrective action, paraphrase: react and take action to control and correct, deal with consequences; evaluate the need to eliminate causes by reviewing, determining causes and checking whether similar nonconformities exist or could occur; implement action; review effectiveness; make changes to the management system if necessary; retain documented information); 10.1 (continual improvement); ISO 9001:2026 8.7 (control of nonconforming outputs) when the source is a product or service.

**Table `llx_icms_nc`** (element `icms_nc`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| source | varchar(32), required | `internal_audit`, `certification_audit`, `incident`, `client_complaint`, `supplier`, `process_monitoring`, `management_review`, `other`. |
| fk_finding, fk_incident | integer | Origin links. |
| fk_soc | integer | Client or supplier concerned. |
| fk_requirement | integer | Requirement not fulfilled. |
| description | text, required | |
| severity | varchar(16) | `major`, `minor` or a configurable list. |
| correction | text | Immediate action to control and correct (containment). |
| date_correction | date | |
| consequences | text | How consequences were dealt with. |
| root_cause_method | varchar(32) | `five_whys`, `fishbone`, `fault_tree`, `other`. |
| root_cause | text | Required before status Action planned unless `ca_needed = 0`. |
| similar_check | text | Whether similar nonconformities exist or could occur elsewhere. |
| ca_needed | smallint | 1 if corrective action is needed; if 0, a justification is required. |
| ca_needed_justification | text | |
| effectiveness_criteria | text | How effectiveness will be checked. |
| date_effectiveness_due | date | |
| effectiveness_result | varchar(16) | `effective`, `not_effective`. |
| effectiveness_evidence | text | |
| fk_user_effectiveness | integer | Who checked, ideally not the action owner (warning if the same). |
| date_effectiveness_check | date | |
| icms_change_needed | smallint | If 1, creates or links a change (section 6.16). |
| fk_user_owner | integer, required | |
| status | integer | 0 open, 1 corrected (containment done), 2 cause analysed, 3 action planned, 4 actions done, 5 effectiveness verified (closed effective), 6 closed not effective (re-opened as a new NC linked to this one), 9 cancelled (with reason). |

Corrective actions are rows of the generic action table (section 6.11) with type `corrective` and `fk_nc` set.

**Acceptance criteria.**

- NC1. An NC cannot reach status 5 without an effectiveness result `effective`, a check date and the user who checked.
- NC2. An NC whose effectiveness is `not_effective` cannot be closed as effective; the module offers to open a follow-up NC linked to it.
- NC3. The NC list can be filtered by source, standard tag, status and age; the dashboard shows open NCs by age band (less than 30 days, 30 to 90, more than 90).
- NC4. Trends (opened and closed per quarter, by source) are an automatic management review input.
- NC5. An NC raised from a client complaint shows on the client's third party card through a hook.

### 6.11 Actions (generic) [CERT]

**Purpose.** One table for every action of the ICMS, so that the dashboard, reminders and management review see all of them in one place. This also supports the integration criteria of Global ACI-TECH-3-008 (one improvement process).

**Table `llx_icms_action`** (element `icms_action`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| action_type | varchar(32), required | `risk_treatment`, `corrective`, `improvement`, `mr_output`, `objective`, `change`, `incident_followup`, `audit_followup`, `other`. |
| label | varchar(255), required | |
| description | text | |
| fk_risk, fk_rtp, fk_nc, fk_finding, fk_mreview, fk_objective, fk_change, fk_incident | integer | Origin links; at least one must match the type. |
| fk_requirement | integer | Control or clause it implements. |
| fk_user_owner | integer, required | |
| date_due | date, required | |
| date_done | date | |
| result | text | What was done; required to mark Done. |
| fk_project_task | integer | Optional link to a Dolibarr project task, for those who plan work in Dolibarr Projects [NICE]. |
| status | integer | 0 to do, 1 in progress, 2 done, 3 verified (for actions that need verification), 9 cancelled (with reason). |

**Acceptance criteria.** AC1: "My ICMS actions" appears on the Dolibarr home page as a widget (box) for each user. AC2: marking an action Done requires a result text and writes the trail. AC3: overdue actions are included in reminders.

### 6.12 Management review [CERT]

**Purpose.** Top management reviews the management system at planned intervals; the inputs that the standards require are assembled automatically from the registers; outputs and decisions are recorded and turned into actions; minutes are produced as a PDF.

**Clauses evidenced.** 9.3.1 (review at planned intervals), 9.3.2 (inputs), 9.3.3 (results, including decisions on improvement opportunities and any need for changes, retained as evidence). Based on the HS and groundwork file 03 (section 2.2), the ISO/IEC 27001:2022 inputs are, in paraphrase: the status of actions from previous reviews; changes in external and internal issues; changes in the needs and expectations of interested parties; feedback on information security performance, including trends in nonconformities and corrective actions, monitoring and measurement results, audit results and fulfilment of objectives; feedback from interested parties; results of risk assessment and status of the risk treatment plan; and opportunities for continual improvement. ISO 9001 adds quality-specific inputs to the HS list, such as customer satisfaction, process performance and conformity of products and services, adequacy of resources, and performance of external providers (these already existed in the 2015 edition); according to the ISO 9001:2026 transition guide, the 2026 edition also asks separately for the effectiveness of actions on risks and on opportunities. ISO/IEC 42001 follows the HS list; Yannick should check his copy for any AI-specific additions. **These lists are relied on from public summaries and must be verified by Yannick against the purchased standards; that is why they are data (`mr_inputs.csv`), not code.**

**Tables.**

`llx_icms_mr_input_def` (shared catalog data, `entity = 0`, decision D3): `fk_standard`, `fk_requirement` (the clause, usually 9.3.2), `input_code`, `label` (paraphrased), `data_source` (one of the codes below), `position`. The same `input_code` used by several standards appears once in a review, with all the standards listed next to it. That is how a single review serves all standards.

Data sources implemented in code (each returns a structured snapshot for a date range and a set of standards):

| data_source | What it assembles |
|---|---|
| `prev_actions` | Actions of type `mr_output` from previous reviews, with status. |
| `issues_changes` | Context issues created, changed or closed since the previous review (from the trail). |
| `parties_changes` | Interested parties and requirements created, changed or closed since the previous review. |
| `nc_trends` | NCs opened and closed per quarter and source; open NCs; effectiveness results. |
| `monitoring_results` | Objectives with their latest measurements and RAG status; KPI snapshots. |
| `audit_results` | Audits reported or closed in the period, with findings by type. |
| `objectives_status` | Objectives achieved, on track, at risk. |
| `party_feedback` | Client complaints (NC source `client_complaint`), incidents reported by clients, and a free text field. |
| `risk_status` | Risks by level (inherent and residual), new and changed risks, acceptances, treatment plan progress. |
| `opportunities` | Risks of kind `opportunity` and actions of type `improvement`, with status. |
| `resources` | Free text plus training records and competence gaps (section 6.13). |
| `supplier_performance` | Supplier evaluations in the period, with results. |
| `incidents` | Incidents in the period by category and severity, with lessons learned. |
| `ai_systems` | AI systems by status, impact assessments due or done (only if 42001 is in scope). |
| `soa_status` | SoA implementation progress per standard. |
| `free` | Free text input defined only by the catalog. |
| `self_approvals` | Records approved by their own author during the period, with the written justification, the date and the users involved (decision D5). Top management reviews this list. |

`llx_icms_mreview` (element `icms_mreview`).

| Column | Type | Notes |
|---|---|---|
| label | varchar(255) | For example "Management review Q2 2027". |
| date_review | date, required | |
| period_start, period_end | date, required | Period covered by the inputs. Defaults to the day after the previous review up to today. |
| attendees | text, or link table to users | |
| fk_user_chair | integer | Top management. |
| standards | | Scope tags (section 5.3). |
| conclusion_suitability | text | Conclusion on the continuing suitability, adequacy and effectiveness of the system. |
| status | integer | 0 planned, 1 inputs assembled, 2 held (minutes in draft), 3 approved (frozen), 9 cancelled. |
| fk_user_approve, date_approve | | |

`llx_icms_mrinput` (element `icms_mrinput`): `fk_mreview`, `input_code`, `standards_list` (computed), `snapshot_json` (frozen data at the time of assembly), `snapshot_sha256`, `discussion` (text written during the meeting), `position`.

`llx_icms_mroutput` (element `icms_mroutput`): `fk_mreview`, `output_type` (`improvement`, `change_needed`, `resource_need`, `decision`, `other`), `description`, `fk_action` (created automatically for improvement, change needed and resource need), `fk_change` (for change needed).

**Workflow.** Planned, then "Assemble inputs" (button) creates one `icms_mrinput` per input code required by the standards in scope, each with a frozen snapshot. Re-assembling before the meeting replaces the snapshots and logs it. After the meeting, discussion and outputs are entered; approving freezes the review and seals the minutes PDF.

**Document model.** PDF `pdf_icms_mreview` (required), ODT `doc_generic_icms_mreview_odt` (optional): date, attendees, period, scope, one section per input (with the standards and clause references it satisfies, the snapshot as tables, and the discussion), outputs and decisions with action owners and due dates, conclusion, approval, anchor hash.

**Acceptance criteria.**

- MR1. With ISO/IEC 27001 active, assembling the inputs creates one input per row of `mr_inputs.csv` for that standard, each with a non-empty snapshot or an explicit "no data in period" message.
- MR2. With ISO/IEC 27001 and ISO 9001 both active, an input shared by both appears once, labelled with both clause references.
- MR3. Every output of type improvement, change needed or resource need creates an action with an owner and a due date before the review can be approved.
- MR4. The minutes PDF lists every required input; a missing input blocks approval.
- MR5. The status of outputs of this review appears in the `prev_actions` input of the next review.

### 6.13 Roles, competence, awareness and training records [CERT]

**Purpose.** Record roles, responsibilities and authorities; required competences per role; evidence of competence (education, training, experience); training and awareness sessions and their effectiveness; and policy acknowledgements (section 6.2).

**Clauses evidenced.** 5.3 (roles, responsibilities and authorities); 7.1 (resources); 7.2 (competence, with documented information as evidence of competence); 7.3 (awareness; ISO 9001:2026 adds awareness of quality culture and ethical behaviour, per ISO's summary); ISO/IEC 27001 Annex A 6.1 (screening), 6.2 (terms and conditions of employment), 6.3 (awareness, education and training), 6.5 (responsibilities after termination or change), 6.6 (confidentiality agreements); ISO/IEC 42001 A.3.2 (AI roles and responsibilities) and A.4.6 (human resources).

**Tables.**

- `llx_icms_role` (element `icms_role`): `label`, `responsibilities` (text), `authorities` (text), `fk_usergroup` (optional Dolibarr group), standards tags, status. `llx_icms_role_user` (`fk_role`, `fk_user`, `date_start`, `date_end`).
- `llx_icms_competence_req`: `fk_role`, `label`, `description`, `required_level`.
- `llx_icms_competence_ev` (element `icms_competence`): `fk_user` or `external_person` (for contractors), `fk_competence_req`, `evidence_type` (degree, certificate, training, experience, assessment), `description`, `date_obtained`, `date_expiry`, files, status.
- `llx_icms_training` (element `icms_training`): `label`, `training_type` (awareness, technical, onboarding, external course), `date_training`, `duration_hours`, `provider` or `fk_soc`, `content_summary`, `effectiveness_method`, `effectiveness_result`, `date_effectiveness`, status (0 planned, 1 done, 2 effectiveness evaluated, 9 cancelled). `llx_icms_training_user` (`fk_training`, `fk_user` or `external_person`, `attended`, `score`).
- `llx_icms_hr_check` [NICE in MVP, CERT if Annex A 6.1, 6.2 and 6.6 are applicable]: `fk_user` or `external_person`, `check_type` (screening, confidentiality agreement signed, terms of employment including security, offboarding done), `date_check`, `result`, `date_retention_end` (when the record should be reviewed for deletion), file. Note: screening must respect Belgian employment and data protection law; the module only records that the check was done, not its content.

If Dolibarr's HRM module is enabled, the coding agent may offer an optional link from a competence requirement to an HRM skill, but the ICMS tables must work without it.

**Acceptance criteria.** CP1: the competence matrix page shows, per user, each required competence of their roles with evidence status (present, missing, expiring within 60 days). CP2: training records can be attached to several users and include the effectiveness evaluation. CP3: a user's acknowledgement status for all documents requiring acknowledgement appears on the same page.

### 6.14 Supplier evaluation [CERT]

**Purpose.** Evaluate and monitor external providers of processes, products and services relevant to the ICMS (hosting, cloud, email, development contractors, AI model providers), linked to Dolibarr third parties.

**Clauses evidenced.** 8.1 (externally provided processes, products or services relevant to the management system are controlled; groundwork file 03, section 2.2); ISO 9001:2026 8.4.1 to 8.4.3; ISO/IEC 27001 Annex A 5.19 (supplier relationships), 5.20 (security in supplier agreements), 5.21 (ICT supply chain), 5.22 (monitoring, review and change management of supplier services), 5.23 (use of cloud services: what security the provider promises, what remains BeezNest's responsibility, how to leave, per groundwork file 03, section 4.2); ISO/IEC 42001 A.10.2 (allocating responsibilities) and A.10.3 (suppliers).

**Table `llx_icms_supplier`** (element `icms_supplier`, extrafields enabled). One row per evaluation of a supplier for a given service.

| Column | Type | Notes |
|---|---|---|
| fk_soc | integer, required | Dolibarr third party, must be flagged as supplier (`fournisseur = 1`) or the module offers to set it. |
| service_description | text, required | |
| criticality | varchar(16) | Low, medium, high, critical. |
| data_access | varchar(32) | None, metadata, client data, personal data, full infrastructure. |
| is_cloud_service | smallint | Shows the cloud-specific fields below. |
| shared_responsibility | text | What the provider is responsible for and what BeezNest is. |
| exit_plan | text | How BeezNest would leave and retrieve data. |
| certifications | text | Certificates held, with issuer and expiry; `date_cert_expiry` is a separate date for reminders. |
| date_cert_expiry | date | |
| contract_ref | varchar(255) | Or `fk_contrat` to a Dolibarr contract if the Contracts module is used. |
| dpa_signed | smallint | Data processing agreement signed (records a fact; no legal advice). |
| criteria_scores | text (JSON) | Scores against configurable criteria (dictionary `llx_c_icms_supplier_criteria`). |
| total_score | double | Computed. |
| result | varchar(16) | `approved`, `approved_conditions`, `not_approved`. |
| conditions | text | |
| date_evaluation | date, required | |
| fk_user_evaluator | integer | |
| date_last_review, review_interval_months (default 12), date_next_review | | |
| status | integer | 0 draft, 1 approved (frozen), 2 superseded by a newer evaluation, 9 withdrawn. |

**Dolibarr integration.** A tab "ICMS evaluation" on the third party card (declared in `$this->tabs` with `thirdparty:+icmssupplier:...`) shows the current and past evaluations, the linked assets, risks, AI systems and incidents.

**Acceptance criteria.** SU1: an evaluation is linked to an existing Dolibarr third party; deleting the third party in Dolibarr is prevented while evaluations exist (or the ICMS records keep a copied name; the coding agent must test Dolibarr's behaviour and choose the option that keeps the evidence readable). SU2: a certificate expiring within the lead time triggers a reminder. SU3: the supplier list shows criticality, last result, next review and whether a cloud exit plan is recorded.

### 6.15 Incidents [CERT]

**Purpose.** Record information security events and incidents, suspected personal data breaches, AI incidents and quality incidents; assess and decide on events; respond; learn; and collect evidence.

**Clauses evidenced.** ISO/IEC 27001 Annex A 5.24 (incident management planning), 5.25 (assessment and decision on events), 5.26 (response), 5.27 (learning from incidents), 5.28 (collection of evidence), 6.8 (event reporting); ISO/IEC 42001 A.8.4 (communication of incidents); 10.2 when an incident reveals a nonconformity.

**Table `llx_icms_incident`** (element `icms_incident`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| title | varchar(255), required | |
| category | varchar(32), required | `security_event`, `security_incident`, `personal_data_breach_suspected`, `ai_incident`, `service_outage`, `quality`, `other`. |
| date_detected | datetime, required | |
| date_occurred | datetime | |
| reported_by | varchar(255) or `fk_user` | |
| description | text, required | |
| affected_assets | link table | |
| affected_clients | link table to `fk_soc` | |
| cia_impact | varchar(8) | Any of C, I, A (confidentiality, integrity, availability). |
| severity | smallint | On the impact scale. |
| decision | varchar(16) | `event_only` (no incident) or `incident`, with `decision_reason`. |
| containment, eradication, recovery | text | |
| timeline | text, or child table `llx_icms_incident_log` (`fk_incident`, `date_entry`, `fk_user`, `entry`) | The child table is preferred: entries are append-only. |
| notification_needed | smallint | Whether BeezNest decided that a notification to an authority or client is needed. The label says "Decision recorded by BeezNest; not legal advice". |
| notification_deadline | datetime | Entered by the user. |
| notifications_done | text | Who was notified, when. |
| lessons_learned | text | Required to close a `security_incident`. |
| evidence_note | text | Where evidence is kept, chain of custody. |
| fk_nc | integer | |
| fk_aisystem | integer | |
| status | integer | 0 reported, 1 assessed, 2 responding, 3 resolved, 4 closed (lessons learned recorded), 9 rejected as duplicate. |

**Acceptance criteria.** IN1: any internal user can report an incident (permission `incident->report`, granted to all by default), even without the other ICMS permissions. IN2: the timeline is append-only. IN3: closing requires lessons learned for incidents. IN4: an incident can create an NC with one click, carrying the links over. IN5: an incident can be linked to a Dolibarr ticket if the Ticket module is used [NICE].

### 6.16 Changes (planning of changes) [CERT]

**Purpose.** Plan changes to the management system in a controlled way.

**Clauses evidenced.** 6.3 (planning of changes; new in ISO/IEC 27001:2022, groundwork file 03, section 2.2). For ISO 9001:2026, the transition guide says that clause 6.3 now also asks to consider the purpose and consequences, the integrity of the system, availability of resources and information, allocation of responsibilities, how changes are communicated, and how their effectiveness is monitored and reviewed; the fields below cover these points. ISO 9001:2026 8.5.6 (control of changes in production and service provision) and ISO/IEC 27001 Annex A 8.32 (technical change management) are different topics; for them, the module offers the type `operational` with a link to an external system (for example a Git merge request), but does not try to replace BeezNest's development workflow.

**Table `llx_icms_change`** (element `icms_change`).

| Column | Type | Notes |
|---|---|---|
| change_type | varchar(16), required | `icms` (change to the management system, clause 6.3) or `operational`. |
| label | varchar(255), required | |
| purpose | text, required for `icms` | |
| consequences | text, required for `icms` | Potential consequences, including on risks. |
| integrity | text | How the integrity of the management system is kept during the change. |
| resources | text | Resources and information needed. |
| responsibilities | text, or `fk_user_owner` | |
| communication | text | |
| effectiveness_monitoring | text | |
| date_planned | date | |
| date_done | date | |
| review_result | text | Result of reviewing the change after implementation. |
| external_uri | varchar(512) | For operational changes. |
| fk_nc, fk_mreview | integer | Origins. |
| status | integer | 0 proposed, 1 approved, 2 implemented, 3 reviewed, 9 rejected. |

**Acceptance criteria.** CH1: an `icms` change cannot be approved without purpose and consequences. CH2: a change can be created from an NC or a management review output and stays linked. CH3: the change log can be exported and is part of the evidence package.

### 6.17 Legal, regulatory and contractual requirements register [CERT]

**Purpose.** Record the legal, statutory, regulatory and contractual requirements that BeezNest has identified as relevant, how it meets them, who owns them, and when they are reviewed. **This register does not give legal advice.** Each page shows the notice: "This register records requirements identified by BeezNest. It is not legal advice. Have the content checked by a qualified person where needed."

**Clauses evidenced.** 4.2 (requirements of interested parties, which can include legal and regulatory requirements and contractual obligations); ISO/IEC 27001 Annex A 5.31 (legal, statutory, regulatory and contractual requirements), 5.32 (intellectual property rights), 5.34 (privacy and protection of personal data); ISO 9001:2026 8.2.2 (statutory and regulatory requirements for products and services); ISO/IEC 42001 4.1 and A.10.4 (customers), according to public summaries.

**Table `llx_icms_legal`** (element `icms_legal`, extrafields enabled).

| Column | Type | Notes |
|---|---|---|
| label | varchar(255), required | For example "GDPR, processor obligations". |
| req_type | varchar(16), required | `law`, `regulation`, `contract`, `client_policy`, `tender`, `standard`, `licence`, `other`. |
| jurisdiction | varchar(64) | EU, Belgium, client country... |
| reference | varchar(255) | Official reference, for example "Regulation (EU) 2016/679". |
| source_uri | varchar(512) | Link to the official source (EUR-Lex, Belgian Official Journal, the contract file). |
| fk_soc | integer | Client or supplier for contractual requirements. |
| fk_contrat | integer | Optional Dolibarr contract. |
| obligations_summary | text | In BeezNest's own words. |
| how_met | text | Controls, documents and processes that address it (also via evidence links). |
| fk_user_owner | integer, required | |
| compliance_status | varchar(16) | `compliant`, `partial`, `non_compliant`, `not_assessed`. |
| date_last_evaluation | date | |
| review_interval_months (default 12), date_next_review | | |
| status | integer | 1 active, 9 no longer applicable (with reason). |

**Acceptance criteria.** LG1: the notice is shown on the list, card and PDF. LG2: a client contract requirement appears on the client's third party card. LG3: a requirement with compliance status `non_compliant` can create an NC. LG4: the register exports as CSV and PDF.

## 7. Data model

### 7.1 Common columns

Every business table (all `llx_icms_*` tables except pure link tables, the catalog maps and the audit trail) has these columns, declared in the class `$fields` array in the order and style of the ModuleBuilder template. They are written "C" in the tables of section 6.

| Column | Type | Notes |
|---|---|---|
| rowid | integer AUTO_INCREMENT PRIMARY KEY | |
| entity | integer DEFAULT 1 NOT NULL | Multi-company. Indexed. Register tables always store the current company (`$conf->entity`). Catalog tables (section 4.1) are the exception: they use `entity = 0` and are shared (decision D3). |
| ref | varchar(128) NOT NULL | From the numbering model. Unique per entity. |
| label | varchar(255) | |
| description | text | |
| fk_user_owner | integer | Owner, where relevant. |
| date_last_review | date | Where reviewable. |
| review_interval_months | integer | Where reviewable. |
| date_next_review | date | Where reviewable. Indexed. |
| fk_user_approve | integer | Where approvable. |
| date_approve | datetime | Where approvable. |
| approval_comment | text | Where approvable. |
| self_approved | smallint, default 0 | Where approvable. Set to 1 when the approver is also the author (decision D5). |
| self_approval_justification | text | Required when `self_approved` is 1. |
| note_public, note_private | text | Dolibarr notes tab. |
| date_creation | datetime NOT NULL | |
| tms | timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP | |
| fk_user_creat | integer NOT NULL | Spelled `fk_user_creat`, as in the template class (see section 2.2). |
| fk_user_modif | integer | |
| last_main_doc | varchar(255) | Last generated document. |
| model_pdf | varchar(255) | Selected document model. |
| import_key | varchar(14) | Dolibarr import convention. |
| status | integer NOT NULL | Object-specific values. Indexed. |

Each table has a `.key.sql` file with: a unique index on (`ref`, `entity`), indexes on `entity`, `status`, `fk_user_owner`, `date_next_review` and every `fk_` column, and foreign keys to other `llx_icms_` tables where the relation is mandatory. Foreign keys to core Dolibarr tables (`llx_user`, `llx_societe`) are not declared as SQL constraints, following common Dolibarr practice, but are checked in code.

### 7.2 Table list

| Table | Element | Section | Extrafields | Phase |
|---|---|---|---|---|
| llx_icms_standard | icms_standard | 4.1 | no | 1 (shared catalog, entity 0) |
| llx_icms_requirement | icms_requirement | 4.1 | yes | 1 (shared catalog, entity 0) |
| llx_icms_requirement_map | (link) | 4.1 | no | 1 (shared catalog, entity 0) |
| llx_icms_objtype_requirement | (link) | 4.1 | no | 1 (shared catalog, entity 0) |
| llx_icms_requirement_text | (licence text) | 4.5 | no | 2 (per entity; official text and verified_by) |
| llx_icms_import | icms_import | 4.5 | no | 1 (CSV or JSON job log); 2 (STS and PDF) |
| llx_icms_audittrail, llx_icms_audittrail_head, llx_icms_audittrail_check | (log) | 5.1 | no | 1 |
| llx_icms_evidence_link | (link) | 5.2 | no | 1 |
| llx_icms_record_standard | (link) | 5.3 | no | 1 |
| llx_icms_reminder_log | (log) | 5.5 | no | 1 |
| llx_icms_kpi_snapshot | (log) | 5.5 | no | 3 |
| llx_icms_file_seal | (log) | 5.7 | no | 1 |
| llx_icms_external_ref | (link) | 5.7 | no | 1 |
| llx_icms_scope | icms_scope | 6.1 | no | 1 |
| llx_icms_issue | icms_issue | 6.1 | yes | 1 |
| llx_icms_party | icms_party | 6.1 | yes | 1 |
| llx_icms_process, llx_icms_process_link | icms_process | 6.1 | yes | 1 |
| llx_icms_doc | icms_doc | 6.2 | yes | 1 |
| llx_icms_docversion | icms_docversion | 6.2 | no | 1 |
| llx_icms_ack | icms_ack | 6.2 | no | 2 |
| llx_icms_asset | icms_asset | 6.3 | yes | 1 |
| llx_icms_risk, llx_icms_risk_asset, llx_icms_risk_control | icms_risk | 6.4 | yes | 1 |
| llx_icms_rtp, llx_icms_rtp_approval | icms_rtp | 6.5 | no | 1 |
| llx_icms_soa | icms_soa | 6.6 | no | 1 |
| llx_icms_soaline | icms_soaline | 6.6 | yes | 1 |
| llx_icms_aisystem | icms_aisystem | 6.7 | yes | 3 |
| llx_icms_aiia | icms_aiia | 6.7 | no | 3 |
| llx_icms_objective | icms_objective | 6.8 | yes | 1 |
| llx_icms_measurement | icms_measurement | 6.8 | no | 1 |
| llx_icms_auditprog | icms_auditprog | 6.9 | no | 1 |
| llx_icms_audit, llx_icms_finding | icms_audit, icms_finding | 6.9 | yes (audit) | 1 (basic), 2 (full) |
| llx_icms_auditcheck | icms_auditcheck | 6.9 | no | 2 |
| llx_icms_checklist_tpl, llx_icms_checklist_tpl_item | | 6.9 | no | 2 |
| llx_icms_nc | icms_nc | 6.10 | yes | 1 (basic), 2 (full) |
| llx_icms_action | icms_action | 6.11 | yes | 1 |
| llx_icms_mr_input_def | | 6.12 | no | 1 (shared catalog, entity 0) |
| llx_icms_mreview, llx_icms_mrinput, llx_icms_mroutput | icms_mreview, icms_mrinput, icms_mroutput | 6.12 | no | 1 (manual inputs), 2 (auto-assembly) |
| llx_icms_role, llx_icms_role_user, llx_icms_competence_req, llx_icms_competence_ev | icms_role, icms_competence | 6.13 | yes (role) | 2 |
| llx_icms_training, llx_icms_training_user | icms_training | 6.13 | yes | 2 |
| llx_icms_hr_check | icms_hrcheck | 6.13 | no | 2 |
| llx_icms_supplier | icms_supplier | 6.14 | yes | 2 |
| llx_icms_incident, llx_icms_incident_log, llx_icms_incident_asset, llx_icms_incident_soc | icms_incident | 6.15 | yes | 2 |
| llx_icms_change | icms_change | 6.16 | yes | 2 |
| llx_icms_legal | icms_legal | 6.17 | yes | 1 |
| llx_icms_export | icms_export | 8.3 | no | 2 (CSV-only export in 1) |
| llx_icms_auditor_access | (log) | 9.3 | no | 2 (temporary external auditor accounts) |
| llx_icms_aichat, llx_icms_aisuggestion | (log) | 8.6 | no | 4 [NICE] |

Dictionary tables (managed through `$this->dictionaries` in the descriptor, so that users can edit them in Dolibarr's dictionary setup): `llx_c_icms_likelihood`, `llx_c_icms_impact`, `llx_c_icms_risklevel`, `llx_c_icms_classification`, `llx_c_icms_issue_category`, `llx_c_icms_party_category`, `llx_c_icms_doc_type`, `llx_c_icms_asset_type`, `llx_c_icms_ai_role`, `llx_c_icms_supplier_criteria`, `llx_c_icms_incident_category`, `llx_c_icms_nc_source`. Each has `rowid`, `entity`, `code`, `label`, `position`, `active`, plus `value` (numeric, for scales) or `description`.

Each table with extrafields has a companion `llx_icms_<object>_extrafields` table (`rowid`, `tms`, `fk_object`, `import_key`), as in the template.

### 7.3 Object-to-object links

Mandatory and frequent relationships are explicit `fk_` columns (for example `fk_risk` on an action). Optional, many-to-many relationships between ICMS objects and with Dolibarr objects (for example issue to risk, risk to incident, document to process) use Dolibarr's `llx_element_element` through `add_object_linked()`, so they appear in Dolibarr's standard "Linked objects" block on every card. The `relationtype` column carries a code such as `icms_mitigates`, `icms_evidences`, `icms_caused_by`. Every link change is written to the audit trail.

### 7.4 ER diagram (main entities)

```mermaid
erDiagram
    ICMS_STANDARD ||--o{ ICMS_REQUIREMENT : contains
    ICMS_REQUIREMENT ||--o{ ICMS_REQUIREMENT : "parent of"
    ICMS_REQUIREMENT ||--o{ ICMS_REQUIREMENT_MAP : "maps from"
    ICMS_REQUIREMENT ||--o{ ICMS_REQUIREMENT_MAP : "maps to"
    ICMS_REQUIREMENT ||--o{ ICMS_EVIDENCE_LINK : "evidenced by"
    ICMS_STANDARD ||--o{ ICMS_RECORD_STANDARD : "tags"
    ICMS_STANDARD ||--o{ ICMS_SOA : "has"
    ICMS_SOA ||--|{ ICMS_SOALINE : contains
    ICMS_REQUIREMENT ||--o{ ICMS_SOALINE : "is line of"
    ICMS_SCOPE }o--o{ ICMS_STANDARD : "tagged"
    ICMS_PARTY }o--o| LLX_SOCIETE : "may be"
    ICMS_DOC ||--|{ ICMS_DOCVERSION : versions
    ICMS_DOCVERSION }o--o| LLX_ECM_FILES : "file"
    ICMS_DOCVERSION ||--o{ ICMS_ACK : "acknowledged by"
    ICMS_ASSET }o--o| LLX_SOCIETE : "supplied by"
    ICMS_RISK }o--o{ ICMS_ASSET : "concerns"
    ICMS_RISK }o--o{ ICMS_REQUIREMENT : "treated by control"
    ICMS_RTP ||--o{ ICMS_ACTION : "plan lines"
    ICMS_RISK ||--o{ ICMS_ACTION : "treatment"
    ICMS_AISYSTEM ||--o{ ICMS_AIIA : "assessed by"
    ICMS_AISYSTEM }o--o| LLX_SOCIETE : "provider"
    ICMS_OBJECTIVE ||--o{ ICMS_MEASUREMENT : "measured by"
    ICMS_AUDITPROG ||--o{ ICMS_AUDIT : schedules
    ICMS_AUDIT ||--o{ ICMS_AUDITCHECK : checklist
    ICMS_AUDIT ||--o{ ICMS_FINDING : produces
    ICMS_FINDING |o--o| ICMS_NC : raises
    ICMS_INCIDENT |o--o{ ICMS_NC : raises
    ICMS_NC ||--o{ ICMS_ACTION : "corrective"
    ICMS_MREVIEW ||--|{ ICMS_MRINPUT : inputs
    ICMS_MREVIEW ||--o{ ICMS_MROUTPUT : outputs
    ICMS_MROUTPUT |o--o| ICMS_ACTION : creates
    ICMS_MROUTPUT |o--o| ICMS_CHANGE : creates
    ICMS_ROLE ||--o{ ICMS_COMPETENCE_REQ : requires
    ICMS_COMPETENCE_REQ ||--o{ ICMS_COMPETENCE_EV : "evidenced by"
    ICMS_TRAINING ||--o{ ICMS_TRAINING_USER : attendees
    ICMS_SUPPLIER }o--|| LLX_SOCIETE : evaluates
    ICMS_LEGAL }o--o| LLX_SOCIETE : "contract with"
    ICMS_AUDITTRAIL }o--|| LLX_USER : "by"
```

The diagram omits the common columns, the dictionaries, the extrafields tables and the generic `llx_element_element` links.

## 8. Outputs

### 8.1 Dashboards and widgets

The ICMS home page (`icmsindex.php`, top menu "Compliance") shows tiles that can be filtered by standard. Each tile links to the filtered list behind it.

| Tile | Content | Tag |
|---|---|---|
| Open nonconformities | Count by age band and severity; oldest open NC. | [CERT] (shows control of 10.2) |
| Overdue reviews | Documents, risks, suppliers, legal requirements, issues, parties, AI systems past `date_next_review`. | [CERT] |
| Overdue actions | By type and owner. | [CERT] |
| Risk heat map | Inherent and residual, likelihood × impact (section 6.4). | [NICE] |
| Risks awaiting acceptance | Risks in Treatment planned without acceptance. | [CERT] |
| SoA progress | Per standard, counts per implementation status; lines without justification; lines without evidence. | [CERT] |
| Audit programme status | Planned, in progress, reported, closed for the current programme; coverage gaps. | [CERT] |
| Objectives | RAG status of each active objective; missing measurements. | [CERT] |
| Next management review | Date, inputs assembled or not, open outputs of the previous review. | [CERT] |
| Documents to acknowledge | For the current user. | [CERT] |
| Catalog verification | Number of seed requirements not yet verified against a licensed copy. | [NICE] |
| Audit trail health | Result and date of the last chain verification. | [CERT] |
| Readiness checklist | For a chosen standard: whether each item that a Stage 1 audit usually reviews exists and is approved (scope, policy, risk method, risk assessment, treatment plan, SoA, objectives, audit programme, management review planned). Based on groundwork file 02, section 2, where Stage 1 is described as mainly a check of documentation, scope and readiness (ISO/IEC 17021-1 clause 9.3.1.2, paraphrase). | [NICE] |

Dolibarr home-page widgets (boxes, declared in `$this->boxes`): "My ICMS actions", "ICMS overdue items", "Open nonconformities". [NICE]

Figures are computed with aggregate SQL queries (no query inside a loop, per the template's `AGENTS.md`), filtered by `entity IN (getEntity(...))`.

### 8.2 Document models (PDF and ODT)

| Document | PDF model | ODT model | Tag | Phase |
|---|---|---|---|---|
| Statement of Applicability | `pdf_icms_soa` | `doc_generic_icms_soa_odt` | [CERT] | PDF in 1, ODT in 3 |
| Risk register and treatment plan | `pdf_icms_riskregister` | `doc_generic_icms_rtp_odt` | [CERT] | PDF in 1 |
| Documented information register | `pdf_icms_docregister` | | [CERT] | 1 |
| Internal audit report | `pdf_icms_auditreport` | `doc_generic_icms_audit_odt` | [CERT] | PDF in 2 (in phase 1 the report may be an uploaded file) |
| Management review minutes | `pdf_icms_mreview` | `doc_generic_icms_mreview_odt` | [CERT] | PDF in 2 (in phase 1 the minutes may be an uploaded file) |
| AI system impact assessment | `pdf_icms_aiia` | | [CERT for 42001] | 3 |
| Legal and contractual register | `pdf_icms_legal` | | [NICE] (the CSV is enough) | 2 |

All PDF models use Dolibarr's PDF library and the company header defined in Dolibarr (name, address, logo), a footer with page number, the document reference and version, the approval status, the generation date and user, the audit trail anchor (`seq` and the first 16 characters of `row_hash`), and the paraphrase notice where catalog titles are printed.

ODT templates are stored in `DOL_DATA_ROOT/doctemplates/icms/` (or `DOL_DATA_ROOT/<entity>/doctemplates/icms/` for entities above 1, as in the template descriptor), with default templates shipped in the module and copied at activation. Substitution keys follow Dolibarr's ODT conventions (`{object_ref}`, `{object_label}` and so on) plus repeating segments for lines (SoA lines, checklist items, review inputs).

Generated documents are stored in the object's document directory, indexed in `llx_ecm_files` with `gen_or_uploaded = 'generated'`, and sealed (section 5.7) when the object is approved.

### 8.3 Evidence export package [CERT]

**Purpose.** Hand an auditor (or keep in an archive) a self-contained, verifiable set of evidence for one standard and one date range. Decision D11 (24 November 2026) is that ICMS will offer both this exportable package and a temporary read-only external-auditor account (section 9.3). Which of the two is used is chosen at each audit. Most audits can be done with screen-sharing plus a package; the account is there when an auditor wants to look around in the system itself.

**Request.** From the ICMS menu "Evidence package": choose a standard (or "all active standards"), a date range, and options (include attached files yes or no; include private notes yes or no, default no; include personal data of training and HR records yes or no, default "names only"; include the full audit trail for the range yes or no, default yes; include AI assistant chat logs yes or no, default no, see section 8.6). Official licensed text is never included unless `ICMS_EXPORT_OFFICIAL_TEXT` is 1 and the licence allows it. Permission `export->create`.

**Table `llx_icms_export`** (element `icms_export`): `ref`, `fk_standard` (null for all), `date_from`, `date_to`, `options_json`, `status` (0 queued, 1 building, 2 ready, 3 failed, 9 deleted), `filepath`, `filename`, `size`, `sha256`, `anchor_seq`, `anchor_hash`, `fk_user_creat`, `date_creation`, `error_message`.

**Building.** Small packages are built immediately. If the estimated number of files exceeds `ICMS_EXPORT_SYNC_MAX_FILES` (default 200), the package is queued and built by cron job `IcmsExport::processQueue` (every 5 minutes). The zip file is built with `dol_compress_dir()` from a temporary directory under the module's `temp` directory, which is deleted afterwards with `dol_delete_dir_recursive()`.

**Selection rules.**

- Records tagged with the chosen standard, or untagged (shared).
- Registers (context, parties, processes, documents, assets, risks, suppliers, legal, AI systems, roles) are exported in their state at generation time, plus a list of their changes within the date range taken from the audit trail.
- Records with a date (measurements, trainings, audits, findings, NCs, actions, incidents, changes, management reviews, acknowledgements) are included if their main date falls in the range, or if they were open at any time during the range.
- Documents: every version that was in force at any time during the range.
- The SoA: every version approved during the range, plus the version in force at the start of the range.

**Structure of the zip.**

```text
EXP-2027-0003_ISO27001-2022_2027-01-01_2027-06-30.zip
├── README.txt                  what this is, who generated it and when, paraphrase notice, how to verify
├── manifest.json               every file with SHA-256 and size; generation metadata; audit trail anchor
├── SHA256SUMS.txt              same hashes, in the format read by `sha256sum -c`
├── 01_scope_context/           scope_v<n>.pdf, issues.csv, parties.csv, processes.csv
├── 02_documented_information/  register.pdf, register.csv, files/<DOC-ref>_v<version>.<ext>
├── 03_risk/                    method.csv, assets.csv, risks.csv, risk_register.pdf, rtp_v<n>.pdf, actions_risk.csv
├── 04_soa/                     soa_v<n>.pdf, soa_v<n>.csv
├── 05_objectives/              objectives.csv, measurements.csv
├── 06_people/                  roles.csv, competence.csv, trainings.csv, acknowledgements.csv
├── 07_suppliers/               suppliers.csv
├── 08_legal/                   legal_register.csv
├── 09_operations/              incidents.csv, changes.csv
├── 10_internal_audit/          programme_v<n>.pdf, AUD-*.pdf, findings.csv
├── 11_improvement/             nonconformities.csv, actions.csv
├── 12_management_review/       MR-*.pdf
├── 13_ai/                      ai_systems.csv, AIA-*.pdf  (only for ISO/IEC 42001)
├── 90_evidence_index/          index.html (requirement → records and files, no JavaScript), evidence_links.csv
└── 99_audit_trail/             audittrail.csv (date range), chain_check.txt
```

CSV files are UTF-8 with a header row, comma separator, and ISO 8601 dates. `index.html` is static, uses relative links only, and works offline.

**Integrity.** The package's own SHA-256, the anchor and the requesting user are written to the audit trail (`ICMS_EXPORT_CREATE`). Each download is also logged (`ICMS_EXPORT_DOWNLOAD`). Packages can be deleted by the `export->delete` permission; the trail entry remains.

**Acceptance criteria.**

- EX1. A package for ISO/IEC 27001 and a six-month range contains every folder above that has data, and `sha256sum -c SHA256SUMS.txt` succeeds on the unzipped content.
- EX2. A record tagged only ISO 9001 is absent from an ISO/IEC 27001 package; an untagged record is present.
- EX3. With "include private notes" off, no `note_private` content appears anywhere in the package.
- EX4. `official_text_private` never appears unless `ICMS_EXPORT_OFFICIAL_TEXT` is 1.
- EX5. The anchor in `manifest.json` equals the trail row with `seq = anchor_seq`; re-verifying the chain later confirms it.
- EX6. The package for a typical BeezNest dataset (about 500 records and 300 files) builds in less than 2 minutes on the production server.

### 8.4 CSV exports and imports

Every list page offers Dolibarr's standard CSV export of the visible columns. In addition, the descriptor declares export profiles (`$this->export_*`) for the main registers, so they are available in Dolibarr's Export module [NICE], and import profiles (`$this->import_*`) for assets, risks, interested parties, issues, legal requirements and suppliers, so that existing spreadsheets can be loaded once [NICE, but valuable for the first load].

### 8.5 REST API

**Convention.** One file `class/api_icms.class.php` with class `IcmsApi extends DolibarrApi`, following the template `api_mymodule.class.php`. Dolibarr's API router maps the first path segment (`icms`) to that file. (Dolibarr 24 explicitly supports the `<Module>Api` class naming used by the template; see the comment referring to issue #37282 in https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/api/index.php.) Every method checks the relevant `$user->hasRight('icms', <family>, <perm>)` and throws `RestException(403)` otherwise, filters by entity, and cleans the output with `_cleanObjectDatas()` (removing `official_text_private` and, unless the caller has `*->write`, `note_private`). Writes go through the same object methods as the user interface, so the audit trail records them with `origin = 'api'`.

Base URL: `https://<dolibarr>/api/index.php/icms/`. Authentication: header `DOLAPIKEY`; with multi-company, `DOLAPIENTITY`. The coding agent must confirm the exact paths in the API explorer (`/api/index.php/explorer`) and record them in the module README.

**Resources.** Each resource below supports the standard set, unless stated otherwise:

- `GET /icms/<resource>` list, with `sortfield`, `sortorder`, `limit`, `page`, `sqlfilters` (Dolibarr's filter syntax) and `properties`;
- `GET /icms/<resource>/{id}`;
- `POST /icms/<resource>` create;
- `PUT /icms/<resource>/{id}` update (refused with HTTP 409 when the record is frozen);
- `DELETE /icms/<resource>/{id}` (only in draft; otherwise HTTP 409).

| Resource | Object | Extra endpoints | Phase |
|---|---|---|---|
| standards | icms_standard | `GET standards/{id}/requirements` | 1 (read only) |
| requirements | icms_requirement | `GET requirements/{id}/evidence` (records and files evidencing it, with mapped requirements); `GET requirements/{id}/mappings` | 1 (read only) |
| catalog | (service) | `POST catalog/import` (multipart CSV or JSON; `dry_run=1` by default; returns the report); `GET catalog/export?standard=` | 2 |
| scopes, issues, parties, processes | context objects | `POST scopes/{id}/approve` | 1 read, 2 write |
| documents, docversions | icms_doc, icms_docversion | `POST docversions/{id}/submit`, `POST docversions/{id}/approve`, `POST docversions/{id}/acknowledge` | 1 read, 2 write |
| assets | icms_asset | | 1 read, 2 write |
| risks | icms_risk | `POST risks/{id}/accept` (body: comment), `POST risks/{id}/review`, `GET risks/heatmap?standard=&residual=1` | 1 read, 2 write |
| rtps | icms_rtp | `POST rtps/{id}/approve` | 1 read, 2 write |
| soas, soalines | icms_soa, icms_soaline | `GET soas/{id}/lines`, `POST soas/{id}/submit`, `POST soas/{id}/approve`, `POST soas/{id}/newversion` | 1 read, 2 write |
| aisystems, aiimpacts | icms_aisystem, icms_aiia | `POST aiimpacts/{id}/approve` | 3 |
| objectives, measurements | icms_objective, icms_measurement | `POST objectives/{id}/measurements` | 1 read, 2 write |
| auditprogrammes, audits, auditchecks, findings | audit objects | `POST audits/{id}/start`, `POST audits/{id}/report`, `POST audits/{id}/close`, `POST findings/{id}/raise-nc` | 2 |
| nonconformities, actions | icms_nc, icms_action | `POST nonconformities/{id}/effectiveness` | 2 |
| mreviews | icms_mreview | `POST mreviews/{id}/assemble`, `GET mreviews/{id}/inputs`, `POST mreviews/{id}/approve` | 2 |
| roles, competences, trainings | people objects | | 2 |
| suppliers | icms_supplier | `GET suppliers?fk_soc=` | 2 |
| incidents | icms_incident | `POST incidents/{id}/log` (append timeline entry), `POST incidents/{id}/raise-nc` | 2 |
| changes | icms_change | | 2 |
| legals | icms_legal | | 1 read, 2 write |
| audittrail | (log) | `GET audittrail?object_type=&object_id=&date_from=&date_to=` (read only), `GET audittrail/verify` (runs or returns the last chain check) | 1 |
| exports | icms_export | `POST exports` (request a package), `GET exports/{id}` (status), `GET exports/{id}/download` | 2 |
| dashboard | (service) | `GET dashboard?standard=` (all tile figures as JSON) | 2 |

**Acceptance criteria.** API1: every endpoint appears in the explorer with its documentation. API2: every endpoint refuses a user without the right permission (HTTP 403) and never returns records of another entity. API3: a write through the API produces the same audit trail rows as the same action in the user interface, with `origin = 'api'`. API4: frozen records cannot be changed through the API (HTTP 409).

**Use by external AI agents (including MCP).** Yannick expects to develop with MCP agents. Those agents, and any other external AI tool, should act through this REST API, using a Dolibarr API key that carries only the ICMS permissions the agent is allowed to have. The in-module AI assistant in section 8.6 is a separate, optional feature for people using the ICMS screens. It is not a substitute for the API, and the API is not a substitute for it.

### 8.6 AI assistant (optional, off by default) [NICE]

**Purpose.** Internal auditors and other ICMS users can talk to an AI model about the management system and the record they have open, and can let the model propose values for form fields from that conversation. The feature is not required for ISO/IEC 27001 certification. It is delivered in phase 4. It stays off until an administrator configures a connection and a user is given the right to use it.

**Provider-agnostic connector.** The module talks to a configurable HTTP endpoint that implements the OpenAI-compatible chat completions interface (a request with a list of messages, a response with a message from the model). That shape covers many hosted providers and local servers such as Ollama or vLLM. The code should leave room for other adapters later, but phase 4 only has to ship this one. Setup is per company (per MultiCompany entity): endpoint URL, optional organisation or model name, temperature, maximum tokens, and an API key.

The API key is stored encrypted. On the Dolibarr `develop` branch, checked on 24 November 2026, the functions `dolEncrypt()` and `dolDecrypt()` exist in `htdocs/blockedlog/lib/securitycore.lib.php` (https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/blockedlog/lib/securitycore.lib.php). That file is included from `htdocs/filefunc.inc.php` and `htdocs/main.inc.php`, so the functions are available globally, even though they are no longer defined in `htdocs/core/lib/security.lib.php`. They perform reversible symmetric encryption with OpenSSL. The default algorithm is the constant `MAIN_SECURITY_REVERSIBLE_ALGO`, which that file sets to `AES-256-CTR`. A typical stored value looks like `dolcrypt:AES-256-CTR:<iv>:<ciphertext>`. When no key is passed, the functions use `$conf->file->dolcrypt_key` (from `$dolibarr_main_dolcrypt_key` in `conf.php`) if it is set, and otherwise `$conf->file->instance_unique_id` (from `$dolibarr_main_instance_unique_id`). The same key names are documented in the example configuration file (https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/conf/conf.php.example). The assistant's API key must be written with `dolEncrypt()` and read with `dolDecrypt()`, and must never be printed back in the setup page or in logs.

Only a user with the setup permission can configure the endpoint and key. A separate permission, `icms->assistant->use`, is required to open the chat and to accept suggestions. If the feature is disabled in setup, the permission does nothing.

**Context assembly.** The module sends the model only data that the current user is already allowed to read. A setup setting chooses how much is shared, at one of these levels: none (the model sees only the user's question); metadata only (object type, reference, status, dates, owners); record content (the visible field values of the current record, plus optional catalog paraphrases); or attached evidence text (extracted text of files the user can download). Licensed official standard text is never sent unless the licence permits it and an administrator has enabled that option separately. Fields marked as personal data in setup (for example training and HR records) are redacted or omitted when that option is on. The system prompt must tell the model not to invent clause wording and not to treat paraphrased seed titles as official text.

**Pre-fill of form fields.** The model is asked to return structured output: a JSON object whose keys match the current form's field schema. The user interface shows each returned value as a suggestion, visually highlighted on the form, and does not write anything until the user has reviewed the suggestions and clicked save (or has accepted them field by field). Each accepted suggestion is written to the audit trail with the model name, the provider or endpoint, the time, and the user who accepted it, and the record is flagged as containing AI-suggested content (`ai_suggested = 1`, or a per-field mark in a small table `llx_icms_aisuggestion`). Rejected suggestions are not saved on the record.

**Chat log.** A conversation can be stored against the current record in `llx_icms_aichat` (entity, object type and id, user, timestamps, messages, model name). Retention is configurable (including "do not store"). Whether chat logs are included in an evidence package is a package option, and the default is to exclude them.

**Security and governance.** Using the assistant introduces risks that must be listed in the information security risk register, and later in the AI management system, with matching controls:

- Data leaving BeezNest to a third-party provider. Control: the feature is off by default; local endpoints are supported; data-sharing levels are configurable; official text and personal data are withheld unless explicitly enabled; the API key is encrypted; only permitted users can call the assistant.
- Prompt injection from uploaded evidence or from text already on a record (a file or field that tries to instruct the model). Control: evidence text is included only at the highest sharing level; the system prompt tells the model to treat record content as untrusted data; suggestions are never applied without a human review.
- Wrong suggestions. Control: nothing is saved until a user accepts it; accepted suggestions are flagged and logged; the assistant must not be used as the sole author of a policy or a Statement of Applicability.
- Cost and availability of a hosted model. Control: configurable limits, a visible log of calls (count and, where the provider returns it, token use), and the option to use a local server.

This feature is an AI system used by BeezNest, so when ISO/IEC 42001 is added it falls within the AI management system scope and should have an entry in the AI system inventory and an AI system impact assessment (section 6.7). For ISO/IEC 27001 it is a supplier or cloud service to register and control, in the area of Annex A controls 5.19 to 5.23 (information security in supplier relationships, paraphrased from public summaries of the 2022 Annex A; the official wording is not reproduced here). Sending personal data to an AI provider raises questions under the General Data Protection Regulation (Regulation (EU) 2016/679): a lawful basis and a processing agreement may be needed. That is a legal question for a lawyer, and this specification does not decide it.

**Acceptance criteria.**

- AI1. With the feature off, no user interface element calls an external endpoint, and no API key is required.
- AI2. A user without `assistant->use` cannot open the chat or accept a suggestion, including through a crafted request.
- AI3. The model is never sent a field the current user cannot read, and is never sent official standard text when that option is off.
- AI4. A suggested value appears highlighted and is not stored until the user saves or accepts it; the trail then records the model, provider, time and user.
- AI5. A default evidence package does not contain chat logs or official text.

## 9. Dolibarr integration details

All items below follow the ModuleBuilder template of the Dolibarr tree being built against (local develop / version 25; the 24.0.2 template remains a useful reference at https://github.com/Dolibarr/dolibarr/tree/24.0.2/htdocs/modulebuilder/template) and the wiki pages listed in section 2.2. When this section and the template in the develop tree disagree, the coding agent follows the develop template and notes the difference in the module README.

### 9.1 Module descriptor (`core/modules/modIcms.class.php`)

- `numero`: placeholder **500100**, clearly marked as temporary in the descriptor comment, until Yannick reserves an official number on the Dolibarr wiki (decision D2, section 16). `rights_class`: `icms`. `family`: `other` (or a custom family "Compliance" / "ICMS" via `familyinfo`). `module_position`: `'90'`. `name`: `Icms`. `description`: "Integrated Compliance Management System (ISO/IEC 27001, ISO 9001, ISO/IEC 42001) and audit management". Top menu titre: "Compliance". `editor_name`: BeezNest Belgium SRL. `version`: semantic version, starting at `0.1.0`. `picto`: an icon shipped in `img/`.
- `module_parts`: `triggers` => 1 (for the integration events of section 9.4), `models` => 1 (PDF, ODT and numbering models), `hooks` => `array('thirdpartycard', 'thirdpartylist', 'usercard', 'main')` (only those needed for section 9.5), `css` => `array('/icms/css/icms.css.php')`, `moduleforexternal` => 0.
- `dirs`: `/icms/temp` and one directory per object with documents, for example `/icms/doc`, `/icms/risk`, `/icms/soa`, `/icms/audit`, `/icms/nc`, `/icms/mreview`, `/icms/incident`, `/icms/export`.
- `config_page_url`: `array('setup.php@icms')`.
- `langfiles`: `array('icms@icms')`.
- `phpmin`: follow the ModuleBuilder template of the develop / version 25 tree (do not leave a 24-era minimum if the template has moved on). `need_dolibarr_version`: `array(25, 0)` from the start; see section 2.1 and decision D1, including the decided production path (upgrade production to stable 25, then deploy ICMS).
- `depends`: `array('modSociete', 'modAgenda', 'modCron', 'modECM')`. `conflictwith`: none. The API module is optional.
- `const`: the setup constants of section 9.7 with defaults.
- `dictionaries`: the dictionaries of section 7.2.
- `boxes`: the widgets of section 8.1.
- `cronjobs`: section 9.6.
- `rights`: section 9.3.
- `menu`: section 9.2.
- `export_*`, `import_*`: section 8.4.
- `init()`: runs the SQL files with `_load_tables('/icms/sql/')`, creates the extrafields defined in section 9.5, copies the ODT templates to the `doctemplates` directory, and loads the default catalog (section 4) by calling the importer with the files in `icms/catalog/` (idempotent; existing rows are updated, never duplicated). `remove()`: standard behaviour; tables and data are never dropped on deactivation.

### 9.2 Menus

One top menu labelled **"Compliance"** (`mainmenu = icms`, `titre` translation key that resolves to "Compliance") with these left-menu groups. Each entry has `'enabled' => "isModEnabled('icms')"` and a `'perms'` expression on the right family.

- Dashboard
- Context: Scope, Issues, Interested parties, Processes
- Documents: Register, To acknowledge (mine)
- Risk: Assets, Risk register, Treatment plans, Heat map
- Statements of Applicability (one entry per active standard with `has_soa = 1`)
- AI (only if ISO/IEC 42001 is active): AI systems, Impact assessments
- Objectives
- Audit: Programme, Audits, Findings, Checklist templates
- Improvement: Nonconformities, Actions, Changes
- Incidents (also reachable by every user through a "Report an incident" link)
- Management reviews
- People: Roles, Competence, Trainings
- Suppliers
- Legal and contractual
- Evidence packages
- Catalog: Standards, Requirements, Mappings, Import (permission `catalog->read` and `catalog->write`; the import page covers CSV, JSON, and, from phase 2, NISO STS XML and PDF)
- Audit trail (permission `trail->read`)
- Auditor access (permission `setup->write`): list and expiry of temporary external-auditor accounts (phase 2)

### 9.3 Permissions

Rights ids are built as `$this->numero . sprintf('%03d', ($o * 10) + $n)`, where `$o` is the family index and `$n` the permission index (a three-digit suffix instead of the template's two digits, because there are more than nine families). Default rights (`[4] = 1`) are granted to every new user.

| $o | Family (`$user->hasRight('icms', family, perm)`) | Permissions | Default for all users | Covers |
|---|---|---|---|---|
| 0 | catalog | read, write | read | Standards, requirements, mappings, import |
| 1 | context | read, write, delete, approve | read | Scope, issues, parties, processes |
| 2 | docs | read, write, delete, approve | read | Documents, versions, acknowledgements |
| 3 | risk | read, write, delete, approve | | Assets, risks, treatment plans, acceptance |
| 4 | soa | read, write, approve | | Statements of Applicability |
| 5 | ai | read, write, delete, approve | | AI systems, impact assessments |
| 6 | objective | read, write, approve | read | Objectives, measurements |
| 7 | audit | read, write, delete, approve | | Programme, audits, checklists, findings |
| 8 | improvement | read, write, delete, approve | read | NCs, actions, changes (approve = verify effectiveness, close) |
| 9 | incident | report, read, write, approve | report | Incidents |
| 10 | review | read, write, approve | | Management reviews |
| 11 | people | read, write, delete | | Roles, competence, trainings, HR checks |
| 12 | supplier | read, write, delete, approve | | Supplier evaluations |
| 13 | legal | read, write, delete | | Legal and contractual register |
| 14 | export | create, read, delete | | Evidence packages |
| 15 | trail | read, verify | | Audit trail viewer, chain verification |
| 16 | setup | write | | Module setup page (in addition to Dolibarr admin), including the AI assistant connection and auditor-access records |
| 17 | assistant | use | | Open the optional AI assistant and accept its suggestions (section 8.6). Off unless the feature is enabled. |

Rules applied on top of the rights:

- Owners of a record can always read it and update the fields reserved to the owner (for example an action's progress), even without the family's `write` right.
- An auditor in an audit (section 6.9) can write findings and checklist answers of that audit, even without `audit->write`.
- The separation of duties set by `ICMS_APPROVAL_SEPARATION` (section 5.4) applies to every `approve` permission.
- An "external auditor" profile is a Dolibarr user group with every ICMS `read` right, `trail->read` and `export->read` (or `export->create` only if a package must be built during the audit), and nothing else: no write, no delete, no approve, no setup, no assistant, and no rights on invoicing or other modules. The module creates this group at activation ("ICMS external auditors (read only)"). Decision D11 (24 November 2026) also requires a temporary account workflow: table `llx_icms_auditor_access` stores the Dolibarr user, the optional audit it is tied to, the start date, the expiry date, the status and the administrator who created it. A daily cron job disables the user when the expiry date has passed, and writes that to the audit trail. All ICMS access by a user in this group (record views, file downloads, package downloads) is logged in the trail. The module cannot hide the rest of the Dolibarr screen chrome completely, so the setup page shows a warning if such a user still has rights outside ICMS, and the administrator must strip those rights by hand. Accounts are created only for the duration of an audit and must be disabled afterwards even if the cron has not yet run.

### 9.4 Triggers

The audit trail is not written by triggers (section 5.1). The module does, however, call `$this->call_trigger('ICMS_<OBJECT>_<EVENT>', $user)` from its object methods, so that other modules, Dolibarr's notification module and webhooks can react. Event codes are `ICMS_<OBJECT>_CREATE`, `_MODIFY`, `_DELETE`, `_VALIDATE` (submitted), `_APPROVE`, `_CLOSE`, `_REOPEN`, plus the specific events `ICMS_RISK_ACCEPT`, `ICMS_DOCVERSION_APPROVE`, `ICMS_ACK_CREATE`, `ICMS_NC_EFFECTIVE`, `ICMS_MREVIEW_ASSEMBLE`, `ICMS_EXPORT_CREATE`, `ICMS_EXPORT_DOWNLOAD`, `ICMS_TRAIL_CHECK_FAILED`. `<OBJECT>` is the upper-case element name without the `icms_` prefix (for example `ICMS_SOA_APPROVE`).

The module's own trigger file `core/triggers/interface_99_modIcms_IcmsTriggers.class.php` (class `InterfaceIcmsTriggers extends DolibarrTriggers`, method `runTrigger`) listens to a few core events:

- `COMPANY_DELETE`: refuse or warn if the third party is used by a supplier evaluation, an interested party, an AI system or a legal requirement (the evaluation history must remain). Dolibarr's own foreign key checks may already prevent deletion; the trigger adds a clear message.
- `USER_DISABLE`: list the ICMS records owned by that user on the dashboard ("owner disabled") so they can be reassigned.
- `TICKET_CREATE` [NICE, only if the Ticket module is enabled and a ticket category is mapped in setup]: propose an incident.

Sources: https://wiki.dolibarr.org/index.php/Triggers and the template file `core/triggers/interface_50_modMyModule_MyModuleTriggers.class.php`.

### 9.5 Extrafields, tabs and hooks

- Every main ICMS object supports extrafields (column "Extrafields" in section 7.2), through `llx_icms_<object>_extrafields` tables and the standard extrafields admin pages generated by ModuleBuilder (source: https://wiki.dolibarr.org/index.php/Extrafields).
- The module creates no extrafields on core objects by default. Optional extrafields on third parties (`icms_critical_supplier`, boolean) and users (`icms_role_summary`, computed) are [NICE].
- Tabs (`$this->tabs`): `thirdparty:+icmssupplier:ICMSSupplier:icms@icms:$user->hasRight('icms','supplier','read'):/icms/supplier_tab.php?socid=__ID__` (evaluations, contracts in the legal register, AI systems provided, interested-party entries for that third party); `user:+icmsuser:ICMS:icms@icms:$user->hasRight('icms','people','read'):/icms/user_tab.php?id=__ID__` (roles, competence, trainings, acknowledgements, owned records).
- Hooks are used only where a tab is not enough, for example to show an "ICMS critical supplier" badge on the third-party card (`thirdpartycard`, method `formObjectOptions`) [NICE]. Source: https://wiki.dolibarr.org/index.php/Hooks_system.

### 9.6 Scheduled jobs (cron)

| Label | Class and method | Frequency | Tag |
|---|---|---|---|
| ICMS daily reminders | `/icms/class/icmsreminder.class.php`, `IcmsReminder::runDaily` | daily | [CERT for dates, NICE for e-mail] |
| ICMS audit trail verification | `/icms/class/icmsaudittrail.class.php`, `IcmsAuditTrail::verifyChain` | daily | [CERT] |
| ICMS evidence package queue | `/icms/class/icmsexport.class.php`, `IcmsExport::processQueue` | every 5 minutes | [CERT] |
| ICMS KPI snapshot | `/icms/class/icmskpi.class.php`, `IcmsKpi::snapshot` | monthly | [NICE] |
| ICMS auditor account expiry | `/icms/class/icmsauditoraccess.class.php`, `IcmsAuditorAccess::expireDue` | daily | [CERT] (phase 2) |

Each entry uses `'jobtype' => 'method'`, `'status' => 1` for the first three, `'test' => 'isModEnabled("icms")'`, as in the template. Each method returns 0 on success and sets `$this->output` with a summary, as Dolibarr's cron module expects. Dolibarr's cron must itself be triggered by the system crontab (see https://wiki.dolibarr.org/index.php/Module_Scheduled_jobs); the setup page shows a warning if the last run of any ICMS job is older than two days.

### 9.7 Setup page and constants

The setup page `admin/setup.php` (permission: Dolibarr admin or `setup->write`) offers:

| Constant | Default | Meaning |
|---|---|---|
| ICMS_MANAGER_USER_ID | (empty) | ICMS manager, receives escalations and the daily digest. |
| ICMS_TOP_MANAGEMENT_GROUP_ID | (empty) | Dolibarr user group representing top management (approvers of policy, scope, SoA, management review outputs). |
| ICMS_APPROVAL_SEPARATION | 1 | 0 allow self-approval silently, 1 warn and require a written justification (default, decision D5), 2 refuse. See section 5.4. |
| ICMS_RISK_ACCEPT_DELEGATE | 0 | 1 lets the risk owner accept residual risks below the acceptance threshold. |
| ICMS_RISK_ACCEPT_THRESHOLD | (from `llx_c_icms_risklevel`) | Highest risk level that can be accepted without treatment. |
| ICMS_REMINDER_LEAD_DAYS | 14 | Days before a due date when a reminder is created. |
| ICMS_ESCALATION_DAYS | 14 | Days after the due date when the manager is told. |
| ICMS_REMINDER_EMAIL | 0 | 0 agenda events only (default, decision D9), 1 also a daily e-mail digest per user. |
| ICMS_DEFAULT_REVIEW_MONTHS | 12 | Default review interval for documents, risks, suppliers, legal entries (configurable, decision D9). |
| ICMS_MEASUREMENT_EDIT_DAYS | 7 | Days during which a measurement can be edited freely. |
| ICMS_EXPORT_SYNC_MAX_FILES | 200 | Above this, evidence packages are built by cron. |
| ICMS_EXPORT_OFFICIAL_TEXT | 0 | 1 allows `official_text_private` in exports (only if the licence allows it). |
| ICMS_ALLOW_OFFICIAL_TEXT_IMPORT | 0 | 1 allows importing official text into `official_text_private`. |
| ICMS_TRAIL_HMAC | 1 | 1 adds the HMAC column to the audit trail (section 5.1; decision D10). |
| ICMS_<OBJECT>_ADDON | `mod_icms_<object>_standard` | Numbering model per object. |
| ICMS_<OBJECT>_ADDON_PDF | `icms_<object>` | Default PDF model per object. |
| ICMS_<OBJECT>_ADDON_PDF_ODT_PATH | `DOL_DATA_ROOT/doctemplates/icms` | ODT template directory. |
| ICMS_ASSISTANT_ENABLED | 0 | 1 turns on the optional AI assistant (section 8.6). |
| ICMS_ASSISTANT_ENDPOINT | (empty) | URL of the OpenAI-compatible chat completions endpoint, per entity. |
| ICMS_ASSISTANT_MODEL | (empty) | Model name sent to that endpoint. |
| ICMS_ASSISTANT_APIKEY | (empty) | API key, stored only as a `dolcrypt:` value produced by `dolEncrypt()`. Never shown again in the setup form. |
| ICMS_ASSISTANT_SHARE_LEVEL | `none` | `none`, `metadata`, `record`, or `evidence`. |
| ICMS_ASSISTANT_SEND_OFFICIAL_TEXT | 0 | 1 allows licensed official text to be sent, only if the licence permits it. |
| ICMS_ASSISTANT_REDACT_PERSONAL | 1 | 1 redacts configured personal-data fields. |
| ICMS_ASSISTANT_CHAT_RETENTION_DAYS | 0 | 0 means do not store chat logs; a positive number is the retention in days. |
| ICMS_EXPORT_AI_CHAT | 0 | 1 allows chat logs to be included in an evidence package when the user also ticks that option. |

The setup page also shows: the module version and catalog versions loaded; the date of the last run of each cron job; the last chain verification result; a button "Reload default catalog (dry run first)".

### 9.8 Languages

All user-facing strings go through `$langs->trans()` with keys in `langs/en_US/icms.lang`. English is the default language of the module (decision D13, recorded as a configuration default on 9 November 2026). The translation file structure for French (`langs/fr_FR/icms.lang`) and Dutch (`langs/nl_NL/icms.lang`) is created in phase 1, even if the files only fall back to the English keys until a translation is written. Completing those translations remains [NICE] and is listed in phase 4. Catalog titles are data, not translation keys; the catalog may carry a translated title in a `title_<lang>` column of the import file [NICE].

## 10. Phased delivery plan

Each phase ends with a working, installable module and a tagged release. A phase is finished only when its acceptance criteria (sections 4 to 9) and its tests (section 11) pass.

### 10.1 What a Stage 1 audit looks at, and why the MVP is shaped this way

According to groundwork file 02 (section 2), Stage 1 under ISO/IEC 17021-1 (clause 9.3.1.2, paraphrased) is mainly a check of the documentation, the scope and the organisation's readiness for Stage 2. Public summaries of that clause add that the auditor checks whether internal audits and management reviews are planned and being performed, and whether the system is ready for Stage 2; certification bodies usually expect at least one internal audit and one management review to have been completed before Stage 2. The MVP therefore includes simple ("basic") versions of internal audit, nonconformity and management review records, so that BeezNest can record the first cycle in the module rather than on paper. The full workflows come in phase 2.

The list below is the MVP's own readiness check for ISO/IEC 27001. It is a planning aid derived from the clause list of Appendix A.3, not a list issued by any certification body. Each item must exist in the module, be approved, and be exportable.

1. Scope of the ISMS (clause 4.3), with interfaces and dependencies.
2. Internal and external issues (4.1), interested parties and their requirements (4.2), and the processes of the management system (4.4).
3. Information security policy (5.2), roles and responsibilities (5.3).
4. Risk assessment method and acceptance criteria (6.1.2), risk assessment results (8.2), risk treatment plan and risk owners' approval (6.1.3, 8.3).
5. Statement of Applicability with justification for every Annex A control (6.1.3 d).
6. Information security objectives and plans to achieve them (6.2).
7. Evidence of competence (7.2) [may be basic in the MVP: role and competence records can be uploaded documents].
8. Documented information register (7.5) and the documents required by Annex A controls that apply.
9. Legal, regulatory and contractual requirements (Annex A 5.31) [and 4.2].
10. Monitoring and measurement plan (9.1).
11. Internal audit programme and at least one audit report (9.2).
12. Management review plan and, before Stage 2, minutes (9.3).
13. Nonconformities and corrective actions from the audit and review (10.2).

### 10.2 Phase 1: MVP for an ISO/IEC 27001 Stage 1 audit [CERT]

- Module skeleton from ModuleBuilder: descriptor, setup page, menus, permissions, langs, SQL, numbering models.
- `IcmsCommonObject` base class (section 13.2) with the audit trail (section 5.1), scope tags (5.3), approval and freeze (5.4), review dates (5.5) and file seals (5.7).
- Catalog tables, importer for the module's own CSV and JSON format (section 4.2), default catalog: HS, ISO/IEC 27001:2022 clauses and Annex A, mapping of 27001 to HS (Appendix A). NISO STS and PDF import wait for phase 2 (section 4.5).
- Evidence links and the "evidence per requirement" view (5.2).
- Scope, issues, parties, processes (6.1).
- Document register with versions, approval and Dolibarr ECM files (6.2); acknowledgements may wait for phase 2.
- Assets (6.3), risk register with method dictionaries and acceptance (6.4), risk treatment plan (6.5).
- Statement of Applicability for ISO/IEC 27001 with PDF (6.6).
- Objectives and measurements (6.8).
- Internal audit, basic: programme, audit record with plan, uploaded report and findings (6.9 without checklists and without the PDF report).
- Nonconformities and actions, basic: record, cause, action, closure (6.10 and 6.11 without effectiveness reminders).
- Management review, basic: record with the input list from `mr_input_def` filled in by hand, uploaded minutes, outputs as actions (6.12 without auto-assembly).
- Legal and contractual register (6.17).
- Dashboard with the [CERT] tiles; daily reminders (agenda events) and daily trail verification.
- CSV export of every register; read-only REST API (standards, requirements, risks, SoA, documents, audit trail).

Exit criterion: BeezNest can run its first ISO/IEC 27001 cycle entirely in the module, and an auditor can be given an ISO/IEC 27001 Stage 1 document set consisting of CSV exports and PDFs generated by the module.

### 10.3 Phase 2: Stage 2 readiness and day-to-day operation [CERT]

- Internal audit, full: checklists from templates and from the catalog, auditor independence warning, audit report PDF.
- Nonconformities, full: effectiveness check with reminders, NC trends.
- Management review, full: auto-assembly of inputs, minutes PDF, outputs creating actions and changes.
- Competence, awareness and training records; document acknowledgements; HR checks (6.13).
- Supplier evaluation linked to third parties (6.14).
- Incidents with timeline (6.15); changes (6.16).
- Evidence export package (8.3), and the temporary read-only external-auditor account with expiry and access logging (decision D11, section 9.3).
- Standards importer for NISO STS XML and purchased PDFs, with preview, difference report, versioned editions, per-entity licensed text, and the `verified_by` workflow (section 4.5). This waits until phase 2 because phase 1 already loads the seed catalog in CSV and JSON, which is enough for an ISO/IEC 27001 Stage 1 audit.
- Risk heat map; e-mail digest and escalation.
- Write REST API; catalog import through the API; dashboard API.
- Risk register PDF, document register PDF.

### 10.4 Phase 3: ISO 9001:2026 and ISO/IEC 42001 [CERT for those standards]

- Catalog: ISO 9001:2026 clauses and ISO/IEC 42001:2023 clauses and Annex A, with their mapping to HS (Appendix A).
- AI system inventory and AI system impact assessment (6.7); ISO/IEC 42001 SoA (38 Annex A lines).
- Quality-specific management review inputs (customer satisfaction, process performance, external providers).
- ODT models for SoA, treatment plan, audit report and review minutes.
- Combined SoA view across standards [NICE].

### 10.5 Phase 4: nice-to-have [NICE]

- Guided "auditor view" on top of the phase 2 external-auditor account.
- Database triggers that refuse UPDATE and DELETE on `llx_icms_audittrail` (section 5.1).
- KPI snapshots and trend charts; readiness checklist tile.
- ISO/IEC 27002 control attributes as filters.
- YAML catalog import (only without new dependencies).
- Links to Dolibarr projects and tickets; incident from ticket.
- Completed French and Dutch translations; translated catalog titles (the language file structure is already created in phase 1).
- Dolibarr Export and Import module profiles.
- Optional AI assistant (section 8.6): provider-agnostic chat, structured pre-fill of form fields, audit-trail logging of accepted suggestions. Off by default. Not required for certification.

## 11. Test plan

### 11.1 Automated tests

- **Unit tests (PHPUnit)** in `test/phpunit/`, one file per class, following the template's `MyObjectTest.php`: create, fetch, update, delete (draft only), each status transition, refusal of forbidden transitions, freeze after approval, permission checks.
- **Audit trail tests**: a fixture of 20 events produces a known chain (the expected `row_hash` values are stored in the test); changing one stored value makes `verifyChain()` report the exact `seq`; deleting a row is detected; concurrent writes (two processes) produce a gap-free sequence.
- **Catalog tests**: importing the default catalog creates exactly 93 Annex A control rows for ISO/IEC 27001:2022 and 38 for ISO/IEC 42001:2023 (rows of kind `control`); every clause of each standard maps to an HS row or is marked standard-specific; re-importing changes nothing (idempotency); a dry run writes nothing; a malformed file is refused with a line-numbered report.
- **Standards importer tests** (section 4.5; CSV and JSON in phase 1, STS and PDF in phase 2): a synthetic NISO STS fixture and a synthetic PDF fixture (numbered clauses and fake Annex A identifiers written for the tests; no ISO standard text in the repository) produce a preview tree; confirm writes the catalog; cancel writes nothing; user corrections in the preview are what get stored; a second edition is stored as a new catalog version with a mapping to the previous edition; official text is stored only on `llx_icms_requirement_text` for the current entity, is invisible to another entity, and is absent from a default evidence package and from the default API. Tests must not download ISO/IEC 29110 or ISO/IEC 27000.
- **SoA tests**: creating an SoA for ISO/IEC 27001 creates 93 lines and refuses approval while any line lacks a justification.
- **Management review tests**: auto-assembly fills each input from its data source for a fixture dataset with known counts.
- **Evidence package tests**: a fixture package's `SHA256SUMS.txt` verifies; tag filtering (EX2); private notes excluded (EX3); official text excluded (EX4); AI chat logs excluded by default.
- **API tests** in `test/phpunit/functional/` or as a script using `curl` against a test instance: authentication, HTTP 403 without rights, HTTP 409 on frozen records, entity isolation, `origin = 'api'` in the trail.
- **Multi-entity tests** (decision D3): the shared catalog is visible from entity 1 and entity 2; register records, evidence files and licensed official text of entity 2 are invisible from entity 1 in lists, cards, dashboards, API and exports; `multidir_output` paths do not mix entities.
- **Self-approval tests**: with `ICMS_APPROVAL_SEPARATION = 1`, an approval by the author is refused without a justification, is accepted with one, is logged in the trail, and appears in the `self_approvals` management review input.
- **External auditor tests** (phase 2): a user in the auditor group can read ICMS records and cannot write them; access is logged; after the expiry date the daily job disables the account; a warning is raised if that user still has rights outside ICMS.
- **AI assistant tests** (phase 4, against a fake local endpoint, never a paid provider): the feature does nothing when off; context respects the sharing level and the user's rights; suggestions are not saved until accepted; accepted suggestions appear in the trail; official text is withheld when the option is off.
- **Install tests**: activate, deactivate, reactivate the module on a fresh Dolibarr develop / version 25 database (MariaDB and, if time allows, PostgreSQL): no SQL error, no duplicate catalog rows, no lost data.
- **PDF tests**: every PDF model generates a non-empty file for a fixture object, containing the reference, the version and the trail anchor (checked with `pdftotext`).

### 11.2 Static checks

- PHP syntax check on all files for the PHP versions supported by the Dolibarr develop / version 25 tree being built against. Development and tests themselves run on PHP 8.2 or later (section 2.1).
- PHP_CodeSniffer with Dolibarr's ruleset (`dev/setup/codesniffer/ruleset.xml` in the Dolibarr repository) and the template's `AGENTS.md` rules.
- PHPStan at the level used by Dolibarr's own continuous integration, if it can run on the module directory.

### 11.3 Manual acceptance test

Before each phase release, Yannick (or another BeezNest person) runs a scripted scenario on a copy of the production Dolibarr:

1. Load the catalog from the seed CSV; check the counts on the catalog page. In phase 2, also run the STS or PDF importer on a synthetic file (or on a legally downloaded free standard that is not stored in the repository), correct the preview, confirm, and set `verified_by`.
2. Create the scope, two issues, three parties, three processes; approve the scope.
3. Register the policy as a document, upload version 1.0, approve it, check that the file is sealed.
4. Create five assets and five risks; accept one; create a treatment plan; approve it.
5. Create the ISO/IEC 27001 SoA; mark ten controls excluded with justification; link evidence; approve; generate the PDF.
6. Create an objective with two measurements.
7. Plan an internal audit; record a finding; raise an NC; close it.
8. Hold a management review; assemble inputs (phase 2) or fill them by hand (phase 1); approve.
9. Export the evidence package (phase 2) or the CSV registers (phase 1); verify the hashes. Confirm that official text and AI chat logs are absent.
10. Modify a row of `llx_icms_audittrail` directly in the database; run the verification; check that the dashboard shows the failure.
11. In phase 2, create a temporary external-auditor account with a short expiry, confirm it can read and cannot write, then let it expire and confirm it is disabled.

## 12. Non-functional requirements

- **Security.** Every page checks permissions and entity before reading or writing. All input goes through `GETPOST()` with an explicit type; all output is escaped (`dol_escape_htmltag()` and related functions); every form and state-changing link uses `newToken()` and is checked by Dolibarr's CSRF protection; SQL uses `$db->escape()`, `(int)` casts or Dolibarr's prepared helpers, never raw user input. Uploaded files go through Dolibarr's upload functions (`dol_add_file_process()`), which apply Dolibarr's file-type rules. [CERT, since Dolibarr will hold ISMS-sensitive information and will itself be in scope (decision D8).] Dolibarr administrator accounts can reach ICMS data, so they must be kept to a minimum and reviewed; that is an operational control, not something the module can fully enforce.
- **Confidentiality.** Risk, incident and audit data are sensitive. Default rights give only read access to context, documents, objectives, improvement and incident reporting. Private notes are never exported by default.
- **Personal data.** Training, HR check and incident records may contain personal data. The module stores only what is needed, shows the retention period on HR checks (`date_retention_end`), and the cron job lists records past their retention date for review (no automatic deletion, because of the audit trail; the trail stores identifiers and field differences, so the record's content can be anonymised if needed, and the anonymisation is itself logged).
- **Performance.** List pages load in under 2 seconds with 5 000 records per object on modest hosting; dashboard queries are aggregates; no query inside a loop.
- **Availability of evidence.** All evidence stays usable without the module: CSV, PDF and plain files in the evidence package; ECM files in Dolibarr's documents directory.
- **No external services by default.** No calls to external software-as-a-service platforms, content delivery networks or analytics. No JavaScript or CSS loaded from the internet. The optional AI assistant in section 8.6 is the only planned exception: when an administrator enables it, the module calls the configured endpoint with Dolibarr's `getURLContent()` (or the equivalent core HTTP helper), and never with a raw curl client. When the assistant is off, no such call is made.
- **Accessibility.** Use Dolibarr's standard list and card layouts, so that the module inherits Dolibarr's responsive and keyboard behaviour. Colour is never the only carrier of meaning (heat map cells also show the level code).
- **Upgrades.** Every schema change after the first release comes with an upgrade SQL file (`sql/update_x.x.x-y.y.y.sql` as in the template) and is idempotent.

## 13. Instructions to the coding agent

This section is written for the agent (Grok Build, Claude Code or another) that implements the module.

### 13.1 Repository layout

Create a standalone Git repository named `dolibarr-icms` whose root is the module directory, so that it can be cloned directly into `htdocs/custom/icms/`. Start from ModuleBuilder on the local develop / version 25 instance (Home → Setup → Modules → Module Builder), or copy `htdocs/modulebuilder/template/` from that tree and rename as ModuleBuilder does (`mymodule` → `icms`, `MyModule` → `Icms`, `MYMODULE` → `ICMS`, `myobject` → object names). Expected layout:

```text
icms/
├── AGENTS.md                 copied from the template; add ICMS-specific rules from this section
├── COPYING                   GPLv3 text
├── ChangeLog.md
├── README.md                 install, setup, cron, API paths confirmed in the explorer, differences from this spec
├── admin/                    setup.php, about.php, <object>_extrafields.php
├── catalog/                  default catalog files (section 4.2 and Appendix A)
├── class/                    icmscommonobject.class.php, one <object>.class.php per object,
│                             icmsaudittrail.class.php, icmscatalog.class.php, icmsreminder.class.php,
│                             icmsexport.class.php, icmsmreviewassembler.class.php, api_icms.class.php,
│                             actions_icms.class.php, icmsimporter.class.php, icmsassistant.class.php,
│                             icmsauditoraccess.class.php
├── core/
│   ├── modules/modIcms.class.php
│   ├── modules/icms/          numbering models mod_icms_<object>_standard.php
│   ├── modules/icms/doc/      pdf_icms_<model>.modules.php, doc_generic_icms_<object>_odt.modules.php
│   ├── boxes/                box_icms_*.php
│   └── triggers/interface_99_modIcms_IcmsTriggers.class.php
├── css/icms.css.php
├── doctemplates/icms/         default ODT templates
├── img/
├── langs/en_US/icms.lang
├── lib/icms.lib.php, icms_<object>.lib.php (head/tabs functions)
├── sql/                      llx_icms_*.sql, llx_icms_*.key.sql, data.sql, update_*.sql
├── test/phpunit/             unit tests; functional/ for API and UI tests
├── <object>_card.php, <object>_list.php, <object>_document.php, <object>_note.php, <object>_agenda.php
├── icmsindex.php              dashboard
├── soa_card.php, risk_heatmap.php, mreview_assemble.php, export_card.php, trail_list.php, catalog_*.php
└── supplier_tab.php, user_tab.php
```

### 13.2 The `IcmsCommonObject` base class

All ICMS business classes extend `IcmsCommonObject`, which extends Dolibarr's `CommonObject`. It provides:

- `create()`, `update()`, `delete()` wrappers around `createCommon()`, `updateCommon()`, `deleteCommon()` that open a transaction, check the freeze rule, compute the field differences, write the audit trail row (section 5.1), call the integration trigger (section 9.4), and commit or roll back.
- `setStatusWithTrail($newstatus, $eventcode, $comment)` around `setStatusCommon()`.
- `submit()`, `approve($comment)`, `newVersion()`, `close()`, `reopen()` implementing section 5.4, with the separation-of-duties check.
- `setStandards(array $standardIds)` and `getStandards()` for scope tags (section 5.3).
- `addEvidenceLink()`, `removeEvidenceLink()`, `getEvidencedRequirements()` (section 5.2).
- `computeNextReviewDate()` (section 5.5).
- `sealFiles()` (section 5.7).
- `getNomUrl()`, `getLibStatut()`, `LibStatut()` per Dolibarr conventions.

Business classes declare `$element`, `$table_element`, `$fields`, status constants, `$ismultientitymanaged = 1`, `$isextrafieldmanaged`, and override only what is specific.

### 13.3 Coding standards and rules

- Follow the template's `AGENTS.md` in full (tabs, PSR-12 adapted by Dolibarr, `GETPOST()` with a type, `newToken()`, `getDolGlobalString()`/`getDolGlobalInt()`, `isModEnabled()`, `$user->hasRight()`, `dol_syslog()`, `$langs->trans()`, no new dependencies, prefer core functions).
- Use `getEntity('<element>')` in every SQL that lists records.
- Use `dol_now()` for dates and `$db->idate()`/`$db->jdate()` for conversions; store dates in the database's datetime type as Dolibarr does.
- No Composer packages, no npm packages, no external SaaS, no CDN. Mermaid diagrams in the process map [NICE] only if a copy of Mermaid is bundled under a GPL-compatible licence (Mermaid is MIT-licensed), otherwise render as a plain list.
- No ISO text. Do not paste text from ISO standards, ISO previews or paid sources into the code, the language files, the catalog or the tests. Use the paraphrased titles of Appendix A unchanged; if a title seems wrong, flag it in the README instead of rewriting it from an ISO source.
- No legal advice in strings or help texts (section 6.17).
- Every user-facing string is a translation key.
- Write PHPDoc for every public method.
- Keep each phase in its own branch and pull request, with the tests of that phase.
- Do not commit, push, tag or publish unless Yannick asks for it in the task; leave changes in the working tree with a summary.
- When this specification is silent or ambiguous, choose the simplest option consistent with Dolibarr conventions, implement it, and list the choice under "Decisions taken by the implementer" in the README.

### 13.4 Licence

The module is licensed under the GNU General Public License version 3 or later (GPLv3+), the same licence as Dolibarr (https://github.com/Dolibarr/dolibarr, licence GPL-3.0). Every PHP file starts with the template's licence header, adapted to "Copyright (C) 2026 BeezNest Belgium SRL". The file `COPYING` contains the GPLv3 text. Bundled third-party files, if any, must have a GPL-compatible licence and be listed in the README with their licence. The default catalog files are released under the same licence; their titles are BeezNest paraphrases and carry the notice of section 0.3.

## 14. Summary of certification-evidence and nice-to-have features

| Area | [CERT] | [NICE] |
|---|---|---|
| Catalog | Tables, CSV and JSON importer, default catalog, mapping to HS; from phase 2, NISO STS and PDF import with preview, licensed-text store and `verified_by` | YAML, translated titles, ISO/IEC 27002 attributes as filters |
| Audit trail | Hash chain, daily verification, anchors in outputs; self-approval justifications | HMAC (decision D10 still open), database triggers |
| Context | Scope, issues, parties, processes | Process map diagram |
| Documents | Register, versions, approval, seals, acknowledgements | Document register PDF |
| Risk | Method, register, acceptance, treatment plan | Heat map |
| SoA | Per standard, justification, evidence, PDF | ODT, combined view |
| AI | Inventory, impact assessment (for ISO/IEC 42001) | |
| Objectives | Objectives, measurements | KPI trends |
| Audit | Programme, audits, findings, report | Checklist templates library |
| Improvement | NCs, actions, effectiveness | |
| Management review | Inputs (manual in phase 1, assembled in phase 2), minutes, outputs, list of self-approvals | |
| People | Roles, competence, training, acknowledgements | HR check retention list |
| Suppliers | Evaluations linked to third parties | Supplier badge on third-party card |
| Incidents | Register, timeline, NC link | Ticket link |
| Changes | Planned changes | |
| Legal | Register, review dates | Legal register PDF |
| Outputs | Dashboard tiles, CSV exports, evidence package, reminders, temporary external-auditor account (phase 2) | E-mail digest, Dolibarr widgets, readiness tile, guided auditor view |
| API | Read API (phase 1), write API (phase 2), usable by MCP and other external agents | |
| AI assistant | | Optional, off by default: chat and structured pre-fill of form fields (section 8.6, phase 4) |

## 15. Sources

Dolibarr (checked on 4 November 2026 unless a later date is given):

- Dolibarr source, tag 24.0.2: https://github.com/Dolibarr/dolibarr/tree/24.0.2 (licence GPL-3.0).
- ModuleBuilder template, including `AGENTS.md`: https://github.com/Dolibarr/dolibarr/tree/24.0.2/htdocs/modulebuilder/template
- API router: https://github.com/Dolibarr/dolibarr/blob/24.0.2/htdocs/api/index.php
- Releases and compatibility: https://wiki.dolibarr.org/index.php/List_of_releases,_change_log_and_compatibilities
- Module development: https://wiki.dolibarr.org/index.php/Module_development
- ModuleBuilder: https://wiki.dolibarr.org/index.php?title=Module_ModuleBuilder
- Module numbers: https://wiki.dolibarr.org/index.php/List_of_modules_id
- Triggers: https://wiki.dolibarr.org/index.php/Triggers
- Hooks: https://wiki.dolibarr.org/index.php/Hooks_system
- Extrafields: https://wiki.dolibarr.org/index.php/Extrafields
- REST API for developers: https://wiki.dolibarr.org/index.php/Module_Web_Services_API_REST_(developer)
- MultiCompany: https://wiki.dolibarr.org/index.php/Module_MultiCompany
- PDF templates: https://wiki.dolibarr.org/index.php/Create_a_PDF_document_template
- ODT templates: https://wiki.dolibarr.org/index.php/Create_an_ODT_or_ODS_document_template
- Development rules: https://wiki.dolibarr.org/index.php/Language_and_development_rules
- Scheduled jobs: https://wiki.dolibarr.org/index.php/Module_Scheduled_jobs
- Dolibarr develop version file (checked 9 November 2026): https://raw.githubusercontent.com/Dolibarr/dolibarr/develop/htdocs/version.inc.php
- `dolEncrypt()` and `dolDecrypt()` on the develop branch, checked 24 November 2026: they are defined in https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/blockedlog/lib/securitycore.lib.php (included from `filefunc.inc.php` and `main.inc.php`). The example configuration documents `$dolibarr_main_dolcrypt_key` and `$dolibarr_main_instance_unique_id` at https://github.com/Dolibarr/dolibarr/blob/develop/htdocs/conf/conf.php.example
- Module identifier ranges: https://wiki.dolibarr.org/index.php/List_of_modules_id
- Dolistore (to check for an "ICMS" name clash before any publication): https://www.dolistore.com/

Standards (public summaries and previews; the standards themselves are paid and were not used verbatim):

- ISO/IEC 27001:2022 clauses and Annex A: groundwork file `03-iso27001-2022-refresher.md` and the sources it cites (IAF MD 26, Alcumus gap analysis, SGS white paper, Advisera list of controls).
- ISO 9001:2026 structure: the table of contents of the public preview (iTeh/SIST) and the ISO 9001:2026 transition guide kept in `/workspace/iso/src/`.
- ISO/IEC 42001:2023 clauses: the table of contents of the public preview; Annex A control list cross-checked against two public summaries (PolicyMint and Mindset Cyber).
- Stage 1 and Stage 2: groundwork file `02-audit-days-explained.md` (ISO/IEC 17021-1, paraphrased).
- NISO STS (Standards Tag Suite): ANSI/NISO Z39.102-2022, version 1.2, published November 2022. https://www.niso.org/publications/standards ; committee page https://www.niso.org/standards-committees/sts ; tag library and samples https://niso-sts.org/
- ISO/IEC 29110-5-1-1:2025 (Entry profile, free from ISO): https://www.iso.org/standard/85420.html
- ISO/IEC 29110-5-1-2:2025 (Basic profile, CHF 0 on the IEC webstore): https://webstore.iec.ch/en/publication/105848
- ISO/IEC 27000:2026 (overview, sixth edition, published 3 July 2026): ISO page https://www.iso.org/standard/27000 ; ISO sector page listing it at CHF 0, checked 24 November 2026, https://www.iso.org/sectors/security-safety-risk ; IEC webstore listing at CHF 0.-, https://webstore.iec.ch/en/publication/114782 . The former ISO list of freely available standards, https://standards.iso.org/ittf/PubliclyAvailableStandards/index.html, now redirects to the ISO and IEC webstores.

## 16. Decisions for Yannick

### 16.1 Decided

- **D1. Dolibarr version — decided (9 November 2026).** Production currently runs Dolibarr v24 (24.0.2). Development of this module uses a local instance tracking Dolibarr git `develop` (future v25; `DOL_VERSION` was `25.0.0-alpha` on 9 November 2026, source https://raw.githubusercontent.com/Dolibarr/dolibarr/develop/htdocs/version.inc.php). The module is built against develop and declares `need_dolibarr_version = array(25, 0)`.
- **D1 sub-choice (production deployment) — decided (9 November 2026).** Production will be upgraded to a stable Dolibarr 25 release first, and ICMS will be installed there only after that upgrade. Details are in section 2.1.
- **D2. Module number — decided (9 November 2026).** Yannick will reserve an official module number on the Dolibarr wiki (https://wiki.dolibarr.org/index.php/List_of_modules_id) himself. Until that number exists, the descriptor uses the clearly marked placeholder `numero = 500100`. Before any publication, also search Dolistore for a name clash with "ICMS" or an `icms` directory (https://www.dolistore.com/). Publication itself remains open as D15.
- **D3. Multi-company — decided (9 November 2026).** MultiCompany is used. The catalog (standards, clauses, controls, mappings, default evidence maps, management review input definitions) is shared across companies, stored with `entity = 0`. Registers (risks, documents, audits, nonconformities, evidence files, licensed official text, and so on) belong to one company. File paths use `$conf->icms->multidir_output[$entity]`. Details are in sections 2.2, 4.1, 5.7 and 7.1.
- **D4. Where evidence files live — decided (9 November 2026).** Evidence lives in the standard Dolibarr module documents tree under `DOL_DATA_ROOT/icms/` (`$conf->icms->dir_output/<object type>/<ref>/`, or `multidir_output` with MultiCompany), outside the web root, served only through `document.php` with `modulepart=icms` after `dol_check_secure_access_document` / `restrictedArea` checks, indexed in `llx_ecm_files`, shown with `FormFile::showdocuments`, controlled by module rights (including the external-auditor group in D11), with SHA-256 seals in `llx_icms_file_seal` and the hash-chained audit trail. Details are in section 5.7. Backup, monitoring and encryption at rest of that directory remain operational points under decision D8.
- **D5. Separation of duties — decided (9 November 2026).** Self-approval is allowed, but the module warns and will not complete the approval until the user has typed a written justification. The fact, the justification and the users are logged in the audit trail, and self-approvals are listed for review at management review. Details are in sections 5.4 and 6.12. The setup constant `ICMS_APPROVAL_SEPARATION` defaults to `1` and can still be tightened to `2` (refuse) later.
- **D8. Hosting of Dolibarr — decided (24 November 2026).** ICMS runs inside the existing production Dolibarr, with strict module permissions, not in a separate instance. Consequences, which are operational rather than code, are: the production Dolibarr application and its database become an asset in the ISO/IEC 27001 scope; Dolibarr administrator rights reach ICMS data, so administrator accounts must be kept to a minimum and reviewed; and backup, monitoring and encryption at rest of `DOL_DATA_ROOT/icms/` and of the database remain points for the information security risk register. See section 5.7.
- **D11. External auditor access — decided (24 November 2026).** The module will provide both a temporary read-only external-auditor account (dedicated group, ICMS-only read rights, expiry date, all ICMS access logged) and exportable evidence packages (a zip file with a PDF or CSV index and file hashes). Which of the two is used is chosen at each audit. Details are in sections 8.3 and 9.3.
- **D14. Licensed copies of the standards — decided (24 November 2026).** The standards importer in section 4.5, together with the `verified_by` / `verified_on` workflow, is how licensed copies are brought into ICMS. Official wording is stored only privately, per company, with a licence holder and a licence reference, and is never exported by default. The licence holder is the person who verifies the import against the licensed copy.

Also noted: the 27001-first sequencing (option B in `01-sequencing-recommendation.md`) was accepted on 9 November 2026.

### 16.2 Set in configuration, no decision needed before build

These four points were discussed on 9 November 2026 and deferred as setup settings with sensible defaults. The module ships the defaults below. They can be changed later without a software release, and they do not block a coding tool from starting.

- **D6. Top management and approvers.** Setup provides a configurable Dolibarr user group, `ICMS_TOP_MANAGEMENT_GROUP_ID`, used as the default approver group for the security policy, the scope, the Statement of Applicability, risk acceptance and the management review. The group can be filled in when ICMS is first set up. The auditor will later ask who actually approved those records.
- **D7. Risk method.** The risk scale is configurable. The seed default is 5×5 (likelihood 1 to 5, impact 1 to 5) with a configurable acceptance threshold. Dictionaries and the method version are described in section 6.4.
- **D9. Review intervals and reminders.** The default review interval is 12 months (`ICMS_DEFAULT_REVIEW_MONTHS`) and is configurable per object. Reminders create agenda events by default. The optional e-mail digest (`ICMS_REMINDER_EMAIL`) is off until outgoing mail is known to work and an administrator turns it on.
- **D13. Languages.** English is the default. The translation file structure for French and Dutch is created from the start; completing those translations is [NICE] (section 9.8).

### 16.3 Still open

These three decisions remain open. They should stay clearly listed until Yannick settles them. D10 and D15 do not have to be settled before coding starts (the module can ship a default for D10 and stay private for D15). D12 should be settled before the ISO 9001 catalog is loaded in phase 3, not before the ISO/IEC 27001 work in phase 1.

- **D10. Audit trail key.** Use the HMAC keyed from the instance's unique id (recommended), knowing that whoever holds `conf.php` can still rebuild the chain; and whether anchors should also be sent somewhere outside Dolibarr (for example a monthly signed e-mail to an external mailbox) [NICE]. The code already has an `hmac` column and the setup constant `ICMS_TRAIL_HMAC`.
- **D12. ISO 9001 edition.** Seed only ISO 9001:2026, or also 9001:2015 for the transition period, depending on which edition the certification body will audit against.
- **D15. Publication.** Keep the module private, or publish it (GitHub, Dolistore) under GPLv3+ as a BeezNest open-source contribution. If it is published, D2's official module number and the Dolistore name check become mandatory first steps.


## 17. Changelog

- **Version 1.0 (4 November 2026).** First specification of the module, then still named along Integrated Management System lines. Kept as `/workspace/iso/10-dolibarr-ims-module-spec.v1.md`.
- **Version 1.1 (9 November 2026).** Renamed the module to ICMS (Integrated Compliance Management System), with "Compliance" as the top menu label. Recorded decisions D1 (build on local v25 / develop) and D4 (evidence in the Dolibarr documents tree). Kept as `/workspace/iso/10-dolibarr-icms-module-spec.v1.1.md`.
- **Version 1.2 (24 November 2026).** Recorded the remaining decisions that were settled on 9 and 24 November 2026: production is upgraded to stable Dolibarr 25 before ICMS is installed; an official module number will be reserved; MultiCompany is used with a shared catalog and per-company registers; self-approval requires a written justification; ICMS runs in the existing production Dolibarr; external auditors get both a temporary read-only account and evidence packages; licensed standard text is brought in through the standards importer and the `verified_by` workflow. Decisions D6, D7, D9 and D13 were moved to configuration defaults. Added the standards importer (CSV and JSON in phase 1; NISO STS XML and PDF in phase 2) and the optional AI assistant (phase 4, off by default). Open decisions are now only D10, D12 and D15.

## Appendix A. Seed data for the default catalog

**Notice.** Every title in this appendix is a short paraphrase written by BeezNest from public summaries and public previews (sources in section 15). None is the official ISO text. Clause numbers, control identifiers and the `doc_info` flags (M = documented information to be maintained, R = to be retained, MR = both) come from public summaries and must be checked against licensed copies of the standards before the catalog is relied upon. Decision D14 (24 November 2026) assigns that check to the licence holder, through the standards importer and the `verified_by` / `verified_on` workflow in section 4.5. Each row has `is_paraphrase = 1`; `verified_by` and `verified_on` stay empty until that check is done. The ISO 9001:2026 `doc_info` flags follow the 2015 edition's pattern and are the least certain.

The same files are kept, with the script that generates and cross-checks them, in `/workspace/iso/icms-catalog/` (`gen.py` asserts that every mapped or referenced key exists, and that ISO/IEC 27001:2022 has 93 controls and ISO/IEC 42001:2023 has 38). The coding agent copies them to the module's `catalog/` directory unchanged.

### A.1 Standards and manifest

File `standard.csv`:

```csv
code,edition,label,amendments,has_soa,has_ai_features,is_pseudo,catalog_version
HS,2022,"Harmonized structure for management system standards (ISO/IEC Directives Part 1, Annex SL, Appendix 2)",,0,0,1,beeznest-2026-11-04
ISO27001,2022,Information security management systems - requirements,Amd 1:2024 (climate action changes),1,0,0,beeznest-2026-11-04
ISO9001,2026,Quality management systems - requirements,,0,0,0,beeznest-2026-11-04
ISO42001,2023,Artificial intelligence management systems - requirements,,1,1,0,beeznest-2026-11-04
```

File `manifest.json`:

```json
{
  "catalog_version": "beeznest-2026-11-04",
  "created": "2026-11-04",
  "author": "BeezNest Belgium SRL",
  "licence": "GPL-3.0-or-later",
  "paraphrase_notice": "All titles are BeezNest paraphrases written from public summaries and previews, not ISO text. Verify clause numbers and doc_info against licensed copies before relying on them."
}
```

### A.2 Harmonized structure (pseudo-standard `HS`)

The HS clause list as published in the ISO/IEC Directives, Part 1, Annex SL, Appendix 2 (structure only; the edition key `2022` is a label for the version that places continual improvement in 10.1 and nonconformity in 10.2).

File `requirements_HS_2022.csv`:

```csv
req_key,parent_key,kind,title,is_paraphrase,doc_info,soa_line,auditable,position
4,,clause,Context of the organisation,1,,0,0,10
4.1,4,clause,Understanding the organisation and its context,1,,0,1,20
4.2,4,clause,Needs and expectations of interested parties,1,,0,1,30
4.3,4,clause,Scope of the management system,1,,0,1,40
4.4,4,clause,The management system and its processes,1,,0,1,50
5,,clause,Leadership,1,,0,0,60
5.1,5,clause,Leadership and commitment,1,,0,1,70
5.2,5,clause,Policy,1,,0,1,80
5.3,5,clause,"Roles, responsibilities and authorities",1,,0,1,90
6,,clause,Planning,1,,0,0,100
6.1,6,clause,Actions to address risks and opportunities,1,,0,1,110
6.2,6,clause,Objectives and plans to achieve them,1,,0,1,120
6.3,6,clause,Planning of changes,1,,0,1,130
7,,clause,Support,1,,0,0,140
7.1,7,clause,Resources,1,,0,1,150
7.2,7,clause,Competence,1,,0,1,160
7.3,7,clause,Awareness,1,,0,1,170
7.4,7,clause,Communication,1,,0,1,180
7.5,7,clause,Documented information,1,,0,0,190
7.5.1,7.5,clause,Documented information - general,1,,0,1,200
7.5.2,7.5,clause,Creating and updating documented information,1,,0,1,210
7.5.3,7.5,clause,Controlling documented information,1,,0,1,220
8,,clause,Operation,1,,0,0,230
8.1,8,clause,Operational planning and control,1,,0,1,240
9,,clause,Performance evaluation,1,,0,0,250
9.1,9,clause,"Monitoring, measurement, analysis and evaluation",1,,0,1,260
9.2,9,clause,Internal audit,1,,0,0,270
9.2.1,9.2,clause,Internal audit - general,1,,0,1,280
9.2.2,9.2,clause,Internal audit programme,1,,0,1,290
9.3,9,clause,Management review,1,,0,0,300
9.3.1,9.3,clause,Management review - general,1,,0,1,310
9.3.2,9.3,clause,Inputs to management review,1,,0,1,320
9.3.3,9.3,clause,Results of management review,1,,0,1,330
10,,clause,Improvement,1,,0,0,340
10.1,10,clause,Continual improvement,1,,0,1,350
10.2,10,clause,Nonconformity and corrective action,1,,0,1,360
```

### A.3 ISO/IEC 27001:2022 clauses and Annex A (93 controls)

Clauses 4 to 10 and the four Annex A themes (A.5 organisational, 37 controls; A.6 people, 8; A.7 physical, 14; A.8 technological, 34). Control keys use the form `A.5.23` so that they cannot be confused with clause numbers.

File `requirements_ISO27001_2022.csv`:

```csv
req_key,parent_key,kind,title,is_paraphrase,doc_info,soa_line,auditable,position
4,,clause,Context of the organisation,1,,0,0,10
4.1,4,clause,Understanding the organisation and its context,1,,0,1,20
4.2,4,clause,Needs and expectations of interested parties,1,,0,1,30
4.3,4,clause,Scope of the ISMS,1,M,0,1,40
4.4,4,clause,The ISMS and its processes,1,,0,1,50
5,,clause,Leadership,1,,0,0,60
5.1,5,clause,Leadership and commitment,1,,0,1,70
5.2,5,clause,Information security policy,1,M,0,1,80
5.3,5,clause,"Roles, responsibilities and authorities",1,,0,1,90
6,,clause,Planning,1,,0,0,100
6.1,6,clause,Actions to address risks and opportunities,1,,0,0,110
6.1.1,6.1,clause,Risks and opportunities - general,1,,0,1,120
6.1.2,6.1,clause,Information security risk assessment process,1,R,0,1,130
6.1.3,6.1,clause,Information security risk treatment process and SoA,1,MR,0,1,140
6.2,6,clause,Information security objectives and plans,1,M,0,1,150
6.3,6,clause,Planning of changes,1,,0,1,160
7,,clause,Support,1,,0,0,170
7.1,7,clause,Resources,1,,0,1,180
7.2,7,clause,Competence,1,R,0,1,190
7.3,7,clause,Awareness,1,,0,1,200
7.4,7,clause,Communication,1,,0,1,210
7.5,7,clause,Documented information,1,,0,0,220
7.5.1,7.5,clause,Documented information - general,1,M,0,1,230
7.5.2,7.5,clause,Creating and updating documented information,1,,0,1,240
7.5.3,7.5,clause,Controlling documented information,1,,0,1,250
8,,clause,Operation,1,,0,0,260
8.1,8,clause,Operational planning and control,1,R,0,1,270
8.2,8,clause,Performing information security risk assessments,1,R,0,1,280
8.3,8,clause,Implementing information security risk treatment,1,R,0,1,290
9,,clause,Performance evaluation,1,,0,0,300
9.1,9,clause,"Monitoring, measurement, analysis and evaluation",1,R,0,1,310
9.2,9,clause,Internal audit,1,,0,0,320
9.2.1,9.2,clause,Internal audit - general,1,,0,1,330
9.2.2,9.2,clause,Internal audit programme,1,R,0,1,340
9.3,9,clause,Management review,1,,0,0,350
9.3.1,9.3,clause,Management review - general,1,,0,1,360
9.3.2,9.3,clause,Inputs to management review,1,,0,1,370
9.3.3,9.3,clause,Results of management review,1,R,0,1,380
10,,clause,Improvement,1,,0,0,390
10.1,10,clause,Continual improvement,1,,0,1,400
10.2,10,clause,Nonconformity and corrective action,1,R,0,1,410
A,,control_group,Annex A reference controls,1,,0,0,1000
A.5,A,control_group,Organisational controls,1,,0,0,1010
A.5.1,A.5,control,Information security policy set and topic-specific policies,1,,1,1,1020
A.5.2,A.5,control,Assignment of security roles and responsibilities,1,,1,1,1030
A.5.3,A.5,control,Separating conflicting duties,1,,1,1,1040
A.5.4,A.5,control,Management's security responsibilities,1,,1,1,1050
A.5.5,A.5,control,Relations with authorities,1,,1,1,1060
A.5.6,A.5,control,Relations with special interest groups,1,,1,1,1070
A.5.7,A.5,control,Collecting and analysing threat information,1,,1,1,1080
A.5.8,A.5,control,Security within project management,1,,1,1,1090
A.5.9,A.5,control,Inventory of information and associated assets,1,,1,1,1100
A.5.10,A.5,control,Rules for acceptable use of information and assets,1,,1,1,1110
A.5.11,A.5,control,Return of assets on departure,1,,1,1,1120
A.5.12,A.5,control,Classifying information,1,,1,1,1130
A.5.13,A.5,control,Labelling information,1,,1,1,1140
A.5.14,A.5,control,Transferring information,1,,1,1,1150
A.5.15,A.5,control,Controlling access,1,,1,1,1160
A.5.16,A.5,control,Managing identities,1,,1,1,1170
A.5.17,A.5,control,Managing authentication information,1,,1,1,1180
A.5.18,A.5,control,"Granting, reviewing and removing access rights",1,,1,1,1190
A.5.19,A.5,control,Security in supplier relationships,1,,1,1,1200
A.5.20,A.5,control,Security requirements in supplier agreements,1,,1,1,1210
A.5.21,A.5,control,Security in the ICT supply chain,1,,1,1,1220
A.5.22,A.5,control,"Monitoring, review and change management of supplier services",1,,1,1,1230
A.5.23,A.5,control,Security of cloud service use,1,,1,1,1240
A.5.24,A.5,control,Planning and preparing for incident management,1,,1,1,1250
A.5.25,A.5,control,Assessing and deciding on security events,1,,1,1,1260
A.5.26,A.5,control,Responding to security incidents,1,,1,1,1270
A.5.27,A.5,control,Learning lessons from security incidents,1,,1,1,1280
A.5.28,A.5,control,Collecting evidence,1,,1,1,1290
A.5.29,A.5,control,Security during disruption,1,,1,1,1300
A.5.30,A.5,control,ICT readiness for business continuity,1,,1,1,1310
A.5.31,A.5,control,"Identifying legal, statutory, regulatory and contractual requirements",1,,1,1,1320
A.5.32,A.5,control,Intellectual property rights,1,,1,1,1330
A.5.33,A.5,control,Protecting records,1,,1,1,1340
A.5.34,A.5,control,Privacy and protection of personal data,1,,1,1,1350
A.5.35,A.5,control,Independent review of information security,1,,1,1,1360
A.5.36,A.5,control,"Compliance with security policies, rules and standards",1,,1,1,1370
A.5.37,A.5,control,Documented operating procedures,1,,1,1,1380
A.6,A,control_group,People controls,1,,0,0,1390
A.6.1,A.6,control,Background screening,1,,1,1,1400
A.6.2,A.6,control,Employment terms and conditions,1,,1,1,1410
A.6.3,A.6,control,"Security awareness, education and training",1,,1,1,1420
A.6.4,A.6,control,Disciplinary process,1,,1,1,1430
A.6.5,A.6,control,Responsibilities after termination or change of employment,1,,1,1,1440
A.6.6,A.6,control,Confidentiality and non-disclosure agreements,1,,1,1,1450
A.6.7,A.6,control,Remote working security,1,,1,1,1460
A.6.8,A.6,control,Reporting security events,1,,1,1,1470
A.7,A,control_group,Physical controls,1,,0,0,1480
A.7.1,A.7,control,Physical security perimeters,1,,1,1,1490
A.7.2,A.7,control,Physical entry controls,1,,1,1,1500
A.7.3,A.7,control,"Securing offices, rooms and facilities",1,,1,1,1510
A.7.4,A.7,control,Monitoring physical security,1,,1,1,1520
A.7.5,A.7,control,Protection against physical and environmental threats,1,,1,1,1530
A.7.6,A.7,control,Working in secure areas,1,,1,1,1540
A.7.7,A.7,control,Clear desk and clear screen,1,,1,1,1550
A.7.8,A.7,control,Siting and protecting equipment,1,,1,1,1560
A.7.9,A.7,control,Security of assets off-premises,1,,1,1,1570
A.7.10,A.7,control,Managing storage media,1,,1,1,1580
A.7.11,A.7,control,Supporting utilities,1,,1,1,1590
A.7.12,A.7,control,Cabling security,1,,1,1,1600
A.7.13,A.7,control,Maintaining equipment,1,,1,1,1610
A.7.14,A.7,control,Secure disposal or reuse of equipment,1,,1,1,1620
A.8,A,control_group,Technological controls,1,,0,0,1630
A.8.1,A.8,control,User endpoint devices,1,,1,1,1640
A.8.2,A.8,control,Privileged access rights,1,,1,1,1650
A.8.3,A.8,control,Restricting access to information,1,,1,1,1660
A.8.4,A.8,control,Access to source code,1,,1,1,1670
A.8.5,A.8,control,Secure authentication,1,,1,1,1680
A.8.6,A.8,control,Capacity management,1,,1,1,1690
A.8.7,A.8,control,Protection against malware,1,,1,1,1700
A.8.8,A.8,control,Managing technical vulnerabilities,1,,1,1,1710
A.8.9,A.8,control,Configuration management,1,,1,1,1720
A.8.10,A.8,control,Deleting information,1,,1,1,1730
A.8.11,A.8,control,Data masking,1,,1,1,1740
A.8.12,A.8,control,Preventing data leakage,1,,1,1,1750
A.8.13,A.8,control,Information backup,1,,1,1,1760
A.8.14,A.8,control,Redundancy of processing facilities,1,,1,1,1770
A.8.15,A.8,control,Logging,1,,1,1,1780
A.8.16,A.8,control,Monitoring activities,1,,1,1,1790
A.8.17,A.8,control,Clock synchronisation,1,,1,1,1800
A.8.18,A.8,control,Use of privileged utility programs,1,,1,1,1810
A.8.19,A.8,control,Installing software on operational systems,1,,1,1,1820
A.8.20,A.8,control,Network security,1,,1,1,1830
A.8.21,A.8,control,Security of network services,1,,1,1,1840
A.8.22,A.8,control,Segregating networks,1,,1,1,1850
A.8.23,A.8,control,Web filtering,1,,1,1,1860
A.8.24,A.8,control,Use of cryptography,1,,1,1,1870
A.8.25,A.8,control,Secure development life cycle,1,,1,1,1880
A.8.26,A.8,control,Application security requirements,1,,1,1,1890
A.8.27,A.8,control,Secure system architecture and engineering principles,1,,1,1,1900
A.8.28,A.8,control,Secure coding,1,,1,1,1910
A.8.29,A.8,control,Security testing in development and acceptance,1,,1,1,1920
A.8.30,A.8,control,Outsourced development,1,,1,1,1930
A.8.31,A.8,control,"Separating development, test and production environments",1,,1,1,1940
A.8.32,A.8,control,Change management,1,,1,1,1950
A.8.33,A.8,control,Test information,1,,1,1,1960
A.8.34,A.8,control,Protecting information systems during audit testing,1,,1,1,1970
```

### A.4 ISO 9001:2026 clauses

From the table of contents of the public preview. ISO 9001 has no annex of reference controls, so it has no SoA lines. The ISO 9001:2026 transition guide mentions sub-clauses 5.2.1 and 5.2.2, which do not appear in the preview's table of contents; the seed follows the table of contents and the point must be checked against the published standard.

File `requirements_ISO9001_2026.csv`:

```csv
req_key,parent_key,kind,title,is_paraphrase,doc_info,soa_line,auditable,position
4,,clause,Context of the organisation,1,,0,0,10
4.1,4,clause,Understanding the organisation and its context,1,,0,1,20
4.2,4,clause,Needs and expectations of interested parties,1,,0,1,30
4.3,4,clause,Scope of the QMS,1,M,0,1,40
4.4,4,clause,The QMS and its processes,1,MR,0,1,50
5,,clause,Leadership,1,,0,0,60
5.1,5,clause,Leadership and commitment,1,,0,0,70
5.1.1,5.1,clause,Leadership and commitment - general,1,,0,1,80
5.1.2,5.1,clause,Customer focus,1,,0,1,90
5.2,5,clause,Quality policy,1,M,0,1,100
5.3,5,clause,"Roles, responsibilities and authorities",1,,0,1,110
6,,clause,Planning,1,,0,0,120
6.1,6,clause,Actions to address risks and opportunities,1,,0,0,130
6.1.1,6.1,clause,Determining risks and opportunities,1,,0,1,140
6.1.2,6.1,clause,Actions on risks,1,,0,1,150
6.1.3,6.1,clause,Actions on opportunities,1,,0,1,160
6.2,6,clause,Quality objectives and plans,1,M,0,1,170
6.3,6,clause,Planning of changes,1,,0,1,180
7,,clause,Support,1,,0,0,190
7.1,7,clause,Resources,1,,0,0,200
7.1.1,7.1,clause,Resources - general,1,,0,1,210
7.1.2,7.1,clause,People,1,,0,1,220
7.1.3,7.1,clause,Infrastructure,1,,0,1,230
7.1.4,7.1,clause,Environment for operating processes,1,,0,1,240
7.1.5,7.1,clause,Monitoring and measuring resources,1,R,0,1,250
7.1.6,7.1,clause,Organisational knowledge,1,,0,1,260
7.2,7,clause,Competence,1,R,0,1,270
7.3,7,clause,Awareness,1,,0,1,280
7.4,7,clause,Communication,1,,0,1,290
7.5,7,clause,Documented information,1,,0,0,300
7.5.1,7.5,clause,Documented information - general,1,M,0,1,310
7.5.2,7.5,clause,Creating and updating documented information,1,,0,1,320
7.5.3,7.5,clause,Controlling documented information,1,,0,1,330
8,,clause,Operation,1,,0,0,340
8.1,8,clause,Operational planning and control,1,MR,0,1,350
8.2,8,clause,Requirements for products and services,1,,0,0,360
8.2.1,8.2,clause,Communicating with customers,1,,0,1,370
8.2.2,8.2,clause,Determining product and service requirements,1,,0,1,380
8.2.3,8.2,clause,Reviewing product and service requirements,1,R,0,1,390
8.2.4,8.2,clause,Changes to product and service requirements,1,R,0,1,400
8.3,8,clause,Design and development,1,,0,0,410
8.3.1,8.3,clause,Design and development - general,1,,0,1,420
8.3.2,8.3,clause,Planning design and development,1,R,0,1,430
8.3.3,8.3,clause,Design and development inputs,1,R,0,1,440
8.3.4,8.3,clause,Design and development controls,1,R,0,1,450
8.3.5,8.3,clause,Design and development outputs,1,R,0,1,460
8.3.6,8.3,clause,Design and development changes,1,R,0,1,470
8.4,8,clause,"Control of externally provided processes, products and services",1,,0,0,480
8.4.1,8.4,clause,External provision - general,1,R,0,1,490
8.4.2,8.4,clause,Type and extent of control over external provision,1,,0,1,500
8.4.3,8.4,clause,Information given to external providers,1,,0,1,510
8.5,8,clause,Production and service provision,1,,0,0,520
8.5.1,8.5,clause,Controlling production and service provision,1,M,0,1,530
8.5.2,8.5,clause,Identification and traceability,1,R,0,1,540
8.5.3,8.5,clause,Property of customers or external providers,1,R,0,1,550
8.5.4,8.5,clause,Preservation,1,,0,1,560
8.5.5,8.5,clause,Activities after delivery,1,,0,1,570
8.5.6,8.5,clause,Controlling changes in production and service provision,1,R,0,1,580
8.6,8,clause,Release of products and services,1,R,0,1,590
8.7,8,clause,Controlling nonconforming outputs,1,R,0,1,600
9,,clause,Performance evaluation,1,,0,0,610
9.1,9,clause,"Monitoring, measurement, analysis and evaluation",1,,0,0,620
9.1.1,9.1,clause,Monitoring and measurement - general,1,R,0,1,630
9.1.2,9.1,clause,Customer satisfaction,1,,0,1,640
9.1.3,9.1,clause,Analysis and evaluation,1,,0,1,650
9.2,9,clause,Internal audit,1,,0,0,660
9.2.1,9.2,clause,Internal audit - general,1,,0,1,670
9.2.2,9.2,clause,Internal audit programme,1,R,0,1,680
9.3,9,clause,Management review,1,,0,0,690
9.3.1,9.3,clause,Management review - general,1,,0,1,700
9.3.2,9.3,clause,Inputs to management review,1,,0,1,710
9.3.3,9.3,clause,Results of management review,1,R,0,1,720
10,,clause,Improvement,1,,0,0,730
10.1,10,clause,Continual improvement,1,,0,1,740
10.2,10,clause,Nonconformity and corrective action,1,R,0,1,750
```

### A.5 ISO/IEC 42001:2023 clauses and Annex A (38 controls)

Clauses from the table of contents of the public preview; Annex A identifiers cross-checked against two public lists. Numbering starts at `.2` inside each group because the first sub-clause of each group in the standard states the objective, not a control.

File `requirements_ISO42001_2023.csv`:

```csv
req_key,parent_key,kind,title,is_paraphrase,doc_info,soa_line,auditable,position
4,,clause,Context of the organisation,1,,0,0,10
4.1,4,clause,Understanding the organisation and its context,1,,0,1,20
4.2,4,clause,Needs and expectations of interested parties,1,,0,1,30
4.3,4,clause,Scope of the AI management system,1,M,0,1,40
4.4,4,clause,The AI management system and its processes,1,,0,1,50
5,,clause,Leadership,1,,0,0,60
5.1,5,clause,Leadership and commitment,1,,0,1,70
5.2,5,clause,AI policy,1,M,0,1,80
5.3,5,clause,"Roles, responsibilities and authorities",1,,0,1,90
6,,clause,Planning,1,,0,0,100
6.1,6,clause,Actions to address risks and opportunities,1,,0,0,110
6.1.1,6.1,clause,Risks and opportunities - general,1,,0,1,120
6.1.2,6.1,clause,AI risk assessment process,1,R,0,1,130
6.1.3,6.1,clause,AI risk treatment process and SoA,1,MR,0,1,140
6.1.4,6.1,clause,AI system impact assessment process,1,R,0,1,150
6.2,6,clause,AI objectives and plans,1,MR,0,1,160
6.3,6,clause,Planning of changes,1,,0,1,170
7,,clause,Support,1,,0,0,180
7.1,7,clause,Resources,1,,0,1,190
7.2,7,clause,Competence,1,R,0,1,200
7.3,7,clause,Awareness,1,,0,1,210
7.4,7,clause,Communication,1,,0,1,220
7.5,7,clause,Documented information,1,,0,0,230
7.5.1,7.5,clause,Documented information - general,1,M,0,1,240
7.5.2,7.5,clause,Creating and updating documented information,1,,0,1,250
7.5.3,7.5,clause,Controlling documented information,1,,0,1,260
8,,clause,Operation,1,,0,0,270
8.1,8,clause,Operational planning and control,1,R,0,1,280
8.2,8,clause,Performing AI risk assessments,1,R,0,1,290
8.3,8,clause,Implementing AI risk treatment,1,R,0,1,300
8.4,8,clause,Performing AI system impact assessments,1,R,0,1,310
9,,clause,Performance evaluation,1,,0,0,320
9.1,9,clause,"Monitoring, measurement, analysis and evaluation",1,R,0,1,330
9.2,9,clause,Internal audit,1,,0,0,340
9.2.1,9.2,clause,Internal audit - general,1,,0,1,350
9.2.2,9.2,clause,Internal audit programme,1,R,0,1,360
9.3,9,clause,Management review,1,,0,0,370
9.3.1,9.3,clause,Management review - general,1,,0,1,380
9.3.2,9.3,clause,Inputs to management review,1,,0,1,390
9.3.3,9.3,clause,Results of management review,1,R,0,1,400
10,,clause,Improvement,1,,0,0,410
10.1,10,clause,Continual improvement,1,,0,1,420
10.2,10,clause,Nonconformity and corrective action,1,R,0,1,430
A,,control_group,Annex A reference control objectives and controls,1,,0,0,1000
A.2,A,control_group,Policies related to AI,1,,0,0,1010
A.2.2,A.2,control,AI policy,1,,1,1,1020
A.2.3,A.2,control,Alignment of the AI policy with other policies,1,,1,1,1030
A.2.4,A.2,control,Reviewing the AI policy,1,,1,1,1040
A.3,A,control_group,Internal organisation,1,,0,0,1050
A.3.2,A.3,control,AI roles and responsibilities,1,,1,1,1060
A.3.3,A.3,control,Reporting concerns,1,,1,1,1070
A.4,A,control_group,Resources for AI systems,1,,0,0,1080
A.4.2,A.4,control,Documenting resources,1,,1,1,1090
A.4.3,A.4,control,Data resources,1,,1,1,1100
A.4.4,A.4,control,Tooling resources,1,,1,1,1110
A.4.5,A.4,control,System and computing resources,1,,1,1,1120
A.4.6,A.4,control,Human resources,1,,1,1,1130
A.5,A,control_group,Assessing impacts of AI systems,1,,0,0,1140
A.5.2,A.5,control,Impact assessment process,1,,1,1,1150
A.5.3,A.5,control,Documenting impact assessments,1,,1,1,1160
A.5.4,A.5,control,Impact on individuals or groups,1,,1,1,1170
A.5.5,A.5,control,Societal impact,1,,1,1,1180
A.6,A,control_group,AI system life cycle,1,,0,0,1190
A.6.1,A.6,control_group,Guidance for AI system development,1,,0,0,1200
A.6.1.2,A.6.1,control,Objectives for responsible development,1,,1,1,1210
A.6.1.3,A.6.1,control,Processes for responsible design and development,1,,1,1,1220
A.6.2,A.6,control_group,AI system life cycle stages,1,,0,0,1230
A.6.2.2,A.6.2,control,Requirements and specification,1,,1,1,1240
A.6.2.3,A.6.2,control,Documenting design and development,1,,1,1,1250
A.6.2.4,A.6.2,control,Verification and validation,1,,1,1,1260
A.6.2.5,A.6.2,control,Deployment,1,,1,1,1270
A.6.2.6,A.6.2,control,Operation and monitoring,1,,1,1,1280
A.6.2.7,A.6.2,control,Technical documentation,1,,1,1,1290
A.6.2.8,A.6.2,control,Recording event logs,1,,1,1,1300
A.7,A,control_group,Data for AI systems,1,,0,0,1310
A.7.2,A.7,control,Data for development and enhancement,1,,1,1,1320
A.7.3,A.7,control,Acquiring data,1,,1,1,1330
A.7.4,A.7,control,Data quality,1,,1,1,1340
A.7.5,A.7,control,Data provenance,1,,1,1,1350
A.7.6,A.7,control,Data preparation,1,,1,1,1360
A.8,A,control_group,Information for interested parties,1,,0,0,1370
A.8.2,A.8,control,System documentation and information for users,1,,1,1,1380
A.8.3,A.8,control,External reporting,1,,1,1,1390
A.8.4,A.8,control,Communicating incidents,1,,1,1,1400
A.8.5,A.8,control,Information for interested parties,1,,1,1,1410
A.9,A,control_group,Use of AI systems,1,,0,0,1420
A.9.2,A.9,control,Processes for responsible use,1,,1,1,1430
A.9.3,A.9,control,Objectives for responsible use,1,,1,1,1440
A.9.4,A.9,control,Intended use,1,,1,1,1450
A.10,A,control_group,Third-party and customer relationships,1,,0,0,1460
A.10.2,A.10,control,Allocating responsibilities,1,,1,1,1470
A.10.3,A.10,control,Suppliers,1,,1,1,1480
A.10.4,A.10,control,Customers,1,,1,1,1490
```

### A.6 Mapping to the HS and between standards

Rows with `source = HS structure` map each clause to the HS clause of the same topic. Rows with `source = BeezNest judgement (optional)` are `related` links between controls of different standards; they are optional, are a starting point only, and can be removed without consequence.

File `mapping.csv`:

```csv
from_standard,from_edition,from_key,to_standard,to_edition,to_key,map_type,note,source
ISO27001,2022,4,HS,2022,4,equivalent,,HS structure
ISO27001,2022,4.1,HS,2022,4.1,equivalent,,HS structure
ISO27001,2022,4.2,HS,2022,4.2,equivalent,,HS structure
ISO27001,2022,4.3,HS,2022,4.3,equivalent,,HS structure
ISO27001,2022,4.4,HS,2022,4.4,equivalent,,HS structure
ISO27001,2022,5,HS,2022,5,equivalent,,HS structure
ISO27001,2022,5.1,HS,2022,5.1,equivalent,,HS structure
ISO27001,2022,5.2,HS,2022,5.2,equivalent,,HS structure
ISO27001,2022,5.3,HS,2022,5.3,equivalent,,HS structure
ISO27001,2022,6,HS,2022,6,equivalent,,HS structure
ISO27001,2022,6.1,HS,2022,6.1,equivalent,,HS structure
ISO27001,2022,6.1.1,HS,2022,6.1,split,General part of 6.1,HS structure
ISO27001,2022,6.1.2,HS,2022,6.1,extends,"Information security risk assessment, specific to ISO/IEC 27001",HS structure
ISO27001,2022,6.1.3,HS,2022,6.1,extends,"Risk treatment and SoA, specific to ISO/IEC 27001",HS structure
ISO27001,2022,6.2,HS,2022,6.2,equivalent,,HS structure
ISO27001,2022,6.3,HS,2022,6.3,equivalent,,HS structure
ISO27001,2022,7,HS,2022,7,equivalent,,HS structure
ISO27001,2022,7.1,HS,2022,7.1,equivalent,,HS structure
ISO27001,2022,7.2,HS,2022,7.2,equivalent,,HS structure
ISO27001,2022,7.3,HS,2022,7.3,equivalent,,HS structure
ISO27001,2022,7.4,HS,2022,7.4,equivalent,,HS structure
ISO27001,2022,7.5,HS,2022,7.5,equivalent,,HS structure
ISO27001,2022,7.5.1,HS,2022,7.5.1,equivalent,,HS structure
ISO27001,2022,7.5.2,HS,2022,7.5.2,equivalent,,HS structure
ISO27001,2022,7.5.3,HS,2022,7.5.3,equivalent,,HS structure
ISO27001,2022,8,HS,2022,8,equivalent,,HS structure
ISO27001,2022,8.1,HS,2022,8.1,equivalent,,HS structure
ISO27001,2022,8.2,HS,2022,8.1,extends,Operational risk assessment,HS structure
ISO27001,2022,8.3,HS,2022,8.1,extends,Operational risk treatment,HS structure
ISO27001,2022,9,HS,2022,9,equivalent,,HS structure
ISO27001,2022,9.1,HS,2022,9.1,equivalent,,HS structure
ISO27001,2022,9.2,HS,2022,9.2,equivalent,,HS structure
ISO27001,2022,9.2.1,HS,2022,9.2.1,equivalent,,HS structure
ISO27001,2022,9.2.2,HS,2022,9.2.2,equivalent,,HS structure
ISO27001,2022,9.3,HS,2022,9.3,equivalent,,HS structure
ISO27001,2022,9.3.1,HS,2022,9.3.1,equivalent,,HS structure
ISO27001,2022,9.3.2,HS,2022,9.3.2,equivalent,,HS structure
ISO27001,2022,9.3.3,HS,2022,9.3.3,equivalent,,HS structure
ISO27001,2022,10,HS,2022,10,equivalent,,HS structure
ISO27001,2022,10.1,HS,2022,10.1,equivalent,,HS structure
ISO27001,2022,10.2,HS,2022,10.2,equivalent,,HS structure
ISO9001,2026,4,HS,2022,4,equivalent,,HS structure
ISO9001,2026,4.1,HS,2022,4.1,equivalent,,HS structure
ISO9001,2026,4.2,HS,2022,4.2,equivalent,,HS structure
ISO9001,2026,4.3,HS,2022,4.3,equivalent,,HS structure
ISO9001,2026,4.4,HS,2022,4.4,equivalent,,HS structure
ISO9001,2026,5,HS,2022,5,equivalent,,HS structure
ISO9001,2026,5.1,HS,2022,5.1,equivalent,,HS structure
ISO9001,2026,5.1.1,HS,2022,5.1,split,,HS structure
ISO9001,2026,5.1.2,HS,2022,5.1,extends,Customer focus,HS structure
ISO9001,2026,5.2,HS,2022,5.2,equivalent,,HS structure
ISO9001,2026,5.3,HS,2022,5.3,equivalent,,HS structure
ISO9001,2026,6,HS,2022,6,equivalent,,HS structure
ISO9001,2026,6.1,HS,2022,6.1,equivalent,,HS structure
ISO9001,2026,6.1.1,HS,2022,6.1,split,,HS structure
ISO9001,2026,6.1.2,HS,2022,6.1,split,,HS structure
ISO9001,2026,6.1.3,HS,2022,6.1,split,,HS structure
ISO9001,2026,6.2,HS,2022,6.2,equivalent,,HS structure
ISO9001,2026,6.3,HS,2022,6.3,equivalent,,HS structure
ISO9001,2026,7,HS,2022,7,equivalent,,HS structure
ISO9001,2026,7.1,HS,2022,7.1,equivalent,,HS structure
ISO9001,2026,7.1.1,HS,2022,7.1,split,,HS structure
ISO9001,2026,7.1.2,HS,2022,7.1,extends,,HS structure
ISO9001,2026,7.1.3,HS,2022,7.1,extends,,HS structure
ISO9001,2026,7.1.4,HS,2022,7.1,extends,,HS structure
ISO9001,2026,7.1.5,HS,2022,7.1,extends,,HS structure
ISO9001,2026,7.1.6,HS,2022,7.1,extends,,HS structure
ISO9001,2026,7.2,HS,2022,7.2,equivalent,,HS structure
ISO9001,2026,7.3,HS,2022,7.3,equivalent,,HS structure
ISO9001,2026,7.4,HS,2022,7.4,equivalent,,HS structure
ISO9001,2026,7.5,HS,2022,7.5,equivalent,,HS structure
ISO9001,2026,7.5.1,HS,2022,7.5.1,equivalent,,HS structure
ISO9001,2026,7.5.2,HS,2022,7.5.2,equivalent,,HS structure
ISO9001,2026,7.5.3,HS,2022,7.5.3,equivalent,,HS structure
ISO9001,2026,8,HS,2022,8,equivalent,,HS structure
ISO9001,2026,8.1,HS,2022,8.1,equivalent,,HS structure
ISO9001,2026,8.2,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.2.1,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.2.2,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.2.3,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.2.4,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.1,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.2,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.3,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.4,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.5,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.3.6,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.4,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.4.1,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.4.2,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.4.3,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.1,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.2,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.3,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.4,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.5,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.5.6,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.6,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,8.7,HS,2022,8.1,extends,Quality-specific operational requirement,HS structure
ISO9001,2026,9,HS,2022,9,equivalent,,HS structure
ISO9001,2026,9.1,HS,2022,9.1,equivalent,,HS structure
ISO9001,2026,9.1.1,HS,2022,9.1,split,,HS structure
ISO9001,2026,9.1.2,HS,2022,9.1,extends,Customer satisfaction,HS structure
ISO9001,2026,9.1.3,HS,2022,9.1,split,,HS structure
ISO9001,2026,9.2,HS,2022,9.2,equivalent,,HS structure
ISO9001,2026,9.2.1,HS,2022,9.2.1,equivalent,,HS structure
ISO9001,2026,9.2.2,HS,2022,9.2.2,equivalent,,HS structure
ISO9001,2026,9.3,HS,2022,9.3,equivalent,,HS structure
ISO9001,2026,9.3.1,HS,2022,9.3.1,equivalent,,HS structure
ISO9001,2026,9.3.2,HS,2022,9.3.2,equivalent,,HS structure
ISO9001,2026,9.3.3,HS,2022,9.3.3,equivalent,,HS structure
ISO9001,2026,10,HS,2022,10,equivalent,,HS structure
ISO9001,2026,10.1,HS,2022,10.1,equivalent,,HS structure
ISO9001,2026,10.2,HS,2022,10.2,equivalent,,HS structure
ISO42001,2023,4,HS,2022,4,equivalent,,HS structure
ISO42001,2023,4.1,HS,2022,4.1,equivalent,,HS structure
ISO42001,2023,4.2,HS,2022,4.2,equivalent,,HS structure
ISO42001,2023,4.3,HS,2022,4.3,equivalent,,HS structure
ISO42001,2023,4.4,HS,2022,4.4,equivalent,,HS structure
ISO42001,2023,5,HS,2022,5,equivalent,,HS structure
ISO42001,2023,5.1,HS,2022,5.1,equivalent,,HS structure
ISO42001,2023,5.2,HS,2022,5.2,equivalent,,HS structure
ISO42001,2023,5.3,HS,2022,5.3,equivalent,,HS structure
ISO42001,2023,6,HS,2022,6,equivalent,,HS structure
ISO42001,2023,6.1,HS,2022,6.1,equivalent,,HS structure
ISO42001,2023,6.1.1,HS,2022,6.1,split,General part of 6.1,HS structure
ISO42001,2023,6.1.2,HS,2022,6.1,extends,AI risk assessment,HS structure
ISO42001,2023,6.1.3,HS,2022,6.1,extends,AI risk treatment and SoA,HS structure
ISO42001,2023,6.1.4,HS,2022,6.1,extends,AI system impact assessment,HS structure
ISO42001,2023,6.2,HS,2022,6.2,equivalent,,HS structure
ISO42001,2023,6.3,HS,2022,6.3,equivalent,,HS structure
ISO42001,2023,7,HS,2022,7,equivalent,,HS structure
ISO42001,2023,7.1,HS,2022,7.1,equivalent,,HS structure
ISO42001,2023,7.2,HS,2022,7.2,equivalent,,HS structure
ISO42001,2023,7.3,HS,2022,7.3,equivalent,,HS structure
ISO42001,2023,7.4,HS,2022,7.4,equivalent,,HS structure
ISO42001,2023,7.5,HS,2022,7.5,equivalent,,HS structure
ISO42001,2023,7.5.1,HS,2022,7.5.1,equivalent,,HS structure
ISO42001,2023,7.5.2,HS,2022,7.5.2,equivalent,,HS structure
ISO42001,2023,7.5.3,HS,2022,7.5.3,equivalent,,HS structure
ISO42001,2023,8,HS,2022,8,equivalent,,HS structure
ISO42001,2023,8.1,HS,2022,8.1,equivalent,,HS structure
ISO42001,2023,8.2,HS,2022,8.1,extends,Operational AI risk assessment,HS structure
ISO42001,2023,8.3,HS,2022,8.1,extends,Operational AI risk treatment,HS structure
ISO42001,2023,8.4,HS,2022,8.1,extends,Operational AI system impact assessment,HS structure
ISO42001,2023,9,HS,2022,9,equivalent,,HS structure
ISO42001,2023,9.1,HS,2022,9.1,equivalent,,HS structure
ISO42001,2023,9.2,HS,2022,9.2,equivalent,,HS structure
ISO42001,2023,9.2.1,HS,2022,9.2.1,equivalent,,HS structure
ISO42001,2023,9.2.2,HS,2022,9.2.2,equivalent,,HS structure
ISO42001,2023,9.3,HS,2022,9.3,equivalent,,HS structure
ISO42001,2023,9.3.1,HS,2022,9.3.1,equivalent,,HS structure
ISO42001,2023,9.3.2,HS,2022,9.3.2,equivalent,,HS structure
ISO42001,2023,9.3.3,HS,2022,9.3.3,equivalent,,HS structure
ISO42001,2023,10,HS,2022,10,equivalent,,HS structure
ISO42001,2023,10.1,HS,2022,10.1,equivalent,,HS structure
ISO42001,2023,10.2,HS,2022,10.2,equivalent,,HS structure
ISO27001,2022,A.5.1,ISO42001,2023,A.2.2,related,Policies,BeezNest judgement (optional)
ISO27001,2022,A.5.2,ISO42001,2023,A.3.2,related,Roles,BeezNest judgement (optional)
ISO27001,2022,A.6.8,ISO42001,2023,A.3.3,related,Reporting,BeezNest judgement (optional)
ISO27001,2022,A.5.9,ISO42001,2023,A.4.2,related,Inventory of resources,BeezNest judgement (optional)
ISO27001,2022,A.5.19,ISO42001,2023,A.10.3,related,Suppliers,BeezNest judgement (optional)
ISO27001,2022,A.5.20,ISO42001,2023,A.10.2,related,Responsibilities in agreements,BeezNest judgement (optional)
ISO27001,2022,A.5.24,ISO42001,2023,A.8.4,related,Incidents,BeezNest judgement (optional)
ISO27001,2022,A.6.3,ISO42001,2023,A.4.6,related,People and competence,BeezNest judgement (optional)
ISO27001,2022,A.8.15,ISO42001,2023,A.6.2.8,related,Logging,BeezNest judgement (optional)
ISO27001,2022,A.8.25,ISO42001,2023,A.6.1.3,related,Development life cycle,BeezNest judgement (optional)
ISO27001,2022,A.8.29,ISO42001,2023,A.6.2.4,related,Testing and validation,BeezNest judgement (optional)
ISO27001,2022,A.5.34,ISO42001,2023,A.5.4,related,Impact on individuals,BeezNest judgement (optional)
ISO27001,2022,A.5.19,ISO9001,2026,8.4.1,related,External providers,BeezNest judgement (optional)
ISO27001,2022,A.8.32,ISO9001,2026,8.5.6,related,Changes,BeezNest judgement (optional)
ISO27001,2022,A.5.31,ISO9001,2026,8.2.2,related,Legal requirements for products and services,BeezNest judgement (optional)
```

### A.7 Default evidence mapping per object type

These rows drive the computed evidence links of section 5.2. They restate the "Clauses evidenced" paragraphs of section 6 in machine-readable form.

File `objtype_requirement.csv`:

```csv
object_type,standard,edition,req_key,note
icms_issue,ISO27001,2022,4.1,
icms_party,ISO27001,2022,4.2,
icms_scope,ISO27001,2022,4.3,
icms_process,ISO27001,2022,4.4,
icms_process,ISO27001,2022,8.1,
icms_doc,ISO27001,2022,7.5.1,
icms_doc,ISO27001,2022,7.5.2,
icms_doc,ISO27001,2022,7.5.3,
icms_doc,ISO27001,2022,5.2,
icms_risk,ISO27001,2022,6.1.1,
icms_objective,ISO27001,2022,6.2,
icms_measurement,ISO27001,2022,9.1,
icms_auditprog,ISO27001,2022,9.2.2,
icms_audit,ISO27001,2022,9.2.1,
icms_audit,ISO27001,2022,9.2.2,
icms_finding,ISO27001,2022,9.2.2,
icms_nc,ISO27001,2022,10.2,
icms_action,ISO27001,2022,10.1,
icms_action,ISO27001,2022,10.2,
icms_mreview,ISO27001,2022,9.3.1,
icms_mreview,ISO27001,2022,9.3.2,
icms_mreview,ISO27001,2022,9.3.3,
icms_role,ISO27001,2022,5.3,
icms_competence,ISO27001,2022,7.2,
icms_training,ISO27001,2022,7.2,
icms_training,ISO27001,2022,7.3,
icms_change,ISO27001,2022,6.3,
icms_legal,ISO27001,2022,4.2,
icms_issue,ISO9001,2026,4.1,
icms_party,ISO9001,2026,4.2,
icms_scope,ISO9001,2026,4.3,
icms_process,ISO9001,2026,4.4,
icms_process,ISO9001,2026,8.1,
icms_doc,ISO9001,2026,7.5.1,
icms_doc,ISO9001,2026,7.5.2,
icms_doc,ISO9001,2026,7.5.3,
icms_doc,ISO9001,2026,5.2,
icms_risk,ISO9001,2026,6.1,
icms_objective,ISO9001,2026,6.2,
icms_measurement,ISO9001,2026,9.1.1,
icms_measurement,ISO9001,2026,9.1.3,
icms_auditprog,ISO9001,2026,9.2.2,
icms_audit,ISO9001,2026,9.2.1,
icms_audit,ISO9001,2026,9.2.2,
icms_finding,ISO9001,2026,9.2.2,
icms_nc,ISO9001,2026,10.2,
icms_action,ISO9001,2026,10.1,
icms_action,ISO9001,2026,10.2,
icms_mreview,ISO9001,2026,9.3.1,
icms_mreview,ISO9001,2026,9.3.2,
icms_mreview,ISO9001,2026,9.3.3,
icms_role,ISO9001,2026,5.3,
icms_competence,ISO9001,2026,7.2,
icms_training,ISO9001,2026,7.2,
icms_training,ISO9001,2026,7.3,
icms_change,ISO9001,2026,6.3,
icms_legal,ISO9001,2026,4.2,
icms_issue,ISO42001,2023,4.1,
icms_party,ISO42001,2023,4.2,
icms_scope,ISO42001,2023,4.3,
icms_process,ISO42001,2023,4.4,
icms_process,ISO42001,2023,8.1,
icms_doc,ISO42001,2023,7.5.1,
icms_doc,ISO42001,2023,7.5.2,
icms_doc,ISO42001,2023,7.5.3,
icms_doc,ISO42001,2023,5.2,
icms_risk,ISO42001,2023,6.1.1,
icms_objective,ISO42001,2023,6.2,
icms_measurement,ISO42001,2023,9.1,
icms_auditprog,ISO42001,2023,9.2.2,
icms_audit,ISO42001,2023,9.2.1,
icms_audit,ISO42001,2023,9.2.2,
icms_finding,ISO42001,2023,9.2.2,
icms_nc,ISO42001,2023,10.2,
icms_action,ISO42001,2023,10.1,
icms_action,ISO42001,2023,10.2,
icms_mreview,ISO42001,2023,9.3.1,
icms_mreview,ISO42001,2023,9.3.2,
icms_mreview,ISO42001,2023,9.3.3,
icms_role,ISO42001,2023,5.3,
icms_competence,ISO42001,2023,7.2,
icms_training,ISO42001,2023,7.2,
icms_training,ISO42001,2023,7.3,
icms_change,ISO42001,2023,6.3,
icms_legal,ISO42001,2023,4.2,
icms_risk,ISO27001,2022,6.1.2,
icms_risk,ISO27001,2022,8.2,
icms_rtp,ISO27001,2022,6.1.3,
icms_rtp,ISO27001,2022,8.3,
icms_soa,ISO27001,2022,6.1.3,
icms_doc,ISO27001,2022,A.5.1,
icms_doc,ISO27001,2022,A.5.37,
icms_asset,ISO27001,2022,A.5.9,
icms_asset,ISO27001,2022,A.5.10,
icms_asset,ISO27001,2022,A.5.11,
icms_asset,ISO27001,2022,A.5.12,
icms_training,ISO27001,2022,A.6.3,
icms_competence,ISO27001,2022,A.6.1,
icms_competence,ISO27001,2022,A.6.2,
icms_competence,ISO27001,2022,A.6.5,
icms_competence,ISO27001,2022,A.6.6,
icms_supplier,ISO27001,2022,A.5.19,
icms_supplier,ISO27001,2022,A.5.20,
icms_supplier,ISO27001,2022,A.5.21,
icms_supplier,ISO27001,2022,A.5.22,
icms_supplier,ISO27001,2022,A.5.23,
icms_supplier,ISO27001,2022,8.1,
icms_incident,ISO27001,2022,A.5.24,
icms_incident,ISO27001,2022,A.5.25,
icms_incident,ISO27001,2022,A.5.26,
icms_incident,ISO27001,2022,A.5.27,
icms_incident,ISO27001,2022,A.5.28,
icms_incident,ISO27001,2022,A.6.8,
icms_legal,ISO27001,2022,A.5.31,
icms_legal,ISO27001,2022,A.5.32,
icms_legal,ISO27001,2022,A.5.34,
icms_audit,ISO27001,2022,A.5.35,Only when performed by an independent auditor
icms_risk,ISO9001,2026,6.1.1,
icms_risk,ISO9001,2026,6.1.2,
icms_risk,ISO9001,2026,6.1.3,
icms_supplier,ISO9001,2026,8.4.1,
icms_supplier,ISO9001,2026,8.4.2,
icms_supplier,ISO9001,2026,8.4.3,
icms_nc,ISO9001,2026,8.7,When the source is a product or service
icms_measurement,ISO9001,2026,9.1.2,Customer satisfaction measurements
icms_legal,ISO9001,2026,8.2.2,
icms_change,ISO9001,2026,8.5.6,Type operational only
icms_risk,ISO42001,2023,6.1.2,
icms_risk,ISO42001,2023,8.2,
icms_rtp,ISO42001,2023,6.1.3,
icms_rtp,ISO42001,2023,8.3,
icms_soa,ISO42001,2023,6.1.3,
icms_aiia,ISO42001,2023,6.1.4,
icms_aiia,ISO42001,2023,8.4,
icms_aiia,ISO42001,2023,A.5.2,
icms_aiia,ISO42001,2023,A.5.3,
icms_aiia,ISO42001,2023,A.5.4,
icms_aiia,ISO42001,2023,A.5.5,
icms_aisystem,ISO42001,2023,4.1,
icms_aisystem,ISO42001,2023,A.4.2,
icms_aisystem,ISO42001,2023,A.6.2.2,
icms_aisystem,ISO42001,2023,A.6.2.7,
icms_aisystem,ISO42001,2023,A.9.4,
icms_doc,ISO42001,2023,A.2.2,
icms_doc,ISO42001,2023,A.2.3,
icms_doc,ISO42001,2023,A.2.4,
icms_role,ISO42001,2023,A.3.2,
icms_competence,ISO42001,2023,A.4.6,
icms_supplier,ISO42001,2023,A.10.2,
icms_supplier,ISO42001,2023,A.10.3,
icms_incident,ISO42001,2023,A.8.4,
icms_legal,ISO42001,2023,A.10.4,
```

### A.8 Management review inputs

The ten common rows follow the HS input list as paraphrased in section 6.12. Rows marked "BeezNest choice" are not requirements of the standard; they are inputs BeezNest wants on the agenda. The ISO 9001 rows follow the public summaries cited in section 6.12. Inputs with the same `input_code` appear once in a combined review, with every standard that asks for them.

File `mr_inputs.csv`:

```csv
standard,edition,req_key,input_code,label,data_source,position
ISO27001,2022,9.3.2,prev_actions,Status of actions from previous reviews,prev_actions,10
ISO27001,2022,9.3.2,issues_changes,Changes in external and internal issues,issues_changes,20
ISO27001,2022,9.3.2,parties_changes,Changes in needs and expectations of interested parties,parties_changes,30
ISO27001,2022,9.3.2,nc_trends,Nonconformities and corrective actions,nc_trends,40
ISO27001,2022,9.3.2,monitoring_results,Monitoring and measurement results,monitoring_results,50
ISO27001,2022,9.3.2,audit_results,Audit results,audit_results,60
ISO27001,2022,9.3.2,objectives_status,Extent to which objectives are met,objectives_status,70
ISO27001,2022,9.3.2,party_feedback,Feedback from interested parties,party_feedback,80
ISO27001,2022,9.3.2,risk_status,Risks and status of their treatment,risk_status,90
ISO27001,2022,9.3.2,opportunities,Opportunities for continual improvement,opportunities,100
ISO27001,2022,9.3.2,incidents,Information security incidents (BeezNest choice; supports feedback on performance),incidents,110
ISO27001,2022,9.3.2,soa_status,SoA implementation status (BeezNest choice),soa_status,120
ISO9001,2026,9.3.2,prev_actions,Status of actions from previous reviews,prev_actions,10
ISO9001,2026,9.3.2,issues_changes,Changes in external and internal issues,issues_changes,20
ISO9001,2026,9.3.2,parties_changes,Changes in needs and expectations of interested parties,parties_changes,30
ISO9001,2026,9.3.2,nc_trends,Nonconformities and corrective actions,nc_trends,40
ISO9001,2026,9.3.2,monitoring_results,Monitoring and measurement results,monitoring_results,50
ISO9001,2026,9.3.2,audit_results,Audit results,audit_results,60
ISO9001,2026,9.3.2,objectives_status,Extent to which objectives are met,objectives_status,70
ISO9001,2026,9.3.2,party_feedback,Feedback from interested parties,party_feedback,80
ISO9001,2026,9.3.2,risk_status,Risks and status of their treatment,risk_status,90
ISO9001,2026,9.3.2,opportunities,Opportunities for continual improvement,opportunities,100
ISO9001,2026,9.3.2,customer_satisfaction,Customer satisfaction and feedback,party_feedback,110
ISO9001,2026,9.3.2,process_performance,Process performance and conformity of products and services,monitoring_results,120
ISO9001,2026,9.3.2,resources,Adequacy of resources,resources,130
ISO9001,2026,9.3.2,supplier_performance,Performance of external providers,supplier_performance,140
ISO9001,2026,9.3.2,risk_actions_effect,Effectiveness of actions on risks,risk_status,150
ISO9001,2026,9.3.2,opportunity_actions_effect,Effectiveness of actions on opportunities,opportunities,160
ISO42001,2023,9.3.2,prev_actions,Status of actions from previous reviews,prev_actions,10
ISO42001,2023,9.3.2,issues_changes,Changes in external and internal issues,issues_changes,20
ISO42001,2023,9.3.2,parties_changes,Changes in needs and expectations of interested parties,parties_changes,30
ISO42001,2023,9.3.2,nc_trends,Nonconformities and corrective actions,nc_trends,40
ISO42001,2023,9.3.2,monitoring_results,Monitoring and measurement results,monitoring_results,50
ISO42001,2023,9.3.2,audit_results,Audit results,audit_results,60
ISO42001,2023,9.3.2,objectives_status,Extent to which objectives are met,objectives_status,70
ISO42001,2023,9.3.2,party_feedback,Feedback from interested parties,party_feedback,80
ISO42001,2023,9.3.2,risk_status,Risks and status of their treatment,risk_status,90
ISO42001,2023,9.3.2,opportunities,Opportunities for continual improvement,opportunities,100
ISO42001,2023,9.3.2,ai_systems,AI systems and impact assessments (BeezNest choice),ai_systems,110
```

*End of specification.*
