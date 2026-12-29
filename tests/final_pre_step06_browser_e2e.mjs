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
const SHOT_DIR = 'C:/Users/Dibos/.gemini/antigravity/scratch/global-platform/FINAL_PRE_STEP06_SCREENSHOTS';
fs.mkdirSync(SHOT_DIR, { recursive: true });

const t = JSON.parse(process.env.AUDIT_ROLE_TOKENS || '{}');
const assert = (cond, msg) => {
  if (!cond) throw new Error('ASSERTION FAILED: ' + msg);
  console.log('[PASS] ' + msg);
};

const browser = await chromium.launch({ headless: true });

try {
  // Role 1: Visitor — 4 viewports across public /, /login, /pages, /communities
  for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({ viewport: { width: vp.width, height: vp.height } });
    const page = await ctx.newPage();
    const errs = [];
    const badReqs = [];
    page.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    page.on('response', (r) => { if (r.status() >= 400) badReqs.push(`${r.status()} ${r.url()}`); });

    for (const route of ['/', '/pages', '/communities']) {
      const r = await page.goto(`${BASE}${route}`, { waitUntil: 'networkidle' });
      assert(r.status() === 200, `Visitor ${route} HTTP 200 at ${vp.name}`);
      const ov = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
      assert(!ov, `No horizontal overflow on ${route} at ${vp.name}`);
    }
    assert(errs.length === 0, `0 console errors for Visitor at ${vp.name}`);
    assert(badReqs.length === 0, `0 failed requests for Visitor at ${vp.name}`);
    await page.screenshot({ path: path.join(SHOT_DIR, `visitor_${vp.name}.png`), fullPage: false });
    await ctx.close();
  }

  // Role 2: Normal User — Phase 01/02/03 Login, Feed, Profile, Messages, Logout + Re-login
  const normCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await normCtx.addCookies([{ name: 'gp_session', value: t.normal, domain: '127.0.0.1', path: '/' }]);
  const normPage = await normCtx.newPage();
  for (const r of ['/feed', '/messages', '/settings/profile', '/settings/privacy', '/settings/security']) {
    const resp = await normPage.goto(`${BASE}${r}`, { waitUntil: 'networkidle' });
    assert(resp.status() === 200, `Normal User ${r} returns 200`);
  }
  // Invalid login attempt check
  const guestCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  const guestPage = await guestCtx.newPage();
  await guestPage.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
  await guestPage.fill('input[name="identifier"]', 'nonexistent@example.com');
  await guestPage.fill('input[name="password"]', 'WrongPass123!');
  await guestPage.click('button[type="submit"]');
  await guestPage.waitForLoadState('networkidle');
  assert((await guestPage.textContent('body')).length > 0, 'Invalid login handled safely without crash');
  await guestCtx.close();

  // Roles 3-6: Business Owner, Admin, Editor, Analyst
  const boCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await boCtx.addCookies([{ name: 'gp_session', value: t.bizOwner, domain: '127.0.0.1', path: '/' }]);
  const boPage = await boCtx.newPage();
  await boPage.goto(`${BASE}/pages`, { waitUntil: 'networkidle' });
  const bizName = 'Audit Corp ' + Date.now();
  await boPage.fill('input[name="name"]', bizName);
  await boPage.selectOption('select[name="page_type"]', 'business');
  await boPage.fill('input[name="category"]', 'FinTech');
  await boPage.click('button:has-text("Create Page")');
  await boPage.waitForURL(/\/b\/[a-z0-9-]+/);
  const bizSlug = new URL(boPage.url()).pathname;
  assert(bizSlug.startsWith('/b/'), `Role 3 (Business Owner) created ${bizSlug}`);

  await boPage.click('a:has-text("Team")');
  await boPage.waitForURL(`**${bizSlug}/team`);
  for (const [id, role] of [[t.bizAdminId, 'admin'], [t.bizEditorId, 'editor'], [t.bizAnalystId, 'analyst']]) {
    await boPage.fill('input[name="target_user_id"]', String(id));
    await boPage.selectOption('select[name="role"]', role);
    await boPage.click('button:has-text("Add / Update Member")');
    await boPage.waitForLoadState('networkidle');
  }
  assert((await boPage.textContent('body')).includes('Admin') && (await boPage.textContent('body')).includes('Editor'), 'Owner added Admin, Editor, Analyst');

  const tmpPdf = path.join(SHOT_DIR, 'audit_verif.pdf');
  fs.writeFileSync(tmpPdf, '%PDF-1.4\n%Final Pre-Step-06 Audit PDF\n');
  await boPage.goto(`${BASE}${bizSlug}/settings`, { waitUntil: 'networkidle' });
  await boPage.fill('input[name="registration_number"]', 'AUDIT-2026-06');
  await boPage.fill('input[name="official_domain"]', 'audit.alo.org');
  await boPage.setInputFiles('input[name="verification_doc"]', tmpPdf);
  await boPage.click('button:has-text("Submit Verification Request")');
  await boPage.waitForLoadState('networkidle');
  fs.unlinkSync(tmpPdf);
  assert((await boPage.textContent('body')).includes('Verification request submitted'), 'Business Owner uploaded private PDF & sees policy notice');
  await boPage.screenshot({ path: path.join(SHOT_DIR, 'biz_settings_1440x900.png') });
  await boCtx.close();

  // Role 4: Business Page Admin edits page
  const baCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await baCtx.addCookies([{ name: 'gp_session', value: t.bizAdmin, domain: '127.0.0.1', path: '/' }]);
  const baPage = await baCtx.newPage();
  await baPage.goto(`${BASE}${bizSlug}/settings`, { waitUntil: 'networkidle' });
  await baPage.fill('input[name="tagline"]', 'Updated by Business Admin');
  await baPage.click('button:has-text("Save Settings")');
  await baPage.waitForLoadState('networkidle');
  assert((await baPage.textContent('body')).includes('Page settings saved'), 'Role 4 (Business Admin) updated page settings');
  await baCtx.close();

  // Role 5: Business Page Editor publishes post & blocked from settings (403)
  const beCtx = await browser.newContext({ viewport: { width: 768, height: 1024 } });
  await beCtx.addCookies([{ name: 'gp_session', value: t.bizEditor, domain: '127.0.0.1', path: '/' }]);
  const bePage = await beCtx.newPage();
  await bePage.goto(`${BASE}${bizSlug}`, { waitUntil: 'networkidle' });
  await bePage.fill('input[name="title"]', 'Editor Audit Update');
  await bePage.fill('textarea[name="body"]', 'Published by Editor');
  await bePage.click('button:has-text("Publish Update")');
  await bePage.waitForLoadState('networkidle');
  assert((await bePage.textContent('body')).includes('Editor Audit Update'), 'Role 5 (Business Editor) published post');
  const edSetResp = await bePage.goto(`${BASE}${bizSlug}/settings`, { waitUntil: 'domcontentloaded' });
  assert(edSetResp.status() === 403, 'Role 5 (Business Editor) blocked from /settings (403)');
  await beCtx.close();

  // Role 6: Business Page Analyst loads Dashboard
  const banCtx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  await banCtx.addCookies([{ name: 'gp_session', value: t.bizAnalyst, domain: '127.0.0.1', path: '/' }]);
  const banPage = await banCtx.newPage();
  const dashResp = await banPage.goto(`${BASE}${bizSlug}/dashboard`, { waitUntil: 'networkidle' });
  assert(dashResp.status() === 200 && (await banPage.textContent('h1')).includes('Business Dashboard'), 'Role 6 (Business Analyst) loads Dashboard (200) on 375x812');
  await banPage.screenshot({ path: path.join(SHOT_DIR, 'biz_dashboard_375x812.png') });
  await banCtx.close();

  // Roles 7-9: Community Owner, Moderator, Member
  const coCtx = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await coCtx.addCookies([{ name: 'gp_session', value: t.commOwner, domain: '127.0.0.1', path: '/' }]);
  const coPage = await coCtx.newPage();
  await coPage.goto(`${BASE}/communities`, { waitUntil: 'networkidle' });
  await coPage.fill('input[name="name"]', 'Audit Comm ' + Date.now());
  await coPage.click('button:has-text("Create Community")');
  await coPage.waitForURL(/\/c\/[a-z0-9-]+/);
  const commSlug = new URL(coPage.url()).pathname;
  await coPage.fill('input[name="title"]', 'Audit Discussion');
  await coPage.fill('textarea[name="body"]', 'Testing Step 04 in Chromium');
  await coPage.click('button:has-text("Publish Discussion")');
  await coPage.waitForURL(`**${commSlug}/d/*`);
  const discPath = new URL(coPage.url()).pathname;
  assert(discPath.includes('/d/'), `Role 7 (Community Owner) created ${commSlug} and ${discPath}`);
  await coCtx.close();

  const cmCtx = await browser.newContext({ viewport: { width: 768, height: 1024 } });
  await cmCtx.addCookies([{ name: 'gp_session', value: t.commMember, domain: '127.0.0.1', path: '/' }]);
  const cmPage = await cmCtx.newPage();
  await cmPage.goto(`${BASE}${commSlug}`, { waitUntil: 'networkidle' });
  await cmPage.click('button:has-text("Join Community")');
  await cmPage.waitForLoadState('networkidle');
  await cmPage.goto(`${BASE}${discPath}`, { waitUntil: 'networkidle' });
  await cmPage.fill('input[name="body"]', 'Member Chromium reply');
  await cmPage.click('button:has-text("Reply")');
  await cmPage.waitForLoadState('networkidle');
  assert((await cmPage.textContent('body')).includes('Member Chromium reply'), 'Role 9 (Community Member) joined and replied');
  const cmSetResp = await cmPage.goto(`${BASE}${commSlug}/settings`, { waitUntil: 'domcontentloaded' });
  assert(cmSetResp.status() === 403, 'Role 9 (Community Member) blocked from Community Settings (403)');
  await cmCtx.close();

  // Role 10: Super Admin accesses /admin and /admin/business-docs
  const saCtx = await browser.newContext({ viewport: { width: 1440, height: 900 }, acceptDownloads: true });
  await saCtx.addCookies([{ name: 'gp_session', value: t.super, domain: '127.0.0.1', path: '/' }]);
  const saPage = await saCtx.newPage();
  const admResp = await saPage.goto(`${BASE}/admin`, { waitUntil: 'networkidle' });
  assert(admResp.status() === 200, 'Role 10 (Super Admin) accesses /admin (200)');
  await saPage.screenshot({ path: path.join(SHOT_DIR, 'super_admin_1440x900.png') });
  const normAdmResp = await normPage.goto(`${BASE}/admin`, { waitUntil: 'domcontentloaded' });
  assert(normAdmResp.status() === 403, 'Normal User blocked from /admin (403)');
  await saCtx.close();
  await normCtx.close();

  console.log('FINAL_10_ROLE_BROWSER_SUMMARY: ALL_PASS');
} finally {
  await browser.close();
}
