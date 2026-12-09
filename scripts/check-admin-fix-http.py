#!/usr/bin/env python3
"""
Authenticated HTTP check for the admin UI fix.

Logs in through the real /admin/login form (CSRF token + session cookie), then
requests the three audited pages and asserts their rendered markers. The login
redirect is deliberately not followed: APP_URL may point elsewhere while the
local server answers on 127.0.0.1.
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
UA = "zombiecoder-admin-audit/1.0"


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


def expect(label, body, needles=(), forbidden=(), status=200, actual=200):
    if actual != status:
        raise SystemExit(f"{label}_STATUS_{actual}")
    for needle in needles:
        if needle not in body:
            raise SystemExit(f"{label}_MISSING:{needle}")
    for needle in forbidden:
        if needle in body:
            raise SystemExit(f"{label}_FORBIDDEN:{needle}")
    print(f"  {label}: {actual} OK")


def main():
    op = make_opener()
    login(op)

    status, body = request(op, "/admin/sms")
    expect("sms-index", body, needles=("SMS",), forbidden=('name="email"',), actual=status)

    status, body = request(op, "/admin/sms/create")
    expect(
        "sms-create",
        body,
        needles=("All Gateways", "btn-outline-secondary btn-square waves-effect"),
        actual=status,
    )

    status, body = request(op, "/admin/courier/fraud-checker")
    expect(
        "fraud-checker",
        body,
        needles=("Fraud checker", "data-admin-subtitle", "data-fraud-busy", "Search a number"),
        actual=status,
    )

    status, body = request(op, "/admin/courier/fraud-checker?phone=%2B8801712345678")
    expect(
        "fraud-checker-search",
        body,
        needles=("Fraud checker",),
        forbidden=("URI must include a scheme and host",),
        actual=status,
    )

    status, body = request(op, "/admin/courier/dashboard")
    expect(
        "courier-dashboard",
        body,
        needles=("Courier Dashboard",),
        forbidden=(
            "Live courier balance and counters",
            "URI must include a scheme and host",
            "base_uri",
        ),
        actual=status,
    )

    print("HTTP_PAGES_OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
