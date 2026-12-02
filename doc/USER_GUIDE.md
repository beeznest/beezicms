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

---

# Cookbook: from nothing to ready for an external audit

This chapter takes you by the hand. It assumes you have never prepared for a certification audit before, and it uses ISO/IEC 27001 (information security) as the running example. The same path works for ISO 9001 (quality) and ISO/IEC 42001 (AI management): where they differ, the text says so. Every step names the menu to open and the button to click, so you can follow it with the module open next to this page.

The module helps you organise and prove your work. It does not certify you, it does not replace the standard (buy and read your own copy, the module only holds neutral paraphrased titles), and it gives no legal advice. Your certification body has the last word on what it expects: ask it early which documents it wants before the first visit.

## Part 0. Understand what you are preparing for

### What an external audit is
An independent **certification body** checks that your management system (the "system") meets the standard, then issues a certificate valid three years, with a yearly check in between.

| Visit | What happens | What it needs from you |
| --- | --- | --- |
| **Stage 1** (document review) | The auditor reads your scope, policy, risk assessment, Statement of Applicability, objectives, and checks that you are ready for Stage 2. Often a day or two, often partly remote. | The system is designed and written down, the internal audit and the management review are done or firmly planned (ask your body which). |
| **Stage 2** (certification audit) | The auditor checks that you really work the way you wrote, by interviewing people and sampling records. A few days on site. | The system has **operated for a while** (typically at least two or three months of records), people know their role. |
| **Surveillance** (every year) | A shorter visit, a sample of the system. | Evidence that the system lives: audits, reviews, actions, improvements. |
| **Recertification** (every 3 years) | Like Stage 2 again. | Everything above, three years of it. |

### What an auditor looks for, in one sentence
For every requirement: **is it defined, is it applied, and can you prove it?** "Proof" means a record with a date, a name and a result: not a promise, not a memory. This is why the module writes every change to an audit trail you cannot edit.

### The five habits that make an audit easy
1. **Write what you do, do what you wrote.** A short procedure you follow beats a long one nobody reads.
2. **Give every record an owner.** A name, not "the team".
3. **Keep dates.** Reviews, approvals, trainings, audits: all dated.
4. **Close the loop.** A problem found must end with an action, a verification, a closure.
5. **Don't invent evidence at the last minute.** Auditors check dates and consistency. A record created the week before the audit and dated six months ago will be noticed. The module dates everything for you.

### Words you will meet
| Word | Plain meaning |
| --- | --- |
| **Management system** ("system") | Your set of policies, rules, roles, records and routines for managing a topic (here: information security). |
| **Scope** | What the system covers: which activities, sites, people, systems. Everything outside is excluded and must not be claimed. |
| **Interested party** | Anyone who cares about your system: clients, staff, regulators, suppliers, owners. |
| **Risk** | Something that could go wrong and hurt you: a likelihood and an impact. |
| **Control** | A measure that reduces a risk (a rule, a tool, a habit). ISO/IEC 27001 Annex A lists 93 of them. |
| **Statement of Applicability (SoA)** | The table that says, for each of the 93 controls: do we apply it, why, and is it implemented? The auditor will read it first. |
| **Residual risk** | The risk left after your controls. The risk owner **accepts** it in writing. |
| **Nonconformity (NC)** | Something that does not meet a requirement. Found by an audit, an incident or a complaint, then fixed with a corrective action. |
| **Management review** | A formal meeting where top management looks at the whole system and decides what to improve. |
| **Top management** | The people who run the organisation. The standard puts the responsibility on them, not on the person who fills in the module. |

### A realistic plan
Small organisations (up to about 50 people) usually need **4 to 6 months** from start to Stage 2, of which at least two months of "operation" must be recorded. A rough calendar:

| Weeks | Goal | Module parts |
| --- | --- | --- |
| 1 | Decide, set up | Part 1 and 2 |
| 2 to 3 | Context, scope, policy | Part 3 and 4 |
| 3 to 6 | Assets and risks, treatment, SoA | Part 5 |
| 4 to 8 | Roles, competence, training, documents, suppliers | Part 6 and 7 |
| 8 onwards | Operate: objectives measured, incidents, changes | Part 8 |
| about week 12 | First internal audit | Part 9 |
| about week 14 | Management review | Part 10 |
| about week 16 | Readiness check, evidence package, Stage 1 | Part 11 |

Do not try to do everything in one week. Many steps can only be proven over time (measurements, trainings, audits).

