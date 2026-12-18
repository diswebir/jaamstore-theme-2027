# Phase 2 — Audit Round 17 Synthesis (confirmation audit after micro-fix r16)

Date: 2026-12-18 (UTC). HEAD `aea1316` + uncommitted phase-2 tree. No commit, no push.

## Scores

| Persona | r16 | r17 | Delta | Commit vote |
|---|---|---|---|---|
| Architect | 9.68 | 9.64 | −0.04 | NO |
| WP/Woo | 9.93 | 9.78 | −0.15 | NO (seller money YES, filter/REST integrity NO) |
| UX/UI | 9.87 | 9.87 | ±0.00 | YES |
| SEO/perf | 9.82 | 9.80 | −0.02 | YES |
| Security (documentary) | 9.84 | 9.89 | +0.05 | YES, seller YES |
| QA | 9.26 | 9.26 | ±0.00 | YES conditional |
| Merchant | 9.64 | 9.65 | +0.01 | NO |
| PM | 9.64 | 9.64 | ±0.00 | NO (doc-only) |

**Average: 77.53/8 = 9.69125/10 > 9.5.** Votes 4 YES / 4 NO. Seller money safe YES (WP + security); seller filter/REST-price integrity NO (WP P1/P4).

## r16 blockers: closed

Padded dates-only activation re-judged post-save with exact revert + lookup onsale=0 (all personas; security 61-probe matrix, WP/UX/merchant verified); empty-row grouped/variable heal on routine form+REST saves exact rows/lookup zero audit, empty-validated stays empty; exact sale-date string lock red when mutated (QA); PM/coverage-range mirrors closed; GW19 spent, gate 0.55, load 7.30.

## NEW proven defects — commit blocked, micro-fix r17 required

1. **Sync resync not bound on every named surface (architect + merchant + WP, convergent).**
   - Quick-edit and bulk-edit routine parent saves never heal/resync: `guardBulkQuickEditPrice` binds neither queue; title/status quick edit registers no record; price-key quick/bulk registers shutdown record with nothing bound. Draft-purge → publish child → quick-edit parent title stays out of price filter/sort, empty REST price, repeat saves never heal (merchant §4, architect §2, QA residual).
   - No-type REST save of grouped/variable parent queues neither type-clear resync (needs posted type) nor heal (needs empty rows) when rows non-empty. WP probe P1: seller `PUT grouped_products=[900k,950k,draft50k]` no type → Woo raw sync rows `["50000","950000"]` stand, lookup min 50000, audit [] — draft price planted in filter/REST price. P2 control with `type=grouped` resyncs exact. P4: variable stale rows title-only REST no-type stand unchanged. Architect: child repriced 900k→1M, REST title-only parent stays 900k vs display 1M.
   - Fix seam (architect): one grouped/variable sync queue bound on every named surface (form, REST, quick, bulk) whenever posted-or-persisted type is grouped/variable, applied via existing validated `applySyncedPrice`; retained-meta purge stays type-clear queue; regressions + live seller/admin.
2. **PM doc defects (doc-only):** 16 G2 evidence-bullet tails still say micro-fix r16 «در جریان» while GW19 spent; no fix-r16 evidence bullet in G2 (PHPUnit 694/9331, RestDispatchGuard 1222 nowhere in G2/ledger).
3. **SEO perf costs (scored, non-blocking, fix cheaply inside r17):** `emptyRowSyncNeeded` type read on every allowed save incl. simple; legitimately-empty grouped/variable parent rescans all children every routine save forever, no negative memo; combined type-clear+heal scans children twice. Cheapest: explicit-simple fast reject, consume heal queue when same-save type-clear applied, cheap no-published-child probe before full scan.
4. **QA witness gaps (4 green mutations):** form no-price-surface heal bind, persisted-type heal check, heal final-type re-proof, post-save price-decision second-confirm. Add distinct assertions in r17.

## Standing debt / owner (unchanged, separate)

RestDispatchGuard 1222 lines uncapped (+221 this round), not in GW8 1.10 price — split/cap must be priced into phase-3 entry. GW8 1.10 before phase-3 code; GW11 0.10 open; ledger 28/33/1, remaining 6.75, gate 0.55, load 7.30; accepted 0%; actuals 0/62; G2 red unsigned 20 items/14 active; T58 open, T56 coupon-cap source undecided, CI/axe/e2e unrun, coverage range 94.09–94.13/79.25–79.29, graph headroom 309, apply 1498/1500, unversioned chunk URLs, package 1,244,605B.

## Decision

Average >9.5 but proven fixable defects remain → **no commit**. Micro-fix r17: A core (unified sync queue all surfaces + perf guards + QA witness assertions), C docs (PM defects + GW20 pricing), then E integration (full suites + live P1/P4/quick/bulk/stale seller+admin + docs spend + checker stored refresh LAST), then confirmation audit r18. Commit only as local incomplete checkpoint if r18 avg >9.5 and no proven defects. No push.
