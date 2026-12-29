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
const SHOT_DIR = 'C:/Users/Dibos/.gemini/antigravity/scratch/global-platform/STEP_05_SCREENSHOTS';
fs.mkdirSync(SHOT_DIR, { recursive: true });

const tokens = JSON.parse(process.env.STEP05_ROLE_TOKENS || '{}');
const assert = (cond, msg) => {
  if (!cond) throw new Error('ASSERTION FAILED: ' + msg);
  console.log('[PASS] ' + msg);
};

const browser = await chromium.launch({ headless: true });

try {
  // 1. Visitor views /pages across all 4 viewports
  for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({ viewport: { width: vp.width, height: vp.height } });
    const page = await ctx.newPage();
    const consoleErrors = [];
    const failedReqs = [];
    page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
    page.on('response', (r) => { if (r.status() >= 400) failedReqs.push(`${r.status()} ${r.url()}`); });

    const resp = await page.goto(`${BASE}/pages`, { waitUntil: 'networkidle' });
    assert(resp.status() === 200, `Visitor /pages HTTP 200 at ${vp.name}`);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    assert(!overflow, `No horizontal overflow on /pages at ${vp.name}`);
    assert(consoleErrors.length === 0, `0 console errors on /pages at ${vp.name}`);
    assert(failedReqs.length === 0, `0 failed requests on /pages at ${vp.name}`);
    await page.screenshot({ path: path.join(SHOT_DIR, `pages_${vp.name}.png`), fullPage: false });
    await ctx.close();
  }

  // 2. Business Owner creates a page in real Chromium, reloads, and verifies persistence
  const ownerCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ownerCtx.addCookies([{ name: 'gp_session', value: tokens.owner, domain: '127.0.0.1', path: '/' }]);
  const ownerPage = await ownerCtx.newPage();
  const ownerErrors = [];
  ownerPage.on('console', (m) => { if (m.type() === 'error') ownerErrors.push(m.text()); });

  await ownerPage.goto(`${BASE}/pages`, { waitUntil: 'networkidle' });
  const pageTitle = 'Playwright Cloud ' + Date.now();
  await ownerPage.fill('input[name="name"]', pageTitle);
  await ownerPage.selectOption('select[name="page_type"]', 'business');
  await ownerPage.fill('input[name="category"]', 'Technology');
  await ownerPage.fill('input[name="tagline"]', 'Verified in Real Chromium');
  await ownerPage.click('button:has-text("Create Page")');
  await ownerPage.waitForURL(/\/b\/[a-z0-9-]+/);
  const createdUrl = ownerPage.url();
  const createdSlug = new URL(createdUrl).pathname;
  assert(createdSlug.startsWith('/b/'), `Business Owner created page in Chromium -> ${createdSlug}`);

  await ownerPage.reload({ waitUntil: 'networkidle' });
  assert((await ownerPage.textContent('h1')).includes(pageTitle), 'Page persists after browser refresh');

  // Owner assigns Editor & Analyst via /team UI
  await ownerPage.click('a:has-text("Team")');
  await ownerPage.waitForURL(`**${createdSlug}/team`);
  await ownerPage.fill('input[name="target_user_id"]', String(tokens.editorId));
  await ownerPage.selectOption('select[name="role"]', 'editor');
  await ownerPage.click('button:has-text("Add / Update Member")');
  await ownerPage.waitForLoadState('networkidle');
  await ownerPage.fill('input[name="target_user_id"]', String(tokens.analystId));
  await ownerPage.selectOption('select[name="role"]', 'analyst');
  await ownerPage.click('button:has-text("Add / Update Member")');
  await ownerPage.waitForLoadState('networkidle');
  assert((await ownerPage.textContent('body')).includes('Editor') && (await ownerPage.textContent('body')).includes('Analyst'), 'Owner added Editor and Analyst in /team UI');

  // Owner uploads private verification PDF in /settings UI
  const tmpPdf = path.join(SHOT_DIR, 'temp_test_doc.pdf');
  fs.writeFileSync(tmpPdf, '%PDF-1.4\n%Chromium Playwright Private Doc\n');
  await ownerPage.goto(`${BASE}${createdSlug}/settings`, { waitUntil: 'networkidle' });
  await ownerPage.fill('input[name="registration_number"]', 'PW-REG-100');
  await ownerPage.fill('input[name="official_domain"]', 'pw.alo.org');
  await ownerPage.setInputFiles('input[name="verification_doc"]', tmpPdf);
  await ownerPage.click('button:has-text("Submit Verification Request")');
  await ownerPage.waitForLoadState('networkidle');
  fs.unlinkSync(tmpPdf);
  assert((await ownerPage.textContent('body')).includes('Verification request submitted'), 'Owner uploaded private verification PDF in Chromium');
  await ownerPage.screenshot({ path: path.join(SHOT_DIR, `settings_1440x900.png`), fullPage: false });
  assert(ownerErrors.length === 0, '0 console errors during Owner workflow');
  await ownerCtx.close();

  // 3. Page Editor publishes & edits post in Chromium
  const edCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await edCtx.addCookies([{ name: 'gp_session', value: tokens.editor, domain: '127.0.0.1', path: '/' }]);
  const edPage = await edCtx.newPage();
  await edPage.goto(`${BASE}${createdSlug}`, { waitUntil: 'networkidle' });
  await edPage.fill('input[name="title"]', 'Chromium Official Post');
  await edPage.fill('textarea[name="body"]', 'Published by Editor in Playwright');
  await edPage.click('button:has-text("Publish Update")');
  await edPage.waitForLoadState('networkidle');
  assert((await edPage.textContent('body')).includes('Chromium Official Post'), 'Page Editor published post in Chromium');
  await edPage.screenshot({ path: path.join(SHOT_DIR, `page_1280x800.png`), fullPage: false });
  await edCtx.close();

  // 4. Page Analyst loads Dashboard in Chromium at 768x1024
  const anCtx = await browser.newContext({ viewport: { width: 768, height: 1024 } });
  await anCtx.addCookies([{ name: 'gp_session', value: tokens.analyst, domain: '127.0.0.1', path: '/' }]);
  const anPage = await anCtx.newPage();
  const dashResp = await anPage.goto(`${BASE}${createdSlug}/dashboard`, { waitUntil: 'networkidle' });
  assert(dashResp.status() === 200 && (await anPage.textContent('h1')).includes('Business Dashboard'), 'Analyst loads Dashboard (200) at 768x1024');
  assert(!(await anPage.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)), '0 overflow on Dashboard at 768x1024');
  await anPage.screenshot({ path: path.join(SHOT_DIR, `dashboard_768x1024.png`), fullPage: false });
  await anCtx.close();

  // 5. Normal User follows page at 375x812 mobile and is blocked (403) from /settings
  const normCtx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  await normCtx.addCookies([{ name: 'gp_session', value: tokens.normal, domain: '127.0.0.1', path: '/' }]);
  const normPage = await normCtx.newPage();
  await normPage.goto(`${BASE}${createdSlug}`, { waitUntil: 'networkidle' });
  await normPage.click('button:has-text("Follow")');
  await normPage.waitForLoadState('networkidle');
  assert((await normPage.textContent('body')).includes('Following'), 'Normal User followed page at 375x812 mobile');
  assert(!(await normPage.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)), '0 overflow on Business Page at 375x812 mobile');
  await normPage.screenshot({ path: path.join(SHOT_DIR, `mobile_375x812.png`), fullPage: false });
  const unauthSet = await normPage.goto(`${BASE}${createdSlug}/settings`, { waitUntil: 'networkidle' });
  assert(unauthSet.status() === 403, 'Normal User blocked from /settings (403) in Chromium');
  await normCtx.close();

  // 6. Super Admin accesses private verification doc in Chromium; Normal User gets 403
  const normDocCtx = await browser.newContext();
  await normDocCtx.addCookies([{ name: 'gp_session', value: tokens.normal, domain: '127.0.0.1', path: '/' }]);
  const normDocPage = await normDocCtx.newPage();
  const normDocResp = await normDocPage.goto(`${BASE}/admin/business-docs/${tokens.latestVerifId}`, { waitUntil: 'domcontentloaded' });
  assert(normDocResp.status() === 403, 'Normal User blocked from private doc in Chromium (403)');
  await normDocCtx.close();

  const superCtx = await browser.newContext({ acceptDownloads: true });
  await superCtx.addCookies([{ name: 'gp_session', value: tokens.super, domain: '127.0.0.1', path: '/' }]);
  const superPage = await superCtx.newPage();
  const superDocResp = await superCtx.request.get(`${BASE}/admin/business-docs/${tokens.latestVerifId}`);
  const superDocBody = await superDocResp.text();
  assert(superDocResp.status() === 200 && superDocBody.includes('%PDF-1.4'), 'Super Admin downloads decrypted private doc in Chromium (200)');

  // 7. Phase 01-04 compatibility routes through Laravel 13 entry point
  for (const r of ['/feed', '/communities', '/messages', '/settings/profile']) {
    const resp = await superPage.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
    assert(resp.status() === 200, `Phase 01-04 route ${r} returns 200 through Laravel 13`);
  }
  await superCtx.close();

  console.log('PLAYWRIGHT_SUMMARY: ALL_PASS');
} finally {
  await browser.close();
}
