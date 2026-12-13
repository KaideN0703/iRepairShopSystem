# 05 — Prioritized Revision Checklist

Each item points to its finding ID in [02](02-DOCUMENTATION-AUDIT.md) or [04](04-DIAGRAM-AUDIT.md).
The priorities assume a panel defense: **P1** = a panelist could fail or seriously question you on it (factual errors, academic-integrity issues); **P2** = visible inconsistency; **P3** = polish.

**Do this last:** freeze the code (commit the 5 uncommitted backup/admin files), then re-run tests and re-take screenshots. Several fixes depend on the final build (P1-03, P2-15).

## P1 — Critical (fix before submission)

- [ ] **P1-01 References ↔ citations** (C2-01, C2-02). Add the 8 cited-but-missing works (Colastre, Yu, Lanuzo, Atakay, Chennamsetty, Dewi, Takeanngam, Yaqin) to the References. Cite or remove the 11 uncited entries (Elec, Indrayana, Juanir, Kinasih, Liliana, Mia, Pascual, Pratama, Tanaman, Teo, Zaimah). *Do not invent details: take each entry from the actual paper.*
- [ ] **P1-02 Move References after Chapter V** (G-06).
- [ ] **P1-03 Update the test results** (C4-34, C4-35, C5-01). Replace "99 tests / 1,262 assertions" in 4.5.1, Table 9 and 5.1 with a fresh run on the final commit. This audit's run on the working tree was **311 tests, 309 passed, 2 skipped (MySQL-only), 3,677 assertions** on 2026-12-13; your final numbers may differ. Fix the "11 personal password tests" claim (the suite has 4 own-password tests).
- [ ] **P1-04 Fix the wrong workflow order in 4.5** (C4-27): technicians claim **after** customer approval, not before diagnosis. Also fix 4.2's "assigned technician prepares the quotation" (C4-04).
- [ ] **P1-05 Fix the outdated or nonexistent code excerpts in 4.5.4**: `lookupTicket` → `findReference` (C4-53); stock-count delta (C4-56); attachPart message (C4-58); warranty `firstOrCreate` (C4-60); password rules (C4-61).
- [ ] **P1-06 Own-password "session reset" claim** (C4-62). The text says token rotation, other-session sign-out and session regeneration happen; the code does none of them. **Choose one:**
  - (a) remove those claims from 4.5.4 and Table 9, **or**
  - (b) ask the developer to add `$user->signOutEverywhere()` and `$request->session()->regenerate()` to `AccountController::updatePassword`, with a test (a code change, outside this read-only audit).
- [ ] **P1-07 Release signature wording** (C1-10, Obj 1.3.2.4). The text implies a required signature; the code makes it optional. Change the text to "optional signature" or ask for a code change.
- [ ] **P1-08 Deployment contradictions** (C1-15, C3-03, C3-11, C4-12). Remove "deploy each module", "Upon the deployment…", and "deployment on the shop's server (Aug 23)". Use "local development setup" consistently.
- [ ] **P1-09 Missing Chapter III sections** (C3-01). Add data-gathering instrument, procedure, respondents' number and selection, data analysis, and testing method, or fix the cross-references to 3.5 and 3.9.
- [ ] **P1-10 Remove the database-fallback sentence** in 4.5 (C4-30). The fallback was removed from the code.
- [ ] **P1-11 PHP version statement** in Figure 16 (C4-41): the project declares `^8.4.1`, not 8.3.

## P2 — Major consistency (fix before the final defense copy)

