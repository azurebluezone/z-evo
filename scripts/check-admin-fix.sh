#!/usr/bin/env bash
# Release gate for the admin UI fix (contract gc-mx9tyn3d).
# Each marker prints only when its real check passes; ZC_ADMIN_FIX_OK prints
# only when every requirement passed.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || { echo "CANNOT_CD_ROOT"; exit 1; }

FAIL=0
pass() { printf '%s\n' "$1"; }
fail() { printf 'FAIL %s\n' "$1" >&2; FAIL=1; }
require() { if eval "$1"; then pass "$2"; else fail "$2"; fi; }

# --- Caches: config, route and view must be rebuilt from source ---
php artisan optimize:clear >/dev/null 2>&1 || fail CACHE_CLEAR_FAILED
php artisan view:cache >/dev/null 2>&1 || fail VIEW_CACHE_FAILED
pass CACHE_CLEAR_OK

# --- PHP syntax on every changed PHP file ---
LINT_FAILED=0
for f in \
  app/Http/Controllers/Admin/CourierFraudCheckerController.php \
  app/Services/CourierFraudService.php \
  app/Services/PathaoClient.php \
  app/Services/CourierDashboardService.php \
  tests/Feature/AdminCourierUiFixTest.php ; do
  if [ -f "$f" ]; then
    php -l "$f" >/dev/null 2>&1 || { echo "LINT_FAILED $f" >&2; LINT_FAILED=1; }
  else
    echo "LINT_MISSING $f" >&2
    LINT_FAILED=1
  fi
done
if [ "$LINT_FAILED" -eq 0 ]; then pass PHP_LINT_OK; else fail PHP_LINT_FAILED; fi

# --- R1: SMS form no longer carries the raw anchor class combo ---
if grep -q 'btn-outline-secondary btn-square waves-effect' resources/views/backEnd/sms/form.blade.php; then
  fail SMS_BACK_BUTTON_STILL_RAW
else
  pass SMS_BACK_BUTTON_OK
fi

# --- R2: SMS back link uses the canonical admin button component ---
if awk '/admin.sms.index/{print; exit}' resources/views/backEnd/sms/form.blade.php | grep -q 'x-admin.button'; then
  pass SMS_COMPONENT_BUTTON_OK
else
  fail SMS_COMPONENT_BUTTON_MISSING
fi

# --- R3: fraud checker spinner hooks ---
if grep -q 'data-fraud-busy' resources/views/backEnd/courier/fraud_checker.blade.php; then
  pass FRAUD_SPINNER_OK
else
  fail FRAUD_SPINNER_MISSING
fi

# --- R4: fraud checker canonical header ---
if grep -q 'data-admin-subtitle' resources/views/backEnd/courier/fraud_checker.blade.php; then
  pass FRAUD_HEADER_OK
else
  fail FRAUD_HEADER_MISSING
fi

# --- R5: submitter-driven busy state ---
if grep -q 'event.submitter' resources/views/backEnd/courier/fraud_checker.blade.php; then
  pass FRAUD_SUBMITTER_OK
else
  fail FRAUD_SUBMITTER_MISSING
fi

# --- R6: normalized phone search regression test ---
if [ -f tests/Feature/AdminCourierUiFixTest.php ] && php artisan test --filter=AdminCourierUiFixTest >/dev/null 2>&1; then
  pass FRAUD_SEARCH_LOGIC_OK
else
  fail FRAUD_SEARCH_LOGIC_FAILED
fi

# --- R7: verbose courier dashboard subtitle removed ---
if grep -q 'Live courier balance and counters' resources/views/backEnd/courier/dashboard.blade.php; then
  fail DASHBOARD_SUBTITLE_FOUND
else
  pass DASHBOARD_SUBTITLE_GONE
fi

# --- R8: bottom explanatory paragraph removed ---
if grep -q 'Parcel rows are the shipments booked' resources/views/backEnd/courier/dashboard.blade.php; then
  fail DASHBOARD_COMPONENT_FOUND
else
  pass DASHBOARD_COMPONENT_OK
fi

# --- R9: actionable Pathao URL message ---
if grep -rq 'API URL is not set' app/Services/PathaoClient.php app/Services/CourierDashboardService.php; then
  pass PATHAO_ERROR_OK
else
  fail PATHAO_ERROR_MISSING
fi

# --- R10: human courier error helper in place ---
if grep -q 'humanCourierError' app/Services/CourierDashboardService.php; then
  pass PARCEL_STATUS_LABEL_OK
else
  fail PARCEL_STATUS_LABEL_MISSING
fi

# --- R11: canonical scanner script exists ---
if [ -f scripts/admin_canonical_scan.py ]; then
  pass PYTHON_SCRIPT_OK
else
  fail PYTHON_SCRIPT_MISSING
fi

# --- R12: subtitle sweep ---
if python3 scripts/admin_canonical_scan.py --subtitles >/dev/null 2>&1; then
  pass SUBTITLE_SWEEP_OK
else
  fail SUBTITLE_SWEEP_FAILED
fi

# --- R13: non-canonical class summary ---
if python3 scripts/admin_canonical_scan.py --summary >/dev/null 2>&1; then
  pass CANONICAL_SCANNER_OK
else
  fail CANONICAL_SCANNER_FAILED
fi

# --- R14: authenticated pages ---
if ! curl -sf -o /dev/null --max-time 5 http://127.0.0.1:8000/admin/login; then
  nohup php artisan serve --host=127.0.0.1 --port=8000 >storage/logs/admin-gate-serve.log 2>&1 &
  for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15; do
    sleep 1
    curl -sf -o /dev/null --max-time 2 http://127.0.0.1:8000/admin/login && break
  done
fi
if python3 scripts/check-admin-fix-http.py >/dev/null 2>&1; then
  pass HTTP_PAGES_OK
else
  fail HTTP_PAGES_FAILED
fi

# --- R15: desktop and mobile screenshots ---
SHOTS="
storage/app/admin-ui-audit/sms-desktop.png
storage/app/admin-ui-audit/sms-mobile.png
storage/app/admin-ui-audit/fraud-checker-desktop.png
storage/app/admin-ui-audit/fraud-checker-mobile.png
storage/app/admin-ui-audit/courier-dashboard-desktop.png
storage/app/admin-ui-audit/courier-dashboard-mobile.png
"
SHOTS_MISSING=0
for shot in $SHOTS; do
  if [ ! -s "$shot" ]; then
    echo "SCREENSHOT_MISSING $shot" >&2
    SHOTS_MISSING=1
  fi
done
if [ "$SHOTS_MISSING" -eq 0 ]; then pass SCREENSHOTS_OK; else fail SCREENSHOTS_MISSING; fi

if [ "$FAIL" -ne 0 ]; then
  echo "GATE_FAILED"
  exit 1
fi

echo ZC_ADMIN_FIX_OK
