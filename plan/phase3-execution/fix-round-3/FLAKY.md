# Phase 3 fix round 3 — flaky FAILs root cause + fix

Base HEAD `d26182f`. No commit/push. `refrence/` untouched.
Live protocol each run: marker `/tmp/jaam-live-owner`, DB backup
987117B, muse-edite theme+core symlinks, seed inquiry+normal,
full DB+symlink restore, home=200, published=6, marker removed.

## Reproduced first (unmodified, targeted)

`--mutate --scenario backfill-752-interrupt --destructive`:
35/38, same 3 FAIL (crash total, revive done=200/760,
dedupe index 207->304). Search hammer گلکسی x40 in a diag
session: 33x200 + 7x404 `rest_no_route`.

## Root causes

1. **Crash-state FAIL — probe bug.** Assert hardcoded
   `total == 758` (752+6) but the run seeds inquiry+normal,
   so published=760 and total=760. State itself was preserved
   (done/cursor monotonic; `lock_held=False` is expected: the
   killed chunk blocked on the options WRITE lock before
   acquiring the backfill lock).
2. **Revive+drain / dedupe FAIL — probe drain race, not a
   product stall.** Instrumented diag (160 products): after
   revive, the Action Scheduler runner holds the chunk lock
   (~5.5s per 100-product chunk, `as_run=1`); every
   synchronous drain attempt returns `locked` in ~0s, so the
   probe's 30-attempt cap burned inside one chunk and it
   read done=200/760 while AS kept progressing. `get_option`
   in the drain process was also stale (no persistent object
   cache across processes). Product revive/continuation/
   dedupe were working.
3. **Search 404 — theme guard degrade via stale realpath
   cache (test-env symlink swap).** `rest_no_route` = route
   never registered that request. Added degrade logging and
   caught it live: hammer 39x200 + 1x404 with log
   `[jaamstore] core degraded: قالب فعال…`, then with judged
   values `theme guard: template=jaamstore version=0.1.0` —
   0.1.0 is the OLD scaffold theme. Long-lived PHP workers
   (4, built-in server) cache the theme symlink realpath
   (`realpath_cache_ttl=120s`); after the integrator swaps
   the symlink to muse-edite, a worker inside the TTL window
   still reads the old style.css, guard 4 degrades that
   worker, and its catalog requests 404 until expiry.
   Degrade was previously silent outside wp-admin. Not a
   production path (real theme dir, no symlink swap), but
   silent degrade made it undiagnosable.

## Fixes

- Probe `jaam_probe_drain`: poll fresh state (direct option
  row read) until `finished` or 240s deadline, sleeping
  250ms on no-progress; attempt cap no longer burns on
  `locked` no-ops.
- Probe crash assert: `total == published` (live count), no
  hardcoded 758.
- Probe: catalog-route readiness = >=125s elapsed AND 40
  consecutive namespace 200s (≤300s, no rate-limit cost)
  before search probes. Time is the only guarantee: stale
  workers busy with AS/cron can miss a fast streak entirely
  (run 4: streak=40 PASS, then پوکو/مک بوک/catalog 404 from
  workers 1768/1769, version=0.1.0). Readiness starts after
  the swap, so 125s > realpath_cache_ttl=120s expiry.
  Probes still assert honestly if it never stabilises.
- Core guard 4: log judged template/version on degrade.
- Core `jaamstore_core_admin_notice`: error_log on degrade,
  throttled 1/hour/message (all callers are guard degrades).

## Numbers

- PHPUnit targeted (FixRound1A|IntegrationWiring|Backfill):
  OK 47 tests / 1418 assertions; after guard retry edit
  FixRound1A|IntegrationWiring OK 39 / 1375. `php -l` clean,
  probe `py_compile` clean.
- Route hammers (diag sessions): namespace+catalog 360/360
  and 360/360 x200 (seq+conc4, incl. during AS backfill);
  search گلکسی 60x200 then 429 rate-limit (cap working).
- Live run 1 (crash scenario): **39/39, 0 FAIL** — crash
  preserved done=200 cursor=235, revive+drain done=760
  index=760/760 tokens=14883, dedupe index 760->760
  gen_sum 203->203, cleanup deleted=752 index=8/8, search
  probes 6/6 x200 (hammer that session 39x200+1x404, the
  degrade-log catch above, before the guard-retry fix).
- Live run 2: 38/39 — crash trio PASS (dedupe gen 215->215),
  catalog REST 404 from a stale-realpath worker (the
  version=0.1.0 catch above; single-200 readiness was not
  enough), hammer گلکسی 40/40.
- Live run 3 (40-streak readiness, final code): **39/39,
  0 FAIL** — route ready streak=40, search 6/6, crash
  preserved, revive+drain 760/760 tokens=14883, dedupe
  760->760 gen 185->185, cleanup 752 index=8/8.
- Live run 4: 36/39 — crash trio PASS, but پوکو/مک بوک/
  catalog 404 (stale workers missed the streak; see above).
- Live run 5 (125s+streak readiness): **39/39, 0 FAIL** —
  ready streak=47 waited=125s, search 6/6, crash preserved
  done=200, revive+drain 760/760 tokens=14883, dedupe
  760->760 gen 215->215, cleanup 752 index=8/8.
- Live run 6 (2nd consecutive, same code): **39/39, 0
  FAIL** — ready streak=40 waited=127s, search 6/6, crash
  preserved done=300, revive+drain 760/760, dedupe
  760->760 gen 215->215, cleanup 752 index=8/8.
  (One mid-task service restart killed a run before it
  started; DB restored from the 987117B backup, home=200,
  published=6, then runs 3-6 above.)
