# Admin UI audit — cookie, watermark, background removal

Date: 2026-12-05
Scope: the admin panel screens touched by this batch plus a scan of every list
screen that owns a keyword box or a file upload.

## Method

- `grep -rl 'name="keyword"' resources/views/backEnd` for local search boxes.
- Each hit was compared with its `@include('backEnd.partials.datatable')` call
  and the `'search'` prop. The shared grid renders its own search field unless
  the page passes `'search' => false`.
- `grep -rl 'enctype="multipart/form-data"' resources/views/backEnd` for upload
  forms, then a manual check for a busy state (`data-*-busy` spinner or a
  status line).

## Duplicate search

Result: no remaining DataTables double search.

Pages with their own keyword box AND the shared grid all pass
`'search' => false`: banner, brand, category, coupon, customer, order,
product and the ui-demo kit. Pages with a keyword box and no shared grid
(reports/order, reports/stock, order/invoices, recommendations) keep a single
search each, so they never render two fields.

Action: none left to remove. New list screens must pass `'search' => false`
when they put the one canonical search box in the card header.

## Upload feedback

Fixed in this batch:

- `resources/views/backEnd/background-removal/index.blade.php`
  - test form, import form and every library "Remove" form now carry
    `data-bgremove-busy` spinners and a live status line.
  - `public/admin/assets/js/admin-background-removal.js` shows the spinner
    before the browser navigates, keeps the confirm dialog on the apply form,
    and reports the PHP/provider route in the status text.
- `resources/views/backEnd/watermark/edit.blade.php`
  - the preview stage and the save button show `data-wm-busy` spinners while
    the poll or the image upload is in flight, and the status text says what
    is running.

Remaining pattern to keep: any form that can take more than a second needs a
visible busy state, because a silent upload reads as a broken page.

## Watermark preview

The stage used to render an empty dark box when the server had no render yet.
It now always shows the sample image (`wm-sample-photo.png`) dimmed as
`wm-preview-fallback`, with a hint that a text or image watermark turns it into
the real render. `admin-watermark-preview.js` no longer hides the image on a
payload without a URL.

## Cookie page

- The admin editor hides the read-only retention card and the last-updated
  block; only title, intro and body stay editable.
- One status button opens the Bengali consent modal. The warning copy lives in
  the Blade, never in the database; only `cookie_pages.consent_enabled` is
  stored.
- When consent is off the public pages hide the consent controls, the
  retention statement and the cookie table, and show a short English notice
  instead.
- When consent is on, admin copy renders first (`data-cookie-admin-content`)
  and the permanent defaults render below it (`data-cookie-defaults`).

## Legacy header sweep

Every admin Blade was opened and read, not just pattern-matched. The old
`page-title-box` header existed in two shapes: a duplicated block sitting under
an already-canonical card header, and a standalone block that was the only
header. Both are gone; each screen now uses the canonical
`card rounded-0` header with an `h5 text-uppercase fw-bold` title, a
`text-muted small` subtitle marked `data-admin-subtitle`, and square actions.

Duplicated block removed (canonical header already above it) and a subtitle
added to the surviving header:

- `settings/create.blade.php`, `settings/edit.blade.php`
- `contact/create.blade.php`, `contact/edit.blade.php`
- `createpage/edit.blade.php`
- `homepage/collections/create.blade.php`, `homepage/collections/edit.blade.php`
- `socialmedia/create.blade.php`, `socialmedia/edit.blade.php`
- `pixels/create.blade.php`, `pixels/edit.blade.php`
- `tagmanager/create.blade.php`, `tagmanager/edit.blade.php`
- `roles/edit.blade.php`, `permissions/edit.blade.php`

Standalone block replaced with the canonical card header plus subtitle:

- `roles/show.blade.php`, `permissions/show.blade.php`
- `order/board.blade.php`
- `apiintegration/sms_manage.blade.php`
- `facebook-tracking/index.blade.php`
- `visitors/blocked.blade.php` (the old title was commented out)
- `shipping/verification.blade.php`
- `soon/attributes.blade.php`, `soon/returns.blade.php`, `soon/refunds.blade.php`
- `social-events/platform.blade.php`, `social-events/dashboard.blade.php`
- `tiktok-test/index.blade.php`
- `product/price_edit.blade.php`

Button and icon fixes:

- `btn-primary rounded-pill` "Manage" links in the removed blocks are gone;
  remaining pill icon buttons in `website-setup/footer.blade.php` and the
  navbar/stock-alert partials are now square (`rounded-0`).
- `btn-blue rounded-pill` permission chips in `roles/show` and
  `permissions/show` are now `outline-secondary` square buttons.
- `btn-label-secondary` in `social-events/platform` and `tiktok-test/index`
  is now the canonical `outline-secondary btn-square`.
- The feather `fe-shopping-cart` icon in `product/price_edit.blade.php` is
  now `ri-add-line`; no `fe-` icon remains in the admin.

`scripts/check-admin-canonical.sh` fails if any `page-title-box`, pill action
button, `btn-blue`, `btn-label-*` or feather icon comes back, and requires the
canonical subtitle on all converted headers.