---

## Part 1. Decide before you click

You need answers to these questions first. Write them in a plain note; you will type them into the module later.

1. **Which standard?** A first certification is almost always one standard. Pick one: here ISO/IEC 27001:2022.
2. **Who is the sponsor?** One member of top management who will approve the policy, the scope and the SoA and will lead the management review. Without a committed sponsor the project stalls.
3. **Who is the project owner?** The person who will use the module daily (often called the information security manager or the quality manager). This can be you.
4. **What is in scope?** Which business activities, sites, teams and systems. Start small and honest: a smaller scope you fully control is better than a large one you cannot defend. Write also what is **excluded** and why.
5. **Which certification body?** Choose it now and ask: Stage 1 and Stage 2 dates, the documents it wants in advance, whether the internal audit and the management review must be finished before Stage 1.
6. **Which budget and time?** People's hours, possibly a consultant, the body's fee.

---

## Part 2. Set up the module (about one hour)

Most of this is done once by a Dolibarr administrator. If you are not an administrator, send this part to yours.

### Step 2.1. Check the module is running
Open **Compliance > Dashboard**. You should see the tiles: Standards, Catalog, Audit trail, Registers, Risk and compliance. Click the **?** next to the title: the explanations appear. Every page has one; click it whenever you are unsure.

### Step 2.2. Give people the right permissions
In Dolibarr, **Users & Groups**, give each person only what they need. The module has permission families (context, documents, risk, improvement, people and so on), each with read, write, delete and approve. A sensible start:

| Person | Rights |
| --- | --- |
| You (project owner) | read and write everywhere, **no** approve |
| Sponsor / top management | read everywhere, approve |
| Risk owners, process owners | read, write on their registers |
| Every employee | the right to **report an incident** (short form) |
| Internal auditor | read, write on audits and findings |

Why you should not approve your own work: the standard wants independence. The module enforces it: if you approve something you wrote, it asks for a **written justification**, which is logged and shown at the management review. An auditor who sees many self-approvals will ask questions.

### Step 2.3. Create the top management group (recommended)
1. In Dolibarr create a user group, for example "Top management", and add the sponsor (and any other approver).
2. Open **Setup > Modules > BeezICMS > Settings** and type the group number in **Top management group (id)**.
3. Save. The page shows the group name and number of members, or a warning if it is missing or empty.

From now on only members of this group can approve the scope, the policy, the Statement of Applicability, the treatment plan, the management review, and accept a risk above the threshold. Administrators are not exempt: that is intended, an auditor will ask who actually approved.

### Step 2.4. Choose a manager user for reminders
In the same settings page, set **Manager user (id)** to a person who should receive overdue reminders. Reminders become agenda events. Ask your administrator to confirm Dolibarr's scheduled jobs (cron) are running: reminders and the daily verification depend on them.

### Step 2.5. Activate your standard
1. Open **Compliance > Catalog > Standards**.
2. **ISO/IEC 27001** and the **Harmonized Structure** (the common skeleton of ISO management system standards) are already **Active**. ISO 9001 and ISO/IEC 42001 are loaded as **Draft**: if you start with one of them, click it and change the status to **Active** (right "catalog write"). *Planned* means "for a gap analysis only".
3. Click the number of requirements to browse them. Each has a number and a neutral title. You do not need to read all of them now.

A record without any standard tag serves every active standard. If you run several standards later, tag records with the standard they serve (tab **Standards and evidence**).

---

## Part 3. Describe your organisation (clause 4)

This is where you explain what you are certifying. Take your time: everything else hangs on it. Each register below has the same rhythm: **New**, fill in, Save.

### Step 3.1. Issues (what affects you)
Open **Compliance > Context > Issues** and click **New**. Add the internal and external issues that could affect whether your system reaches its goals. Think in categories: market and competition, laws and regulation, technology, contracts and clients, staff and skills, finances, location and infrastructure, culture.

For each issue write:
- a short **title** and the **effect** it has on your results;
- **internal** or **external**;
- an **owner** and a review interval (default 12 months).

Add at least 8 to 12 real ones. Add **one issue about climate change** and tick *This is the answer to the climate change question*: the standards now require you to decide whether climate change is relevant to your system. Say yes or no and justify the answer in the effect field. The dashboard warning disappears once it is answered.

### Step 3.2. Interested parties (who cares)
Open **Compliance > Context > Interested parties**, **New**. Typical rows: clients, employees, management and owners, regulators and authorities, key suppliers and cloud providers, insurers, partners, banks.

