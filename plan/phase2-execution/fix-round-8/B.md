# Fix round 8 — B (theme/UX micro-fix)

Scope: audit-round-8 synthesis B line + ux-ui مانع ۱/۲ + merchant
§۲ + architect silent surfaces (theme half). No commit/push.
HEAD `aea1316`, tree uncommitted; A/C worked in parallel in the
same tree (core contract coordinated live, below).

## Fixes

1. **False success on flat handler errors** (`PriceEditor.php`
   `resultHtml`): every handler shape enumerated from
   `PricingHooks` — preview flat `percent_invalid`, held-child
   flat `batch_not_found`/`parent_not_applied`/
   `held_child_exists`/`held_superseded`/`no_held_rows`,
   held-child nested `forbidden`, CSV `preview => null` +
   `file_too_large_or_missing`, apply/rollback nested `result`,
   held reject/approve `ok`+`result`, `sku_report`,
   `draft_recover`, `draft_saved` — now renders the Persian map
   sentence (what did not change + next step). Preview branch
   requires an array preview; flat `ok=false`+`error` and
   csv-null branches sit before the nested branch; unknown/
   error shapes render honest uncertainty («موفقیتی ثبت نشده
   است»), and «نتیجه انجام شد.» renders only on explicit
   `ok=true`. New map entries: `held_superseded`,
   `no_held_rows`, `held_row_not_found`, `percent_invalid`,
   `file_too_large(_or_missing)`, `rollback_conflicts`, plus
   kind-aware generic defaults (held_child/preview no longer
   read as apply failures).
2. **CSV row errors Persian, all codes** (`csvErrorFa` +
   `csvErrorsHtml`): `bad_header`, `bad_column_count`,
   `missing_sku`, `duplicate_sku`, `duplicate_sku_in_catalog`,
   `unknown_sku`, `invalid_regular_price`,
   `invalid_sale_price`, `price_too_large`,
   `sale_not_below_regular`, `invalid_stock_status`,
   `too_many_rows`, `file_too_large`,
   `file_too_large_or_missing` (+ honest default) render
   «ردیف N: <Persian + next step>» (file-level line 0 reads
   «فایل: …», never «ردیف ۰»); the merchant's own SKU is named
   in `<bdi>`; no raw English error code renders. Shown errors
   bounded to 100 with the remainder counted; a heading states
   error rows are not applied.
3. **Held reject/approve `audit_failed` wording**
   (`heldDecisionErrorFa`): core semantics are action-stands
   (reject/approve persisted, only the audit record failed) —
   wording now says «اقدام انجام شده است و دوباره ردش/قبولش
   نکنید», never not-done. Every other reject/approve code
   (`forbidden`, `batch_not_found`, `parent_not_applied`,
   `held_row_not_found`, `held_child_applying`,
   `held_child_exists`, `held_superseded`,
   `reject_save_failed`, `held_conflict`, `held_writer_error`,
   `held_row_invalid`, `held_approve_failed`, token/claim via
   the apply map) has its own Persian sentence + next step.
4. **Partial-conflict rollback UX**: coordinated with A's live
   core contract — completion with any conflicts seals
   `rollback_blocked`, conflict rows reset retryable, non-ok
   result with `error=rollback_conflicts` (partial) /
   `all_conflicts` (all), `complete=true`, restored preserved;
   audit-failed blocked seal is `audit_failed` with
   `remaining=0`. The renderer accepts all of those (plus
   complete-with-conflicts) and renders: kind-aware counts +
   partial/all sentence (never a bare count), bounded conflict
   product names (10 shown, remainder counted; titles from the
   result or one bounded `rowsByIds` lookup in `render()`,
   product-number fallback), «تلاش دوباره بازگردانی دسته»
   retry form (`jaam_price_rollback` + batch_id, continue-lock
   hook), and the fix-first hint — prices must return to the
   applied values and the fix must complete **before the first
   retry slice**, with manual correction as the named fallback.
   Incomplete rollback slices with conflicts warn: finish
   continue first, then fix, then retry. Apply-complete with
   conflicts also gets a next-step sentence.
