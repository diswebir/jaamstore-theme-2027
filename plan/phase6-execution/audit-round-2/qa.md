# Phase 6 audit round 2 — QA seat (HEAD f5aea72)

**Score: 8.8/10. Phase 6 complete: NO** (below 9.5 bar; explicit carries + G6 red + proven evidence gaps below). No code/commit/push by this seat; `refrence/` untouched.

## Evidence verified by this seat (not just claimed)
- Targeted rerun: `phase6-fix1-client` 24/24 green (budget test alone ~10s — see flake note).
- `coverage/js/coverage-summary.json` on disk matches integration exactly: total 92.6/74.68; compare 98.75/72.1, tray 98.98/75, picker 98.22/83.52, compare-store 100/91.39, orders 94.54/66.29, store 88.5/72.58.
- plan-consistency rerun by this seat: **0 fail, 1 warning** (visual manifest missing, explicitly not PASS). Allowlist additions are line-hash-pinned historical audit/execution docs, not governing rules — legitimate.
- Probe is real parallelism (`threading.Thread` bursts), real IR shipping zone + flat_rate (methods=1), sentinel `987654321` checked via `leak_free` incl. formatted/Persian variants across DTO/pages/compare/cart, restore home 200/6 products. Same-key cart (one effect) and same-key order (rows=1) and coupon one-win + guest count=1 are strong assertions.

## Proven evidence defects
1. **CAS toggle unproven**: `tests/live/phase6-e-live-probe.py:587` asserts only `all(s<500)` + state 200 — six 4xx would PASS; final wishlist parity/state never checked. Claim "CAS ×6 all 200" is in the log, but the check itself cannot catch a CAS regression.
2. **Reservation not order-scoped**: probe `:661-669` counts `wc_reserved_stock` for the product cumulatively (`>=1`, log shows 3) — prior orders satisfy it; this order's reservation is not proven.
3. **HPOS flip shallow**: probe `:672-699` flips authoritative storage with sync enabled and asserts only order 201 + trace 200; no verification the order row lives in posts (not wc_orders), and coupon count in flipped storage (promised by its own comment) is not run. Both-storages order+trace = proven; both-storages coupon/gate = not.
4. **Email claim overstates probe**: probe `:494-496` asserts seller address in `pre_wp_mail` capture only — that proves wp_mail invocation + claim=sent, not SMTP delivery; integration's "Customer email on order" has no probe assertion at all (customer address never checked).
5. **JS floors still far below measured** (item 19 partially open): only store ratcheted (84/68 vs 88.5/72.58). `vitest.config.mjs:147-152`: compare floor 86/60 vs measured 98.75/72.1, compare-store 75/58 vs 100/91.39, picker 90/70 vs 98.22/83.52, tray 93/70 vs 98.98/75, orders 87/60 vs 94.54/66.29, catalog-client 77/65 vs 79.66/68.05. A 12–25-point regression passes green.
6. **Vitest flake unidentified**: integration records 1 failure under parallel load, rerun 693/693, but no test name/log retained — "flake" is a guess, root cause open. Plausible suspect (unproven): budget test measured ~10s in my targeted run vs 30s timeout under load. Must capture name on recurrence; not closable as-is.
7. **Source-contract tests where behaviour was claimed**: `Phase6Fix1ServerTest.php` header says "behavioural per defect" but items 8/15-bulk/16-hooks/18-mode are string asserts (`:770-865`); item 17 retry-per-recipient/empty-recipient and item 18 mode2-code/note_enabled have no direct test. Client items 4/5 in `phase6-fix1-client.test.mjs:356-410` are largely source contracts — mitigated by the +10 behavioural coverage tests, which I verified exist and are real DOM/store tests.
8. **Weak probe asserts**: noindex check accepts 302 as pass (`probe:520-525`); coupon burst loser was 429 rate-limit, not coupon rejection (wins=1 + count=1 still carry the claim — minor).

## Item 19 status
Closed with proportionate evidence: plan-consistency green (verified), concurrency same-key/coupon (strong), quote zone real, sentinel zero, store floor ratcheted, T29 seller email captured. Still open/partial: CAS + reservation assertion strength, HPOS coupon-in-flipped-storage, customer email, non-store JS floors, flake identity, T20 registration live proof (unit uniformity only, no live registration in probe).

## Carries (explicit, not PASS — agreed honest)
PHP coverage (no driver; CI/owner), visual diff T17/T31 + manifest warning, CWV lab, gate G6 red, owner decisions (price_changed deviation, JM alphabet, two panel caps, holiday list, AccountGuard, form-token binding). These alone block phase completion.

## To close
Strengthen probe asserts 1–4 + noindex; ratchet JS floors to just under measured; capture flake name/log next occurrence (or split/seed the 10s budget test); behavioural tests for 17-retry/empty + 18-mode2; then carries per CI/owner. PHPUnit 1176 / Vitest 693 / probe 36/36 counts accepted as reported (targeted spot-verified, full suite not repeated per lean rule).
