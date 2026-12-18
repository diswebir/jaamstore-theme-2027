# Phase 3 fix round 6 — STATUS (lean, proven defects only)

Base HEAD `6c2118b`, audit round 6 (avg 9.62, completion
withheld: QA evidence + security widget SQL).
No commit/push. `refrence/` untouched.

## Closed

1. **QA evidence (checkout/seller)** — live harness
   (`live-harness.py`, serial, `/tmp/jaam-live-owner`
   marker, DB backup 1781978B) now enables bacs (cod/
   cheque off) and seeds a `jaam_shop_manager` seller
   (generated pass, env-only) before the full probe.
   Fix-round-5 STATUS line corrected to the truth
   (checkout/409 + seller were SKIP there).
2. **Widget SQL hidden term-based + fail-closed** —
   `guardPriceFilterSql`
   (`PriceGuardClassicArchive.php:243-297`): hidden =
   NOT EXISTS over term_relationships/term_taxonomy/
   terms with BOTH `exclude-from-catalog` +
   `exclude-from-search` (`COUNT(DISTINCT slug)=2`);
   legacy `_visibility` meta kept only as belt. A lookup
   aggregate of unknown shape (reshaped by another
   filter, no posts subquery, missing term tables) now
   returns `SELECT NULL AS min_price, NULL AS max_price`
   (widget hides) instead of passing through.
3. **Guard-409 regression found by the rerun** — fix5
   `is_purchasable=false` made Woo's cart-session load
   drop a flipped inquiry item itself (409
   `woocommerce_rest_cart_item_error`) before
   `guardCartLoaded`. New manifest row
   `woocommerce_cart_item_is_purchasable` →
   `guardCartItemIsPurchasable`
   (`PriceGuardCartWc.php:74`, session-load only) keeps bad
   items through the load so guard removal answers 409
   `jaam_inquiry_item_removed`; normal products keep
   Woo's verdict.

## Numbers

- Unit targeted first (red 2/3 + 1 error, then green):
  `Phase3Fix6Test` 4 + Fix5 15 = **OK 19/92**; PHPUnit
  full **OK 995/16155**; growth-cap exit 0
  (ClassicArchive 346, baseline 323, +23; CartWc 357,
  +20; StoreApiPriceGuard 571, +41; cap +50);
  architecture clean.
- Live targeted (`live-targeted.txt`): **9/9 PASS** —
  fix5's 8 plus direct guarded aggregate on real DB
  with NO visibility tax clause: hidden fixture terms
  both slugs, `_visibility` meta `''`, bounds
  min=max=12345000 (inquiry 765432109 + hidden
  876543210 excluded), reshaped SQL → NULL bounds;
  widget data_max=15000000.
- Live full serial (`live-output.txt`, raw):
  **104/104 not-failed, 0 FAIL, 1 SKIP** (multisite
  only). Really PASS: wc/v3 seller status=200;
  checkout bacs first=200 order_id=814, retry=409,
  orders 0->1; checkout guard 409
  `jaam_inquiry_item_removed`. (First run on the way:
  97/104, 7 FAIL — guard-409 code above + hidden
  fixture breaking published==index backfill counts;
  fixture now removed+reindexed after targeted checks,
  code fixed, rerun green. Both runs restored.)
- Restore verified: home=200, published=6, bacs
  settings absent, seller user gone, core symlink
  removed, theme symlink back, marker removed.

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter at PHP_INT_MAX after
  guard; removed-item title in cart message;
  `PriceGuardRestDispatch.php:59` meta-only clause
  (audit noted, Woo tax_query covers; not in this
  round's scope).