For each, write their **needs and expectations** in your own words, and answer the required question *Addressed through the management system*: yes or no. Explain how, or why not. If a client requires, for example, a breach notification within 72 hours, write exactly that: an auditor loves precise statements and will sample them.

### Step 3.3. Legal and contractual requirements
Open **Compliance > Legal and contractual**, **New**. List the laws, regulations and contract clauses that bind you on this topic: data protection law, sector rules, client contracts with security clauses, intellectual property, employment law on screening and confidentiality. For each:
- name and **type**, the official **reference** and a **link** to the source;
- a **summary in your own words** and how you comply;
- an **owner** and the **compliance status**.

The module deliberately holds no legal text and gives no legal advice: ask your legal adviser for the list if you do not have one. A requirement that is "not compliant" should lead to a nonconformity (Part 9).

### Step 3.4. Processes
Open **Compliance > Context > Processes**, **New**. List the main processes the system relies on: for example sales, delivery, software development, support, HR, IT operations, procurement. For each, name the **owner**, the **inputs**, the **outputs**, how it is controlled and its indicators. Five to ten rows are enough. The processes tell the auditor where to look.

### Step 3.5. Write the scope and have it approved
Open **Compliance > Context > Scope**, **New**.
1. In *scope statement* write, as it will appear on your certificate request: what activities and services, which sites (and home offices), which systems, interfaces and dependencies on other organisations, and what is **excluded**.
2. **Save**, then open the tab **Standards and evidence** and tick the standards it serves.
3. Click **Submit for review**. The sponsor opens the scope, reads it and clicks **Approve**.

Check it: try to edit it. The module refuses: an approved scope is **frozen**. To change it later use **New version**; approving the new one supersedes the old one, which stays as evidence. This is exactly what auditors want to see: no silent changes.

---

## Part 4. Leadership, policy and documents (clauses 5 and 7.5)

### Step 4.1. Understand the document register
Auditors check that your documents are controlled: someone approved them, the version in force is known, the old ones are kept, the right people read the current one. The register does that for you.

### Step 4.2. Write the information security policy
1. Write a short policy (one or two pages) in your word processor. It should: state the commitment to protect information and meet requirements, give the framework for setting objectives, commit to continual improvement, and say who is responsible. Management signs it.
2. Open **Compliance > Documents > Document register**, **New**. Type: **Policy**. Name it, choose the owner (the sponsor), set classification and the review interval.
3. **Save**. On the card, add a **version** labelled 1.0.
4. Open the version. On the tab **Files** upload the policy file (or give a web address if the master lives elsewhere).
5. **Submit for review**. A member of the top management group clicks **Approve**.

The file is now **sealed** with a checksum (SHA-256). Nobody can replace or delete it. When you revise the policy, add version 1.1 with a change summary and approve it: the old version becomes superseded but stays sealed as evidence.

### Step 4.3. Make people read it
On the document card, tick **requires acknowledgement** and choose the user group that must read it (or leave empty for every internal user). Open **Compliance > Documents > Documents to acknowledge** to see what each person still has to read. Each person opens the document and clicks **I have read and understood**; the time is recorded. The document page shows who did and who did not. Chase the missing ones before the audit: auditors often ask an employee "have you read the policy?".

### Step 4.4. Write the other documents you need
Beyond the policy, an auditor expects at least written rules for the topics in your risk treatment. Typical set for ISO/IEC 27001 (one to two pages each is fine):

- access control and passwords, acceptable use, mobile and remote working;
- backup and recovery, malware, logging and monitoring, vulnerability and patch management;
- supplier security, secure development (if you build software), cryptography;
- incident management, business continuity, information classification, physical security;
- screening, onboarding and offboarding, confidentiality and disciplinary rules;
- how to run internal audits, nonconformities and corrective actions, and management review.

Enter each in the **Document register** the same way (New, version, upload, submit, approve). Use the types and the review interval offered. Do not copy templates blindly: a procedure you do not follow is worse than none.

### Step 4.5. Roles and responsibilities (clause 5.3)
Open **Compliance > People > Roles**, **New** for each role: for example Information security manager, Risk owner, Asset owner, Incident handler, Internal auditor, DPO if you have one. Write the **responsibilities** and **authorities** in plain words. On the role card **assign users** with a start date: the history stays when someone leaves.

---

## Part 5. Assets, risks and the Statement of Applicability (clause 6.1)

