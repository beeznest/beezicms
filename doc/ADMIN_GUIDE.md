# BeezICMS administrator guide

## Installation and activation

See `README.md`. After enabling, check **Compliance > Dashboard**: the catalog tiles must show the four standards and the audit trail line.

## Settings (Setup > Modules > BeezICMS)

| Setting | Constant | Default | Meaning |
| --- | --- | --- | --- |
| Approval by the author | `BEEZICMS_APPROVAL_SEPARATION` | 1 | 0 allowed, 1 written justification required, 2 refused |
| Reminder lead time | `BEEZICMS_REMINDER_LEAD_DAYS` | 14 | days before a due date |
| Escalation delay | `BEEZICMS_ESCALATION_DAYS` | 14 | days after the due date |
| Default review interval | `BEEZICMS_DEFAULT_REVIEW_MONTHS` | 12 | months |
| Measurement edit window | `BEEZICMS_MEASUREMENT_EDIT_DAYS` | 7 | days |
| E-mail digest | `BEEZICMS_REMINDER_EMAIL` | 0 | agenda events only until outgoing mail works |
| HMAC on the trail | `BEEZICMS_TRAIL_HMAC` | 1 | keyed hash derived from `$dolibarr_main_dolcrypt_key` or `$dolibarr_main_instance_unique_id` |
| Translate catalog titles with AI | `BEEZICMS_AI_TRANSLATE` | 0 | see below |
| AI call time limit | `BEEZICMS_AI_TIMEOUT` | 120 | seconds, 30 to 600 |

Other constants of the spec (`BEEZICMS_EXPORT_OFFICIAL_TEXT`, `BEEZICMS_ALLOW_OFFICIAL_TEXT_IMPORT`...) default to 0 and have no screen yet.

## Cron

The job "BeezICMS audit trail verification" runs daily (class `BeezicmsAuditTrail`, method `verifyChain`). It recomputes the whole chain of every entity and stores the result; a broken chain shows a red banner on the dashboard. The setup page warns when the last run is older than two days. Dolibarr's cron itself must be triggered by the system crontab.

## The audit trail

Written in the same database transaction as the change; if it cannot be written the change is rolled back. Nothing in the module updates or deletes a row. The viewer (Compliance > Audit trail) exports a date range to CSV; the last line gives the anchor (sequence and hash). Limit: someone with full control of the server and of `conf.php` can still rewrite the whole chain; keep exported anchors outside the server.

## Translations

- Interface languages: see `README.md`. A missing key shows English. Machine translations are not reviewed by native speakers.
- **Translation of catalog titles with AI** (off by default). Turn it on in the settings, configure the AI service in Dolibarr (AI module). On the page Compliance > Catalog > Translations, the button sends **only** the following to the AI service configured in Dolibarr, through Dolibarr's AI class: an instruction text, and up to 60 numbered short titles of clauses and controls (BeezNest's English paraphrases, without clause numbers). It never sends licensed official text (`llx_beezicms_requirement_text`), nothing from the registers, no user or company data. The answer is validated (same number of items, plain text, 255 characters at most) and shown for correction; nothing is saved until you confirm; saved texts are marked "machine translation" until a person marks them reviewed. A text typed or reviewed by a person is never overwritten by an import or by the AI.
- Import columns `title_<language>` (for example `title_fr_FR`) in `requirements_*.csv` and `label_<language>` in `standard.csv` load translations; the export writes them back.

## Catalog import

Compliance > Catalog > Import and export. A file is always checked first (dry run) and nothing is written until you confirm. Rows that are not paraphrases (`is_paraphrase` other than 1) are refused unless `BEEZICMS_ALLOW_OFFICIAL_TEXT_IMPORT` is 1. A requirement missing from a new file is never deleted: it is marked obsolete if no record uses it, otherwise listed for review.

## Registers (from 0.1.0)

Compliance > Context (scope, issues, interested parties, processes) and Compliance > Legal and contractual. Rights: family `context` and `legal` (see Users > Permissions).

