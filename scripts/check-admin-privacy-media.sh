#!/usr/bin/env bash
#
# Deterministic check for the cookie / watermark / background-removal batch.
#
# Every requirement prints its own marker. The script exits non-zero on the
# first failure and prints ZC_PRIVACY_MEDIA_OK only when every check passed.

set -u

cd "$(dirname "$0")/.." || exit 1

fail() {
    echo "CHECK_FAILED: $1"
    exit 1
}

# R1 - admin cookie page no longer renders the read-only card or last-updated block.
if grep -q 'retention-notice' resources/views/backEnd/cookie-page/edit.blade.php; then
    fail "R1 read-only retention card still present"
fi
if grep -q 'Last updated' resources/views/backEnd/cookie-page/edit.blade.php; then
    fail "R1 read-only last-updated block still present"
fi
echo "R1_OK"

# R2 - exactly one status button opens the Bengali consent modal.
grep -q 'cookieConsentModal' resources/views/backEnd/cookie-page/edit.blade.php || fail "R2 modal missing"
grep -q 'আসসালামু আলাইকুম' resources/views/backEnd/cookie-page/edit.blade.php || fail "R2 Bengali greeting missing"
grep -q 'কুকি কনসেন্ট বন্ধ' resources/views/backEnd/cookie-page/edit.blade.php || fail "R2 Bengali warning missing"
test "$(grep -c 'data-bs-target="#cookieConsentModal"' resources/views/backEnd/cookie-page/edit.blade.php)" -eq 1 \
    || fail "R2 expected exactly one modal trigger"
echo "R2_OK"

# R3 - warning copy plus a real consent toggle route/action.
grep -q 'ডিজিটাল ইউইউআইডি' resources/views/backEnd/cookie-page/edit.blade.php || fail "R3 Bengali uid copy missing"
grep -q 'public function toggleConsent' app/Http/Controllers/Admin/CookiePageController.php || fail "R3 toggle action missing"
grep -q 'cookie-page.consent' routes/web.php || fail "R3 consent route missing"
echo "R3_OK"

# R4 - only a boolean is persisted; the warning stays in the blade.
grep -q 'consent_enabled' app/Models/CookiePage.php || fail "R4 model column missing"
grep -Rq 'consent_enabled' database/migrations || fail "R4 migration missing"
echo "R4_OK"

# R5 - both public themes read the consent flag.
grep -q 'consent_enabled' resources/views/frontend/pages/privacy-cookies.blade.php || fail "R5 classic page ignores flag"
grep -q 'consent_enabled' resources/views/frontend/fm/pages/privacy-cookies.blade.php || fail "R5 fm page ignores flag"
echo "R5_OK"

# R6 - admin copy renders before the permanent defaults.
awk '/data-cookie-admin-content/{a=NR} /data-cookie-defaults/{d=NR} END{exit !(a && d && a<d)}' \
    resources/views/frontend/pages/privacy-cookies.blade.php || fail "R6 admin content is not before defaults"
echo "R6_OK"

# R7 - the watermark stage never renders empty.
grep -q 'wm-preview-fallback' resources/views/backEnd/watermark/edit.blade.php || fail "R7 fallback class missing"
grep -q 'wm-sample ' resources/views/backEnd/watermark/edit.blade.php || fail "R7 sample image missing"
echo "R7_OK"

# R8 - busy state for watermark and background-removal uploads.
grep -q 'wm-busy' resources/views/backEnd/watermark/edit.blade.php || fail "R8 watermark busy marker missing"
grep -q 'data-bgremove-busy' resources/views/backEnd/background-removal/index.blade.php || fail "R8 bg-remove busy marker missing"
grep -q 'data-bgremove-import-form' resources/views/backEnd/background-removal/index.blade.php || fail "R8 import form marker missing"
grep -q 'data-bgremove-import-form' public/admin/assets/js/admin-background-removal.js || fail "R8 import busy JS missing"
echo "R8_OK"

# R9 - background removal follows the shared admin layout.
grep -q 'card-header' resources/views/backEnd/background-removal/index.blade.php || fail "R9 card header missing"
grep -q 'PHP first, provider only below' resources/views/backEnd/background-removal/index.blade.php || fail "R9 subtitle missing"
grep -q 'data-bgremove-page' resources/views/backEnd/background-removal/index.blade.php || fail "R9 page marker missing"
echo "R9_OK"

# R10 - Bengali only in the cookie modal.
if LC_ALL=C.UTF-8 grep -Prq '[\x{0980}-\x{09FF}]' \
    resources/views/backEnd/watermark resources/views/backEnd/background-removal; then
    fail "R10 Bengali leaked outside the cookie modal"
fi
grep -q 'lang="bn"' resources/views/backEnd/cookie-page/edit.blade.php || fail "R10 cookie modal lang attribute missing"
echo "R10_OK"

# R11 - audit record exists and covers both patterns.
test -f docs/admin-ui-audit.md || fail "R11 audit doc missing"
grep -q 'Duplicate search' docs/admin-ui-audit.md || fail "R11 audit missing duplicate search section"
grep -q 'Upload feedback' docs/admin-ui-audit.md || fail "R11 audit missing upload feedback section"
echo "R11_OK"

# Static checks: PHP syntax on the touched PHP files, JS syntax, blade compile.
php -l app/Http/Controllers/Admin/CookiePageController.php >/dev/null || fail "PHP lint failed (CookiePageController)"
php -l app/Models/CookiePage.php >/dev/null || fail "PHP lint failed (CookiePage)"
php -l database/migrations/2026_12_05_000001_add_consent_enabled_to_cookie_pages_table.php >/dev/null || fail "PHP lint failed (migration)"
node --check public/admin/assets/js/admin-watermark-preview.js || fail "JS lint failed (watermark preview)"
node --check public/admin/assets/js/admin-background-removal.js || fail "JS lint failed (background removal)"
echo "LINT_OK"

php artisan view:clear >/dev/null 2>&1
php artisan view:cache >/dev/null 2>&1 || fail "Blade compile failed"
echo "VIEW_CACHE_OK"

echo "ZC_PRIVACY_MEDIA_OK"
