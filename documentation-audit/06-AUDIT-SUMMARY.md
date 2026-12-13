# 06 — Audit Summary and Recommendations

**Project:** REPAIRLINK (UI brand "iRepairLink") for iRepair Shop, Cotabato City
**Document audited:** `Capstone-Documents/REPAIRLINK_FINAL_DOCUMENT.docx` (8.9 MB; 5 chapters; 63 images). Not modified.
**Code audited:** branch `landing-page-polish`, latest commit `9f56474`, plus 5 uncommitted files (backup S3 removal) · Laravel 13.46.0 · PHP 8.4.1
**Audit type:** read-only. No code, database or document was changed; the only files written are in `documentation-audit/`.

## Verdict

**The system meets every specific objective in Chapter I. The manuscript describes the system correctly in substance but is out of date in its details, and it has academic-integrity problems in its references.**

| Area | Rating | Comment |
|---|---|---|
| Problem → objective → feature logic | ✅ Strong | All 5 problems map to 5 objectives, and all 5 objectives are implemented and tested |
| Functional accuracy of the text | ⚠️ Good, with errors | Of the 102 checkable rows in 02 (excluding ➕ and ❓), 31 are exact, 40 partly correct and 31 wrong or outdated |
| Diagrams | ❌ Needs rework | The ERD shows a dropped table and misses 10+ tables; the DFD lacks the inquiry and warranty processes; flowcharts are captioned "Dashboard" |
| Testing chapter | ❌ Outdated | It reports 99 tests; the current suite has 311 (309 passed, 2 skipped) |
| Source-code excerpts (4.5.4) | ⚠️ 9 of 16 match | 1 matches partly; 6 are wrong (1 method does not exist, 5 differ from the current code) |
| Literature review | ❌ Integrity risk | 8 works are cited but have no reference entry; 11 entries are never cited |
| Methodology | ❌ Incomplete | Sections 3.5–3.7 and 3.9 are referenced but missing |

## Finding counts

| Source | ✅ | ⚠️ | ❌ | ➕ | ❓ | Rows |
|---|---|---|---|---|---|---|
| [02 Documentation](02-DOCUMENTATION-AUDIT.md) | 31 | 40 | 31 | 3 | 8 | 113 |
| [04 Diagrams](04-DIAGRAM-AUDIT.md) (element-level rows) | 28 | 30 | 13 | 2 | 1 | 74 |

Counted mechanically from the status column of each table row. A row can hold more than one item, so treat these as row counts, not issue counts.

## Top 10 findings

1. **References and citations do not match** (C2-01/02). 8 cited studies are missing from the References and 11 listed references are never cited. This is the most serious issue for a panel.
2. **The test results are outdated** (C4-34). The manuscript says 99/99 tests with 1,262 assertions; the actual run gave 311 tests (309 passed, 2 MySQL-only skips) and 3,677 assertions.
3. **The workflow order in 4.5 is wrong** (C4-27). Technicians claim jobs *after* customer approval, not before diagnosis.
4. **The password "session reset" claim is false** (C4-62). Changing your own password does not rotate tokens or end other sessions; only an admin reset does.
5. **The ERD is out of date** (Figs. 10–11). `monthly_revenues` was dropped; the order payments/releases, warranty claim logs/parts, reviews, services, customer addresses and PSGC tables are missing.
6. **The DFD omits two core processes** (Fig. 9): inquiry management (Objective 1) and warranty claim processing.
7. **Deployment is contradicted** (C3-11, C4-12, Gantt). The text says "not deployed" but also "upon deployment" and "deployed on the shop's server Aug 23".
8. **QR vs barcode wording is inconsistent** (G-02, C2-04, Gantt). The title says QR tracking, 1.7.18 says barcode tracking, the Gantt says "QR scanner", and the RRL justifies parts scanning with QR studies. The code uses QR for customer tracking and Code 128 for parts.
9. **Wrong or nonexistent code excerpts** (4.5.4): `lookupTicket` does not exist, and the stock-count delta, attachPart message, warranty creation and password rules all differ from the code.
10. **Release signature** (C1-10). The text implies a required signature; the code requires an identity confirmation and makes the signature optional.

## What the documentation gets right (verified)

