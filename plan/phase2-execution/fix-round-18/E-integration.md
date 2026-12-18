# Phase 2 micro-fix round 18 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`audit-round-18/synthesis.md`, `fix-round-18/{A,C}.md`,
`fix-round-17/E-integration.md` (strict live protocol + doc-sync
pattern, followed exactly).

## 1. A×C seam verify

Numbers consistent after E mirror update: PHPUnit **710/9788**,
growth PricingHooks **+47** / MetaCapGuard **+49** / Panel **+29**,
denominator **83/90**, `RestDispatchGuard` **1443 lines uncapped**
(A landed +183 over C's 1260 current mirrors; E updated current
mirrors to 1443, historical fix-r17/audit-r18 bullets keep 1260).
GW21 split stays entry-program 0.75 (GW8+GW21=1.85, out of
gate/load; PricingHooks headroom now 3, MetaCapGuard 1).
**No seam defect found live; no code changed by E.**
Harness shapes corrected during live passes, disclosed: seller
variation REST update/delete is 403 fail-closed (Woo singular
`edit_product`/`delete_product` caps the seller role does not
hold; parent rows/lookup exact, zero parent audit — seller
variation save proven via the Woo form ajax instead, admin
REST update/delete exact); seller form-ajax variation price
change needs the second-confirm field (refused + audited on the
variation, parent exact; non-price form save exact); REST priced
refusal leaves planted stale rows untouched by design (QA M17
witness) and the next routine save resyncs exact; live form
priced shape on a retained grouped parent purges the retained
prices via type-clear (exact rows/lookup, type-clear audit)
rather than the unit-shape rejection-restore. Priced variable
create lookup stands at 0.0000/0.0000 with empty rows and
response price `''` (Woo lookup shape, no invented price).

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (710 tests, 9788
  assertions)** default, `--order-by=reverse`, random seeds 42,
  2024, 555, 99, 2025, 31337, 20261218, all exit 0, 1 pre-existing
  PHPUnit deprecation on random. Exact A baseline, no delta.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.09%**, branches **79.25%** this run, gate green — the
  floor of the mirrored range **94.09-94.13 / 79.25-79.29**.
  PHP coverage CI-only (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+47** (2299, headroom 3),
  MetaCapGuard **+49** (3016, headroom 1), Panel **+29** (1819;
  baseline 2252/2967/1790, cap +50, no reset);
  `check:version` 1.0.0+94adc760; `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 151 files (90 production + 61 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1443 lines (uncapped;
  GW21 split debt deepened +183, flagged by A/C).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: marker `/tmp/jaam-live-owner` checked stale first (none),
taken atomically; home **200** preflight; DB backup
`jaam-fix18-e-backup.sql` **533,919 bytes, 65 CREATE TABLE**
verified before mutation; inherited `_jaam_*` postmeta/usermeta
0/0 cleaned with jaam transients/index options, 13 inherited
`wp_jaam_*` tables dropped; theme + core symlinks switched to the
clone; restart; home 200; core active clean (7 tables). Fixture:
seller `r18e_seller` (`jaam_shop_manager`, `edit_products` +
`edit_shop_orders` + `jaam_edit_prices`, `manage_options` false),
admin, published children 900000/950000 with draft (seller) /
private (admin) 50000 child. Surfaces are real HTTP shapes:
REST cookie + `rest-nonce` create/PUT/batch and wc-analytics
create/update; variation REST create/update/delete; Woo form
ajax `woocommerce_save_variations` / `woocommerce_remove_variations`
(localized nonces scraped from the parent edit page); quick edit
via real `admin-ajax.php` `inline-save`; bulk edit via real
`edit.php` POST (`bulk_edit=Update`); routine/priced form via the
classic product edit form (full scraped fields, post 302).
Fixture-only steps disclosed: child/parent seeding and stale
`_price` rows + lookup planted directly via wp-cli eval, retained
meta planted for refused/type-clear shapes. Before/after rows,
lookup min/max/onsale, audit delta and response-body price
checked per probe; rate-limit transients cleared before
refusals. First pass **43/47 checks PASS**; the 4 failures were
the harness-shape/expectation items disclosed in §1, each
re-probed in corrected shape and passing (supplemental passes
11/11 and 6/6 final form shapes) — **no live-found code defect**.

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | REST create grouped publish `[900k,950k,draft/private50k]`, seller+admin | exact at create | 201, response price 900000, rows `["900000","950000"]`, lookup 900000/950000 onsale 0, zero audit |
| 2 | Batch-create + wc-analytics create grouped, seller+admin | exact per item | item/response price 900000, rows/lookup exact, zero audit |
| 3 | Priced create (`regular_price` beside grouped) + `meta_data[_children]` create, seller+admin | exact | response 900000, rows/lookup exact, zero audit |
| 4 | Empty-validated grouped create (draft/private only) + variable/priced-variable create, seller+admin | stays empty | rows [], lookup null (grouped), response price `''`, zero audit |
| 5 | Variation create under grouped (draft/private listed), seller+admin | exact after shutdown | 201, parent rows/lookup exact, zero parent audit |
| 6 | Variation update/delete under grouped | admin REST exact; seller REST 403 fail-closed exact, seller form-ajax save/remove exact, admin form save/remove exact | shutdown-11 resync after Woo deferred raw sync; seller price change second-confirm refused + audited on variation, parent exact |
| 7 | Variation create under variable parent control, seller+admin | exact distinct rows | rows `["850000","900000","950000"]`, lookup exact, zero audit |
| 8 | PUT/batch/wc-analytics update `grouped_products=[900k,950k,draft50k]`, seller+admin | response body exact | response/item price **900000** (not 50000), stored rows/lookup exact, GET 900000, zero audit |
| 9 | P4 variable stale title-only PUT + empty-validated PUT, seller+admin | exact response | response 900000 / `''`, rows/lookup exact, zero audit |
| 10 | REST priced refused retained grouped seller; form priced retained seller+admin; REST priced unchanged retained resync seller+admin; simple deep-cut refused seller | refusal-only / type-clear exact | refused 403 rows untouched + one rejection, next routine PUT resyncs exact response 900000; form purges retained exact; priced-unchanged resyncs exact response 900000 |
| 11 | Quick/bulk stale grouped spot, seller+admin | exact resync | rows/lookup exact, zero audit |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 65 tables (13 inherited
`wp_jaam_*` back), marker removed — all verified.

## 4. Docs sync

- **GW22 0.70 spent/closed** — live (1–11) proves grouped create
  sync on REST/batch/wc-analytics (priced, `meta_data[_children]`
  and empty-validated shapes), variation-under-grouped shutdown
  resync (admin REST update/delete, seller form save, variable
  control), and PUT/batch/analytics response-body price 900000,
  seller+admin, exact rows/lookup, zero audit on heal/resync,
  refusal-only audit on refused shapes, P4/quick/bulk spot
  unchanged. Ledger GW22 row remaining 0; gate base 1.25 →
  **0.55** (GW2–GW5 0.45 + GW11 0.10), total load 8.00 →
  **7.30** (7.55 with conditional GW6 reserve), G2S−2 bucket
  5.75 → 5.05, owners core 1.05 → 0.50, QA 3.55 → 3.45,
  delivery 1.20 → 1.15, QA bottleneck 3.15/0.85 → 3.05/0.95
  (GW6 full 3.30, second red 3.55). Synced in ledger, G2 and
  BUILD-STATE (main paragraph, session row fix r18, calibration
  head at this report, explicitly not a work duration; no
  duplicate heartbeat — orchestrator appends); PHPUnit 710/9788,
  growth +47/+49/+29, RestDispatchGuard 1443, package 1244605
  bytes, session 26545, graph 16623, apply 1498, coverage range
  94.09-94.13/79.25-79.29 in current mirrors.
- **GW21 0.75 stays open** entry-program (RestDispatchGuard split
  at 1443 lines; GW8+GW21=1.85 before phase-3 code, out of
  gate/load). **GW11 0.10 stays open**: no fix in r18, no recorded
  acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–18. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r19; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW22 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 + GW21 0.75 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), 356 plan docs / 364 scanned docs, allowlist 66,
stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8+GW21 split (incl.
RestDispatchGuard 1443-line split/cap debt, PricingHooks
headroom 3), seller variation REST update/delete cap denial
(fail-closed, form path exact), merchant data, push/CI, PHP
coverage measurement, Playwright execution, actuals. No gate pass
claimed.
