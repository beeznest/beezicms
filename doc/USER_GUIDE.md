# BeezICMS user guide

BeezICMS keeps one management system for several standards (ISO/IEC 27001, ISO 9001, ISO/IEC 42001). You record things once; each record is tagged with the standards it serves. This guide is for everyday users. The administrator guide covers setup.

## Getting around
- The top menu **Compliance** groups the registers by theme (context, documents, risk, improvement, people, suppliers, incidents, changes, AI, catalog, audit trail).
- On every page, the **?** button next to the title shows step by step instructions; click again to hide them. Your choice is remembered in the browser.
- The dashboard shows what needs attention: overdue reviews, open nonconformities, expiring competences, incidents, changes.

## Working with a record
1. **New**: fill the form. Required fields are marked. A reference (for example `RSK-2027-0001`) is given automatically.
2. **Submit for review**, then **Approve**. If you approve what you wrote yourself, you must type a justification (separation of duties).
3. An approved record is **frozen**. To change it, use **New version**; the previous version becomes superseded and stays readable.
4. The **History** tab lists every change, with who and when. The **Standards and evidence** tab shows which clauses and controls the record supports, computed from the catalog plus links you add or exclude.
5. The **Files** tab holds attachments. After approval a file is sealed with a SHA-256 hash and cannot be removed or replaced.

## Documents and acknowledgements
Approve a document version to put it in force. If the document requires acknowledgement, each person of the target group clicks *I have read this version*; the document page shows the rate.

## Risks, SoA and treatment
Score each risk on likelihood and impact, plan the treatment, have the owner accept the residual risk, link controls and assets, then build the Statement of Applicability: one line per control, with a decision and a justification for each exclusion.

## Audits, nonconformities, management review
Plan an audit, generate a checklist (from clauses, from the applicable controls or a random sample), record results and raise findings; a finding can create a nonconformity with corrective actions and an effectiveness check. The management review assembles its inputs from the registers at the time you create it.

## Incidents
Anyone with the report right can report an incident from a short form. Assessment, decision, response and closing are done by the incident handlers; the timeline cannot be edited, only added to.

## Documents you can produce
On supported records, **Generate the PDF** or **Generate the ODT (editable)** adds a file to the record. **Compliance > Export** builds an evidence package (zip) for an auditor, with a checksum file and the audit trail anchor.

## Reminders
You get an agenda event for each review, action, certificate or deadline that comes due, and for overdue ones.

## What the module does not do
It gives no legal advice, ships no official standard text (titles are paraphrases), and registers hold your own text in your own language; they are not translated automatically.
