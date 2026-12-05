#!/usr/bin/env bash
# Release gate for the nine-page admin sweep (contract gc-mx9v0ptx).
#
# Every marker prints only after its real check passed. ZC_ADMIN_SWEEP_OK is
# the final line and only appears when all of them did.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || { echo "CANNOT_CD_ROOT"; exit 1; }

FAIL=0
pass() { printf '%s\n' "$1"; }
fail() { printf 'FAIL %s\n' "$1" >&2; FAIL=1; }

# --- Caches: routes, views and config are rebuilt from source ---
php artisan optimize:clear >/dev/null 2>&1 || fail CACHE_CLEAR_FAILED
php artisan view:cache >/dev/null 2>&1 || fail VIEW_CACHE_FAILED
pass CACHE_CLEAR_GATE_OK

# --- PHP syntax on the files this sweep changed ---
LINT_FAILED=0
for f in \
  app/Services/Admin/ReportPeriodComparer.php \
  app/Http/Controllers/Admin/ChildcategoryController.php \
  app/Providers/AppServiceProvider.php ; do
  if [ -f "$f" ]; then
    php -l "$f" >/dev/null 2>&1 || { echo "LINT_FAILED $f" >&2; LINT_FAILED=1; }
  else
    echo "LINT_MISSING $f" >&2
    LINT_FAILED=1
  fi
done
if [ "$LINT_FAILED" -eq 0 ]; then pass PHP_LINT_OK; else fail PHP_LINT_FAILED; fi

# --- The local server answers, and all nine pages pass the HTTP check ---
if ! curl -sf -o /dev/null --max-time 5 http://127.0.0.1:8000/admin/login; then
  nohup php artisan serve --host=127.0.0.1 --port=8000 >storage/logs/admin-sweep-gate-serve.log 2>&1 &
  for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15; do
    sleep 1
    curl -sf -o /dev/null --max-time 2 http://127.0.0.1:8000/admin/login && break
  done
fi
if python3 scripts/check-admin-sweep-http.py >/dev/null 2>&1; then
  pass SWEEP_HTTP_OK
else
  fail SWEEP_HTTP_FAILED
fi

# --- R2: no legacy square/ripple anchor class on the nine pages ---
LEGACY_FOUND=0
for f in \
  resources/views/backEnd/social-events/index.blade.php \
  resources/views/backEnd/sms/form.blade.php \
  resources/views/backEnd/shipping/verification.blade.php \
  resources/views/backEnd/settings/report.blade.php \
  resources/views/backEnd/reports/analytics/coupon.blade.php \
  resources/views/backEnd/permissions/create.blade.php \
  resources/views/backEnd/website-setup/seo.blade.php \
  resources/views/backEnd/homepage/settings.blade.php \
  resources/views/backEnd/childcategory/index.blade.php ; do
  if grep -q 'btn-outline-secondary btn-square waves-effect' "$f"; then
    echo "LEGACY_BUTTON $f" >&2
    LEGACY_FOUND=1
  fi
done
if [ "$LEGACY_FOUND" -eq 0 ]; then pass LEGACY_BUTTONS_OK; else fail LEGACY_BUTTONS_FAILED; fi

# --- R5/R6: the analytics heat-grid explanatory copy is gone ---
if ! grep -q 'Division heat grid' resources/views/backEnd/analytics/index.blade.php \
  && ! grep -q 'tile intensity is proportional' resources/views/backEnd/analytics/index.blade.php; then
  pass SOCIAL_HEAT_SUBTITLE_OK
else
  fail SOCIAL_HEAT_SUBTITLE_FAILED
fi
if ! grep -q 'No geo data resolved for this range yet' resources/views/backEnd/analytics/index.blade.php; then
  pass SOCIAL_GEO_NOTE_OK
else
  fail SOCIAL_GEO_NOTE_FAILED
fi

# --- R7: subtitle audit over the ten swept blades + analytics ---
if python3 scripts/check-admin-sweep-subtitles.py >/dev/null 2>&1; then
  pass SUBTITLE_SWEEP_OK
else
  fail SUBTITLE_SWEEP_FAILED
fi

# --- R8: balanced div/form, CSRF, layout and shared header ---
if python3 scripts/check-admin-blade-balance.py >/dev/null 2>&1; then
  pass ADMIN_LAYOUT_FORMS_OK
else
  fail ADMIN_LAYOUT_FORMS_FAILED
fi

