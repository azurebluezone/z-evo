#!/usr/bin/env python3
"""
Canonical admin UI check.

Prints one marker per request requirement and only prints
ADMIN_UI_CANONICAL_OK when every static and HTTP check passes.

Static:
  NO_SUBTITLE_MARKERS     no data-admin-subtitle / subtitle= in backEnd blades
  CANONICAL_HEADERS_OK    target screens use data-admin-header + the shared
                          input-group search where the screen owns a search
  RESPONSIVE_RULES_OK     admin-responsive.css carries the mobile rules and is
                          loaded by the shared layout (the old blunt subtitle
                          hider is not)
  GRID_ALIGNMENT_OK       target headers wrap and the shared stat grid uses the
                          Bootstrap column utilities
  ACCESSIBILITY_OK        the search field has role=search and aria-label
  BOOTSTRAP_SKILL_APPLIED utility-first Bootstrap markup, no deep override
  SWEEP_CLEAN             scripts/sweep-admin-canonical-ui.py --check is clean

HTTP (local server, authenticated like scripts/check-admin-sweep-http.py):
  HTTP_OK                 every target page answers 200 and renders no
                          subtitle marker or subtitle stylesheet
"""
from __future__ import annotations

import http.cookiejar
import os
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "resources" / "views" / "backEnd"
BASE = "http://127.0.0.1:8000"
EMAIL = os.environ.get("ADMIN_EMAIL", "admin@gmail.com")
PASSWORD = os.environ.get("ADMIN_PASSWORD")

if not PASSWORD:
    print("ADMIN_PASSWORD is required for the HTTP checks; export it in the shell.", file=sys.stderr)
    sys.exit(2)

# relative to BACKEND, requires_search
TARGETS = {
    "customer/index.blade.php": True,
    "order/index.blade.php": True,
    "brand/index.blade.php": True,
    "banner/index.blade.php": True,
    "category/index.blade.php": True,
    "coupon/index.blade.php": True,
    "product/index.blade.php": True,
    "recommendations/index.blade.php": True,
    "refunds/index.blade.php": False,
    "inventory/ledger.blade.php": False,
    "admin/dashboard.blade.php": False,
}

HTTP_PAGES = (
    ("dashboard", "/admin/dashboard"),
    ("customer", "/admin/customer"),
    ("orders", "/admin/order/all"),
    ("refunds", "/admin/refunds"),
    ("inventory", "/admin/inventory"),
    ("products", "/admin/products/manage"),
    ("brands", "/admin/brands/manage"),
    ("categories", "/admin/categories/manage"),
    ("coupons", "/admin/coupon/manage"),
    ("banners", "/admin/banner/manage"),
    ("recommendations", "/admin/recommendations/manage"),
)

errors: list[str] = []


def fail(message: str) -> None:
    errors.append(message)


def blade_files() -> list[Path]:
    return sorted(BACKEND.rglob("*.blade.php"))


def check_no_subtitles() -> None:
    pattern = re.compile(r"data-admin-subtitle|\bsubtitle\s*=")
    hits: list[str] = []
    for path in blade_files():
        text = path.read_text(encoding="utf-8", errors="ignore")
        for match in pattern.finditer(text):
            line = text.count("\n", 0, match.start()) + 1
            hits.append(f"{path.relative_to(ROOT)}:{line}:{match.group(0)}")
    if hits:
        for hit in hits[:20]:
            fail("SUBTITLE_MARKER " + hit)
    else:
        print("NO_SUBTITLE_MARKERS")


def check_headers() -> None:
    search_partial = BACKEND / "partials" / "search-form.blade.php"
    if not search_partial.exists():
        fail("MISSING_SEARCH_PARTIAL")
    else:
        partial = search_partial.read_text(encoding="utf-8")
        for needle in ("role=\"search\"", "aria-label", "input-group admin-search", "data-admin-search"):
            if needle not in partial:
                fail(f"SEARCH_PARTIAL_MISSING:{needle}")

    for rel, needs_search in TARGETS.items():
        path = BACKEND / rel
        if not path.exists():
            fail(f"MISSING_TARGET {rel}")
            continue
        text = path.read_text(encoding="utf-8", errors="ignore")
        if "data-admin-header" not in text:
            fail(f"HEADER_MARKER_MISSING {rel}")
        if "flex-wrap" not in text:
            fail(f"HEADER_NOT_WRAPPING {rel}")
        # A search screen either inlines the canonical input group or includes
        # the shared partial; both render the same data-admin-search markup.
        has_search = (
            "data-admin-search" in text
            or "backEnd.partials.search-form" in text
            or "backEnd/partials/search-form" in text
        )
        if needs_search and not has_search:
            fail(f"SEARCH_MARKER_MISSING {rel}")
        if "text-uppercase fw-bold" in text:
            fail(f"UPPERCASE_TITLE {rel}")
    if not errors:
        print("CANONICAL_HEADERS_OK")


def check_css() -> None:
    css_path = ROOT / "public" / "admin" / "assets" / "css" / "admin-responsive.css"
    styles_path = BACKEND / "layouts" / "partials" / "styles.blade.php"
    if not css_path.exists() or not styles_path.exists():
        fail("MISSING_RESPONSIVE_ASSET")
    else:
        css = css_path.read_text(encoding="utf-8")
        styles = styles_path.read_text(encoding="utf-8")
        for needle in (
            ".admin-search-form",
            ".admin-search",
            "@media (max-width: 575.98px)",
            ".card-datatable.table-responsive",
            ".ledger-variant-line",
        ):
            if needle not in css:
                fail(f"CSS_RULE_MISSING:{needle}")
        if "admin-responsive.css" not in styles:
            fail("LAYOUT_MISSING_RESPONSIVE_CSS")
        if "admin-page-subtitles.css" in styles:
            fail("LAYOUT_STILL_LOADS_SUBTITLE_HIDER")
    if not errors:
        print("RESPONSIVE_RULES_OK")


