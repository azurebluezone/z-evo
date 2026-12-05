#!/usr/bin/env python3
"""One-shot sweep of the legacy admin page-title blocks.

The admin had ~20 blades carrying the old `page-title-box` header in two
shapes: a duplicated block sitting under an already-canonical card header, or
a standalone block that was the only header. This script:

  * removes the block when a canonical header already exists above it, and
  * replaces it with the canonical card header when it is the only header.

Title, actions and existing canonical titles are read from the blade; no new
copy is invented beyond the subtitle map below, which is written once here.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VIEWS = ROOT / "resources" / "views" / "backEnd"

SUBTITLES = {
    "General Setting Create": "Store identity, logos and the contact defaults used across the admin.",
    "General Setting Update": "Store identity, logos and the contact defaults used across the admin.",
    "Page Edit": "Edit the page title, content and publish state.",
    "Contact Create": "Hotline, email and address shown to customers.",
    "Contact Edit": "Hotline, email and address shown to customers.",
    "Homepage Collection Create": "Curate a product collection for the storefront home page.",
    "Homepage Collection Edit": "Curate a product collection for the storefront home page.",
    "Social Media Create": "Link, icon and status for a social profile.",
    "Social Media Edit": "Link, icon and status for a social profile.",
    "Tag Manager Create": "Container snippet injected into the storefront head.",
    "Tag Manager Edit": "Container snippet injected into the storefront head.",
    "Pixels Create": "Tracking pixel code and where it loads.",
    "Pixels Edit": "Tracking pixel code and where it loads.",
    "Roles Create": "What this role can do, grouped by permission.",
    "Roles Edit": "What this role can do, grouped by permission.",
    "Roles Show": "What this role can do, grouped by permission.",
    "Permissions Create": "Permission names and the roles that use them.",
    "Permissions Edit": "Permission names and the roles that use them.",
    "Permissions Show": "Permissions granted to this role.",
    "Add Product": "Add a product and its media to the catalogue.",
    "Order Board": "Drag orders between status columns; the database is the truth.",
    "SMS Gateway": "The SMS provider used for order and OTP messages.",
    "Facebook Server-Side Tracking Configuration": "Pixel, Conversion API token and event settings.",
}

BLOCK_RE = re.compile(
    r"[ \t]*<!-- start page title -->.*?<!-- end page title -->[ \t]*\n?",
    re.S,
)
TITLE_RE = re.compile(r"<h4[^>]*>(.*?)</h4>", re.S)
RIGHT_RE = re.compile(r"<div class=\"page-title-right[^\"]*\">(.*?)</div>", re.S)
CANON_TITLE_RE = re.compile(r"<h5 class=\"mb-0 text-uppercase fw-bold\">(.*?)</h5>", re.S)


def clean(text: str) -> str:
    return re.sub(r"\s+", " ", text).strip()


def canonical_header(title: str, subtitle: str, actions: str) -> str:
    action_block = ""
    if actions:
        action_block = (
            '            <div class="d-flex flex-wrap align-items-center gap-2">\n'
            f"{actions}\n"
            "            </div>\n"
        )

    return (
        '    <div class="card rounded-0 mb-4">\n'
        '        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white border-bottom py-3">\n'
        "            <div>\n"
        f'                <h5 class="mb-0 text-uppercase fw-bold">{title}</h5>\n'
        f'                <div class="text-muted small mt-1" data-admin-subtitle>{subtitle}</div>\n'
        "            </div>\n"
        f"{action_block}"
        "        </div>\n"
        "    </div>\n"
    )


def convert_actions(raw: str) -> str:
    if not raw:
        return ""
    if "<ol" in raw or "breadcrumb" in raw:
        return ""
    raw = re.sub(r"\brounded-pill\b", "btn-square", raw)
    raw = raw.replace('class="btn btn-primary btn-square"', 'class="btn btn-outline-secondary btn-square"')
    return raw.strip()


def ensure_subtitle(content: str, title: str) -> str:
    """Insert a subtitle under the first canonical header title when missing."""
    match = CANON_TITLE_RE.search(content)
    if not match:
        return content
    if "data-admin-subtitle" in content:
        return content
    subtitle = SUBTITLES.get(clean(title))
    if not subtitle:
        return content
    insert_at = match.end()
    line_end = content.find("\n", insert_at)
    if line_end == -1:
        return content
    indent = re.match(r"[ \t]*", content[content.rfind("\n", 0, match.start()) + 1:]).group(0)
    block = (
        f"\n{indent}<div class=\"text-muted small mt-1\" data-admin-subtitle>{subtitle}</div>"
    )
    return content[:line_end] + block + content[line_end:]


def main() -> int:
    changed = []

    for path in sorted(VIEWS.rglob("*.blade.php")):
        content = path.read_text(encoding="utf-8")
        if "<!-- start page title -->" not in content:
            continue

        block_match = BLOCK_RE.search(content)
        if not block_match:
            print(f"SKIP (no clean block): {path}")
            continue

        block = block_match.group(0)
        title_match = TITLE_RE.search(block)
        title = clean(title_match.group(1)) if title_match else ""

        before = content[: block_match.start()]
        after = content[block_match.end():]

        has_canonical = CANON_TITLE_RE.search(before) is not None

        if has_canonical:
            new_content = before + after
            # Make sure the header that stays carries a subtitle.
            canon_title_match = CANON_TITLE_RE.search(before)
            canon_title = clean(canon_title_match.group(1)) if canon_title_match else title
            new_content = ensure_subtitle(new_content, canon_title)
            action = "removed duplicate block"
        else:
            right_match = RIGHT_RE.search(block)
            actions = convert_actions(right_match.group(1)) if right_match else ""
            subtitle = SUBTITLES.get(title, "")
            replacement = canonical_header(title, subtitle, actions)
            new_content = before + replacement + after.lstrip("\n")
            action = "replaced standalone block"

        if new_content != content:
            path.write_text(new_content, encoding="utf-8")
            changed.append((path.relative_to(ROOT), action, title))

    for path, action, title in changed:
        print(f"{action}: {path} [{title}]")

    print(f"CHANGED={len(changed)}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