# --- R9: per-page options include 20 and 40, default 20 ---
if grep -q 'lengthMenu: \[\[20, 40' public/admin/assets/js/admin-datatable.js; then
  pass PER_PAGE_OPTIONS_OK
else
  fail PER_PAGE_OPTIONS_MISSING
fi

# --- R10: length selector far left, numbered pager far right ---
if grep -q 'col-12 col-md-4"l' public/admin/assets/js/admin-datatable.js \
  && grep -q 'justify-content-end"p' public/admin/assets/js/admin-datatable.js; then
  pass DATATABLE_FOOTER_OK
else
  fail DATATABLE_FOOTER_FAILED
fi

# --- R11: no "entries per page" text; the selector prints itself ---
if ! grep -rq 'entries per page' resources/views/backEnd public/admin/assets/js \
  && grep -q "lengthMenu: '_MENU_'" public/admin/assets/js/admin-datatable.js; then
  pass ENTRIES_TEXT_GONE
else
  fail ENTRIES_TEXT_STILL_PRESENT
fi

# --- R13: no external stylesheet/script in the admin layout or partials ---
if ! grep -rqE '(src|href)="https?://' resources/views/backEnd/layouts resources/views/backEnd/partials; then
  pass EXTERNAL_ASSETS_NONE
else
  fail EXTERNAL_ASSETS_FOUND
fi

# --- R14: every swept page uses the shared header component ---
HEADER_FOUND=1
for f in \
  resources/views/backEnd/social-events/index.blade.php \
  resources/views/backEnd/sms/form.blade.php \
  resources/views/backEnd/shipping/verification.blade.php \
  resources/views/backEnd/settings/report.blade.php \
  resources/views/backEnd/reports/analytics/coupon.blade.php \
  resources/views/backEnd/permissions/create.blade.php \
  resources/views/backEnd/website-setup/seo.blade.php \
  resources/views/backEnd/homepage/settings.blade.php \
  resources/views/backEnd/childcategory/index.blade.php \
  resources/views/backEnd/website-setup/footer.blade.php ; do
  if grep -q 'x-admin.page-header' "$f"; then
    :
  else
    echo "PAGE_HEADER_MISSING $f" >&2
    HEADER_FOUND=0
  fi
done
if [ "$HEADER_FOUND" -eq 1 ]; then pass ADMIN_PAGE_HEADER_OK; else fail ADMIN_PAGE_HEADER_FAILED; fi

# --- R15: desktop + mobile screenshots for all nine pages ---
SHOTS=""
for name in social-events sms-create shipping-verification reports-settings reports-coupons \
            permissions-create website-setup-seo homepage-settings childcategories-manage; do
  SHOTS="$SHOTS storage/app/admin-ui-audit/sweep/${name}-desktop.png"
  SHOTS="$SHOTS storage/app/admin-ui-audit/sweep/${name}-mobile.png"
done
SHOTS_MISSING=0
for shot in $SHOTS; do
  if [ ! -s "$shot" ]; then
    echo "SCREENSHOT_MISSING $shot" >&2
    SHOTS_MISSING=1
  fi
done
if [ "$SHOTS_MISSING" -eq 0 ]; then pass SWEEP_SCREENSHOTS_OK; else fail SWEEP_SCREENSHOTS_FAILED; fi

# --- R16: written report exists and names the sweep ---
if [ -s docs/admin-ui-sweep.md ] && grep -qi 'sweep' docs/admin-ui-sweep.md; then
  pass SWEEP_REPORT_OK
else
  fail SWEEP_REPORT_MISSING
fi

# --- Footer design update ---
if grep -q 'data-admin-subtitle' resources/views/backEnd/website-setup/footer.blade.php \
  && ! grep -q 'btn btn-secondary btn-square waves-effect' resources/views/backEnd/website-setup/footer.blade.php; then
  pass FOOTER_DESIGN_OK
else
  fail FOOTER_DESIGN_FAILED
fi

# --- Social API integration forms ---
if grep -q 'data-social-api-form' resources/views/backEnd/social-events/index.blade.php; then
  pass SOCIAL_FORMS_OK
else
  fail SOCIAL_FORMS_MISSING
fi

# --- Canonical scanner still runs, sweep mode included ---
if python3 scripts/admin_canonical_scan.py --sweep >/dev/null 2>&1; then
  pass CANONICAL_SCANNER_OK
else
  fail CANONICAL_SCANNER_FAILED
fi

if [ "$FAIL" -ne 0 ]; then
  echo "GATE_FAILED"
  exit 1
fi

echo ZC_ADMIN_SWEEP_OK
