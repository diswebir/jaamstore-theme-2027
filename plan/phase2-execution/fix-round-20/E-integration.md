# Phase 2 micro-fix round 20 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`audit-round-20/synthesis.md`, `fix-round-20/{A,C}.md`,
`fix-round-19/E-integration.md` (strict live protocol + doc-sync
pattern, followed exactly).

## 1. A×C seam verify + GW21 repricing

Numbers consistent after E mirror update: PHPUnit **724/10599**,
growth PricingHooks **+47** / MetaCapGuard **+49** / Panel **+29**,
denominator **83/90**, `RestDispatchGuard` **1954 lines uncapped,
44 methods** (A landed 1954/44 over C's 1830/42 current mirrors;
E updated current mirrors to 1954/44 and PHPUnit 724/10599,
historical fix-r19/audit-r20 bullets keep 1830/42 and 718/10102).

**GW21 0.95 is inadequate at 1954 lines — repriced to 1.00.**
Arithmetic: audit r20 recorded GW21 0.95 at 1830 lines (core 0.80
four seam extractions × 0.20 + QA 0.10 + delivery/docs 0.05, the
r19 proportional price 0.75 × 1830/1443 = 0.95 with no slack). A
then grew the class +124 lines / +2 methods (`canonicalChildren`,
`normalizePersistedChildren`, both inside the existing
children-sync seam — still four natural seams, no fifth): 1830 →
1954 (+6.8%), 42 → 44 methods. Proportional check: 0.95 ×
1954/1830 = 1.014, rounded to the ledger's 0.05 grain. Repriced
GW21 = core **0.85** + QA 0.10 + delivery/docs 0.05 = **1.00**;
entry total GW8 1.10 + GW21 1.00 = **2.10** person-days, updated
in every current mirror (ledger title/current/accounting/gate
intro/GW21 row/capacity/entry program, G2 header/progress/buffer/
item 20/phase-3 entry, BUILD-STATE main paragraph, and the
governing checkpoint label everywhere). Entry work stays **out of
gate/load/buckets/owners**: gate 0.55 and load 7.30 after GW24 is
spent are unchanged by the repricing. Entry capacity still fits
2 working days (per-owner 1.6 at 80% focus; theme 1.10 bottleneck
headroom 0.50, core now 0.85, QA 0.10, delivery 0.05).

