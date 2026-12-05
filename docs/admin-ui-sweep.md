# Admin UI sweep — nine screens

Contract: `gc-mx9v0ptx`.

## Scope

Nine admin URLs were opened, fixed and captured at desktop (1440x900) and
mobile (390x844):

| Label | URL |
| --- | --- |
| social-events | `/admin/social-events` |
| sms-create | `/admin/sms/create` |
| shipping-verification | `/admin/shipping/verification` |
| reports-settings | `/admin/reports/settings` |
| reports-coupons | `/admin/reports/coupons` |
| permissions-create | `/admin/permissions/create` |
| website-setup-seo | `/admin/website-setup/seo` |
| homepage-settings | `/admin/homepage/settings` |
| childcategories-manage | `/admin/childcategories/manage` |

The footer design screen `/admin/website-setup/footer` is included because the
footer redesign and the social API forms were part of the same request.

## What changed

### One shared page header

`resources/views/backEnd/components/page-header.blade.php` is registered as
`admin.page-header` and is now the single heading block for every swept screen.
It renders the title, an optional short subtitle, and the page actions on the
right. Verbose explanatory subtitles were removed.

- `resources/views/backEnd/analytics/index.blade.php`: the "Division heat grid
  — tile intensity is proportional to visitor share" copy and the long Geo-IP
  paragraph were removed; the empty state is one actionable line.
- `resources/views/backEnd/settings/report.blade.php`: the title prop no longer
  double-escapes `&` (`Report & Stock Settings` renders correctly).
- `resources/views/backEnd/reports/analytics/coupon.blade.php`: the technical
  subtitle under "Discount by coupon" is now plain language.

### Buttons

Legacy `href class="btn btn-outline-secondary btn-square waves-effect"` anchors
were replaced with `x-admin.button` while keeping the icon and label:

- `permissions/create`: header `Manage` action.
- `childcategory/index`: `Delete Selected` and `Create Childcategory`.
- `childcategory/create` and `childcategory/edit`: the `Back to Manage`
  anchor from the request.
- `website-setup/footer`: content, links and social-icon actions.

No `btn-outline-secondary btn-square waves-effect` anchor remains in the nine
swept blades.

### Pagination

`public/admin/assets/js/admin-datatable.js` now uses:

- `lengthMenu: [[20, 40, 30], [20, 40, 30]]` — the rows-per-page choices.
- `dom` with the length selector in a 4-column block on the far left and the
  numbered pager in an 8-column `justify-content-end` block on the right.
- `language.lengthMenu: '_MENU_'` and `language.info: ''`, so no
  "entries per page" label is printed.

`ChildcategoryController@index` now paginates (`per_page` = 20 default, 40 or
30, invalid values fall back to 20) and `childcategory/index.blade.php` renders
the same layout server-side: a `per_page` select on the left and the Bootstrap
5 numbered pager on the right. Before this it loaded every row with `get()` and
had no pager.

### Footer and social API forms

- `website-setup/footer.blade.php` uses the shared header with a one-line
  subtitle; its action buttons are canonical; the payment, copyright, location,
  phone and email blocks keep the card layout.
- `social-events/index.blade.php` marks the tracking card with
  `data-social-api-form`; the Facebook, TikTok and Google fields, the
  server-side/conversion switches and Save Settings sit in one card.

### Broken report page

`/admin/reports/coupons` returned HTTP 500 because
`App\Services\Admin\ReportPeriodComparer` was referenced by four controllers but
did not exist, and `backEnd.reports.partials.period-delta` was missing.

- Added `app/Services/Admin/ReportPeriodComparer.php`: builds the previous
  window of the same length and the percentage delta per scalar KPI; a zero
  previous value stays `null` so the badge says "no previous period".
- Added `resources/views/backEnd/reports/partials/period-delta.blade.php`.
- All nine URLs now answer HTTP 200.

### Assets

The admin layout and its partials reference no external stylesheet or script.
The browser run recorded `external=none` for all nine pages at both viewports.

## Verification

```bash
php artisan optimize:clear
php artisan view:cache
python3 scripts/check-admin-sweep-http.py      # SWEEP_HTTP_OK
python3 scripts/check-admin-blade-balance.py   # ADMIN_LAYOUT_FORMS_OK
python3 scripts/check-admin-sweep-subtitles.py # SUBTITLE_SWEEP_OK
python3 scripts/admin_canonical_scan.py --sweep # SWEEP_SCAN_OK
bash scripts/check-admin-sweep.sh              # ZC_ADMIN_SWEEP_OK
```

Measured results:

- All nine URLs: HTTP 200 through an authenticated session.
- Desktop and mobile: 0 px document overflow on every page.
- Browser audit: 0 external hosts on every admin page.
- The Laravel debug toolbar is a dev-only overlay and is hidden before each
  screenshot; it is not part of the audited UI.

## Screenshots

Directory: `storage/app/admin-ui-audit/sweep/`.

- `social-events-desktop.png`, `social-events-mobile.png`
- `sms-create-desktop.png`, `sms-create-mobile.png`
- `shipping-verification-desktop.png`, `shipping-verification-mobile.png`
- `reports-settings-desktop.png`, `reports-settings-mobile.png`
- `reports-coupons-desktop.png`, `reports-coupons-mobile.png`
- `permissions-create-desktop.png`, `permissions-create-mobile.png`
- `website-setup-seo-desktop.png`, `website-setup-seo-mobile.png`
- `homepage-settings-desktop.png`, `homepage-settings-mobile.png`
- `childcategories-manage-desktop.png`, `childcategories-manage-mobile.png`
- `website-setup-footer-desktop.png`, `website-setup-footer-mobile.png`
- `report.json`: HTTP status, overflow, header presence, pagination geometry and
  external hosts per page.

## Known boundary

The standalone admin login screen (`resources/views/auth/login.blade.php`) is a
separate template that still loads Bootstrap, Font Awesome and SweetAlert2 from
CDNs. It does not extend `backEnd.layouts.app`, so it is outside this sweep and
was not changed.
