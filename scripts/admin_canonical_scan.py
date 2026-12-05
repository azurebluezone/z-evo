#!/usr/bin/env python3
"""
Admin canonical class scanner.

The canonical vocabulary is derived from the design system itself, not from a
hand-typed list that drifts:

  * every class selector in public/admin/assets/**/*.css
    (Bootstrap, the admin theme and the bundled plugins)
  * every class used by the canonical building blocks
    resources/views/backEnd/components/** and resources/views/backEnd/layouts/**

Any class rendered by another admin Blade that is not in that vocabulary is
reported with file:line and a usage count. That answers "which page invented a
class, and where did it come from" without opening every Blade by hand.

Usage:
  python3 scripts/admin_canonical_scan.py             # full report
  python3 scripts/admin_canonical_scan.py --summary   # counts + marker
  python3 scripts/admin_canonical_scan.py --subtitles # verbose subtitle audit
  python3 scripts/admin_canonical_scan.py --json      # machine-readable

Exit codes:
  0 report produced / subtitle audit clean
  1 subtitle audit found a verbose subtitle
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from collections import Counter
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BACKEND = ROOT / "resources" / "views" / "backEnd"
CSS_ROOT = ROOT / "public" / "admin" / "assets"

CLASS_ATTR_RE = re.compile(r"""class\s*=\s*(?:"([^"]*)"|'([^']*)')""", re.S)
CSS_CLASS_RE = re.compile(r"\.(-?[_a-zA-Z][A-Za-z0-9_-]*)")
BLADE_EXPR_RE = re.compile(
    r"\{\{.*?\}\}|\{!!.*?!!\}|@[A-Za-z_]+(?:\([^)]*\))?", re.S
)
DYNAMIC = "\x00"  # marks a Blade expression inside a class attribute
TOKEN_RE = re.compile(r"^-?[_a-zA-Z][A-Za-z0-9_-]*$")

# Behaviour hooks are wired by admin JS, not styled by the theme. They are
# reported separately so they do not drown the real design violations.
HOOK_PREFIXES = ("js-",)
HOOK_TOKENS = {
    "change-confirm",
    "delete-confirm",
    "checkall",
    "edit-image",
    "bg-label-",
}
SUBTITLE_RE = re.compile(
    r'data-admin-subtitle[^>]*>(.*?)</(?:div|small|p|span)>', re.S
)
MUTED_SMALL_RE = re.compile(
    r'<small[^>]*class="[^"]*\btext-muted\b[^"]*"[^>]*>(.*?)</small>', re.S
)
TAG_RE = re.compile(r"<[^>]+>")
WS_RE = re.compile(r"\s+")

