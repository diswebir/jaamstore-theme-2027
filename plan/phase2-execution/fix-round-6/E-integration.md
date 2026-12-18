# Phase 2 micro-fix round 6 — Integration E

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, large uncommitted phase-2 tree. No commit, no push.
Audit round 6 average **9.55625/10** (76.45/8), above 9.5, but
proven defects remained, so micro-fix round 6 ran and a
confirmation audit round 7 follows before any local commit.
G2 stays **red and unsigned**; no phase-complete claim. Owner
questions stand: G2 session/signatures extension, T56 coupon-cap
source (deadline G2S-4), push/CI, T58/T24 data, deferrals,
actuals, ADR-026, T42/T43.

Inputs read: `fix-round-6/{A,B,C}.md`,
`audit-round-6/synthesis.md`.

## 1. Coordination fixes

### PHP coverage denominator recount: 80 of 87

B's sole Vitest failure was the denominator at 83 expected / 85
found mid-round. Final-tree recount is **87** production PHP
files under `wp-content`, **80** in the coverage denominator
(core `src/` + theme `inc/` + `template-parts/`), 7 named shells
excluded. A added four denominator files this round:
`Pricing/VariationBulkGuard.php`, `Pricing/SaleDateClock.php`,
`Roles/OrderIdentityGuard.php`, `Roles/DownloadAccessGuard.php`
(76/83 at fix round 5 → 80/87). The discovery test in
`tests/js/fix-round4-b.test.mjs` and the `phpunit.xml.dist`
rationale were updated to the recount; every production file is
still either in the denominator or a named shell.

### Growth-cap baseline update (ADR-027, all within +50)

Recorded deltas vs the fix-round-5 baseline, updated at this
integration as the gate requires: `Panel.php` 1788 → **1790**
(+2), `PricingHooks.php` 2180 → **2203** (+23),
`MetaCapGuard.php` 2875 → **2921** (+46). All three are inside
the +50 cap; no exemption was needed because A's logic landed
in the four new files above. `scripts/growth-cap-baseline.json`
and the exact-baseline lock in
`tests/js/phase2-fix-round5-e.test.mjs` carry the new values;
`check:growth-cap` is green at delta +0 against the new
baseline.

### Panel rollback continuation UX

The core handler already supported continuation
(`complete`/`progress`/`batch_id`, resubmit runs the next
bounded slice), but the panel rendered no continue form for an
incomplete rollback — after slice 1 the merchant had no path
forward. `PriceEditor.php` now renders Persian progress
(«تا اینجا ۲۵ از ۶۰ ردیف بازگردانده شده و ۳۵ ردیف مانده است؛
برای ادامه دکمه زیر را بزنید.») with a continue form
(«ادامه بازگردانی دسته», same `jaam_price_rollback` action +
nonce + batch id), and a retry form with an honest message on
`claim_lost`/`audit_failed`. A sealed rollback renders neither.
Regression: `tests/php/Phase2FixRound6ETest.php` (2 tests,
10 assertions), and the live probe below saw the form in the
real panel after a 25-row slice.

## 2. Full suites and checks (final tree)

- PHPUnit: **489 tests, 6,058 assertions, OK** (portable PHP
  8.4.23). A reported 487/6,048; +2 tests are E's rollback
  continuation regressions.
- Vitest: **26 files, 499/499 passed**. Coverage gate green
  ("denominator non-empty and thresholds met"); all files
  statements 91.2, branches 79.23, functions 90.52, lines
  94.13. `admin-panel.js` lines 95.1 / branches 74.33;
  `admin-apply.js` lines 100 / branches 88.46;
  `admin-picker.js` lines 99.24.
- CSS bundles: **18 files, no drift**; bundle-admin 6,279
  gzip bytes.
