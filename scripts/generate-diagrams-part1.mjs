/**
 * Generates Figures 01 through 07 (.drawio XML) in docs/diagrams/.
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
// FIGURE 01 - Agile Methodology (6-Phase Cycle)
// ============================================================================
function buildFig01() {
  const d = new DiagramBuilder('Agile Methodology', { pageWidth: 1100, pageHeight: 620 });

  const boxStyle =
    'rounded=1;arcSize=12;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=12;fontColor=#111111;strokeColor=#111111;strokeWidth=1.5;fillColor=#FFFFFF;spacing=8;';
  const hubStyle =
    'ellipse;whiteSpace=wrap;html=1;fontFamily=Arial;fontSize=13;fontStyle=1;fontColor=#111111;strokeColor=#111111;strokeWidth=1.6;fillColor=#EBEBEB;dashed=1;dashPattern=6 4;';

  // 6 phases in a clean clockwise 3-top / 3-bottom rectangular cycle around a central hub
  const w = 230;
  const h = 110;

  const p1 = d.vertex(
    'p1',
    '<b>1. Planning</b><br><font style="font-size:11px">Define scope, user roles,<br>repair workflow &amp; sprint backlog</font>',
    60, 40, w, h, boxStyle
  );
  const p2 = d.vertex(
    'p2',
    '<b>2. Design</b><br><font style="font-size:11px">Create UI wireframes, ERD,<br>DFDs, flowcharts &amp; RBAC matrix</font>',
    410, 40, w, h, boxStyle
  );
  const p3 = d.vertex(
    'p3',
    '<b>3. Development</b><br><font style="font-size:11px">Build Laravel modules, Code 128<br>barcode workflow &amp; customer portal</font>',
    760, 40, w, h, boxStyle
  );

  const hub = d.vertex(
    'hub',
    'Agile Iterative<br>Sprint Cycle<br><font style="font-size:11px;font-weight:normal">(Sprints 1–3)</font>',
    435, 225, 180, 100, hubStyle
  );

  const p6 = d.vertex(
    'p6',
    '<b>6. Reviewing</b><br><font style="font-size:11px">Gather stakeholder feedback,<br>refine features &amp; plan next sprint</font>',
    60, 400, w, h, boxStyle
  );
  const p5 = d.vertex(
    'p5',
    '<b>5. Deployment</b><br><font style="font-size:11px">Local deployment, database<br>migration &amp; client demonstration</font>',
    410, 400, w, h, boxStyle
  );
  const p4 = d.vertex(
    'p4',
    '<b>4. Testing</b><br><font style="font-size:11px">USB barcode scanner testing,<br>workflow QA &amp; PHPUnit suite</font>',
    760, 400, w, h, boxStyle
  );

  const arrow = `${STYLES.edgeOrtho}strokeWidth=1.8;`;
  d.edge(p1, p2, '', { style: arrow, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });
  d.edge(p2, p3, '', { style: arrow, exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5 });
  d.edge(p3, p4, '', { style: arrow, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(p4, p5, '', { style: arrow, exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5 });
  d.edge(p5, p6, '', { style: arrow, exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5 });
  d.edge(p6, p1, 'Next Iteration', {
    style: arrow,
    exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1,
    labelOffset: [46, 0],
  });

  // Subtle dashed spokes connecting hub visually without clutter
  const spoke = 'rounded=0;html=1;dashed=1;dashPattern=3 3;strokeColor=#888888;strokeWidth=1;endArrow=none;endFill=0;';
  d.edge(hub, p2, '', { style: spoke, exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1 });
  d.edge(hub, p5, '', { style: spoke, exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 01 - Agile Methodology.drawio', d);
}

// ============================================================================
// FIGURE 02 - Main System Flowchart
// ============================================================================
function buildFig02() {
  const d = new DiagramBuilder('Main System Flowchart', { pageWidth: 1180, pageHeight: 1580 });
  const cx = 420; // Main vertical spine center-x

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 46, STYLES.oval);
  const bring = d.vertex(
    'bring',
    'Customer submits pre-visit inquiry<br>or brings device to shop',
    cx - 140, 110, 280, 56, STYLES.io
  );
  const reg = d.vertex(
    'reg',
    'Register customer, device &amp; previous<br>repair history; create Repair Order',
    cx - 140, 200, 280, 58, STYLES.rect
  );
  const slip = d.vertex(
    'slip',
    'Issue intake receipt with tracking<br>reference number &amp; QR code',
    cx - 140, 290, 280, 56, STYLES.io
  );
  const track = d.vertex(
    'track',
    'Customer tracks repair status online<br>via reference number or intake QR code<br>(/track)',
    780, 282, 270, 72, STYLES.io
  );
  const diag = d.vertex(
    'diag',
    'Technician conducts device<br>inspection &amp; diagnosis',
    cx - 135, 380, 270, 54, STYLES.rect
  );
  const est = d.vertex(
    'est',
    'Prepare itemized repair estimate<br>(replacement parts + labor fee)',
    cx - 135, 468, 270, 54, STYLES.rect
  );
  const decApprove = d.vertex(
    'decApprove',
    'Estimate<br>approved?',
    cx - 85, 558, 170, 84, STYLES.diamond
  );

  // Declined branch (left)
  const declRec = d.vertex(
    'declRec',
    'Record Declined decision<br>&amp; update ticket status',
    50, 572, 200, 56, STYLES.rectGray
  );
  const declRet = d.vertex(
    'declRet',
    'Return device unrepaired<br>to customer at counter',
    50, 675, 200, 56, STYLES.rectGray
  );

  // Approved path (down spine)
  const assign = d.vertex(
    'assign',
    'Assign technician (Shop Manager / Admin)<br>or Technician claims approved job',
    cx - 145, 680, 290, 56, STYLES.rect
  );
  const repair = d.vertex(
    'repair',
    'Perform repair, log progress notes &amp;<br>attach parts used (deduct inventory)',
    cx - 145, 770, 290, 58, STYLES.rect
  );
  const decIncomplete = d.vertex(
    'decIncomplete',
    'Repair incomplete or<br>new fault found?',
    cx - 105, 864, 210, 90, STYLES.diamond
  );

  // Incomplete / On Hold / Revised Quote branch (right)
  const hold = d.vertex(
    'hold',
    'Update status to On Hold or<br>Waiting for Parts (notify customer)',
    770, 881, 250, 56, STYLES.rectGray
  );
  const decRevise = d.vertex(
    'decRevise',
    'Revised quotation<br>needed?',
    805, 680, 180, 86, STYLES.diamond
  );

  // Completion, Payment & Release
  const ready = d.vertex(
    'ready',
    'Complete quality check &amp; mark<br>Ready for Pickup (email notification)',
    cx - 140, 992, 280, 56, STYLES.rect
  );
  const inv = d.vertex(
    'inv',
    'Cashier opens locked invoice<br>&amp; confirms approved total due',
    cx - 140, 1082, 280, 56, STYLES.rect
  );
  const pay = d.vertex(
    'pay',
    'Record full in-person payment<br>(Cash, GCash, or Bank Transfer)',
    cx - 140, 1172, 280, 56, STYLES.io
  );
  const confirm = d.vertex(
    'confirm',
    'Confirm payment, mark invoice Paid<br>&amp; issue Official Receipt',
    cx - 140, 1262, 280, 56, STYLES.rect
  );
  const release = d.vertex(
    'release',
    'Release device to customer<br>(optional signature) &amp; activate warranty',
    cx - 140, 1352, 280, 58, STYLES.rect
  );
  const end = d.vertex('end', 'End', cx - 70, 1450, 140, 46, STYLES.oval);

  // Edges
  d.edge(start, bring, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(bring, reg, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(reg, slip, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(slip, track, 'Reference # / QR', {
    style: STYLES.edgeDashed,
    exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5,
  });
  d.edge(slip, diag, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(diag, est, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(est, decApprove, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  // Declined branch -> End (down far-left lane)
  d.edge(decApprove, declRec, 'No', { exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(declRec, declRet, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(declRet, end, '', {
    exitX: 0.5, exitY: 1, entryX: 0, entryY: 0.5,
    points: [[150, 1473]],
  });

  // Approved branch
  d.edge(decApprove, assign, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(assign, repair, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(repair, decIncomplete, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  // Incomplete branch
  d.edge(decIncomplete, hold, 'Yes', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(hold, decRevise, '', { exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1 });
  d.edge(decRevise, est, 'Yes', {
    exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5,
    points: [[895, 495]],
    labelOffset: [18, -30],
  });
  d.edge(decRevise, repair, 'No (Resume)', {
    exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5,
    points: [[650, 723], [650, 799]],
    labelOffset: [-10, -12],
  });

  // Complete path
  d.edge(decIncomplete, ready, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(ready, inv, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(inv, pay, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(pay, confirm, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(confirm, release, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(release, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 02 - Main System Flowchart.drawio', d);
}

// ============================================================================
// FIGURE 03 - Administrator Flowchart
// ============================================================================
function buildFig03() {
  const d = new DiagramBuilder('Administrator Flowchart', { pageWidth: 1320, pageHeight: 1000 });
  const cx = 660;

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 44, STYLES.oval);
  const login = d.vertex('login', 'Enter email &amp; password<br>(/staff-portal)', cx - 125, 104, 250, 52, STYLES.io);
  const decAuth = d.vertex('decAuth', 'Valid credentials &amp;<br>active account?', cx - 105, 188, 210, 82, STYLES.diamond);
  const err = d.vertex('err', 'Display authentication error<br>(rate-limited after 5 attempts)', cx + 195, 202, 230, 54, STYLES.io);
  const dash = d.vertex('dash', 'Load Administrator Dashboard<br>&amp; System Overview', cx - 135, 304, 270, 52, STYLES.rect);
  const choose = d.vertex('choose', 'Select Administration Module', cx - 120, 386, 240, 44, STYLES.rectGray);

  // 6 vertical module columns
  const cols = [
    { id: 'm1', x: 40,  label: '<b>Users &amp; Permissions</b><br>Create, update, deactivate<br>users &amp; toggle RBAC matrix' },
    { id: 'm2', x: 255, label: '<b>Technician &amp; Shop Setup</b><br>Manage technicians, assignments,<br>services &amp; customer reviews' },
    { id: 'm3', x: 470, label: '<b>Reports &amp; Analytics</b><br>Filter operational &amp; revenue<br>reports; export CSV' },
    { id: 'm4', x: 685, label: '<b>Audit Trail &amp; Alerts</b><br>Review activity logs &amp;<br>system notifications' },
    { id: 'm5', x: 900, label: '<b>Backup &amp; Restore</b><br>Create local/off-site backup,<br>schedule daily &amp; restore DB' },
    { id: 'm6', x: 1115, label: '<b>System Settings</b><br>Configure shop profile, markup,<br>warranty days &amp; SMTP mail' },
  ];
  const mw = 190;
  const mh = 104;
  const my = 480;
  cols.forEach((c) => d.vertex(c.id, c.label, c.x, my, mw, mh, STYLES.rect));

  const decMore = d.vertex('decMore', 'Choose another<br>module?', cx - 95, 650, 190, 80, STYLES.diamond);
  const logout = d.vertex('logout', 'Sign Out &amp; invalidate session', cx - 120, 766, 240, 48, STYLES.rect);
  const end = d.vertex('end', 'End', cx - 70, 846, 140, 44, STYLES.oval);

  d.edge(start, login, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(login, decAuth, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(decAuth, err, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(err, login, '', {
    exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5,
    points: [[cx + 310, 130]],
  });
  d.edge(decAuth, dash, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(dash, choose, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  // Fan out from choose to 6 modules cleanly along bus y=456
  cols.forEach((c) => {
    const midX = c.x + mw / 2;
    d.edge(choose, c.id, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[cx, 456], [midX, 456]],
    });
    d.edge(c.id, decMore, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[midX, 616], [cx, 616]],
    });
  });

  // Loop back around left side cleanly (x=16)
  d.edge(decMore, choose, 'Yes', {
    exitX: 0, exitY: 0.5, entryX: 0, entryY: 0.5,
    points: [[16, 690], [16, 408]],
    labelOffset: [-12, -10],
  });
  d.edge(decMore, logout, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(logout, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 03 - Administrator Flowchart.drawio', d);
}

// ============================================================================
// FIGURE 04 - Cashier Flowchart
// ============================================================================
function buildFig04() {
  const d = new DiagramBuilder('Cashier Flowchart', { pageWidth: 1020, pageHeight: 1460 });
  const cx = 460;

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 44, STYLES.oval);
  const login = d.vertex('login', 'Enter Cashier credentials<br>(/staff-portal)', cx - 130, 102, 260, 52, STYLES.io);
  const decAuth = d.vertex('decAuth', 'Valid credentials &amp;<br>active account?', cx - 105, 184, 210, 82, STYLES.diamond);
  const err = d.vertex('err', 'Display authentication error', cx + 190, 200, 210, 50, STYLES.io);

  const queue = d.vertex('queue', 'Open Counter Payment &amp; Pickup Queue<br>(/invoices)', cx - 145, 298, 290, 54, STYLES.rect);
  const select = d.vertex('select', 'Select customer invoice / repair order', cx - 140, 384, 280, 48, STYLES.io);
  const decElig = d.vertex('decElig', 'Ready for Pickup &amp;<br>approved quotation?', cx - 110, 464, 220, 86, STYLES.diamond);
  const notElig = d.vertex('notElig', 'Show ineligible notice<br>(payment blocked until ready)', cx + 185, 480, 220, 54, STYLES.rectGray);

  const confirmAmt = d.vertex('confirmAmt', 'Confirm locked approved balance due', cx - 140, 586, 280, 48, STYLES.rect);
  const recPay = d.vertex(
    'recPay',
    'Select in-person payment method<br>(Cash, GCash, or Bank Transfer)<br>&amp; enter amount received / reference #',
    cx - 150, 666, 300, 68, STYLES.io
  );
  const decFull = d.vertex('decFull', 'Full payment received<br>(amount &gt;= total due)?', cx - 115, 768, 230, 88, STYLES.diamond);
  const shortPay = d.vertex('shortPay', 'Prompt for full balance<br>(partial payment not allowed)', cx + 185, 785, 220, 54, STYLES.rectGray);

  const markPaid = d.vertex('markPaid', 'Mark invoice Paid &amp; compute change', cx - 140, 892, 280, 48, STYLES.rect);
  const receipt = d.vertex('receipt', 'Issue / print or email Official Receipt', cx - 140, 972, 280, 50, STYLES.io);
  const release = d.vertex(
    'release',
    'Verify recipient identity, capture optional<br>signature &amp; release device (activates warranty)',
    cx - 155, 1054, 310, 58, STYLES.rect
  );
  const decNext = d.vertex('decNext', 'Process next invoice<br>or warranty claim?', cx - 105, 1146, 210, 84, STYLES.diamond);
  const logout = d.vertex('logout', 'Sign Out &amp; invalidate session', cx - 125, 1266, 250, 48, STYLES.rect);
  const end = d.vertex('end', 'End', cx - 70, 1346, 140, 44, STYLES.oval);

  d.edge(start, login, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(login, decAuth, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(decAuth, err, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(err, login, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 295, 128]] });
  d.edge(decAuth, queue, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(queue, select, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(select, decElig, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decElig, notElig, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(notElig, queue, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 295, 325]] });

  d.edge(decElig, confirmAmt, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(confirmAmt, recPay, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(recPay, decFull, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decFull, shortPay, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(shortPay, recPay, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 295, 700]] });

  d.edge(decFull, markPaid, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(markPaid, receipt, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(receipt, release, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(release, decNext, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decNext, queue, 'Yes', {
    exitX: 0, exitY: 0.5, entryX: 0, entryY: 0.5,
    points: [[110, 1188], [110, 325]],
    labelOffset: [-12, -12],
  });
  d.edge(decNext, logout, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(logout, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 04 - Cashier Flowchart.drawio', d);
}

// ============================================================================
// FIGURE 05 - Technician Flowchart
// ============================================================================
function buildFig05() {
  const d = new DiagramBuilder('Technician Flowchart', { pageWidth: 1120, pageHeight: 1480 });
  const cx = 440;

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 44, STYLES.oval);
  const login = d.vertex('login', 'Sign in as Technician<br>(/staff-portal)', cx - 125, 102, 250, 50, STYLES.io);
  const decAuth = d.vertex('decAuth', 'Valid credentials &amp;<br>active account?', cx - 105, 182, 210, 80, STYLES.diamond);
  const err = d.vertex('err', 'Display authentication error', cx + 195, 198, 210, 48, STYLES.io);

  const intake = d.vertex(
    'intake',
    'Register walk-in customer &amp; device (+ repair<br>history) or open assigned / claimable job',
    cx - 155, 294, 310, 58, STYLES.rect
  );
  const diag = d.vertex(
    'diag',
    'Inspect device &amp; record technical<br>diagnosis and findings',
    cx - 140, 384, 280, 54, STYLES.rect
  );
  const est = d.vertex(
    'est',
    'Prepare itemized repair estimate<br>(select inventory parts + labor fee)',
    cx - 140, 470, 280, 54, STYLES.rect
  );
  const decApp = d.vertex('decApp', 'Customer approves<br>estimate?', cx - 100, 558, 200, 84, STYLES.diamond);

  // Declined branch (left)
  const decl = d.vertex('decl', 'Record Declined status;<br>queue device for counter return', 40, 572, 210, 56, STYLES.rectGray);

  // Approved path
  const claim = d.vertex(
    'claim',
    'Claim approved job or receive<br>Shop Manager assignment',
    cx - 140, 678, 280, 54, STYLES.rect
  );
  const work = d.vertex(
    'work',
    'Start repair, log progress notes &amp;<br>attach parts used (deduct inventory)',
    cx - 145, 766, 290, 58, STYLES.rect
  );
  const decInc = d.vertex('decInc', 'Repair incomplete or<br>new fault found?', cx - 105, 858, 210, 86, STYLES.diamond);

  // Right loop
  const hold = d.vertex('hold', 'Update status to On Hold or<br>Waiting for Parts', 760, 874, 230, 54, STYLES.rectGray);
  const decRev = d.vertex('decRev', 'Revised quotation<br>needed?', 785, 670, 180, 84, STYLES.diamond);

  const qa = d.vertex(
    'qa',
    'Perform quality check, enter work summary<br>&amp; mark Ready for Pickup',
    cx - 150, 982, 300, 56, STYLES.rect
  );
  const handoff = d.vertex(
    'handoff',
    'Hand over completed device to Cashier<br>for payment &amp; customer release',
    cx - 150, 1070, 300, 54, STYLES.rect
  );
  const decMore = d.vertex('decMore', 'Handle another<br>repair job?', cx - 95, 1158, 190, 80, STYLES.diamond);
  const logout = d.vertex('logout', 'Sign Out &amp; invalidate session', cx - 125, 1272, 250, 48, STYLES.rect);
  const end = d.vertex('end', 'End', cx - 70, 1352, 140, 44, STYLES.oval);

  d.edge(start, login, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(login, decAuth, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(decAuth, err, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(err, login, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 300, 127]] });
  d.edge(decAuth, intake, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(intake, diag, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(diag, est, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(est, decApp, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decApp, decl, 'No', { exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(decl, decMore, '', {
    exitX: 0.5, exitY: 1, entryX: 0.25, entryY: 0.25,
    points: [[145, 1142], [392, 1142]],
  });

  d.edge(decApp, claim, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(claim, work, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(work, decInc, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decInc, hold, 'Yes', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(hold, decRev, '', { exitX: 0.5, exitY: 0, entryX: 0.5, entryY: 1 });
  d.edge(decRev, est, 'Yes', {
    exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5,
    points: [[875, 497]],
    labelOffset: [16, -25],
  });
  d.edge(decRev, work, 'No (Resume)', {
    exitX: 0, exitY: 0.5, entryX: 1, entryY: 0.5,
    points: [[665, 712], [665, 795]],
    labelOffset: [-12, -12],
  });

  d.edge(decInc, qa, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(qa, handoff, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(handoff, decMore, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  d.edge(decMore, intake, 'Yes', {
    exitX: 0, exitY: 0.5, entryX: 0, entryY: 0.5,
    points: [[20, 1198], [20, 323]],
    labelOffset: [-12, -12],
  });
  d.edge(decMore, logout, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(logout, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 05 - Technician Flowchart.drawio', d);
}

// ============================================================================
// FIGURE 06 - Shop Manager Flowchart
// ============================================================================
function buildFig06() {
  const d = new DiagramBuilder('Shop Manager Flowchart', { pageWidth: 1320, pageHeight: 1000 });
  const cx = 660;

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 44, STYLES.oval);
  const login = d.vertex('login', 'Enter Shop Manager credentials<br>(/staff-portal)', cx - 135, 104, 270, 52, STYLES.io);
  const decAuth = d.vertex('decAuth', 'Valid credentials &amp;<br>active account?', cx - 105, 188, 210, 82, STYLES.diamond);
  const err = d.vertex('err', 'Display authentication error<br>(rate-limited after 5 attempts)', cx + 195, 202, 230, 54, STYLES.io);
  const dash = d.vertex('dash', 'Load Shop Manager Dashboard<br>(Operations &amp; Assignments)', cx - 140, 304, 280, 52, STYLES.rect);
  const choose = d.vertex('choose', 'Select Operations &amp; Oversight Module', cx - 135, 386, 270, 44, STYLES.rectGray);

  const cols = [
    { id: 'm1', x: 40,  label: '<b>Technician Workload &amp; Assignments</b><br>Monitor benches, assign or<br>reassign approved repair jobs' },
    { id: 'm2', x: 255, label: '<b>Repairs, Customers &amp; Reviews</b><br>Track all repair stages, view<br>customers &amp; moderate reviews' },
    { id: 'm3', x: 470, label: '<b>Stock, Billing &amp; Warranties</b><br>Read-only parts/suppliers/invoices;<br>decide warranty claim exceptions' },
    { id: 'm4', x: 685, label: '<b>Customer Inquiries</b><br>Respond to pre-visit messages<br>&amp; update inquiry statuses' },
    { id: 'm5', x: 900, label: '<b>Reports &amp; Export</b><br>Filter repair, revenue &amp; parts<br>reports; download CSV' },
    { id: 'm6', x: 1115, label: '<b>Audit Logs &amp; Account</b><br>Review shop activity trail &amp;<br>update account password' },
  ];
  const mw = 190;
  const mh = 110;
  const my = 480;
  cols.forEach((c) => d.vertex(c.id, c.label, c.x, my, mw, mh, STYLES.rect));

  const decMore = d.vertex('decMore', 'Select another<br>module?', cx - 95, 656, 190, 80, STYLES.diamond);
  const logout = d.vertex('logout', 'Sign Out &amp; invalidate session', cx - 120, 772, 240, 48, STYLES.rect);
  const end = d.vertex('end', 'End', cx - 70, 852, 140, 44, STYLES.oval);

  d.edge(start, login, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(login, decAuth, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(decAuth, err, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(err, login, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 310, 130]] });
  d.edge(decAuth, dash, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(dash, choose, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  cols.forEach((c) => {
    const midX = c.x + mw / 2;
    d.edge(choose, c.id, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[cx, 456], [midX, 456]],
    });
    d.edge(c.id, decMore, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[midX, 622], [cx, 622]],
    });
  });

  d.edge(decMore, choose, 'Yes', {
    exitX: 0, exitY: 0.5, entryX: 0, entryY: 0.5,
    points: [[16, 696], [16, 408]],
    labelOffset: [-12, -10],
  });
  d.edge(decMore, logout, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(logout, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 06 - Shop Manager Flowchart.drawio', d);
}

// ============================================================================
// FIGURE 07 - Inventory Staff Flowchart
// ============================================================================
function buildFig07() {
  const d = new DiagramBuilder('Inventory Staff Flowchart', { pageWidth: 1260, pageHeight: 1020 });
  const cx = 630;

  const start = d.vertex('start', 'Start', cx - 70, 30, 140, 44, STYLES.oval);
  const login = d.vertex('login', 'Enter Inventory Staff credentials<br>(/staff-portal)', cx - 140, 104, 280, 52, STYLES.io);
  const decAuth = d.vertex('decAuth', 'Valid credentials &amp;<br>active account?', cx - 105, 188, 210, 82, STYLES.diamond);
  const err = d.vertex('err', 'Display authentication error', cx + 195, 204, 215, 50, STYLES.io);
  const dash = d.vertex('dash', 'Load Inventory Staff Dashboard<br>(Stock Overview &amp; Alerts)', cx - 140, 304, 280, 52, STYLES.rect);
  const choose = d.vertex('choose', 'Select Inventory Operation', cx - 120, 386, 240, 44, STYLES.rectGray);

  // 5 columns cleanly spaced
  const cols = [
    { id: 'c1', x: 40,  label: '<b>Parts Catalog</b><br>Add/edit spare parts,<br>set reorder levels &amp;<br>print Code 128 labels' },
    { id: 'c2', x: 278, label: '<b>Barcode Scan &amp; Stock Adjust</b><br>Scan Code 128 barcode (USB)<br>&rarr; receive stock-in, return,<br>mark damaged, or adjust qty' },
    { id: 'c3', x: 516, label: '<b>Suppliers &amp; Purchases</b><br>Manage suppliers &amp; record<br>deliveries; auto-update cost,<br>markup &amp; selling price' },
    { id: 'c4', x: 754, label: '<b>Physical Stock Count</b><br>Start count session &rarr;<br>enter actual shelf qty &rarr;<br>finalize &amp; reconcile variances' },
    { id: 'c5', x: 992, label: '<b>Low-Stock Alerts</b><br>Monitor low / out-of-stock<br>items, flag reorder requests<br>&amp; review movement ledger' },
  ];
  const mw = 216;
  const mh = 116;
  const my = 480;
  cols.forEach((c) => d.vertex(c.id, c.label, c.x, my, mw, mh, STYLES.rect));

  const decMore = d.vertex('decMore', 'Perform another<br>inventory task?', cx - 95, 662, 190, 80, STYLES.diamond);
  const logout = d.vertex('logout', 'Sign Out &amp; invalidate session', cx - 120, 778, 240, 48, STYLES.rect);
  const end = d.vertex('end', 'End', cx - 70, 858, 140, 44, STYLES.oval);

  d.edge(start, login, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(login, decAuth, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });
  d.edge(decAuth, err, 'No', { exitX: 1, exitY: 0.5, entryX: 0, entryY: 0.5, labelOffset: [0, -10] });
  d.edge(err, login, '', { exitX: 0.5, exitY: 0, entryX: 1, entryY: 0.5, points: [[cx + 302, 130]] });
  d.edge(decAuth, dash, 'Yes', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(dash, choose, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  cols.forEach((c) => {
    const midX = c.x + mw / 2;
    d.edge(choose, c.id, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[cx, 456], [midX, 456]],
    });
    d.edge(c.id, decMore, '', {
      exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0,
      points: [[midX, 628], [cx, 628]],
    });
  });

  d.edge(decMore, choose, 'Yes', {
    exitX: 0, exitY: 0.5, entryX: 0, entryY: 0.5,
    points: [[16, 702], [16, 408]],
    labelOffset: [-12, -10],
  });
  d.edge(decMore, logout, 'No', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0, labelOffset: [16, -2] });
  d.edge(logout, end, '', { exitX: 0.5, exitY: 1, entryX: 0.5, entryY: 0 });

  save('Figure 07 - Inventory Staff Flowchart.drawio', d);
}

buildFig01();
buildFig02();
buildFig03();
buildFig04();
buildFig05();
buildFig06();
buildFig07();