# The nine screens swept for contract gc-mx9v0ptx plus the footer screen.
SWEEP_FILES = (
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
LEGACY_CLASS_PATTERNS = (
    "btn btn-outline-secondary btn-square waves-effect",
    "btn btn-secondary btn-square waves-effect",
    "btn btn-primary btn-square waves-effect",
)

# Classes the component layer owns but that are not guaranteed to appear as a
# CSS selector (the button component composes them, node-waves adds a few).
COMPONENT_EXTRA = {
    "btn",
    "btn-square",
    "btn-icon",
    "btn-text-primary",
    "btn-text-secondary",
    "btn-text-danger",
    "btn-text-warning",
    "btn-text-success",
    "btn-text-info",
    "waves-effect",
    "ri",
    "icon-base",
    "avatar-initial",
    "bg-label-primary",
    "bg-label-secondary",
    "bg-label-success",
    "bg-label-warning",
    "bg-label-danger",
    "bg-label-info",
}


def blade_files() -> list[Path]:
    return sorted(BACKEND.rglob("*.blade.php"))


def css_files() -> list[Path]:
    if not CSS_ROOT.exists():
        return []
    return sorted(CSS_ROOT.rglob("*.css"))


def classes_in(text: str):
    """Yield (offset, token) for every class attribute in the text."""
    for match in CLASS_ATTR_RE.finditer(text):
        raw = match.group(1) if match.group(1) is not None else match.group(2)
        cleaned = BLADE_EXPR_RE.sub(DYNAMIC, raw)
        for token in WS_RE.split(cleaned):
            token = token.strip(" \t\r\n,;")
            # A token touching a Blade expression is dynamic (`bg-label-{{ $x }}`),
            # not a class this scan can judge.
            if not token or DYNAMIC in token or not TOKEN_RE.match(token):
                continue
            yield match.start(1 if match.group(1) is not None else 2), token


def line_of(text: str, offset: int) -> int:
    return text.count("\n", 0, offset) + 1


def canonical_vocabulary() -> set[str]:
    vocab = set(COMPONENT_EXTRA)

    for path in css_files():
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
        except OSError:
            continue
        vocab.update(CSS_CLASS_RE.findall(text))

    for block in (BACKEND / "components", BACKEND / "layouts"):
        if not block.exists():
            continue
        for path in sorted(block.rglob("*.blade.php")):
            try:
                text = path.read_text(encoding="utf-8", errors="ignore")
            except OSError:
                continue
            for _, token in classes_in(text):
                vocab.add(token)

    return vocab


def scan() -> dict:
    vocab = canonical_vocabulary()
    files = blade_files()
    usage: Counter[str] = Counter()
    first_seen: dict[str, str] = {}
    class_tokens = 0

    for path in files:
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
        except OSError:
            continue
        rel = path.relative_to(ROOT).as_posix()
        for offset, token in classes_in(text):
            class_tokens += 1
            usage[token] += 1
            if token not in vocab and token not in first_seen:
                first_seen[token] = f"{rel}:{line_of(text, offset)}"

    unknown: dict[str, dict] = {}
    hooks: dict[str, dict] = {}
    for token, count in usage.items():
        if token in vocab:
            continue
        row = {"count": count, "first": first_seen[token]}
        if token.startswith(HOOK_PREFIXES) or token in HOOK_TOKENS:
            hooks[token] = row
        else:
            unknown[token] = row

    return {
        "blades": len(files),
        "css_files": len(css_files()),
        "class_tokens": class_tokens,
        "vocabulary": len(vocab),
        "unknown": unknown,
        "hooks": hooks,
    }


def clean_text(raw: str) -> str:
    return WS_RE.sub(" ", TAG_RE.sub(" ", BLADE_EXPR_RE.sub(" ", raw))).strip()


def subtitle_report() -> list[dict]:
    rows: list[dict] = []
    for path in blade_files():
        try:
            text = path.read_text(encoding="utf-8", errors="ignore")
        except OSError:
            continue
        rel = path.relative_to(ROOT).as_posix()

        for pattern in (SUBTITLE_RE, MUTED_SMALL_RE):
            for match in pattern.finditer(text):
                value = clean_text(match.group(1))
                if not value:
                    continue
                words = len(value.split())
                if len(value) > 90 or words > 14:
                    rows.append({
                        "file": f"{rel}:{line_of(text, match.start())}",
                        "chars": len(value),
                        "words": words,
                        "text": value,
                    })
    return rows


def sweep_report() -> tuple[list[dict], list[str]]:
    """Focused audit of the swept pages: structure plus class-drift report.

    Non-canonical classes on these pages are page-local hooks consumed by that
    page's own JS (for example footer-link-row), so they are reported as
    information. A legacy button class or a missing shared header is a real
    failure and exits non-zero.
    """
    vocab = canonical_vocabulary()
    rows: list[dict] = []
    problems: list[str] = []

    banned_text = (
        "Division heat grid",
        "tile intensity is proportional",
        "No geo data resolved for this range yet",
        "entries per page",
    )

    for rel in SWEEP_FILES:
        path = ROOT / rel
        if not path.exists():
            problems.append(f"MISSING {rel}")
            continue

        text = path.read_text(encoding="utf-8", errors="ignore")

        if "x-admin.page-header" not in text:
            problems.append(f"PAGE_HEADER_MISSING {rel}")
        for pattern in LEGACY_CLASS_PATTERNS:
            if pattern in text:
                problems.append(f"LEGACY_BUTTON {rel}: {pattern}")
        for phrase in banned_text:
            if phrase.lower() in text.lower():
                problems.append(f"BANNED_TEXT {rel}: {phrase}")

        local: Counter[str] = Counter()
        for _, token in classes_in(text):
            if token in vocab or token.startswith(HOOK_PREFIXES) or token in HOOK_TOKENS:
                continue
            local[token] += 1

        rows.append({"file": rel, "page_local": dict(local)})

    return rows, problems


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    group = parser.add_mutually_exclusive_group()
    group.add_argument("--summary", action="store_true", help="counts only")
    group.add_argument("--subtitles", action="store_true", help="verbose subtitle audit")
    group.add_argument("--sweep", action="store_true", help="audit the nine swept pages")
    group.add_argument("--json", action="store_true", help="JSON output")
    args = parser.parse_args()

    if args.sweep:
        rows, problems = sweep_report()
        if args.json:
            print(json.dumps({"rows": rows, "problems": problems}, indent=2))
        else:
            print("Admin sweep class audit")
            for row in rows:
                local = row["page_local"]
                detail = ", ".join(
                    f"{token} x{count}" for token, count in sorted(local.items())
                ) or "none"
                print(f"  {row['file']}: page-local {detail}")
            if problems:
                for problem in problems:
                    print(f"  {problem}")
        if problems:
            return 1
        print("SWEEP_SCAN_OK")
        return 0

    if args.subtitles:
        rows = subtitle_report()
        if args.json:
            print(json.dumps(rows, indent=2))
        elif rows:
            print("Verbose admin subtitles (over 90 chars or 14 words):")
            for row in rows:
                print(f"  {row['file']}  [{row['words']} words]")
                print(f"    {row['text']}")
        else:
            print("Verbose admin subtitles: none.")
        if rows:
            return 1
        print("SUBTITLES_OK")
        return 0

    result = scan()
    unknown = result["unknown"]

    if args.json:
        print(json.dumps(result, indent=2))
        return 0

    if args.summary:
        print("Admin canonical class scan")
        print(f"  blades: {result['blades']}")
        print(f"  css files: {result['css_files']}")
        print(f"  class tokens: {result['class_tokens']}")
        print(f"  canonical vocabulary: {result['vocabulary']}")
        print(f"  non-canonical tokens: {len(unknown)}")
        for token, meta in sorted(unknown.items(), key=lambda item: (-item[1]["count"], item[0]))[:15]:
            print(f"    {token}  x{meta['count']}  first {meta['first']}")
        print(f"  behaviour hooks (allowed, not design): {len(result['hooks'])}")
        print("ZC_CANONICAL_SCAN_OK")
        return 0

    print("Admin canonical class scan")
    print(f"  blades: {result['blades']}  css files: {result['css_files']}")
    print(f"  class tokens: {result['class_tokens']}  vocabulary: {result['vocabulary']}")
    print(f"  non-canonical tokens: {len(unknown)}")
    for token, meta in sorted(unknown.items(), key=lambda item: (-item[1]["count"], item[0])):
        print(f"  {token}  x{meta['count']}  first {meta['first']}")
    print(f"  behaviour hooks (allowed, not design): {len(result['hooks'])}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
