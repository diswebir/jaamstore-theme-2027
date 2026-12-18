# Phase 2 audit round 4 — synthesis (orchestrator)

Date: 2026-12-17 ~16:22 UTC. Threshold: avg **> 9.5** to complete phase 2 + local commit. No push.

## Scores

| Persona | r3 | r4 headline | r4 excl-owner | Verdict |
|---|---:|---:|---:|---|
| Architect | 9.10 | **9.35** | 9.70 | checkpoint YES if avg >9.5; complete/G2 NO |
| WP/Woo | 9.45 | **9.58** | 9.58 | checkpoint YES; complete/G2 NO |
| UX/UI | 8.35 | **9.05** | 9.05 | complete NO |
| SEO/perf | 8.90 | **9.10** | 9.30 | checkpoint YES; G2 NO |
| Security | 9.24 doc | **9.46 doc** (9.26 combined) | — | commit NO; seller role not on real site yet |
| QA | 8.50 | **8.60** | 9.40 | commit YES; gate NO |
| Merchant | 9.10 | **9.43** | 9.63 | checkpoint YES; complete NO |
| PM | 9.05 | **9.33** | 9.63 | commit YES conditional avg + stale-mirror cleanup |

**Headline sum 73.90 / 8 = 9.2375 avg < 9.5.** Phase 2 NOT complete. No commit as complete, no phase 3. Fix round 4 dispatched, then audit round 5.

Progress: r1 6.59 → r2 8.35 → r3 8.96 → r4 9.24. All r3 convergent defects verified closed by multiple personas (paid-order REST attacks live 403, readonly repeater, draft honesty, caps from matrix, lazy tabs, held reject, metabox caps/counters, ledger/G2 sync, T51 migration, T01 §3.2). Remaining gap is (a) newly proven defects in fix-r3 code, (b) UX/perf/QA evidence + polish, (c) owner items (signatures, T58, T24, axe/e2e CI, PHP coverage CI, session announce by 2026-12-24) — owner items stay open, never faked; G2 red unsigned.

## Convergent / proven defects for fix round 4

### Security / WP (proven, highest priority)
1. **Direct order-item AJAX bypasses paid-order gate** (security −0.26, QA, WP): `woocommerce_remove_order_item` deletes paid line item + restores stock before gate throws; `save_order_items` persists line-total cuts with no order save; `add_order_fee` persists fee item. Seller-reachable. Fix: item-level paid-order gate (pre-check item AJAX + delete/save-item hooks), live re-probe all 403 zero DB change.
2. **Money normalization gaps** (security −0.08): `"-9000000e0"` scientific, RTL-mark/underscore/%/zero-width variants, admin fee AJAX `amount="-90%"` / `"-9000000e0"` bypass `guardNegativeFeeAjax`. Mirror Woo `wc_format_decimal`/`floatval` or fail-closed.
3. **`MetaCapGuard::existingOrderShape()` get_items() default line_item only** (WP −0.10): shipping/fee absent, coupon_codes always empty → REST dishonest 200 on shipping/fee cut; echoing existing coupon_lines false-403. Fix explicit types + stub to Woo default + tests + live probes.
4. Status-only paid laundering (completed, no date_paid → pending → reduce) −0.04; non-REST `apply_coupon` usage-count burn −0.03; SystemTools actor-0 unaudited seam (architect+security); lazy tab any-view-cap fetches orders/tools HTML incl. readonly sensitive values — per-tab view cap; draft INF percent; held-reject child integrity.
5. Draft save seam void: `saved:true` even when nothing persists (architect probe); held `heldRows()` truncation meta discarded (row 501+ silent); `rejectHeldRow` audits before whole-batch save (race); recovery twicedaily ~12h; price-reject `wp_die` kills whole save; uninstall missing `jaam_audit_failure_alert`; dead `jaam_panel_tools_extra` slot; held queue no cross-batch dedupe.

