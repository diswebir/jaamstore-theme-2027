# Phase 5 audit round 2 — synthesis (HEAD a4dc9c7)

Average **9.3625/10** — below 9.5, phase 5 NOT complete. Fix round 2 required.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.6 | yes |
| WP/Woo | 9.3 | no |
| UX/UI | 9.2 | no |
| SEO/Perf | 9.4 | no |
| Security | 9.4 | no |
| QA | 9.0 | no |
| Merchant | 9.6 | yes (launch no) |
| PM | 9.4 | no complete / yes enter P6 conditional |

Round-1 defects verified closed by all seats. Remaining proven defects:
1. Security: InquiryWall not recursive — grouped child with inquiry/hidden/search-only grandchild leaks on single/daily/index/card/REST/structured (`InquiryWall.php:17-43`); fix recursion+visited+tests. Low: daily cache ignores `updated_post_meta` (stale ≤300s), reviews scrub misses `java\tscript:`/srcset, single fallback without core fail-open.
2. WP: classic tag/pa_* archive pagination dead (`archive-product.php:217,231-265`); forced filter merges not exclusive (`:179-187`, `archive-filters.js:164-172`); missing grouped child bypasses classic/structured wall (`PriceGuardClassicArchive.php:108`); moderator nonce exemption on storefront POST (`ReviewPolicy.php:22-25`).
3. UX: clear-all focus dies (`archive-filters.js:395-403`, also single-page pagination/removed checkbox); sort/view `<a role=button>` Space scrolls (`archive-product.php:607-613,644-660`); applyState labels/state after AJAX (`product-card.js:205-222`).
4. SEO: taxonomy archives outside canonical/robots matrix (`CatalogCanonicalUrl.php:334-340`); gallery dialog eager 100vw + thumb large no srcset (`gallery.php:68-74,88-96,106`); JS budget manifest stale, no drift test (`Enqueue.php:1285-1310`); side banners double-render empty slide (`front-page.php:72-85`); alt="" category/magazine; no unit test h1/eager/srcset.
5. QA: JS coverage gate red undisclosed — `daily-price.js` lines 85.15% < 93% (`vitest.config.mjs:130`); draft child untested; capped >500 untested; DTO parity one simple product; probe 29/29 raw output not in repo/not enumerated; p95 gate load-flaky (`Phase3Fix2BTest.php:537`).
6. PM: T04 overclaimed done (notes schema only `OptionsSchema.php:80-81`, no home render, not in carry); ledger evidence coarse, browser/CLS acceptances need C3 qualifier; T30 manual invalidate + updated-at unasserted; C1 deadline conflicts plan JS-P0-T53 (G5 stays red).
7. Architect non-blocking: parity test hand-built same instance (`Phase5Fix1Test.php:343-358`); size ratchet not in carry.
8. Merchant minor: zero-product panel brand silently no tile, no warning.

Deferrals C1–C7 explicit not PASS (visual, PHP coverage, axe, CWV, T31/32, stale index, phase-6 Store). G5 red, no gate pass claimed.
Next: lean fix round 2 single builder, targeted tests, full suite + coverage + one serial live probe with raw output in repo, then audit round 3 (affected seats at minimum; full 8 if average needs recompute).