**No live defect found; no code changed by E.** First live pass
88/120 was harness-shape only, disclosed: the harness read price
rows as `_price` + `_regular_price`, while the exact-row proof is
the `_price` row list `[min, max]` (lookup min/max and persisted
`_children` were already exact in every failing check), and it
asserted the Woo DELETE response status instead of the child's
persisted trash status. Harness corrected to the row semantics
A's unit locks use; final pass **120/120** on the unchanged tree.

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (724 tests, 10599
  assertions)** default, `--order-by=reverse`, random seeds
  **42424242**, 20261220, 7770020, 123456789, 42, all same
  counts, 1 pre-existing PHPUnit deprecation on random.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.09%**, branches **79.25%** this run, gate green — the
  bottom of the mirrored range **94.09-94.13 / 79.25-79.29**.
  PHP coverage CI-only (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+47** (2299, headroom 3),
  MetaCapGuard **+49** (3016, headroom 1), Panel **+29** (1819;
  baseline 2252/2967/1790, cap +50, no reset);
  `check:version` 1.0.0+94adc760; `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 153 files (90 production + 63 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1954 lines / 44 methods
  (uncapped; GW21 repriced 0.95 → 1.00 above).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: marker `/tmp/jaam-live-owner` checked stale first (none),
taken atomically; home **200** preflight; DB backup
`jaam-fix20-e-backup.sql` **534,680 bytes, 65 CREATE TABLE**
verified before mutation; inherited `_jaam_*` postmeta/usermeta
0/0, jaam transient/index/schema options cleaned (theme_mods
kept), 13 inherited `wp_jaam_*` tables dropped; theme + core
symlinks switched to the clone; restart; home 200; core active
clean (7 tables). Fixture: seller `r20e_seller`
(`jaam_shop_manager`, `edit_products` + `edit_shop_orders` +
`jaam_edit_prices`, `manage_options` false), admin, published
children 900000/950000 with draft 50000 child. Surfaces are real
HTTP shapes: REST cookie + `rest-nonce` create/PUT/DELETE/batch;
quick edit via real `admin-ajax.php` `inline-save` with the nonce
scraped from `edit.php`. Fixture-only steps disclosed: child
seeding, legacy `_children` raw rows + stale `_price` rows/lookup
planted directly in DB, rate-limit transients cleared before
refusals. Before/after `_price` rows, lookup min/max, persisted
`_children` raw value, rejection-audit delta and response-body
price checked per probe. Final pass **120/120 checks PASS**
(first pass harness-shape only, §1).

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | Grouped create `meta_data[_children]` scalar (900k only), seller+admin; child trash/restore | canonical persisted, exact each step | `_children` = `a:1:{i:0;i:{child};}`, rows `["900000","900000"]` lookup 900000; trash → rows [] lookup null; restore → exact; zero rejection audit |
| 2 | Grouped create `[leading-zero, float]` pair; update `[float, fractional-float]`; child draft/republish, seller+admin | canonical persisted, exact | `_children` canonical int array, rows `["900000","950000"]`; draft → `["950000","950000"]`; republish → exact; zero rejection audit |
| 3 | Update `[leading-zero, padded]` strings; 950k trash/restore; update scalar string; P1 no-type PUT `grouped_products`, seller+admin | canonical persisted, exact | each spelling lands canonical `[900k,950k]` / `[950k]`, rows/lookup/response price exact, zero rejection audit |
| 4 | Legacy `_children` planted directly in DB with stale rows `["50000","950000"]`, no parent save: scalar / float pair / leading-zero pair, seller+admin; child trash/draft then restore | reverse lookup resyncs exact, row canonical afterwards | scalar+trash → rows [] lookup null; float+draft → `["950000","950000"]`; leading-zero+trash → `["900000","900000"]`; restore exact each; zero rejection audit |
| 5 | Seller products batch `{create:[…], delete:[parent]}` | whole batch refused, nothing processed | 403 Persian message states no item of the batch (ساخت، به‌روزرسانی و حذف) was done; create absent, parent publish/rows untouched, one rejection audit |
| 6 | Spot force: seller DELETE parent `?force=true`; admin force-delete child of grouped parent; admin batch create+delete | refused / exact / processed | seller 403 «چیزی حذف نشد», parent stands, one audit; admin child force → parent `["950000","950000"]` lookup exact, zero rejection audit; admin batch create+delete both landed |
| 7 | Spot quick-edit title save on stale grouped parent, seller+admin | exact resync | planted `["50000","950000"]` → `["900000","950000"]`, lookup 900000/950000, zero rejection audit |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 65 tables (13 inherited
`wp_jaam_*` back), marker removed — all verified.

## 4. Docs sync

- **GW24 0.50 spent/closed** — live (1–7) proves non-canonical
  `_children` scalar/float/leading-zero/padded create+update
  canonical persisted with child trash/restore/delete/status
  parent exact, legacy DB-planted scalar/float/leading-zero
  reverse resync with the row canonical afterwards, seller
  batch create+delete whole-batch Persian refusal with nothing
  processed, and P1/force/quick spots unchanged, seller+admin,
  exact rows/lookup, zero rejection audit on heal/resync,
  refusal-only audit on refused shapes. Ledger GW24 row
  remaining 0; gate base 1.05 → **0.55** (GW2–GW5 0.45 + GW11
  0.10), total load 7.80 → **7.30** (7.55 with conditional GW6
  reserve), G2S−2 bucket 5.55 → 5.05, owners core 0.85 → 0.50,
  QA 3.55 → 3.45, delivery 1.20 → 1.15, QA bottleneck
  3.15/0.85 → 3.05/0.95 (GW6 full 3.30, second red 3.55).
  Synced in ledger, G2 and BUILD-STATE (main paragraph, session
  row fix r20, calibration head at this report, explicitly not
  a work duration; no duplicate heartbeat — orchestrator
  appends); PHPUnit 724/10599, growth +47/+49/+29,
  RestDispatchGuard 1954/44, GW21 repriced 1.00 (entry 2.10),
  package 1244605 bytes, session 26545, graph 16623, apply 1498,
  coverage range 94.09-94.13/79.25-79.29 in current mirrors.
- **GW21 repriced 0.95 → 1.00** entry-program (arithmetic §1;
  GW8+GW21 = 2.10 before phase-3 code, out of gate/load, 2-day
  entry capacity stands). **GW11 0.10 stays open**: no fix in
  r20, no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–20. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r21; local
  commit only as an explicitly incomplete checkpoint with
  average above 9.5 AND no proven fixable defects (label: G2
  red unsigned, accepted 0%, ledger 28/33/1, remaining
  6.75+0.55 gate work, GW11 0.10 open, GW24 spent by E live
  proof, T58 open, T56 undecided, GW8 1.10 + GW21 1.00 before
  phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), 380 plan docs / 388 scanned docs, allowlist 66,
stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8+GW21 split (incl.
RestDispatchGuard 1954-line split/cap debt at repriced 1.00,
PricingHooks headroom 3, MetaCapGuard headroom 1), reverse-lookup
LIMIT 250 bound and exotic-spelling raw-plant residual (A §1),
admin-only raw surfaces, merchant data, push/CI, PHP coverage
measurement, Playwright execution, actuals. No gate pass claimed.
