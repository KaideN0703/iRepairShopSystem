---
name: iRepairLink
description: The visual system of iRepair Gadget Service Center's staff workspace, customer portal and public site.
colors:
  work-light-amber: "#F5A623"
  work-light-amber-press: "#E09416"
  amber-deep: "#B86E00"
  amber-link: "#8A5200"
  amber-bright: "#FBBF24"
  amber-wash: "#FFF3DA"
  carbon: "#0B0B0B"
  carbon-ink: "#111111"
  bench-stone: "#F4F2ED"
  panel-white: "#FFFFFF"
  bench-subtle: "#FBFAF7"
  table-head: "#F7F5F0"
  workshop-ink: "#15211D"
  workshop-muted: "#4F5D56"
  rule-warm: "#E3DFD5"
  rule-row: "#E6EAE4"
  rule-input: "#98A59D"
  rule-control: "#B7C0B9"
  night-ground: "#0F1115"
  night-panel: "#171A21"
  night-subtle: "#1E222B"
  night-ink: "#E8ECF2"
  night-muted: "#9CA7B8"
  night-rule: "#2A303D"
  success-bg: "#DDF0E3"
  success-fg: "#17502F"
  warn-bg: "#FFF3DA"
  warn-fg: "#6B4A00"
  danger-bg: "#FCE8E6"
  danger-fg: "#9A2A14"
  neutral-bg: "#E6EAE4"
  neutral-fg: "#15211D"
  landing-ground: "#F8F9FB"
  landing-ink: "#16181C"
  landing-muted: "#4A505A"
  landing-rule: "#E2E6EC"
  landing-night-ground: "#17191D"
  landing-night-surface: "#1F2228"
  landing-action: "#F5A614"
  landing-action-text: "#9A5400"
  landing-status: "#0F7688"
  auth-accent: "#F59E0B"
typography:
  headline:
    fontFamily: "Archivo, Arial Narrow, system-ui, sans-serif"
    fontSize: "32px"
    fontWeight: 700
    lineHeight: 1.12
  title:
    fontFamily: "Archivo, Arial Narrow, system-ui, sans-serif"
    fontSize: "19px"
    fontWeight: 700
    lineHeight: 1.2
  body:
    fontFamily: "Hanken Grotesk, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.45
  label:
    fontFamily: "Hanken Grotesk, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "12px"
    fontWeight: 600
    lineHeight: 1.3
  landing-display:
    fontFamily: "Barlow, IBM Plex Sans, system-ui, sans-serif"
    fontSize: "clamp(2.1rem, 1.4rem + 2.6vw, 3.45rem)"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.02em"
  landing-headline:
    fontFamily: "Barlow, IBM Plex Sans, system-ui, sans-serif"
    fontSize: "clamp(1.6rem, 1.2rem + 1.5vw, 2.35rem)"
    fontWeight: 700
    lineHeight: 1.1
    letterSpacing: "-0.02em"
  landing-body:
    fontFamily: "IBM Plex Sans, system-ui, -apple-system, sans-serif"
    fontSize: "clamp(1rem, 0.96rem + 0.2vw, 1.0625rem)"
    fontWeight: 400
    lineHeight: 1.55
  auth-body:
    fontFamily: "IBM Plex Sans, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.5
rounded:
  control: "6px"
  panel: "8px"
  slip: "5px"
  landing-panel: "10px"
  pill: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "12px"
  lg: "16px"
  xl: "20px"
  2xl: "24px"
