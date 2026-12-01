# Structure analysis: importing a standard's structure

The catalog holds the **structure** of a standard (clauses, control groups, controls, numbers, paraphrased titles, mappings), never its official text. Phase 2 adds two sources besides the CSV/JSON package. Both produce a catalog package that you review on the import page before anything is written.

## NISO STS XML
`BeezicmsStructureParser::parseSts()` reads the section tree (`sec`, `label`, `title`) and keeps the numbering and the nesting. Annex controls are classified as `control`, headings that only group controls as `control_group`, numbered clauses as `clause`. Titles are carried over only when you choose that mode; by default titles are left for a BeezNest paraphrase (`is_paraphrase = 1`).

## PDF (best effort)
`parsePdf()` runs `pdftotext` (must be installed; `pdfAvailable()` tells) and `parseText()` detects numbered lines (`4`, `4.1`, `A.5.1`). Layout, columns and page headers can produce wrong splits: always read the preview.

## Common rules
- `normalizeKey()` turns a number into the catalog key; `classify()` decides the type from the key shape and the parent.
- `toPackage()` builds the same rows as the CSV package, so the importer rules apply: dry run first, idempotent, never deletes, a human-typed value is never overwritten, trail row per change.
- Parsed text is not stored as official text. If you need it for internal reference, use the per-entity `requirement_text` table, with `verified_by` and `verified_on`; it is never exported by default.
- Test fixtures are synthetic: `test/cli/import_doc_check.php`.
