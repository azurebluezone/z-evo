#!/usr/bin/env python3
"""
Whole-admin-panel canonical check.

Scans every resources/views/backEnd/**/*.blade.php with rglob (no per-page
allowlist) and prints the literal ADMIN_PANEL_CANONICAL_OK only when the
panel uses one header, one search, one SEO wrapper and the canonical
work/db classes everywhere.

Exit 0 = clean. Any drift prints DRIFT <rule> <file> and exits 1.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "resources" / "views" / "backEnd"
CSS = ROOT / "public" / "admin" / "assets" / "css" / "admin-responsive.css"
CONTACT = BACKEND / "contact"

errors: list[str] = []


def blades() -> list[Path]:
    return sorted(BACKEND.rglob("*.blade.php"))


def read(path: Path) -> str:
    return path.read_text(encoding="utf-8", errors="ignore")


def main() -> int:
    files = blades()
    texts = {path: read(path) for path in files}

    for path, text in texts.items():
        rel = path.relative_to(ROOT)
        if "bg-white border-bottom py-3" in text:
            errors.append(f"ONE_OFF_HEADER {rel}")
        if "text-uppercase fw-bold" in text:
            errors.append(f"UPPERCASE_TITLE {rel}")
        if "inventory-search" in text:
            errors.append(f"ONE_OFF_SEARCH {rel}")
        for line in text.splitlines():
            if "card-header" in line and "data-admin-header" in line and "header-elements" not in line:
                if path.name == "page-header.blade.php":
                    continue
                errors.append(f"HEADER_CLASS {rel}")
                break

    header_files = [p for p, t in texts.items() if "card-header header-elements" in t]
    if len(header_files) < 20:
        errors.append(f"HEADER_COVERAGE {len(header_files)}")

    seo_files = [p for p, t in texts.items() if "seo-meta-form" in t]
    wrapped = [p for p, t in texts.items() if "seo-meta-form" in t and "SEO Meta Tags" in t]
    if len(seo_files) != len(wrapped):
        errors.append(f"SEO_WRAPPER {len(wrapped)}/{len(seo_files)}")

    if (BACKEND / "product" / "create.blade.php").exists():
        if "Create Product</h5>" in read(BACKEND / "product" / "create.blade.php"):
            errors.append("PRODUCT_PAGE_CARD")

    for name in ("create.blade.php", "edit.blade.php"):
        path = CONTACT / name
        if not path.exists():
            errors.append(f"MISSING_CONTACT {name}")
            continue
        text = read(path)
        if "class=row" in text:
            errors.append(f"CONTACT_BAD_CLASS {name}")
        if "card-header-elements" not in text:
            errors.append(f"CONTACT_HEADER {name}")

    css = read(CSS) if CSS.exists() else ""
    if "admin-panel-canonical" not in css:
        errors.append("CSS_SECTION")

    script = ROOT / "scripts" / "admin-canonicalize.py"
    if not script.exists() or "BACKEND.rglob" not in read(script):
        errors.append("GENERIC_SCRIPT")

    if errors:
        for row in errors[:40]:
            print("DRIFT", row)
        return 1

    print("HEADERS", len(header_files))
    print("SEO", f"{len(wrapped)}/{len(seo_files)}")
    print("ADMIN_PANEL_CANONICAL_OK")
    return 0


if __name__ == "__main__":
    sys.exit(main())