components:
  button-primary:
    backgroundColor: "{colors.work-light-amber}"
    textColor: "{colors.carbon-ink}"
    rounded: "{rounded.control}"
    padding: "0 14px"
    height: "36px"
  button-primary-hover:
    backgroundColor: "{colors.work-light-amber-press}"
    textColor: "{colors.carbon-ink}"
  button-secondary:
    backgroundColor: "{colors.panel-white}"
    textColor: "{colors.workshop-ink}"
    rounded: "{rounded.control}"
    padding: "0 14px"
    height: "36px"
  button-secondary-hover:
    backgroundColor: "{colors.bench-subtle}"
  button-danger:
    backgroundColor: "{colors.danger-fg}"
    textColor: "{colors.panel-white}"
    rounded: "{rounded.control}"
    padding: "0 14px"
    height: "36px"
  button-small:
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "32px"
  input:
    backgroundColor: "{colors.panel-white}"
    textColor: "{colors.workshop-ink}"
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "36px"
  panel:
    backgroundColor: "{colors.panel-white}"
    rounded: "{rounded.panel}"
  chip-success:
    backgroundColor: "{colors.success-bg}"
    textColor: "{colors.success-fg}"
    rounded: "{rounded.control}"
    padding: "2px 9px"
  chip-warn:
    backgroundColor: "{colors.warn-bg}"
    textColor: "{colors.warn-fg}"
    rounded: "{rounded.control}"
    padding: "2px 9px"
  chip-danger:
    backgroundColor: "{colors.danger-bg}"
    textColor: "{colors.danger-fg}"
    rounded: "{rounded.control}"
    padding: "2px 9px"
  chip-neutral:
    backgroundColor: "{colors.neutral-bg}"
    textColor: "{colors.neutral-fg}"
    rounded: "{rounded.control}"
    padding: "2px 9px"
  chip-on-bench:
    backgroundColor: "{colors.carbon-ink}"
    textColor: "{colors.work-light-amber}"
    rounded: "{rounded.control}"
    padding: "2px 9px"
  nav-item:
    textColor: "{colors.workshop-ink}"
    rounded: "{rounded.control}"
    padding: "0 10px"
    height: "36px"
  nav-item-active:
    backgroundColor: "{colors.amber-wash}"
    textColor: "{colors.amber-link}"
  landing-button-primary:
    backgroundColor: "{colors.landing-action}"
    textColor: "{colors.landing-ink}"
    rounded: "{rounded.slip}"
    padding: "8px 20px"
    height: "44px"
---

# Design System: iRepairLink

## Overview

**Creative North Star: "The Repair Bench"**

A tidy workbench under an amber work light. Warm stone surfaces, clear labels, and every job in its place. The workbench is where staff spend the whole day, so the system is calm and exact: quiet neutral surfaces, precise alignment, and color only where it means something. The amber light falls on the one thing that needs attention right now: the primary action, the active place in the navigation, the focused field, the job on the bench. Everything else stays in the warm grey of the bench.

The system has one identity, amber on carbon over a warm stone ground, expressed on three surfaces. The **staff workspace** (Hanken Grotesk and Archivo, warm stone, status chips and dense tables) is the core, and its tokens are the reference. The **public landing page** is a deliberate variant: Barlow headings with IBM Plex Sans body text on a cooler grey ground. It has larger type, 44px tap targets and slip-shaped 5px corners, made for customers on phones. The **sign-in screens** are a second variant set in IBM Plex Sans with their own amber. A new screen takes the tokens of the surface it belongs to; it never mixes two.

Both light and dark modes are first-class. Dark mode is a night shift at the same bench: carbon and blue-black surfaces, with the amber brightened so it still reads as the work light.

**Key Characteristics:**
- Warm stone ground, white panels and hairline warm borders; flat at rest.
- One amber accent, used sparingly and always with a meaning.
- Archivo headings for structure, Hanken Grotesk at 14px for dense, all-day reading.
- Status is shown with tinted chips, each paired with a text label, never with color alone.
- Light and dark mode for every surface, switched with the `color-scheme` meta tag and CSS tokens, with no flash.

## Colors

A warm, quiet neutral palette lit by a single amber, with semantic status tints and a cooler variant palette for the public landing page.

