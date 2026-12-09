#!/usr/bin/env python3
"""
Authenticated HTTP check for the admin UI sweep (contract gc-mx9v0ptx).

Logs in through the real /admin/login form, then requests the nine audited
pages and asserts the rendered markers. Login redirects are not followed:
APP_URL may point at the public host while the local server answers on
127.0.0.1.

Exit 0 and print SWEEP_HTTP_OK only when every page answers 200, carries its
expected title/feature, and no swept page renders the removed verbose copy.
"""
from __future__ import annotations

import http.cookiejar
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:8000"
EMAIL = "admin@gmail.com"
PASSWORD = os.environ.get("ADMIN_PASSWORD")

if not PASSWORD:
    print("ADMIN_PASSWORD is required for the HTTP check; export it in the shell.", file=sys.stderr)
    sys.exit(2)
UA = "zombiecoder-admin-sweep/1.0"

FORBIDDEN = (
    "Division heat grid",
    "tile intensity is proportional",
    "No geo data resolved for this range yet",
    "entries per page",
)

PAGES = (
    ("social-events", "/admin/social-events", ("Social Media", "data-social-api-form")),
    ("sms-create", "/admin/sms/create", ("Add SMS Gateway", "All Gateways")),
    ("shipping-verification", "/admin/shipping/verification", ("Shipping Verification", "Order Number")),
    ("reports-settings", "/admin/reports/settings", ("Report &amp; Stock Settings", "Stock logic")),
    ("reports-coupons", "/admin/reports/coupons", ("Coupon Impact Report",)),
    ("permissions-create", "/admin/permissions/create", ("Permissions Create", "Name")),
    ("website-setup-seo", "/admin/website-setup/seo", ("Website SEO", "SEO Meta Tags")),
    ("homepage-settings", "/admin/homepage/settings", ("Home Settings", "Hero Section")),
    ("childcategories-manage", "/admin/childcategories/manage", ("Manage Childcategories", "Create Childcategory")),
)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def make_opener():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(jar), NoRedirect()
    )


def request(op, path, data=None, timeout=60):
    req = urllib.request.Request(BASE + path, data=data, headers={"User-Agent": UA})
    if data is not None:
        req.add_header("Content-Type", "application/x-www-form-urlencoded")
    try:
        with op.open(req, timeout=timeout) as response:
            return response.status, response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode("utf-8", "replace")


def login(op):
    status, html = request(op, "/admin/login")
    if status != 200:
        raise SystemExit(f"LOGIN_PAGE_FAILED status={status}")

    match = re.search(r'name="_token"\s+value="([^"]+)"', html) \
        or re.search(r'value="([^"]+)"\s+name="_token"', html)
    if not match:
        raise SystemExit("LOGIN_CSRF_TOKEN_MISSING")

    payload = urllib.parse.urlencode({
        "_token": match.group(1),
        "email": EMAIL,
        "password": PASSWORD,
        "remember": "1",
    }).encode()

    status, _ = request(op, "/admin/login", data=payload, timeout=30)
    if status not in (200, 302):
        raise SystemExit(f"LOGIN_FAILED status={status}")


def main():
    op = make_opener()
    login(op)

    for label, path, needles in PAGES:
        status, body = request(op, path)
        if status != 200:
            raise SystemExit(f"{label}_STATUS_{status}")
        for needle in needles:
            if needle not in body:
                raise SystemExit(f"{label}_MISSING:{needle}")
        for needle in FORBIDDEN:
            if needle in body:
                raise SystemExit(f"{label}_FORBIDDEN:{needle}")
        print(f"  {label}: {status} OK")

    print("SWEEP_HTTP_OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
