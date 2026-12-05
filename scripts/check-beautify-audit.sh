#!/usr/bin/env bash
# Release gate for the beautify + admin feature audit contract (gc-mx9wyb6p).
#
# Every marker prints only after its real check passed. ZC_BEAUTIFY_AUDIT_OK is
# the final line and only appears when all of them did.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || { echo "CANNOT_CD_ROOT"; exit 1; }

FAIL=0
pass() { printf '%s\n' "$1"; }
fail() { printf 'FAIL %s\n' "$1" >&2; FAIL=1; }

# --- The Python beautifier/auditor exists and parses ---
if [ -s work/zc_code_audit.py ] \
  && python3 -c 'import ast,sys; ast.parse(open("work/zc_code_audit.py", encoding="utf-8").read())' 2>/dev/null; then
  pass BEAUTIFY_SCRIPT_OK
else
  fail BEAUTIFY_SCRIPT_MISSING
fi

# --- Formatting is clean: Pint --test and the whitespace normaliser agree ---
CHECK_OUT="$(python3 work/zc_code_audit.py --check 2>&1)" || true
if printf '%s\n' "$CHECK_OUT" | grep -qx 'PINT_FORMAT_OK'; then
  pass PINT_FORMAT_OK
else
  fail PINT_FORMAT_FAILED
  printf '%s\n' "$CHECK_OUT" | tail -20 >&2
fi
if printf '%s\n' "$CHECK_OUT" | grep -qx 'BEAUTIFY_CHECK_OK'; then
  pass BEAUTIFY_CHECK_OK
else
  fail BEAUTIFY_CHECK_FAILED
fi

# --- The audit report exists and covers the requested findings ---
if [ -s work/admin-feature-audit.md ] \
  && grep -qi 'broken' work/admin-feature-audit.md \
  && grep -qi 'inventory' work/admin-feature-audit.md \
  && grep -qi 'admin panel' work/admin-feature-audit.md; then
  pass FEATURE_AUDIT_OK
else
  fail FEATURE_AUDIT_MISSING
fi
if grep -qi 'unnecessary' work/admin-feature-audit.md \
  && grep -q 'storage/debugbar' work/admin-feature-audit.md; then
  pass UNNECESSARY_FILES_OK
else
  fail UNNECESSARY_FILES_MISSING
fi

# --- The earlier nine-page admin sweep must still pass ---
SWEEP_OUT="$(bash scripts/check-admin-sweep.sh 2>&1)" || true
if printf '%s\n' "$SWEEP_OUT" | grep -q 'ZC_ADMIN_SWEEP_OK'; then
  pass ADMIN_SWEEP_OK
else
  fail ADMIN_SWEEP_FAILED
  printf '%s\n' "$SWEEP_OUT" | tail -25 >&2
fi

if [ "$FAIL" -ne 0 ]; then
  echo GATE_FAILED
  exit 1
fi

echo ZC_BEAUTIFY_AUDIT_OK
