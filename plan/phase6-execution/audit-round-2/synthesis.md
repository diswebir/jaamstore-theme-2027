# Phase 6 audit round 2 — synthesis (HEAD f5aea72)

Average **8.9125/10** (71.3/8) — below 9.5, phase 6 NOT complete, phase 7 entry NO. Round 1 was 8.0875.

| Seat | Score | Vote |
|---|---|---|
| Architect | 8.5 | no |
| WP/Woo | 9.1 | no |
| UX/UI | 8.5 | no |
| SEO/Perf | 9.6 | yes |
| Security | 8.6 | no |
| QA | 8.8 | no |
| Merchant | 8.9 | no |
| PM | 9.3 | no |

Evidence agreed: PHPUnit 1176/1176, Vitest 693/693 coverage green, live 36/36, plan-consistency 0 fail.

## Proven defects (fix round 2)
Client (UX/Arch/SEO):
1. Picker double-init (compare.js:210 + compare-picker.js:304): duplicate toast, suggestion rail dead after back-to-0.
2. Quote dead-end: clearing city mid-quote leaves submit disabled forever (orders.js:195-220).
3. Field-error crash: shipping_method RadioNodeList setAttribute throws (orders.js:347-350), message/focus lost.
4. Store races: double-clear both-error → UI empty/server full; load() during toggle wipes success; first intent lost on initial load error; offline unheard.
5. Focus lost via disabled (cart/wishlist/tray-remove/form error); use aria-disabled pattern.
6. Wishlist: concurrent delete error no render; cart→wishlist stale load can invert toggle; suggestion rail missing.
7. Toast success swallowed under error toast, focused toast button hidden; guest badge accessible name stale; tray mobile product name hidden + transient wrong "deleted" label; ?ids= link timing-cleared; details role=rowgroup; picker retry focus; misleading category select.
8. JS budget: tray (first state) + megamenu (desktop) auto-load uncharged to route cap — archive desktop return 25657>22528, single 24267>22528; session caps test-only, not README/ADR. Single margin 54B, archive 424B — next growth silently drops entry.
9. JS coverage floors far below actual (compare/compare-store/picker/tray/orders/catalog); ratchet to near actual.
10. Non-blocking recorded: noindex pages still in core sitemap (phase 8), Woo JS report §7 missing, no modulepreload for Store, GET /state paid for cookieless guest.

Server (Security/WP/Merchant/Arch/PM):
11. Coupon P1: logged-in count only numeric used_by; mobile/email count guest-only → fresh account + same mobile repeats "once per user" coupon unlimited (CouponUsageGuard.php:243). Sweep usageExceeded self-exclusion guest-only → crash after count cancels limit-1 draft.
12. Coupon P1: mobileForms misses forms normalizeMobile equates; write normalization classic-only → Store API order with (0912) 345-6789 invisible to coupon count + active-order cap.
13. Idempotency scope transfer moves in-flight claim; original link/complete hit 0 rows, order_id=null, takeover after 120s lease re-executes → duplicate order (IdempotencyStore.php:246).
14. Publish boundary: update_status return unchecked (OrderCreator.php:372, sweep:188) → 201 with lost checkout-draft; discardDraft (OrderCreator.php:543) no status guard → Error in status hook deletes published order.
15. REST gate regex misses /wc/v[123]/orders/batch; batch-create refunded leaves created order (OrderGates.php:184). Bulk action2 (bottom dropdown) no precheck → backstop throw/500/half bulk, no feedback (OrderGates.php:293).
16. Merchant retry inverted (MerchantNotifications.php:437-461): sent recipient re-claimed → duplicate email; failed recipient lease-skipped in 60/300s retries, main claim false-sent, never notified. No multi-recipient behavioral test.
17. Cart collaterals: default Woo callbacks not removed → native totals + shipping calculator + second checkout button under custom summary; item-level cart filters missing.
18. ShippingQuote cart_subtotal semantics + missing address_1 (ShippingQuote.php:99); Store API phone not normalized; bulk done count ignores update_status result; headers_sent throws after commit.
19. Arch: PHP cycles untouched Session↔Api, Orders↔Notifications, Orders→Api; architecture guard JS-only, no PHP direction rule. Birth caps missing for phase-6 files (OrderCreator 713, MerchantNotifications 830, CouponUsageGuard 595, store.js 660, orders.js 602, all JS absent from baseline); Registry baseline 610→686 no exemption note; RestBootstrap baseline 445 vs file 327 not ratcheted; Enqueue +49/+50. Flat manual wiring jaamstore-core.php 814 lines.
20. Evidence: CAS probe only all(s<500), final wishlist unchecked; reservation count aggregate not order-scoped; HPOS shallow (posts row + coupon count in reverted storage unrun); email overclaim (pre_wp_mail capture, customer email unasserted); Vitest flake unnamed/unlogged; string tests for items 8/15-bulk/16/18-mode, no direct tests 17 retry/empty-recipient, 18 mode2/note; noindex passes on 302; coupon loser 429 not coupon rejection. T20 live registration + P0 inputs T44-T47/T55/T56 unnamed, no carry.
21. Docs: BUILD-STATE stale "No commit/push" vs f5aea72 pushed; six owner decisions listed without options/recommendation/deadline; no G6 gate record (gate-records only G0-G2); flake ownerless.

Carry explicit not PASS: PHP coverage (no driver), visual diff T17/T31 + manifest warning, CWV, G6 red, owner decisions (price_changed, JM alphabet '-', two panel caps 3/20, holiday list, AccountGuard, form-token).
Next: fix round 2 client+server parallel + integrator (targeted tests, full serial suite, serial live probe with strengthened assertions), commit+push, audit round 3.
