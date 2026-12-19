# Phase 6 audit round 5 — synthesis (HEAD 70b2759)

Average **9.55/10** (76.4/8) — above 9.5 BUT proven defects remain, completion withheld, phase 7 entry NO until fix5 + confirm. Rounds: 8.0875 → 8.9125 → 9.3625 → 9.4625 → 9.55.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.5 | no |
| WP/Woo | 9.7 | yes |
| UX/UI | 9.6 | no |
| SEO/Perf | 9.6 | yes |
| Security | 9.2 | no |
| QA | 9.5 | no |
| Merchant | 9.6 | yes |
| PM | 9.7 | no (G6 staleness) |

Evidence agreed: PHPUnit 1204/1204, Vitest 721/721, live 40/40, meta plan-consistency 109/109.

## Proven defects (lean fix round 5)
1. Security: national mobile without zero 9123456789 and 0989123456789 Woo-valid in mode2, normalizeMobile='' → coupon repeats unlimited with fresh email, trace 404 (OrderInput.php:42-58). Fold ^9\d{9}$ and ^098(9\d{9})$ + legacy forms + test/probe. Audit the whole equivalence class this time: every Woo-valid spelling of an Iranian mobile must normalize to one identity or be rejected in mode2 — enumerate from WC_Validation, do not patch one form per round.
2. UX: wishlist rail retry activation deletes focused button via load() clearing wError → focus body; neither success nor re-failure restores focus (orders.js:692-693,700-707).
3. UX: tray rescue selector list gives DOM order not trigger priority → rescue lands on top h1 (invisible on home, front-page.php:65); unconditional tabindex=-1 on button target removes it from Tab forever (compare-tray.js:110-112).
4. Regex whitespace class: import{x}from"./a.js", export{x}from, import"./a.js", import ("./a.js"), same-line ;-joined import escape budget graph (phase6-fix2-client.test.mjs:733-734), cycle guard (check-architecture.mjs:112) and runtime Enqueue.php:191 for import"./a.js". Fix all three regexes with \s* forms + fixtures for every spelling; audit the whole import-spelling class.
5. Docs: G6 stale vs fix4 (G6.md:23-27,44,125-135: fix4 "in progress", meta 11/109, evidence 1203/715/39). Sync G6 in the same post-push status commit as BUILD-STATE from now on.
6. Wishlist margin exactly 448 = lock floor, zero slack (fail-closed, recorded risk; any growth must compensate).

Carry explicit not PASS: PHP coverage, visual diff T17/T31+manifest, CWV, G6 red + 7 owner decisions + P0, Woo+jQuery 76886B JS-P8-T19, GET /state cookieless, sitemap noindex + compare print header, flat core wiring + legacy cycles, legacy mobile rows beyond counted groupings, email deliverability, mode1 line_total + Store hook live check, meta raw log not in repo.
Next: lean fix5 single builder (targeted tests, full serial suite, serial live probe with no-zero mobile check; meta suite only if allowlist touched), commit+push+BUILD-STATE/G6 sync, confirm audit arch/UX/security/QA/PM.
