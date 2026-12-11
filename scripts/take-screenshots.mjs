import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT = path.resolve(__dirname, '..');

// Load Playwright from either local node_modules, NODE_PATH, or ~/.cache/repairlink-playwright
const require = createRequire(import.meta.url);
function loadPlaywright() {
  const candidates = [
    'playwright',
    path.join(process.env.HOME || '', '.cache/repairlink-playwright/node_modules/playwright'),
  ];
  for (const mod of candidates) {
    try {
      return require(mod);
    } catch {
      // try next
    }
  }
  throw new Error(
    'Playwright is not installed. Run: npm --prefix ~/.cache/repairlink-playwright install playwright && npx --prefix ~/.cache/repairlink-playwright playwright install chromium'
  );
}

const { chromium } = loadPlaywright();

const BASE_URL = (process.env.SCREENSHOT_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OUT_DIR = path.join(ROOT, 'docs', 'screenshots');
const TARGETS_PATH = path.join(__dirname, '.screenshot-targets.json');
const REPORT_PATH = path.join(__dirname, '.screenshot-report.json');

if (!fs.existsSync(TARGETS_PATH)) {
  throw new Error(`Missing ${TARGETS_PATH}. Run "php scripts/prepare-screenshot-db.php" first.`);
}

const targets = JSON.parse(fs.readFileSync(TARGETS_PATH, 'utf8'));
fs.mkdirSync(OUT_DIR, { recursive: true });

const ACCOUNTS = {
  Administrator: { email: 'admin@irepair.com', password: 'password' },
  'Shop Manager': { email: 'lea@irepair.com', password: 'password' },
  Technician: { email: 'jun@irepair.com', password: 'password' },
  'Inventory Staff': { email: 'inventory@irepair.com', password: 'password' },
  Cashier: { email: 'cashier@irepair.com', password: 'password' },
};

const results = [];

async function waitPageReady(page) {
  await page.waitForLoadState('domcontentloaded');
  await page.waitForLoadState('networkidle', { timeout: 2500 }).catch(() => {});

  // Wait for fonts and images
  await page.evaluate(async () => {
    if (document.fonts && document.fonts.ready) {
      await document.fonts.ready;
    }
    const imgs = Array.from(document.images);
    await Promise.all(
      imgs.map((img) =>
        img.complete
          ? Promise.resolve()
          : new Promise((resolve) => {
              img.addEventListener('load', resolve, { once: true });
              img.addEventListener('error', resolve, { once: true });
              setTimeout(resolve, 3000);
            })
      )
    );
  });

  // Wait for any skeleton / loading spinners to clear
  await page
    .waitForFunction(() => {
      const spinners = document.querySelectorAll('.animate-spin, .animate-pulse, [data-skeleton-loading]');
      for (const el of spinners) {
        const style = window.getComputedStyle(el);
        if (style.display !== 'none' && style.visibility !== 'hidden' && el.offsetParent !== null) {
          return false;
        }
      }
      return true;
    }, { timeout: 5000 })
    .catch(() => {});

  // Force light theme, expanded sidebar, and hide/dismiss any toast or flash overlays
  await page.evaluate(() => {
    try {
      localStorage.setItem('color-scheme', 'light');
      localStorage.removeItem('sidebar-collapsed');
    } catch {}
    const meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) meta.setAttribute('content', 'light');
    delete document.documentElement.dataset.sidebar;

    // Close any active toast buttons first
    document.querySelectorAll('[data-toast-close]').forEach((btn) => btn.click());

    // Hide toast container & flash banners so captures are clean
    const toastContainer = document.getElementById('toast-container');
    if (toastContainer) toastContainer.style.display = 'none';
    document.querySelectorAll('.toast-region, .toast-item').forEach((el) => {
      el.style.display = 'none';
    });
  });

  await page.waitForTimeout(200);
}

async function createCleanContext(browser) {
  const context = await browser.newContext({
    viewport: { width: 1920, height: 1080 },
    deviceScaleFactor: 1,
    colorScheme: 'light',
    reducedMotion: 'reduce',
  });
  await context.addInitScript(() => {
    try {
      localStorage.setItem('color-scheme', 'light');
      localStorage.removeItem('sidebar-collapsed');
    } catch {}
  });
  return context;
}

async function signIn(page, role) {
  const creds = ACCOUNTS[role];
  const loginUrl = `${BASE_URL}${targets.staffLoginPath}`;
  await page.goto(loginUrl, { waitUntil: 'networkidle' });
  await page.fill('input[name="email"]', creds.email);
  await page.fill('input[name="password"]', creds.password);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle' }),
    page.click('button[type="submit"]'),
  ]);
  await waitPageReady(page);
}

