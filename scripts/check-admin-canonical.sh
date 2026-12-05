#!/usr/bin/env bash
#
# Deterministic check for the admin canonical sweep.
#
# Every check prints a marker; the script exits non-zero on the first failure
# and prints ZC_ADMIN_CANONICAL_OK only when the whole admin is clean.

set -u

cd "$(dirname "$0")/.." || exit 1

fail() {
    echo "CHECK_FAILED: $1"
    exit 1
}

# V1 - no legacy page-title markup anywhere in the admin.
if grep -rq 'page-title-box' resources/views/backEnd; then
    fail "V1 page-title-box still present"
fi
if grep -rq 'class="page-title' resources/views/backEnd; then
    fail "V1 page-title class still present"
fi
echo "V1_OK"

# V2 - no pill on an action button and no undefined btn-blue class.
if grep -rEq 'class="[^"]*\bbtn\b[^"]*rounded-pill' resources/views/backEnd; then
    fail "V2 button still carries rounded-pill"
fi
if grep -rq 'btn-blue' resources/views/backEnd --include='*.blade.php'; then
    fail "V2 btn-blue class still present"
fi
echo "V2_OK"

# V3 - converted headers carry the canonical muted subtitle.
subtitle_files=$(grep -rl 'data-admin-subtitle' resources/views/backEnd --include='*.blade.php' | wc -l)
if [ "$subtitle_files" -lt 28 ]; then
    fail "V3 only $subtitle_files headers carry data-admin-subtitle (need 28)"
fi
echo "V3_OK"

# V4 - no feather icons; the admin uses the ri- set.
if grep -rEq '<i class="fe-|class="fe-[a-z]' resources/views/backEnd --include='*.blade.php'; then
    fail "V4 feather fe- icon still present"
fi
echo "V4_OK"

# V5 - every standalone legacy page was converted.
for f in \
    resources/views/backEnd/roles/show.blade.php \
    resources/views/backEnd/permissions/show.blade.php \
    resources/views/backEnd/order/board.blade.php \
    resources/views/backEnd/apiintegration/sms_manage.blade.php \
    resources/views/backEnd/facebook-tracking/index.blade.php \
    resources/views/backEnd/visitors/blocked.blade.php \
    resources/views/backEnd/shipping/verification.blade.php \
    resources/views/backEnd/soon/attributes.blade.php \
    resources/views/backEnd/soon/returns.blade.php \
    resources/views/backEnd/soon/refunds.blade.php \
    resources/views/backEnd/social-events/platform.blade.php \
    resources/views/backEnd/social-events/dashboard.blade.php \
; do
    grep -q 'data-admin-subtitle' "$f" || fail "V5 $f missing the canonical subtitle"
done
echo "V5_OK"

# V6 - the audit record documents the sweep.
test -f docs/admin-ui-audit.md || fail "V6 audit doc missing"
grep -q 'Legacy header sweep' docs/admin-ui-audit.md || fail "V6 audit doc missing the sweep section"
grep -q 'page-title-box' docs/admin-ui-audit.md || fail "V6 audit doc does not name the replaced class"
echo "V6_OK"

# V7 - every blade still compiles.
php artisan view:clear >/dev/null 2>&1
php artisan view:cache >/dev/null 2>&1 || fail "V7 Blade compile failed"
echo "VIEW_CACHE_OK"

echo "ZC_ADMIN_CANONICAL_OK"