This is the technical heart of ISO/IEC 27001 and what Stage 1 examines most. Go slowly.

### Step 5.1. List your assets
Open **Compliance > Risk > Assets**, **New**. An asset is anything that has value and that you must protect: information (client data, source code, contracts), software and services, hardware, people with key knowledge, premises, suppliers. For each:
- **type**, **owner** (a person), **classification** (for example public, internal, confidential);
- confidentiality, integrity and availability rated from **1 to 5** (how bad if it leaks, is changed, is unavailable);
- link a supplier or client where relevant.

Group similar things ("employee laptops") into one asset: 20 to 60 assets is typical for a small organisation. When an asset goes out of use click **Record the disposal** and give the date and the method.

### Step 5.2. Understand the risk scale
Open **Compliance > Risk > Heat map** to see the scale. Likelihood and impact are rated 1 to 5; the score is likelihood times impact, then banded as low, medium, high, critical. The scales come from the dictionaries and have a **method version** that changes if the scale is edited; each risk keeps the score it had. If you want a different scale, ask the administrator to edit the dictionaries **before** you create risks.

### Step 5.3. Identify and assess risks
Open **Compliance > Risk > Risk register**, **New**. For each risk write:
- the **threat** (what could happen: ransomware, lost laptop, supplier outage, insider error);
- the **vulnerability** (why you are exposed) and the **consequence**;
- the **owner** (a person who can decide and act, not a team);
- **likelihood** and **impact** *before* your controls (inherent risk).

Aim for 15 to 40 risks covering your assets and processes. Think: confidentiality, integrity, availability; people, process, technology; suppliers; physical; legal. Use the **kind** *Opportunity* for positive things you want to seize.

The risk goes through steps on the card, and the page tells you "Now: …" at each step:
1. **Mark as assessed** (needs likelihood, impact and an owner).
2. **Edit** and choose a **treatment option**: *Modify (reduce with controls)*, *Retain (accept)*, *Avoid* (stop the activity) or *Share (transfer)*, for example by insurance or outsourcing. For an opportunity the options are *Pursue* and *Ignore*. Then on the tab **Assets and controls** link the assets concerned and the **controls** that treat it (for example A.8.13 backup); you may also create an action. Click **Plan the treatment**. A retained risk needs neither controls nor actions.
3. After the controls exist, **Edit** and fill in the likelihood and impact **after treatment** (residual risk).
4. The **owner** clicks **Accept the residual risk**. Only the owner can, unless your administrator allowed delegates. Above the acceptance threshold the screen asks you to confirm, and if a top management group is set only its members can accept.

### Step 5.4. Create the actions behind your treatments
For every control you promised but do not yet have, open **Compliance > Risk > Actions**, **New**: type *risk treatment*, pointing at the risk, with an **owner** and a **due date**. The owner clicks **Start**, then **Mark as done** and writes the **result** (required). A user with the approve right clicks **Verify**. Overdue actions show on the dashboard and in your reminders. Be realistic with dates: a plan with two-year deadlines looks unserious.

### Step 5.5. The risk treatment plan
Open **Compliance > Risk > Treatment plans**, **New**. Give the label and the period, **Save**: the card lists every risk that is planned, treated or monitored, with its actions. **Submit for review**. Each risk owner opens it and clicks **Approve as risk owner**. When no owner is pending, the approver clicks **Approve**. The plan is now frozen; start a new version to change it.

### Step 5.6. The Statement of Applicability
Open **Compliance > Risk > Statements of Applicability**, **New**, choose **ISO27001 2022**: one line is created for each of the 93 controls.

1. Click **Propose controls from the risks**: controls you linked to a risk are marked *applicable* with the reason "treats a risk".
2. Click **Edit the lines** and go through **every** line. For each decide:
   - **Applicable**: yes or no;
   - a **justification** in one sentence. For an **exclusion**, the justification is mandatory and must be solid ("we have no in-house software development, so secure development controls do not apply"). Weak or missing exclusions are the most common Stage 1 finding;
   - the **implementation status**: implemented, partly, planned, not implemented;
   - the **documents** or records that prove it (point to the register entries).
3. **Save**. The page shows how many lines are still *undecided*; the SoA cannot be approved until none is.
4. **Submit for review**, then the approver reads it (**View the lines**) and clicks **Approve**.

Good practice: a control marked *implemented* must have evidence you can show in two clicks. An honest "partly, action due next month" is better than a false "implemented".

