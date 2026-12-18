# Phase-3 entry audit — synthesis

Auditors: architect 9.4 (entry-complete YES), security/WP-Woo
9.6 (seller YES), QA 9.3 (YES, conditions), PM+merchant 9.3
(entry complete NO, documentary). **Average 9.40/10**
(37.6/4). Base HEAD `33dc6d6`, entry tree uncommitted.

Consensus: the entry work itself is done and honest — GW8
1.10 and GW21 1.00 spent/closed on reproduced evidence
(verbatim seam moves, mirror test derived from matrix rows,
singular force-delete widening locked and live-proven, GW11
notice peek-not-consume). No production/seller defect found.
GW11's 0.10 correctly stays open: detail still needs shop-tab
JS and the transient expires at 600s. Entry-complete is not
phase-3 start: G2 disposition + entry-tree commit + 2 working
days after the later still gate phase-3 code; G2 red/unsigned.

Proven defects to fix (all fixed in `../fix.md`):
1. GW8 seam files uncapped (architect/QA): PanelOnboarding
   207 + PanelSearch 168 absent from growth baseline; +500
   probe passed silently. PriceEditor 1900 likewise uncapped.
2. Surviving mutant (QA): severing GW11 `panelContext`
   wiring left the full suite green — no reflection test.
3. PM documentary: GW11 residual written into GW10's ledger
   row, GW11 row stale, 0.10 unexplained; owner list missing
   the entry-created GW11 accept-vs-pay decision; stale
   governing mirrors (checkpoint-next, 83/90, 1790 baseline,
   future tense, G2 header/condition opening, BUILD-STATE
   mid-line, session table without entry A/B/E/audit rows);
   G2 condition (1) commit-clock ambiguity.
4. Facade debt unpriced (architect): 24 guard facades + 5
   Panel wrappers, 2 dead `queueShutdownSync*` facades (QA);
   CI coverage label stale at 76/83 (QA).

Residual accepted debt (not entry blockers): Panel 1550/47
god-adjacent, widened public seam surface, hook-callback
identity change (fail-safe), PricingHooks/MetaCapGuard
headroom 3/1, PHP coverage CI-only under GW2, onboarding
`esc_attr` href (pre-existing, trusted filter only).
