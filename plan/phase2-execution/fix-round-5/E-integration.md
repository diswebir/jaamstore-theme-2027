# Phase 2 fix round 5 — Integration E

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, large uncommitted phase-2 tree. No commit, no push.
Audit round 5 average **9.445/10** (75.56/8), below the 9.5
threshold; no phase-3 entry. G2 stays **red and unsigned**.
Reza's G1 "no meeting / no signatures" decision is not assumed to
extend to G2: the owner question stands — whether that exemption
extends to the G2 session, signatures, and announce-by-2026-12-24;
until answered, the G2 deadlines stand. Nothing owner-side was
faked: no signatures, dates, actuals, CI results, or real seller
data were invented.

Inputs read: `fix-round-5/{A,B,C,D}.md` and
`audit-round-5/synthesis.md`.

## 1. Coordination fixes

### Remaining PHPUnit failure — fixed at the contract, not the text

The one failure left at C time was
`Phase2FixRound4ETest::testMigrationWarningsStructuredAndBanner`
expecting the old banner wording. B intentionally replaced it with
plain Persian, so the test was updated to B's contract (production
text not reverted): it now asserts «تنظیمات به نسخه تازه منتقل شد
(از نسخه ۱ به ۲)», the plain-Persian permanent-deletion sentence,
absence of the jargon «کلیدهای ناشناخته»,
`<code dir="ltr">legacy_key</code>`, and the export/backup
instruction for the `manage_options` context.

### Held-approve Persian branches

`PriceEditor.php` gained distinct branches A had flagged missing:
`held_writer_error` («قبول ردیف انجام نشد: هنگام ثبت قیمت خطای
داخلی رخ داد؛ قیمت فعلی محصول سر جایش ماند و ردیف همچنان در صف
تصمیم است؛ دوباره تلاش کنید.») and `held_row_invalid` («قبول
ردیف انجام نشد: این ردیف دیگر معتبر نیست؛ قیمت فعلی محصول سر
جایش ماند و ردیف همچنان در صف تصمیم است تا ردش کنید.»), beside
the existing `held_conflict` / `held_superseded` / generic
branches. Regression assertions added in `Phase2FixRound4ETest`.

### Package counts 132 / 34 / 41

Verified end to end: **132 entries, 34 derivatives, 41 required
runtime entries**, 0 `assets-src`, 0 `served_original=false`
originals, **1,228,209 bytes**, sha256
`129594b0917e34148775155745c18e7a3cdeed765e65e626b08d462ef2c6a1ad`.
`REQUIRED_PACKAGE_ENTRIES` (41, including `assets/js/admin-apply.js`)
and the 34 derivatives are locked in
`tests/js/phase2-fix-round5-e.test.mjs`.

### Panel graph ratchet — headroom 124

Initial graph measured exactly: `admin-panel.js` 13,680 +
`admin-shared.js` 2,481 + `tinymce-table.js` 647 = **16,808** gzip
source bytes against the ratchet cap−1500 = **16,932**; headroom
**124**. Lazy chunks: `admin-price.js` 3,330, `admin-picker.js`
1,949, `admin-tools.js` 2,354, `admin-apply.js` 1,391,
`timings-admin.js` 229, `admin-metabox.js` 6,218. The exact total
and headroom are locked in the E Vitest file. B consumed the
headroom from 1,141 (audit r5) to 124; the ratchet stays at
cap−1500 and the next panel feature must split or trim rather than
silently eat it.

### Audit catalog sync

Governing catalog `05-security-threat-model.md` §7 now carries the
events A added: chunked continuation slices emit
`price_batch_chunk` with slice progress (intent once at first
claim, completion only at seal); `order_note_deleted` before
deletion, refund-cap holder only, seller attempt rejected and
audited; `order_meta_changed` for legitimate order-meta change;
`order_meta_rejected` for protected/money/internal meta
rename/add/delete attempts. The phase-2 panel doc points at that
catalog instead of keeping a second one.

