# Phase 6 audit round 4 — synthesis (HEAD dc0a02b)

Average **9.4625/10** (75.7/8) — below 9.5, phase 6 NOT complete, phase 7 entry NO. Rounds: 8.0875 → 8.9125 → 9.3625 → 9.4625.

| Seat | Score | Vote |
|---|---|---|
| Architect | 9.4 | no |
| WP/Woo | 9.6 | yes |
| UX/UI | 9.4 | no |
| SEO/Perf | 9.6 | yes |
| Security | 9.0 | no |
| QA | 9.4 | no |
| Merchant | 9.7 | yes |
| PM | 9.6 | no (doc staleness) |

Evidence agreed: PHPUnit 1203/1203, Vitest 715/715, live 39/39, plan-consistency 0 fail.

## Proven defects (fix round 4, lean)
1. Security P1: '+' in non-prefix position zeroes mobile identity in mode2 (OrderInput.php:48): 0912+3456789 etc Woo-valid, normalizeMobile='' → coupon repeats unlimited with fresh email, trace 404. Strip '+' like other separators + tests/probe mid-plus form; legacy '+' rows in mobileForms.
2. UX: tray focus rescue has no target on wishlist page (compare-tray.js:160-163) → body; optimistic emit hides tray before settle rescue (focus theft if user tabbed); external emptying (auth-loss) no rescue.
3. UX: wishlist rail getCards().then without catch (orders.js:760-770): catalog failure after successful toggle leaves stale grid/counter, dead "added" button; next.focus() unconditional.
4. UX: ?ids= add-before-load via picker lost on first snapshot equality return (compare.js:333-340); sharedTouched only set for remove.
5. Arch: PHP direction parser case-sensitive, PHP is not (check-architecture.mjs:64-76,197-204): lowercase use makes no edge, forbidden/cycle checks bypassed.
6. Arch/SEO/QA: JS budget graph + cycle guard regex single-quote only (phase6-fix2-client.test.mjs:737-738, check-architecture.mjs:170): double-quote/backtick import escapes caps.
7. Arch: 22 of 65 phase-6 new files uncapped incl ComparisonBoard.php 453, template-compare.php 302; cap all delta=0 or written Woo-override exemption + cap rest.
8. QA: test:plan-consistency incomplete 11/109 violates suite rule (each fix round full run) and fix3 touched allowlist; run full 109 or cite CI result. Coverage floors not re-ratcheted after fix3 (gaps 3.8-8.3). Probe nits: mail_log global substring, oid lookup no orderby, noindex parser asserts not durable in repo, route map hand-maintained drift risk.
9. Docs: BUILD-STATE:299 "No commit/push" vs dc0a02b pushed (third repeat — fix the pattern, e.g. integrator writes hash line after push or orchestrator appends); G6.md:40-41,126 stale fix3 status/evidence numbers 1198/711/38 vs 1203/715/39, client/integration reports unlisted.

Carry explicit not PASS: PHP coverage, visual diff T17/T31+manifest, CWV, G6 red + 7 owner decisions + P0, Woo+jQuery order route 76886B (JS-P8-T19), GET /state cookieless, sitemap noindex + compare print header, flat core wiring + legacy cycles, legacy mobile rows, email deliverability, mode1 line_total + Store hook live check.
Next: lean fix round 4 (single builder enough; targeted tests, full serial suite incl full plan-consistency meta suite, serial live probe with mid-plus check), commit+push, audit round 5.