async function capture({
  figure,
  role,
  urlPath,
  fileName,
  page,
  prepare = null,
  elementSelector = null,
  skipGoto = false,
}) {
  const fullUrl = `${BASE_URL}${urlPath}`;
  const filePath = path.join(OUT_DIR, fileName);
  let status = 'OK';
  let note = '';

  try {
    let response = null;
    if (!skipGoto) {
      response = await page.goto(fullUrl, { waitUntil: 'load', timeout: 20000 });
      if (response && response.status() >= 400) {
        status = `HTTP ${response.status()}`;
      }
    }
    await waitPageReady(page);

    if (typeof prepare === 'function') {
      await prepare(page);
      await waitPageReady(page);
    }

    // Check for obvious server error pages
    const bodyText = await page.evaluate(() => document.body?.innerText || '');
    if (
      /Whoops|Fatal error|Uncaught Error|403\s*\|\s*Forbidden|404\s*\|\s*Not Found|500\s*\|\s*Server Error|SQLSTATE/i.test(
        bodyText.slice(0, 600)
      )
    ) {
      status = 'ERROR PAGE';
      note = bodyText.slice(0, 120).replace(/\s+/g, ' ');
    }

    if (elementSelector) {
      const loc = page.locator(elementSelector).first();
      await loc.waitFor({ state: 'visible', timeout: 5000 });
      await loc.scrollIntoViewIfNeeded();
      await page.waitForTimeout(250);
      await loc.screenshot({ path: filePath, type: 'png' });
    } else {
      await page.screenshot({ path: filePath, type: 'png', fullPage: false });
    }
  } catch (err) {
    status = 'FAILED';
    note = err.message;
  }

  const entry = { figure, urlPath, role, fileName, status, note };
  results.push(entry);
  console.log(`[${status}] Fig ${figure} (${role}) -> ${fileName}${note ? ' :: ' + note : ''}`);
}

