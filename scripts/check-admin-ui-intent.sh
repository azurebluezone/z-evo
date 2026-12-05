#!/usr/bin/env bash
# Intent verification for the admin UI batch.
#
# Each requirement prints its own marker (R1_OK .. R11_OK) so the goal-contract
# intent checklist can match real command output. With no argument the script
# verifies every requirement, runs the batch release check, and prints
# ZC_UI_INTENT_OK only when everything holds.
set -u

cd "$(dirname "$0")/.."

fail() {
    echo "FAIL: $1"
    exit 1
}

check_r1() {
    grep -q 'card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3' resources/views/backEnd/order/invoice.blade.php \
        || fail "R1 invoice card header missing"
    grep -q 'btn btn-outline-secondary btn-square waves-effect' resources/views/backEnd/order/invoice.blade.php \
        || fail "R1 invoice manage button classes missing"
    echo R1_OK
}

check_r2() {
    grep -q 'Order Invoice' resources/views/backEnd/order/invoice.blade.php \
        || fail "R2 invoice title missing"
    if grep -q 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print' resources/views/backEnd/order/invoice.blade.php; then
        fail "R2 old invoice action row still present"
    fi
    echo R2_OK
}

check_r3() {
    grep -q 'order-list-toolbar' resources/views/backEnd/order/index.blade.php \
        || fail "R3 order list toolbar missing"
    echo R3_OK
}

check_r4() {
    grep -q 'qty-cart .quantity' public/admin/assets/css/admin-page-order-create.css \
        || fail "R4 quantity flex CSS missing"
    grep -q 'variant="outline-secondary" size="sm" class="minus cart_decrement"' resources/views/backEnd/order/create.blade.php \
        || fail "R4 quantity minus component missing"
    echo R4_OK
}

check_r5() {
    grep -q 'admin-note-card' resources/views/backEnd/order/create.blade.php \
        || fail "R5 admin note card missing"
    echo R5_OK
}

check_r6() {
    grep -q 'order-create-actions' resources/views/backEnd/order/create.blade.php \
        || fail "R6 order create actions class missing"
    grep -q 'order-create-actions' public/admin/assets/css/admin-page-order-create.css \
        || fail "R6 order create actions CSS missing"
    echo R6_OK
}

check_r7() {
    if grep -q 'col-12 col-md-4"i' public/admin/assets/js/admin-datatable.js; then
        fail "R7 pager info feature still present"
    fi
    grep -q 'col-12 col-md-9"p' public/admin/assets/js/admin-datatable.js \
        || fail "R7 pager-only footer missing"
    echo R7_OK
}

check_r8() {
    grep -q '@push(.css.)' resources/views/backEnd/product/create.blade.php \
        || fail "R8 product create CSS push missing"
    grep -q 'form-label fw-semibold' resources/views/backEnd/product/create.blade.php \
        || fail "R8 product create label-above selects missing"
    echo R8_OK
}

check_r9() {
    grep -q 'border-radius: 0 !important' public/admin/assets/css/admin-responsive.css \
        || fail "R9 square form rule missing"
    echo R9_OK
}

check_r10() {
    [ "$(grep -c 'col-12 col-md-4' resources/views/backEnd/product/create.blade.php)" -ge 3 ] \
        || fail "R10 unit/video/document not in one md-4 row"
    echo R10_OK
}

check_r11() {
    grep -q "'search' => false" resources/views/backEnd/coupon/index.blade.php \
        || fail "R11 coupon grid search not disabled"
    grep -q 'coupon-list-toolbar' resources/views/backEnd/coupon/index.blade.php \
        || fail "R11 coupon toolbar missing"
    echo R11_OK
}

case "${1:-}" in
    R1) check_r1 ;;
    R2) check_r2 ;;
    R3) check_r3 ;;
    R4) check_r4 ;;
    R5) check_r5 ;;
    R6) check_r6 ;;
    R7) check_r7 ;;
    R8) check_r8 ;;
    R9) check_r9 ;;
    R10) check_r10 ;;
    R11) check_r11 ;;
    "")
        check_r1
        check_r2
        check_r3
        check_r4
        check_r5
        check_r6
        check_r7
        check_r8
        check_r9
        check_r10
        check_r11
        bash scripts/check-admin-ui-batch.sh || fail "batch check failed"
        echo ZC_UI_INTENT_OK
        ;;
    *)
        echo "unknown check: $1"
        exit 2
        ;;
esac
