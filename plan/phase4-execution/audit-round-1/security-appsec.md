# Audit round 1 — security/AppSec (phase 4, HEAD 2bf463c)

Score: **9.2/10** — phase-4 completion vote: **NO** (security), until
defects 1–2 below are fixed (both cheap, targeted-testable).

## Verified sound
- No new endpoint/ajax/nonce surface; header search consumes phase-3
  REST only, `credentials:same-origin`, query `encodeURIComponent`,
  capped 2–64 chars, abort+sequence stale guard.
- XSS: all shell templates `esc_html/esc_attr/esc_url` (incl. panel
  labels, menu items, socials `target=_blank rel=noopener noreferrer`,
  tel: digit-whitelisted); `$_GET['s']` sanitised + `esc_attr` echo.
  JS renders server data via `textContent` only (no innerHTML);
  inquiry price never reaches DOM (`priceLabel`).
- Megamenu DTO: articles publish-only, counts visible+catalog only
  (hidden/draft never counted), `safeUrl` drops non-http(s), external
  http, and (when live_urls known) deleted/draft targets; no user
  data in cached DTO (cart/compare badges outside cache).
- Own rerun: PHP Phase4 **OK 26/181**; JS phase4 **24/24**.
  Live 20/20 accepted from E-integration.md.

## Proven defects
1. **JS open-redirect via backslash** (`header-search.js:46-51`):
   `safeUrl('/\\evil.example/x')` passes (starts `/`, not `//`);
   browser resolves it cross-host (own probe:
   `new URL('/\\evil.example/x', shop)` → `https://evil.example/x`),
   then `navigate()` on click. Needs poisoned REST/product URL, so
   defence-in-depth — but Icons.php S-4 already rejects backslash;
   JS must match. Fix: reject `[\x00-\x20\x7f\\]` in safeUrl + test.
2. **Degrade concurrent cap is dead** (`MegaMenuCache.php:114,122`):
   `degradeSlot()` counts `_degrade_slot_{i}` keys but writes
   `_degrade_{pid}` — slots never fill, 4-concurrent cap never trips.
   Plus transient `add()` is get-then-set (non-atomic, :165-168) and
   per-minute counter is get/set race. Unauthenticated cold-cache /
   post-invalidation stampede: unbounded concurrent DTO builds
   (terms + count aggregate + 50 posts + 200 pages each). Known B
   gap, still open. Fix: write the slot keys checked (atomic add),
   or reuse CacheCatalog atomic lock; add concurrency test.
3. **Draft/private page URL in shell** (`PageUrl.php:65-74`,
   `ShellNav.php:273-281`): `get_page_by_path()` has no post_status
   filter (WP core orders publish first, returns any status); doc
   promises "live page" but a draft/private canonical/alias page's
   permalink is linked to anonymous visitors. Page content stays
   WP-protected; slug/URL disclosure only. Fix: require
   `post_status==='publish'` (and page_for_posts likewise).

## Accepted residuals
Admin-configured external https links in megamenu/footer (panel
trust boundary); configured-megamenu live proof + axe matrix still
gate items per E-integration.md (not security-blocking per se).