Click **Generate the PDF** on the SoA card to produce the document you will give the auditor. It carries the paraphrase notice and the audit trail anchor. **Export CSV** gives the same table for a spreadsheet.

---

## Part 6. People: competence, training, awareness (clauses 7.2 and 7.3)

### Step 6.1. What competence each role needs
Open the role card (**Compliance > People > Roles**) and, under it, **Add the competence**: write the competence ("incident response", "secure coding", "data protection basics") and the level required from 1 (basic) to 5 (expert).

### Step 6.2. Record evidence that people have it
Open **Compliance > People > Competence evidence**, **New**: choose the person (or write the name of an external person such as a contractor), the required competence this covers, the type of evidence offered in the list, the date obtained and the expiry date if any. Attach the certificate on the **Files** tab. Open **Compliance > People > Competence matrix**: it shows, for each person and role, what is covered, what **expires soon** and what is **missing**. Close the gaps: by training, by hiring, or by changing the role.

### Step 6.3. Train and raise awareness
Open **Compliance > People > Trainings**, **New**. Plan at least:
- an **awareness session for everybody** (the policy, the main rules, how to report an incident, phishing);
- role training where a gap exists.

Give the date, duration, provider, a content summary, and **say how effectiveness will be evaluated** (a quiz, a phishing test, an observation). After the session add the **attendees**, mark who attended, click **Mark as done**, attach the attendance sheet. Later click **Record the effectiveness evaluation** and write the result. "Done, effectiveness not yet evaluated" shows on the dashboard until you do.

### Step 6.4. Background checks (HR checks)
If your policy requires screening of staff, record in **People > HR checks** *that* it was done and the result word. The module records the fact, never the content of the check, because it is personal data.

---

## Part 7. Suppliers and cloud services (clause 8 and controls on suppliers)

Open **Compliance > Suppliers**, **New**. The company must already exist in Dolibarr as a third party **flagged as a supplier**. For each important supplier (cloud hosting, payroll, software providers, subcontractors who touch your data):
- describe the service, its **criticality** and its **access to data**;
- note the **certifications** (for example ISO/IEC 27001) and their **expiry**, and the contract reference;
- score each criterion from 1 to 5 (**Save the scores**), choose the **result**;
- for a **cloud** service write the **shared responsibility** (who secures what) and the **exit plan** (how you get your data back);
- **Submit for review**, then **Approve**.

The module reminds you before a certificate expires. A new evaluation of the same service supersedes the old one.

---

## Part 8. Operate the system (this is the part that takes time)

Stage 2 is about **evidence that the system runs**. From the day the scope is approved, keep these going and record them as you go.

### Step 8.1. Objectives and measurements (clause 6.2 and 9.1)
Open **Compliance > Objectives**, **New**. Set 3 to 6 objectives that follow from your policy and risks. Examples: "99% of staff complete awareness training by June", "no critical vulnerability open longer than 14 days", "restore test of backups succeeds twice a year", "all incidents assessed within 24 hours". For each:
- the **indicator**, its **unit**, the **target** and the amber threshold, whether higher or lower is better;
- the **frequency** of measurement in months and an owner.

Click **Activate the objective**. **Record a measurement** each time you measure: the status turns green, amber or red. A late measurement appears as overdue. At least two or three measurement dates before the audit make your evidence credible.

### Step 8.2. Incidents (clause 10 and incident controls)
Tell every employee that anyone can report anything. They open **Compliance > Incidents > Report an incident**, give a title, category, when noticed and what they saw: nothing else is needed. The incident handler then:
1. opens it, **Edit**s: severity, decision with reason, owner (and whether a personal data breach notification may be needed); click **Record the assessment**;
2. for a real incident click **Start the response** (an "event only" can be closed right away);
3. adds every step to the **timeline** (entries can never be edited), links affected assets and clients;
4. clicks **Mark as resolved**, writes the **lessons learned** (and who was notified), and closes it.

If it reveals a gap, click **Raise a nonconformity**. Having **zero** incidents after a year looks suspicious; a few well-handled small ones show the system works. If you have none yet, run a simulated incident exercise and record it.

### Step 8.3. Changes (clause 6.3)
Open **Compliance > Improvement > Changes**. Whenever you change the system itself (new tool, new site, new supplier, new process), create a change: its **purpose**, **consequences**, **resources**, who approves. Approve before implementing, record the implementation date and review the result. An audit loves a short, honest change log; you can export it: **Export the change log (CSV)**.

