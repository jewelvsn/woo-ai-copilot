// Renders .wordpress-org/*.svg to PNGs at the sizes WordPress.org expects.
// Run: node .wordpress-org/render-assets.mjs
import { readFileSync, writeFileSync } from 'fs';
import { join, dirname } from 'path';
import { createRequire } from 'module';

const require = createRequire('F:/AI Vive Coding/zaz-woo-asc/package.json');
const { chromium } = require('playwright');

const root = 'F:/AI Vive Coding/zaz-woo-asc/.wordpress-org';

const targets = [
  { src: 'icon.svg', out: 'icon-256x256.png', width: 256, height: 256 },
  { src: 'icon.svg', out: 'icon-128x128.png', width: 128, height: 128 },
  { src: 'banner.svg', out: 'banner-1544x500.png', width: 1544, height: 500 },
  { src: 'banner.svg', out: 'banner-772x250.png', width: 772, height: 250 },
  { src: 'screenshot-1.svg', out: 'screenshot-1.png', width: 1280, height: 800 },
];

(async () => {
  const browser = await chromium.launch({
    executablePath: 'C:\\Users\\Zayaan\\AppData\\Local\\ms-playwright\\chromium-1259\\chrome-win64\\chrome.exe',
    args: ['--no-sandbox'],
  });
  const context = await browser.newContext({ deviceScaleFactor: 2 });

  for (const t of targets) {
    const svg = readFileSync(join(root, t.src), 'utf8');
    const page = await context.newPage();
    await page.setViewportSize({ width: t.width, height: t.height });
    await page.setContent(
      `<!DOCTYPE html><html><head><style>html,body{margin:0;padding:0;background:transparent;overflow:hidden;width:${t.width}px;height:${t.height}px;}</style></head><body>${svg}</body></html>`,
      { waitUntil: 'load' }
    );
    // Wait a tick for rendering
    await page.waitForTimeout(100);
    const buf = await page.screenshot({ type: 'png', fullPage: false });
    writeFileSync(join(root, t.out), buf);
    console.log(`✓ ${t.out} (${buf.length} bytes)`);
    await page.close();
  }

  await browser.close();
  console.log('Done.');
})();
