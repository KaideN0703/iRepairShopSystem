---
name: ui-redundancy-review
description: Review and simplify iRepairLink UI and repair-shop workflows. Use for every frontend task involving public or staff pages, Blade, components, navigation, forms, status displays, or user-facing interactions. Detect generic AI design patterns, fix confirmed issues within scope, preserve business rules and role permissions, and verify the rendered result in a browser.
---

# iRepairLink UI redundancy review

## Choose relevant skills

- Use Impeccable for design critique, visual hierarchy, and refinement. Select the playbook that fits the affected surface.
- Use Frontend Design when building or reshaping a layout, component, or visual hierarchy. Adapt its guidance to the established iRepairLink design and the role's tasks.
- Use Web Design Guidelines for web UI reviews, including responsive layout, accessibility, and interaction checks. Open only the references needed for the task.
- Include the relevant checks and rendered evidence in any delegated UI review. The implementing agent owns corrections and the final browser verification.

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

## Detect and correct generic AI design patterns

Design around what each role needs to see, decide, or act on in the shop. Put functionality first, keep interactions simple, and reuse established patterns before introducing new ones. Aim for a professional, minimalist, accessible interface with clear reading order, familiar controls, and realistic repair-shop handoffs.

Inspect the source and rendered interface on every frontend task. Run Impeccable's existing detector (`impeccable detect --json`) on the affected web surfaces when available. Use its findings as leads and confirm their impact in the rendered interface. Judge patterns by how they affect this workflow, regardless of how the interface was authored.

- **Layout and hierarchy.** Flag generic dashboard templates, oversized metric strips, decorative overview sections, equal-weight cards, inconsistent spacing, and layouts that offer every role the same actions. Lead with the role's current task, the information needed to decide, and the primary action. Use existing lists, tables, or plain sections when they communicate the content clearly.
- **Surfaces and visual effects.** Flag excessive rounding, nested cards, borders, badges, shadows, gradients, glassmorphism, and decorative effects. Keep visual treatments that establish grouping, communicate state, or support the product's established identity.
- **Repeated content and controls.** Look for duplicate headings, buttons, labels, statuses, and descriptions. Remove filler and give each remaining element a distinct purpose. Preserve accessible labels, useful context, and meaningful feedback.
- **Typography and color.** Flag generic type treatments, inconsistent colors, and weak hierarchy or contrast. Use established type, color, and spacing tokens. Use typography and spacing to clarify reading order and keep status understandable without color alone.
- **Icons, motion, and interactions.** Remove excessive icons, decorative animation, and unnecessary descriptions, panels, or steps. Keep icons that aid recognition and motion that communicates feedback or continuity. Respect reduced-motion preferences. Keep confirmation and approval steps that protect customer consent, payments, custody, or inventory.

## Verify before completing the task

- For every frontend implementation, use a browser to inspect the affected interface and relevant states before completion. Capture a baseline when an existing page is available. Critique the rendered reading order, primary action, spacing, readability, and fit for the user's role. Identify unnecessary elements and record concrete evidence for confirmed design problems.
- Correct confirmed problems within the authorized scope as part of implementation. Render the updated interface again and verify the fixes. For review-only requests, report confirmed findings and recommended corrections.
- Use `webapp-testing` or another available browser. Walk the changed workflow at relevant desktop and mobile widths. Check affected roles, keyboard operation, visible focus, contrast, and applicable success, empty, error, or denied states. Verify that the intended actions work and equivalent statuses agree across roles. Use isolated test data and disable or fake outbound notifications for checks that modify records or send messages. Browser evidence is required for a completed frontend verification. If browser access is blocked, document which checks remain unverified.
- Run the narrowest relevant existing Laravel tests with `php artisan test --compact`. Add or update a focused regression test when behavior changes and existing coverage misses it. Cover each changed authorization boundary, status transition, or business side effect that matters. Follow the existing test and formatting rules in `AGENTS.md`.
- Report the roles, pages, states, and tests actually checked. If a browser or test check is blocked, name the blocker and the remaining verification.
