# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Two primary audiences, each owning its own surfaces. Neither outranks the other; a trade-off is settled by whose surface it is.

- **Customers in and around Cotabato City**, mostly on mobile phones. They own the public surfaces: the landing page (`/`), the inquiry form, the inquiry conversation (`/inquiry/c/{token}`), the repair tracking portal (`/track`) and public reviews (`/customer-reviews`). Their jobs: find out whether the shop can fix their device, ask about it before visiting, approve or decline a quotation, follow a repair from drop-off to pickup, and leave a review.
- **Shop staff** on the shop PC, all day, signed in at the private staff login. They own the staff workspace. Five roles, each with a different daily job:
  - **Administrator:** everything, including users, permissions, settings, backups and the audit trail.
  - **Shop Manager:** oversight, mostly read-only; assigns technicians and decides on escalated warranty claims.
  - **Technician:** diagnoses, quotes and repairs the devices assigned to them and they can claim some devices dont have technicians assigned yet.
  - **Inventory Staff:** parts, stock counts, suppliers and purchases.
  - **Cashier:** takes payment on eligible repairs and releases devices to customers.

## Product Purpose

iRepairLink runs iRepair Gadget Service Center, a phone, tablet and laptop repair shop in Cotabato City. On the customer side, it helps someone decide to bring a device in and keeps them informed until pickup. On the staff side, it carries every repair from intake through diagnosis, quotation, parts, repair, payment, release and warranty, so nothing depends on memory or paper.

It is a real shop's system going live with real customers and staff. It started as a capstone project, which is why it has architecture documents and test suites. Every change must hold up in daily use, not just in a demo.

Success: customers can check on a repair without calling the shop; staff can see at a glance what is waiting on them; money, stock and device custody records are correct.

## Positioning

A trusted, local, walk-in shop in Cotabato City. Customers can visit during shop hours without an appointment. The online tools serve the visit and support the physical shop; they do not replace it.

## Operating Context

- **The repair journey:** inquiry (optional) → intake at the counter → diagnosis → quotation → customer approval (at the counter or online in the portal) → parts and repair → quality check → ready for pickup → payment → release → warranty.
- **One repair order can hold several devices.** Each device is a job with its own status, quotation, invoice and release.
- **References:** customers track with a repair order reference (`REP-YYYY-…`); inquiries use `INQ-YYYY-NNNN`, and the inquiry conversation is opened with a private email code or link. Staff job numbers (`JOB-…`) are internal and are not accepted by the public tracking page.
- **Payments:** Cash, GCash or bank transfer. Electronic payments must match the approved amount exactly; cash may include change.
- **Printed documents:** receipts, quotations, and order and release documents are printed or saved from the browser.
- **Email:** the shop sends status updates, quotations, receipts, inquiry codes and replies from its own email account (SMTP set in admin settings).

## Capabilities and Constraints

- **Stack:** Laravel 13 with Blade templates, Alpine.js and Tailwind CSS v4 built with Vite, on MySQL. Server-rendered pages; no SPA framework.
- **Frontend rules:** do not add React or Next.js or migrate the frontend. shadcn/ui is the reference for component design, translated into reusable Blade components and Tailwind. No keyboard shortcuts in the staff workspace; they were removed on request.
- **Shop facts live in admin settings,** not in code: name, tagline, addresses, phone numbers, hours, warranty text, payment methods, map, Facebook and Messenger links. Public pages show a block only when its setting is filled in. The Google reviews link is the one exception: it is set with `SHOP_GOOGLE_REVIEWS_URL` in `.env` (read in `config/shop.php`).
- **Services:** the list on the landing page comes from the admin services table, in three categories plus "Other concern": Unlock, Replace and Repair. A price appears only when staff set one; otherwise the page says nothing about price.
- **Permissions:** each role's access is controlled per module in admin and enforced on the server. Design must never show an action a role cannot take.
- **Undecided:** where the app will be hosted (shop PC or online server), and the shop's final contact email.

## Brand Commitments

- **Names:** the shop is **iRepair Gadget Service Center**; the system and website are **iRepairLink**.
- **Colors:** black and orange, with a dark mode. Both are binding.
- **Voice:** simple, everyday English that a customer reads once and understands. No marketing filler.

## Evidence on Hand

- **Customer reviews:** real reviews in the database, shown only when published and moderated. The reviews section is hidden when there are none.
- **Before-and-after photos:** `public/images/before-after-housing.jpg` and `public/images/before-after-lcd.jpg`.
- **Icons:** favicon and app icons in `public/` (`favicon*.png`, `apple-touch-icon.png`, `android-chrome-*.png`).
- **Shop details:** the real address and phone numbers are stored in admin settings. The code's default `contact_number` (`+63 917 555 0192`) is a placeholder and must never be shown as real.
- **Not on hand:** no published price list, no testimonials outside the reviews table, no repair counts, ratings or years in business beyond what the database shows, and no certifications or partner logos. Do not invent any of them.

## Product Principles

1. **The shop is the product.** Online tools exist to get customers into the shop with confidence and keep them informed until pickup.
2. **Never claim what the shop hasn't confirmed.** Prices, hours, warranty terms and promises come from settings and data, or they are not shown.
3. **Each screen serves the role in front of it.** Staff see only the work and actions their role owns; customers see only their own repair or inquiry.
4. **Records must be correct before they are pretty.** Money, stock, device custody and status history come first; the interface reflects them and never hides them.
5. **One clear next step.** Every screen makes the customer's or staff member's next action obvious, without repeated or competing paths.

## Accessibility & Inclusion

- Text contrast at least 4.5:1, in light and dark mode.
- Tap targets at least 44px on public pages.
- Respect reduced-motion preferences; animate only transform and opacity, 500ms at most.
- Progressive enhancement: public pages work without JavaScript.
- Mobile first for customer surfaces, tested at 390px wide.
