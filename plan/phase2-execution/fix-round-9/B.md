# Fix round 9 — B (theme/UX micro-fix)

Scope: audit-round-9 synthesis B line + merchant §۲ (cumulative
progress, conflict names) + ux-ui §۳ minors + architect
blocked-state lifecycle (theme half). No commit/push.
HEAD `aea1316`, tree uncommitted. Core A had **not landed**
when B ran (no blocked-queue query, abandon handler, or
cumulative count in `wp-content/plugins/` at B start or
finish), so the A contract below is defined from the
synthesis/architect text and the theme consumes it
defensively; the seam is named for E integration.

## Core A contract defined by B (seam for E)

- Queue query: `PricingHooks::batchService()->blockedQueueView(int $actorId, bool $isAdmin, int $limit = 50)`
  returning `['rows' => [...], 'total' => int, 'truncated' => bool]`;
  each row: `batch_id`, `conflict_count`,
  `conflicts: [{id, title}]`, `restored_count`, `total_rows`,
  `blocked_at` (epoch), `deadline` (epoch, retention/prune
  deadline). Theme adapter also tolerates
  `rollbackBlockedQueueView`/`blockedBatches`/`listBlockedBatches`,
  `batches`/`items` row keys, `conflict_rows`/`conflict_ids`,
  and `prune_deadline`/`retention_deadline`/`expires_at`/
  `delete_after` deadline spellings, and passes actor/admin/
  limit by parameter name — an A-side rename cannot silently
  empty the queue. Actor-or-admin scoping is core's job; the
  theme passes the current user id and the apply-held
  (admin) flag.
- Abandon/accept handler: admin-post action
  `jaam_price_rollback_abandon`, nonce action of the same
  name, fields `batch_id` + `jaam_abandon_reason`
  (required in the form, maxlength 500, for the audit
  record). Result transient kind `rollback_abandon` with
  `ok` + `result.error`; theme renders Persian for
  `reason_required`, `batch_not_blocked`,
  `already_terminal`, `abandon_failed`, `audit_failed`
  (check-the-queue wording) and a kind-aware default.
  Aliases `blocked_abandon`/`rollback_accept` also render.
- Cumulative progress: `progress.restored` cumulative
  and/or `progress.restored_cumulative` (theme takes the
  largest honest count among cumulative keys,
  `progress.restored`, and the restored list, so slice-only
  lists never read backwards).
- Until A lands, `render()` shows the visible blocked-queue
  alert (core query missing), never a false empty queue —
  E must confirm the alert is gone once A is in.

## Fixes (all in `PriceEditor.php`, 1287 → 1617 lines)

1. **Blocked queue UI, held-queue pattern**: persistent
   «دسته‌های بازگردانی مسدود» section in the price tab,
   rendered from core data (not the 600s transient): per
   batch the short code in `<bdi dir="ltr">`, Persian
   conflict count, restored/total when supplied, conflict
   product names (≤100 + remainder), blocked date and
   retention deadline («تا … در این فهرست می‌ماند؛ پیش از
   آن تاریخ تعیین تکلیفش کنید»), fix-all-before-first-
   retry-slice guidance, retry form (existing
   `jaam_price_rollback` + continue lock, «تلاش دوباره
   بازگردانی دسته»), and abandon/accept form (Persian
   confirm naming the terminal consequence + audit record,
   required labelled reason input). Truncation announced
   with counts like the held queue. Empty state states no
   blocked batch and where one would appear; a throwing/
   missing core query renders a visible Persian
   `role="alert"` («ممکن است دسته‌هایی منتظر اصلاح قیمت و
   تلاش دوباره باشند»), never an empty queue. Conflict
   titles are filled by one bounded `rowsByIds` lookup
   (≤100 ids per result/batch, ≤500 total; product-number
   fallback), now covering apply results and blocked
   batches as well as rollback results.
