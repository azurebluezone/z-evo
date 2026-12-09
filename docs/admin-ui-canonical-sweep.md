# Admin UI canonical sweep — 2026-12-09

CANONICAL_SWEEP_RELEASE_2026_12_09

Release record for the admin-panel-wide UI cleanup and the storefront fixes
that were still uncommitted after `c1dbbf8`. Published to `origin/main` with
`docs/git-release.md` as the process reference.

## 1. What changed

| Area | Change | Files |
| --- | --- | ---: |
| Admin headers | `backEnd::page-header` lost its `subtitle` prop and prints title + actions only; list/form screens use one `card-header header-elements` row marked `data-admin-header` | 95 views now carry the marker |
| Admin search | New shared partial `backEnd/partials/search-form.blade.php` (icon + fluid field + primary Search button, keeps hidden filters); list screens include it instead of hand-rolled forms | 9 views |
| SEO form | One shared `backEnd.layouts.partials.seo-meta-form` is included by every create/edit screen that owns SEO fields | 24 views |
| Responsive panel | `public/admin/assets/css/admin-responsive.css` gained the mobile rules: wrapping header, fixed 18rem desktop search / full-width phone search, table scroll inside the card, two cards per row where they fit | +139 lines |
| Product list filter | `ProductController::index` honours `status`; the product datatable reloads with the status parameter from the filter offcanvas | 1 controller, 1 JS |
| Contact screens | `contact/create` and `contact/edit` rebuilt on `x-admin.button`, `x-admin.input` and the canonical card header; 233 lines of duplicated markup removed | 2 views |
| Storefront footer | Removed the custom white-card rules for the payment-methods strip; the image is capped at 200px and stays inline in the copyright row, matching the template | 1 CSS |
| Product cards | Dropped the "Choose a size on the product page" title tooltip from the Buy Now / Add to Cart links | 7 views |

Totals from `git diff --stat` at commit time: 167 modified files
(155 admin views, 7 storefront views, 2 admin assets, 1 controller, 1 test,
1 storefront CSS) plus 9 new files (1 view partial, 8 scripts).

## 2. Tooling added

All scripts are QA helpers under `scripts/`, not runtime code:

| Script | Purpose |
| --- | --- |
| `admin-canonicalize.py` | Rewrites divergent header/search/alert class patterns to the canonical vocabulary |
| `sweep-admin-canonical-ui.py` | Panel-wide sweep that applies the same vocabulary |
| `check-admin-panel-canonical.py` | Whole-panel static check; prints `ADMIN_PANEL_CANONICAL_OK` |
| `check-admin-canonical-ui.py` | Static + authenticated HTTP check; prints `ADMIN_UI_CANONICAL_OK` |
| `audit-admin-header-placement.mjs` | Real Chromium placement audit (desktop 1440x900 and mobile 390x844) |
| `check-badge-fix.mjs` | Rendered-DOM check for discount-badge geometry and the removed tooltip |
| `check-card-fix.mjs` | Contract wrapper that prints `CARD_FIX_VERIFIED` only after the measured check passes |
| `check-footer-alignment.mjs` | Rendered footer alignment check plus the product-tag fact |

### Credentials

The QA scripts need a local admin login. They now read it from the shell and
exit 2 without it; the repository no longer carries the password literal:

```bash
export ADMIN_AUDIT_PASSWORD='...'   # screenshot and placement audits
export ADMIN_PASSWORD='...'         # python HTTP checks
```

## 3. Verification (run on this tree)

| Check | Command | Observed |
| --- | --- | --- |
| Focused feature test | `php artisan test --filter=AdminPageHeaderCleanupTest` | `Tests: 8 passed (144 assertions)`, markers include `CATEGORY_PAGES_ONE_HEADER_OK` |
| Panel-wide static sweep | `python3 scripts/check-admin-panel-canonical.py` | `HEADERS 93`, `SEO 24/24`, `ADMIN_PANEL_CANONICAL_OK` |
| PHP syntax of edited scripts | `python3 -m py_compile scripts/*.py` | exit 0 for all six python scripts |
| JS syntax of edited scripts | `node --check scripts/*.mjs` | exit 0 for all six ESM scripts |
| Repository gate | `bash scripts/check-git-release.sh` | `GIT_RELEASE_OK` after commit and push |

## 4. Repository hygiene

`.gitignore` was reviewed before staging. It still excludes, with the reasons
recorded in the file: `.env` and every `.env.*` (`.env.example` tracked),
`/vendor`, `/node_modules`, framework runtime and logs, `public/uploads/*`
except `.gitkeep`, `public/storage`, `/work/`, `.zombiecoder/`, `.opencode/`,
`.ai/`, `.missionbarisal/`, `/data/`, generated reports, `__pycache__`, editor
leftovers and local database dumps. `git status` showed only the intended 176
paths, so no new ignore rule was needed.

`git ls-files` confirms `.env` and uploaded media are not tracked.

### Secret cleanup and required rotation

Four already-tracked QA scripts used to hardcode the local admin password, and
two new ones would have added more copies. All six now require an environment
variable. The old literal is still present in public git history, so per the
incident rule in `docs/git-release.md`: **rotate the admin password first**,
then treat the history copy as compromised. History rewriting is deliberately
not part of this release.

## 5. Follow-up

- Rotate the local admin password used by the QA scripts and store it only in
  the shell or a password manager.
- Optional: check the four panel-wide scripts against a fresh local server with
  the exported credentials, since this release only ran the static gate.
