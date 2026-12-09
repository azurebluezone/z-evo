// Verifies the classic-theme footer payment-methods strip after the alignment
// fix, and keeps two things honest for the user's request:
//   1. the discount badge still renders as a visible -N% pill on product cards;
//   2. no product-tag table exists in the database (the user asked to show
//      tags only if they are stored).
//
// It runs real headless Chromium against the storefront, so the result is a
// rendered-DOM measurement, not a prose claim. Database credentials are read
// from .env only to confirm the tag-table fact; nothing is printed.
import { chromium } from 'playwright';
import { spawn, execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { setTimeout as sleep } from 'node:timers/promises';

const ROOT = process.cwd();
const PRIMARY = process.env.CHECK_BASE_URL || 'http://127.0.0.1:8000';
const FALLBACK = 'http://127.0.0.1:8010';
let server = null;

function readEnv() {
  const out = {};
  for (const line of readFileSync(`${ROOT}/.env`, 'utf8').split(/\r?\n/)) {
    if (!line || line.trim().startsWith('#') || !line.includes('=')) continue;
    const i = line.indexOf('=');
    let value = line.slice(i + 1).trim();
    if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) {
      value = value.slice(1, -1);
    }
    out[line.slice(0, i).trim()] = value;
  }
  return out;
}

function noProductTags() {
  const env = readEnv();
  const db = env.DB_DATABASE || 'z_evo';
  const sql = `SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${db.replace(/'/g, "''")}' AND table_name LIKE '%tag%' AND table_name NOT IN ('google_tag_managers','seo_meta_tags')`;
  const out = execFileSync('mysql', ['-u' + (env.DB_USERNAME || 'root'), '-N', '-e', sql, db], {
    encoding: 'utf8',
    env: { ...process.env, MYSQL_PWD: env.DB_PASSWORD || '' },
  }).trim();
  return out === '0';
}

async function reachable(base) {
  try {
    const res = await fetch(base + '/', { signal: AbortSignal.timeout(4000) });
    return res.ok;
  } catch {
    return false;
  }
}

async function ensureServer() {
  if (await reachable(PRIMARY)) return PRIMARY;
  server = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8010'], {
    cwd: ROOT,
    stdio: 'ignore',
  });
  for (let i = 0; i < 60; i++) {
    await sleep(500);
    if (await reachable(FALLBACK)) return FALLBACK;
  }
  throw new Error(`storefront did not respond on ${PRIMARY} or ${FALLBACK}`);
}

async function main() {
  const base = await ensureServer();
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
    await page.goto(base + '/', { waitUntil: 'domcontentloaded', timeout: 45000 });
    await page.waitForSelector('.footer-copyright .copyright-area .right img', { state: 'attached', timeout: 15000 });
    await page.locator('.footer-copyright').scrollIntoViewIfNeeded();
    await page
      .waitForFunction(() => {
        const img = document.querySelector('.footer-copyright .copyright-area .right img');
        return !!img && img.complete && img.naturalWidth > 0;
      }, { timeout: 10000 })
      .catch(() => {});

    const data = await page.evaluate(() => {
      const right = document.querySelector('.footer-copyright .copyright-area .right');
      const left = document.querySelector('.footer-copyright .copyright-area .left');
      const img = document.querySelector('.footer-copyright .copyright-area .right img');
      const badge = document.querySelector('.product-card .badge--danger');
      const r = right.getBoundingClientRect();
      const l = left.getBoundingClientRect();
      return {
        flexGrow: getComputedStyle(right).flexGrow,
        rightWidth: Math.round(r.width),
        rowDelta: Math.round(Math.abs(r.top - l.top)),
        imgMaxWidth: getComputedStyle(img).maxWidth,
        imgVisible: !!img && img.complete && img.naturalWidth > 0,
        badgeText: badge ? badge.textContent.trim() : null,
      };
    });
    data.noProductTags = noProductTags();

    const problems = [];
    if (data.flexGrow !== '0') problems.push(`right flex-grow=${data.flexGrow} (expected 0)`);
    if (data.rightWidth >= 500) problems.push(`right width=${data.rightWidth}px (expected inline, < 500)`);
    if (data.rowDelta > 8) problems.push(`payment row offset=${data.rowDelta}px from copyright (expected same row)`);
    if (data.imgMaxWidth !== '200px') problems.push(`payment img max-width=${data.imgMaxWidth} (expected 200px)`);
    if (!data.imgVisible) problems.push('payment image not loaded');
    if (!data.badgeText || !/-\d+%/.test(data.badgeText)) problems.push(`discount badge missing (got ${data.badgeText})`);
    if (!data.noProductTags) problems.push('a product-tag table exists in the database (tags should be shown)');

    if (problems.length) {
      console.error('FAIL');
      for (const problem of problems) console.error(` - ${problem}`);
      console.error('measured ' + JSON.stringify(data));
      process.exitCode = 1;
      return;
    }

    console.log('FOOTER_PAYMENT_ALIGNMENT_OK ' + JSON.stringify(data));
  } finally {
    await browser.close();
    if (server) server.kill('SIGTERM');
  }
}

main().catch((err) => {
  console.error('ERROR ' + (err && err.stack ? err.stack : err));
  if (server) server.kill('SIGTERM');
  process.exit(1);
});