- Five staff roles, their separation of duties, and the manager's inability to change stock, repair or collect payment.
- 14 internal statuses and the 8-stage customer timeline.
- Code 128 parts labels; lookup-only keyboard-wedge scanning; no camera scanning; no QR labels for parts.
- Full payment by Cash, GCash or bank transfer; change calculation; locked approved price.
- Automatic warranty on release (7-day default) and the full claim lifecycle, including conversion to a paid order.
- Default 10% markup, purchase-driven price updates, price history, physical stock counts.
- Limitations: no SMS, no payment gateway, no PO or receiving inspection, not deployed, no formal UAT.
- Chapter V correctly calls the benefits "expected", not proven.

## Implemented but undocumented

Landing-page content management (services catalogue, hours, maps, social links); multi-device order-level payment and release; customer review photos and moderation; forgot-password reset; the staff scan box that also opens repair orders and job tickets; audit-trail CSV export. Off-site backup by email is mentioned only in passing.

## Approved requirements not implemented

**None.** Every requirement in 1.3.2 exists in the code. Two documented *details* are not implemented as written (a required release signature; session reset on own password change). Fix the text or the code; see [03](03-OBJECTIVES-TRACEABILITY.md#approved-requirements-with-missing-implementation).

## Recommendations

1. **Freeze the code first.** Commit or discard the 5 uncommitted backup/admin files, then re-run the tests, re-take the screenshots and regenerate the ERD from that commit, so the manuscript describes one fixed version.
2. **Fix the P1 items in [05](05-REVISION-CHECKLIST.md)** before anything else. References and test results carry the most defense risk.
3. **Decide on the two code-vs-text gaps** (signature, password session reset). The documented behaviour is the better design. If you keep the text as it is, the code needs a small change and a test. That change is outside this read-only audit; ask for it separately.
4. **Use the uncited references.** They cover barcode inventory, warranty claims and RBAC, which match the build better than the QR-inventory studies now in Chapter II. Read each paper before citing it.
5. **Add an appendix** that maps test IDs (A/B/M) to PHPUnit methods or test logs, so panelists can trace every reported result.

## Verified findings vs. assumptions

| Category | Basis |
|---|---|
| **Verified** (✅ ⚠️ ❌ ➕) | Read directly from routes, policies, services, models, migrations and tests, or from the automated test run on 2026-12-13 |
| **Not verifiable** (❓) | Interview content, DTI statistics, sprint and meeting dates, the Windows/Brave environment, manual acceptance results (M01–M11), browser test results (B01–B13), test-ID assertion counts, reference DOIs and paper contents |
| **Assumption, stated where used** | Figure 54 is judged outdated because `welcome.blade.php` changed after the images were embedded and the navigation labels differ. The other screenshots were not compared pixel by pixel; they were flagged for a spot check only |

---

## Audit progress record (for resuming)

| Step | Status |
|---|---|
| DOCX extracted (text, 6 tables, 63 images) using Python stdlib; pandoc/python-docx not installed | ✅ Done |
| Diagrams inspected: Figs. 1–13 | ✅ Done |
| Screenshots: Fig. 54 compared with the code; the others listed for re-capture | ⚠️ Partial (no live browser comparison) |
| Routes (`routes/web.php`, `routes/console.php`) | ✅ Done |
| Roles, permission matrix, 6 policies, middleware | ✅ Done |
| Services: RepairTicket, InvoicePayment, Warranty, Inventory, StockCount, CustomerPortal, Backup, ReportAnalytics, Barcode/QR | ✅ Done (key methods) |
| Controllers: Auth, Account, Admin (settings/services/backups), Inventory, Invoice, RepairOrder, Dashboard scan, Inquiry, Warranty, CustomerReview | ✅ Done (key methods) |
| Migrations: table inventory and spot column checks | ✅ Done |
| Events and listeners (notifications) | ✅ Done |
| Full PHPUnit run | ✅ Done: 311 / 309 passed / 2 skipped / 3,677 assertions |
| Not reviewed in depth: Blade views (beyond the landing nav and parts label check), `PhilippineAddressService`, `GlobalSearchController` internals, `CustomerReviewService`, seeders | ⏭ Out of scope for document consistency |
| Not done: online verification of references; live browser walkthrough | ⏭ Intentionally skipped (external requests; read-only audit) |
