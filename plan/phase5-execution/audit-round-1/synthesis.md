# Phase 5 audit round 1 — synthesis (HEAD 66fdc87)

Average **8.85/10** — below 9.5 bar, phase 5 NOT complete. Fix round 1 required.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.3 | no |
| WP/Woo senior | 8.4 | no |
| UX/UI | 8.5 | no |
| SEO/Performance | 9.0 | no |
| Security/AppSec | 8.7 | no |
| QA/Test | 9.2 | no |
| Merchant advocate | 8.6 | conditional yes close / no launch |
| PM/atomic | 9.1 | conditional enter P6 / no declare complete |

Evidence agreed: PHPUnit 1097/1097, Vitest 604/604, live 20/20, zero simple-inquiry leak, server=REST parity.

## Convergent proven defects (fix round 1 scope)
1. **Grouped inquiry leak (security, med-high)**: index inquiry wall (`IndexWooSource.php:183-207`) not honored on single (`single-product.php:70-96` renders price_min/max + child prices incl. hidden/search-only) nor daily (`DailyPriceQueryService` synced parent min incl. inquiry child; search-only rows included, only hidden removed). WP also: search-only leaks daily + related rail.
2. **AJAX archive card degraded (UX blocking)**: `archive-filters.js:298` card lacks B-card actions/rating/swatches/discount/variable-grouped-external CTAs and `data-jaam-product-card`; one-card only server-side.
3. **Dead buttons (UX)**: single compare/favorite + daily compare no handler; card action misleading retry message until phase-6 Store.
4. **Archive focus destruction (UX)**: `replaceChildren` facets/chips/pages drops keyboard focus to body; show-more/group-search state resets.
5. **Taxonomy archives ignored (WP major)**: `archive-product.php` only `is_product_category()`; `product_tag`/`product_brand`/`pa_*` archives show whole shop.
6. **Woo hooks dead (WP major)**: `woocommerce_*_single_product_summary` never fire (no Woo structured data, summary plugins dead); `woocommerce_shop_loop` in main archive path.
7. **ReviewGuard breaks admin reply (security med)**: `ReviewGuard.php:40-54` demands storefront nonce on every `wp_new_comment` → wp-admin reply redirect+exit. WP: verified-buyer-only setting ignored, no `comment_form*` hooks, pending comment repeats all pages.
8. **Hardcoded qty cap 20 (WP)**: min/max purchase quantity + sold-individually unread.
9. **Daily unbounded (SEO/security/WP)**: `posts_per_page=-1`, all rows HTML+JSON island, duplicate SSR; cap/cache/paginate.
10. **Architecture (architect)**: triple `DtoCatalogProvider/QueryCollection` construction (`CatalogWiring::endpoint`, `cardsForIds:261`, `ArchiveQueryService::live:55`), brand-count SQL duplicated verbatim (`ArchiveQueryService:277`=`CatalogWiring:523`), non-equivalent constructions; filter callbacks `cardsForIds/wpBrandFacet` (`CatalogWiring:136-144`) no try/catch; theme direct core calls, `front-page:40/70/90/96` no `class_exists` (fatal if core incomplete). Condition: single factory + try/catch + card DTO vs REST parity test; template-controller/Enqueue size recorded debt.
11. **SEO/perf**: home no h1 without hero/empty title (`store-hero.php:51`); card always `loading=lazy` (`product-card.php:165`) first archive row LCP; hero raw URL + gallery `large` only, no srcset/sizes; thin JS budget margin, no CWV measured.
12. **Merchant**: stale index 759 rows/6 products, brand tile count from index without post join (`HomepageQueryService.php:157`) counts deleted; rail cap 24 vs panel 48 silent shrink no backfill/warning (`CatalogWiring.php:251`); brand name/link/logo panel fields ineffective, new brand outside alias table never tiles; landing admin phase 8 per plan.
13. **Security low**: `reviews.js` innerHTML, `daily-price.js` no safeUrl.
14. **PM/QA evidence**: visual diff T07/T12/T19/T33 + human baseline not done; T30 daily batch-effect acceptance no evidence; no T01–T33 ledger / G5 record; PHP coverage unmeasured (no driver); axe/keyboard e2e on 4 new templates not run.

## Deferrals (explicit, not PASS)
Visual diff/human baseline, PHP coverage (CI), axe/CWV — owner CI/owner before final delivery (phase 8/pre-launch), recorded in carry ledger. Card buy until phase-6 Store per plan. Stale test index cleanup pre-launch + count correctness on real data.

Next: lean fix round 1 (single builder), targeted tests per defect, full suite + one serial live probe, then audit round 2.