- **References** come from masks: setting `BEEZICMS_<NAME>_MASK` with the core mask syntax, default `SCP-{yyyy}-{0000}` (scope `SCP`, issue `CTX`, party `IP`, process `PRC`, legal `LEG`). They have no screen yet; set the constant in Home > Setup > Other setup.
- **Approval**: scope versions go draft, in review, approved. Approving freezes the record; a change is a new version, and approving it supersedes the previous one. If the approver is the author, `BEEZICMS_APPROVAL_SEPARATION` decides: 1 (default) requires a written justification, which is written to the audit trail with both users; 2 refuses.
- **Deletion** is only possible in draft, with a reason; everything else is withdrawn or archived and stays visible.
- **Review dates**: issues, interested parties and legal entries get a next review date (12 months by default, `BEEZICMS_DEFAULT_REVIEW_MONTHS`). The dashboard counts the overdue ones.
- **Scope tags** and **evidence links** (tab Standards and evidence of every record): a record without a tag serves every active standard. Default links come from the catalog and can be excluded for one record; links can also be added by hand. Every change is in the audit trail.
- The legal register shows the notice that it records requirements identified by BeezNest and is not legal advice.

## Documents and files

Compliance > Documents: the register of controlled documents and their versions.

- A **document** is the register entry (owner, type, classification, retention, review date). Its **versions** carry the files. A version goes draft, in review, approved. Approving a version seals each of its files with a SHA-256 (written to the seal table and to the audit trail), freezes it, supersedes the previous approved version (there is never more than one) and makes it the version in force of the document. Withdrawing the version in force sends the document back to draft.
- A version needs a file or an external address (http or https) before it can be reviewed; the external address is for documents whose master lives elsewhere.
- **Where files are**: `DOL_DATA_ROOT/beezicms/docs/<version reference>/`, outside the web root, indexed in Dolibarr's file index, downloaded only through `document.php` after the right `docs` read is checked. Back this folder up with the database. Size limit: `BEEZICMS_MAX_FILE_MB` (20). File names are cleaned, executable file names are refused, and Dolibarr's virus scan hook applies.
- **Seal verification**: the cron job "BeezICMS sealed files verification" (daily) recomputes the hash of every sealed file; a mismatch or a missing file is written to the audit trail (event `BEEZICMS_SEAL_CHECK_FAILED`) and shown on the Files tab of the version.

## Risks, treatment plan and Statement of Applicability

Rights: family `risk` (assets, risks, treatment plans), `soa`, `improvement` (actions). Only the owner of a risk, or a user with `risk approve` when `BEEZICMS_RISK_ACCEPT_DELEGATE` is 1, can accept the residual risk; an acceptance above the threshold (`BEEZICMS_RISK_ACCEPT_THRESHOLD`, a level code of the dictionary, default `low`) needs an explicit confirmation. Both constants have no setup screen yet: set them in Home > Setup > Other setup.

- **Scales and levels** are the dictionaries Likelihood, Impact and Risk levels (Home > Setup > Dictionaries). Every risk stores the method version (a fingerprint of the three dictionaries) it was scored with. Editing a scale never rewrites the score of an existing risk; editing the likelihood or the impact of a risk rescores it with the scales in force.
- **A risk that is accepted is frozen.** A review confirms it (it becomes "monitored" and the next review date is computed) or reopens it to "assessed" with a reason; the earlier acceptance stays in the audit trail.
- **Treatment plan**: lists every risk (not opportunity) that is planned, treated or monitored. In review, each owner of those risks approves; then a user with `risk approve` approves the plan, which supersedes the previous one.
- **Statement of Applicability**: create one per standard with an annex (ISO/IEC 27001 and ISO/IEC 42001 in the default catalog). Its lines come from the catalog. "Propose controls from the risks" marks as applicable, with the reason "treats a risk", every undecided control that a live risk is linked to. The SoA goes to review only when every line has a decision, every exclusion has a justification and every inclusion without the automatic reason has one. A new version copies the lines with their decisions.

