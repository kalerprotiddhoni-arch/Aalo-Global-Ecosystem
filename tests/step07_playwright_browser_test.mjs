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
const SHOT_DIR = 'C:/Users/Dibos/.gemini/antigravity/scratch/global-platform/STEP_07_SCREENSHOTS';
fs.mkdirSync(SHOT_DIR, { recursive: true });

const t = JSON.parse(process.env.STEP07_TOKENS || '{}');
const assert = (cond, msg) => {
  if (!cond) throw new Error('ASSERTION FAILED: ' + msg);
  console.log('[PASS] ' + msg);
};

const browser = await chromium.launch({ headless: true });

try {
  // 1. Visitor /jobs across all 4 viewports
  for (const vp of VIEWPORTS) {
    const ctx = await browser.newContext({ viewport: { width: vp.width, height: vp.height } });
    const page = await ctx.newPage();
    const errs = [];
    const bad = [];
    page.on('console', (m) => { if (m.type() === 'error') errs.push(m.text()); });
    page.on('response', (r) => { if (r.status() >= 400) bad.push(`${r.status()} ${r.url()}`); });

    const r = await page.goto(`${BASE}/jobs`, { waitUntil: 'networkidle' });
    assert(r.status() === 200, `Visitor /jobs HTTP 200 at ${vp.name}`);
    assert(!(await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)), `0 overflow on /jobs at ${vp.name}`);
    assert(errs.length === 0 && bad.length === 0, `0 console/network errors at ${vp.name}`);
    await page.screenshot({ path: path.join(SHOT_DIR, `jobs_${vp.name}.png`) });
    await ctx.close();
  }

  // 2. Employer publishes job
  const eCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await eCtx.addCookies([{ name: 'gp_session', value: t.employer, domain: '127.0.0.1', path: '/' }]);
  const ePage = await eCtx.newPage();
  await ePage.goto(`${BASE}/jobs`, { waitUntil: 'networkidle' });
  await ePage.fill('input[name="title"]', 'Playwright Staff Engineer ' + Date.now());
  await ePage.fill('input[name="company_name"]', 'Alo Cloud');
  await ePage.fill('textarea[name="description"]', 'Scale global career services.');
  await ePage.click('button:has-text("Publish Job")');
  await ePage.waitForURL(/\/jobs\/[a-z0-9-]+/);
  const jobPath = new URL(ePage.url()).pathname;
  assert(jobPath.startsWith('/jobs/'), `Employer published job ${jobPath}`);
  await eCtx.close();

  // 3. Candidate saves, applies on mobile, and checks /applications
  const cCtx = await browser.newContext({ viewport: { width: 375, height: 812 } });
  await cCtx.addCookies([{ name: 'gp_session', value: t.candidate, domain: '127.0.0.1', path: '/' }]);
  const cPage = await cCtx.newPage();
  await cPage.goto(`${BASE}${jobPath}`, { waitUntil: 'networkidle' });
  await cPage.click('button:has-text("Save Job")');
  await cPage.waitForLoadState('networkidle');
  assert((await cPage.textContent('body')).includes('Saved'), 'Candidate saved job');

  await cPage.fill('textarea[name="cover_note"]', 'Experienced engineer ready to build.');
  await cPage.click('button:has-text("Submit Application")');
  await cPage.waitForLoadState('networkidle');
  assert((await cPage.textContent('body')).includes('Application submitted successfully'), 'Candidate submitted application');

  await cPage.goto(`${BASE}/applications`, { waitUntil: 'networkidle' });
  assert((await cPage.textContent('h1')).includes('My Job Applications'), 'Candidate viewed /applications');
  await cPage.screenshot({ path: path.join(SHOT_DIR, 'applications_375x812.png') });

  // 4. Candidate blocked from employer applicant dashboard (403)
  const unauth = await cPage.goto(`${BASE}${jobPath}/applicants`, { waitUntil: 'networkidle' });
  assert(unauth.status() === 403, 'Candidate blocked from employer applicants dashboard (403)');
  await cCtx.close();

  // 5. Employer shortlists applicant
  const eCtx2 = await browser.newContext({ viewport: { width: 1280, height: 800 } });
  await eCtx2.addCookies([{ name: 'gp_session', value: t.employer, domain: '127.0.0.1', path: '/' }]);
  const ePage2 = await eCtx2.newPage();
  await ePage2.goto(`${BASE}${jobPath}/applicants`, { waitUntil: 'networkidle' });
  await ePage2.selectOption('select[name="status"]', 'shortlisted');
  await ePage2.click('button:has-text("Update")');
  await ePage2.waitForLoadState('networkidle');
  assert((await ePage2.textContent('body')).includes('Application status updated'), 'Employer shortlisted applicant');
  await ePage2.screenshot({ path: path.join(SHOT_DIR, 'applicants_1280x800.png') });
  await eCtx2.close();

  console.log('STEP07_PLAYWRIGHT_SUMMARY: ALL_PASS');
} finally {
  await browser.close();
}
