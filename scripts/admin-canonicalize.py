#!/usr/bin/env python3
"""
Admin canonical class sweep (whole panel, not per page).

The vocabulary comes from work/db and is already compiled into
public/admin/assets/vendor/css/core.css:

    .card-header.header-elements      flex, wrap, centred, full width
    .card-header-elements             right-aligned action cluster
    .card-title-elements              title cluster

Rules, applied to every resources/views/backEnd/**/*.blade.php:

  HEADER     a card header carrying the one-off
             "bg-white border-bottom py-3" utility stack becomes
             "card-header header-elements" and keeps data-admin-header.
  ACTIONS    the first d-flex wrapper inside that header becomes
             "card-header-elements ms-auto".
  TITLE      text-uppercase fw-bold becomes fw-semibold (no uppercase
             shouting inside the admin).
  PAGE CARD  a top card that only holds a title and a back link (plus an
             optional submit button wired to a form) is removed; the submit
             button moves to a bottom action bar so the screen still saves.
  SEO        every seo-meta-form include is wrapped in the one
             collapse-card "SEO Meta Tags" component.
  SEARCH     one-off search classes are dropped so the shared
             backEnd/partials/search-form.blade.php owns the size.

Run:
    python3 scripts/admin-canonicalize.py            # apply
    python3 scripts/admin-canonicalize.py --check    # report only
"""
from __future__ import annotations

import argparse
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "resources" / "views" / "backEnd"

HEADER_DIV_RE = re.compile(r"<div\b([^>]*)>")
CLASS_ATTR_RE = re.compile(r'class="([^"]*)"')
DJUST_RE = re.compile(r'<div class="(d-flex[^"]*)">')
SEO_INCLUDE = "@include('backEnd.layouts.partials.seo-meta-form')"
SEO_WRAPPER_MARK = "SEO Meta Tags"

PAGE_CARD_RE = re.compile(
    r'[ \t]*<div class="card rounded-0 mb-4">\s*'
    r'<div[^>]*class="card-header header-elements"[^>]*>\s*'
    r'<h5 class="mb-0(?: me-2)?">(?P<title>[^<]+)</h5>\s*'
    r'<div class="card-header-elements ms-auto">\s*'
    r'(?P<actions>.*?)'
    r'</div>\s*</div>\s*</div>[ \t]*\n',
    re.S,
)

# A header action slot must never carry the page header marker.
ACTION_LEAK = '<div data-admin-header class="card-header-elements'
ACTION_FIX = '<div class="card-header-elements'


def rewrite_headers(text: str) -> str:
    text = text.replace(ACTION_LEAK, ACTION_FIX)
    lines = text.splitlines(keepends=True)
    for index, line in enumerate(lines):
        match = HEADER_DIV_RE.search(line)
        if not match:
            continue
        attrs = match.group(1)
        class_match = CLASS_ATTR_RE.search(attrs)
        if not class_match:
            continue
        classes = class_match.group(1).split()
        if "card-header" not in classes or "card-header-elements" in classes:
            continue
        one_off = "bg-white" in classes or "py-3" in classes
        if "header-elements" not in classes and not one_off:
            continue

        new_attrs = CLASS_ATTR_RE.sub(
            'class="card-header header-elements"', attrs, count=1
        )
        if "data-admin-header" in new_attrs:
            new_attrs = new_attrs.replace("data-admin-header", "").strip()
        new_attrs = (new_attrs + " data-admin-header").strip()

        head = line[: match.start()]
        tail = line[match.end() :]
        lines[index] = f"{head}<div {new_attrs}>{tail}"

        # First d-flex wrapper directly below a page header is the action slot.
        for lookahead in range(index + 1, min(index + 8, len(lines))):
            if DJUST_RE.search(lines[lookahead]):
                lines[lookahead] = DJUST_RE.sub(
                    '<div class="card-header-elements ms-auto">', lines[lookahead], count=1
                )
                break
    return "".join(lines)


def rewrite_titles(text: str) -> str:
    text = text.replace('class="mb-0 text-uppercase fw-bold"', 'class="mb-0 me-2"')
    text = text.replace('class="text-uppercase fw-bold"', 'class="fw-semibold"')
    text = text.replace('class="text-uppercase fw-bold mb-3"', 'class="fw-semibold mb-3"')
    text = text.replace('text-uppercase fw-bold', 'fw-semibold')
    return text


def remove_page_card(text: str, submit_seen: list[str]) -> str:
    elements = re.compile(r"<(a|button|x-admin\.button)\b.*?</\1>", re.S)

    def only_back_and_submit(actions: str) -> bool:
        for element in elements.finditer(actions):
            block = element.group(0)
            if "ri-arrow-left-line" in block:
                continue
            if 'type="submit"' in block or 'form="' in block:
                continue
            return False
        return True

    def repl(match: re.Match[str]) -> str:
        actions = match.group("actions")
        # Only a title + back link (+ optional submit wired to a form) qualifies.
        if "ri-arrow-left-line" not in actions:
            return match.group(0)
        if any(marker in actions for marker in ("<form", "<input", "<select", "data-admin-search")):
            return match.group(0)
        if not only_back_and_submit(actions):
            return match.group(0)
        submit = re.search(r'type="submit"[^>]*form="([^"]+)"', actions)
        if not submit:
            submit = re.search(r'form="([^"]+)"[^>]*type="submit"', actions)
        if submit:
            submit_seen.append(submit.group(1))
        return ""

    removed = PAGE_CARD_RE.sub(repl, text)
    for form_id in submit_seen:
        bar = (
            '        <div class="d-flex justify-content-end gap-2 mb-4">\n'
            '          <x-admin.button variant="primary" shape="square" ripple="true"'
            f' type="submit" form="{form_id}">\n'
            '            <i class="ri ri-save-line me-1"></i> Save\n'
            '          </x-admin.button>\n'
            '        </div>\n'
        )
        closing = f"</form>"
        if bar.strip() not in removed and closing in removed:
            removed = removed.replace(closing, bar + "      " + closing, 1)
    return removed


def wrap_seo(text: str) -> str:
    if SEO_INCLUDE not in text:
        return text
    if SEO_WRAPPER_MARK in text:
        return text
    wrapper = (
        "            @component('backEnd.layouts.partials.collapse-card',"
        " ['title' => 'SEO Meta Tags', 'collapseId' => 'seoMetaCollapse',"
        " 'toggleText' => 'SEO'])\n"
        f"                {SEO_INCLUDE}\n"
        "            @endcomponent"
    )
    return text.replace(SEO_INCLUDE, wrapper, 1)


def drop_one_off_search(text: str) -> str:
    text = text.replace(" inventory-search", "")
    text = text.replace('class="inventory-toolbar"', 'class="admin-search-form"')
    return text


def transform(text: str) -> str:
    submit_seen: list[str] = []
    text = rewrite_headers(text)
    text = rewrite_titles(text)
    text = drop_one_off_search(text)
    text = wrap_seo(text)
    text = remove_page_card(text, submit_seen)
    return text


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()

    changed: list[Path] = []
    for path in sorted(BACKEND.rglob("*.blade.php")):
        original = path.read_text(encoding="utf-8")
        updated = transform(original)
        if updated != original:
            changed.append(path)
            if not args.check:
                path.write_text(updated, encoding="utf-8")

    for path in changed:
        print(path.relative_to(ROOT))
    print(f"files changed: {len(changed)}")
    if args.check and changed:
        return 1
    print("ADMIN_CANONICALIZE_OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
