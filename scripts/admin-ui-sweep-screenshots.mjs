import { chromium } from 'playwright-core';
import { mkdir, writeFile } from 'node:fs/promises';

const BASE = 'http://127.0.0.1:8000';
const OUT = 'storage/app/admin-ui-audit/sweep';
const EMAIL = process.env.ADMIN_AUDIT_EMAIL || 'admin@gmail.com';
const PASSWORD = process.env.ADMIN_AUDIT_PASSWORD;

if (!PASSWORD) {
  console.error('ADMIN_AUDIT_PASSWORD is required; export it in the shell, never commit it.');
  process.exit(2);
}

const pages = [
  ['social-events', '/admin/social-events'],
  ['sms-create', '/admin/sms/create'],
  ['shipping-verification', '/admin/shipping/verification'],
  ['reports-settings', '/admin/reports/settings'],
  ['reports-coupons', '/admin/reports/coupons'],
  ['permissions-create', '/admin/permissions/create'],
  ['website-setup-seo', '/admin/website-setup/seo'],
  ['homepage-settings', '/admin/homepage/settings'],
  ['childcategories-manage', '/admin/childcategories/manage'],
  ['website-setup-footer', '/admin/website-setup/footer'],
];

const viewports = [
  ['desktop', { width: 1440, height: 900 }, false],
  ['mobile', { width: 390, height: 844 }, true],
];

await mkdir(OUT, { recursive: true });

const browser = await chromium.launch({
  executablePath: chromium.executablePath(),
  headless: true,
});

const report = [];

for (const [suffix, viewport, isMobile] of viewports) {
  const context = await browser.newContext({
    viewport,
    deviceScaleFactor: 1,
    isMobile,
    hasTouch: isMobile,
  });
  const page = await context.newPage();

  // The audit runs against the local app only. Any external request is
  // recorded rather than silently allowed, so the report can prove the admin
  // layout pulls no third-party CSS/JS.
  const external = new Set();
  await page.route('**/*', (route) => {
    const url = route.request().url();
    if (url.startsWith(BASE) || url.startsWith('data:') || url.startsWith('about:')) {
      return route.continue();
    }
    external.add(new URL(url).host);
    return route.abort();
  });

  await page.goto(BASE + '/admin/login', { waitUntil: 'domcontentloaded' });

  const login = await page.evaluate(async ({ email, password }) => {
    const html = await (await fetch('/admin/login', { credentials: 'same-origin' })).text();
    const match = html.match(/name="_token"\s+value="([^"]+)"/) || html.match(/value="([^"]+)"\s+name="_token"/);
    if (!match) return { ok: false, reason: 'no csrf token' };
    const body = new URLSearchParams({ _token: match[1], email, password, remember: '1' });
    await fetch('/admin/login', {
      method: 'POST',
      credentials: 'same-origin',
      redirect: 'manual',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body,
    });
    return { ok: true };
  }, { email: EMAIL, password: PASSWORD });

  if (!login.ok) throw new Error('login failed: ' + login.reason);

  // The login screen is a standalone template with its own assets; the audit
  // starts counting only once we leave it, so the numbers describe the nine
  // admin pages under backEnd.layouts.app.
  external.clear();

  for (const [name, path] of pages) {
    external.clear();
    const response = await page.goto(BASE + path, { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1500);

    // The Laravel debug toolbar is a dev-only overlay. It is not part of the
    // admin UI under audit, so it is hidden before measuring and capturing.
    await page.addStyleTag({
      content: '#phpdebugbar, .phpdebugbar, .phpdebugbar-openhandler { display: none !important; }',
    });

    if (page.url().includes('/admin/login')) {
      throw new Error(`${name} landed on the login page`);
    }

    const metrics = await page.evaluate(() => {
      const doc = document.documentElement;
      const header = document.querySelector('[data-admin-header]');
      const length = document.querySelector('.dt-length');
      const paging = document.querySelector('.dt-paging');
      const rect = (el) => (el ? el.getBoundingClientRect().toJSON() : null);
      return {
        title: document.title,
        statusText: document.body.innerText.slice(0, 90).replace(/\s+/g, ' ').trim(),
        scrollWidth: doc.scrollWidth,
        innerWidth: window.innerWidth,
        overflow: Math.max(0, doc.scrollWidth - window.innerWidth),
        header: rect(header),
        length: rect(length),
        paging: rect(paging),
        entriesText: document.body.innerText.includes('entries per page'),
      };
    });

    const file = `${OUT}/${name}-${suffix}.png`;
    await page.screenshot({ path: file, fullPage: true });

    report.push({
      page: name,
      viewport: suffix,
      path,
      http: response ? response.status() : null,
      file,
      externalHosts: [...external],
      ...metrics,
    });
  }

  await context.close();
}

await writeFile(`${OUT}/report.json`, JSON.stringify(report, null, 2));
await browser.close();

for (const row of report) {
  console.log(
    `${row.page}-${row.viewport}: http=${row.http} overflow=${row.overflow}px header=${row.header ? 'yes' : 'no'} length=${row.length ? Math.round(row.length.x) : 'n/a'} pagingRight=${row.paging ? Math.round(row.paging.right) : 'n/a'} entries=${row.entriesText} external=${row.externalHosts.join(',') || 'none'}`
  );
}
console.log('SWEEP_SCREENSHOTS_OK');
