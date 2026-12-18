# Phase 2 micro-fix round 19 — E (integration)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. No commit, no push. Inputs read:
`audit-round-19/synthesis.md`, `fix-round-19/{A,C}.md`,
`fix-round-18/E-integration.md` (strict live protocol + doc-sync
pattern, followed exactly).

## 1. A×C seam verify + GW21 repricing + one live defect fixed by E

Numbers consistent after E mirror update: PHPUnit **718/10102**
(A 718/10092 + 10 E assertions for the live defect below),
growth PricingHooks **+47** / MetaCapGuard **+49** / Panel **+29**,
denominator **83/90**, `RestDispatchGuard` **1830 lines uncapped,
41 methods** (A landed 1795/40 over C's 1443/32 current mirrors;
E's transition fix adds 35 lines / 1 method; E updated current
mirrors to 1830/41 and PHPUnit 718/10102, historical
fix-r18/audit-r19 bullets keep 1443/710/9788).

**GW21 0.75 is inadequate at 1830 lines — repriced to 0.95.**
Arithmetic: the r17 price was core 0.60 = three seam extractions
× 0.20 + QA 0.10 + delivery/docs 0.05, and audit r19 already
recorded 0.75 at 1443 lines as adequate with **no slack**. The
class then grew +352 lines / +8 methods in A (force/batch refusal,
shutdown queue seam, child-event reverse lookup) and +35/+1 in E
(status-transition seam): 1443 → 1830 (+27%), 32 → 41 methods, and
the split now has **four** natural seams, not three. Proportional
check: 0.75 × 1830/1443 = 0.95. Repriced GW21 = core **0.80**
(four extractions × 0.20) + QA 0.10 + delivery/docs 0.05 =
**0.95**; entry total GW8 1.10 + GW21 0.95 = **2.05** person-days,
updated in every current mirror (ledger title/current/accounting/
gate intro/GW21 row/capacity/entry program, G2 header/progress/
buffer/item 20/phase-3 entry, BUILD-STATE main paragraph, and the
governing checkpoint label everywhere). Entry work stays **out of
gate/load/buckets/owners**: gate 0.55 and load 7.30 are unchanged
by the repricing. Entry capacity still fits 2 working days
(per-owner 1.6 at 80% focus; theme 1.10 bottleneck headroom 0.50,
core now 0.80, QA 0.10, delivery 0.05).

**Live defect found and fixed by E (disclosed): REST child restore
left the grouped parent stale.** Child trash via REST resynced the
parent to `["950000","950000"]`, but restore via the standard Woo
shape `PUT /wc/v3/products/{child} {status:publish}` fired no
`untrashed_post` (A's hook), so seller+admin parent rows/lookup
stayed 950000 while the published 900k child was back — the same
stale-parent class as audit r19 §2.1, on the restore surface the
seller actually has (no untrash link in the seller trash list;
admin untrash link shape was exact). Minimal fix in the same
seam: `queueParentSyncOnStatusTransition` on
`transition_post_status` (`RestDispatchGuard.php`, registered in
`registerVariationParentSync`): a publish-ness change queues the
same reverse-`_children` shutdown-11 sync (plus own sync for a
restored grouped/variable parent); trash entry excluded
(`wp_trash_post` already queues), creation transitions
(new/auto-draft/inherit) never queue. This also covers
publish → draft/private child unpublish and draft → publish
republish, both probed live exact. Regression assertions added
inside the existing r19 tests (transition shapes + controls +
register wiring; mutation: method early-return → 1 failure,
restored hash-identical). No other code changed by E.

Harness shapes corrected during live passes, disclosed: generic
`/batch/v1` Woo subrequests are **400 `rest_batch_not_allowed`**
seller+admin (Woo routes do not opt into WP generic batch; there
is no `/wc/v3/batch` route) — the architect's generic-batch shape
is not reachable over HTTP, parent untouched exact, and the
one-request consume proof live is bulk variation+parent plus
products/batch items below, with the batch-sequence consume
itself unit-locked by A; products/batch variation items error
per-item (seller 403 cannot-edit, admin 404 invalid-product-id,
fail-closed, parent item still processed exact); seller priced
parent item in products/batch is refused only on the retained
shape (planted `_regular_price` 1000000, deep-cut item
`price_guard_rejected` audited, parent exact — the plain grouped
priced item is confirmed-audited, rows exact); seller
variable→grouped conversion audits `product_trash_rejected` ×3
for the variations Woo tries to permanently delete (MetaCap
backstop, rows exact); seller trash audits the designed
`product_trashed` event and variation creates audit
`price_single_confirmed` token-overlap against earlier fixtures —
rejection-audit deltas are what the table counts. First full pass
36/53 with the harness-shape/expectation items above plus the
REST-restore defect; final pass **70/70**.

## 2. Full suites (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK (718 tests, 10102
  assertions)** default, `--order-by=reverse`, random seeds
  **42424242** (was red 2 failures pre-r19), 42, 20261219,
  7770019, all same counts, 1 pre-existing PHPUnit deprecation
  on random. A baseline 718/10092 + 10 E assertions.
