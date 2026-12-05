#!/usr/bin/env python3
"""
Subtitle audit for the swept admin pages.

A subtitle is allowed only when it is a short, single-line context note. The
sweep removed the long explanatory paragraphs that repeated the page title or
explained implementation details ("Division heat grid - tile intensity is
proportional to visitor share"). This check enforces that rule on the swept
files and on the analytics screen where those two paragraphs lived.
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
    "resources/views/backEnd/analytics/index.blade.php",
)

BANNED = (
    "tile intensity",
    "proportional to visitor share",
    "Geo-IP fills in as new traffic",
    "No geo data resolved for this range yet",
    "entries per page",
)

SUBTITLE_PROP_RE = re.compile(r"""subtitle\s*=\s*(?:"([^"]*)"|'([^']*)')""")
DATA_SUBTITLE_TAG_RE = re.compile(r'<([a-zA-Z][\w-]*)\b[^>]*data-admin-subtitle[^>]*>', re.S)
TAG_RE = re.compile(r"<[^>]+>")
WS_RE = re.compile(r"\s+")

problems: list[str] = []
notes = 0

for rel in FILES:
    path = ROOT / rel
    if not path.exists():
        problems.append(f"MISSING {rel}")
        continue

    text = path.read_text(encoding="utf-8", errors="ignore")
    lowered = text.lower()
    for phrase in BANNED:
        if phrase.lower() in lowered:
            problems.append(f"BANNED_TEXT {rel}: {phrase}")

    for match in SUBTITLE_PROP_RE.finditer(text):
        value = WS_RE.sub(" ", match.group(1) if match.group(1) is not None else match.group(2)).strip()
        notes += 1
        if len(value) > 90 or len(value.split()) > 14:
            problems.append(f"LONG_SUBTITLE {rel}: {len(value)} chars / {len(value.split())} words")

    for match in DATA_SUBTITLE_TAG_RE.finditer(text):
        tag = match.group(0)
        if tag.rstrip().endswith("/>"):
            continue
        end = text.find(f"</{match.group(1)}>", match.end())
        if end == -1:
            continue
        value = WS_RE.sub(" ", TAG_RE.sub(" ", text[match.end():end])).strip()
        notes += 1
        if len(value) > 90 or len(value.split()) > 14:
            problems.append(f"LONG_SUBTITLE {rel}: {len(value)} chars / {len(value.split())} words")

if problems:
    for problem in problems:
        print(problem, file=sys.stderr)
    print("SUBTITLE_SWEEP_FAILED", file=sys.stderr)
    sys.exit(1)

print(f"checked {len(FILES)} blades, {notes} subtitle(s), all short")
print("SUBTITLE_SWEEP_OK")
