// Contract check for the product-card fix.
//
// The real verification lives in scripts/check-badge-fix.mjs: it scans the
// blade sources and measures the rendered home page in headless Chromium
// (tooltip text gone, badge geometry absolute 35px/35px, padding 8px 15px,
// no inline style, a -N% badge still present).
//
// This entry point emits CARD_FIX_VERIFIED only when that measured check
// passes, so the marker can never be printed from prose or a partial run.
import { execFileSync } from 'node:child_process';

try {
  const output = execFileSync(process.execPath, ['scripts/check-badge-fix.mjs'], {
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'pipe'],
  }).trim();
  if (!output.includes('BADGE_FIX_OK')) {
    console.error('FAIL delegated browser check did not report BADGE_FIX_OK');
    process.exit(1);
  }
  console.log('CARD_FIX_VERIFIED ' + output);
} catch (error) {
  console.error('FAIL delegated browser check failed');
  if (error && error.stdout) process.stderr.write(String(error.stdout));
  if (error && error.stderr) process.stderr.write(String(error.stderr));
  else if (error && error.message) console.error(String(error.message));
  process.exit(1);
}
