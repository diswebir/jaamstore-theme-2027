# Fix round 7 — B (theme/UX micro-fix)

Scope: audit-round-7 synthesis B line + ux-ui §2/§اصلاح دقیق +
merchant §5. No commit/push. HEAD `aea1316`, tree uncommitted.

## Fixes

1. **Price-result kind-aware labels** (`PriceEditor.php`):
   rollback summary reads «بازگردانده‌شده: N، تعارض: M» (no
   «اعمال‌شده», no held count); apply keeps
   «اعمال‌شده/نگه‌داشته‌شده/تعارض». An error with zero row
   outcomes renders only the Persian error sentence, never an
   all-zero summary; with outcomes, counts + error sentence.
2. **Persian error map, all apply/rollback codes**
   (`PriceEditor::resultErrorFa`): `all_conflicts`,
   `rollback_window_expired`, `actor_mismatch` (kind-aware),
   `batch_not_applied`, `claim_lost` (kind-aware),
   `token_expired` (recovery + fresh-preview path),
   `audit_failed` (kind-aware), plus `batch_not_found`,
   `token_consumed`, `token_invalid`, `too_many_rows`,
   `parent_not_applied`, `held_child_exists`, `forbidden`,
   and an honest generic default. Raw codes never render.
   - Apply `claim_lost`/`audit_failed` keep the continue form
     (same token) with an honest hint — double-click/audit
     failure is no longer a dead end.
   - Rollback `all_conflicts` gets «تلاش دوباره بازگردانی
     دسته» retry form; `audit_failed` hint names the error.
   - Held-child/rollback forms render only for a sealed,
     error-free apply (expired/failed apply no longer offers
     rolling back an unsealed batch).
3. **Continue forms double-submit lock/busy**: apply/rollback
   continue + all-conflicts retry forms carry
   `data-jaam-continue-submit`; panel handler lets the first
   native submit through, disables + `aria-busy` the button,
   and swallows every later submit (click/Enter).
4. **Picker** (`admin-picker.js`, `FieldRenderer.php`):
   clearing the search box (or typing one char then deleting)
   restores the «انتخاب فعلی: …» note; the note is populated
   **before** the live region enters the DOM, so page load
   announces nothing; readonly picker fields render a plain
   (non-live) «انتخاب فعلی: <title|شناسه N>» hint server-side
   and still get no editable picker.
5. **Focus-steal guards**: `setBusy(false)` refocuses only
   when focus was lost to body (not merely outside the panel
   root); migration-banner success/failure reclaim focus only
   from body/the button itself; apply-loop failure
   (`admin-apply.js`) and the panel apply-failure path use the
   same guard — a user who moved to the WP menu while waiting
   is never pulled back.
6. **Focal**: empty axis is no longer read as 0 — marker does
   not jump on (re)show in panel **and** metabox mirror;
   `toFaDigits` maps a decimal point between digits to «٫»
   (announce «۳۳٫۵», never «۳۳.۵»).
7. **Batch code bdi**: visible held-queue button label wraps
   the Latin code in `<bdi dir="ltr">…</bdi>`; aria-label and
   confirm message keep the plain readable code.
8. **Notification email Persian** (`OrderNotificationMailer`):
   `{amount}` renders Persian digits with «٬» separator and
   U+2212 minus; `{tracking_last4}` digits are Persian; the
   full tracking code still never enters the email.
9. **Progress**: percent caps at ۹۹٪ before seal (999/1000 no
   longer reads ۱۰۰٪); `claim_lost` waits no longer consume
   the 60-slice cap (`slice -= 1`, waits still bounded at 5
   consecutive).
10. **Bulk 10–20% alternative path** (`VariationBulkGuard`
    refusal): «برای تغییر ۱۰ تا ۲۰٪ از ویرایشگر قیمت پنل یا
    فرم تکی هر وارییشن با تأیید دوم و دلیل استفاده کنید؛
    برای تغییر بیش از ۲۰٪ با مدیر فروشگاه هماهنگ کنید»
    (merchant §5 sentence; zero-change wording kept).

## Graph/budget (gzip, level 9)

- Panel initial graph (panel+shared+tinymce-table):
  16459 → **16623**, headroom under cap-1500 ratchet
  (16932): 473 → **309**. Exact ratchet updated in
  `tests/js/phase2-fix-round5-e.test.mjs`. README §7 numbers
  (16459) are C/E's to refresh to 16623.
- Picker chunk: 2234 → **2195** / 2250 (headroom 16 → 55;
  trimmed header/comments, no merchant text cut).
- Apply chunk: 1470 → **1450** / 1500.
- Session total (initial + price/picker/tools/timings/apply):
  **26497** / 27282.
- Metabox graph unchanged budget-wise (6543 + shared 2501).

## Tests

- New `tests/js/phase2-fix-round7-b.test.mjs` (10 tests):
  continue lock/busy, picker note restore + silent-load
  ordering, banner/apply focus-steal, focal empty axis +
  decimal, pct99, claim_lost slice cap (119 calls / 60
  progress slices).
- New `tests/php/Phase2FixRound7BTest.php` (20 tests):
  kind-aware summaries, every apply/rollback error code in
  Persian with continue-form presence/absence, all-conflicts
  retry, bdi batch code, readonly naming, email Persian
  amount/tracking, bulk alternative sentence.
- Updated stale assertions: mailer tracking digits
  (`Phase2PricingTest` 5678 → ۵۶۷۸), graph ratchet exact
  size (above).
- **PHPUnit full: OK (510 tests, 6158 assertions).**
- **Vitest full: 508/509 passed, 26/27 files.** The one
  failure is **not B**: `fix-round4-b` PHP coverage
  denominator expects 87 files, tree now has 88 because
  concurrent A work added
  `wp-content/plugins/jaamstore-core/src/Roles/WooRequestParse.php`
  mid-run. Denominator recount (80/87 → 81/88 + phpunit.xml
  mirror) belongs to C/E integration.
- `npm run check:css-bundles`: 18 files, no drift.
  `npm run check:version`: matches. `check:growth-cap`: all
  deltas +0 (Panel.php untouched by B).

## Notes for E/audit r8

- Live probes worth re-running: no-JS apply double-click →
  `claim_lost` Persian + continue form; rollback
  `all_conflicts` retry form; continue-form double submit in
  served JS; readonly picker name in real panel; variation
  bulk +15% refusal sentence in Woo UI.
- If A makes `all_conflicts` terminal, the retry form here
  still renders per ux-ui fix list; E should reconcile the
  two (retry against a terminal batch would answer
  `batch_not_applied`, now also Persian).