### T56 coupon cap — priced residual, not an unsafe mechanism

Reza's recorded decision (2026-12-17): coupon/discount limits are
read from WooCommerce coupons, not hardcoded as theme law.
`CouponCapGuard::MAX_PERCENT = 30.0` is still hardcoded. E checked
feasibility and did **not** implement a fake reading mechanism:
WooCommerce has no global "maximum seller coupon percent" setting;
a per-coupon amount is set by its creator, so reading the ceiling
from the seller's own coupon is circular; deriving it from the
largest admin coupon is unsafe (an admin 90% campaign coupon would
silently raise the seller ceiling with no separate decision). The
30% cap therefore stays as a temporary fail-closed security cap,
explicitly not claimed as final theme law, documented in the panel
doc. The owner must name the exact source/mechanism: (1) an admin
coupon template whose limits define the seller ceiling, (2) a Woo
settings option administered by admin, or (3) remove the cap
entirely with explicit risk acceptance / audit-only. Residual
stays priced in the ledger at **0.25 person-days** (owner mechanism
decision + implementation + tests + live aggregate evidence in one
fix session); T56 remaining does not drop.

### GW9 growth-cap gate — implemented

ADR-027 GW9 landed: baseline `scripts/growth-cap-baseline.json`,
checker `scripts/check-growth-cap.mjs` (fails any listed file
growing more than `maxNetGrowthLines = 50` over baseline, naming
file/current/baseline/delta/cap and requiring a seam split or a
written ADR-027 exemption), `check:growth-cap` package script, a
mandatory CI step in `.github/workflows/plan-consistency.yml`, and
Vitest locks (exact baseline, negative temp-dir case: +151 fails,
+150 passes, CI presence/order, `main()` coverage). Final line
counts: `Panel.php` **1788**, `PricingHooks.php` **2180**,
`MetaCapGuard.php` **2875** — deltas vs the D baseline +46 / +284 /
+950 (the last including +17 from E's live-found meta-AJAX fix).
Checker green, all deltas +0 against the new baseline. Baseline
updates happen only at round integration with the delta recorded.
GW9 is spent/zero.

## 2. Full suites and checks (final tree)

- PHPUnit: **462 tests, 5,599 assertions, OK** (portable PHP,
  3.716s, 42.50 MB). Includes E's `Phase2FixRound5ETest` (3 tests).
- Vitest + coverage: **25 files, 486/486 passed**; coverage gate
  green ("denominator non-empty and thresholds met"). All files:
  statements 91.41, branches **78.80**, functions 90.63, lines
  **94.46**. `admin-panel.js` lines 95.13 / branches 72.82;
  `admin-apply.js` lines 100 / branches 83.33;
  `check-growth-cap.mjs` lines 95.45 / branches 76.92.
- CSS bundles: **18 files, no drift**.
- Asset version: **1.0.0+94adc760** matches JS graph content.
- Woo template versions: green, archive-product **8.6.0**,
  single-product **1.6.4**.
- Font: **58,976 bytes** (cap 131,072), cmap 364, glyphs 824,
  wght axis 400–900, sha256
  `caf60dbcb74f9fe2533b4af995db412898f8f4822c978c42e45bf32e6d52c103`.
- Growth cap: green (1788 / 2180 / 2875, deltas +0, cap +50).
- Package: **132 / 34 / 41**, 1,228,209 bytes, sha256 above.
- PHP lint: **120 files, 0 failures** (`wp-content` + `tests/php`).
- Node check: **57 files, 0 failures** (theme JS + scripts +
  tests/js + tests/e2e).
- Playwright list only (E did not execute): gate specs
  axe-fixture + keyboard-fixture + boundary-bridge + phase2-admin =
  **65 tests in 4 files**; visual-matrix spec = **23 tests in 1
  file** (C executed 23/23 live, CLS 0; E listed only).
- PHP coverage denominator recount: **76** production files of
  **83** wp-content PHP, 7 named shells excluded; unchanged.

## 3. Live WordPress — strict protocol and A's 13 probes

Protocol: atomic marker `/tmp/jaam-live-owner` taken (no stale
marker); DB backup `jaam-fix5-e-backup.sql` **526,673 bytes, 65
CREATE TABLE** statements verified before any mutation; theme and
core-plugin symlinks switched to the clone; admin password read
only from `~/workspace/wordpress-test/.env` and never printed;
home **200** with **6 products** before probes. After all probes:
DB restored from the backup, uninstall copy DB dropped and copy
removed, theme symlink restored, core symlink removed, web
restarted, home **200**, **6 products**, only WooCommerce active,
marker removed.

Fixture: seller `r5e_seller` (role `jaam_shop_manager`,
`jaam_refund_orders=false`, `edit_shop_orders=true`), customer,
main/sale/held/chunk/no-JS products, two admin 10% coupons, paid
order (completed, total **9,400,000**: lines 10,000,000, coupons
−2,000,000, shipping 500,000, tax 900,000, fee 0), unpaid order,
admin refund 100,000, order note, custom + `_jaam_seller_coupon`
meta. Probe-shape corrections, disclosed honestly: Woo order-item
AJAX takes a serialized `items` string (first A3/A6/A12 shapes
were wrong and re-probed corrected); the REST nonce must come from
`var jaamPanel` (first extraction caused
`rest_cookie_invalid_nonce`); the first tax-wipe fixture lacked
line taxes, was corrected, and re-probed.

Results (seller attacks all refused with zero money change unless
stated):

1. Delete refund: single and array `refund_id` both **403**,
   refund survived, `refund_attempt_rejected` audited.
2. Delete order note: seller **403**, note survived; admin delete
   200, note gone, `order_note_deleted` audited once.
3. Cross-order item IDs (correct `items` payload, unpaid order +
   paid line): `woocommerce_save_order_items`,
   `woocommerce_calc_line_taxes`, and save-first
   `woocommerce_add_order_item` all **403**; paid/unpaid totals and
   stock (48) unchanged.
4. REST paid-order direct props, all **403**: raised
   `discount_total`, `shipping_total=0`, `total_tax=0`,
   `customer_id`, fake `transaction_id`, changed `payment_method`,
   `coupon_lines: []`, zeroed `tax_lines`,
   `meta_data _order_total=1`, qty cut, subtotal cut
   10,000,000→8,500,000, coupon subset echo. Paid total stayed
   9,400,000; coupon usage, transaction, customer unchanged.
5. Remove order tax: seller **403**; tax row survived at 900,000.
6. Qty/subtotal: AJAX qty 2→1 with total constant **403**; REST
   qty and subtotal cuts **403**; stock stayed 48.
7. Coupon echo: subset **403**; exact echo of both coupons +
   customer note **200** with total/usage unchanged; batch exact
   echo **200** zero change; batch `coupon_lines: []` **403** zero
   change.
8. Sale date: pulling the future 50% sale's `date_on_sale_from`
   to today **403 `price_guard_rejected`**, persisted value
   unchanged; postponing it **200**, value moved later.
9. Held conflict retry (targeted product): preview/apply held the
   1,000,000→500,000 row; admin moved current price to 900,000;
   approve showed the conflict text, row stayed queued, price
   stayed 900,000; current price restored to 1,000,000; approve
   retry applied, price **500,000**. Held queue shows regular +
   sale prices and plain-Persian hold reasons.
10. Order meta: seller add `_order_total` **403**, add `_jaam_x`
    **403**, delete persisted `_jaam_seller_coupon` via `post_id`
    **403** and meta survived; `order_meta_rejected` audited.
    Legitimate seller add is refused by Woo itself
    (`missing_capabilities`) and — after E's fix below — writes no
    falsified `order_meta_changed` row.
11. INF fee: `amount=1e999` and `amount=2000%` on the paid order
    both **403**; a normal 50,000 fee on the unpaid order **200**,
    unpaid total 5,000,000→5,050,000, paid unchanged.
12. Tax wipe (with real line taxes set): save-items without
    `line_tax`/`line_subtotal_tax` **403** (not 500); subtotal-tax
    cut to 0 with line tax intact **403**; paid total/tax stayed
    9,400,000 / 900,000.
13. Uninstall on a full test copy (separate DB + copied WP, never
    the main DB): foreign option `jaam_other_plugin_x` and foreign
    postmeta/commentmeta `_jaam_foreign` survived; jaam postmeta,
    HPOS `_jaam_seller_coupon`, audit table, budget transient, and
    the copy's logo file were removed. One residual was found and
    fixed (below); fresh-copy rerun left only the foreign option
    among `jaam%` options.

Chunked apply and panel, live: panel admin **200** with 7 tabs
(identity, contact, header, home, shop, orders, tools); every lazy
tab payload **200** with valid JSON after E's nonce fix; unknown
tab **422**; panel seller **200**. Chunked JSON apply of 30
products at +5%: slice 1 `complete:false`, progress 25/30,
remaining 5, applied 25; slice 2 `complete:true`, progress 30/30,
remaining 0; first/last prices **1,050,000**. No-JS path: plain
apply POST ran one slice and redirected, tab rendered the progress
marker and «ادامه اعمال قیمت‌ها» continue form, plain continue
POST completed, first/last prices **1,050,000**. (C's benchmarks
stand: 50 rows = 2 slices ≈20.5s, 200 rows = 8 slices ≈88.6s,
prefetch halved sync-50 queries 3,417→1,668.)

## 4. Live-found bugs fixed by E, with regressions

1. **`wp_nonce_field()` echo corrupted lazy-tab JSON.** It defaults
   to `display=true` and echoes; three render closures used its
   return value (`PriceEditor.php`, `NotificationsTab.php`,
   `Panel.php` logo nonce), so every lazy-tab AJAX body was
   prefixed with nonce-field HTML and the browser's
   `response.json()` would fail despite HTTP 200. All three calls
   now pass `'_wpnonce', true, false)`. Regression:
   `testNonceFieldNeverEchoesIntoLazyJson` scans production PHP and
   locks exactly 3 calls, all display=false. Live re-probe: all 7
   tabs valid JSON.
2. **Order-meta AJAX guard read the wrong order ID and falsified
   the audit trail.** Woo's CustomMetaBox sends `post_id`;
   `MetaCapGuard::guardOrderMetaAjax()` read only `order_id`, so
   deletes were judged against an empty persisted shape and audit
   rows carried `order_id=0`; worse, a legitimate seller add was
   audited `order_meta_changed` at priority 0 and then refused by
   Woo (`missing_capabilities`), falsifying the trail. Fix: read
   `order_id ?? post_id`; audit `order_meta_changed` for non-admins
   only when Woo's own cap gate would apply
   (`manage_woocommerce` + `edit_others_shop_orders`); blocked
   attempts are still refused and audited `order_meta_rejected`.
   Regression: `testMetaAjaxReadsPostIdAndDoesNotFalsifyChanged`.
   Live re-probe: protected delete 403 and survives; legit add
   refused by Woo with no new changed row.
3. **Uninstall leftover `jaamstore_rebuild_progress`.** The phase-1
   option survived uninstall on the test copy; added to the
   enumerated uninstall options in `jaamstore-core.php`.
   Regression: `testUninstallRemovesRebuildProgressOption`; fresh
   uninstall copy proved removal with foreign data intact.

## 5. Docs sync — honest recount

- Task ledger: **28 built / 33 partial / 1 open (T58)**, estimates
  16.0 / 20.0 / 1.0 of 37.0; remaining unchanged at **6.75**
  (28×0, 20×0.10, 5×0.05, 3×0.25, 4×0.50, 1×0.75, 1×1.0). No task
  was promoted by E; T53 stays 0.10, T56 stays 0.25 with the exact
  residual and owner options above.
- Gate work: GW7 **0.50 spent/zero** (C's chunked apply landed and
  E live-verified JSON progress + no-JS continue); GW9 **0.10
  spent/zero** (gate implemented by E). Remaining gate base
  GW2 0.25 + GW3 0.10 + GW4 0.05 + GW5 0.05 = **0.45** (was 1.05).
  GW6 conditional reserve 0.25 and GW8 phase-3 entry 1.10 stay
  separate; GW1 already spent. GW4 stays priced for the final
  pre-G2 refresh after audit r6 even though E refreshes now.
- Total load task + gate base = **7.20** (was 7.80); with GW6
  reserve **7.45** (was 8.05). Owner load: template 1.65, QA 3.45
  (3.70 with GW6), core 0.50, security 0.45, delivery 1.15.
  Deadline load: G2S−5 0.15, G2S−4 0.20, G2S−2 **4.70** (was
  5.30), G2S−1 2.15. QA cumulative to G2S−2 is **3.05 / 4.0**,
  margin **0.95** (was 0.85); core cumulative 0.50. The
  7-working-day floor and 10-day ceiling are unchanged.
- G2 record: still **red, unsigned, accepted value 0%**, 20 items /
  13 active; header, evidence, and items 9/10/20 synced to the
  spent GW7/GW9 and final baselines. The owner question (G1
  exemption vs G2 session/signatures/announce-by-2026-12-24) stands
  unanswered; push only on Reza's instruction, by G2S−5.
- BUILD-STATE and `integration.md` synced with the same numbers;
  `refrence/` untouched.

## 6. Plan-consistency checker

First E run was red with 8 failures: the 3 audit-round-5 budget
hits D left (`merchant.md:165`, `seo-perf.md:222`, `ux-ui.md:111`),
2 budget hits in the G2 evidence bullets, a budget hit and a
549-cell hit in `fix-round-5/C.md` (549 is the not-yet-runnable
subset of the 567-cell matrix, not a rival total), and C's visual
evidence `manifest.json`, which the checker rejects outside the
canonical `tests/visual/manifest.json` path. Fixes: 6 fingerprinted
`ALLOW8` entries added (file + pattern + full-line sha256 + reason;
auditor report text untouched), hashes regenerated with
`scripts/refresh-allowlist-hashes.py`, and the evidence file renamed
to `visual-evidence/evidence.json` with C's reference updated — it
is run evidence, not the canonical visual manifest, which still
does not exist. Final checker: **GREEN, 0 failures, 1 warning**
(the missing canonical visual manifest, owner JS-P0-T05), allowlist
**58 entries**, 201 documents + 3 JSON files scanned, 389 tasks
parsed. Stored output refreshed last with the exact stdout and
verified stable on rerun (same tree hash; only the run timestamp
differs).

## 7. Honest remainders for audit round 6

- T56: owner must name the coupon-cap source/mechanism; 0.25
  person-days priced; interim 30% fail-closed cap is not theme law.
- PHP coverage and e2e/axe on the CI path exist only after a push;
  the first CI run can go red (GW2/GW3/GW6 priced).
- Owner items open: G2 session/signatures/push decision, deferrals,
  real seller data, actuals, ADR-026, JS-P0-T42/T43 probes.
- Visual matrix: only the runnable 23/23 subset is proven; the
  remaining cells belong to phase 4–7 templates.
- Panel graph headroom is only 124 bytes under the ratchet.
- God-class seam splits (GW8 / phase 6) remain priced; the growth
  gate now blocks silent net growth over 50 lines per round.
- Actuals are unrecorded, so the buffer trigger stays uncomputable
  at its 9.55 threshold.
- Media-stack and header/home payload residuals from C stand.
