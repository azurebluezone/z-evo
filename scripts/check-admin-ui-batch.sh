#!/usr/bin/env bash
# Release check for the admin UI batch:
# invoice header card, compact order search, order create quantity/admin note,
# pager info removal, product create form shape and coupon toolbar search.
# Prints ZC_UI_BATCH_OK only when every marker holds and Blade compiles.
set -u

cd "$(dirname "$0")/.."

fail() {
    echo "FAIL: $1"
    exit 1
}

# Invoice: Coupon Create style card header, old action row gone.
grep -q 'Order Invoice' resources/views/backEnd/order/invoice.blade.php \
    || fail "invoice header title missing"
grep -q 'card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3' resources/views/backEnd/order/invoice.blade.php \
    || fail "invoice card header missing"
grep -q 'btn btn-outline-secondary btn-square waves-effect' resources/views/backEnd/order/invoice.blade.php \
    || fail "invoice manage button classes missing"
if grep -q 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print' resources/views/backEnd/order/invoice.blade.php; then
    fail "old invoice action row still present"
fi

# Order list: search moved to a compact toolbar.
grep -q 'order-list-toolbar' resources/views/backEnd/order/index.blade.php \
    || fail "order list toolbar missing"

# Order create: quantity stepper, admin note card, responsive header actions.
grep -q 'qty-cart .quantity' public/admin/assets/css/admin-page-order-create.css \
    || fail "quantity flex CSS missing"
grep -q 'variant="outline-secondary" size="sm" class="minus cart_decrement"' resources/views/backEnd/order/create.blade.php \
    || fail "quantity minus component missing"
grep -q 'admin-note-card' resources/views/backEnd/order/create.blade.php \
    || fail "admin note card missing"
grep -q 'order-create-actions' resources/views/backEnd/order/create.blade.php \
    || fail "order create actions class missing"
grep -q 'order-create-actions' public/admin/assets/css/admin-page-order-create.css \
    || fail "order create actions CSS missing"

# Pager: info text removed, pager kept.
if grep -q 'col-12 col-md-4"i' public/admin/assets/js/admin-datatable.js; then
    fail "pager info feature still present"
fi
grep -q 'col-12 col-md-9"p' public/admin/assets/js/admin-datatable.js \
    || fail "pager-only footer missing"

# Product create: CSS loaded, selects label-above, square form, 3-in-a-row.
grep -q '@push(.css.)' resources/views/backEnd/product/create.blade.php \
    || fail "product create CSS push missing"
grep -q 'form-label fw-semibold' resources/views/backEnd/product/create.blade.php \
    || fail "product create label-above selects missing"
grep -q 'border-radius: 0 !important' public/admin/assets/css/admin-responsive.css \
    || fail "square form rule missing"
[ "$(grep -c 'col-12 col-md-4' resources/views/backEnd/product/create.blade.php)" -ge 3 ] \
    || fail "unit/video/document not in one md-4 row"

# Coupon manage: grid search off, product-index style toolbar on.
grep -q "'search' => false" resources/views/backEnd/coupon/index.blade.php \
    || fail "coupon grid search not disabled"
grep -q 'coupon-list-toolbar' resources/views/backEnd/coupon/index.blade.php \
    || fail "coupon toolbar missing"

# Every touched Blade file must still compile.
php artisan view:cache >/dev/null 2>&1 \
    || fail "blade views do not compile"

echo ZC_UI_BATCH_OK
