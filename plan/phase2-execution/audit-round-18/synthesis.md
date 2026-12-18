# Phase 2 — Audit Round 18 Synthesis (confirmation audit after micro-fix r17)

Date: 2026-12-18 (UTC). HEAD `aea1316` + uncommitted phase-2 tree. No commit, no push.

## Scores

| Persona | r17 | r18 | Delta | Commit vote |
|---|---|---|---|---|
| Architect | 9.64 | 9.68 | +0.04 | YES |
| WP/Woo | 9.78 | 9.75 | −0.03 | NO (money YES, integrity NO) |
| UX/UI | 9.87 | 9.87 | ±0.00 | YES |
| SEO/perf | 9.80 | 9.81 | +0.01 | YES |
| Security (documentary) | 9.89 | 9.79 | −0.10 | NO, seller NO |
| QA | 9.26 | 9.26 | ±0.00 | YES conditional |
| Merchant | 9.65 | 9.67 | +0.02 | YES |
| PM | 9.64 | 9.64 | ±0.00 | NO (doc-only) |

**Average: 77.47/8 = 9.68375/10 > 9.5.** Votes 5 YES / 3 NO.

## r17 blockers: closed

Unified sync queue on form/REST/quick/bulk update surfaces exact live 41/41 seller+admin; P1/P4 closed; perf guards verified; QA r17 witness gaps now red; PM r17 doc defects closed; GW20 spent gate 0.55 load 7.30; GW21 0.75 split priced, GW8+GW21=1.85 entry program.

## NEW proven defects — commit blocked, micro-fix r18 required

1. **REST create grouped parent never binds sync (security §3.1 + WP, convergent).** Pre-insert id 0 → `syncNeeded(0,…)=false`, nothing queued; Woo grouped create raw-syncs `_children` no status check → seller+admin publish `grouped_products=[900k, draft/private 50k]` plants rows `["50000","900000"]` lookup min 50000 zero audit until later routine save. Batch-create + wc-analytics create inherit. Form create heals; variable create unaffected. Fix: bind+apply sync for final id on create in `recordProductRest` (or pending-create flag), regressions + live seller/admin create/batch/analytics.
2. **Variation save under grouped parent (WP).** Woo does not check parent type; deferred raw parent sync at shutdown re-poisons exact rows with draft price; no guard re-proves after. Fix in same seam: re-prove/resync grouped parent after variation save (shutdown ordering after Woo deferred sync).
3. **PUT/batch response body pre-sync price (WP −0.03; UX/merchant/architect residual).** Stored/lookup/GET exact, response body carries 50000. WP: response is updated representation, cheap fix in same seam. Fix so response reflects synced price, or prove seam impossibility with evidence.
4. **PM doc defects (doc-only):** G2 progress bullet line 54 sessions/calibration stale (fix-r16/r17 synthesis vs fix-r17 E 02:48:01); ledger capacity heading line 200 reads GW11 spent while GW11 0.10 open.
5. **QA witness gaps (4 green mutations):** REST priced-branch sync bind, bindSyncQueue stale-clear, sync bind on refused REST priced save, form priced bind only-when-ok. Add distinct assertions.

## Standing debt / owner (unchanged, separate)

RestDispatchGuard 1260 uncapped, GW21 0.75 + GW8 1.10 = 1.85 before phase-3 code; GW11 0.10 open; ledger 28/33/1 remaining 6.75 gate 0.55 load 7.30; accepted 0%; actuals 0/62; G2 red unsigned 20/14; T58/T56/CI/SR/T24 stand; growth +43/+49/+29 headroom 7/1/21; graph headroom 309 apply 1498/1500; package 1,244,605B; coverage range 94.09–94.13/79.25–79.29.

## Decision

Average >9.5 but proven fixable defects remain → **no commit**. Micro-fix r18: A core (create sync + variation-under-grouped + response body + QA witnesses), C docs (PM lines + GW22 pricing + r18 mirrors), E integration (suites + live create/batch/analytics/variation/PUT-body seller+admin + GW22 spend + checker LAST), confirmation audit r19. Local incomplete checkpoint only if r19 avg >9.5 and no proven defects. No push.
