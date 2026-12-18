# Phase 2 micro-fix round 7 — C (docs)

Clone `~/workspace/jaamstore-muse-edite`, branch `muse-edite`, HEAD
`aea1316`, uncommitted tree. Doc-only; no commit, no push, no code
behaviour change (one checker docstring). Inputs read:
`audit-round-7/{synthesis,pm,qa,architect,seo-perf}.md`.

## What was stale and is now synced

- **Coverage denominator 80/87 everywhere current**: ledger GW2 row
  and G2 item 9 (which also now names the fix-round-7 integration
  checker refresh, last done at fix round 6, and zero measured
  coverage). Historical evidence bullets keep their round's number
  (76/83 at fix rounds 2–5) as history, not current claims.
- **Growth baseline 1790/2203/2921 everywhere current**: ledger
  GW8/GW9 rows, G2 item 20, ADR-027 recount in `00/08` (fix-round-6
  C count kept as that day's count, current count added with the
  recorded +2/+23/+46 deltas inside the +50 cap). Verified against
  `scripts/growth-cap-baseline.json` and live line counts:
  Panel 1790, PricingHooks 2203, MetaCapGuard 2921, delta +0.
- **G2 evidence bullets for fix round 6 and audit round 7** added
  after the fix-round-5 bullet: round-6 suites (PHPUnit 489/6058,
  Vitest 499/499), denominator, baseline, panel graph/session,
  package, 8 live A groups with zero-change rejections, checker
  state at that integration; round-7 average 9.6225 with all eight
  persona scores, proven defects by partition, no commit, no task
  promotion, actuals still unrecorded, G2 red/unsigned, accepted
  value zero. G2 header now states round 7 and fix round 7 in
  progress with audit round 8 before any local commit.
- **BUILD-STATE main phase-2 paragraph current**: audit round 6
  (9.556, proven defects), fix round 6 integration numbers, audit
  round 7 (9.6225, proven defects named), fix round 7 in progress,
  session table through audit round 7, GW8 timing "two working days
  after the internal commit and G2 disposition, whichever is
  later". The dated log lines below it were already current and
  were left as history.
- **Session mtimes exact (UTC, from report files)**: fix-round-6
  E-integration corrected 19:26:42 → **19:27:34**; audit-round-7 row
  added (reports 19:29:09–19:32:55, synthesis 19:33:05, average
  9.6225); calibration span recomputed builders 14:00:17 →
  synthesis 19:33:05 = 5h32m48s wall clock. Actuals stay honest:
  62/62 tasks unrecorded, no conversion coefficient signed, buffer
  trigger threshold 9.55 still uncomputable, mtime is report
  landing only — no duration or person-day number invented.
- **Checker docstring scope corrected** (`plan-consistency.py`):
  task parse and check-8 grep share one file list —
  `plan/**/*.md` except `reviews/` and `phase0-execution/`, plus
  top-level phase-0 reports except the generated output. So phase-0
  audit/fix subfolders are out, but phase-1/phase-2 audit/fix
  reports are in scope and need fingerprinted allowlist entries;
  the document count rises as reports land. Docstring only; no
  checker logic changed.
- **README section 7 session row**: final fix-round-6 integration
  measurement — session **26392**, initial graph **16459**, chunks
  3447/2234/2553/1470/229, 890 under the fixed cap; chunk-URL
  residual now cites the real 473 headroom instead of the
  pre-trim over-ratchet claim. The mid-round C measurement in
  `integration.md` is now marked superseded by the E final.
- **Threat model section 2.1 exact literal names**: every shorthand
  expanded (`apply_coupon`/`remove_coupon`, `add_to_cart`/
  `remove_from_cart`, `add_order_fee`/`add_order_shipping`/
  `add_order_tax`, `remove_order_tax`,
  `json_search_products_and_variations`,
  `json_search_categories_tree`, `shipping_zone_add_method`/
  `shipping_zone_remove_method`,
  `shipping_zone_methods_save_settings`,
  `shipping_classes_save_changes`/`shipping_providers_save_changes`,
  the four `variable_*_price_increase/decrease` bulk actions,
  `variable_download_limit`/`variable_download_expiry`, and the
  audit-event pairs). Order actions **`send_order_details`** and
  **`send_order_details_admin`** added as their own row
  (seller-triggerable customer/admin email, operational, no money,
  recipient not seller-chosen). Machine check: all 75 names
  (70 AJAX events + 2 heartbeat + 3 order actions) present
  literally in section 2.1, zero missing.
- **T58 deadline buckets split**: task-only buckets now
  G2S-5 0.10, G2S-4 0.20, **G2S-2 4.55** (includes T58 prep 0.25),
  **G2S-1 1.90** (includes T58 run 0.75); task+gate buckets
  G2S-2 **4.95**, G2S-1 **1.90**, total still 7.20. The T58 row
  deadline cell stays G2S-1 (final slice day).

## Machine verification (my runs)

- Ledger recount: 62 unique rows, 12 cells each; built 28 (16.0),
  partial 33 (20.0), open 1 (T58, 1.0); remaining total **6.75**
  (28×0, 20×0.10, 5×0.05, 3×0.25, 4×0.50, 1×0.75, 1×1.0); no built
  row with positive remaining, no partial/open row at zero; actual
  is unrecorded on all 62 rows; split buckets sum to 6.75.
- Baseline file and live line counts agree at 1790/2203/2921.
- Threat section 2.1 name check: 75/75 literal, zero missing.
- Stale-string sweep of current docs: remaining 76/83, 26761/17508
  and old-baseline mentions are inside dated historical bullets/log
  lines or explicitly marked superseded; no current row carries
  them.

## Checker (stdout only, stored output NOT refreshed)

Two stdout runs, stored output untouched both times. Before this
report: **green, 0 failures, 1 warning** (visual manifest absent,
owner JS-P0-T05), 223 documents (215 plan + 8 phase-0 reports),
allowlist 64, zero unauthorized hits. After this report landed:
green again, 224 documents, allowlist still 64, **zero hits from
this report**. Stored `plan-consistency-output.md` was not
refreshed and the allowlist was not extended; refresh stays the
last step of the fix-round-7 integration (GW4), after A/B/E
reports land, and their hits are E's to allowlist fingerprinted.

## Owner items (unchanged, not doc-fixable)

G2 session/signatures extension question and announce-by
2026-12-24, T56 coupon-cap source by G2S-4, push decision (first
CI only after Reza's push), T58 operator/data and T24 real data,
deferral decisions, actuals coefficient, ADR-026, JS-P0-T42/T43
probe records. No signature, date, actual or data faked.
