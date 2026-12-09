import { chromium } from 'playwright-core';
import { mkdir, writeFile } from 'node:fs/promises';

const BASE = 'http://127.0.0.1:8000';
const OUT = 'storage/app/admin-ui-audit';
const EMAIL = process.env.ADMIN_AUDIT_EMAIL || 'admin@gmail.com';
const PASSWORD = process.env.ADMIN_AUDIT_PASSWORD;

if (!PASSWORD) {
  console.error('ADMIN_AUDIT_PASSWORD is required; export it in the shell, never commit it.');
  process.exit(2);
}

const pages = [
  ['sms', '/admin/sms/create'],
  ['fraud-checker', '/admin/courier/fraud-checker'],
  ['courier-dashboard', '/admin/courier/dashboard'],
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

  // Keep the audit on the local app: external font/tracker hosts must not hang it.
  await page.route('**/*', (route) => {
    const url = route.request().url();
    if (url.startsWith(BASE) || url.startsWith('data:') || url.startsWith('about:')) {
      return route.continue();
    }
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

  for (const [name, path] of pages) {
    const response = await page.goto(BASE + path, { waitUntil: 'domcontentloaded' });
    await page.waitForTimeout(1200);

    if (page.url().includes('/admin/login')) {
      throw new Error(`${name} landed on the login page`);
    }

    const metrics = await page.evaluate(() => {
      const doc = document.documentElement;
      const header = document.querySelector('.card-header');
      const buttons = [...document.querySelectorAll('.card-header .btn')].slice(0, 4);
      return {
        title: document.title,
        statusText: document.body.innerText.slice(0, 80).replace(/\s+/g, ' ').trim(),
        scrollWidth: doc.scrollWidth,
        innerWidth: window.innerWidth,
        overflow: Math.max(0, doc.scrollWidth - window.innerWidth),
        cardHeader: header ? header.getBoundingClientRect().toJSON() : null,
        headerButtons: buttons.map((b) => ({
          text: b.innerText.trim().slice(0, 30),
          box: b.getBoundingClientRect().toJSON(),
        })),
      };
    });

    const file = `${OUT}/${name}-${suffix}.png`;
    await page.screenshot({ path: file, fullPage: true });

    report.push({ page: name, viewport: suffix, path, http: response ? response.status() : null, file, ...metrics });
  }

  await context.close();
}

await writeFile(`${OUT}/report.json`, JSON.stringify(report, null, 2));
await browser.close();

for (const row of report) {
  console.log(`${row.page}-${row.viewport}: http=${row.http} overflow=${row.overflow}px title="${row.title}"`);
}
console.log('SCREENSHOTS_OK');