### Step 8.4. Keep the routine reviews
Items have a review date (issues, parties, risks, documents, assets, roles). Open them when due and click **Mark as reviewed**, or **Reopen** if something changed. The dashboard tile "Items due or overdue" and your agenda tell you. Do not let more than a few turn red.

---

## Part 9. Check yourself: internal audit and nonconformities (clause 9.2 and 10.2)

The standard requires that you audit yourself **before** the certification body does, with auditors who are **objective and impartial**: they must not audit their own work.

### Step 9.1. The audit programme
Open **Compliance > Audit > Audit programmes**, **New**: a label, the period (usually a year), the methods and responsibilities, and how the importance of processes and previous results are taken into account. Click **Approve** (a programme can be approved directly from draft).

### Step 9.2. Plan the audit
Click **Plan an audit in this programme** (or **Audit > Audits > New**):
- choose the programme, a label, the **scope** and **criteria** (the standard and your own rules), the planned dates;
- choose the **lead auditor** (a user) or write an external auditor's name;
- write why the auditor is **objective and impartial**: this is required to start.

For a first audit, cover the whole system: all clauses and all applicable controls, or at least a representative sample if you document why. If nobody in the company is independent of the work, use an external auditor: it is a common and acceptable solution.

### Step 9.3. Prepare the checklist
On the audit card open the **Checklist** and add questions with **Add the clauses at or under this number**, **Add the controls applicable in this Statement of Applicability** or **Add a random sample of controls** (the same seed gives the same sample). You can also add your own with **Add the question**. The questions are neutral prompts such as "Show evidence for 9.2.1".

### Step 9.4. Conduct the audit
Click **Start the preparation**, then **Start the audit**. If the lead auditor owns a process, document, risk or action of the system, the module asks you to **confirm impartiality**; the confirmation is logged. During the audit, for each checklist item write the **evidence seen** and choose the result: *conform*, *nonconformity*, *observation* or *opportunity for improvement*; click **Save the checklist**.

### Step 9.5. Record the findings
Click **Raise a finding from this item** on an item that has a result (or add a finding from the audit card). Write the statement, the evidence, and the clause or control concerned (for example 9.2.2). A **major or minor nonconformity** creates a nonconformity automatically, linked to the finding.

Do not be afraid of findings: a first audit with no finding is not credible. Auditors read finding handling as proof that the system works.

### Step 9.6. Report and close
Write the **conclusion** (Edit) and click **Report the audit**: the audit and its findings are frozen. Generate the report: **Generate the PDF** (or **Generate the ODT (editable)** if you want to add your own layout). Then handle each finding and, when all are handled, **Close the audit**.

### Step 9.7. Handle each nonconformity properly
Open **Compliance > Improvement > Nonconformities**. The card walks you, step by step, with the "Now:" hint:
1. **Correction**: what you did immediately to contain it (Edit, then **Record the correction**).
2. **Root cause**: why it happened, honestly, not "human error" (Edit, then **The cause is analysed**). Ask "why" five times.
3. **Corrective actions**: add at least one (what, owner, date). If you decide none is needed, say so and explain.
4. **Carry them out**; when all are done click **The actions are done**.
5. **Verify effectiveness**: a person with the approve right checks, some weeks later, that the problem did not return and chooses the result. If it was not effective, the NC closes as such and you **open a follow-up**.

An auditor sampling a nonconformity will want to see all five steps with dates and names. The module forces them in order.

Aim to have all NCs from your internal audit **closed or with actions in progress and on time** before Stage 1.

---

## Part 10. The management review (clause 9.3)

This is a meeting of **top management**, not of the project owner. It reviews the whole system and leads to decisions. Hold it after the internal audit and after you have some measurements.

### Step 10.1. Create it
Open **Compliance > Improvement > Management reviews**, **New**: a label, the **date**, the **chair** (the sponsor) and the **attendees**. The period of the inputs defaults to the time since the previous review.

### Step 10.2. Assemble the inputs
Click **Assemble the inputs**. The module takes a frozen snapshot of the data the standard requires, for each of: status of actions from previous reviews, changes in issues and parties, nonconformities and corrective actions, monitoring and measurement results, audit results, fulfilment of objectives, feedback from interested parties, risk assessment and treatment plan status, opportunities for improvement, adequacy of resources, supplier performance, incidents, progress of the Statement of Applicability, and the records approved by their own author. Check each input: if one is empty, fix the source data (record the missing measurements, close actions) and click **Assemble the inputs** again; discussions already written are kept.