## Improvement registers and on-page help

- **Objectives, audits, nonconformities, management reviews** are generic registers like the others (menus under Compliance: Objectives, Audit, Improvement, Management reviews). Rights: families `objectives`, `audit`, `improvement`, `mreview`. A management review assembles its inputs from the registers when asked; each input is a snapshot kept with the review, and a source whose register is not built yet shows "no data".
- **Help text**: every page carries explicit instructions that stay hidden until a user clicks the "?" button next to the page title; the choice is remembered in that browser only. The texts are language keys `BeezicmsHelp_<register>_<list|create|card|s<status>>`; a locale that changes a button name should have its help texts revised. Machine-translated locales have not been reviewed by a native speaker.

## People: roles, competence, training, HR checks

- Menu **Compliance > People**; rights family `people` (read, write, delete). Roles, competence evidence, trainings and HR checks are generic registers; assignments, required competences and attendees are managed on the card of their role or training and each change is in the audit trail.
- The **competence matrix** shows, for every user holding an active role, each competence the role requires and the state of the best active evidence. The warning window is the constant `BEEZICMS_COMPETENCE_WARN_DAYS` (60 days by default; no setup screen yet).
- **HR checks** record that a check was done, when, and a short result word. Do not store the content of a screening or a contract here; attach a file only if your own rules allow it. Respect the employment and data protection law that applies to you.
- Not built yet: document acknowledgements in the matrix and e-mail or agenda reminders for expiring competences and training due dates.

## Reminders

- The cron job **BeezICMS reminders** runs daily (Home > Setup > Scheduled jobs; the Dolibarr cron must run). For every action, audit (lead), management review (chair), objective measurement, planned training, expiring competence evidence and reviewable register with an owner it creates **one agenda event** per item, due date and level: *due soon* (within `BEEZICMS_REMINDER_LEAD_DAYS`, 14), *overdue*, and *overdue beyond* `BEEZICMS_ESCALATION_DAYS` (14), the last one copying the manager user (`BEEZICMS_MANAGER_USER_ID`).
- The optional **digest e-mail** (`BEEZICMS_REMINDER_EMAIL`, off by default) sends one message per user with the items reminded in that run, through Dolibarr's own mail settings; turn it on only once outgoing mail is known to work. No external service is called.
- The dashboard tile "Items due or overdue" is computed live, so it stays right when the cron is off.
- An item without an owner is reminded to the manager user, or skipped when none is set.

## Suppliers

- Menu **Compliance > Suppliers**; rights family `supplier` (read, write, delete, approve). The scoring criteria are the dictionary **Supplier criteria** (Home > Setup > Dictionaries); the module seeds some, edit or add to them there. Each criterion is scored 1 to 5 and the total is the average.
- The third party must be flagged as a supplier in Dolibarr first. A tab **BeezICMS evaluation** is added on the third party card.
- A cloud service needs its shared responsibility and its exit plan before the evaluation can be sent for review; the result "approved with conditions" needs the conditions. Approving a new version supersedes the previous approved evaluation of the same service for that supplier.
- The certificate expiry date feeds the daily reminders (see Reminders).

## Incidents

- Menu **Compliance > Incidents**: *Report an incident* (a short form) and the register. The right **Report an incident** (`incident` / `report`) is granted to every internal user by default and is enough to report: the person needs no other BeezICMS right and cannot read the register. Handling needs `write`; closing needs `approve`; raising a nonconformity also needs `improvement` / `write`.
- Flow: reported, assessed (decision *event only* or *incident*, with a reason, and a severity from the impact scale; for a suspected personal data breach also whether a notification is needed), responding (an owner is required), resolved (containment or recovery described), closed (lessons learned; who was notified when a notification was decided). An event only can be closed right after the assessment. A duplicate or false report is rejected with a reason.
- The **timeline** is append-only: entries cannot be changed or removed, and every status change adds one. The notification fields record the decision of your organisation; the module gives no legal advice and no deadline value.
- The notification deadline you enter feeds the daily reminders; the dashboard tile counts open incidents, unassessed ones and missed notification deadlines.

