# Phase-3 entry audit — PM + MERCHANT (strict)

Clone `~/workspace/jaamstore-muse-edite`, HEAD `33dc6d6`
(phase-2 incomplete checkpoint), entry tree uncommitted.
Read: `plan/phase3-entry/{GW8-B,GW21-A,E-integration}.md`,
ledger (title, §37 status, GW rows 170–194, capacity
202–272, sessions 284+, owner list 377–426, task table),
G2 (header, entry condition 129–147, owner list 148–167,
signatures), BUILD-STATE (phase-2 line 14, heartbeat tail).
Independent checks run by this auditor: growth-cap checker
(9 rows green, exact), targeted PHPUnit
`Phase3EntryGw8Test|Phase3EntryGw21Test` **8/8, 166
assertions OK**, line counts vs `git show HEAD`, ledger
recount from the 62-row table. No edits except this report.

## Verdict

**Score 9.30/10 — entry complete: NO (documentary).**
The entry *work* is done and honestly spent; the entry
*record* is not complete: GW11's residual was written into
the wrong ledger row, GW11's own row and the governing
owner-question list were never updated with the new owner
decision the entry created, and several governing mirrors
still state pre-entry / pre-checkpoint facts as current.
Phase-3 code correctly remains blocked (G2 disposition +
commit + 2 working days). No merchant money defect found.

## 1. GW8 / GW21 spend — honest, with two disclosed absorptions

- **GW8 1.10 spent/closed: verified.** Panel 1819 (HEAD) →
  1550 + PanelOnboarding 207 + PanelSearch 168 (recounted);
  mirror test present and green in my run; ledger row 177
  remaining 0, deadline cell updated. Live panel/onboarding/
  search seller+admin + 6×1 search (E probes 1–2, 9).
- **GW21 1.00 spent/closed: verified.** RestDispatchGuard
  1954 (HEAD) → 515 + 450/375/439/338/84 (recounted), all
  six growth-capped at split size, checker green in my run
  (PricingHooks +47/headroom 3, MetaCapGuard +49/headroom 1,
  seven rows +0). Ledger row 190 remaining 0. Live singular
  force-delete 403/trash/admin, grouped trash resync,
  type-clear purge, REST grouped create (E probes 4–8) —
  merchant-correct: seller cannot force-delete, trash still
  works, grouped price rows/lookup exact after child trash
  and restore.
- **Absorptions disclosed in builder reports, not priced:**
  (a) GW11 persisted notice was built inside GW8-B although
  GW8's priced scope is split 1.0 + mirror 0.10 only;
  (b) singular `wp/v2/product` force-delete widening rode
  inside GW21's 1.00. Both are disclosed (GW8-B §GW11,
  GW21-A §widening; GW21 ledger row names it, GW8 row does
  not name the notice). Since actuals are unrecorded
  (0/62, §5), "spent" everywhere means estimate consumed,
  not measured cost — consistent with the ledger's own
  rule, but the two free riders mean the 2.10 cannot be
  read as proof the estimates were exact.
- Entry stayed outside gate/load/buckets as priced:
  1.10 + 1.00 = **2.10**, no double count into remaining
  6.75 (recount below).

## 2. GW11 residual / price — residual honest, record wrong

- Residual itself is stated honestly and identically in
  E §3, G2 entry update, BUILD-STATE phase-2 tail and
  heartbeat: no-JS notice visible before tablist, transient
  not consumed by peek, `draft_saved` silent — but detail
  still needs shop-tab JS and the transient expires at
  600s. Merchant truth: a no-JS seller now knows a result
  waits but still cannot read it; not closed. Correct.
- **Price: 0.10 stays open — defensible but unexplained.**
  The original 0.10 bought "fix or explicit acceptance";
  a partial fix was delivered free inside GW8, yet the
  full 0.10 remains for acceptance-or-full-rendering.
  Keeping it is the conservative direction (no silent
  closure, gate/load not understated), but no document
  reprices the remainder: is full no-JS result rendering
  really still 0.10 after the notice seam exists, or is
  0.10 now mostly the acceptance step? State it.
- **Defect: the residual text was appended to the GW10
  row (ledger line 179), not GW11's row.** GW11 row 180
  is untouched pre-entry text: "در اصلاح ریز دور ۸ تا ۲۰
  بسته نشد… تا شاهد E یا پذیرش صریح ثبت‌شده، باز است" —
  it does not record the notice fix, the JS-detail/600s
  residual, or that E evidence now exists. Anyone reading
  the GW11 row (the governing row) gets the stale state;
  the true state hides in a closed row. Move/duplicate it
  into row 180 and update its deadline basis.

## 3. Gate / load — unchanged and arithmetically exact

- Ledger recount by this auditor: **28 built / 33 partial /
  1 open (T58)**, remaining sum **6.75**, actuals
  ثبت‌نشده **62/62**. No promotion from entry work. ✔
- Gate rows: GW2 0.25 + GW3 0.10 + GW4 0.05 + GW5 0.05 +
  GW11 0.10 = **0.55**; GW6 0.25 conditional reserve kept
  separate (0.80 with reserve); load 6.75 + 0.55 =
  **7.30**. Buckets 0.15+0.20+5.05+1.90 = 7.30 unchanged;
  GW11 still in G2S−2 bucket and template load (1.40).
  Entry 2.10 correctly outside all of it. ✔
- G2 still red, unsigned, accepted value zero; signatures
  section unchanged. No gate pass claimed anywhere. ✔

## 4. Phase-3 entry conditions — correctly still blocking