### Step 10.3. Hold the meeting
Print or share the inputs (or **Generate the PDF** of the minutes in progress). For each input write **what was said**. Record the **outputs**:
- decisions about improvements, changes to the system, and **resource needs**: each becomes an **action with an owner and a due date**, which appears in the next review;
- a decision with no action needs none.

Include: is the system **suitable, adequate and effective**? Any change to the scope, policy or objectives? Resources needed? Be concrete.

### Step 10.4. Approve the minutes
Click **The meeting was held**, write the **conclusion** (Edit), then the approver clicks **Approve**. Every required input and every output action must be complete. The review is frozen. **Generate the PDF** for your file.

Plan the next review (at least yearly; twice a year during the first year is wise).

---

## Part 11. The final readiness check

About two to three weeks before Stage 1, go through this list, **in this order**. Tick each box honestly.

### The checklist

**Context and leadership**
- [ ] Issues, parties and legal requirements entered, reviewed, no red review date.
- [ ] Scope approved and consistent with what you tell clients and the certification body.
- [ ] Policy approved, sealed, **acknowledged by everyone** (check the acknowledgement rate).
- [ ] Roles defined, holders assigned, **top management** knows what it approved.

**Risk**
- [ ] Every asset has an owner and a classification.
- [ ] Every risk has an owner and is **assessed**; treatments planned; residual risks **accepted** by the owners.
- [ ] Risk treatment plan approved by all owners and the approver.
- [ ] **SoA** approved: no undecided line, every exclusion justified, each "implemented" has evidence you can show, "planned" items have actions with dates.
- [ ] No overdue risk-treatment action on the dashboard (or a visible, justified new date).

**People**
- [ ] Competence matrix has no *missing* or *expired* cell without a plan.
- [ ] Awareness training done and effectiveness evaluated; attendance sheets attached.

**Operation**
- [ ] Objectives active with at least two measurements each.
- [ ] Suppliers evaluated; certificates not expired.
- [ ] Incident process tried at least once (real or exercise); changes logged.

**Check and improve**
- [ ] Internal audit **reported and closed**, or at least reported with every NC planned and on schedule.
- [ ] Management review **held and approved**.
- [ ] Open nonconformities listed on the dashboard: none older than 90 days without a reason.

**Integrity**
- [ ] Open **Compliance > Audit trail** and click **Verify the chain**: it must say valid. Click **Export CSV** for the period: the last line is the **anchor** (sequence and hash). Keep that file **outside** the system (email it to yourself, store it with your backups): it proves later that nothing was rewritten.

### Do a dry run
Ask someone who did not build the system (a colleague, a consultant) to play the auditor for two hours with the **dashboard** and your documents. Typical questions to practise, and where the answer lives:

| The auditor asks | Where you answer |
| --- | --- |
| "What is your scope? Show me who approved it and when." | Context > Scope, the card and its **History** tab |
| "Who are your interested parties and what do they expect?" | Context > Interested parties |
| "Show me your risk assessment method." | Risk > Heat map (method version) and the register |
| "Why did you exclude this control?" | The SoA line and its justification |
| "Show me the evidence that this control works." | The document or record linked on the SoA line |
| "Who accepted this residual risk?" | The risk card, the acceptance and its comment |
| "How do you know your staff are competent?" | People > Competence matrix, the certificates on the evidence cards |
| "Last incident?" | Incidents, with the timeline and the lessons learned |
| "Last internal audit and what you did with its findings?" | Audit > Audits, Findings, Improvement > Nonconformities |
| "Last management review and what it decided?" | Management reviews, its outputs and their action status |
| "Has this policy been changed? Which version is in force?" | Document register, the version in force and the superseded ones |
| "Who changed this record, and what was the previous value?" | The **History** tab of the record, or the Audit trail |

If you hesitate on a question, that is a gap to fix now.

### Build the evidence package for the auditor
1. Open **Compliance > Evidence package**.
2. Choose the **standard** and the **period**, tick what to include (files of the documents in force, the audit trail of the period), and click **Build the package**.
3. When it is ready, **download** the zip. It holds the registers as CSV, PDFs of the approved documents, the files of the documents in force, an evidence index, the audit trail of the period and a checksum file `SHA256SUMS.txt`. Private notes, personal data and official standard text are **left out** unless you explicitly ask.
4. To prove the package is complete and unchanged, unzip it and run `sha256sum -c SHA256SUMS.txt`: every line must say OK. Give the auditor the zip and tell them the **anchor** printed in it: they can compare it with your system.