## Changes

- Menu **Compliance > Improvement > Changes** and **Export the change log (CSV)**; rights of the `improvement` family (write to propose and follow, approve to approve or reject).
- Two types: a *change to the management system* (clause 6.3: purpose, consequences including on risks, integrity of the system, resources, responsibilities, communication, how effectiveness is monitored) and an *operational change* (with an optional link to an external system). A change to the management system cannot be approved without its purpose and consequences.
- Flow: proposed, approved (frozen except the planned date and the link), implemented (date), reviewed (result), or rejected with a reason. The approver should not be the author; otherwise the setting `BEEZICMS_APPROVAL_SEPARATION` applies (a written justification by default).
- A change can start from the card of a nonconformity or of a management review (button *Propose a change*) and stays linked to it. Implementation actions are added on the change card.
- The planned date of an approved change feeds the daily reminders.

## AI systems and impact assessments

- Menu **Compliance > AI** (AI systems, AI impact assessments); rights family `ai` (read, write, delete, approve). The menu and the **BeezICMS AI systems** tab of the third party card appear only while a standard with AI features (ISO/IEC 42001 in the default catalog) is **active or planned** in Catalog > Standards: activate or plan it to turn the AI part on.
- The roles of the organisation for each system come from the dictionary **AI roles**; check the list against ISO/IEC 22989 and 42001 for your situation. The regulatory notes are internal notes, not legal advice.
- An AI system is proposed, active, suspended or retired. An active system without an **approved** impact assessment is flagged on the dashboard. An impact assessment is versioned: sent for review, approved and frozen; approving a new version supersedes the previous one of the same system.
- Link the client third parties that use a system on its card: the client card then lists it.

## Audit checklists

- On the card of an audit: generate questions **from clauses** (a clause number such as 9 adds every auditable clause at or under it), **from the Statement of Applicability** (the controls marked applicable in an approved one) or **from a random sample** of controls (the same seed gives the same sample), or add free questions. The module proposes neutral prompts built from the paraphrased titles, never standard text.
- During the audit write the evidence seen and choose the result of each item, then save. From an item with a result you can raise a **finding**; a nonconformity result raises the nonconformity as for any finding.
- Save a checklist as a **template** and add its questions to another audit. The checklist can change until the audit is reported.

## PDF and ODT documents
On the card of a record that has a model (SoA, audit, management review, AI impact assessment) and on the list of the risk, documented information and legal registers, the buttons "Generate the PDF" and "Generate the ODT (editable)" build the document. The file is added to the files of the record (a name already used is never replaced) and a trail row is written. Each document ends with the reference, status, date, user and the audit trail anchor. Models never print official standard text: the SoA and the package keep the paraphrase notice.

## REST API
Enable the Dolibarr "Api" module, create a key for a user and give that user only the BeezICMS rights needed (an agent, including an MCP client, goes through the same rights). Base path `/api/index.php/beezicms/`. Examples: `GET /risks`, `POST /risks/{id}/approve`, `GET /soas/{id}/lines`, `GET /audittrail/verify`, `POST /exports`. A write on a frozen record answers 409, a missing right 403. Personal-data columns are left out unless the user holds the personal-data right.

## Evidence package
Menu Compliance > Export (right `export`). A request is queued and built by the cron job "export queue" (or immediately from the page). Options: private notes, personal data, official text (excluded by default; only verified text, and only if `BEEZICMS_EXPORT_OFFICIAL_TEXT` is on), chat logs. The zip holds `manifest.json`, `SHA256SUMS.txt`, the trail anchor, register CSVs and PDFs, files and evidence links. Download only through `document.php`.