### Primary
- **Work-Light Amber** (`work-light-amber`): The primary action button, the on-the-bench chip text and the unread-row marker. On the bench it is a surface color, not a text color. In dark mode it stays the same and carries the active-navigation text.
- **Work-Light Amber, pressed** (`work-light-amber-press`): The hover state of the primary button.
- **Deep Amber** (`amber-deep`): The keyboard focus ring, text caret, checkbox and radio fill, and active-tab underline in light mode. It turns into Bright Amber in dark mode.
- **Amber Link** (`amber-link`): Text links, row links and the active-navigation text in light mode. It is the readable amber on white.
- **Bright Amber** (`amber-bright`): The dark-mode replacement for Deep Amber and Amber Link.
- **Amber Wash** (`amber-wash`): The background of the active navigation item, the selected row and the active tab pill.

### Neutral
- **Carbon** (`carbon`): The dark sidebar and the base of dark mode; the black of the shop's identity.
- **Carbon Ink** (`carbon-ink`): Text on amber buttons and the background of the on-the-bench chip.
- **Bench Stone** (`bench-stone`): The page ground of the staff workspace and portal.
- **Panel White** (`panel-white`): Panels, inputs, secondary buttons and the top bar.
- **Bench Subtle** (`bench-subtle`): Hover fills for secondary buttons and quiet inner surfaces.
- **Table Head** (`table-head`): Table header rows.
- **Workshop Ink** (`workshop-ink`): All primary text. It is a near-black with a faint green cast, not pure black.
- **Workshop Muted** (`workshop-muted`): Hints, descriptions, table header text and secondary labels.
- **Warm Rule** (`rule-warm`): Panel borders and section dividers.
- **Row Rule** (`rule-row`): Lines between table rows and under panel headers.
- **Input Rule** (`rule-input`) and **Control Rule** (`rule-control`): Field borders, and the borders of secondary buttons and tab pills.
- **Night Ground, Night Panel, Night Subtle, Night Ink, Night Muted, Night Rule** (`night-*`): The dark-mode counterparts of the ground, panel, subtle fill, text, muted text and borders.

### Status
- **Success, Warning, Danger, Neutral** (`success-*`, `warn-*`, `danger-*`, `neutral-*`): Tinted backgrounds with dark text in light mode. Dark mode inverts them to deep tints with light text. They are used for repair status chips, alerts and field errors.

### Landing and sign-in variants
- **Landing palette** (`landing-*`): The public page's cooler ground, ink, muted text and borders, plus its own darker surfaces for dark mode. **Landing Action** (`landing-action`) is the public page's amber. **Landing Action Text** (`landing-action-text`) is the readable amber for links on light backgrounds. **Landing Status** (`landing-status`) is a teal kept for repair status tags on the landing page's repair slips, so status never competes with the amber call to action.
- **Sign-in Amber** (`auth-accent`): The accent of the sign-in, forgot-password and reset-password screens.

### Named Rules
**The One Light Rule.** Amber marks what needs attention now: one primary action per view, the active place in the navigation, focus, and the job on the bench. If two amber buttons appear side by side, one of them is wrong.

**The Readable Amber Rule.** Work-Light Amber is a fill, never body text on white. Amber text on light surfaces uses Amber Link (or Landing Action Text); in dark mode it uses Bright Amber.

**The Label-With-Color Rule.** Every status color comes with a word. A chip or alert always says "Ready", "Waiting for parts" or "Declined"; color alone never carries meaning.

## Typography

**Display Font:** Archivo (with Arial Narrow, system-ui)
**Body Font:** Hanken Grotesk (with system-ui, -apple-system, Segoe UI)
**Landing variant:** Barlow for headings, IBM Plex Sans for body text
**Sign-in variant:** IBM Plex Sans

**Character:** Archivo's sturdy, slightly condensed bold gives page titles and panel headings the feel of labels on shop drawers. Hanken Grotesk is open and even at small sizes, which matters in a 14px workspace read for eight hours.