- [ ] **P2-01 Rename flowchart captions** "… Dashboard" → "… Flowchart" (C4-06) and insert heading 4.2.2 Context Diagram (C4-07).
- [ ] **P2-02 Fix Figure 3 label** "Select Inventory Operation" → "Select Administrative Module" (Fig. 3).
- [ ] **P2-03 Rebuild the ERD** (Figs. 10–11). Remove `monthly_revenues`; add `repair_order_payments`, `repair_order_releases`, `repair_ticket_devices`, `customer_addresses`, `warranty_claim_logs`, `warranty_claim_parts`, `customer_reviews`, `review_images`, `services`, `psgc_*`. Update the 4.2.4 text (C4-08). Preferably generate it from the migrated schema.
- [ ] **P2-04 Add Inquiry Management and Warranty Claim processes to the Level-1 DFD** (Fig. 9); rename D5 to "Invoices & Payments".
- [ ] **P2-05 Make the use-case diagram and its text match** (Fig. 12, «include»/«extend» described but not drawn). Add the missing technician warranty tasks, the cashier/technician inquiry replies, and the manager cancel/decision use cases.
- [ ] **P2-06 Gantt labels**: "QR scanner" → "barcode scanner"; "Local server deployment" → "Local development setup"; align "post-defense" with the text (C4-13, C4-14).
- [ ] **P2-07 Title / QR / barcode wording** (G-02, C2-04). Define once: QR = customer tracking from the intake receipt; Code 128 barcode = parts. Fix 1.7.18 "with barcode tracking" and the context diagram label.
- [ ] **P2-08 Re-target the literature** (C2-04, C2-05, C2-08). Use barcode-inventory studies for parts scanning; correct the Dewi synthesis (customers have no roles); add literature for warranty and RBAC; add a Synthesis paragraph.
- [ ] **P2-09 Warranty duration** (C1-06, C1-21): "seven days by default, configurable by the administrator".
- [ ] **P2-10 Scope additions** (C1-13): add landing-page content management, multi-device order payment/release, review photos, forgot-password, staff QR/job scan lookup.
- [ ] **P2-11 New limitations** (C1-16): full payment only (no partial/down payment); synchronous email; uploaded files not in backups.
- [ ] **P2-12 Role descriptions** (C1-17 to C1-19, C4-21, C4-28): technicians and cashiers have inquiry access; the cashier converts rejected claims; the manager can also transfer and record decisions; the admin cannot claim.
- [ ] **P2-13 Domain name** (G-04): one spelling.
- [ ] **P2-14 Laravel version** (C4-25): 13.40.0 → the version in the final `composer.lock` (currently 13.46.0).
- [ ] **P2-15 Re-capture outdated screenshots**: Landing page Figure 54 (C4-44); Backup Figure 32 after the S3 removal is committed (C4-45). Spot-check all others.
- [ ] **P2-16 Testing tables** (C4-36 to C4-39): map test IDs A02–A64 to PHPUnit methods in an appendix; change M03 status to "Gap confirmed"; reconcile M08/M09 "Passed" with Figure 32 and 5.3.
- [ ] **P2-17 Repair order vs job order wording** (C4-03, C1-09): use "repair order (one reference)" and "job ticket (per device)" consistently; tracking uses the repair-order reference only.

## P3 — Polish

- [ ] **P3-01 Numbering**: definitions 1.7.13–1.7.23 → 1.6.13–1.6.23; tables start at 1; replace "Figure XX (09–19)"; renumber "Table 10.1" (G-05).
- [ ] **P3-02 Apply Word heading and caption styles**, then generate TOC, LOF, LOT (G-01).
- [ ] **P3-03 Spelling**: "Deployement" (Fig. 1); "made-up" → "made up", "written-down" → "written down" (1.1).
- [ ] **P3-04 Tense in Chapter II**: "will follow" → past/present (C2-07); APA "Umar and Ahnafi" (C2-03).
- [ ] **P3-05 "Real-time" wording** → "up-to-date tracking and automatic email updates" (C2-06).
- [ ] **P3-06 Hardware table**: explain the camera's purpose (C4-18); one scanner connection type, USB or Bluetooth (C4-17).
- [ ] **P3-07 Software table**: MySQL 8 (SQLite only for tests); Node 20.19+ / 22.12+ (C4-19, C4-20).
- [ ] **P3-08 Cost tables**: fill in the blank Domain and Printing rows or explain "Partial" (C4-15); add an AI-use disclosure if your college requires one (C4-16).
- [ ] **P3-09 Installation**: format commands as code blocks; state that no queue worker is needed (C4-42, C4-43).
- [ ] **P3-10 Add screenshots** for the intake receipt with QR (it supports the title), inquiry form, review form, services management, warranty claim detail and repair-order payment (C4-46).
- [ ] **P3-11 Flowchart completeness**: add Unrepairable/Cancelled exits and "revise declined estimate" to Fig. 2; warranty tasks to Fig. 5; cancel and decision steps to Fig. 6 (04).

## Verification after revising

- [ ] Run `php artisan test` on the final commit; copy the exact numbers, date and commit hash into 4.5.1.
- [ ] Run `php artisan migrate:fresh` on a scratch MySQL database and regenerate the ERD from it.
- [ ] Search the manuscript for: `99`, `1,262`, `13.40`, `8.3`, `fallback`, `monthly_revenues`, `lookupTicket`, `QR scanner`, `Dashboard` (in figure captions), `irepairs`, `Figure XX`.
