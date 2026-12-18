# Phase 3 fix round 5 — STATUS (lean, proven defects only)

Base HEAD `8c510dd`, audit round 5 security V1/V2.
No commit/push. `refrence/` untouched.

## Closed

1. **V1 classic HTML/JSON-LD** — guard manifest rows at
   PHP_INT_MAX: `woocommerce_get_price_html` (loop, single,
   widget, shortcode, related/upsell; inquiry/non-public →
   «قیمت استعلامی» label, all roles per §3.11, grouped/
   variable parent with any bad child labelled too — grouped
   range leak found live), `woocommerce_structured_data_product`
   (offers dropped), `woocommerce_available_variation`
   (price_html/display_price/display_regular_price blanked),
   `woocommerce_is_purchasable` +
   `woocommerce_variation_is_purchasable` (false; also closes
   grouped sold-individually `wc_price(get_price())` label),
   `woocommerce_product_is_on_sale` (false).
2. **V2 secondary oracles** — `pre_get_posts` exclusion armed
   for ANY product query filtering/sorting by price (shortcode
   orderby from GET/attribute, products-widget
   meta_key=_price, hide-free/on-sale price meta_query), main
   archive U2 unchanged, plain secondary queries untouched;
   final-clauses belt (lookup min/max_price or `_price` meta
   join in clauses → exclusion, covers Woo's leftover global
   price-order callback); `woocommerce_price_filter_sql`
   exclusion inside the widget aggregate subquery (bounds);
   on-sale id lists (`[sale_products]`/on_sale shortcode,
   products widget show=onsale) filtered by resolved state
   (meta_query NOT EXISTS/!= OR group proven empty live).
   Editors exempt from query/SQL/id-list exclusion only.
3. **Growth baseline** — `PriceGuardClassicArchive.php` row
   added at 323 (66 at fix-round-4 birth, +257 V1/V2);
   StoreApiPriceGuard 569 (baseline 530, delta +39 ≤ cap 50);
   PriceGuardRestDispatch 308 (cap 309).
4. **Ledger test real** — `testLedgerArithmeticAndRows`
   parses Persian-digit table rows + summary from
   task-ledger.md (rows ۰٫۹۰ + T47 ۰٫۱۰ + ADR ۰٫۵۰ +
   phase-0 ۰٫۶۰ = ۲٫۱۰), no hardcoded tautology.

## Numbers

- Unit targeted: `Phase3Fix5Test` 15 tests + Fix4 20 =
  **OK 35/113**; PHPUnit full **OK 991/16129**;
  growth-cap exit 0; architecture clean.
- Live targeted (`live-targeted.txt`, harness
  `live-harness.py`, inquiry stored 765432109/sale 765432100
  in lookup): **8/8 PASS** — shop/single/variable/grouped
  HTML+JSON-LD price grep 0 hits all digit shapes, label
  present; price-filter widget data_max=15000000 (public
  bound, inquiry excluded); shortcode price + GET
  orderby=price-desc + on_sale inquiry absent, normal
  present; products widgets price/onsale inquiry absent.
- Live full serial (`live-output.txt`, raw):
  **104/104 not-failed, 0 FAIL, 4 SKIP** (incl. new classic
  HTML+JSON-LD grep + normal-price-present checks in probe;
  checkout + 409 and wc/v3 seller were SKIP in this run —
  no payment method / seller creds; corrected in fix
  round 6, audit round 6 QA, where they really PASS).
  Marker/backup 1694980B/restore
  verified: home=200, published=6, symlinks back, marker
  removed. (One earlier run was interrupted by a runtime
  restart mid-probe; harness pre-cleaned to 6 products and
  the full run above is on final code.)

## Remaining (unchanged, explicit)

- multisite live SKIP; CI e2e SKIP (T47 partial).
- Accepted prior: plugin filter at PHP_INT_MAX after guard;
  removed-item title in cart message.