### UX / merchant
6. Lazy-load focus loss (innerHTML replace), lazy gallery opener disabled/non-collapsible; missing `aria-describedby` image/repeater, `aria-invalid` on button; char counter `aria-hidden` no maxlength; unstyled switch; toast no close/pause, diff rendering raw English keys + `[object Object]`; drag no mouseup reset/drop announce/drop-after-last, empty color `#000000`-looking; diff/held tables no mobile cards, thead removed; English percent placeholder `e.g. 5 or -5`; gallery radio aria duplication, counter «۱ از ۱۲» beside empty state, badge no preview/remove; technical string leaks (نامک، `(pa_…)`، English icon/gallery names). UX path: 7 fixes ≈ +0.48 → ~9.53.
7. Merchant: preview lacks identity/contact tabs −0.07, focal numeric 0–100 −0.07, seller-user creation guidance −0.05, notification recipient read-only −0.05, draft percent last-wins −0.03, held-approve still batch −0.03.

### Perf / QA evidence
8. No 752-product/query-count/TTFB benchmark (GW1 priced unrun) −0.22 SEO; full panel HTTP weight vs r3 827KB never re-measured live. Run GW1 locally on synthetic 752 in test WP (backup/restore, labelled synthetic, never merchant data).
9. Panel JS graph 18,248 gzip headroom 184B, ratchet cap−100 (honest, not goalpost-moving, but gate weakening) −0.12 SEO/−0.05 QA: trim ≥1,500B gzip, restore cap−1500.
10. Paid-order guard fresh-loads persisted order on every logged-in order save incl. checkout/unpaid, no early exit −0.08; lazy-tab AJAX rebuilds full context before unknown-tab validation; held reject rewrites whole batch; DDL `information_schema.columns` every admin_init −0.05; price full-scan/sync-apply/`rowsByIds` N+1 −0.10; search LIKE unchanged.
11. QA: `check:css-bundles` not in CI −0.10; lazy-tab endpoint zero unit coverage (mutation 422→200 green) −0.10; prune chunk tautology (mutation green) −0.05; thin script floors; checker stored output stale from parallel reports (refresh LAST at integration); e2e/axe/PHP-coverage CI-only evidence gaps stay owner/CI.

### Architect / PM / docs
12. God-classes grew (Panel 1446, PricingHooks 1544/64 methods, MetaCapGuard 1106), no split/deferral ADR −0.12; residual cap literals; only 8/39 matrix actions have production callers; path-deviation ADR open (G2-19); notification catalog codes no consumer; migration warning not surfaced to merchant.
13. PM: T01/T51 promotion to built justified (→28/33/1, remaining 6.50) at final integration citing audit; stale mirrors (G2 checker sentences, T61 text, BUILD-STATE phase-2 summary at fix-r1 numbers, duplicate heartbeat lines); capacity push dependency untriggered (GW2/GW3 CI needs push, no owner/date), working-day calendar undefined, merchant-data deadline unnamed, no first-red-CI contingency; actuals zero per task; status-bar inconsistency; flat optimistic remaining pricing.

## Fix round 4 partition

- **A (core security/WP):** items 1–5 + paid-guard early exit + DDL admin_init caching. Live-probe list for integration.
- **B (theme UX/merchant):** items 6–7 (all UX 7 fixes + merchant code-only items). DOM tests for each.
- **C (perf/QA/tooling):** items 8–11 (GW1 synthetic benchmark, JS trim + ratchet restore, CI css-bundles, lazy endpoint tests, prune pin, script floors, N+1/lazy-context/held-rewrite/search where feasible).
- **D (docs/PM/architect):** items 12–13 (split ADR with cost or actual split of smallest seam, cap literals, matrix caller map, G2-19 ADR, catalog consumer or removal, migration warning surface, ledger promotion + stale mirrors + capacity/actuals/pricing honesty).
- **E integration:** coordination, full suites/coverage/package, checker allowlist + refresh LAST, live WP matrix (item-AJAX attacks, shipping/fee REST, coupon echo, percent/scientific fee, lazy per-tab cap, draft seam, held truncation), ledger/G2/BUILD-STATE sync.

Then audit round 5 (8 personas). Commit phase 2 locally only if avg >9.5; if avg >9.5 but proven fixable defects remain, micro-fix + confirmation audit (phase 0/1 precedent). G2 stays red regardless until owner items close; no gate pass claimed; no push without Reza.
