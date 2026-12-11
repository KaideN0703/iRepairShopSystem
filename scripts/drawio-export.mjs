/**
 * Exports .drawio XML files to 3x scale PNGs with white background and 20px border
 * using the official diagrams.net viewer-static.min.js inside headless Chromium.
 */
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT = path.resolve(__dirname, '..');

const require = createRequire(import.meta.url);
function loadPlaywright() {
  const candidates = [
    'playwright',
    path.join(process.env.HOME || '', '.cache/repairlink-playwright/node_modules/playwright'),
  ];
  for (const mod of candidates) {
    try {
      return require(mod);
    } catch {}
  }
  throw new Error('Playwright not found.');
}

const { chromium } = loadPlaywright();
const VIEWER_JS = path.join(
  process.env.HOME || '',
  '.cache/repairlink-playwright/drawio-viewer/viewer-static.min.js'
);
const DIAGRAMS_DIR = path.join(ROOT, 'docs', 'diagrams');

async function exportFiles(targetFiles) {
  const viewerCode = fs.readFileSync(VIEWER_JS, 'utf8');
  const browser = await chromium.launch({ headless: true });

  try {
    const context = await browser.newContext({
      viewport: { width: 2600, height: 2200 },
      deviceScaleFactor: 3,
    });

    for (const drawioPath of targetFiles) {
      const xml = fs.readFileSync(drawioPath, 'utf8');
      const pngPath = drawioPath.replace(/\.drawio$/i, '.png');
      const page = await context.newPage();

      const html = `<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    html, body {
      margin: 0;
      padding: 20px;
      background: #ffffff;
    }
    .mxgraph, .geDiagramContainer {
      background: #ffffff !important;
      border: none !important;
      box-shadow: none !important;
      overflow: visible !important;
    }
    .geDiagramContainer button,
    .mxgraph button,
    .geToolbarContainer {
      display: none !important;
    }
    svg {
      display: block;
      background: #ffffff;
    }
  </style>
</head>
<body>
  <div id="diagram" class="mxgraph"></div>
</body>
</html>`;

      await page.setContent(html, { waitUntil: 'load' });
      await page.evaluate((rawXml) => {
        document.getElementById('diagram').setAttribute(
          'data-mxgraph',
          JSON.stringify({
            highlight: '#000000',
            nav: false,
            resize: true,
            xml: rawXml,
          })
        );
      }, xml);

      await page.addScriptTag({ content: viewerCode });
      await page.waitForSelector('svg', { state: 'attached', timeout: 10000 });
      await page.waitForTimeout(200);

      const rect = await page.evaluate(() => {
        const svg = document.querySelector('svg');
        if (!svg) return null;
        const r = svg.getBoundingClientRect();
        return {
          x: Math.floor(r.left),
          y: Math.floor(r.top),
          width: Math.ceil(r.width),
          height: Math.ceil(r.height),
        };
      });

      if (!rect || rect.width === 0 || rect.height === 0) {
        console.error(`[FAIL] ${path.basename(drawioPath)}: Invalid SVG rect`);
        await page.close();
        continue;
      }

      const border = 20;
      const clipX = Math.max(0, rect.x - border);
      const clipY = Math.max(0, rect.y - border);
      const clipW = rect.width + border * 2;
      const clipH = rect.height + border * 2;

      const needW = Math.max(800, clipX + clipW + 20);
      const needH = Math.max(600, clipY + clipH + 20);
      await page.setViewportSize({ width: needW, height: needH });
      await page.waitForTimeout(100);

      await page.screenshot({
        path: pngPath,
        type: 'png',
        clip: { x: clipX, y: clipY, width: clipW, height: clipH },
      });
      console.log(`[OK] ${path.basename(pngPath)} (${clipW * 3}x${clipH * 3} px @3x)`);
      await page.close();
    }

    await context.close();
  } finally {
    await browser.close();
  }
}

const args = process.argv.slice(2);
const files =
  args.length > 0
    ? args.map((f) => path.resolve(f))
    : fs
        .readdirSync(DIAGRAMS_DIR)
        .filter((f) => f.endsWith('.drawio'))
        .sort()
        .map((f) => path.join(DIAGRAMS_DIR, f));

if (files.length === 0) {
  console.error('No .drawio files found.');
  process.exit(1);
}

exportFiles(files).catch((err) => {
  console.error(err);
  process.exit(1);
});