### Hierarchy
- **Headline** (Archivo 700, 28px on phones and 32px from 640px, line-height 1.12): Page titles in the page header, one per page.
- **Title** (Archivo 700, 19px, line-height 1.2): Panel and section headings.
- **Body** (Hanken Grotesk 400, 14px, line-height 1.45): All workspace text, table cells and form values.
- **Label** (Hanken Grotesk 600, 12–13px): Field labels (13px), table headers, chips and sidebar group names (12px).
- **Landing Display / Headline / Body** (Barlow 700 with tight -0.02em tracking; IBM Plex Sans 400 at a fluid 16–17px, line-height 1.55): The public page's hero, section headings and paragraphs. Paragraphs are capped at 62ch, and lead paragraphs at 54ch.

### Named Rules
**The Two-Voice Rule.** Each surface uses exactly two type roles: a bold display face for headings and one body face for everything else. Weights are kept to 400, 500, 600 and 700.

**The Tabular Count Rule.** Counts, money, scores and step numbers use tabular figures, so columns of numbers line up.

## Layout

The staff workspace is an app shell: a fixed sidebar on the left (it becomes a sheet on phones), a sticky top bar, and a content column of panels on Bench Stone. Detail pages use a two-column workbench grid from 1024px: a main column about 1.65 times wider than a side column of at least 300px, with 24px gaps (20px below 1024px, stacked).

The density is set for a busy counter. Controls are 36px tall (32px when small), table cells are padded 10px 12px, and panel headers 16px 20px. Spacing moves in steps of 4px: 8px between related controls, 12–16px between groups, and 20–24px between panels.

The breakpoints follow Tailwind: 640px (phone to tablet; page titles grow and search forms stop stacking), 768px, and 1024px (the workbench goes two-column). Below 640px, search forms with filters stack the search field on its own row.

The public landing page is mobile first. It uses a full-width wrapper with fluid side padding (`clamp(1.25rem, 3.5vw, 3.5rem)`), 44px minimum tap targets, and a sticky mobile action bar that appears only after the visitor scrolls past the hero actions.

## Elevation & Depth

The system is flat at rest. Surfaces sit on the bench, separated by hairline warm borders and tonal steps (Bench Stone, then Panel White, then Bench Subtle), not by shadows. Real shadows belong only to things floating above the page: menus, popovers, dialogs, drawers and toasts. Their size grows with how far they float.

### Shadow Vocabulary
- **Menu and toast** (`box-shadow: 0 8px 24px rgba(17, 17, 17, 0.12)`): Dropdown menus, popovers and toasts.
- **Repair popover** (`box-shadow: 0 14px 36px rgba(0, 0, 0, 0.18)`): The repair action popover menu.
- **Dialog** (`box-shadow: 0 16px 40px rgba(0, 0, 0, 0.2)`): Modal dialogs.
- **Command dialog** (`box-shadow: 0 24px 64px rgba(0, 0, 0, 0.28)`): The largest floating panel.

### Named Rules
**The Flat Bench Rule.** Nothing at rest casts a shadow. Panels, cards, tables and inputs are separated by borders and tonal steps only. A shadow means "this floats above the page and will go away". The 1px panel shadow still in `.panel` is drift to remove.

**The Inset Marker Rule.** Selection and unread state are shown with a 3px amber inset bar on the leading edge of a row or tab, not by lifting it.

## Shapes

Corners are gently rounded and consistent. Controls (buttons, inputs, chips, tab pills, navigation items) use 6px. Panels, alerts and dialogs use 8px. Pill shapes (9999px) are reserved for counters and badges. The landing page uses 5px "slip" corners on buttons and small elements, and 10px on its larger panels.

Borders are always 1px and warm-toned. Strong outlines appear only as the keyboard focus ring: a 3px Deep Amber outline offset 2px in the workspace, and a 2px outline offset 3px on the landing page.

## Components

