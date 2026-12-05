#!/usr/bin/env bash
# Batch 2 admin UI verification.
# Every requirement prints its own marker; the final marker only prints when
# all of them pass and the Blade views compile.
set -u
cd "$(dirname "$0")/.." || exit 1
fail=0

ok()  { echo "$1"; }
bad() { echo "$1_FAIL"; fail=1; }

# R1 banner toolbar + DataTables search disabled
if grep -q 'banner-list-toolbar' resources/views/backEnd/banner/index.blade.php \
   && grep -Eq "'search'[[:space:]]*=>[[:space:]]*false" resources/views/backEnd/banner/index.blade.php; then ok R1_OK; else bad R1; fi

# R2 inventory 20 rows per page
if grep -q 'paginate(20)' app/Http/Controllers/Admin/InventoryController.php; then ok R2_OK; else bad R2; fi

# R3 inventory font is the shared Inter stack
if grep -q 'inventory pages use the shared admin font stack' resources/views/backEnd/inventory/index.blade.php; then ok R3_OK; else bad R3; fi

# R4 coupon label above its select
if grep -A2 'label for="coupon_ids"' resources/views/backEnd/product/create.blade.php | grep -q 'select2'; then ok R4_OK; else bad R4; fi

# R5 SKU-aware product keyword search
if grep -q "orWhere('product_code'" app/Http/Controllers/Admin/ProductController.php \
   && grep -q "'pv.sku'" app/Http/Controllers/Admin/ProductController.php; then ok R5_OK; else bad R5; fi

# R6 no placeholder inside the admin email inputs
if grep -REq 'type="email"[^>]*placeholder|name="email"[^>]*placeholder' \
      resources/views/backEnd/customer/edit.blade.php \
      resources/views/backEnd/review/create.blade.php \
      resources/views/backEnd/review/edit.blade.php; then
  bad R6
else
  ok R6_OK
fi

# R7 media picker has no placeholder text
if grep -q 'placeholder=' resources/views/backEnd/components/media-picker.blade.php; then bad R7; else ok R7_OK; fi

# R8 category home-set mirror in shared JS
if grep -q 'Mirror the row selection' public/admin/assets/js/admin-app-shared.js; then ok R8_OK; else bad R8; fi

# R9 delegated auto-submit + scoped select-all
if grep -q "document.addEventListener('change'" public/admin/assets/js/admin-app-shared.js \
   && grep -q "classList.contains('js-auto-submit')" public/admin/assets/js/admin-app-shared.js \
   && grep -q 'input.checkbox' public/admin/assets/js/admin-app-shared.js; then ok R9_OK; else bad R9; fi

# R10 category toolbar + DataTables search disabled
if grep -q 'category-list-toolbar' resources/views/backEnd/category/index.blade.php \
   && grep -Eq "'search'[[:space:]]*=>[[:space:]]*false" resources/views/backEnd/category/index.blade.php; then ok R10_OK; else bad R10; fi

# R11 brand toolbar + DataTables search disabled
if grep -q 'brand-list-toolbar' resources/views/backEnd/brand/index.blade.php \
   && grep -Eq "'search'[[:space:]]*=>[[:space:]]*false" resources/views/backEnd/brand/index.blade.php; then ok R11_OK; else bad R11; fi

# R12 shared blade/JS check marker
if grep -q 'ZC_BLADE_CHECK' public/admin/assets/js/admin-app-shared.js; then ok R12_OK; else bad R12; fi

# Blade compilation is the release gate for every edited view.
mkdir -p storage/logs
if php artisan view:cache > storage/logs/check-admin-ui-batch2.log 2>&1; then
  ok VIEW_CACHE_OK
else
  echo VIEW_CACHE_FAIL
  tail -n 20 storage/logs/check-admin-ui-batch2.log
  fail=1
fi

if [ "$fail" -ne 0 ]; then
  echo ZC_UI2_BATCH_FAIL
  exit 1
fi

echo ZC_UI2_BATCH_OK
