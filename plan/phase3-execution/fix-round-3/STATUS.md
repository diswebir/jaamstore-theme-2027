# Phase 3 fix round 3 — STATUS (lean, proven defects only)

Base HEAD `bf0c163`, audit round 3 avg 9.37125. No commit/push.
`refrence/` untouched. Deadline 17:43 Tehran passed during work.

## Closed

1. **Store price oracle (security T1)** — `rest_pre_dispatch`
   arms a `posts_clauses` exclusion (inquiry+hidden, parent-aware)
   for guest `products`/`collection-data` requests carrying
   `min_price`/`max_price`/`orderby=price`/`on_sale`; disarmed
   post-dispatch, editors exempt. Unit: Phase3Fix3Test 14/54.
   Live guest: baseline present, min/max below/on/above absent,
   31-step binary search seen 0/31, orderby ids=[normal],
   on_sale true/false absent.
2. **Stampede transient holder-crash p95** — poll backoff+jitter,
   wait cap 150/100→100/70ms, degrade reserve 80ms, ≤2 slot
   attempts deadline-gated, read-first tryAdd, INSERT-first
   optionAdd. Final 100-proc both modes (`stampede.json`):
   transient cold p95 186.9 / crash **311.0** (was 588) /
   degrade_cap 309.0; object 194.1/167.9/297.0 — all <350.
   Three prior transient runs also all p95 ≤318; earlier runs
   under load spiked to ~420 before the wait/reserve cuts.
   Caps preserved (≤4 concurrent slots, ≤20/min rate).
3. **Weak live asserts** — checkout real: order placed
   (bacs, order_id, retry 409, orders 0→1 no duplicate) +
   guard 409 `jaam_inquiry_item_removed`; RSS greps stored
   price raw/grouped (hits=[]); collection-data inquiry-only
   price_range/min/max all null.
4. **Ledger** — `task-ledger.md` rewritten one page, recounted
   against HEAD+fix3: 24 built / 10 partial + T47, remaining
   2.10 person-days (was stale 4.25).

## Numbers

- PHPUnit full: **OK 956 tests / 15999 assertions**.
- Vitest: **36 files / 538 tests passed**.
- growth-cap exit 0; architecture clean.
- Live full serial (marker/backup 986516B/restore verified
  home=200, published=6, marker removed): **95/98 not-failed,
  3 FAIL, 3 SKIP** (`live-output.txt`). FAILs are the
  backfill752 crash trio (lock_held=False, revive drain
  incomplete) — flaky under load: previous full run revive+
  dedupe passed, crash-state failed differently; not in
  fix-3 code paths. SKIP: checkout x2 in that run (probe
  payment-method discovery, fixed after) + multisite.
- Live targeted mutate re-run (`live-checkout.txt`): checkout
  real + 409 both PASS; 29/30, 1 FAIL = one intermittent
  catalog search 404 (گلکسی; route flake seen twice, other
  probes 200 in same run).

## Explicit SKIP / remaining

- **multisite live: SKIP** — current install is_multisite=0;
  needs throwaway multisite install (env cannot convert safely).
- **CI e2e: SKIP** — no CI/browser run available locally;
  workflow wiring only, T47 stays partial 0.10.
- Backfill crash-scenario flake above remains for audit round 4
  to judge; no fix claimed here.
