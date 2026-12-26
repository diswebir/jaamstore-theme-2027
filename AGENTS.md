---
description: JaamStore theme pre-push checks, CI monitoring, and local Laragon sync rules
---

# JaamStore Theme Workspace Rules

## Pre-Push Checks (Mirror `.github/workflows/theme.yml`)

Before running `git push` or pushing a `v*` tag, run the applicable local checks:

1. Syntax checks on changed files:
   - `php -l <changed php files>`
   - `node --check <changed js/cjs/mjs files>`
2. Coding standards (WordPress-Core & Security) using the cached PHPCS bundle:
   - `php .cache/PHP_CodeSniffer-3.13.5/bin/phpcs --standard=phpcs.xml --exclude=Generic.Files.LineEndings`
   - Note: Windows checkout uses CRLF; `--exclude=Generic.Files.LineEndings` avoids false positives while still enforcing real errors/warnings. Fix all errors and warnings in touched files (`exit 0`).
3. Unit tests and contract checks:
   - `php tests/catalog.php`, `php tests/staff-settings.php`, `php tests/owner-routes.php`, `php tests/staff-query-failures.php`, `node tests/normalizer-parity.cjs`
   - When changing default arguments or behavior of public/static methods (e.g., `Sessions::install()`), search `tests/` for callers first so existing WordPress integration tests keep passing.
4. PHPStan level 6 (`phpVersion: 80200`) static audit when PHPStan stubs are unavailable locally:
   - Cast `wp_date()` results to `(string)` where `string` is required.
   - Avoid redundant `is_array()` checks on typed WP stubs like `get_plugins()`.
5. CSS and version consistency:
   - If source CSS files changed, rebuild matching `.min.css` with `esbuild@0.28.2` (on Windows invoke `npx.cmd` via shell, keeping LF output).
   - For releases/tags, run `node tools/check-version.mjs --tag vX.Y.Z`.

## Mandatory Post-Push CI Monitoring

- Never report a `git push` or release tag as finished while GitHub Actions is queued, running, or failing.
- If `gh` is not on `PATH`, check the public GitHub REST API with Node `fetch`:
  - `https://api.github.com/repos/diswebir/jaamstore-theme-2027/actions/runs?per_page=10`
  - Match the pushed `head_sha` (and tag ref if applicable), then inspect `/actions/runs/<run_id>/jobs` and `/check-runs/<job_id>/annotations`.
- Wait using scheduled wakeup checks (never shell `sleep`) until every run for the pushed commit/tag reaches `status: "completed"`.
- If any matrix job fails (or `Publish GitHub Release` is skipped/failed on a tag), diagnose immediately, fix, push, and re-verify until green.

## Local Workspace Hygiene

- Keep `wp-content/themes/jaamstore.zip` untracked.
- Keep edits under `wp-content/themes/jaamstore/` synced to the live Laragon copy at `c:\laragon\www\jaamstore\wp-content\themes\jaamstore\`.