5. **Silent surfaces (theme)**:
   - Held-queue exception (or missing `PricingHooks`) renders a
     visible Persian `role="alert"` error state («فهرست
     ردیف‌های نگه‌داشته خوانده نشد… ممکن است ردیف‌هایی منتظر
     تصمیم باشند») instead of a silently empty queue.
   - Migration dismiss checks persistence: `update_user_meta`
     result is proven by reading the stored key back
     (`persistMigrationDismissal`); failure is an honest 500
     `dismiss_failed` («پیام همچنان نشان داده می‌شود») and is
     never audited as dismissed (persist gate before audit).
   - Settings search index excludes capability-gated fields
     server-side for sellers: key/label/description of a field
     whose capability the viewer lacks (ctx caps and live
     `canEdit` both checked; either granting includes) never
     ship behind a client-side `hidden` flag; included entries
     carry `hidden: false`.
6. **JS apply-loop terminal errors** (`admin-apply.js`):
   `token_expired` (recovery + fresh preview) and
   `token_consumed` (already applied + fresh preview) name the
   real next step and keep the button disabled; other named
   server errors are terminal for the token («با این دکمه
   ادامه پیدا نمی‌کند؛ پیش‌نمایش تازه بگیرید», disabled). Only
   `audit_failed`, `claim_lost` (after bounded waits) and
   network failures honestly say press-again-to-continue with
   the button re-enabled.

## Graph/budget (gzip, level 9)

- Panel initial graph (panel+shared+tinymce-table): **16623**
  unchanged, headroom **309** under cap-1500 ratchet (16932);
  exact ratchet in `tests/js/phase2-fix-round5-e.test.mjs`
  unchanged and re-asserted in the r8 B JS test.
- Picker chunk: **2195** / 2250 unchanged (headroom 55).
- Apply chunk: 1450 → **1498** / 1500 (headroom 2; terminal
  guidance fitted by trimming strings/syntax, eta floor kept).
- Session total (initial + price/picker/tools/timings/apply):
  26497 → **26545** / 27282.
- Growth cap: Panel.php 1790 → 1819 (**+29**/50, B);
  PricingHooks +46 and MetaCapGuard +48 are A's parallel work;
  `check-growth-cap` green. `check:version` matches.

## Tests

- New `tests/php/Phase2FixRound8BTest.php` (**58 tests, 256
  assertions** standalone): every flat/nested handler error
  shape in Persian with no success sentence and no raw code,
  all 14 CSV codes + unknown + bounded/SKU naming, all held
  reject/approve codes + audit-stands wording, partial/all/
  audit-blocked rollback retry+names+order (exact A shapes),
  incomplete-rollback order warning, held-queue error state,
  search-index seller exclusion vs admin inclusion, migration
  dismiss persistence + honest unaudited failure.
- New `tests/js/phase2-fix-round8-b.test.mjs` (**11 tests**):
  token_expired/token_consumed guidance + disabled button,
  five more terminal codes, audit/claim/network press-again,
  exact graph numbers above.
- **Vitest full: 520/520 passed, 28/28 files.**
- **PHPUnit full: 598 tests, 6764 assertions, 1 failure** —
  not B: `Phase2FixRound7ETest::
  testPartialConflictItemStatusRoundTripsExactly` (r7 E
  expectation vs A's r8 partial-conflict seal; A/E to update).
  B's own file is green inside the full run; an initial
  4-failure global-pollution from the new B test was found and
  fixed (cap/user-id globals reset in setUp/tearDown).
- `php -l` clean on both edited PHP files.

## Notes for E/audit r9

- Live probes worth running: held-child duplicate → Persian
  flat error (not success); CSV with unknown SKU + bad header
  → Persian row errors; 30-row partial-conflict rollback →
  retry form + product names, fix-before-first-slice, retry
  restores conflict rows; held-queue store failure → visible
  alert; seller panel search index contains no gated
  key/label/description; migration dismiss with failing
  user-meta write → honest failure, banner stays.
- Apply chunk headroom is 2 bytes: the next apply-loop feature
  must trim or split (named, not hidden).
