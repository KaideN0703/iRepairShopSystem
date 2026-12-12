/**
 * Generates Figures 08 through 13 (.drawio XML) in docs/diagrams/.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { DiagramBuilder, STYLES } from './drawio-builder.mjs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const OUT_DIR = path.resolve(__dirname, '..', 'docs', 'diagrams');
fs.mkdirSync(OUT_DIR, { recursive: true });

function save(fileName, builder) {
  const full = path.join(OUT_DIR, fileName);
  fs.writeFileSync(full, builder.toXml(), 'utf8');
  console.log(`Wrote ${fileName}`);
}

// ============================================================================
// FIGURE 08 - Context Level Diagram (DFD Level 0, Gane-Sarson)
// ============================================================================
function buildFig08() {
  const d = new DiagramBuilder('DFD Level 0 - Context Diagram', { pageWidth: 1460, pageHeight: 880 });

  // Central process 0.0
  const p0 = d.dfdProcess(
    'p0',
    '0.0',
    '<b>REPAIRLINK</b><br>Device Repair Tracking &amp;<br>Parts Management Platform<br>(with Code 128 Barcode)',
    570, 310, 320, 150
  );

  // Left entities
  const eCust = d.vertex('eCust', 'Customer',        30,  60, 160, 56, STYLES.dfdEntity);
  const eTech = d.vertex('eTech', 'Technician',      30, 357, 160, 56, STYLES.dfdEntity);
  const eInv  = d.vertex('eInv',  'Inventory Staff', 30, 645, 160, 56, STYLES.dfdEntity);

  // Right entities
  const eCash = d.vertex('eCash', 'Cashier',       1270,  60, 160, 56, STYLES.dfdEntity);
  const eMgr  = d.vertex('eMgr',  'Shop Manager',  1270, 357, 160, 56, STYLES.dfdEntity);
  const eAdm  = d.vertex('eAdm',  'Administrator', 1270, 645, 160, 56, STYLES.dfdEntity);

  // Bottom external service
  const eSmtp = d.vertex('eSmtp', 'SMTP Email Service', 635, 760, 190, 56, STYLES.dfdEntity);

  // Customer <-> 0.0 (labels placed cleanly along horizontal upper/lower arms)
  d.edge(eCust, p0, 'Pre-visit inquiry, tracking ref #,<br>quote decision, messages &amp; review', {
    exitX: 1, exitY: 0.25, entryX: 0.2, entryY: 0,
    points: [[634, 74]],
    labelX: -0.25, labelOffset: [0, -20],
  });
  d.edge(p0, eCust, 'Intake QR receipt, live status,<br>estimate &amp; inquiry replies', {
    exitX: 0, exitY: 0.2, entryX: 1, entryY: 0.78,
    points: [[450, 340], [450, 104]],
    labelX: 0.45, labelOffset: [-60, 22],
  });

  // Technician <-> 0.0
  d.edge(eTech, p0, 'Intake, diagnosis, estimate,<br>parts used &amp; QA updates', {
    exitX: 1, exitY: 0.3, entryX: 0, entryY: 0.45,
    labelOffset: [0, -20],
  });
  d.edge(p0, eTech, 'Assigned / claimable jobs,<br>parts catalog &amp; warranty tasks', {
    exitX: 0, exitY: 0.68, entryX: 1, entryY: 0.78,
    labelOffset: [0, 22],
  });

  // Inventory Staff <-> 0.0
  d.edge(eInv, p0, 'Code 128 barcode scans, stock adjust,<br>deliveries &amp; physical stock counts', {
    exitX: 1, exitY: 0.22, entryX: 0, entryY: 0.85,
    points: [[450, 657], [450, 438]],
    labelX: -0.5, labelOffset: [55, -20],
  });
  d.edge(p0, eInv, 'Stock levels, Code 128 labels,<br>low-stock alerts &amp; ledger', {
    exitX: 0.15, exitY: 1, entryX: 1, entryY: 0.78,
    points: [[618, 520], [500, 520], [500, 689]],
    labelX: 0.58, labelOffset: [15, 22],
  });

  // Cashier <-> 0.0
  d.edge(eCash, p0, 'In-person payment (Cash/GCash/Bank),<br>release &amp; warranty claims', {
    exitX: 0, exitY: 0.25, entryX: 0.8, entryY: 0,
    points: [[826, 74]],
    labelX: -0.25, labelOffset: [0, -20],
  });
  d.edge(p0, eCash, 'Locked invoices, official receipts,<br>warranty cards &amp; return queue', {
    exitX: 1, exitY: 0.2, entryX: 0, entryY: 0.78,
    points: [[1010, 340], [1010, 104]],
    labelX: 0.45, labelOffset: [60, 22],
  });

  // Shop Manager <-> 0.0
  d.edge(eMgr, p0, 'Tech assignments, warranty decisions,<br>inquiry replies &amp; report filters', {
    exitX: 0, exitY: 0.3, entryX: 1, entryY: 0.45,
    labelOffset: [0, -20],
  });
  d.edge(p0, eMgr, 'Workload, repair queue,<br>CSV reports, audit logs &amp; reviews', {
    exitX: 1, exitY: 0.68, entryX: 0, entryY: 0.78,
    labelOffset: [0, 22],
  });

  // Administrator <-> 0.0
  d.edge(eAdm, p0, 'Users, RBAC permissions,<br>shop/SMTP settings &amp; backup/restore', {
    exitX: 0, exitY: 0.22, entryX: 1, entryY: 0.85,
    points: [[1010, 657], [1010, 438]],
    labelX: -0.5, labelOffset: [-55, -20],
  });
  d.edge(p0, eAdm, 'Dashboards, audit trail,<br>notifications &amp; backup snapshots', {
    exitX: 0.85, exitY: 1, entryX: 0, entryY: 0.78,
    points: [[842, 520], [960, 520], [960, 689]],
    labelX: 0.58, labelOffset: [-15, 22],
  });

  // 0.0 <-> SMTP Email Service (well separated vertically from Inventory/Admin)
  d.edge(p0, eSmtp, 'Inquiry OTP/replies, status alerts,<br>receipts, low-stock &amp; off-site backups', {
    exitX: 0.4, exitY: 1, entryX: 0.35, entryY: 0,
    labelX: 0.12, labelOffset: [-110, 0],
  });
  d.edge(eSmtp, p0, 'Email delivery /<br>SMTP status', {
    exitX: 0.68, exitY: 0, entryX: 0.62, entryY: 1,
    labelX: -0.12, labelOffset: [58, 0],
  });

  save('Figure 08 - Context Level Diagram (DFD Level 0).drawio', d);
}

// ============================================================================
// FIGURE 09 - Data Flow Diagram Level 1 (8 Processes, 7 Data Stores, Gane-Sarson)
// ============================================================================
function buildFig09() {
  const d = new DiagramBuilder('DFD Level 1', { pageWidth: 1680, pageHeight: 1200 });

  // External Entities (Left column, x=30)
  const eAdm  = d.vertex('eAdm',  'Administrator',      30,  55, 145, 50, STYLES.dfdEntity);
  const eMgr  = d.vertex('eMgr',  'Shop Manager',       30, 185, 145, 50, STYLES.dfdEntity);
  const eInv  = d.vertex('eInv',  'Inventory Staff',    30, 325, 145, 50, STYLES.dfdEntity);
  const eCash = d.vertex('eCash', 'Cashier',            30, 470, 145, 50, STYLES.dfdEntity);
  const eCust = d.vertex('eCust', 'Customer',           30, 630, 145, 50, STYLES.dfdEntity);
  const eTech = d.vertex('eTech', 'Technician',         30, 825, 145, 50, STYLES.dfdEntity);
  const eSmtp = d.vertex('eSmtp', 'SMTP Email Service', 30, 1055, 145, 54, STYLES.dfdEntity);

  // 8 Processes (Center-left x=395 and Center-right x=780)
  const p1 = d.dfdProcess('p1', '1.0', 'User &amp; System<br>Administration',           395,  40, 210, 92);
  const p2 = d.dfdProcess('p2', '2.0', 'Shop Monitoring',                              395, 175, 210, 92);
  const p3 = d.dfdProcess('p3', '3.0', 'Parts &amp; Supplier<br>Management',           395, 315, 210, 92);
  const p4 = d.dfdProcess('p4', '4.0', 'Payment &amp; Release',                        395, 460, 210, 92);
  const p5 = d.dfdProcess('p5', '5.0', 'Customer &amp; Device<br>Registration',        395, 610, 210, 92);
  const p6 = d.dfdProcess('p6', '6.0', 'Inspection &amp;<br>Diagnosis',                395, 780, 210, 92);
  const p7 = d.dfdProcess('p7', '7.0', 'Estimation &amp;<br>Approval',                 780, 695, 210, 92);
  const p8 = d.dfdProcess('p8', '8.0', 'Repair Status<br>Updates',                     780, 885, 210, 92);

  // 7 Data Stores (Right column, x=1370 — strictly NO store-to-store flows!)
  const d7 = d.dfdStore('d7', 'D7', 'Users &amp; Backups',            1370,  60, 260, 46);
  const d6 = d.dfdStore('d6', 'D6', 'Warranties &amp; Audit Records', 1370, 195, 260, 46);
  const d4 = d.dfdStore('d4', 'D4', 'Inventory &amp; Suppliers',      1370, 335, 260, 46);
  const d5 = d.dfdStore('d5', 'D5', 'Invoices &amp; Revenues',        1370, 480, 260, 46);
  const d1 = d.dfdStore('d1', 'D1', 'Customers &amp; Devices',        1370, 625, 260, 46);
  const d3 = d.dfdStore('d3', 'D3', 'Quotations',                     1370, 760, 260, 46);
  const d2 = d.dfdStore('d2', 'D2', 'Repair Tickets &amp; History',   1370, 915, 260, 46);

  // ---- External Entity <-> Process flows ----
  d.edge(eAdm, p1, 'Users, RBAC, settings &amp; backup cmds', { exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35, labelOffset: [0, -10] });
  d.edge(p1, eAdm, 'Audit logs, alerts &amp; backups', { exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.72, labelOffset: [0, 10] });

  d.edge(eMgr, p2, 'Assignments, filters &amp; decisions', { exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35, labelOffset: [0, -10] });
  d.edge(p2, eMgr, 'Workload, queues &amp; CSV reports', { exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.72, labelOffset: [0, 10] });

  d.edge(eInv, p3, 'Code 128 scans, deliveries &amp; counts', { exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35, labelOffset: [0, -10] });
  d.edge(p3, eInv, 'Stock levels, labels &amp; alerts', { exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.72, labelOffset: [0, 10] });

  d.edge(eCash, p4, 'In-person payment &amp; release', { exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35, labelOffset: [0, -10] });
  d.edge(p4, eCash, 'Locked invoice &amp; official receipt', { exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.72, labelOffset: [0, 10] });

  d.edge(eCust, p5, 'Device info &amp; pre-visit inquiry', { exitX: 1, exitY: 0.3, entryX: 0, entryY: 0.35, labelOffset: [0, -10] });
  d.edge(p5, eCust, 'Intake QR receipt &amp; tracking ref #', { exitX: 0, exitY: 0.7, entryX: 1, entryY: 0.68, labelOffset: [0, 10] });

  // Customer <-> P7 (Quote approval / decline) routed cleanly along y=732 between P5 and P6
  d.edge(eCust, p7, 'Quote approval / decline', {
    exitX: 0.65, exitY: 1, entryX: 0, entryY: 0.4,
    points: [[124, 732]],
    labelX: 0.45, labelOffset: [0, -10],
  });
  d.edge(p8, eCust, 'Live tracking status &amp; updates', {
    exitX: 0.35, exitY: 1, entryX: 0.3, entryY: 1,
    points: [[854, 1020], [215, 1020], [215, 705], [74, 705]],
    labelX: 0.05, labelOffset: [0, 10],
  });

  // Technician -> P6, P8
  d.edge(eTech, p6, 'Inspection &amp; diagnosis findings', { exitX: 1, exitY: 0.3, entryX: 0, entryY: 0.55, labelOffset: [0, -10] });
  d.edge(eTech, p8, 'Progress, parts used &amp; QA status', {
    exitX: 1, exitY: 0.75, entryX: 0, entryY: 0.55,
    points: [[260, 862], [260, 936]],
    labelX: 0.25, labelOffset: [0, -10],
  });

  // Process -> Process handoffs
  d.edge(p5, p6, 'Registered ticket', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [58, 12] });
  d.edge(p6, p7, 'Diagnosis &amp; fault summary', {
    exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.75,
    points: [[690, 812], [690, 764]],
    labelX: -0.2, labelOffset: [0, 12],
  });
  d.edge(p7, p8, 'Approved job &amp; estimate', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [74, 0] });

  // P8 -> P4 routed cleanly AROUND the right of P7 (at x=1045) so it NEVER crosses P7!
  d.edge(p8, p4, 'Ready-for-pickup notice', {
    exitX: 1, exitY: 0.18, entryX: 1, entryY: 0.85,
    points: [[1045, 902], [1045, 538]],
    labelX: 0.55, labelOffset: [-80, -10],
  });

  // SMTP Email Service outbound cleanly along bottom lane y=1082
  d.edge(p8, eSmtp, 'Status, receipt, low-stock &amp; backup emails', {
    exitX: 0.65, exitY: 1, entryX: 1, entryY: 0.5,
    points: [[916, 1082]],
    labelX: 0.15, labelOffset: [0, -10],
  });

  // ---- Process <-> Data Store flows (non-overlapping lanes x=1110..1330, labels placed near process side) ----
  d.edge(p1, d7, 'User, RBAC, settings &amp; backup data', { exitX: 1, exitY: 0.42, entryX: 0, entryY: 0.5, labelX: -0.25, labelOffset: [0, -10] });
  d.edge(p1, d6, 'Audit entries &amp; system alerts', {
    exitX: 1, exitY: 0.8, entryX: 0, entryY: 0.2,
    points: [[1130, 114], [1130, 204]],
    labelX: -0.35, labelOffset: [0, -10],
  });

  d.edge(d6, p2, 'Audit &amp; warranty data', { exitX: 0, exitY: 0.52, entryX: 1, entryY: 0.45, labelX: 0.3, labelOffset: [0, -10] });
  d.edge(d5, p2, 'Revenue &amp; invoice metrics', {
    exitX: 0, exitY: 0.2, entryX: 1, entryY: 0.68,
    points: [[1190, 489], [1190, 238]],
    labelX: 0.42, labelOffset: [-60, -10],
  });
  d.edge(d2, p2, 'Repair &amp; assignment status', {
    exitX: 0, exitY: 0.18, entryX: 1, entryY: 0.88,
    points: [[1240, 923], [1240, 256]],
    labelX: 0.55, labelOffset: [-60, 10],
  });

  d.edge(p3, d4, 'Parts, barcodes, movements &amp; purchases', { exitX: 1, exitY: 0.48, entryX: 0, entryY: 0.48, labelX: -0.38, labelOffset: [0, -10] });

  d.edge(p4, d6, 'Activated warranty &amp; claim records', {
    exitX: 1, exitY: 0.22, entryX: 0, entryY: 0.84,
    points: [[1115, 480], [1115, 234]],
    labelX: -0.42, labelOffset: [0, -10],
  });
  d.edge(p4, d5, 'Paid invoices &amp; daily revenues', { exitX: 1, exitY: 0.52, entryX: 0, entryY: 0.58, labelX: -0.38, labelOffset: [0, -10] });

  d.edge(p5, d1, 'Customer, device &amp; intake records', { exitX: 1, exitY: 0.42, entryX: 0, entryY: 0.5, labelX: -0.35, labelOffset: [0, -10] });
  d.edge(p6, d2, 'Inspection &amp; diagnosis logs', {
    exitX: 1, exitY: 0.82, entryX: 0, entryY: 0.82,
    points: [[720, 855], [720, 998], [1310, 998], [1310, 953]],
    labelX: 0.15, labelOffset: [0, 10],
  });
  d.edge(p7, d3, 'Versioned quotations &amp; decisions', { exitX: 1, exitY: 0.55, entryX: 0, entryY: 0.5, labelX: -0.1, labelOffset: [0, -10] });
  d.edge(p8, d2, 'Ticket status, logs &amp; photos', { exitX: 1, exitY: 0.58, entryX: 0, entryY: 0.52, labelX: -0.1, labelOffset: [0, -10] });
  d.edge(p8, d4, 'Deducted repair parts', {
    exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.82,
    points: [[1295, 917], [1295, 373]],
    labelX: -0.38, labelOffset: [0, -10],
  });

  save('Figure 09 - Data Flow Diagram Level 1.drawio', d);
}

// ============================================================================
// FIGURE 10 - ERD Part A (Core, Crow's Foot — exact schema from migrations)
// ============================================================================
function buildFig10() {
  const d = new DiagramBuilder('ERD Part A - Core', { pageWidth: 1680, pageHeight: 1320 });

  // Row 1 (Top)
  const tCust = d.erdTable('t_customers', 'customers', [
    'PK id : integer',
    'name : varchar',
    'mobile : varchar',
    'email : varchar',
    'address : varchar',
    'FK region_id, province_id',
    'FK city_municipality_id, barangay_id',
  ], 40, 30, 260);

  const tDev = d.erdTable('t_devices', 'devices', [
    'PK id : integer',
    'FK customer_id : integer',
    'type : varchar',
    'brand_model : varchar',
    'serial_imei : varchar',
    'accessories : varchar',
  ], 370, 30, 230);

  const tOrd = d.erdTable('t_repair_orders', 'repair_orders', [
    'PK id : integer',
    'FK customer_id : integer',
    'reference_number : varchar',
    'intake_key : varchar',
    'FK received_by_user_id : integer',
    'intake_receipt : text',
  ], 680, 30, 250);

  const tUsr = d.erdTable('t_users', 'users', [
    'PK id : integer',
    'name : varchar',
    'email : varchar',
    'role : varchar',
    'contact_number : varchar',
    'specialty : varchar',
    'is_active : boolean',
  ], 1030, 30, 240);

  const tAssign = d.erdTable('t_repair_assignments', 'repair_assignments', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'FK previous_technician_id',
    'FK assigned_technician_id',
    'FK assigned_by_user_id',
    'reason : text',
    'status : varchar',
    'assigned_at : datetime',
  ], 1350, 30, 250);

  // Row 2 (Center)
  const tHist = d.erdTable('t_device_repair_histories', 'device_repair_histories', [
    'PK id : integer',
    'FK device_id : integer',
    'FK repair_ticket_id : integer',
    'FK reported_by_user_id : integer',
    'has_previous_repair : varchar',
    'previous_problem : text',
    'previous_repair_performed : text',
    'is_same_problem : varchar',
  ], 40, 310, 260);

  const tTicket = d.erdTable('t_repair_tickets', 'repair_tickets', [
    'PK id : integer',
    'ticket_number : varchar',
    'FK repair_order_id : integer',
    'FK customer_id : integer',
    'FK device_id : integer',
    'FK technician_id : integer',
    'FK received_by_user_id : integer',
    'FK diagnosed_by_user_id : integer',
    'FK released_by_user_id : integer',
    'problem_description : text',
    'findings / recommended_repair',
    'status : varchar',
    'quotation_status : varchar',
    'approved_amount : numeric',
    'due_date : date',
    'quality_checked_at : datetime',
    'released_at : datetime',
  ], 580, 275, 290);

  const tQuot = d.erdTable('t_repair_quotations', 'repair_quotations', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'version : integer',
    'FK created_by_user_id : integer',
    'identified_problem : text',
    'recommended_repair : text',
    'estimated_parts : text',
    'parts_cost / labor_cost : numeric',
    'estimated_total : numeric',
    'approval_status : varchar',
    'FK recorded_by_user_id : integer',
    'decided_at : datetime',
  ], 1000, 290, 260);

  const tParts = d.erdTable('t_repair_ticket_parts', 'repair_ticket_parts', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'FK part_id : integer (Part B)',
    'part_name : varchar',
    'part_code : varchar',
    'quantity : integer',
    'unit_cost : numeric',
    'unit_price : numeric',
  ], 1350, 310, 250);

  // Row 3
  const tLogs = d.erdTable('t_repair_ticket_logs', 'repair_ticket_logs', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'FK user_id : integer',
    'actor_name : varchar',
    'previous_status : varchar',
    'new_status : varchar',
    'event_text : text',
  ], 40, 620, 250);

  const tPhotos = d.erdTable('t_repair_ticket_photos', 'repair_ticket_photos', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'stage : varchar',
    'file_path : varchar',
    'caption : varchar',
    'FK uploaded_by : integer',
  ], 340, 740, 240);

  const tMsgs = d.erdTable('t_customer_messages', 'customer_messages', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'sender_type : varchar',
    'sender_name : varchar',
    'body : text',
    'attachment_path : varchar',
    'is_read : boolean',
    'rating : integer',
  ], 630, 740, 240);

  const tInv = d.erdTable('t_invoices', 'invoices', [
    'PK id : integer',
    'invoice_number : varchar',
    'FK repair_ticket_id : integer',
    'FK customer_id : integer',
    'FK approved_quotation_id',
    'FK processed_by_user_id',
    'subtotal / discount : numeric',
    'total_due : numeric',
    'amount_received : numeric',
    'payment_status : varchar',
    'payment_method : varchar',
    'paid_at : datetime',
  ], 980, 690, 260);

  const tInvItem = d.erdTable('t_invoice_items', 'invoice_items', [
    'PK id : integer',
    'FK invoice_id : integer',
    'FK repair_ticket_part_id',
    'item_type : varchar',
    'description : varchar',
    'quantity : integer',
    'unit_price : numeric',
    'amount : numeric',
  ], 1350, 620, 250);

  // Row 4
  const tWar = d.erdTable('t_warranties', 'warranties', [
    'PK id : integer',
    'FK repair_ticket_id : integer',
    'FK customer_id : integer',
    'FK device_id : integer',
    'parts_covered : varchar',
    'duration_days : integer',
    'starts_at / expires_at : date',
  ], 340, 1020, 260);

  const tWClaim = d.erdTable('t_warranty_claims', 'warranty_claims', [
    'PK id : integer',
    'claim_number : varchar',
    'FK warranty_id : integer',
    'FK repair_ticket_id : integer',
    'FK customer_id / device_id',
    'FK assigned_technician_id',
    'issue_description : text',
    'eligibility_decision : varchar',
    'status : varchar',
    'released_at / closed_at',
  ], 760, 1020, 280);

  const oneMany = STYLES.edgeCrowOneToMany;
  const oneOne  = STYLES.edgeCrowOneToOne;

  d.edge(tCust.id, tDev.id, '', { style: oneMany, exitX: 1, exitY: 0.4, entryX: 0, entryY: 0.4 });
  d.edge(tCust.id, tOrd.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.2, entryY: 1, points: [[170, 230], [730, 230]] });
  d.edge(tCust.id, tTicket.id, '', { style: oneMany, exitX: 1, exitY: 0.85, entryX: 0, entryY: 0.12, points: [[330, 185], [330, 322]] });

  d.edge(tDev.id, tHist.id, '', { style: oneMany, exitX: 0.3, exitY: 1, entryX: 0.7, entryY: 0, points: [[439, 255], [222, 255]] });
  d.edge(tDev.id, tTicket.id, '', { style: oneMany, exitX: 0.7, exitY: 1, entryX: 0.15, entryY: 0, points: [[531, 240], [624, 240]] });
  d.edge(tOrd.id, tTicket.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(tUsr.id, tTicket.id, '', { style: oneMany, exitX: 0, exitY: 0.7, entryX: 0.85, entryY: 0, points: [[950, 155], [950, 240], [826, 240]] });
  d.edge(tUsr.id, tAssign.id, '', { style: oneMany, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });
  d.edge(tUsr.id, tQuot.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(tTicket.id, tHist.id, '', { style: oneOne, exitX: 0, exitY: 0.4, entryX: 1, entryY: 0.4 });
  d.edge(tTicket.id, tLogs.id, '', { style: oneMany, exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.3, points: [[420, 560], [420, 675]] });
  d.edge(tTicket.id, tPhotos.id, '', { style: oneMany, exitX: 0.2, exitY: 1, entryX: 0.5, entryY: 0, points: [[638, 700], [460, 700]] });
  d.edge(tTicket.id, tMsgs.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(tTicket.id, tQuot.id, '', { style: oneMany, exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35 });
  d.edge(tTicket.id, tAssign.id, '', { style: oneMany, exitX: 1, exitY: 0.15, entryX: 0, entryY: 0.85, points: [[930, 333], [930, 260], [1310, 260], [1310, 195]] });
  d.edge(tTicket.id, tParts.id, '', { style: oneMany, exitX: 1, exitY: 0.68, entryX: 0, entryY: 0.5, points: [[940, 540], [940, 620], [1305, 620], [1305, 410]] });

  // Cleanly routed repair_tickets -> invoices through the open corridor x=915 (never touching customer_messages!)
  d.edge(tTicket.id, tInv.id, '', {
    style: oneOne,
    exitX: 1, exitY: 0.88, entryX: 0, entryY: 0.2,
    points: [[915, 618], [915, 746]],
  });

  d.edge(tQuot.id, tInv.id, '', { style: oneOne, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(tInv.id, tInvItem.id, '', { style: oneMany, exitX: 1, exitY: 0.45, entryX: 0, entryY: 0.65 });
  d.edge(tParts.id, tInvItem.id, '', { style: oneOne, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(tTicket.id, tWar.id, '', {
    style: oneOne,
    exitX: 0, exitY: 0.9, entryX: 0, entryY: 0.5,
    points: [[315, 628], [315, 1110]],
  });
  d.edge(tWar.id, tWClaim.id, '', { style: oneMany, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });

  save('Figure 10 - Entity Relationship Diagram Part A (Core).drawio', d);
}

// ============================================================================
// FIGURE 11 - ERD Part B (Supporting, Crow's Foot — exact schema from migrations)
// ============================================================================
function buildFig11() {
  const d = new DiagramBuilder('ERD Part B - Supporting', { pageWidth: 1680, pageHeight: 1320 });

  const tSup = d.erdTable('t_suppliers', 'suppliers', [
    'PK id : integer',
    'name : varchar',
    'contact_number : varchar',
    'parts_supplied : varchar',
  ], 40, 50, 220);

  const tParts = d.erdTable('t_parts', 'parts', [
    'PK id : integer',
    'code : varchar (SKU)',
    'barcode : varchar (Code 128)',
    'name : varchar',
    'category : varchar',
    'compatible_model : varchar',
    'bin_location : varchar',
    'FK supplier_id : integer',
    'cost_price / markup_percent',
    'unit_price : numeric',
    'stock_quantity / reorder_level',
    'reorder_requested : boolean',
  ], 340, 50, 250);

  const tPur = d.erdTable('t_supplier_purchases', 'supplier_purchases', [
    'PK id : integer',
    'FK supplier_id : integer',
    'FK part_id : integer',
    'supplier_name : varchar',
    'part_name : varchar',
    'quantity : integer',
    'unit_cost / total_cost : numeric',
    'receipt_reference : varchar',
    'purchase_date : varchar',
  ], 40, 230, 240);

  const tMove = d.erdTable('t_stock_movements', 'stock_movements', [
    'PK id : integer',
    'FK part_id : integer',
    'FK repair_ticket_id (Part A)',
    'FK warranty_claim_id (Part A)',
    'FK supplier_purchase_id',
    'FK stock_count_id : integer',
    'type : varchar',
    'quantity : integer',
    'balance_before / balance_after',
    'unit_cost / unit_price : numeric',
    'reason : varchar',
    'FK user_id : integer',
  ], 680, 50, 260);

  const tPriceH = d.erdTable('t_part_price_histories', 'part_price_histories', [
    'PK id : integer',
    'FK part_id : integer',
    'old_cost_price / new_cost_price',
    'old_markup / new_markup',
    'old_unit_price / new_unit_price',
    'is_manual_override : boolean',
    'source / reason : varchar',
    'FK changed_by : integer',
  ], 340, 375, 250);

  const tSC = d.erdTable('t_stock_counts', 'stock_counts', [
    'PK id : integer',
    'reference_number : varchar',
    'category_scope : varchar',
    'status : varchar',
    'notes : text',
    'FK conducted_by : integer',
    'FK finalized_by : integer',
    'finalized_at : datetime',
  ], 1030, 50, 240);

  const tSCI = d.erdTable('t_stock_count_items', 'stock_count_items', [
    'PK id : integer',
    'FK stock_count_id : integer',
    'FK part_id : integer',
    'system_quantity : integer',
    'counted_quantity : integer',
    'variance : integer',
    'notes : varchar',
  ], 1350, 50, 240);

  const tUsrRef = d.erdTable('t_users_ref', 'users (Part A)', [
    'PK id : integer',
    'name : varchar',
    'role : varchar',
  ], 1030, 330, 210);

  // Bottom-Left: Inquiries
  const tInq = d.erdTable('t_inquiries', 'inquiries', [
    'PK id : integer',
    'reference_number : varchar',
    'FK customer_id (Part A)',
    'customer_name / email / phone',
    'device_type / brand / model',
    'issue_category : varchar',
    'problem_description : text',
    'status : varchar',
    'FK converted_repair_id (Part A)',
    'access_token_hash : varchar',
    'otp_code_hash / otp_expires_at',
    'last_activity_at : datetime',
  ], 40, 635, 250);

  const tInqMsg = d.erdTable('t_inquiry_messages', 'inquiry_messages', [
    'PK id : integer',
    'FK inquiry_id : integer',
    'sender_type : varchar',
    'FK sender_id : integer',
    'sender_name : varchar',
    'message : text',
    'is_internal_note : boolean',
  ], 370, 635, 240);

  const tInqAtt = d.erdTable('t_inquiry_message_attachments', 'inquiry_message_attachments', [
    'PK id : integer',
    'FK inquiry_message_id : integer',
    'original_filename : varchar',
    'stored_filename : varchar',
    'storage_path : varchar',
    'mime_type : varchar',
    'file_size : integer',
  ], 680, 635, 250);

  const tInqHist = d.erdTable('t_inquiry_status_histories', 'inquiry_status_histories', [
    'PK id : integer',
    'FK inquiry_id : integer',
    'previous_status : varchar',
    'new_status : varchar',
    'FK changed_by : integer',
    'note : varchar',
  ], 370, 850, 240);

  const tInqRead = d.erdTable('t_inquiry_read_states', 'inquiry_read_states', [
    'PK id : integer',
    'FK inquiry_id : integer',
    'participant_type : varchar',
    'FK user_id : integer',
    'last_read_at : datetime',
  ], 680, 850, 240);

  // Bottom-Right: Notifications, Audit, Backups, Revenue & Config
  const tNotif = d.erdTable('t_system_notifications', 'system_notifications', [
    'PK id : integer',
    'type : varchar',
    'channel : varchar',
    'message : text',
    'FK repair_ticket_id (Part A)',
    'is_read : boolean',
  ], 1030, 515, 240);

  const tNotifRead = d.erdTable('t_notification_reads', 'notification_reads', [
    'PK id : integer',
    'FK system_notification_id',
    'FK user_id : integer',
    'read_at : datetime',
  ], 1350, 515, 240);

  const tAudit = d.erdTable('t_audit_logs', 'audit_logs', [
    'PK id : integer',
    'category : varchar',
    'FK user_id : integer',
    'actor_name : varchar',
    'ticket_number : varchar',
    'action_text : text',
    'ip_address : varchar',
  ], 1030, 705, 240);

  const tBkp = d.erdTable('t_database_backups', 'database_backups', [
    'PK id : integer',
    'name : varchar',
    'filename : varchar',
    'destination : varchar',
    'size_label : varchar',
    'FK created_by : integer',
  ], 1350, 705, 240);

  const tRev = d.erdTable('t_monthly_revenues', 'monthly_revenues', [
    'PK id : integer',
    'year : integer',
    'month_number : integer',
    'month_short : varchar',
    'amount : numeric',
  ], 1030, 935, 230);

  const tSet = d.erdTable('t_shop_settings', 'shop_settings', [
    'PK id : integer',
    'key : varchar (unique)',
    'value : text',
  ], 1350, 935, 230);

  const tPerm = d.erdTable('t_role_permissions', 'role_permissions', [
    'PK id : integer',
    'module : varchar',
    'role : varchar',
    'is_allowed : boolean',
  ], 1350, 1075, 230);

  const oneMany = STYLES.edgeCrowOneToMany;

  d.edge(tSup.id, tParts.id, '', { style: oneMany, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.2 });
  d.edge(tSup.id, tPur.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(tParts.id, tPur.id, '', { style: oneMany, exitX: 0, exitY: 0.72, entryX: 1, entryY: 0.3 });
  d.edge(tParts.id, tMove.id, '', { style: oneMany, exitX: 1, exitY: 0.35, entryX: 0, entryY: 0.35 });
  d.edge(tParts.id, tPriceH.id, '', { style: oneMany, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(tPur.id, tMove.id, '', {
    style: oneMany,
    exitX: 0.5, exitY: 1, entryX: 0, entryY: 0.85,
    points: [[160, 588], [635, 588], [635, 295]],
  });
  d.edge(tSC.id, tSCI.id, '', { style: oneMany, exitX: 1, exitY: 0.45, entryX: 0, entryY: 0.45 });
  d.edge(tSC.id, tMove.id, '', { style: oneMany, exitX: 0, exitY: 0.45, entryX: 1, entryY: 0.45 });

  // Clean top corridor y=18 for parts -> stock_count_items (NEVER crosses stock_movements!)
  d.edge(tParts.id, tSCI.id, '', {
    style: oneMany,
    exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 0,
    points: [[465, 18], [1470, 18]],
  });

  // Users ref relationships
  d.edge(tUsrRef.id, tSC.id, '', { style: oneMany, exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1 });
  d.edge(tUsrRef.id, tMove.id, '', { style: oneMany, exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.85, points: [[990, 375], [990, 295]] });
  d.edge(tUsrRef.id, tAudit.id, '', {
    style: oneMany,
    exitX: 0, exitY: 0.85, entryX: 0, entryY: 0.5,
    points: [[990, 408], [990, 795]],
  });
  d.edge(tUsrRef.id, tBkp.id, '', {
    style: oneMany,
    exitX: 1, exitY: 0.7, entryX: 0, entryY: 0.5,
    points: [[1310, 395], [1310, 785]],
  });
  d.edge(tUsrRef.id, tNotifRead.id, '', {
    style: oneMany,
    exitX: 1, exitY: 0.4, entryX: 0.5, entryY: 0,
    points: [[1470, 368]],
  });

  d.edge(tNotif.id, tNotifRead.id, '', { style: oneMany, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });

  d.edge(tInq.id, tInqMsg.id, '', { style: oneMany, exitX: 1, exitY: 0.3, entryX: 0, entryY: 0.5 });
  d.edge(tInqMsg.id, tInqAtt.id, '', { style: oneMany, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });
  d.edge(tInq.id, tInqHist.id, '', { style: oneMany, exitX: 1, exitY: 0.72, entryX: 0, entryY: 0.5, points: [[325, 850], [325, 925]] });
  d.edge(tInq.id, tInqRead.id, '', {
    style: oneMany,
    exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 1,
    points: [[165, 1045], [800, 1045]],
  });

  save('Figure 11 - Entity Relationship Diagram Part B (Supporting).drawio', d);
}

// ============================================================================
// FIGURE 12 - UML Use Case Diagram
// ============================================================================
function buildFig12() {
  const d = new DiagramBuilder('UML Use Case Diagram', { pageWidth: 1520, pageHeight: 1120 });

  // System Boundary
  d.vertex('sys', 'REPAIRLINK', 240, 20, 1040, 1060, STYLES.umlBoundary);

  // Left Actors (3)
  const aCust = d.vertex('aCust', 'Customer',        80, 145, 48, 86, STYLES.umlActor);
  const aTech = d.vertex('aTech', 'Technician',      80, 475, 48, 86, STYLES.umlActor);
  const aInv  = d.vertex('aInv',  'Inventory Staff', 80, 815, 48, 86, STYLES.umlActor);

  // Right Actors (3)
  const aCash = d.vertex('aCash', 'Cashier',       1380, 165, 48, 86, STYLES.umlActor);
  const aMgr  = d.vertex('aMgr',  'Shop Manager',  1380, 495, 48, 86, STYLES.umlActor);
  const aAdm  = d.vertex('aAdm',  'Administrator', 1380, 825, 48, 86, STYLES.umlActor);

  const uw = 230;
  const uh = 54;

  // Customer use cases (top-left)
  const ucInq    = d.vertex('ucInq',    'Submit Pre-Visit Inquiry<br>&amp; Chat via OTP',    275,  70, uw, uh, STYLES.umlUseCase);
  const ucTrack  = d.vertex('ucTrack',  'Track Repair by<br>Reference # / Intake QR',        275, 142, uw, uh, STYLES.umlUseCase);
  const ucDecide = d.vertex('ucDecide', 'Approve or Decline<br>Repair Quotation',            275, 226, uw, uh, STYLES.umlUseCase);
  const ucReview = d.vertex('ucReview', 'Send Repair Messages<br>&amp; Submit Rating',       275, 300, uw, uh, STYLES.umlUseCase);

  // Technician use cases (mid-left)
  const ucIntake = d.vertex('ucIntake', 'Register Customer &amp; Device<br>(+ Repair History)', 275, 392, uw, uh, STYLES.umlUseCase);
  const ucDiag   = d.vertex('ucDiag',   'Perform Inspection &amp;<br>Diagnosis',             275, 462, uw, uh, STYLES.umlUseCase);
  const ucEst    = d.vertex('ucEst',    'Prepare / Revise<br>Repair Estimate',               275, 532, uw, uh, STYLES.umlUseCase);
  const ucRepair = d.vertex('ucRepair', 'Claim Job, Perform Repair<br>&amp; Attach Parts',   275, 602, uw, uh, STYLES.umlUseCase);
  const ucQA     = d.vertex('ucQA',     'Update Repair Status &amp;<br>Complete Quality Check', 275, 672, uw, uh, STYLES.umlUseCase);

  // Inventory Staff use cases (bottom-left)
  const ucCatalog = d.vertex('ucCatalog', 'Manage Parts Catalog &amp;<br>Print Code 128 Labels', 275, 766, uw, uh, STYLES.umlUseCase);
  const ucScan    = d.vertex('ucScan',    'Scan Code 128 Barcode<br>&amp; Adjust Stock',     275, 836, uw, uh, STYLES.umlUseCase);
  const ucSup     = d.vertex('ucSup',     'Manage Suppliers &amp;<br>Record Deliveries',     275, 906, uw, uh, STYLES.umlUseCase);
  const ucCount   = d.vertex('ucCount',   'Conduct Physical Stock<br>Count &amp; Reconcile', 275, 976, uw, uh, STYLES.umlUseCase);

  // Center shared / included use cases (shifted comfortably to x=650 so ZERO overlap with left column!)
  const ucLogin   = d.vertex('ucLogin',   'Sign In to Staff Portal',                         650,  75, 210, 50, STYLES.umlUseCase);
  const ucVerify  = d.vertex('ucVerify',  'Verify Ready Status &amp;<br>Approved Estimate',  650, 180, 210, 54, STYLES.umlUseCase);
  const ucWarAct  = d.vertex('ucWarAct',  'Activate Repair Warranty',                        650, 290, 210, 48, STYLES.umlUseCase);
  const ucDeduct  = d.vertex('ucDeduct',  'Deduct Inventory Stock<br>&amp; Log Movement',    650, 602, 210, 54, STYLES.umlUseCase);

  // Cashier use cases (top-right, x=1010)
  const ucPay     = d.vertex('ucPay',     'Record In-Person Payment<br>&amp; Issue Receipt', 1010, 125, uw, uh, STYLES.umlUseCase);
  const ucRel     = d.vertex('ucRel',     'Release Device (Optional<br>Signature)',          1010, 210, uw, uh, STYLES.umlUseCase);
  const ucWClaim  = d.vertex('ucWClaim',  'Register &amp; Release<br>Warranty Claims',       1010, 295, uw, uh, STYLES.umlUseCase);

  // Shop Manager use cases (mid-right)
  const ucAssign  = d.vertex('ucAssign',  'Assign Technicians &amp;<br>Monitor Workload',    1010, 400, uw, uh, STYLES.umlUseCase);
  const ucMon     = d.vertex('ucMon',     'Monitor Repairs, Inquiries<br>&amp; Reviews',     1010, 475, uw, uh, STYLES.umlUseCase);
  const ucWRev    = d.vertex('ucWRev',    'Review Warranty<br>Exceptions',                   1010, 550, uw, uh, STYLES.umlUseCase);
  const ucRep     = d.vertex('ucRep',     'View Reports &amp;<br>Export CSV',                1010, 625, uw, uh, STYLES.umlUseCase);

  // Administrator use cases (bottom-right)
  const ucUsers   = d.vertex('ucUsers',   'Manage Users &amp;<br>RBAC Permissions',          1010, 740, uw, uh, STYLES.umlUseCase);
  const ucAudit   = d.vertex('ucAudit',   'Review Audit Trail &amp;<br>Notifications',       1010, 815, uw, uh, STYLES.umlUseCase);
  const ucBkp     = d.vertex('ucBkp',     'Manage Database Backups<br>&amp; Restore',        1010, 890, uw, uh, STYLES.umlUseCase);
  const ucSet     = d.vertex('ucSet',     'Configure Shop, Services<br>&amp; SMTP Settings', 1010, 965, uw, uh, STYLES.umlUseCase);

  // Associations
  const assoc = STYLES.edgeStraight;
  [ucInq, ucTrack, ucDecide, ucReview].forEach((uc) =>
    d.edge(aCust, uc, '', { style: assoc, exitX: 1, exitY: 0.4, entryX: 0, entryY: 0.5 })
  );
  [ucIntake, ucDiag, ucEst, ucRepair, ucQA].forEach((uc) =>
    d.edge(aTech, uc, '', { style: assoc, exitX: 1, exitY: 0.4, entryX: 0, entryY: 0.5 })
  );
  [ucCatalog, ucScan, ucSup, ucCount].forEach((uc) =>
    d.edge(aInv, uc, '', { style: assoc, exitX: 1, exitY: 0.4, entryX: 0, entryY: 0.5 })
  );
  [ucPay, ucRel, ucWClaim].forEach((uc) =>
    d.edge(aCash, uc, '', { style: assoc, exitX: 0, exitY: 0.4, entryX: 1, entryY: 0.5 })
  );
  [ucAssign, ucMon, ucWRev, ucRep].forEach((uc) =>
    d.edge(aMgr, uc, '', { style: assoc, exitX: 0, exitY: 0.4, entryX: 1, entryY: 0.5 })
  );
  [ucUsers, ucAudit, ucBkp, ucSet].forEach((uc) =>
    d.edge(aAdm, uc, '', { style: assoc, exitX: 0, exitY: 0.4, entryX: 1, entryY: 0.5 })
  );

  // Genuine <<include>> and <<extend>> relationships — strictly non-overlapping lanes!
  const incStyle = `${STYLES.edgeDashed}`;
  // Approve/Decline <<extend>> Track Repair (arrow points to base use case ucTrack, directly vertical between ovals)
  d.edge(ucDecide, ucTrack, '&lt;&lt;extend&gt;&gt;', {
    style: incStyle,
    exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1,
    labelOffset: [46, 0],
  });
  d.edge(ucRepair, ucDeduct, '&lt;&lt;include&gt;&gt;', { style: incStyle, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(ucPay, ucVerify, '&lt;&lt;include&gt;&gt;', {
    style: incStyle,
    exitX: 0, exitY: 0.65, entryX: 1, entryY: 0.5,
    points: [[935, 160], [935, 207]],
    labelX: -0.2, labelOffset: [0, -10],
  });
  d.edge(ucRel, ucWarAct, '&lt;&lt;include&gt;&gt;', {
    style: incStyle,
    exitX: 0, exitY: 0.65, entryX: 1, entryY: 0.5,
    points: [[935, 245], [935, 314]],
    labelX: -0.2, labelOffset: [0, 12],
  });
  d.edge(ucIntake, ucLogin, '&lt;&lt;include&gt;&gt;', {
    style: incStyle,
    exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.65,
    points: [[595, 419], [595, 108]],
    labelX: 0.05, labelOffset: [0, -10],
  });
  d.edge(ucPay, ucLogin, '&lt;&lt;include&gt;&gt;', {
    style: incStyle,
    exitX: 0, exitY: 0.25, entryX: 1, entryY: 0.5,
    points: [[935, 138], [935, 100]],
    labelX: 0.2, labelOffset: [0, -10],
  });

  save('Figure 12 - Use Case Diagram.drawio', d);
}

// ============================================================================
// FIGURE 13 - Project Gantt Chart (June - December 2026, W1-W5 per month)
// ============================================================================
function buildFig13() {
  const months = ['Jun 2026', 'Jul 2026', 'Aug 2026', 'Sep 2026', 'Oct 2026', 'Nov 2026', 'Dec 2026'];
  const weeksPerMonth = 5;
  const totalWeeks = months.length * weeksPerMonth; // 35

  const leftX = 30;
  const topY = 30;
  const labelW = 380;
  const cellW = 28;
  const gridX = leftX + labelW;
  const gridW = totalWeeks * cellW; // 980
  const monthH = 30;
  const weekH = 26;
  const rowH = 32;

  const wk = (m, w) => m * 5 + (w - 1);

  const rows = [
    { type: 'phase', label: '1. Planning' },
    { type: 'task',  label: 'Requirements, Scope &amp; Sprint Backlog (Jun 29 – Jul W1)', start: wk(0, 5), end: wk(1, 1) },

    { type: 'phase', label: '2. Design' },
    { type: 'task',  label: 'Wireframes, ERD, DFDs &amp; RBAC Design (Jul 12 – Aug 7)', start: wk(1, 2), end: wk(2, 1) },

    { type: 'phase', label: '3. Development' },
    { type: 'task',  label: 'Sprint 1: Core Intake, Repairs &amp; RBAC (Aug 17 – 31)', start: wk(2, 3), end: wk(2, 5) },
    { type: 'task',  label: 'Sprint 2: Billing, Portal, Reports &amp; Backups (Sep 1 – 21)', start: wk(3, 1), end: wk(3, 3) },
    { type: 'task',  label: 'Sprint 3: Refinements &amp; Barcode Scanner (Nov W2 – W4)', start: wk(5, 2), end: wk(5, 4) },
    { type: 'mile',  label: 'Follow-up Client Interview (Nov 11)', at: wk(5, 2) },

    { type: 'phase', label: '4. Testing' },
    { type: 'task',  label: 'Iterative Functional &amp; Integration Testing (Sep – Dec W2)', start: wk(3, 1), end: wk(6, 2) },
    { type: 'mile',  label: 'USB Barcode Scanner Verification Test (Nov 25)', at: wk(5, 4) },
    { type: 'mile',  label: 'Automated PHPUnit Test Suite Run (Nov 30)', at: wk(5, 5) },

    { type: 'phase', label: '5. Deployment' },
    { type: 'mile',  label: 'Local Deployment &amp; Environment Setup (Aug 23)', at: wk(2, 4) },
    { type: 'mile',  label: 'Client System Demonstration (Nov 30)', at: wk(5, 5) },

    { type: 'phase', label: '6. Reviewing' },
    { type: 'task',  label: 'Stakeholder Review &amp; Manuscript Polish (Dec W1 – W2)', start: wk(6, 1), end: wk(6, 2) },
  ];

  const bodyH = rows.length * rowH;
  const totalH = topY + monthH + weekH + bodyH + 64;
  const d = new DiagramBuilder('Project Gantt Chart', { pageWidth: leftX + labelW + gridW + 40, pageHeight: totalH + 20 });

  d.vertex(
    'outer',
    '',
    leftX, topY, labelW + gridW, monthH + weekH + bodyH,
    'rounded=0;whiteSpace=wrap;html=1;strokeColor=#111111;strokeWidth=1.5;fillColor=#FFFFFF;'
  );

  d.vertex(
    'hdr_task',
    'Agile Phase / Activity',
    leftX, topY, labelW, monthH + weekH,
    'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.2;fillColor=#E6E6E6;align=left;spacingLeft=10;'
  );

  months.forEach((mLabel, mIdx) => {
    const mx = gridX + mIdx * weeksPerMonth * cellW;
    d.vertex(
      `m_${mIdx}`,
      mLabel,
      mx, topY, weeksPerMonth * cellW, monthH,
      'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.2;fillColor=#E6E6E6;'
    );
    for (let w = 1; w <= weeksPerMonth; w++) {
      const wx = mx + (w - 1) * cellW;
      d.vertex(
        `w_${mIdx}_${w}`,
        `W${w}`,
        wx, topY + monthH, cellW, weekH,
        'rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=10;fontColor=#222222;strokeColor=#555555;strokeWidth=0.8;fillColor=#F5F5F5;'
      );
      d.vertex(
        `col_${mIdx}_${w}`,
        '',
        wx, topY + monthH + weekH, cellW, bodyH,
        `rounded=0;whiteSpace=wrap;html=1;strokeColor=${w === 1 ? '#666666' : '#DCDCDC'};strokeWidth=${w === 1 ? '1' : '0.6'};fillColor=none;`
      );
    }
  });

  rows.forEach((r, idx) => {
    const ry = topY + monthH + weekH + idx * rowH;
    const isPhase = r.type === 'phase';

    d.vertex(
      `rowbg_${idx}`,
      '',
      leftX, ry, labelW + gridW, rowH,
      `rounded=0;whiteSpace=wrap;html=1;strokeColor=#CCCCCC;strokeWidth=0.7;fillColor=${isPhase ? '#F0F0F0' : 'none'};`
    );

    d.vertex(
      `rowlbl_${idx}`,
      r.label,
      leftX, ry, labelW, rowH,
      `rounded=0;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=11;fontStyle=${isPhase ? '1' : '0'};fontColor=#111111;strokeColor=#888888;strokeWidth=0.8;fillColor=${isPhase ? '#EFEFEF' : '#FFFFFF'};align=left;spacingLeft=${isPhase ? '10' : '22'};`
    );

    if (r.type === 'task') {
      const bx = gridX + r.start * cellW + 3;
      const bw = (r.end - r.start + 1) * cellW - 6;
      d.vertex(
        `bar_${idx}`,
        '',
        bx, ry + 8, bw, rowH - 16,
        'rounded=1;arcSize=20;whiteSpace=wrap;html=1;strokeColor=#111111;strokeWidth=1.2;fillColor=#4D4D4D;'
      );
    } else if (r.type === 'mile') {
      const mx = gridX + r.at * cellW + cellW / 2 - 8;
      d.vertex(
        `mile_${idx}`,
        '',
        mx, ry + 8, 16, 16,
        'rhombus;whiteSpace=wrap;html=1;strokeColor=#111111;strokeWidth=1.4;fillColor=#111111;'
      );
    }
  });

  const legY = topY + monthH + weekH + bodyH + 16;
  d.vertex('leg_b', '', leftX, legY + 4, 34, 14, 'rounded=1;arcSize=20;strokeColor=#111111;strokeWidth=1.2;fillColor=#4D4D4D;');
  d.vertex('leg_bt', 'Activity / Sprint Duration', leftX + 42, legY, 170, 22, 'text;html=1;align=left;verticalAlign=middle;fontFamily=Arial;fontSize=11;fontColor=#111111;strokeColor=none;fillColor=none;');

  d.vertex('leg_m', '', leftX + 235, legY + 3, 16, 16, 'rhombus;strokeColor=#111111;strokeWidth=1.4;fillColor=#111111;');
  d.vertex('leg_mt', 'Milestone / Key Deliverable', leftX + 258, legY, 190, 22, 'text;html=1;align=left;verticalAlign=middle;fontFamily=Arial;fontSize=11;fontColor=#111111;strokeColor=none;fillColor=none;');

  save('Figure 13 - Project Gantt Chart.drawio', d);
}

buildFig08();
buildFig09();
buildFig10();
buildFig11();
buildFig12();
buildFig13();
