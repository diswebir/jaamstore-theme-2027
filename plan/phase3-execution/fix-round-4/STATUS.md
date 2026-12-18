# Phase 3 fix round 4 — STATUS (lean, proven defects only)

Base HEAD `d90294a`, audit round 4 avg 9.56375. No commit/push.
`refrence/` untouched.

## Closed

1. **U1 HEAD Store oracle** — `guardRestPreDispatch` arms on
   GET **and HEAD** (WP GET-handler fallback; Woo count +
   `X-WP-Total` was a header-only binary-search oracle).
2. **U2 classic archive oracle** — new seam
   `PriceGuardClassicArchive::guardClassicPriceOracle`
   (`pre_get_posts` PHP_INT_MAX, manifest row): main product
   query (post_type=product or Woo `wc_query=product_query`,
   so category/tag archives count) with `$_GET`
   min/max_price (isset, incl. `max_price=0`) or
   orderby=price* (GET scalar/array, or effective query
   orderby=price incl. price default catalog order) arms the
   same inquiry+hidden pre-query exclusion, scoped to that
   query object; editors exempt, secondary queries untouched.
   Clauses type check now ignores empty post_type (category
   archive bug caught by the new unit test).
3. **Theme-guard log throttle** — judged-values `error_log`
   in `jaamstore-core.php` under the same 1/hour transient
   throttle as degrade (keyed template|version).
4. **Distinct chip fallback labels** — several unlabelled
   same-group values numbered by selection order (Persian
   digits), same ordinal in facet option + chip; single
   value label unchanged, no raw slug/id shown.
5. Seam split for ADR-027 cap: RestDispatch 309 lines
   (baseline 259, delta +50 = cap), new
   `PriceGuardClassicArchive.php` (66 lines, not yet in
   growth baseline — integrator adds at round integration);
   coverage denominator recount 178/189 → 179/190
   (`fix-round4-b.test.mjs`, `phpunit.xml.dist`).

## Numbers

- Unit targeted: `Phase3Fix4Test` **20 tests** (HEAD arms
  x5 + plain/POST/editor negative; classic arms x7 incl.
  wc_query marker + scoped-to-query, negatives x5; manifest;
  chip distinct + facet=chip labels) + Fix3: **OK 34/100**.
- Live targeted oracle (`live-targeted.txt`): **6/6 PASS** —
  GET min/max+binary 0/31, orderby, on_sale; **HEAD
  X-WP-Total baseline=1, probes all '0', binary 0/31,
  normal=1**; **classic /shop min/max+binary 0/31,
  orderby price+price-desc absent, normal present**
  (inquiry id 39 stored 765432109 in lookup, normal 40).
- Live full serial (`live-output.txt`, raw):
  **102/102 not-failed, 101 PASS, 0 FAIL, 1 SKIP**
  (multisite, is_multisite=0). Checkout real bacs order_id
  + retry 409 + guard 409 PASS. Marker/backup 987600B/
  restore verified: home=200, published=6, symlinks back,
  marker removed. Attempt 1 (65/83, 18 FAIL) was probe-env
  only — wp-cli without `--allow-root`
  (`live-output-attempt1-wpcli-root.txt`); rerun with
  wrapper is the recorded full run.
- PHPUnit full: **976 tests / 16042 assertions, 1 failure**
  — pre-existing at HEAD, untouched by fix 4:
  `Phase3Fix2DTest::testLedgerArithmeticAndRows` expects
  old ledger numbers (۲٫۶۵…) vs fix-round-3 ledger rewrite
  (۲٫۱۰). Paperwork test, not fixed here per lean scope.
- Vitest: **36 files / 538 tests passed**.
- growth-cap exit 0; architecture clean.

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter at PHP_INT_MAX after guard;
  removed-item title in cart message.
- Ledger-arithmetic test above: integrator/owner decision.