G2 condition (1) avg >9.5 (9.7125 ✔) + internal commit,
(2) GW8+GW21 done ✔ (E update appended, condition (2)
marked تمام), (3) G2 pass or Reza's explicit named
decision recorded in G2 ✘. Ledger programme (259–272),
BUILD-STATE tail and heartbeat all agree: entry done ≠
phase-3 start; still **G2 disposition + commit of the
entry tree + 2 working days after the later**. The entry
tree is in fact uncommitted on `33dc6d6` (git status
verified; `refrence/` untouched, no push). ✔
One ambiguity to fix in wording: condition (1)'s "کامیت
داخلی فاز ۲" is now satisfiable by checkpoint `33dc6d6`
while the *entry* commit is a separate, later commit;
E/ledger phrase the remaining commit correctly, but G2's
condition list itself was not restated — a reader can
tick (1) and miss that the entry tree still needs its
own commit before the 2-working-day clock can start.

## 5. Owner questions — list exact, but entry created a ninth

Ledger 377–426 and G2 148–167 agree item-for-item, no
drift: (1) G2 session/signature + G1-waiver carry-over,
announce by 2026-12-24, three signatories by G2S−5 or
replacement G2S anchor; (2) push order, latest G2S−5, in
the session announcement, CI only after push; (3)
deferrals T61/T62 by G2S−5, T34/T35/T40 by G2S−4;
(4) T58 operator (reserve G2S−5) + real seller data
T24/T58 by G2S−4 + SKU/price-row report G2S−5;
(5) actuals — sign conversion coefficient or record
human actuals (draft G2S−4, deadline G2S−2, 25% trigger
at 9.55); (6) ADR-026 separate confirmation; (7)
JS-P0-T42/T43 seven-field records by G2S−1; (8) T56
coupon-cap source, three named options, fail-closed
`MAX_PERCENT = 30.0` until answered, decision by G2S−4,
0.20 implementation to G2S−2. All exact, none answered
by inference from G1. ✔

**Defect: GW11 acceptance is not in the governing list.**
E §3 and the GW10-row text both say closing GW11 needs
"owner acceptance of that residual or the remaining
price" — a new, entry-created owner decision with no
item, no deadline (row 180 still says G2S−2 generically)
and no price statement in either owner list. Add it as
item (9) in ledger + G2 mirror, with the residual stated
in one line (detail needs JS, 600s expiry) and the
accept-vs-pay choice priced. Until then the exact list
Reza is asked from silently omits the one decision this
entry produced.
Actuals note: entry sessions (A/B/E) were not added to
the session table (heading still "تا ممیزی دور ۲۱ و
همگام‌سازی سندی دور ۲۱", ledger 284) and no entry actual
was recorded — consistent with actuals 0/62 and item (5)
staying open, but the table heading/rows are now stale
as a session record.

## 6. Stale mirrors (governing text stating old facts as current)

Historical mentions are fine; these are present-tense
governing mirrors not updated by E:

1. Ledger title (line 1) and §37 status: "کامیت داخلی
   چک‌پوینت ناتمام قدم بعدی است" ×2 — checkpoint
   `33dc6d6` is committed and entry is done; title tail
   was updated, the checkpoint-next phrases were not.
2. Ledger §37: "مخرج پوشش PHP ‏83/90 و خط مبنای رشد
   1790/2252/2967 جاری‌اند" — current is **90/97** and
   Panel baseline **1550** (9 capped rows). Same stale
   denominator in GW2 row 171 ("پوشش PHP در CI روی مخرج
   83/90") and G2 item 9 (line 116). GW2's 0.25 now
   covers first CI coverage on 90/97 — say so.
3. Ledger gate-work intro (165): entry work "پس از
   جلسه/کامیت و پیش از کد فاز ۳ است" — future tense for
   work already spent; capacity headings (150, 202)
   still frame GW21 as upcoming sister work.
4. G2 entry-condition opening (129–131): "برقرار نیست…
   کامیت داخلی چک‌پوینت ناتمام قدم بعدی است… درخت
   کامیت‌نشده" contradicts its own appended E update
   (condition (2) تمام, checkpoint committed, entry tree
   uncommitted). Restate the opening, don't only append.
5. G2 header (line 9) tail: "قرمز و بی‌امضا، بدون کامیت
   و بدون…" — "بدون کامیت" is now false for the
   checkpoint (true only for the entry tree / no phase-2
   completion commit); the label inside the same line was
   updated, the tail was not.
6. BUILD-STATE phase-2 line (14) still contains
   "چک‌پوینت ناتمام قدم بعدی است" mid-line; its tail and
   heartbeat (05:12 checkpoint, 05:32 entry) are correct.
7. Session table heading/rows stop at r21 doc-sync
   (ledger 284); entry A/B/E sessions absent (see §5).

Checker: stored output refreshed last by E (393/401
docs, hash `eb0bc037…`, HEAD `33dc6d6` dirty) — counts
match the three new entry reports; this audit report
itself will change the counts and needs the usual
refresh at integration, not by this auditor.

## Required to flip to YES (doc-sync only, no code)

1. Move GW11 residual into ledger row 180; reprice or
   justify the remaining 0.10 in that row.
2. Add owner item (9) GW11 accept-vs-pay to ledger
   377+ and G2 148+ mirrors, with deadline.
3. Fix stale mirrors §6.1–6.7 (title/§37, denominator
   90/97 + baseline 1550 in §37/GW2/G2-9, entry tense,
   G2 condition opening + header tail, BUILD-STATE
   mid-line, session table entry rows).
4. Restate G2 condition (1) vs entry-tree commit so the
   2-working-day clock start is unambiguous.
Then: commit entry tree only on Reza's word as before;
phase-3 code still needs G2 disposition + commit +
2 working days. Push/CI, T56, T58/T24, deferrals,
actuals, ADR-026, T42/T43 all remain open exactly as
listed — entry completion closes none of them.
