# BeezICMS walkthrough: a first ISO/IEC 27001 cycle

Prerequisites: the module is enabled, you are an administrator (or have the BeezICMS rights), `BEEZICMS_APPROVAL_SEPARATION` is 1 (default: you will type a justification when you approve something you wrote yourself). The catalog is already loaded.

1. **Compliance > Catalog > Standards**: ISO/IEC 27001 and the Harmonized Structure are active. Browse the requirements.
2. **Context > Scope**: New, type the scope statement, tick the standards on the tab *Standards and evidence*, Submit for review, Approve (justification if you are the author). Try to edit it: refused, use *New version*.
3. **Context > Issues** and **Interested parties**: add a few. Add one issue marked *This is the answer to the climate change question* (the dashboard warning disappears). Every party needs *Addressed through the management system* yes or no.
4. **Documents > Document register**: New (type Policy), add a version 1.0 on the card, open the version, tab *Files*, upload a file, Submit, Approve. The file is now sealed (tab *Files* shows the badge and the hash); the document is *In force*. Add version 1.1 with a change summary and approve it: 1.0 becomes superseded.
5. **Risk > Assets**: add two assets. **Risk > Risk register**: New risk with an owner, likelihood and impact; *Mark as assessed*; on the tab *Assets and controls* link the assets and a control such as A.8.13; choose a treatment option (Edit) and *Plan the treatment*; fill in the likelihood and impact after treatment (Edit) and *Accept the residual risk* as the owner (confirm if above the threshold). Open **Risk > Heat map**: click a cell.
6. **Risk > Actions**: create a risk treatment action on the risk, start it, mark it done with a result.
7. **Risk > Treatment plans**: New, Submit for review, each risk owner clicks *Approve as risk owner*, then Approve.
8. **Risk > Statements of Applicability**: New (ISO27001 2022): 93 lines are created. *Propose controls from the risks*, then *Edit the lines*, decide every line (justify exclusions), Save, Submit for review, Approve. *Export CSV*.
9. **Compliance > Audit trail**: see every step; *Verify the chain*; export a range to CSV (the last line is the anchor). Each card has a *History* tab.
10. On the card of the SoA or of an audit, click *Generate the PDF* or *Generate the ODT (editable)*: the file appears in the *Files* tab.
11. **Compliance > Export**: request an evidence package, wait for the cron queue (or run it from the page), download the zip and check `SHA256SUMS.txt`.

Command-line checks (they roll back): see `README.md`.
