// Verifies the two requested fixes against the real storefront:
//   1. the "Choose a size on the product page" tooltip text is gone from the
//      blade sources and from the rendered home page;
//   2. every rendered discount badge uses the template geometry
//      (.product-card .badge: absolute, left 35px, top 35px, padding 8px 15px)
//      instead of the inline top:10px;left:10px override;
//   3. at least one badge still shows a -N% value.
//
// Runs real headless Chromium so the geometry is a computed-DOM measurement,
// not a prose claim. Spawns `php artisan serve` on 8010 only when 8000 is down.
import { chromium } from 'playwright';
import { spawn } from 'node:child_process';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { setTimeout as sleep } from 'node:timers/promises';

const ROOT = process.cwd();
const PRIMARY = process.env.CHECK_BASE_URL || 'http://127.0.0.1:8000';
const FALLBACK = 'http://127.0.0.1:8010';
const NEEDLE = 'Choose a size on the product page';
let server = null;

function walk(dir, out = []) {
  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry);
    if (statSync(full).isDirectory()) walk(full, out);
    else out.push(full);
  }
  return out;
}

function sourceOccurrences() {
  const views = join(ROOT, 'resources/views');
  let total = 0;
  for (const file of walk(views)) {
    if (!file.endsWith('.blade.php')) continue;
    total += readFileSync(file, 'utf8').split(NEEDLE).length - 1;
  }
  return total;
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
  const sourceCount = sourceOccurrences();
  const base = await ensureServer();
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
    const response = await page.goto(base + '/', { waitUntil: 'domcontentloaded', timeout: 45000 });
    if (!response || !response.ok()) throw new Error('home page did not load');

    const pageHtml = await page.content();
    const pageCount = pageHtml.split(NEEDLE).length - 1;

    await page.waitForSelector('.product-card .badge.badge--danger', { state: 'attached', timeout: 15000 });
    const badges = await page.evaluate(() =>
      Array.from(document.querySelectorAll('.product-card .badge.badge--danger')).map((el) => {
        const cs = getComputedStyle(el);
        return {
          text: el.textContent.trim(),
          position: cs.position,
          left: cs.left,
          top: cs.top,
          paddingTop: cs.paddingTop,
          paddingLeft: cs.paddingLeft,
          inlineStyle: el.getAttribute('style'),
        };
      }),
    );

    const problems = [];
    if (sourceCount !== 0) problems.push(`source still has ${sourceCount} "${NEEDLE}" occurrence(s)`);
    if (pageCount !== 0) problems.push(`rendered page still has ${pageCount} "${NEEDLE}" occurrence(s)`);
    if (badges.length === 0) problems.push('no .product-card .badge.badge--danger rendered');

    badges.forEach((badge, index) => {
      if (badge.position !== 'absolute') problems.push(`badge[${index}] position=${badge.position} (expected absolute)`);
      if (badge.left !== '35px') problems.push(`badge[${index}] left=${badge.left} (expected 35px)`);
      if (badge.top !== '35px') problems.push(`badge[${index}] top=${badge.top} (expected 35px)`);
      if (badge.paddingTop !== '8px') problems.push(`badge[${index}] padding-top=${badge.paddingTop} (expected 8px)`);
      if (badge.paddingLeft !== '15px') problems.push(`badge[${index}] padding-left=${badge.paddingLeft} (expected 15px)`);
      if (badge.inlineStyle !== null) problems.push(`badge[${index}] still has inline style: ${badge.inlineStyle}`);
      if (!/^-\d+%$/.test(badge.text)) problems.push(`badge[${index}] text=${JSON.stringify(badge.text)} (expected -N%)`);
    });

    const sample = badges[0] ?? {};
    const result = {
      chooseSizeOccurrences: sourceCount,
      pageOccurrences: pageCount,
      badgeCount: badges.length,
      badgeText: sample.text ?? null,
      position: sample.position ?? null,
      left: sample.left ?? null,
      top: sample.top ?? null,
      padding: sample ? `${sample.paddingTop} ${sample.paddingLeft}` : null,
      inlineStyle: sample.inlineStyle ?? null,
    };

    if (problems.length) {
      console.error('FAIL');
      for (const problem of problems.slice(0, 20)) console.error(` - ${problem}`);
      if (problems.length > 20) console.error(` - ... ${problems.length - 20} more`);
      console.error('measured ' + JSON.stringify(result));
      process.exitCode = 1;
      return;
    }

    console.log('BADGE_FIX_OK ' + JSON.stringify(result));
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