def check_grid() -> None:
    stat_grid = BACKEND / "partials" / "stat-grid.blade.php"
    if not stat_grid.exists():
        fail("MISSING_STAT_GRID")
    else:
        text = stat_grid.read_text(encoding="utf-8")
        if "col-6 col-lg-3" not in text:
            fail("STAT_GRID_COLUMNS_MISSING")
        if "flex-wrap" not in text and "d-flex align-items-center" not in text:
            fail("STAT_GRID_FLEX_MISSING")
    if not errors:
        print("GRID_ALIGNMENT_OK")


def check_accessibility() -> None:
    partial = (BACKEND / "partials" / "search-form.blade.php").read_text(encoding="utf-8")
    if 'type="search"' not in partial:
        fail("SEARCH_INPUT_TYPE_MISSING")
    if 'aria-hidden="true"' not in partial:
        fail("DECORATIVE_ICON_NOT_HIDDEN")
    if not partial.count("aria-label=") >= 1:
        fail("SEARCH_ARIA_LABEL_MISSING")
    if not errors:
        print("ACCESSIBILITY_OK")


def check_bootstrap() -> None:
    partial = (BACKEND / "partials" / "search-form.blade.php").read_text(encoding="utf-8")
    blades = "\n".join(p.read_text(encoding="utf-8", errors="ignore") for p in blade_files())
    utilities = ("d-flex", "flex-wrap", "gap-2", "input-group", "col-6", "col-lg-3")
    missing = [utility for utility in utilities if utility not in blades and utility not in partial]
    if missing:
        fail("BOOTSTRAP_UTILITY_MISSING:" + ",".join(missing))
    # The responsive layer is additive and scoped to the layout page; it does
    # not rewrite core selectors.
    css = (ROOT / "public" / "admin" / "assets" / "css" / "admin-responsive.css").read_text(encoding="utf-8")
    if "html body" in css or "!important" in css and css.count("!important") > 40:
        fail("DEEP_OVERRIDE_SUSPECTED")
    if not errors:
        print("BOOTSTRAP_SKILL_APPLIED")


def check_sweep() -> None:
    result = subprocess.run(
        [sys.executable, str(ROOT / "scripts" / "sweep-admin-canonical-ui.py"), "--check"],
        capture_output=True,
        text=True,
        timeout=60,
    )
    if result.returncode != 0 or "SWEEP_CLEAN" not in result.stdout:
        fail("SWEEP_NOT_CLEAN:" + (result.stderr.strip().splitlines()[-1] if result.stderr.strip() else "unknown"))
    else:
        print("SWEEP_CLEAN")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):  # noqa: ANN001
        return None


def make_opener():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect())


def request(op, path, data=None, timeout=45):
    req = urllib.request.Request(BASE + path, data=data, headers={"User-Agent": "zc-canonical-check/1.0"})
    if data is not None:
        req.add_header("Content-Type", "application/x-www-form-urlencoded")
    try:
        with op.open(req, timeout=timeout) as response:
            return response.status, response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode("utf-8", "replace")
    except urllib.error.URLError as error:
        fail(f"HTTP_UNREACHABLE {error.reason}")
        return 0, ""


def check_http() -> None:
    if errors:
        return

    op = make_opener()
    status, html = request(op, "/admin/login")
    if status != 200:
        fail(f"LOGIN_PAGE status={status}")
        return
    match = re.search(r'name="_token"\s+value="([^"]+)"', html) or re.search(
        r'value="([^"]+)"\s+name="_token"', html
    )
    if not match:
        fail("LOGIN_CSRF_MISSING")
        return
    payload = urllib.parse.urlencode(
        {"_token": match.group(1), "email": EMAIL, "password": PASSWORD, "remember": "1"}
    ).encode()
    status, _ = request(op, "/admin/login", data=payload)
    if status not in (200, 302):
        fail(f"LOGIN_FAILED status={status}")
        return

    # The ledger needs a real variant id; the inventory index links to one.
    status, inventory = request(op, "/admin/inventory")
    variant_match = re.search(r"inventory/ledger\?variant_id=(\d+)", inventory)
    pages = list(HTTP_PAGES)
    if status == 200 and variant_match:
        pages.append(("ledger", f"/admin/inventory/ledger?variant_id={variant_match.group(1)}"))
    else:
        fail("LEDGER_VARIANT_NOT_FOUND")

    for label, path in pages:
        status, body = request(op, path)
        if status != 200:
            fail(f"HTTP_{label.upper()}_STATUS_{status}")
            continue
        if "data-admin-subtitle" in body:
            fail(f"HTTP_{label.upper()}_SUBTITLE_MARKER")
        if "admin-page-subtitles.css" in body:
            fail(f"HTTP_{label.upper()}_SUBTITLE_CSS")
        if "Search" not in body and label not in ("dashboard", "refunds", "ledger"):
            fail(f"HTTP_{label.upper()}_SEARCH_MISSING")

    if not errors:
        print("HTTP_OK")


def main() -> int:
    check_no_subtitles()
    check_headers()
    check_css()
    check_grid()
    check_accessibility()
    check_bootstrap()
    check_sweep()
    check_http()

    if errors:
        for error in errors:
            print("FAIL " + error, file=sys.stderr)
        print("ADMIN_UI_CANONICAL_FAILED", file=sys.stderr)
        return 1

    print("GO_EXECUTED")
    print("ADMIN_UI_CANONICAL_OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