- Panel graph re-measured on the final tree: initial
  **16,459** gzip source bytes (panel 13,331 + shared 2,481 +
  tinymce-table 647), headroom **473** under the cap−1500
  ratchet 16,932 — B's trim held, C's mid-round 17,508
  measurement was pre-trim. Lazy chunks: price 3,447, picker
  2,234 (budget 2,250, headroom 16), tools 2,553, apply 1,470,
  timings-admin 229. Session total **26,392**, which is 890
  under C's fixed session cap 27,282. Chunk URL versioning
  remains the named GW8 residual.
- Font: **58,976 bytes**, cmap 364, glyphs 824, wght 400–900,
  sha256
  `caf60dbcb74f9fe2533b4af995db412898f8f4822c978c42e45bf32e6d52c103`.
- Growth cap: green (1790 / 2203 / 2921, deltas +0, cap +50).
- Package rebuilt from the final tree (C deleted the stale
  zip): **132 entries, 34 derivatives, 41 required runtime
  entries**, 0 `assets-src`, 0 `served_original=false`
  originals, **1,230,618 bytes**, sha256
  `cbeed6c67092de70e00c402a7ba5ee028ff646590471636d921e777f19018102`.
- PHP lint: **127 files, 0 failures** (`wp-content` +
  `tests/php`). Node check: **58 files, 0 failures** (theme JS
  + scripts + tests/js + tests/e2e).
