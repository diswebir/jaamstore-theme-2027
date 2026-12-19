# Phase 6 audit round 3 — synthesis (HEAD cc7faea)

Average **9.3625/10** (74.9/8) — below 9.5, phase 6 NOT complete, phase 7 entry NO. Round 2 was 8.9125, round 1 8.0875.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.2 | no |
| WP/Woo | 9.4 | no |
| UX/UI | 9.1 | no |
| SEO/Perf | 9.6 | yes |
| Security | 8.9 | no |
| QA | 9.6 | no (carry/G6 only) |
| Merchant | 9.6 | yes |
| PM | 9.5 | no (doc defect) |

Evidence agreed: PHPUnit 1198/1198, Vitest 711/711, live 38/38.

## Proven defects (fix round 3)
Client:
1. Tray remove-last loses focus to body (compare-tray.js:100,136-149); global busy silently swallows second remove click, button not aria-disabled.
2. Wishlist rail stale: add from rail permanently aria-disabled "added"; after delete back to empty same product dead until reload (orders.js:569-572,746-754).
3. ?ids= board: removing shared product before initial Store load, later load wipes rest of shared board (compare.js:251-258,317-329).
4. Tray renders on search against its contract (Enqueue::detectContext:525 archive + ClientConfig::isTrayRoute true); budget charged, shell extra; no (search,archive) pair test.
5. JS budget lazy/session test uses size(file) not chunk graph (phase6-fix2-client.test.mjs:620-622,645-650); future import escapes. Wishlist margin 457 has no test lock.

Server:
6. P1 mobile identity zeroed by Woo-allowed separators . / _ # tab (OrderInput.php:45): 0912.345.6789 Woo-valid, normalizeMobile='' → raw stored, no guest identity, mode2 coupon repeats unlimited with fresh email, trace always 404.
7. Scope-transfer race: copy settled then delete same predicate without row lock; guest completing between queries is deleted uncopied, retry after login re-executes (IdempotencyStore.php:272,289).
8. Sweep deletes complete crashed draft on transient coupon-lock failure / reservation exception instead of leaving for next sweep (PublishRecoverySweep.php:182,197-210).
9. Gate v1-v3 only; pinned Woo has wc/v4 orders/refunds (feature default off): enabling leaves refunded create draft + standalone refund capability bypass (OrderGates.php:190,194).
10. form-pay.php missing Woo item filters + item meta (form-pay.php:26-37).
11. Arch guard parser blind to use-namespace, grouped use, string class_exists forms (check-architecture.mjs:57; live pattern StockReservation.php:36, CheckoutContract.php:48); negative test only synthetic Map.
12. archive-render.js +129 and main.js +160/-71 outside growth-cap; future growth silently green.
13. Probe HPOS check does not assert flipped option; silent failed flip passes (probe:786); email claim latest not order-scoped; noindex substring not meta parse.
14. Docs: plan-consistency RED at cc7faea (fix-round-2/integration.md:34 historical per_page=8) vs claimed 0 fail; BUILD-STATE:296 stale "No commit/push"; G6 evidence section stale; Woo JS order-route exemption lacks options/recommendation/deadline (register decision 7, deadline G8/pre-launch).

Carry explicit not PASS: PHP coverage, visual diff T17/T31+manifest, CWV, G6 red + six owner decisions + P0 inputs, Woo+jQuery cart/checkout 76886B gzip (JS-P8-T19 phase 8, exemption judged valid for order route, never generalize), GET /state cookieless guest, sitemap noindex + compare print header (phase 8), flat core wiring + legacy full-graph cycle, old mobile row arbitrary separator, email deliverability at launch, line_total raw mode1 summary + live Store API hook check mode2 pre-launch.
Next: lean fix round 3 client+server, integrator serial suite+probe, commit+push, audit round 4 (confirm seats with defects; full 8 if average needs it).
