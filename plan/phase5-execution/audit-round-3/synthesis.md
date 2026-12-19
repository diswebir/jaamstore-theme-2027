# Phase 5 audit round 3 — synthesis (HEAD 036231a)

Average **9.5625/10** (>9.5) BUT proven defects remain → phase 5 NOT complete yet. Fix round 3 (small) required.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.4 | no |
| WP/Woo | 9.7 | code yes / complete no (carry) |
| UX/UI | 9.4 | no |
| SEO/Perf | 9.6 | yes |
| Security | 9.5 | no |
| QA | 9.6 | no (only C1–C3/G5) |
| Merchant | 9.7 | yes (launch no) |
| PM | 9.6 | no complete / yes enter P6 |

Proven defects to close:
1. Security: recursion only in InquiryWall; Store surfaces direct-child only — `groupedChildState` (`PriceGuardStoreTransform.php:72-86`), `stateFromPost` (`StoreApiPriceGuard.php:288-322`), cart/checkout (`PriceGuardStoreTransform.php:258`, `PriceGuardCartWc.php:217-226`), classic on-sale (`PriceGuardClassicArchive.php:353-372`) leak nested inquiry sentinel in prices/price_html. SQL oracle `groupedBadChildExclusion` (`PriceGuardClassicArchive.php:64-81`) direct-only. Reindex only direct parent (`IndexHooks.php:117-125`). Fix: recursive everywhere + nested Store/SQL tests + ancestor reindex.
2. Architect: C8 containment claim false — archive/single/Enqueue not in growth-cap baseline (only CatalogWiring capped). Add three files at current size to baseline or retract claim. Parity test still hand-built stubs (non-blocking).
3. UX: restoreFocus fsm branch picks hidden target (`archive-render.js:183-198`; hidden label/group/search) → focus to body. Skip [hidden]-ancestor targets, fall through to count. Minor phase-6: applyState cart badge removal.
Minors recorded (non-blocking): note placement vs panel help, brand warning AJAX/tab/dup, C3 row scope, h1 unit assert, drift gzip recompute, alt duplication, banner sizes, is_tax scope, classic tag sort/count, forced facet checkbox affordance, capped template render test, DTO parity guardPrice/flat fixture.

Carry C1–C9 explicit not PASS; G5 red; completion ≠ gate pass. Next: lean fix3, targeted tests, full serial suite+coverage, serial live probe incl. Store nested sentinel, then confirm audit security/architect/UX (+QA if needed). If avg stays >9.5 and no proven defects: phase 5 COMPLETE (code), enter phase 6 immediately.
