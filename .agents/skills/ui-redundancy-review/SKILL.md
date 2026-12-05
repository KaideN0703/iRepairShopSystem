---
name: ui-redundancy-review
description: Review and simplify iRepairLink interfaces and repair-shop workflows. Use before building, changing, or reviewing public or staff pages, Blade components, actions, forms, navigation, status displays, or user-facing workflow steps. Detect duplicate UI and overlapping functionality, reuse business rules, compare role-specific views, and verify the result in a browser and with relevant tests.
---

# iRepairLink UI redundancy review

## Trace the workflow

1. Identify the actor, their goal, the entry point, and the outcome. Read the affected named routes, middleware, controller, policies, models or services, Blade views, and existing tests. Trace related public and staff surfaces for the same action or status.
2. Verify the current domain rules in code. Start with `User`, `RolePermission`, and `app/Policies` for access. Check the workflow service and database constraints before changing a step or its presentation. Use `docs/architecture` as orientation and check the current code when it differs.
3. Compare the reachable states and views. Look for repeated entry points, duplicate submissions, repeated data entry, unnecessary handoffs, and different UI paths that produce the same outcome. Keep approvals, payment and custody checks, audit history, and permissions that serve a distinct business purpose. Trace the effect of a removed step through every affected role and route.

## Apply the standards

- Use one primary control per action in a given context. Remove unnecessary repeated buttons, headings, labels, badges, cards, status indicators, and explanatory text. Give each retained element an identifiable purpose. Keep accessible field labels, meaningful summaries, and shortcuts that serve a distinct context. Check which responsive controls are actually visible and reachable together.
- Reuse the existing route and workflow operation for equivalent actions. Remove needless clicks, confirmations, and repeated input within scope. Preserve the repair shop's handoffs for intake, diagnosis, quotation and customer authorization, assignment, parts use, quality checks, payment, release, and warranty as applicable to the case.
- Keep one domain authority per business decision and status transition. Use `RepairTicket` and `RepairTicketService` for ticket and device lifecycle rules and `RepairOrderService` for the multi-device roll-up. Check `InvoicePaymentService` for payment and release, and `WarrantyClaim` and `WarrantyService` for claim state. Derive user-facing labels and action availability from those owners. Keep Blade and Alpine focused on presentation and interaction. Treat financial state, device custody, order summaries, and repair progress as distinct concepts where the shop uses them independently.
- Check `resources/views/components`, `resources/views/partials`, and the relevant layouts before adding UI. Reuse a Blade component for repeated markup with the same purpose. Extend its inputs only when the variation is shared. Pass prepared data and role-aware action availability from the server into the view.
- Use consistent layout, terminology, status meanings, and control patterns across roles. Tailor visibility and available actions to each role and enforce authorization on the server. Use clear customer language, semantic HTML, visible focus, accessible names, readable contrast, usable touch targets, and text or icons alongside color for meaningful state.

## Verify before completing the task

- For user-facing changes and UI reviews, use `webapp-testing` or an available browser to inspect the rendered UI and walk the relevant workflow. Check affected staff roles and public views, relevant desktop and mobile widths, keyboard flow, focus, and the applicable success, empty, error, disabled, or denied states. Check that each visible control serves a purpose, intended actions work, and equivalent statuses agree across surfaces. For checks that save records or send notifications, use isolated test data with outbound notifications disabled or faked.
- Run the narrowest relevant existing Laravel tests with `php artisan test --compact`. Add or update a focused regression test when behavior changes and existing coverage misses it. Cover each changed authorization boundary, status transition, or business side effect that matters. Follow the existing test and formatting rules in `AGENTS.md`.
- Report the roles, pages, states, and tests actually checked. If a browser or test check is blocked, name the blocker and the remaining verification.