async function main() {
  const browser = await chromium.launch({ headless: true });

  try {
    // --- SIGNED OUT: Figure 22 (Staff Sign-In) & Public 54, 55, 56 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();

      await capture({
        figure: '22',
        role: 'Signed out',
        urlPath: targets.staffLoginPath,
        fileName: 'Figure 22 - Staff Sign-In Interface.png',
        page,
      });

      await capture({
        figure: '54',
        role: 'Signed out (Public)',
        urlPath: '/',
        fileName: 'Figure 54 - Public Landing Page.png',
        page,
      });

      await capture({
        figure: '55',
        role: 'Signed out (Public)',
        urlPath: `/track?ref=${encodeURIComponent(targets.trackingRef)}`,
        fileName: 'Figure 55 - Customer Repair Tracking View.png',
        page,
      });

      await capture({
        figure: '56',
        role: 'Signed out (Public)',
        urlPath: targets.inquiryConversationPath,
        fileName: 'Figure 56 - Customer Inquiry Conversation View.png',
        page,
      });

      await ctx.close();
    }

    // --- ADMINISTRATOR: Figures 23 - 33 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();
      await signIn(page, 'Administrator');

      const adminScreens = [
        ['23', '/dashboard', 'Figure 23 - Administrator Dashboard.png'],
        ['24', '/notifications', 'Figure 24 - Notifications View.png'],
        ['25', `/inquiries?inquiry=${targets.inquiryId}`, 'Figure 25 - Staff Inquiry Management View.png'],
        ['26', '/customers', 'Figure 26 - Customer Management View.png'],
        ['27', '/devices', 'Figure 27 - Device Management View.png'],
        ['28', '/repairs', 'Figure 28 - Repair Management View.png'],
        ['29', '/assignments', 'Figure 29 - Administrator Assignment View.png'],
        ['30', '/users', 'Figure 30 - User Management View.png'],
        ['31', '/audit', 'Figure 31 - Audit Trail View.png'],
        ['32', '/backups', 'Figure 32 - Database Backup View.png'],
        ['33', '/settings', 'Figure 33 - System Settings View.png'],
      ];

      for (const [figure, urlPath, fileName] of adminScreens) {
        await capture({ figure, role: 'Administrator', urlPath, fileName, page });
      }
      await ctx.close();
    }

    // --- SHOP MANAGER: Figures 34 - 37 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();
      await signIn(page, 'Shop Manager');

      const managerScreens = [
        ['34', '/dashboard', 'Figure 34 - Shop Manager Dashboard.png'],
        ['35', '/technicians', 'Figure 35 - Technician Workload View.png'],
        ['36', '/reports', 'Figure 36 - Reports View.png'],
        ['37', '/account', 'Figure 37 - Shop Manager Account Settings.png'],
      ];

      for (const [figure, urlPath, fileName] of managerScreens) {
        await capture({ figure, role: 'Shop Manager', urlPath, fileName, page });
      }
      await ctx.close();
    }

    // --- TECHNICIAN: Figures 38 - 43 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();
      await signIn(page, 'Technician');

      await capture({
        figure: '38',
        role: 'Technician',
        urlPath: '/dashboard',
        fileName: 'Figure 38 - Technician Dashboard.png',
        page,
      });

      await capture({
        figure: '39',
        role: 'Technician',
        urlPath: '/repairs?scope=claimable',
        fileName: 'Figure 39 - Technician Unclaimed Devices View.png',
        page,
      });

      await capture({
        figure: '40',
        role: 'Technician',
        urlPath: `/repairs/${targets.workbenchTicketKey}?tab=diagnosis`,
        fileName: 'Figure 40 - Repair Workbench View.png',
        page,
      });

      await capture({
        figure: '41',
        role: 'Technician',
        urlPath: `/repairs/${targets.quotationTicketKey}?tab=quotation`,
        fileName: 'Figure 41 - Repair Quotation Interface.png',
        page,
      });

      await capture({
        figure: '41.1',
        role: 'Technician',
        urlPath: `/repairs/${targets.estimateFormTicketKey}?tab=quotation`,
        fileName: 'Figure 41.1 - Repair Quotation Interface (Estimate Form).png',
        page,
        prepare: async (p) => {
          // Add a realistic Samsung phone part so itemized breakdown & total populate live
          const picker = p.locator('#q-part-picker');
          if (await picker.isVisible()) {
            const chosenValue = await picker.evaluate((sel) => {
              const opts = Array.from(sel.options).filter((o) => o.value && !o.disabled);
              const samsung = opts.find((o) => /Samsung/i.test(o.textContent || ''));
              return samsung ? samsung.value : (opts.length ? opts[0].value : '');
            });
            if (chosenValue) {
              await picker.selectOption(chosenValue);
              await p.click('button:has-text("Add part")');
              await p.waitForTimeout(200);
            }
          }
          // Scroll so Diagnosis summary, Replacement parts, Labor fee, and Repair cost summary sit cleanly in view
          await p.locator('#estimate-parts').scrollIntoViewIfNeeded().catch(() => {});
          await p.evaluate(() => window.scrollBy(0, -135));
        },
      });

      await capture({
        figure: '42',
        role: 'Technician',
        urlPath: `/repairs/${targets.progressTicketKey}?tab=repair`,
        fileName: 'Figure 42 - Repair Parts and Progress Interface.png',
        page,
        prepare: async (p) => {
          await p.locator('#progress-summary').scrollIntoViewIfNeeded().catch(() => {});
          await p.evaluate(() => window.scrollBy(0, -140));
        },
      });

      await capture({
        figure: '42.1',
        role: 'Technician',
        urlPath: `/repairs/${targets.statusFormTicketKey}?tab=repair`,
        fileName: 'Figure 42.1 - Repair Parts and Progress Interface (Status Form).png',
        page,
        prepare: async (p) => {
          await p.locator('#progress-testing').scrollIntoViewIfNeeded().catch(() => {});
          await p.evaluate(() => window.scrollBy(0, -80));
        },
      });

      await capture({
        figure: '43',
        role: 'Technician',
        urlPath: '/account',
        fileName: 'Figure 43 - Technician Account Settings.png',
        page,
      });

      await ctx.close();
    }

    // --- INVENTORY STAFF: Figures 44 - 48 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();
      await signIn(page, 'Inventory Staff');

      await capture({
        figure: '44',
        role: 'Inventory Staff',
        urlPath: '/dashboard',
        fileName: 'Figure 44 - Inventory Staff Dashboard.png',
        page,
      });

      await capture({
        figure: '45',
        role: 'Inventory Staff',
        urlPath: '/parts',
        fileName: 'Figure 45 - Parts Inventory View.png',
        page,
        prepare: async (p) => {
          // Close Physical Stock Counts panel so Fig 45 shows Scanner + Parts Catalog cleanly
          const btn = p.locator('button:has-text("Stock counts")');
          const countHeading = p.locator('#stock-count-heading');
          if (await countHeading.isVisible()) {
            await btn.click();
            await p.waitForTimeout(250);
          }
          await p.evaluate(() => window.scrollTo(0, 0));
        },
      });

      await capture({
        figure: '46',
        role: 'Inventory Staff',
        urlPath: '/parts',
        fileName: 'Figure 46 - Stock Movement and Physical Count View.png',
        page,
        prepare: async (p) => {
          const countHeading = p.locator('#stock-count-heading');
          if (!(await countHeading.isVisible())) {
            await p.locator('button:has-text("Stock counts")').click();
            await p.waitForTimeout(250);
          }
          await countHeading.scrollIntoViewIfNeeded();
          await p.evaluate(() => window.scrollBy(0, -32));
        },
      });

      await capture({
        figure: '46.1',
        role: 'Inventory Staff',
        urlPath: '/parts',
        fileName: 'Figure 46.1 - Stock Movement and Physical Count View (Movement Ledger).png',
        page,
        skipGoto: true,
        prepare: async (p) => {
          const ledger = p.locator('#parts-usage-heading');
          await ledger.scrollIntoViewIfNeeded();
          await p.evaluate(() => window.scrollBy(0, -32));
        },
      });

      await capture({
        figure: '47',
        role: 'Inventory Staff',
        urlPath: '/suppliers',
        fileName: 'Figure 47 - Supplier Management and Purchase View.png',
        page,
      });

      await capture({
        figure: '47.1',
        role: 'Inventory Staff',
        urlPath: '/suppliers?tab=Purchase+history',
        fileName: 'Figure 47.1 - Supplier Management and Purchase View (Purchase History).png',
        page,
      });

      await capture({
        figure: '47.2',
        role: 'Inventory Staff',
        urlPath: '/suppliers',
        fileName: 'Figure 47.2 - Supplier Management and Purchase View (Receive Stock).png',
        page,
        prepare: async (p) => {
          await p.click('button:has-text("Record supplier delivery")');
          await p.locator('#record-purchase-title').waitFor({ state: 'visible', timeout: 5000 });
          const select = p.locator('#pr-part-id');
          const optVal = await select.evaluate((sel) => {
            const match = Array.from(sel.options).find((o) => o.textContent?.includes('P-009'));
            if (match) return match.value;
            const first = Array.from(sel.options).find((o) => o.value);
            return first ? first.value : '';
          });
          if (optVal) {
            await select.selectOption(optVal);
          }
          await p.fill('#pr-ref', 'DR-2026-1120');
          await p.fill('#pr-q', '5');
          await p.fill('#pr-t', '9772.75');
          await p.waitForTimeout(250);
        },
      });

      await capture({
        figure: '48',
        role: 'Inventory Staff',
        urlPath: '/account',
        fileName: 'Figure 48 - Inventory Staff Account Settings.png',
        page,
      });

      await ctx.close();
    }

    // --- CASHIER: Figures 49 - 53 ---
    {
      const ctx = await createCleanContext(browser);
      const page = await ctx.newPage();
      await signIn(page, 'Cashier');

      await capture({
        figure: '49',
        role: 'Cashier',
        urlPath: '/dashboard',
        fileName: 'Figure 49 - Cashier Dashboard.png',
        page,
      });

      await capture({
        figure: '50',
        role: 'Cashier',
        urlPath: '/invoices',
        fileName: 'Figure 50 - Invoice Management View.png',
        page,
      });

      await capture({
        figure: '51',
        role: 'Cashier',
        urlPath: `/invoices/${targets.receiptInvoiceKey}`,
        fileName: 'Figure 51 - Invoice and Receipt View.png',
        page,
      });

      await capture({
        figure: '51.1',
        role: 'Cashier',
        urlPath: `/invoices/${targets.paymentInvoiceKey}`,
        fileName: 'Figure 51.1 - Invoice and Receipt View (Counter Payment).png',
        page,
        prepare: async (p) => {
          const amt = p.locator('#amt');
          if (await amt.isVisible()) {
            await amt.fill('2000');
            await p.waitForTimeout(200);
          }
        },
      });

      await capture({
        figure: '51.2',
        role: 'Cashier',
        urlPath: `/invoices/${targets.releaseInvoiceKey}`,
        fileName: 'Figure 51.2 - Invoice and Receipt View (Device Release).png',
        page,
      });

      await capture({
        figure: '52',
        role: 'Cashier',
        urlPath: '/warranty',
        fileName: 'Figure 52 - Warranty Management View.png',
        page,
      });

      await capture({
        figure: '53',
        role: 'Cashier',
        urlPath: '/account',
        fileName: 'Figure 53 - Cashier Account Settings.png',
        page,
      });

      await ctx.close();
    }
  } finally {
    await browser.close();
  }

  // Sort results by numeric figure order for clean reporting
  results.sort((a, b) => parseFloat(a.figure) - parseFloat(b.figure));
  fs.writeFileSync(REPORT_PATH, JSON.stringify(results, null, 2) + '\n');

  const failures = results.filter((r) => r.status !== 'OK');
  console.log(`\nCaptured ${results.length} screenshots (${results.length - failures.length} OK, ${failures.length} issues).`);
  if (failures.length > 0) {
    process.exitCode = 1;
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