Send it to the certification body **only if they ask**, and only what they ask. Some auditors prefer to browse live: see the next step.

### Give the auditor read-only access (optional)
Ask your Dolibarr administrator to open **Setup > Modules > BeezICMS > External auditors**, choose a user, the **last day of access** and, if you want, the audit it is for. The user becomes a member of the group **BeezICMS external auditors (read only)**: the account can only read, access ends automatically, and every page the auditor opens is written to the audit trail. Do it for the audit days only.

---

## Part 12. The audit itself

### Before Stage 1
- Send the documents the body asked for (scope, policy, SoA, risk method, internal audit report and management review minutes if required). Use **Generate the PDF** from the records: they carry the version, the status and the anchor.
- Brief the people who will meet the auditor: what is the policy, what is their role, how to report an incident, where to find the procedures. They should answer truthfully and simply. Nobody needs to know everything: "I would look it up in the register" is a good answer.

### During the audit
- Stay calm and **honest**. Never invent a record, never edit something to look better. The audit trail would show it.
- Answer the question asked, show the record, do not volunteer unrelated things.
- Note every observation or finding. If you disagree, discuss it with the evidence, politely.
- Keep the module open for live look-ups, but let the auditor choose what to look at.

### After Stage 1 and Stage 2: findings
The body reports **nonconformities** (major or minor) and **observations**. For a Stage 1 finding, fix it before Stage 2. For each finding **create a nonconformity in the module** (source: external audit), analyse the root cause, add corrective actions, verify effectiveness: the same process as Part 9.7. The body will ask for your corrective-action plan within a deadline (often 30 to 90 days) and, for major ones, evidence that it works.

### After certification
A certificate is a start, not an end. Over the next three years:
- run **internal audits** each year (a part of the system each time, all of it over the cycle);
- hold the **management review** at least once a year;
- keep measuring objectives, reviewing risks and documents, training new staff;
- treat every incident and nonconformity through to closure;
- prepare for the yearly **surveillance** audit exactly as above, with less effort because most evidence already exists.

---

## Appendix A. The ten mistakes that cost most time

1. **Scope too broad.** Start with what you control; extend later with a scope change.
2. **A copied policy nobody follows.** Write less, follow it.
3. **Risks with no owner or an owner who does not know.** Tell people.
4. **SoA exclusions without a reason**, or "implemented" without evidence.
5. **Self-approval of everything.** Involve top management; use the top management group.
6. **No evidence of operation.** Start recording measurements, trainings and reviews early.
7. **Internal audit by the person who built the system.** Use an independent auditor.
8. **Management review as a formality.** It must produce decisions and actions that you then follow.
9. **Last-minute documents.** Dates are visible; the audit trail is immutable.
10. **Nonconformities left open and forgotten.** Close them, or show they are on schedule.

## Appendix B. If you start with ISO 9001 or ISO/IEC 42001 instead

- **ISO 9001 (quality).** Same parts 1 to 11. There is no Annex A: your SoA does not apply. Instead, your processes, customer requirements, product and service controls, customer feedback and complaints (record them as nonconformities with source *complaint*) and objectives carry the system. Activate the standard in the catalog (Step 2.5).
- **ISO/IEC 42001 (AI management).** Same parts. In addition: use **Compliance > AI > AI systems** to list every AI system you provide or use (role, life cycle stage, data, human oversight, clients), and **AI impact assessments** for each, approved and frozen. The dashboard warns about an active AI system without an approved impact assessment. There is an Annex of 38 controls and its SoA works like the one in Part 5.6.
- **Several standards.** Tag each record with the standards it serves (tab **Standards and evidence**): a single risk register, policy set and audit programme can serve all of them, which is the point of the module.

## Appendix C. One-page summary

1. Decide scope, sponsor, body (Part 1). 2. Set up rights, top management group, activate the standard (Part 2).
3. Issues, parties, legal, processes, scope approved (Part 3). 4. Policy approved and read; documents; roles (Part 4).
5. Assets, risks, treatment, SoA approved (Part 5). 6. Competence, training (Part 6). 7. Suppliers (Part 7).
8. Operate and record (Part 8). 9. Internal audit and close the NCs (Part 9). 10. Management review (Part 10).
11. Readiness checklist, dry run, trail verified, evidence package (Part 11). 12. Audit, fix findings, keep going (Part 12).
