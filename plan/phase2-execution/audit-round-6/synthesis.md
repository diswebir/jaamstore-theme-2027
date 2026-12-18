# Phase 2 audit round 6 — synthesis

2026-12-17 ~18:58 UTC. Threshold avg >9.5.

Architect 9.54, WP 9.76, UX 9.69, SEO 9.64, Security 9.51doc/9.31combined, QA 9.20, Merchant 9.64, PM 9.47.
**Sum 76.45/8 = 9.55625 avg > 9.5.** BUT proven fixable defects remain → micro-fix round 6 + confirmation audit r7 before local commit (phase 0/1 precedent, WP/UX/security verdicts). No phase-complete/G2 claim; G2 red unsigned; owner questions: G2 session/signatures extension, T56 coupon-cap source, push/CI, T58/T24 data, deferrals, actuals, ADR-026, T42/T43.

Micro-fix list:
A core: woocommerce_bulk_edit_variations guard (price/sale/schedule/decrease per-variation decision+audit) + enumerate seller surfaces from Woo (WC_AJAX events+REST+bulk/quick) into threat model with guard coverage table; sale-date wp_timezone parse/format+Tehran test; REST identity product/variation/method/rate + payment_method_title/parent_id + meta_data internal keys; audit-after-nonce/cap; grant/revoke download guard+audit; chunked lease exactly-one/token expiry continuation; rollback+recoverStuck bounded 25-row slices writes-per-call test; wc/v4 refunds regex; held reject-child; system-page slug self-heal.
B theme: apply double-submit lock + clear confirmed on failure + focus return; busy-disable focus record/restore or aria-disabled; picker seq-on-input/Enter preventDefault/no readonly picker/show+clear selection; money Persian thousands/percent/toman, batch ordinal stable, applyWaitText(0), progress %, announcer timer, focal desync, import dry-run busy; T56 rejection message names cap number.
C QA/docs: CI lock exact (check:font-mut red), RUNNABLE exact-lock, T56 ask in ledger/G2 with deadline, T58 split named, actuals mtimes, stale mirrors, session cap fixed + chunk URL versioning if safe, stale dist zip.
E integration: full suites, checker allowlist+refresh LAST, live probes bulk-edit variations seller zero-change, sale-date Tehran form, REST identity/meta, rollback/recovery bounded, apply double-submit; docs sync.
Then audit r7 confirmation all 8; commit locally if avg>9.5 and no proven defects; GW8 panel split before phase-3 code; no push.