### Buttons
Calm and exact: one solid amber button per view, quiet outlined buttons for everything else.
- **Shape:** Gently rounded (6px), 36px tall with 14px side padding; small buttons are 32px with 10px padding. A Lucide icon sits 8px before the label.
- **Primary:** Work-Light Amber fill with Carbon Ink text, weight 700.
- **Secondary:** Panel White with a Control Rule border and Workshop Ink text, weight 600. This is the default variant.
- **Danger:** A solid Danger fill with white text, for confirmed destructive actions. **Danger-outline** is the secondary look with red text, for minor or still-to-be-confirmed destructive actions.
- **Hover / Focus:** Fill and border changes in 120ms, with no movement. The focus ring is the global Deep Amber outline.
- **Icon button:** A square 32px small button with a 16px muted icon that darkens on hover. The danger icon button turns red on hover.
- **Landing variant:** 44px tall with 5px slip corners. It rises 1px on hover (only with hover and motion allowed) and scales to 0.98 when pressed.

### Chips
- **Style:** 6px corners, 2px 9px padding, 12px weight-600 text, no border, tinted background.
- **States, as mapped in `RepairTicket::CHIP_CLASSES`:** neutral for Received and Quality check; warning for Diagnosing; warning with a Deep Amber border for anything waiting on someone (customer approval, technician assignment, on hold, parts); **on the bench** (Work-Light Amber text on Carbon Ink) for Assigned and In progress, the one chip that stands out because the work is happening now; success for Ready for pickup; muted for Released; danger for Estimate declined, Cancelled and Unrepairable.

### Cards / Containers
- **Corner Style:** 8px.
- **Background:** Panel White on Bench Stone (Night Panel on Night Ground).
- **Shadow Strategy:** None; see the Flat Bench Rule.
- **Border:** 1px Warm Rule.
- **Internal Padding:** A 16px 20px header separated by a Row Rule line; the body follows the 4px spacing steps.

### Inputs / Fields
- **Style:** 36px tall, 6px corners, 1px Input Rule border, Panel White fill, 10px side padding. Text areas start at 80px and resize vertically.
- **Field group:** A 13px weight-600 label, then the control, then a 12.5px muted hint or a weight-600 Danger error, 6px apart.
- **Focus:** The global Deep Amber outline. The caret is Deep Amber; checkboxes and radios use Deep Amber as their accent color.

### Navigation
- **Sidebar:** White to warm off-white in light mode, Carbon in dark mode. Group labels are 12px weight-500 muted text, and groups can collapse with a chevron.
- **Items:** 36px tall with 6px corners, 13.5px text and an 18px Lucide icon at stroke 1.8. Hover fills with the sidebar hover tint. The **active** item is an Amber Wash fill with Amber Link text at weight 600, and Bright Amber text in dark mode.
- **Count badge:** A pill on the right of an item, 11px weight-600 text.
- **Tabs:** Workspace and portal tabs are 44px-tall text tabs with a 3px Deep Amber underline on the selected tab. Filter tabs are bordered tab pills that turn Amber Wash when active.

### Tables
- **Style:** A full-width table with a Table Head header row of 12px weight-600 muted labels, 10px 12px cells, Row Rule lines between rows, and a subtle hover fill. Numbers and row actions align right. Each row has one quiet Amber Link row action.

## Do's and Don'ts

### Do:
- **Do** use the tokens of the surface you are building: staff tokens for the workspace and portal, `landing-*` for the public page, `auth-*` for the sign-in screens.
- **Do** keep one Work-Light Amber primary button per view; every other action is secondary.
- **Do** set every color through the CSS custom properties, so light and dark mode both work without extra code.
- **Do** keep controls at 36px in the workspace and at least 44px on customer-facing pages.
- **Do** pair every status color with a text label.
- **Do** keep motion short and functional: 120–150ms for control state, at most 500ms for reveals, only transform and opacity, and nothing when reduced motion is requested.

### Don't:
- **Don't** put a shadow on anything at rest: panels, cards, tables and inputs are flat.
- **Don't** use Work-Light Amber as text on a light background; use Amber Link or Landing Action Text.
- **Don't** mix the three type pairings on one surface or add a fourth font.
- **Don't** use pure black (#000) for text; use Workshop Ink or Landing Ink.
- **Don't** introduce a second accent hue for decoration. Status colors and the landing teal carry information only.
