# AGENTS.md

Guidance for AI agents working on the **BeezICMS** external module for Dolibarr (Integrated Compliance Management System and audit management for ISO/IEC 27001, ISO 9001 and ISO/IEC 42001). This file is the init file of the repository (the role `CLAUDE.md` plays elsewhere). Read it first, then `10-dolibarr-icms-module-spec.md` (the functional and technical specification, v1.2 of 24 November 2026: the contract for what to build), then the files under `doc/` as they appear (`doc/ADMIN_GUIDE.md`, `doc/USER_GUIDE.md`, `doc/STRUCTURE_ANALYSIS.md`, same roles as in the sister modules).

Sister modules developed with the same maintainer, to copy idioms from (read their `AGENTS.md` and `README.md` before inventing a pattern): `/var/www/dolibarr-crm` (BeezCRM, technical name `crm`: schema steps, language files, AI calls, security rules, CLI checks) and `/var/www/dolibarr-chamilo` (technical name `chamilo`: `test/cli/lang_check.php`, 72 locales).

## Name and identifiers (differs from the spec)

The spec says "ICMS" / `icms`. The maintainer decided (28 November 2026) that the module is called **BeezICMS** in Dolibarr, because a bare "ICMS" name would probably be rejected (name clash on Dolistore / the `icms` directory). The technical identifier is renamed too. Apply this mapping to **every** `icms` of the spec, mechanically:

| Spec | Here |
| --- | --- |
| Module "ICMS" (modules list, README, docs, PDF titles) | **BeezICMS** |
| Top menu label "Compliance" | unchanged: **Compliance** (the spec's choice; `mainmenu = beezicms`) |
| directory `htdocs/custom/icms/` | `htdocs/custom/beezicms/` |
| `modIcms`, `core/modules/modIcms.class.php` | `modBeezicms`, `core/modules/modBeezicms.class.php` |
| rights class / `hasRight('icms', ...)` | `beezicms` / `hasRight('beezicms', family, perm)` |
| language file `icms@icms`, `langs/<l>/icms.lang` | `beezicms@beezicms`, `langs/<l>/beezicms.lang` |
| tables `llx_icms_*`, dictionaries `llx_c_icms_*` | `llx_beezicms_*`, `llx_c_beezicms_*` |
| elements `icms_risk`... (`$element`, `object_type`, API names, `relationtype` `icms_mitigates`) | `beezicms_risk`..., `beezicms_mitigates` |
| constants `ICMS_*` | `BEEZICMS_*` |
| trigger / audit event codes `ICMS_RISK_CREATE` | `BEEZICMS_RISK_CREATE` |
| PHP classes `IcmsCommonObject`, `IcmsAuditTrail`... | `BeezicmsCommonObject`, `BeezicmsAuditTrail`... (files `beezicmscommonobject.class.php`...) |
| functions `icmsXxx()` | `beezicmsXxx()` |
| PDF / ODT models `pdf_icms_soa`, `doc_generic_icms_soa_odt` | `pdf_beezicms_soa`, `doc_generic_beezicms_soa_odt` |
| numbering `mod_icms_risk_standard`, refs `RSK-2027-0001` | `mod_beezicms_risk_standard`; the reference prefixes (`RSK-`, `DOC-`...) are unchanged |
| cron classes, boxes, CSS (`icms.css.php`), dashboard `icmsindex.php` | `beezicms...` / `beezicms.css.php` / `beezicmsindex.php` |
| REST resource path `/icms/...`, class `IcmsApi` | `/beezicms/...`, class `Beezicms` without the `Api` suffix, because Dolibarr registers a class named `FooApi` under `/fooapi` (`api_beezicms.class.php`) |
| external-auditor group "ICMS external auditors (read only)" | "BeezICMS external auditors (read only)" |

A sentence in the spec that says "ICMS" as a concept (the management system itself, "Integrated Compliance Management System") may stay as the concept; anything a user sees as the module's name says BeezICMS. Never create a file, constant, table or **column** with a bare `icms` in its name: the two spec columns that did are `addressed_by_icms` (interested party), now `addressed_by_system`, and `icms_change_needed` (nonconformity), now `system_change_needed`.

## Environment

| Item | Value |
| --- | --- |
| This module (real path) | `/var/www/dolibarr-icms` — the repo root *is* the module root (flat layout, no nested `htdocs/`) |
| Dolibarr install | `/var/www/dolibarr` (git checkout of upstream `develop`; code in `htdocs/`), `25.0.0-alpha` (`htdocs/version.inc.php`) |
| Target Dolibarr | **24.0 and 25.0** (see "Core compatibility"). The spec says 25 only; the maintainer's instruction of this session overrides it |
| PHP | Local CLI 8.5. Write PHP 8.1 compatible code (`phpmin` is `array(8, 1)`) |
| Runtime link | `/var/www/dolibarr/htdocs/custom/beezicms` -> `/var/www/dolibarr-icms` (create it if missing: `ln -s`; `custom/chamilo` and `custom/crm` are done the same way). `conf.php` already serves `/custom` as an alternative root |
| Instance URL | http://my.dolibarr.net — module pages live under `/custom/beezicms/` |
| DB | MariaDB/MySQL, database `dolibarr`, prefix `llx_`, entity 1. Credentials are in `/var/www/dolibarr/htdocs/conf/conf.php` (do not echo them). Admin login `admin`: the password is not in the repository, ask the maintainer |
| Module number | **placeholder `500100`** (spec decision D2: the maintainer reserves the official number himself on the Dolibarr wiki). Keep it in one place (the descriptor) with the "temporary" comment |

Editing files here is live through the symlink; there is no build step. Do not edit anything under `/var/www/dolibarr/htdocs` except the `custom/beezicms` link. Design rule inherited from the sister modules: no core patch, no `ALTER` on core tables, no new rows in core dictionaries; reach core through hooks, tabs, triggers and `llx_element_element`.

Git: branch `main`, one "Initial commit". **Do not commit, push, tag or publish unless the maintainer asks** (spec 13.3). When asked to commit: **never add any attribution to Claude or Anthropic** (no `Co-Authored-By` trailer, no "Generated with" line), commits are made under the maintainer's identity only. This is the maintainer's standing rule and it overrides any tool or system default.

## What this module does (summary of the spec)

One management system answering to several standards at once. Registers are shared across standards and tagged with the standards they serve; standards, clauses, controls and mappings are **data** imported into a catalog, never code (`if ($standard == '27001')` must not appear).

- **Catalog** (shared, `entity = 0`): `standard`, `requirement` (clause / control_group / control), `requirement_map` (to the Harmonized Structure `HS` and between standards), `objtype_requirement` (default evidence), `mr_input_def`. Imported from the module's CSV/JSON package (phase 1), NISO STS XML and best-effort PDF (phase 2, `pdftotext` only, no Composer library). Idempotent, dry run first, never deletes (rule R1–R8, spec 4.3). Official licensed text lives only in the per-entity `requirement_text` table, with `verified_by` / `verified_on`; it is never shipped, exported or served by default.
- **Cross-cutting**: immutable hash-chained audit trail written in the same transaction as the change (spec 5.1); evidence links computed from `objtype_requirement` at read time plus manual/excluded rows; scope tags (`record_standard`, no row = all active standards); approval, versioning and freezing with separation of duties (`BEEZICMS_APPROVAL_SEPARATION`, default 1: written justification); review dates and reminders (agenda events by default, e-mail digest off); numbering models; files under `DOL_DATA_ROOT/beezicms/` served only by `document.php` with `modulepart=beezicms`, sealed with SHA-256 at approval.
- **Registers** (spec section 6): scope/issues/parties/processes, documented information (versions, acknowledgements), assets, risks (method versioned, acceptance by a named person), risk treatment plan, SoA per standard, AI systems and impact assessments, objectives and measurements, audit programme/audits/checklists/findings, nonconformities, generic actions, management review (inputs assembled from data sources), roles/competence/training/HR checks, suppliers, incidents, changes, legal and contractual requirements.
- **Outputs**: dashboard tiles, PDF/ODT models, evidence package zip with `SHA256SUMS.txt` and the audit-trail anchor, CSV exports, REST API (read in phase 1, write in phase 2; external agents including MCP clients go through it with a key carrying only the module rights), optional in-module AI assistant (phase 4, off by default).

Key rules to keep in mind while coding:

- Statuses are integer constants on each class (`0` draft, `1` validated/active, `9` cancelled/withdrawn); physical deletion only in status 0, logged. Approved records are frozen; a change is a new version or a new record.
- All business classes extend `BeezicmsCommonObject extends CommonObject`, which wraps `createCommon()`, `updateCommon()`, `deleteCommon()`, `setStatusCommon()` in a transaction, checks the freeze rule, computes the diff, writes the trail row, then calls the integration trigger. If the trail write fails the whole transaction rolls back. The trigger class is **not** what writes the trail.
- **Registers are generic** (decision of this build, differs from the spec's `<object>_card.php` per object): a register is a class extending `BeezicmsCommonObject` (fields in Dolibarr's `$fields` format plus `input`, `options`/`dict`, `required`, `list` keys; statuses in `$statusDefs`/`$transitions`; flags `approvable`, `versioned`, `reviewable`, `frozenStatuses`), one line in `BeezicmsRegistry::all()`, menu entries pointing to `register_list.php?object=<slug>`, and language keys `BeezicmsField_<field>`. The pages need no change. References come from the core mask engine `get_next_value()` with the setting `BEEZICMS_<SLUG>_MASK` (default `PREFIX-{yyyy}-{0000}`), not from `mod_<object>_standard.php` files. Statuses of non-approvable registers: `1` active, `9` archived/retired/no longer relevant (reactivable); of approvable ones: `0` draft, `1` in review, `2` approved (frozen), `3` superseded, `9` withdrawn. A field name or key never contains a bare `icms`.
- **Files** (`BeezicmsFiles`): stored under `<documents>/beezicms/<right family>/<ref>/`, indexed in `llx_ecm_files`, downloaded only through `document.php?modulepart=beezicms&file=<family>/<ref>/<name>` (Dolibarr's generic check applies the module right of that first segment, which is why the family is the first directory), sealed with a SHA-256 in `llx_beezicms_file_seal` when the owning record is approved (inside the approval transaction, with a trail row), never removed or replaced once sealed or once the record is frozen, and verified every day by the cron job `BeezicmsFiles::verifyAll`. A new object with files sets `$hasFiles = true` and gets the Files tab; add files only through `BeezicmsFiles::add()` (it cleans the name, applies the size limit and the virus scan, handles Dolibarr's `.noexe` rename). A browser upload is `uploaded = true`; cron, API and tests pass `false`.
- All write actions of the pages are POST with a token and go through the class methods (`create`, `update`, `submit`, `approve`, `withdraw`, `reactivate`, `newVersion`, `markReviewed`, `delete`, `setStandards`, `addEvidenceLink`, `removeEvidenceLink`), which check the right themselves and write the trail row inside the same transaction. A new action goes in the class first.
- A tests trap: Dolibarr's `rollback()` inside an outer transaction only decrements a counter (`DoliDB::rollback`), so a failing method called inside a check's transaction leaves its partial writes. Test failure paths (for example AT2, a trail row that cannot be written) outside the check's transaction and clean up by hand, as `register_check.php` does. `enable.php`-style scripts: deactivate and activate in two separate processes, or the module stays disabled.
- Business rules live in the classes, so pages, cron, API and any future MCP tool call the same methods. Rules that need no Dolibarr (canonical JSON, hash chain, score and level, review dates, RAG) go in `lib/beezicmslogic.lib.php` so they stay unit-testable.
- No ISO text anywhere: not in code, language files, catalog, tests, docs. Titles are BeezNest's paraphrases from Appendix A, copied **unchanged** (`is_paraphrase = 1`); if one looks wrong, flag it in the README, do not rewrite it from an ISO source. No legal advice in any string. Test fixtures are synthetic.
- No Composer or npm package, no CDN, no external script/font, no call to a SaaS. The only network exception is the optional AI features through Dolibarr's own `Ai` class or `getURLContent()`, off until an administrator turns them on.

## Translation flow (built in from the start, not left for later)

The spec defers translations to phase 4 (spec 9.8, 10.5). The maintainer wants them in from the first commit, as done in the sister modules. Two layers:

1. **Interface strings** (`langs/<locale>/beezicms.lang`).
   - `en_US` is the source. `fr_FR` and `nl_NL` (the spec names French and Dutch) are written directly by the agent, not by the batch sub-agents: they are still machine translations, never presented as human-written or reviewed. Every other locale Dolibarr supplies (the same 64 locales as `dolibarr-crm/langs`, plus the `ar_*`, `bn_IN`, `el_CY`, `zh_HK` variants as copies of their main language) is a **machine translation of en_US that no native speaker has reviewed** (so is fr_FR/nl_NL): say so in `README.md`, `ChangeLog.md` and the admin guide, never present it as reviewed. A variant locale without a directory falls back to its main language; a missing key falls back to English.
   - A new key is added to `en_US`, `fr_FR` and `nl_NL` in the same change, and to the machine-translated locales in the same change too (regenerate for the new keys only; do not retranslate existing values). Key style: `BeezicmsSomething`; an error set by a class is `BeezicmsError...` shown through a helper, never as an English literal. Placeholders are `%s`/`%d` (or named tokens for e-mail text, because Dolibarr's `trans()` mangles numbered ones: see the CRM changelog); no stray `%`.
   - `php test/cli/lang_check.php` (port of the Chamilo one, does not load Dolibarr) compares every locale with `en_US` (keys, placeholders, empty values, duplicates, stray `%`) and checks that every key the code uses exists. It must pass before any change that touches strings is done.
   - Dictionary seeds (likelihood/impact levels, risk levels, categories, roles...) are stored in English with a `code` and shown through a language key derived from the code (`beezicmsDictLabel()`), so they translate with the interface; a renamed or custom row stays as stored.
2. **Catalog data** (the paraphrased titles of clauses and controls are data, not keys; spec 9.8 makes `title_<lang>` an import option, which is brought forward here).
   - Table `llx_beezicms_requirement_i18n` (shared catalog, `entity = 0`): `fk_requirement`, `lang`, `title`, `summary`, `origin` (`import`, `machine`, `manual`), `reviewed_by`, `reviewed_on`, standard columns. Unique on (`fk_requirement`, `lang`). The same for the standard label (`llx_beezicms_standard_i18n`). English stays in the main row.
   - The importer accepts optional columns `title_<lang>` (and `summary_<lang>`) in `requirements_*.csv`/JSON and in the export (rule R8: export writes them back). Importing is idempotent for them too and writes the trail (rule R2).
   - Display goes only through `beezicmsRequirementTitle($req, $langs->defaultlang)` (exact locale, then main language, then English). Lists, cards, SoA, PDF, CSV and evidence package use it; the SoA PDF and the package keep the paraphrase notice.
   - Translating the catalog titles with AI is a page of the catalog menu (right `catalog->write`), **off by default** (`BEEZICMS_AI_TRANSLATE`), going through Dolibarr's `Ai` class only (never a provider directly), sending only the BeezNest paraphrased titles and never official text from `requirement_text`, validating the answer (item count and keys kept, no markup), previewing before saving, saving as `origin = machine` with no `reviewed_by`, and listing in the admin guide exactly what is sent. A human marks rows reviewed (`reviewed_by`, `reviewed_on`); the dashboard shows how many translations are unreviewed next to the unverified-requirements count. Tests inject a generator callable instead of calling a provider (pattern of `CrmAiReply::translateSequence()`), and the call goes through one method that raises the time limit for that call only.
   - Registers hold free text written by the users in their own language: no automatic translation of register content in this module.

## Core compatibility (Dolibarr 24.0 and 25.0)

- The descriptor declares `need_dolibarr_version = array(24, 0)` and `phpmin = array(8, 1)`. The code must run on 24.0.x and on 25 (alpha now, stable later). Do not call a core class, method, constant or hook added after 24.0 without `method_exists()` / `function_exists()` / `defined()` and a local fallback. Known 25-only things in the sister modules: `PrivacyGuard::maskNames()`, the `McpTool` rights and confirmation API.
- `dolEncrypt()` / `dolDecrypt()` live in `blockedlog/lib/securitycore.lib.php` on both the 24.0 line (checked on 24.0.1) and develop, and are globally available: still call them only after `function_exists()`.
- Verify against both cores. 25: the local install. 24: extract it with `git archive <commit> htdocs` from `/var/www/dolibarr` into a scratch directory (the local checkout has no 24 tag: the second parent of the latest `Merge branch '24.0'` commit on develop is the tip of the 24.0 line, `git archive $(git rev-parse <merge>^2) htdocs`; it was 24.0.1 on 28 November 2026) with its own `conf.php` pointing at a copy of the settings, and run the CLI checks there inside transactions (do it in the scratchpad, never in `/var/www/dolibarr`).
- Hook contexts are stored in `MAIN_MODULE_BEEZICMS_HOOKS`; descriptor changes (menus, rights, cron jobs, boxes, hooks, dictionaries) apply only on re-enable.
- Dolibarr's own `AGENTS.md` of the ModuleBuilder template (`htdocs/modulebuilder/template/AGENTS.md` in the core checkout) is binding as the spec says; re-read it from the tree being built against when something is unclear.

## Layout

```text
core/modules/modBeezicms.class.php   Descriptor: rights, menus, dictionaries, cron jobs, boxes, hooks, tabs, init()/remove()
core/modules/beezicms/               Numbering models mod_beezicms_<object>_standard.php
core/modules/beezicms/doc/           pdf_beezicms_<model>.modules.php, doc_generic_beezicms_<object>_odt.modules.php
core/boxes/ core/triggers/           Home boxes; interface_99_modBeezicms_BeezicmsTriggers.class.php
class/                               BeezicmsCommonObject, one class per object, BeezicmsAuditTrail, BeezicmsCatalog,
                                     BeezicmsImporter, BeezicmsCatalogTranslator, BeezicmsReminder, BeezicmsExport,
                                     BeezicmsMreviewAssembler, BeezicmsAuditorAccess, BeezicmsAssistant, ActionsBeezicms (hooks),
                                     api_beezicms.class.php
lib/beezicms_bootstrap.inc.php       First include of every page (the real path is outside htdocs, so a relative main.inc.php include fails)
lib/beezicms.lib.php                 Helpers needing Dolibarr (rights SQL, constants, dictionaries, title lookup, files)
lib/beezicmslogic.lib.php            Pure rules, no Dolibarr (canonical JSON, hash chain, scores, review dates, RAG)
lib/beezicms_<object>.lib.php        head()/tabs functions per object
admin/                               setup.php, about.php, <object>_extrafields.php
catalog/                             Default catalog package (Appendix A.1-A.8 as CSV + manifest.json), copied unchanged
sql/                                 llx_beezicms_*.sql, llx_beezicms_*.key.sql, data.sql, update_*.sql
langs/<locale>/beezicms.lang         See "Translation flow"
doctemplates/beezicms/  css/  img/   ODT templates, styles (no third-party code), picto
register_list.php register_card.php Generic list and card of every register (parameter object=<slug>), driven by the class
catalog_*.php trail_list.php beezicmsindex.php   Catalog, trail and dashboard pages
<object>_document.php, <object>_note.php         Files and notes tabs, added with the first object that has files
test/phpunit/                        Pure-logic tests (no Dolibarr) and, in functional/, API/UI tests
test/cli/*_check.php                 Checks needing Dolibarr and a database, run in a transaction rolled back
doc/                                 ADMIN_GUIDE.md, USER_GUIDE.md, STRUCTURE_ANALYSIS.md
```

Pages start with `require_once __DIR__.'/lib/beezicms_bootstrap.inc.php'` and then `restrictedArea()` / `$user->hasRight('beezicms', ...)`. The common columns, the `.key.sql` files and `fk_user_creat` (not `fk_user_create`) follow spec 7.1.

## Conventions

- `declare(strict_types=1)` where the template allows it; tabs for indentation; Dolibarr style (Allman braces for classes and methods, `array(...)` as in the surrounding file); PHPDoc on every public method; the licence header of the template adapted to "Copyright (C) 2026 BeezNest Belgium SRL", GPL v3 or later; a `COPYING` file with the GPLv3 text.
- Input: `GETPOST('x', 'type')` always typed, never `$_GET`/`$_POST`. Output: `dol_escape_htmltag()` (use `dol_escape_htmltag($t, 0, 1)` for multi-line text). CSRF: `newToken()` in every form and in every action link (`token=` in the URL), checked by Dolibarr. SQL: `MAIN_DB_PREFIX`, `(int)` casts, `$db->escape()`, `entity IN (getEntity('<element>'))` in every list query, no query inside a loop. Dates: `dol_now()`, `$db->idate()` / `$db->jdate()`. Logs: `dol_syslog()`. Settings: `getDolGlobalString()` / `getDolGlobalInt()`. Module state: `isModEnabled('beezicms')`.
- Catalog tables use `entity = 0` and the shared-entity rule; register tables use `$conf->entity`; files use `$conf->beezicms->multidir_output[$entity]`.
- A database error is shown through a helper, never `$db->lasterror()` to the user. Every `denied` path calls `accessforbidden()`; every API method checks its right and throws `RestException(403)`, `409` on a frozen record.
- Schema: new installations get the final form from `sql/llx_beezicms_*.sql`; after the first release every change is a `sql/update_x.x.x-y.y.y.sql` idempotent file (spec 12) plus, as in the CRM module, a numbered schema step run by `init()` if the sister pattern (`crmSchemaSteps()`) proves needed, because Dolibarr keeps no module version in the database. Until the first release, edit the create files directly.
- Version and changelog: `$this->version` in the descriptor starts at `0.1.0`; `ChangeLog.md` (Keep a Changelog) is updated in the same change as any user- or admin-visible change; features of later versions are marked "From vX.Y.Z" in the docs. A change of schema or rights is at least a minor version.
- Disable never drops tables, never deletes data (`remove()` standard). Seeds and the default catalog load are idempotent.
- When the spec is silent or ambiguous: pick the simplest option consistent with Dolibarr conventions, implement it, and list it under "Decisions taken by the implementer" in `README.md`.
- Decisions already recorded in the spec: D1 (superseded here for 24, see above), D2 (placeholder number), D3 (MultiCompany, shared catalog), D4 (files in Dolibarr documents tree), D5 (self-approval needs a justification), D8, D11 (external auditor group + evidence package), D14 (importer plus `verified_by`). Open: D10 (HMAC key, default on), D12 (ISO 9001 edition: seed 2026 only until settled), D15 (publication: stay private).

## Delivery order

Build by the spec's phases, each leaving an installable module: **1** MVP for an ISO/IEC 27001 Stage 1 audit (spec 10.2), **2** Stage 2 readiness (10.3), **3** ISO 9001 and ISO/IEC 42001 (10.4), **4** nice-to-have (10.5). The translation flow above is part of phase 1. Keep the status of each phase and what is not done yet in `README.md` ("Status"), not in this file.

## Added in the build of 1 December 2026

- Outputs: `class/beezicmspdf.class.php` (`BeezicmsPdf::generate($db,$user,$slug,$obj,'pdf'|'odt')`), models in `core/modules/beezicms/doc/pdf_beezicms_<slug>.modules.php` (`build(BeezicmsPdf $p, $obj)`), stored through `BeezicmsFiles::addGenerated()` (.pdf and .odt only). The ODT is generated without template.
- `class/api_beezicms.class.php` (`RESOURCES` map), `class/beezicmsexport*.class.php` + `export_package.php`, `class/beezicmsack.class.php`, `class/beezicmsstructureparser.class.php`, `class/beezicmsassistant.class.php` + `admin/assistant.php`, `class/beezicmsauditoraccess.class.php`, `class/beezicmskpi.class.php`, boxes in `core/boxes/`, trigger in `core/triggers/`, hooks in `class/actions_beezicms.class.php`.
- Cron jobs of the descriptor: 0 trail verify, 1 seal verify, 2 reminders, 3 exports queue, 4 auditor expiry, 5 KPI snapshot, 6 assistant purge, 7 import trail rows.
- Export/Import profiles are built in the descriptor constructor from the register classes (`lib/beezicmsprofiles.lib.php`); the core importer checks no module right and calls no hook, so an import profile is offered only to a user with the write right, computed columns (`class/beezicmsimporthelper.class.php`) re-check it, and `BeezicmsImportTrail` writes the trail row afterwards (`ensure()` is called by update/delete/changeStatus). ODT templates: `class/beezicmsodt.class.php`, defaults in `doctemplates/beezicms/` (regenerate with a script, never edit by hand), Dolibarr's ODF engine reads a global called `$count`: never use that name for a variable in a script that fills a template.
- `BEEZICMS_TOP_MANAGEMENT_GROUP_ID`: `beezicmsIsTopManagement()`; a class opts in with `requiresTopManagement()`.
- New language keys go to `en_US`, `fr_FR`, `nl_NL` at once, then to the machine-translated locales in a batch (not reviewed by native speakers: say so).

## Verifying changes

1. `php -l` on every touched PHP file.
2. `php test/cli/lang_check.php` (no Dolibarr needed).
3. Pure logic tests in `test/phpunit/` (no Dolibarr): run with whatever PHPUnit works on the local PHP, or a throw-away script requiring `lib/beezicmslogic.lib.php`.
4. Database checks: `php test/cli/<name>_check.php /var/www/dolibarr/htdocs` (module enabled, run as user 1, PASS/FAIL per check, exit 1 on a failure, everything rolled back; share the start through `test/cli/beezicms_cli_bootstrap.inc.php`). Add a check when you change a rule that touches the tables. Run them against both a 25 and a 24 core.
5. Browser or `curl` against http://my.dolibarr.net (`/custom/beezicms/...`); watch `/var/www/dolibarr/documents/dolibarr.log` and the PHP error log (dev mode shows warnings). Drive a real browser for anything JS-heavy.
6. Spec acceptance criteria (CX1..., DI1..., AT1..., IMP1..., EX1...) are the checklist: a feature is done when its criteria pass.
7. Test data created on the dev instance is real data in a shared DB: clean up what you create, do not touch objects you did not create, never switch an e-mail or AI feature on without telling the maintainer.

## Known gaps and traps

- The spec's numbers to respect: 93 Annex A controls for ISO/IEC 27001:2022, 38 for ISO/IEC 42001:2023; `catalog/` must pass the same cross-checks the spec's `gen.py` did (every mapped key exists).
- The spec's "Prepared for" workspace paths (`/workspace/iso/...`, groundwork files 01-03, `gen.py`) are not in this repository: the catalog is rebuilt from Appendix A of the spec.
- The audit trail cannot stop someone with the whole server and `conf.php` from rewriting the chain; the anchors printed in exported files are the countermeasure. State that limit in the docs.
- Dolibarr's lang cache: reload the page after editing a `.lang` file.
- Rights ids are `numero` + a three-digit suffix; an existing instance only picks up new rights after the module is disabled and re-enabled.
