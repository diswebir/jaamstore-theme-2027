# Phase-3 entry — E (integration, GW8-B + GW21-A)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `33dc6d6`
(phase-2 incomplete checkpoint), GW8-B + GW21-A uncommitted on
top. No commit, no push, `refrence/` untouched. Inputs read:
`GW8-B.md`, `GW21-A.md`, BUILD-STATE tail, ledger GW8/GW11/GW21
rows + entry programme, G2 phase-3 entry condition.

## 1. Combined verify (final tree)

- PHPUnit full (portable PHP 8.4.23): **OK 732 tests / 10829
  assertions** default, `--order-by=reverse`, and
  `--order-by=random --random-order-seed=42424242` (1
  pre-existing PHPUnit deprecation on the seed flag).
- Vitest full + coverage: **527/527 tests, 32/32 files**;
  coverage lines **94.09%**, branches **79.25%** this run, gate
  green — bottom of the mirrored range 94.09-94.13 /
  79.25-79.29. PHP coverage CI-only (GW2).
- Bundles/graph: `check:css-bundles` 18 files no drift;
  `check:font` 58976 bytes; `check:version` 1.0.0+94adc760;
  `check:woo-versions` green. Graph exact locks green (Vitest):
  initial **16623** gzip (headroom 309), `admin-picker.js`
  **2195/2250**, `admin-apply.js` **1498/1500** (headroom 2),
  session **26545/27282**. No JS file touched by GW8/GW21.
- Growth caps, all 9 rows (`check:growth-cap` green):
  PricingHooks baseline 2252 current 2299 **+47** (headroom 3),
  MetaCapGuard 2967→3016 **+49** (headroom 1), Panel 1550
  **+0**, RestDispatchGuard 515 **+0**, TypeClearSync 450 **+0**,
  PostSavePriceReview 375 **+0**, GroupedChildSync 439 **+0**,
  ParentPriceSync 338 **+0**, ProductTypeSlug 84 **+0** (cap
  +50 each). PanelOnboarding 207 + PanelSearch 168 are the GW8
  seam files (Panel 1819→1550).
- Denominator machine recount: core `src/` + theme `inc/` +
  `template-parts/` = **90 of 97** production PHP, 7 named
  shells excluded — matches `phpunit.xml.dist` comment and the
  `fix-round4-b` lock (GW8 +2 theme, GW21 +5 core).
- Package recount: **134 entries** (132 + PanelOnboarding +
  PanelSearch), **34 derivatives, 41 required**, 0 assets-src
  entries, 0 served_original=false originals (name + content
  sha256), **1,247,621 bytes**, sha256 `627d90d0…`.
- `php -l`: **162 files** (97 production + 65 tests/php) clean;
  `node --check`: **23 files** (14 theme JS + 9 scripts) clean.
- Playwright `--list` only: gate 65 tests / 4 files (not
  executed by E).

**No integration code defect found; no code changed by E.**
Live first passes were harness-shape only, disclosed in §2.

## 2. Live WP — strict protocol + probes

Protocol: marker `/tmp/jaam-live-owner` checked first (absent,
not stale), taken atomically (`O_EXCL`); home **200** preflight;
DB backup `jaam-entry-e-backup.sql` **534,753 bytes, 65 CREATE
TABLE** verified before mutation; theme + core symlinks switched
to the clone; inherited `_jaam_*` postmeta/usermeta cleaned
(0 before, 0 after) plus price-result/audit-rate-limit
transients; inherited DB carried core already-active with 13
`wp_jaam_*` tables from prior rounds — dropped, core
deactivated and freshly activated from the branch (7 core
tables), restart, home 200. Fixture: seller `entry_e_seller`
(`jaam_shop_manager`, `jaam_edit_prices` + `edit_products`,
`manage_options` false), admin `reza`. Surfaces are real HTTP:
panel GET (plain HTTP = no JS), `admin-ajax.php`
`jaam_panel_search_items` with the `jaamPanel` nonce, REST
cookie + `rest-nonce` (`wc/v3`, `wp/v2/product`). Fixture-only
steps disclosed: seller/children/grouped/sacrificial creation,
price-result transient planted via wp-cli, audit rate-limit
transients cleared before the refusal probe. Harness-shape
fixes between passes (no tree change): admin password key,
panel nonce scrape (`jaamPanel` config, not first hidden
field), lookup decimal format. Final pass **45/45 checks PASS**.