2. **Conflict names up to 100 + remainder** (was 10):
   `conflictNamesHtml` shows 100 names and counts the
   remainder against the true conflict total
   (`conflict_count`/`progress.conflicts`), so the
   fix-all guidance is executable for 25- or 125-conflict
   batches. Render lookup widened 10 → 100 to match.
3. **Cumulative progress display**: rollback summary and
   «تا اینجا X از Y … Z مانده» hint use the cumulative
   restored count (core A contract above); slice 2 of
   60/25 reads ۵۰ از ۶۰ و ۱۰ مانده, and the multi-slice
   blocked summary shows the cumulative total restored
   (۵۵), not the final slice. Conflict count likewise
   takes the true total.
4. **UX minors**: (a) CSV `preview=null` file-error
   sentence prints once — the duplicated «فایل: …» list
   entry under the identical summary is dropped, further
   errors still list; (b) apply-complete conflicts name
   the products (bounded 100 + remainder against
   `conflict_count`), not a bare count; (c) `audit_failed`
   blocked summary now matches the retry button and
   fix-first order («اول قیمت ردیف‌های تعارض را …، بعد
   «تلاش دوباره بازگردانی دسته» را بزنید»), and the
   non-blocked audit hints name the actual continue
   button («ادامه بازگردانی دسته» / «ادامه اعمال قیمت‌ها»).

## Graph/budget (gzip, level 9) — no JS changed

- Panel initial graph (panel+shared+tinymce-table):
  **16623** unchanged, headroom **309** under 16932.
- Picker chunk: **2195** / 2250 unchanged (headroom 55).
- Apply chunk: **1498** / 1500 unchanged (headroom **2**;
  blocked-queue forms reuse the existing confirm/continue
  locks, so no trim/split was needed this round — the
  next apply-loop feature must still trim or split).
- Session total (initial + price 3447/picker/tools 2553/
  timings 229/apply): **26545** / 27282 unchanged.
- Growth cap green: Panel +29/50 (B untouched this round),
  PricingHooks +46, MetaCapGuard +48 (A's parallel work).

## Tests

- New `tests/php/Phase2FixRound9BTest.php` (**10 tests**):
  blocked list (bdi code, counts, names, blocked date +
  deadline, retry + abandon confirm/reason forms), empty
  state, truncation counts, visible exception alert,
  125 conflicts → 100 names + «و ۲۵ محصول دیگر», slice-2
  cumulative progress (۵۰ از ۶۰، ۱۰ مانده), multi-slice
  blocked summary cumulative ۵۵, CSV file sentence exactly
  once, apply-complete conflict names + remainder,
  audit_failed blocked fix-first wording, abandon ok/
  error Persian with no raw codes.
- `tests/php/Phase2FixRound8BTest.php`: two assertions
  updated to the r9 contract (25 conflict names all shown,
  no remainder; CSV sentence once, no «فایل:» duplicate).
- New `tests/js/phase2-fix-round9-b.test.mjs` (**1 test**):
  exact graph numbers above.
- **PHPUnit full: 608 tests, 6833 assertions, OK.**
- **Vitest full: 521/521 passed, 29/29 files.**
- `php -l` clean on `PriceEditor.php` (portable PHP 8.4.23).

## Notes for E/audit r10

- Live probes: block a batch, let the result transient
  expire (or close/reopen next day) → batch rediscoverable
  in the blocked queue with code/names/deadline; fix prices
  → retry from the queue restores; deleted-product batch →
  abandon with reason seals terminal + audited and leaves
  the queue; queue query failure → visible alert, not
  empty; 60-row rollback slice 2 reads cumulative;
  25-conflict blocked names all visible.
- Seam to verify against A's landed code: exact
  `blockedQueueView` name/args/row keys, abandon action +
  reason field name + result kind/error codes, cumulative
  progress key, and that `deadline` is the real prune
  instant (blocked_at-based or announced), not apply+90d
  silently. Theme tolerates the aliases listed above;
  anything outside them needs a B follow-up, not a guess.
- Apply chunk headroom is still 2 bytes: named, not hidden.