## Home boxes, hooks and triggers
Three boxes can be added to the Dolibarr home: my actions, overdue items, open nonconformities. The module adds an AI tab and a supplier tab to the third party card, and a tab to the user card. A Dolibarr trigger forwards the module events to the standard Dolibarr event mechanism. Descriptor changes (boxes, tabs, hooks) apply after disabling and re-enabling the module in two separate steps.

## External auditor accounts
Setup > External auditors: grant a Dolibarr user membership of the group "BeezICMS external auditors (read only)" with an expiry date. The cron job "auditor expiry" removes expired memberships. The group only carries read rights; each page viewed is logged in the audit trail.

## KPI snapshot
A daily cron job stores the dashboard numbers in `llx_beezicms_kpi_snapshot`, so trends can be shown.

## Document acknowledgements
A document version can require acknowledgement by a user group (`fk_usergroup`). Users acknowledge with one click on the card; the list page "Acknowledgements" shows who has not yet and the rate per document.

## Importing a structure from STS XML or PDF
Catalog > Import accepts a NISO STS XML file or a PDF (text extracted with `pdftotext`, best effort, must be installed). The unpacked size of a catalog zip is limited by `BEEZICMS_IMPORT_MAX_UNPACKED_MB` (default 20). The result is a catalog package shown for review; nothing is imported until confirmed. Only the structure (numbers and the titles you confirm) should be imported; never paste official text into the catalog.

## AI assistant (off by default)
Setup > Assistant. Nothing is sent until an administrator sets `BEEZICMS_ASSISTANT_ENABLED`, the endpoint (OpenAI-compatible), model and key (stored encrypted). Endpoint rules: a public host must be reached over https; a local or private address (a model on your own server) is refused unless you tick "Allow a local endpoint", and then only local addresses are reachable. Governance settings: data level (none, metadata, content, evidence), redaction of personal columns, daily limit per user, token and time limits, retention of the chat log in days (a cron job purges it). Sent: the question, and per the level the metadata or the content of the record the user can already read. Not sent: official standard text, other users' private notes. Each suggestion is validated per field and applied only when a person accepts it; the acceptance is written to the trail (`BEEZICMS_AI_SUGGESTION_ACCEPTED`).

## Translations: status
`en_US` is the source. All other locales, `fr_FR` and `nl_NL` included, are machine translations of `en_US` (written by an AI assistant) that no native speaker has reviewed. Have a native speaker review the languages your users depend on.

## Top management group
Setup > Settings > "Top management group (id)": the id of the Dolibarr user group that represents top management (Users > Groups). When it is set, only its members can approve the scope, the Statement of Applicability, the risk treatment plan, the management review and a policy version, and accept a risk whose residual level is above the threshold. Administrators are not exempt: the auditor asks who actually approved. The page tells you when the group is missing or empty (nobody could then approve); 0 removes the restriction.

## Dolibarr Export and Import profiles
Tools > Export lists one profile per main register (read right of the register needed). Tools > Import lists a profile only for the registers your user may write: assets, risks, interested parties, issues, legal requirements, suppliers. The import only inserts; the reference is numbered by the register's mask, the status is the initial one (draft, or active for registers without approval), user columns are matched on the login and third parties on the name, dates are written 2027-01-31. Select columns take the code of the dictionary entry; the import does not check it exists, so check the result in the list. The audit trail row of imported records is written by the hourly cron job "Audit trail rows of imported records" (or at the latest before the first change of the record), with the importing user as author and origin `import`.

## ODT templates
Setup > ODT templates lists the template used by each document (SoA, risk register, audit report, management review minutes), lets you download it, replace it with your own .odt file or restore the default. Templates are stored in `DOL_DATA_ROOT/doctemplates/beezicms` (override with `BEEZICMS_<SLUG>_ADDON_PDF_ODT_PATH`, for example `BEEZICMS_SOA_ADDON_PDF_ODT_PATH`); enabling the module copies the defaults and never replaces a file that exists. Keys use Dolibarr's convention between braces; the page lists them. A document without a template still gets a plain generated ODT.

