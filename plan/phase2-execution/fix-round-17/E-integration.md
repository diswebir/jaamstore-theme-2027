# Phase 2 micro-fix round 17 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`audit-round-17/synthesis.md`, `fix-round-17/{A,C}.md`,
`fix-round-16/E-integration.md` (strict live protocol + doc-sync
pattern, followed exactly).

## 1. A×C seam verify

Numbers consistent after E mirror update: PHPUnit **701/9550**,
growth PricingHooks **+43** / MetaCapGuard **+49** / Panel **+29**,
denominator **83/90**, `RestDispatchGuard` **1260 lines uncapped**
(A landed +38 over C's 1222 current mirrors; E updated current
mirrors to 1260, historical fix-r16/audit-r17 bullets keep 1222).
GW21 split stays entry-program 0.75 (GW8+GW21=1.85, out of
gate/load). **No seam defect found live; no code changed by E.**
Harness shapes corrected during live passes, disclosed: bulk edit
needs the real `bulk_edit=Update` submit field (without it WP
`edit.php` never calls `bulk_edit_posts` — first bulk probes were
harness-shape failures, not code); single-child grouped exact rows
are the min/max pair `["900000","900000"]` (r16 same); the P1 PUT
response body still carries the pre-sync object price `50000`
while stored rows/lookup are exact and a subsequent REST GET
returns price `900000` — disclosed residual, stored/filter/GET
truth exact.

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (701 tests, 9550
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, 20261218, all exit 0, 1 pre-existing
  PHPUnit deprecation on random. Exact A baseline, no delta.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%** this run, gate green — the
  ceiling of the mirrored range **94.09-94.13 / 79.25-79.29**.
  PHP coverage CI-only (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+43** (2295, headroom 7),
  MetaCapGuard **+49** (3016, headroom 1), Panel **+29** (1819;
  baseline 2252/2967/1790, cap +50, no reset);
  `check:version` 1.0.0+94adc760; `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 150 files (90 production + 60 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1260 lines (uncapped;
  GW21 split debt, flagged by A/C).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: marker `/tmp/jaam-live-owner` checked stale first (none),
taken atomically; home **200** preflight; DB backup
`jaam-fix17-e-backup.sql` **533,352 bytes, 65 CREATE TABLE**
verified before mutation; inherited `_jaam_*` postmeta/usermeta
0/0 cleaned with jaam transients/index options, 13 inherited
`wp_jaam_*` tables dropped; theme + core symlinks switched to the
clone; restart; home 200; core active clean (7 tables). Fixture:
seller `r17e_seller` (`jaam_shop_manager`, `edit_products` +
`edit_shop_orders` + `jaam_edit_prices`, `manage_options` false),
admin, grouped/variable parents with published/draft/private
children at 900000/950000/50000. Surfaces are real HTTP shapes:
REST cookie + `rest-nonce` PUT/batch; quick edit via real
`admin-ajax.php` `inline-save` (inline + Woo nonces scraped from
`edit.php`, Woo quick fields incl. empty price/date keys); bulk
edit via real `edit.php` POST (`action=edit`, `bulk_edit=Update`,
bulk-posts + Woo nonces, Woo bulk fields); routine form via the
classic product edit form (full scraped fields, post 302).
Fixture-only steps disclosed: stale/poison `_price` rows + lookup
planted directly, child publish/reprice via wp-cli eval (Woo
parity: child change alone does not sync the parent), retained
meta planted for quick-refused/type-clear shapes. Before/after
rows, lookup min/max/onsale, audit delta and title checked per
probe; rate-limit transients cleared before refusals. Final pass
**41/41 checks PASS** (including setup checks).

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | P1 REST no-type `grouped_products=[900k,950k,draft50k]`, seller+admin | exact, draft never stands | rows `["900000","950000"]`, lookup 900000/950000 onsale 0, audit delta [], subsequent GET price 900000 (PUT body price 50000 stale object, disclosed) |
| 2 | P4 variable stale rows, title-only REST no-type, seller+admin | exact resync | rows `["900000","950000"]`, lookup exact, zero audit |
| 3 | Grouped stale REST title-only no-type, seller+admin | exact resync | rows/lookup exact, zero audit |
| 4 | Draft-purge (form) → publish child → quick-edit parent title, seller+admin | purge truthful, quick heals | purge rows [] lookup null; quick rows `["900000","900000"]`, lookup 900000/900000, zero audit, title saved |
| 5 | Bulk non-price stale grouped + bulk variable empty, seller+admin | exact resync/heal | rows `["900000","950000"]`, lookup exact, zero audit |
| 6 | Bulk price-refused seller (`change_regular_price=1`) | heal + refusal only | rows/lookup exact, regular empty, one `price_single_rejected` bulk_edit audit |
| 7 | Quick price-refused seller (retained 1000000, deep cut 500000) | resync, dates exact | rows/lookup exact, sale dates unchanged (exact-restore flush after sync does not clobber), one quick_edit rejection |
| 8 | Quick variable stale, seller+admin | exact resync | rows/lookup exact, zero audit |
| 9 | Child reprice 900k→1000000, routine save each surface | resync every surface | form/REST/quick/bulk seller + REST/quick admin: rows `["950000","1000000"]`, lookup exact, zero audit |
| 10 | Empty-validated grouped draft-only (quick/bulk/REST) + variable private-only REST | stays empty | no rows, lookup null, zero audit, no invented price |
| 11 | Simple product routine form + quick title, seller+admin | queues nothing | rows/lookup unchanged, zero audit |
| 12 | Regression: padded dates-only batch seller/admin; form heal; type-clear purge poison form | unchanged exact | seller exact revert onsale 0 + rejection, admin stands onsale 1; form purge→publish→heal exact zero audit; retained regular/sale purged, rows/lookup exact |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 65 tables (13 inherited
`wp_jaam_*` back), marker removed — all verified.

## 4. Docs sync

- **GW20 0.65 spent/closed** — live (1–12) proves the unified
  grouped/variable sync queue on form, REST, quick and bulk
  (P1/P4/quick/bulk/stale-reprice, seller+admin, exact
  rows/lookup, zero audit on heal/resync, refusal-only audit on
  price-refused shapes), empty-validated stays empty, simple
  routine saves queue nothing, and padded dates-only/form-heal/
  type-clear regressions unchanged. Ledger GW20 row remaining 0;
  gate base 1.20 → **0.55** (GW2–GW5 0.45 + GW11 0.10), total
  load 7.95 → **7.30** (7.55 with conditional GW6 reserve),
  G2S−2 bucket 5.70 → 5.05, owners core 1.00 → 0.50,
  QA 3.55 → 3.45, delivery 1.20 → 1.15, QA bottleneck
  3.15/0.85 → 3.05/0.95 (GW6 full 3.30, second red 3.55).
  Synced in ledger, G2 and BUILD-STATE (main paragraph, session
  row fix r17, calibration head at this report, explicitly not a
  work duration; no duplicate heartbeat — orchestrator appends);
  PHPUnit 701/9550, growth +43/+49/+29, RestDispatchGuard 1260,
  package 1244605 bytes, session 26545, graph 16623, apply 1498,
  coverage range 94.09-94.13/79.25-79.29 in current mirrors.
- **GW21 0.75 stays open** entry-program (RestDispatchGuard split
  at 1260 lines; GW8+GW21=1.85 before phase-3 code, out of
  gate/load). **GW11 0.10 stays open**: no fix in r17, no recorded
  acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–17. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r18; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW20 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 + GW21 0.75 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), 344 plan docs / 352 scanned docs, allowlist 66,
stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8+GW21 split (incl.
RestDispatchGuard 1260-line split/cap debt), P1 PUT response-body
stale price (stored/GET exact), merchant data, push/CI, PHP
coverage measurement, Playwright execution, actuals. No gate pass
claimed.
