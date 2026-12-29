import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE = 'http://127.0.0.1:8001';
const VIEWPORTS = [
  { name: '1440x900', width: 1440, height: 900 },
  { name: '1280x800', width: 1280, height: 800 },
  { name: '768x1024', width: 768, height: 1024 },
  { name: '375x812', width: 375, height: 812 },
];
const SHOT_DIR = 'C:/Users/Dibos/.gemini/antigravity/scratch/global-platform/STEP_06_SCREENSHOTS';
fs.mkdirSync(SHOT_DIR, { recursive: true });

const t = JSON.parse(process.env.STEP06_TOKENS || '{}');
const assert = (cond, msg) => {
  if (!cond) throw new Error('ASSERTION FAILED: ' + msg);
  console.log('[PASS] ' + msg);
};

const browser = await chromium.launch({ headless: true });

try {
  // 1. Visitor checks /marketplace across all 4 viewports
  for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({ viewport: { width: vp.width, height: vp.height } });
    const page = await ctx.newPage();
    const errs = [];
    const bad = [];
    page.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    page.on('response', (r) => { if (r.status() >= 400) bad.push(`${r.status()} ${r.url()}`); });

    const r = await page.goto(`${BASE}/marketplace`, { waitUntil: 'networkidle' });
    assert(r.status() === 200, `Visitor /marketplace HTTP 200 at ${vp.name}`);
    assert(!(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)), `0 overflow on /marketplace at ${vp.name}`);
    assert(errs.length === 0 && bad.length === 0, `0 console/network errors at ${vp.name}`);
    await page.screenshot({ path: path.join(SHOT_DIR, `marketplace_${vp.name}.png`) });
    await ctx.close();
  }

  // 2. Seller creates store, publishes product, views Seller Dashboard
  const sCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await sCtx.addCookies([{ name: 'gp_session', value: t.seller, domain: '127.0.0.1', path: '/' }]);
  const sPage = await sCtx.newPage();
  await sPage.goto(`${BASE}/marketplace`, { waitUntil: 'networkidle' });
  await sPage.fill('input[name="name"]', 'Alo PW Store ' + Date.now());
  await sPage.selectOption('select[name="currency"]', 'USD');
  await sPage.click('button:has-text("Create Seller Store")');
  await sPage.waitForURL(/\/m\/[a-z0-9-]+/);
  const storePath = new URL(sPage.url()).pathname;
  assert(storePath.startsWith('/m/'), `Seller created store ${storePath}`);

  await sPage.fill('input[name="title"]', 'Alo Pro Headset');
  await sPage.fill('input[name="price"]', '79.99');
  await sPage.fill('input[name="stock_qty"]', '8');
  await sPage.click('button:has-text("Publish Product")');
  await sPage.waitForURL(`**${storePath}/p/*`);
  const prodPath = new URL(sPage.url()).pathname;
  assert(prodPath.includes('/p/'), `Seller published product ${prodPath}`);

  await sPage.goto(`${BASE}${storePath}/dashboard`, { waitUntil: 'networkidle' });
  assert((await sPage.textContent('h1')).includes('Seller Dashboard'), 'Seller opened Seller Dashboard');
  await sPage.screenshot({ path: path.join(SHOT_DIR, 'seller_dashboard_1440x900.png') });
  await sCtx.close();

  // 3. Buyer places order on mobile 375x812, views /orders, submits review, blocked from Seller Dashboard (403)
  const bCtx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  await bCtx.addCookies([{ name: 'gp_session', value: t.buyer, domain: '127.0.0.1', path: '/' }]);
  const bPage = await bCtx.newPage();
  await bPage.goto(`${BASE}${prodPath}`, { waitUntil: 'networkidle' });
  await bPage.fill('input[name="quantity"]', '2');
  await bPage.fill('input[name="shipping_name"]', 'Playwright Buyer');
  await bPage.fill('textarea[name="shipping_address"]', 'Dhaka, Bangladesh');
  await bPage.click('button:has-text("Buy Now")');
  await bPage.waitForURL(/\/orders/);
  assert((await bPage.textContent('body')).includes('Alo PW Store'), 'Buyer placed order and sees it in /orders');
  await bPage.screenshot({ path: path.join(SHOT_DIR, 'buyer_orders_375x812.png') });

  await bPage.goto(`${BASE}${prodPath}`, { waitUntil: 'networkidle' });
  await bPage.fill('input[name="comment"]', 'Great Chromium purchase!');
  await bPage.click('button:has-text("Submit Review")');
  await bPage.waitForLoadState('networkidle');
  assert((await bPage.textContent('body')).includes('Great Chromium purchase!'), 'Verified buyer submitted review');

  const unauthDash = await bPage.goto(`${BASE}${storePath}/dashboard`, { waitUntil: 'domcontentloaded' });
  assert(unauthDash.status() === 403, 'Buyer blocked from Seller Dashboard (403)');
  await bCtx.close();

  console.log('STEP06_PLAYWRIGHT_SUMMARY: ALL_PASS');
} finally {
  await browser.close();
}
