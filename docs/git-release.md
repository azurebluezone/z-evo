# Git and release workflow

Repository: <https://github.com/azurebluezone/z-evo> (branch `main`, public).
This document is the single place to check before committing, pushing or
deploying. It records which files belong in history, which never do, and the
exact commands used to publish a build.

## 1. Repository identity

| Field | Value |
| --- | --- |
| Remote | `origin` -> `https://github.com/azurebluezone/z-evo.git` |
| Default branch | `main` |
| Local branch | `main` (tracks `origin/main`) |
| Credential helper | `gh auth git-credential` (account `azurebluezone`) |
| Line endings | `core.autocrlf` untouched; `core.fileMode=false` so a 777 file mode on a shared mount cannot create fake changes |

The local checkout was initialised on top of the existing GitHub history
rather than as an orphan repository:

```bash
git init -b main
git remote add origin https://github.com/azurebluezone/z-evo.git
git fetch origin main
git reset --mixed origin/main   # index follows remote, working tree untouched
```

That keeps every earlier commit reachable and makes the publish a normal
fast-forward. A force-push is never part of this workflow.

## 2. What is tracked

`git add -A` stages application source, configuration templates, migrations,
seeders, views, assets, tests, docs and the release gates under `tools/verify`.

The following never enter history, because `.gitignore` excludes them:

| Excluded | Why |
| --- | --- |
| `.env`, `.env.*` (`.env.example` stays tracked) | credentials and API tokens |
| `/vendor`, `/node_modules` | rebuilt by `composer install` / `npm install` |
| `public/uploads/*` (`.gitkeep` stays tracked) | product photos and customer documents belong on the server |
| `/storage/framework/*`, `/storage/logs/*`, `*.log` | runtime output |
| `public/storage` | absolute-path symlink from `php artisan storage:link` |
| `/work/`, `.zombiecoder/`, `.opencode/`, `.ai/`, `.missionbarisal/`, `/data/` | agent and MCP session state, not application source |
| `/public/reports/`, `/storage/app/reports/` | rendered briefs and session transcripts |
| `__pycache__/`, `*.pyc`, `tools/verify/.artifacts/` | generated tooling output |
| `*.bak`, `*.orig`, `*.swp`, `*~`, `.DS_Store`, `Thumbs.db` | editor and OS leftovers |

Never run `git add -f` around these rules. A committed `.env`, upload or
session dump is hard to remove from a public repository.

## 3. Publishing a change

```bash
cd ~/Desktop/today
git status                       # review, expect only intended paths
git add -A
git diff --cached --stat         # sanity-check the staged size and file list
git commit -m "type(scope): summary"
git push origin main
```

Rules that keep the history usable:

- one logical change per commit, conventional prefixes (`fix`, `feat`, `test`,
  `docs`, `chore`);
- run `php artisan test` (or the focused test file) before the commit, and say
  in the message what was verified;
- if `git status` shows a file you did not touch, inspect it before staging —
  generated caches and editor backups are the usual suspects.

## 4. Verification after a push

```bash
git rev-parse HEAD
git ls-remote origin refs/heads/main | cut -f1   # must print the same SHA
git status --porcelain                           # must print nothing
git ls-files --error-unmatch .env                # must fail: .env is untracked
```

`tools/verify/` holds the repeatable release gates; run the ones that cover the
area being released. This repository keeps the storefront audit scripts there,
so a release note should quote the gate that passed.

`scripts/check-git-release.sh` is the fast repository gate: it verifies the
branch and upstream, that `HEAD` matches `origin/main`, that the worktree is
clean, and that no secret, uploaded media, agent state or database dump is
tracked. Its output is split on purpose: stdout carries exactly one line,
`GIT_RELEASE_OK` or `GIT_RELEASE_FAILED`, and every diagnostic line (`OK`/`FAIL`
plus the offending paths) goes to stderr. CI can therefore assert on stdout
without filtering noise:

```bash
marker=$(bash scripts/check-git-release.sh 2>/dev/null)
[ "$marker" = "GIT_RELEASE_OK" ] || exit 1
```

## 5. Deploy notes

The deploy target needs what git deliberately does not carry:

```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan storage:link           # recreates public/storage, which is ignored
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Uploaded media under `public/uploads` and the report output under
`storage/app/reports` are server-side data: back them up beforrison should include the server.


## 5. Deploy notes

The deploy target needs what git deliberately does not carry:

```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --force
php artisan storage:link           # recreates public/storage, which is ignored
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Uploaded media under `public/uploads` and the report output under
`storage/app/reports` are server-side data: back them up before a redeploy that
replaces the document root.

## 6. Incident rules

- A secret that reached a commit is rotated first, then removed; rewriting
  public history alone is not a fix.
- `git push --force` is never used against `main`. If local and remote diverge,
  fetch, inspect the diff and merge.
- QA scripts that log into the admin panel read the credential from the shell:
  `ADMIN_AUDIT_PASSWORD` for the Playwright audits under `scripts/`, and
  `ADMIN_PASSWORD` for the authenticated Python checks. Never put the literal
  back in a tracked file, and rotate the password if one ever reaches a commit.
- Keep `STATUS.md` for the release record and this file for the process; do not
  duplicate the same note in three places.
