/**
 * audit-admin-header-placement.mjs
 *
 * Opens the admin panel in a real Chromium browser, logs in, and records where
 * the page header, the search box and the header buttons actually sit on the
 * two pages the user named:
 *
 *   /admin/page/create        (the form screen)
 *   /admin/categories/manage  (the list screen)
 *
 * Run at desktop (1440x900) and mobile (390x844). Exits 0 only when every
 * page answers 200, has no horizontal page overflow, and renders one canonical
 * header. The measured geometry (x/y/width/height) is printed as JSON so the
 * placement can be compared between pages instead of guessed.
 *
 *   node scripts/audit-admin-header-placement.mjs
 */
import { chromium } from 'playwright-core';

const BASE = process.env.ADMIN_AUDIT_BASE || 'http://127.0.0.1:8000';
const EMAIL = process.env.ADMIN_AUDIT_EMAIL || 'admin@gmail.com';
const PASSWORD = process.env.ADMIN_AUDIT_PASSWORD;

if (!PASSWORD) {
  console.error('ADMIN_AUDIT_PASSWORD is required; export it in the shell, never commit it.');
  process.exit(2);
}

const PAGES = [
  ['page-create', '/admin/page/create'],
  ['categories-manage', '/admin/categories/manage'],
  ['brands-manage', '/admin/brands/manage'],
  ['products-manage', '/admin/products/manage'],
];

const VIEWPORTS = [
  ['desktop', { width: 1440, height: 900 }, false],
  ['mobile', { width: 390, height: 844 }, true],
];

const problems = [];
const desktopInputWidths = [];
const browser = await chromium.launch({
  executablePath: chromium.executablePath(),
  headless: true,
});

for (const [label, viewport, isMobile] of VIEWPORTS) {
  const context = await browser.newContext({
    viewport,
    deviceScaleFactor: 1,
    isMobile,
    hasTouch: isMobile,
  });
  const page = await context.newPage();
  page.setDefaultTimeout(30000);

  // Keep the audit on the local app; external font/tracker hosts must not hang it.
  await page.route('**/*', (route) => {
    const url = route.request().url();
    if (!url.startsWith(BASE)) return route.abort();
    return route.continue();
  });

  await page.goto(`${BASE}/admin/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('input[name=email]', EMAIL);
  await page.fill('input[name=password]', PASSWORD);
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => {}),
    page.click('button[type=submit]'),
  ]);

  if (new URL(page.url()).pathname === '/admin/login') {
    problems.push(`LOGIN_FAILED ${label}`);
    await context.close();
    continue;
  }

  const searchWidths = [];

  for (const [name, path] of PAGES) {
    const response = await page.goto(`${BASE}${path}`, { waitUntil: 'domcontentloaded' });
    const status = response ? response.status() : 0;
    if (status !== 200) {
      problems.push(`HTTP_${status} ${label} ${path}`);
    }

    const data = await page.evaluate(() => {
      const box = (el) => {
        const r = el.getBoundingClientRect();
        return {
          x: Math.round(r.x),
          y: Math.round(r.y),
          w: Math.round(r.width),
          h: Math.round(r.height),
        };
      };

      const headers = [
        ...document.querySelectorAll('.card-header[data-admin-header], .card-header.header-elements'),
      ];

      const header = headers.map((el) => ({
        box: box(el),
        order: [...el.children].map((child) => ({
          tag: child.tagName.toLowerCase(),
          cls: String(child.className || ''),
          text: (child.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 60),
          box: box(child),
        })),
      }));

      const searches = [
        ...document.querySelectorAll(
          'input[type=search], input[name=keyword], input[name=q], input[name=search], .admin-search-form input'
        ),
      ].map((input) => {
        const form = input.closest('.admin-search-form');
        const parentEl = form ? form.parentElement : null;
        let parentInner = null;
        if (parentEl) {
          const ps = getComputedStyle(parentEl);
          parentInner = Math.round(
            parentEl.clientWidth - parseFloat(ps.paddingLeft || '0') - parseFloat(ps.paddingRight || '0')
          );
        }
        return {
          name: input.name || '',
          box: box(input),
          formBox: form ? box(form) : null,
          parentInner,
          formClass: input.closest('form') ? String(input.closest('form').className || '') : '',
        };
      });

      const buttons = [
        ...document.querySelectorAll(
          '.card-header[data-admin-header] a, .card-header[data-admin-header] button, ' +
          '.card-header.header-elements a, .card-header.header-elements button'
        ),
      ].map((el) => ({
        text: (el.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 40),
        box: box(el),
      }));

      return {
        title: document.title,
        headerCount: headers.length,
        header,
        searches,
        buttons,
        docScrollWidth: document.documentElement.scrollWidth,
        bodyScrollWidth: document.body.scrollWidth,
        winWidth: window.innerWidth,
      };
    });

    const overflow = Math.max(data.docScrollWidth, data.bodyScrollWidth) - data.winWidth;
    if (overflow > 1) {
      problems.push(`OVERFLOW_${overflow}px ${label} ${path}`);
    }
    if (data.headerCount < 1) {
      problems.push(`NO_CANONICAL_HEADER ${label} ${path}`);
    }
    for (const search of data.searches) {
      if (search.formBox && search.formBox.w > 0) {
        searchWidths.push({
          path,
          width: search.formBox.w,
          parentInner: search.parentInner || 0,
        });
      }
      if (label === 'desktop' && search.box.w > 0) {
        desktopInputWidths.push({ path, width: search.box.w });
      }
    }

    console.log(
      JSON.stringify({
        viewport: label,
        page: name,
        path,
        status,
        overflow,
        ...data,
      })
    );
  }

  if (searchWidths.length > 1) {
    if (isMobile) {
      // On a phone every search owns its row: full width of its container.
      for (const row of searchWidths) {
        if (row.parentInner && Math.abs(row.width - row.parentInner) > 2) {
          problems.push(`SEARCH_NOT_FULL_WIDTH ${label} ${row.path} ${row.width}/${row.parentInner}`);
        }
      }
    } else {
      const widths = [...new Set(searchWidths.map((row) => row.width))];
      if (Math.max(...widths) - Math.min(...widths) > 2) {
        problems.push(
          `SEARCH_WIDTH_DRIFT ${label} ` +
          searchWidths.map((row) => `${row.path}=${row.width}px`).join(' ')
        );
      }
    }
  }

  await context.close();
}

await browser.close();

// The visible field is what the user compares, not the wrapper: it must be one size.
if (desktopInputWidths.length > 1) {
  const widths = desktopInputWidths.map((row) => row.width);
  if (Math.max(...widths) - Math.min(...widths) > 2) {
    problems.push(
      'INPUT_WIDTH_DRIFT desktop ' +
      desktopInputWidths.map((row) => `${row.path}=${row.width}px`).join(' ')
    );
  }
}

if (problems.length) {
  for (const row of problems) console.log('PROBLEM', row);
  process.exit(1);
}

console.log(
  'SEARCH_INPUTS_UNIFORM ' +
  desktopInputWidths.map((row) => `${row.path}=${row.width}px`).join(' ')
);
console.log('ADMIN_HEADER_PLACEMENT_AUDIT_OK');
