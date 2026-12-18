# Phase 3 audit round 6 — WP/Woo senior (confirmatory)

HEAD `6c2118b` (fix-round-5 over `8c510dd`). Round 5: 9.7, yes.
Method: STATUS.md read once; diff stat; full read of
`PriceGuardClassicArchive.php` (323) + manifest rows in
`StoreApiPriceGuard.php:216-236`; targeted tests/growth/arch
re-run; live artifacts checked; Woo widget/shortcode source
checked for the `post__in` sentinel.

## V1/V2 closure — verified

- V1: `woocommerce_get_price_html`, `structured_data_product`
  (offers dropped), `available_variation` (price_html +
  display prices blanked, is_purchasable=false),
  `is_purchasable`/`variation_is_purchasable`,
  `product_is_on_sale` — all manifest rows at PHP_INT_MAX
  with correct arg counts; no editor exemption (all roles,
  §3.11); grouped/variable parent with any bad child is
  labelled too (range leak closed). Theme/plugin grep: no
  classic `wc_price`/`get_price()` rendering bypass left
  (only catalog index source, guarded upstream).
- V2: `pre_get_posts` at PHP_INT_MAX sees final query vars
  (Woo sets them at priority 10 / in shortcode+widget args
  before WP_Query), arms on price orderby/meta_key/meta_query
  for any product query; plain secondary queries untouched;
  final-clauses belt covers Woo's leftover global price-order
  callback; `woocommerce_price_filter_sql` exclusion inside
  the widget aggregate subquery; on-sale id lists filtered by
  resolved state. Editors exempt from query/SQL/id-list only.
- Empty-`post__in` trap checked and disproven: Woo appends
  sentinel `0` in both shortcode (`array_merge([0],…)`) and
  products widget (`$product_ids_on_sale[] = 0`), and the
  guard preserves `0`, so filtering all bad ids yields `[0]`
  (empty result), never an unrestricted query.

## Evidence re-run

- PHPUnit targeted Fix5+Fix4: **OK 35/113** (portable PHP).
- Growth-cap exit 0 (StoreApiPriceGuard +39≤50,
  PriceGuardRestDispatch +49≤50, ClassicArchive baseline
  row 323); architecture grep clean.
- Live artifacts: targeted 8/8 PASS; full 104/104 not-failed,
  0 FAIL, 4 SKIP (incl. classic HTML/JSON-LD grep,
  normal-price-present, checkout bacs + 409).

## Reservations (not proven defects)

- ClassicArchive growth baseline was set at its new size
  (323, +257 in one round) — disclosed in STATUS, but the
  cap did not constrain this file's growth.
- Parent with any bad child: whole price labelled inquiry
  and parent unpurchasable even if other children are public
  — conservative and §3.11-consistent, merchant-visible.
- `display_price` blanked to `''` (string) rather than a
  numeric neutral; no leak, JS-side type wart only.
- Unchanged accepted: multisite live SKIP, CI e2e SKIP
  (T47 partial), plugin filter after PHP_INT_MAX,
  removed-item title in cart message.

## Verdict

**9.7/10 — YES** (phase 3 may close from WP/Woo side;
V1/V2 proven closed, no new proven defect).