- Vitest full + coverage: **527/527 tests, 32/32 files**; coverage
  lines **94.13%**, branches **79.29%** this run, gate green — the
  top of the mirrored range **94.09-94.13 / 79.25-79.29**.
  PHP coverage CI-only (GW2).
- `check:css-bundles` 18 files no drift; `check:font` 58976 bytes;
  `check:growth-cap` green PricingHooks **+47** (2299, headroom 3),
  MetaCapGuard **+49** (3016, headroom 1), Panel **+29** (1819;
  baseline 2252/2967/1790, cap +50, no reset);
  `check:version` 1.0.0+94adc760; `check:woo-versions` green.
- Package recount: **132 entries, 34 derivatives, 41 required**,
  0 leaks, **1,244,605 bytes**, sha256 `d7bfa15f…` (unchanged;
  core changes are not in the theme zip).
- `php -l`: 152 files (90 production + 62 tests/php) clean;
  `node --check`: 23 files clean.
- Playwright `--list` only: gate 65 tests/4 files, visual matrix
  23 tests (not executed by E).
- Denominator machine recount: src+inc+template-parts = 83 of 90
  production PHP, 7 named shells — **83/90** unchanged, no new
  production file. `RestDispatchGuard.php` 1830 lines / 41 methods
  (uncapped; GW21 repriced 0.75 → 0.95 above).
- Graph exact locks green (Vitest): initial **16623** (headroom
  309), apply **1498/1500** (headroom 2), session **26545/27282**.

## 3. Live WP — strict protocol + probes

Protocol: marker `/tmp/jaam-live-owner` checked stale first (none),
taken atomically; home **200** preflight; DB backup
`jaam-fix19-e-backup.sql` **533,992 bytes, 65 CREATE TABLE**
verified before mutation; inherited `_jaam_*` postmeta/usermeta
0/0 cleaned with jaam transients/index options, 13 inherited
`wp_jaam_*` tables dropped; theme + core symlinks switched to the
clone; restart; home 200; core active clean (7 tables). Fixture:
seller `r19e_seller` (`jaam_shop_manager`, `edit_products` +
`edit_shop_orders` + `jaam_edit_prices`, `manage_options` false),
admin, published children 900000/950000 with draft 50000 child
listed. Surfaces are real HTTP shapes: REST cookie + `rest-nonce`
create/PUT/DELETE/batch and wc-analytics force delete; variation
REST create; quick edit via real `admin-ajax.php` `inline-save`;
bulk edit via real `edit.php` POST (`bulk_edit=Update`, incl.
variation+parent in one request); admin untrash via the trash-list
link. Fixture-only steps disclosed: child/parent seeding and stale
`_price` rows + lookup and retained `_regular_price` planted
directly via wp-cli eval. Before/after rows, lookup min/max,
rejection-audit delta and response-body price checked per probe;
rate-limit transients cleared before refusals. Final pass
**70/70 checks PASS** (first pass and defect in §1).

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | Generic `/batch/v1` [variation POST, parent PUT] seller+admin; variation create under grouped + routine parent PUT | batch subrequests 400 `rest_batch_not_allowed` (unreachable shape, disclosed); variation/PUT exact after shutdown | parent rows `["900000","950000"]`, lookup 900000/950000, zero rejection audit |
| 2 | Products/batch [variation item, parent item]: seller retained deep-cut refused, admin routine | exact | seller parent item `price_guard_rejected` audited once, rows/lookup exact; admin exact zero audit; variation item fail-closed per-item error |
| 3 | Conversion variable→grouped via products/batch, seller+admin | exact | rows `["900000","950000"]`, lookup exact, zero rejection audit (seller variation-delete backstop `product_trash_rejected` ×3 disclosed) |
| 4 | Grouped child trash / REST restore / unpublish / republish seller+admin; admin untrash link; admin force + batch delete child | exact each step | trash/unpublish → `["950000","950000"]` lookup 950000; restore/republish/untrash → `["900000","950000"]`; force → 950 pair; batch delete → rows [] lookup null; zero rejection audit |
| 5 | Parent trash, child trash while parent trashed, parent REST restore, seller+admin | exact | parent trash rows stand; restore resyncs to `["950000","950000"]`, zero rejection audit |
| 6 | Seller force single / batch delete (+create item) / force parent / variations batch / wc-analytics force; seller trash+restore; admin force+batch | refused / preserved / unaffected | each seller shape 403 Persian («حذف دائمی… چیزی حذف نشد»), one rejection audit, nothing deleted/created; trash+restore work; admin force/batch delete succeed |
| 7 | Quick/bulk stale grouped + bulk variation+parent one request, seller+admin | exact resync | planted `["50000","950000"]` → `["900000","950000"]`, lookup 900000, zero audit |
| 8 | Create grouped + P1 no-type PUT `grouped_products`, seller+admin | exact | 201/200, response price 900000, rows/lookup exact, zero rejection audit |

