#!/usr/bin/env bash
# The order-create page stylesheet must actually be linked; the quantity stepper
# and responsive header rules live in it and do nothing until the view loads it.
set -u

cd "$(dirname "$0")/.."

grep -q 'admin-page-order-create\.css' resources/views/backEnd/order/create.blade.php \
    || { echo "FAIL: order create stylesheet is not linked"; exit 1; }
grep -q "@push('css')" resources/views/backEnd/order/create.blade.php \
    || { echo "FAIL: order create css stack push missing"; exit 1; }

echo ZC_ORDER_CSS_OK
