#!/usr/bin/env bash
# Git release gate for z-evo-commerce.
#
# Checks the repository state that a release depends on, without touching the
# network: the branch, its upstream, the working tree, and the paths that must
# never be tracked. Run it before a commit and again before tagging a release.
#
#   bash scripts/check-git-release.sh
#
# Output contract: stdout carries exactly one line, GIT_RELEASE_OK on success or
# GIT_RELEASE_FAILED on failure, so CI can parse it without filtering. Every
# diagnostic line (OK/FAIL plus the offending paths) goes to stderr.
#
# Prints GIT_RELEASE_OK on success and exits 0. On failure it prints one
# FAIL line per broken rule and exits 1.

set -u

fail=0

report() {
    local status=$1
    local message=$2
    printf '%s %s\n' "$status" "$message" >&2
}

if ! git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    report FAIL "not inside a git working tree"
    exit 1
fi

root=$(git rev-parse --show-toplevel)
cd "$root" || exit 1

branch=$(git branch --show-current)
if [ "$branch" = "main" ]; then
    report OK "branch=main"
else
    report FAIL "branch is '$branch', expected main"
    fail=1
fi

upstream=$(git rev-parse --abbrev-ref --symbolic-full-name '@{u}' 2>/dev/null)
if [ "$upstream" = "origin/main" ]; then
    report OK "upstream=origin/main"
else
    report FAIL "upstream is '${upstream:-none}', expected origin/main"
    fail=1
fi

if git rev-parse --verify --quiet origin/main >/dev/null; then
    if [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ]; then
        report OK "HEAD matches origin/main"
    else
        report FAIL "HEAD differs from origin/main; push or pull before releasing"
        fail=1
    fi
else
    report FAIL "origin/main is missing; run git fetch origin"
    fail=1
fi

dirty=$(git status --porcelain)
if [ -z "$dirty" ]; then
    report OK "worktree=clean"
else
    report FAIL "worktree has uncommitted changes"
    printf '%s\n' "$dirty" | head -10 | sed 's/^/  /' >&2
    fail=1
fi

tracked=$(git ls-files)
if printf '%s\n' "$tracked" | grep -qx '.env'; then
    report FAIL ".env is tracked"
    fail=1
else
    report OK ".env not tracked"
fi

for prefix in vendor/ node_modules/ work/ .zombiecoder/ .ai/ .missionbarisal/ data/; do
    if printf '%s\n' "$tracked" | grep -q "^$prefix"; then
        report FAIL "generated or local path tracked: $prefix"
        fail=1
    fi
done

uploads=$(printf '%s\n' "$tracked" | grep '^public/uploads/' | grep -v '^public/uploads/\.gitkeep$')
if [ -z "$uploads" ]; then
    report OK "no uploaded media tracked"
else
    report FAIL "uploaded media is tracked under public/uploads"
    fail=1
fi

dumps=$(printf '%s\n' "$tracked" | grep '^tools/verify/backups/.*\.sql$')
if [ -z "$dumps" ]; then
    report OK "no database dump tracked"
else
    report FAIL "database dump is tracked under tools/verify/backups"
    fail=1
fi

gate_count=$(find tools/verify -maxdepth 1 -name '*.sh' 2>/dev/null | wc -l)
if [ "$gate_count" -ge 10 ]; then
    report OK "release gates present: $gate_count shell scripts"
else
    report FAIL "release gates missing under tools/verify (found $gate_count)"
    fail=1
fi

if [ "$fail" -ne 0 ]; then
    echo "GIT_RELEASE_FAILED"
    exit 1
fi

echo "GIT_RELEASE_OK"