After probes: DB restored from backup, theme symlink restored to
`jaamstore-theme`, core symlink removed, restart, home **200**,
**6 products**, only user `reza`, 65 tables (13 inherited
`wp_jaam_*` back), marker removed — all verified.

## 4. Docs sync

- **GW23 0.70 spent/closed** — live (1–8) proves queue-consume
  shapes reachable over HTTP (bulk variation+parent, products/batch
  refused/routine parent, conversion), grouped child
  trash/restore/unpublish/republish/force/batch-delete parent
  resync, seller force/batch/analytics delete refusal with
  trash/restore preserved and admin unaffected, quick/bulk and
  create/P1 spot unchanged, seller+admin, exact rows/lookup, zero
  rejection audit on heal/resync, refusal-only audit on refused
  shapes. Ledger GW23 row remaining 0; gate base 1.25 → **0.55**
  (GW2–GW5 0.45 + GW11 0.10), total load 8.00 → **7.30** (7.55
  with conditional GW6 reserve), G2S−2 bucket 5.75 → 5.05, owners
  core 1.05 → 0.50, QA 3.55 → 3.45, delivery 1.20 → 1.15, QA
  bottleneck 3.15/0.85 → 3.05/0.95 (GW6 full 3.30, second red
  3.55). Synced in ledger, G2 and BUILD-STATE (main paragraph,
  session row fix r19, calibration head at this report, explicitly
  not a work duration; no duplicate heartbeat — orchestrator
  appends); PHPUnit 718/10102, growth +47/+49/+29,
  RestDispatchGuard 1830/41, GW21 repriced 0.95 (entry 2.05),
  package 1244605 bytes, session 26545, graph 16623, apply 1498,
  coverage range 94.09-94.13/79.25-79.29 in current mirrors.
- **GW21 repriced 0.75 → 0.95** entry-program (arithmetic §1;
  GW8+GW21 = 2.05 before phase-3 code, out of gate/load, 2-day
  entry capacity stands). **GW11 0.10 stays open**: no fix in r19,
  no recorded acceptance.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**, actuals 0/62; no promotion in
  rounds 6–19. Denominator **83/90**. G2 still **red, unsigned**,
  accepted value zero. Next: confirmation audit r20; local commit
  only as an explicitly incomplete checkpoint with average above
  9.5 AND no proven fixable defects (label: G2 red unsigned,
  accepted 0%, ledger 28/33/1, remaining 6.75+0.55 gate work,
  GW11 0.10 open, GW23 spent by E live proof, T58 open, T56
  undecided, GW8 1.10 + GW21 0.95 before phase-3 code, no push).

## 5. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), 368 plan docs / 376 scanned docs, allowlist 66,
stable on re-run except timestamp.

## Not claimed closed

G2 signatures/session, T58 operator/data, T56 coupon-cap source,
GW11 lazy tab-5 limitation, GW8+GW21 split (incl.
RestDispatchGuard 1830-line split/cap debt at repriced 0.95,
PricingHooks headroom 3), generic `/batch/v1` Woo subrequests
(400 `rest_batch_not_allowed`, WP/Woo route opt-in absent — batch
consume unit-locked, bulk/products-batch shapes live), seller
variation REST update/delete cap denial (fail-closed), merchant
data, push/CI, PHP coverage measurement, Playwright execution,
actuals. No gate pass claimed.
