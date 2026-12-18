# Phase-3 entry fix — PM + MERCHANT confirmation audit

Clone `~/workspace/jaamstore-muse-edite`, HEAD `33dc6d6`
(phase-2 incomplete checkpoint), entry tree uncommitted.
Read: `plan/phase3-entry/fix.md`,
`plan/phase3-entry/audit/pm-merchant.md` (9.30, NO
documentary), ledger (title, §37, GW rows, capacity,
sessions, owner list, 62-row task table), G2 (header,
open items, entry condition, owner list, signatures),
BUILD-STATE (phase-2 line, heartbeat tail). Independent
checks: ledger recount from the 62-row table and GW
rows, stale-phrase grep across ledger/G2/BUILD-STATE,
git status. No edits except this report.

## Verdict

**Score 9.55/10 — entry-commit: NO (documentary micro-sync).**
Every substantive PM defect is closed: GW11 residual and
price, owner item (9), clock clarity, arithmetic, and
six of the seven stale-mirror groups. One governing
stale phrase survives the fix that claimed to remove it,
in the ledger's own current-status paragraph and in a
G2 open item. No code, money, or merchant defect. The
remaining fix is text-only and small; phase-3 code stays
blocked regardless (G2 disposition + entry-tree commit
+ 2 working days after the later).

## Closed — verified

1. **GW11 residual/price (PM §2, required 1).** Residual
   moved out of GW10 row (ledger 179, now a pointer to
   the GW11 row) into GW11 row 180: notice done
   (visible before tablist, peek does not consume,
   `draft_saved` silent), residual honest (detail still
   needs shop-tab JS, transient expires 600s). The 0.10
   is justified in-row, not merely kept: pay path still
   needs server-side detail render + expiry behaviour +
   regression + live evidence; accept path still needs
   a recorded owner decision; 0.10 is the ledger's
   minimum witness/acceptance step and neither path
   closes for less. Deadline basis stated: decision by
   G2S−4, closure by G2S−2. Merchant truth unchanged
   and correct: a no-JS seller knows a result waits,
   still cannot read it; GW11 not closed.
2. **Owner item (9) (PM §5, required 2).** Added to both
   governing lists — ledger owner list item 9 and G2
   owner mirror item (۹) — residual in one line
   (JS detail + 600s expiry), priced choice (explicit
   acceptance vs pay the remaining 0.10 for full no-JS
   rendering with regression + live evidence), decision
   deadline G2S−4, closure G2S−2, and the explicit
   statement that until decided GW11 0.10 stays in gate
   0.55 / load 7.30 and is not counted closed. Items
   (1)–(8) unchanged and still mirror-exact between
   ledger and G2; none answered by inference from G1.
3. **Clock clarity (PM §4, required 4).** G2 condition
   (1) restated: checkpoint `33dc6d6` committed but
   "به‌تنهایی ساعت ۲ روز کاری را شروع نمی‌کند"; the
   separate entry-tree commit (not done) starts the
   clock, 2 working days from the later of entry-tree
   commit and G2 disposition. Same statement in
   BUILD-STATE phase-2 tail. A reader can no longer
   tick (1) and miss the entry commit.
4. **Arithmetic (PM §3).** Independent recount: task
   table **28 built / 33 partial / 1 open (T58)**,
   remaining sum **6.75**; GW remaining nonzero only
   GW2 0.25 + GW3 0.10 + GW4 0.05 + GW5 0.05 + GW11
   0.10 = gate **0.55**, GW6 0.25 reserve separate
   (0.80 with reserve); load 6.75 + 0.55 = **7.30**;
   buckets 0.15+0.20+5.05+1.90 = 7.30. Entry 2.10
   (GW8 1.10 + GW21 1.00) and the newly priced facade
   sunset 0.25 both outside remaining/gate/load, sunset
   trigger named (phase-6 split programme or first
   facade-signature change). No promotion, no double
   count. G2 red, unsigned (all three signature lines
   "امضا نشده"), accepted value zero; no gate pass
   claimed anywhere.
5. **Stale mirrors §6.2–6.7.** Denominator 90/97 in
   ledger §37, GW2 row 171 (first CI coverage on
   90/97) and G2 open item 9; growth baseline restated
   as 12 capped rows (Panel 1550, PanelOnboarding 207,
   PanelSearch 168, PriceEditor 1900, RestDispatchGuard
   505 + five seams, PricingHooks 2252, MetaCapGuard
   2967) in §37 and G2 item 20; gate-work intro and
   capacity headings now past-tense entry-done; G2
   entry-condition opening restated (not only appended)
   and header tail corrected to checkpoint committed /
   entry tree uncommitted; BUILD-STATE mid-line
   checkpoint-next removed and tail updated with entry
   audit + fix; ledger session-table heading updated
   with entry A/B/E row (GW8-B 05:15:55, GW21-A
   05:16:20, E 05:32:49 UTC) and entry-audit row.
   Actuals still 0/62, no duration or coefficient
   invented from mtimes.

## Not closed — residual documentary defect

**§6.1 is only partly fixed.** Ledger title and the
§37 opening now state checkpoint `33dc6d6` committed /
entry done / entry tree uncommitted — but the same §37
current-status paragraph still contains, three times,
the present-tense phrase the fix claimed to remove:
"همگام‌سازی سندی دور ۲۱ انجام شد و کامیت داخلی
چک‌پوینت ناتمام قدم بعدی است" (ledger line 37, ×3).
The paragraph contradicts its own opening. The same
phrase survives once in a governing G2 open item:
item 12 (G2 line 119), "همگام‌سازی سندی دور ۲۱ انجام
شد و کامیت داخلی چک‌پوینت ناتمام قدم بعدی است",
inside the still-open acceptance item. `fix.md` §3
claims "ledger title + §37 checkpoint-next → checkpoint
committed / entry done"; that claim is true of the
title and the §37 opening only.

Classification of the other grep hits, so the next
round does not loop: the same phrase in G2 evidence
bullets (lines 68–94) and in the historical chain
inside G2 line 131, plus 83/90 and 1790/2252/2967 in
dated round evidence, are historical mentions in dated
records — acceptable under the original audit's own
rule ("Historical mentions are fine"). They are not
the defect; the governing §37 paragraph and G2 item
12 are.

Minor, same family, fix in the same pass: session-table
extent mirrors in G2 (lines 54, 104) and BUILD-STATE
phase-2 line still say the table runs "تا ممیزی دور ۲۱
و همگام‌سازی سندی دور ۲۱", while the ledger table now
runs to the entry audit + fix. Actuals unchanged; the
mirrors simply disagree with the updated table.

## Required to flip to YES (doc-sync only, no code)

1. Replace the three §37 occurrences and the G2 item-12
   occurrence of "کامیت داخلی چک‌پوینت ناتمام قدم بعدی
   است" with the committed/entry-done wording already
   used in the §37 opening.
2. Update the session-table extent in G2 lines 54/104
   and BUILD-STATE phase-2 line to match the ledger
   table (entry audit + fix), actuals still 0/62.
3. Refresh the stored plan-consistency checker output
   LAST, after all confirmation reports (this one
   included) have landed — the stored output predates
   the confirmation reports and will be stale by their
   landing; refresh is the integrator's closing step,
   not this auditor's.

Then entry-commit on Reza's word as before; phase-3
code still needs G2 disposition + entry-tree commit +
2 working days after the later. Push/CI (GW2 PHP
coverage on 90/97), T56, T58/T24, deferrals, actuals,
ADR-026, T42/T43 and owner item (9) all remain open
exactly as listed — entry completion closes none of
them.
