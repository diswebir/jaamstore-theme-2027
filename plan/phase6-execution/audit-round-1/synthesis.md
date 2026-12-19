# Phase 6 audit round 1 — synthesis (HEAD 441fa66)

Average **8.0875/10** — below 9.5, phase 6 NOT complete, phase 7 entry NO.

| Seat | Score |
|---|---|
| Architect | 7.8 |
| WP/Woo | 8.3 |
| UX/UI | 6.8 |
| SEO/Perf | 8.4 |
| Security | 7.5 |
| QA | 8.5 |
| Merchant | 8.8 |
| PM | 8.6 |

All no. Evidence agreed: PHP 1157, JS 659/52 coverage green, live 19/19.

## Proven defects (fix round 1)
Client/Store/UX/SEO/Arch:
1. JS budget bypass: dynamic Store auto-loads idle 1500ms all pages + tray on first state; home/archive/single/daily over cap when counted; budget test per-entry only, no lazy budget. Store loads + GET /state on stateless routes; tray shell + 80px dead space all pages.
2. Two REST clients: orders.js direct calls, no nonce recovery/badge sync; live mutable state exposed; dual return shapes.
3. Store races: full-snapshot rollback wipes concurrent success; no seq clear/cart; stale load/cart response wins; double notify; cart retry fresh key + card second retry; first intent before deferred load lost.
4. Compare: rebuild loses filter/focus/groups, no queue; tray mobile no single remove, tray on checkout; picker focus lost; table div semantics.
5. Orders UI: wishlist double-click toggles, deleted product unremovable + no grid CSS; quote race/stale, field errors no aria/focus, success focus to body; trace no lock/aria-live.
6. SEO: stale ?ver= in compare graph (sync script main.js only); compare/wishlist/tracing no robots/noindex, ?ids= infinite; guest wishlist badge never renders; CWV unmeasured.
7. Arch: module cycles Session↔Api, Orders↔Notifications, architecture check no direction guard; growth baseline raised RestBootstrap 98→445/Registry without exemption note, new phase-6 files no birth caps; hardcoded /wp-json fallback x3.

Server/Security/WP/Merchant/QA/PM:
8. Session-create cap bypass /orders + /shipping/quote before validation/rate → unbounded jaam_sessions.
9. Parallel rate race login + trace (check before, count after password).
10. Idempotency stuck: publish failure after order link → 409 for 24h; sweep no-op deleted order.
11. Account enumeration register/recovery.
12. Inquiry cart totals leak (CartDto raw subtotal/total; variant inquiry price in DTO/order publish unchecked).
13. ensureAccountRow expired row lockout until daily cron.
14. Coupon P1: stale pre-lock coupon object mode1; mode2/Store no guest-mobile usage check; formatted mobile missed in count; limit=-1 scan under lock. Sweep no coupon recount; mobile cap only latest 50 awaiting.
15. Status gate P1: OrderCache mutated instance passes reduced→pending; REST gate wc/v3 only, native bulk no precheck.
16. WP P2: cart override drops 10 Woo hooks incl collaterals; analytics counts awaiting revenue; publish catch deletes published order; Woo cookie path/domain + headers_sent; shipping contents_cost mismatch.
17. Merchant: escalation spam every 15min forever (plan 4 working hours); retry multi-recipient duplicates; empty recipients silent; bulk no feedback.
18. Mediums: checkout mode not enforced server-side (gateway mode still mode1 order), trace no Origin/nonce + bucket DoS, logout guest row not invalidated, scope transfer non-transactional, NAT shared scope, mode2 full code never reaches customer, note_enabled hardcoded, escalation holidays, picker same-category, sweep incomplete.
19. Evidence: plan-consistency red 36 (one in E itself); concurrency zero parallel proof (CAS/claim/coupon lock/reservation), HPOS both storages untested, email end-to-end unproven, PHP coverage unmeasured, store.js coverage floor far below actual, visual diff T17/T31 + baseline missing, T20 registration, T29 real email, quote methods=0, P0 inputs unnamed; deviations need owner decision (client price_changed, JM alphabet '-', two panel caps).

Deferrals explicit not PASS: visual/CWV/PHP coverage (CI/owner phase 8/pre-launch) unless fixed now; gate G6 red.
Next: fix round 1 two parallel builders (client / server) + integrator, targeted tests, full serial suite+coverage, serial live probe incl concurrency/HPOS/email/quote-zone, then audit round 2.
