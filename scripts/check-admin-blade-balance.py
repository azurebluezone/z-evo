#!/usr/bin/env python3
"""
Structural check for the nine swept admin pages plus the footer screen.

HTML balance is not enforced by Blade: a missing </div> still compiles and
only shows up as a shifted layout in the browser. This check therefore counts
the real tags in each file and verifies the invariants the sweep promises:

  * every <div> and <form> is closed
  * no stray lone "<" (a "<" followed by whitespace)
  * every form carries a CSRF token and no form is nested in another
  * every page extends the admin layout and opens the shared page header
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
FILES = (
    "resources/views/backEnd/social-events/index.blade.php",
    "resources/views/backEnd/sms/form.blade.php",
    "resources/views/backEnd/shipping/verification.blade.php",
    "resources/views/backEnd/settings/report.blade.php",
    "resources/views/backEnd/reports/analytics/coupon.blade.php",
    "resources/views/backEnd/permissions/create.blade.php",
    "resources/views/backEnd/website-setup/seo.blade.php",
    "resources/views/backEnd/homepage/settings.blade.php",
    "resources/views/backEnd/childcategory/index.blade.php",
    "resources/views/backEnd/website-setup/footer.blade.php",
)

BLADE_COMMENT_RE = re.compile(r"\{\{--.*?--\}\}", re.S)
SCRIPT_RE = re.compile(r"<script\b.*?</script>", re.S | re.I)
VERBATIM_RE = re.compile(r"@verbatim\b.*?@endverbatim", re.S)
DIV_OPEN_RE = re.compile(r"<div\b")
DIV_CLOSE_RE = re.compile(r"</div\s*>")
FORM_OPEN_RE = re.compile(r"<form\b", re.I)
FORM_CLOSE_RE = re.compile(r"</form\s*>", re.I)
FORM_BLOCK_RE = re.compile(r"<form\b.*?</form\s*>", re.S | re.I)
STRAY_LT_RE = re.compile(r"<(?=[ \t])")

problems: list[str] = []

for rel in FILES:
    path = ROOT / rel
    if not path.exists():
        problems.append(f"MISSING {rel}")
        continue

    text = path.read_text(encoding="utf-8", errors="ignore")
    text = BLADE_COMMENT_RE.sub("", text)
    text = SCRIPT_RE.sub("", text)
    text = VERBATIM_RE.sub("", text)

    opens, closes = len(DIV_OPEN_RE.findall(text)), len(DIV_CLOSE_RE.findall(text))
    if opens != closes:
        problems.append(f"DIV_UNBALANCED {rel} {opens}/{closes}")

    form_opens, form_closes = len(FORM_OPEN_RE.findall(text)), len(FORM_CLOSE_RE.findall(text))
    if form_opens != form_closes:
        problems.append(f"FORM_UNBALANCED {rel} {form_opens}/{form_closes}")

    stray = len(STRAY_LT_RE.findall(text))
    if stray:
        problems.append(f"STRAY_LT {rel} x{stray}")

    blocks = FORM_BLOCK_RE.findall(text)
    if len(blocks) != form_opens:
        problems.append(f"FORM_BLOCK_MISMATCH {rel} {len(blocks)}/{form_opens}")
    for index, block in enumerate(blocks, start=1):
        opening = block[: block.find(">") + 1]
        is_get = re.search(r'method\s*=\s*["\']?get\b', opening, re.I) is not None
        if not is_get and "@csrf" not in block and "_token" not in block:
            problems.append(f"FORM_CSRF_MISSING {rel} form#{index}")
        if len(FORM_OPEN_RE.findall(block)) > 1:
            problems.append(f"FORM_NESTED {rel} form#{index}")

    if "@extends('backEnd.layouts.app')" not in text:
        problems.append(f"LAYOUT_MISSING {rel}")
    if "x-admin.page-header" not in text:
        problems.append(f"PAGE_HEADER_MISSING {rel}")

if problems:
    for problem in problems:
        print(problem, file=sys.stderr)
    print("ADMIN_LAYOUT_FORMS_FAILED", file=sys.stderr)
    sys.exit(1)

print(f"checked {len(FILES)} blades: div/form balanced, CSRF present, layout + header present")
print("ADMIN_LAYOUT_FORMS_OK")