| # | Probe | Result | Evidence |
|---|---|---|---|
| 1 | Panel seller+admin | 200, 7 tabs, onboarding seam markup | tabs identity/contact/header/home/shop/orders/tools both roles; `jaam-onboarding` present; no GW11 notice when clean |
| 2 | Search seller+admin | exact hit | `Iphone` → product 11 both roles, 200 |
| 3 | GW11 pending-result notice, no JS | visible before tablist, not consumed | notice at byte 32374 < tablist 42677, links `#jaam-tab-shop`; transient still present after full load; result-detail markup **not** in page (detail needs shop-tab JS); `draft_saved` shows no notice |
| 4 | REST grouped create sync (admin) | exact | grouped 41, `_children` canonical `a:2:{i:0;i:39;i:1;i:40;}`, `_price` rows `["900000","950000"]`, lookup 900000/950000 |
| 5 | Grouped child trash resync (seller `DELETE /wp/v2/product/{child}`, no force) | trash pass + resync exact | child trash 200; parent rows `["950000","950000"]` lookup 950000; admin restore → rows `["900000","950000"]` |
| 6 | Singular force-delete seller `DELETE /wp/v2/product/{id}?force=true` | clean audited 403, product stands | 403 `price_guard_rejected`, reason `product_force_delete_forbidden`, Persian trash message, audit +1 exactly, child still publish |
| 7 | Singular force-delete admin; trash `force=false` seller | both pass | admin force 200 product gone; seller trash 200 status trash |
| 8 | Type-clear purge (admin REST PUT simple→variable) | price meta purged | before regular 1000000 / sale 500000 / rows `["500000"]`; after type variable, regular/sale empty, rows `[]`, lookup NULL/NULL |
| 9 | Search probes 6×1 (seller, one query per published product) | 6/6 exact single hits | Iphone→11, Samsung→12, Xiaomi→13, MOBO→14, SIERRA→15, Macbook→16 |

After probes: DB restored from backup, theme symlink restored
to `jaamstore-theme`, core symlink removed, restart, home
**200**, **6 products**, only user `reza`, 65 tables, marker
removed — all verified.

## 3. Docs sync (spend + GW11 residual)

- **GW8 1.10 spent/closed** — Panel seam split
  (PanelOnboarding + PanelSearch, Panel 1819→1550) +
  VIEW_CAPABILITIES mirror test, live panel/onboarding/search
  seller+admin (probes 1–2, 9). Ledger GW8 row remaining 0.
- **GW21 1.00 spent/closed** — RestDispatchGuard 1954/44 split
  into 515 + TypeClearSync 450 + PostSavePriceReview 375 +
  GroupedChildSync 439 + ParentPriceSync 338 + ProductTypeSlug
  84, every resulting class growth-capped at split size;
  singular `wp/v2/product` force-delete widening live-proven
  (probe 6–7), grouped trash resync / type-clear purge / REST
  grouped create sync live-proven (probes 4–5, 8). Ledger GW21
  row remaining 0.
- **Entry work done (2.10 spent).** Phase-3 code still needs
  G2 disposition (pass or Reza's explicit named decision
  recorded in G2) **+ commit + 2 working days** after the
  later of commit/G2 disposition — entry completion alone does
  not start phase 3. Synced in ledger (title, GW8/GW11/GW21
  rows, entry programme), G2 (header, entry condition) and
  BUILD-STATE (phase-2 line + heartbeat). Entry stayed out of
  gate/load/buckets: gate **0.55**, load **7.30** unchanged.
- **GW11 fix recorded, residual honest, 0.10 stays open:**
  persisted notice is visible on a plain no-JS panel load
  before the tablist and the transient is not consumed by the
  peek (probe 3) — but the result **detail still needs JS**
  (shop tab) and the transient still expires after **600s**;
  a no-JS user sees that a result waits, not its contents.
  Closing GW11 needs owner acceptance of that residual or the
  remaining price for full no-JS result rendering; neither is
  recorded, so GW11 0.10 remains in gate 0.55 / load 7.30.
- Ledger unchanged in count: **28 built / 33 partial / 1 open
  (T58)**, remaining **6.75**; no promotion. Denominator
  **90/97**. G2 still **red, unsigned**, accepted value zero.
  No commit/push by E; the entry tree is uncommitted on
  `33dc6d6`.

## 4. Checker

Refreshed **last**, after all doc edits: stored
`plan-consistency-output.md` is the exact stdout of the final
run, green (0 failures, 1 warning — visual manifest absent,
owner JS-P0-T05), stable on re-run except timestamp. Counts
and allowlist in the stored output itself.

## Not claimed closed

G2 disposition/signatures/session, phase-3 code start (needs
G2 disposition + commit + 2 working days), GW11 residual
(detail needs JS, 600s expiry — owner acceptance or remaining
price), T58 operator/data, T56 coupon-cap source,
PricingHooks headroom 3 / MetaCapGuard headroom 1 (splits gate
phase 6), RestDispatchGuard facade methods (30, capped),
hook-callback identity change (`GroupedChildSync`), chunk-URL
versioning note (GW8-B), push/CI, PHP coverage measurement,
Playwright execution, actuals. No gate pass claimed.