- Playwright list only (E did not execute): gate specs
  axe-fixture + keyboard-fixture + boundary-bridge +
  phase2-admin = **65 tests in 4 files**; visual-matrix =
  **23 tests in 1 file** (C's exact RUNNABLE lock).
- Woo template versions green (archive 8.6.0, single 1.6.4);
  asset version `1.0.0+94adc760` matches the JS graph.

## 3. Live WordPress — strict protocol and A's 8 probe groups

Protocol: atomic marker `/tmp/jaam-live-owner` taken (none
stale); DB backup `jaam-fix6-e-backup.sql` **528,012 bytes, 65
CREATE TABLE** statements verified before any mutation; theme
and core-plugin symlinks switched to the clone; admin password
read only from `~/workspace/wordpress-test/.env`, never
printed; home **200** with **6 products** before probes.
After all probes: DB restored from the backup, theme symlink
restored to `jaamstore-theme`, core symlink and the fixture
upload removed, web restarted, home **200**, **6 products**,
only WooCommerce active, marker removed.

Fixture: seller `r6e_seller` (role `jaam_shop_manager`,
`edit_shop_orders=true`, `jaam_refund_orders=false`,
`manage_options=false`), customer, variable product with two
1,000,000 variations, Tehran sale product (regular 1,000,000,
sale 500,000, window 2026-12-19 00:00 to 2026-12-26 23:59:59
Asia/Tehran), two downloadable products, main/other products,
paid order (completed, total **10,600,000**: main ×2 +
downloadable, shipping 500,000, tax 900,000), unpaid order,
admin refund 100,000, order note, custom + `_jaam_seller_coupon`
meta, download permissions on both orders, 60 batch products
at 1,000,000. Every rejection below was verified zero-change
by table hash/diff (postmeta prices/dates, order + items +
itemmeta, download permissions, price history, audit counts),
not status code alone. Probe-shape corrections, disclosed:
Woo bulk percent is `data[value]='90%'` (not a `value_type`
field — the first run's fixed-90-toman shape was correctly
allowed by the guard); REST/apply nonces must come from the
real pages/forms (session-bound); grant needs `loop`; order
meta AJAX is `woocommerce_order_add_meta` with `order_id`;
the price editor lives behind `jaam_panel_tab5_extra`. The
corrected probes are the evidence; the first run's shape
errors are not counted as passes.

Results:

1. **Bulk variations, seller.** All rejected 403 with zero
   price/date/history change: regular price = 1, deep sale
   100,000, sale-from-regular `90%`, decrease `90%`, increase
   `90%`, `delete_all`, unknown action. Wrong nonce: Woo
   refuses, no audit row. With deep-sale variations
   (500,000 in the Tehran window): schedule pull-from to
   2020, clear-end, and extend-end all 403 zero-change;
   unchanged Tehran schedule echo 200 with identical
   timestamps. Allowed: `+5%` applied to both variations
   (1,050,000), `+15%` with second confirm + reason applied
   (1,207,500), admin bulk set back to 1,000,000 works.
   Setting sale dates on variations with no sale price is
   allowed and audited (no discount exists to expand); the
   later sale-price decision still judges the window.
2. **Tehran sale dates.** REST ISO echo of the exact window:
   200, timestamps identical. Pulling `date_on_sale_from` to
   today: 403 `price_guard_rejected`, persisted window
   unchanged, twice — no day-walk on repeated rejected saves.
   A date-only REST `date_on_sale_to` stores that day's local
   midnight (Woo REST semantics, not the form end-of-day
   rule); the exact-instant echo is the ISO form above.
3. **REST identity/meta, paid order.** All rejected 403
   zero-change (order/items/itemmeta hashes identical): line
   `product_id` swap, `variation_id` swap, shipping
   `method_id`/`method_title` swap, tax `rate_id` swap,
   forged `payment_method_title`, `parent_id`, and `meta_data`
   keys `_order_total`, `_jaam_x`, `_billing_email`,
   `_download_permissions_granted`, `_order_key` (empty-value
   delete shape). Exact identity echo + customer note: 200.
   Ordinary meta update: 200. Paid total stayed 10,600,000.
4. **Audit after proof.** Note delete: wrong nonce → no audit
   row, note intact; seller with correct nonce → 403, note
   intact; nonexistent note → no `order_note_deleted` row;
   admin delete → 200, note gone, exactly one success row.
   Order meta AJAX: protected `_order_total` add with the real
   nonce → 403 zero-change; wrong nonce → no audit growth;
   legitimate seller add refused by Woo
   (`missing_capabilities`) with no falsified
   `order_meta_changed` row.
5. **Downloads.** Grant of a product outside the paid order:
   403, permissions hash identical. Grant on the unpaid
   order: 403, identical. Revoke of the other order's
   `permission_id`: 403, identical. Revoke of the matching
   permission: 200, row gone. Grant of the in-order
   downloadable on the paid order: 200, permission created,
   `download_access_granted` audited exactly once.
6. **Batch lease/token/rollback/recovery + double-submit.**
   Real preview → chunked apply of 60 at +5%: slice 1
   progress 25/60. Two truly concurrent continuations (two
   seller sessions, own nonces): exactly one executed —
   200 with done 50, the other **409 `claim_lost`** — and
   exactly 50 products at 1,050,000, no duplicate writes.
   Final slice sealed 60/60. Rollback by plain post:
   **25 → 50 → 60** restored across three calls (≤25 writes
   per call); after slice 1 the real panel rendered the
   Persian progress + «ادامه بازگردانی دسته» continue form
   (E's new UX, live). Expired token continuation: 409
   `token_expired`, zero writes. Panel load with a stuck
   30-row applying batch: recovery wrote exactly 25 rows
   inline (batch stayed `applying` idle, next slice
   scheduled), and later loads drained it to 30. The served
   `admin-panel.js` carries B's `_jaamSubmitting`
   double-submit lock.
7. **Refunds REST.** Seller `POST` nested
   `/wc/v3|v4/orders/{id}/refunds`, `POST` top-level
   `/wc/v3|v4/refunds`, and `DELETE /wc/v3|v4/refunds/{id}`:
   all 403, refund/order hashes identical. (Both v3 and v4
   routes answered; no 404 ambiguity.)
8. **Held child + system-page slug.** Preview with one +5%
   row and one deep-cut row: apply sealed with applied 1 /
   held 1, held price intact. Admin created the held child,
   then rejected the held row on the parent: child items
   went to **0** (the child cannot apply the rejected row),
   price intact. Slug: cart page at a wrong slug + draft →
   tool repaired slug + publish, content untouched. Checkout
   slug owned by another page → honest 422 conflict, neither
   page overwritten (`KEEP-ME` content intact). My-account
   unassigned with a published slug owner → adopted by option
   only, content `ADOPT-KEEP` intact (the 422 in that run was
   the still-standing checkout conflict, named in the
   message; the adoption itself landed).

No live-found production bug required a fix this round; the
only E code change is the rollback continuation UX above,
with its regression test. The first probe run's failures were
probe-shape errors (disclosed above), each re-probed with the
correct Woo shape.

## 4. Docs sync — honest recount

- Task ledger: **28 built / 33 partial / 1 open (T58)**,
  estimates 16.0 / 20.0 / 1.0 of 37.0; remaining unchanged at
  **6.75**. No task promoted by E; T53 stays 0.10, T56 stays
  0.25 with the owner source question and G2S-4 deadline from
  C. Session table: fix-round-6 row completed with real
  report mtimes (C 19:00:39, B 19:02:55, A 19:07:36 UTC,
  E-integration at its landing mtime); actuals remain
  unrecorded for all 62.
- G2 record: still **red, unsigned, accepted value 0%**;
  header/evidence synced to micro-fix round 6 integration
  (live 8 groups, denominator 80/87, growth baseline,
  package rebuild) with audit r7 as the next step. The owner
  question (G1 exemption vs G2 session/signatures/
  announce-by-2026-12-24) stands unanswered; push only on
  Reza's instruction.
- BUILD-STATE and `integration.md` synced with the same
  numbers, including the corrected session measurement
  (26,392, initial graph back under the ratchet after B's
  trim — C's mid-round over-ratchet note superseded).
  `refrence/` untouched.

## 5. Plan-consistency checker

Allowlisted the 6 audit-round-6 hits C recorded
(`qa.md:105` cell count, `qa.md:183` budget, `seo-perf.md:125`
budget, `ux-ui.md:44` + `ux-ui.md:268` cell count,
`wp-woo.md:327` cell count) as fingerprinted `ALLOW8` entries
(file + pattern + full-line sha256 + reason; auditor text
untouched), plus one new hit from this report (picker/tools/apply
headroom), regenerated hashes with
`scripts/refresh-allowlist-hashes.py`, and refreshed the
stored output **last**, after all A/B/C/E reports and docs
landed. Final checker: **GREEN, 0 failures, 1 warning** (the
missing canonical visual manifest, owner JS-P0-T05),
allowlist **64 entries**, 214 documents + 3 JSON files
scanned, 389 tasks parsed, verified stable on rerun (same
tree hash; only the run timestamp differs).

## 6. Honest remainders for audit round 7

- T56: owner must name the coupon-cap source/mechanism by
  G2S-4; 0.25 person-days priced; interim 30% fail-closed cap
  is not theme law, but the rejection message now names it.
- Picker/tools/apply JS headroom is thin (16–47 bytes); the
  next feature there needs a trim, a budget-line decision, or
  the GW8 panel seam split (before phase-3 code), which also
  carries chunk URL versioning.
- PHP coverage and e2e/axe on the CI path exist only after a
  push; the first CI run can go red (GW2/GW3/GW6 priced).
- Owner items open: G2 session/signatures/push decision,
  deferrals, real seller data, actuals, ADR-026, JS-P0-T42/
  T43 probes.
- Visual matrix: only the runnable subset is proven; the
  remaining cells belong to phase 4–7 templates.
- God-class seam splits (GW8 panel 1.0; PricingHooks 2.0 and
  MetaCapGuard 1.75 pre-phase-6, per C's revalidation) remain
  priced; the growth gate blocks silent net growth over 50
  lines per round.
- Actuals are unrecorded, so the buffer trigger stays
  uncomputable at its 9.55 threshold.
