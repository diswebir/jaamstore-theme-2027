# Audit round 2 — security/AppSec (phase 4, HEAD cb3fdde)

Score: **9.4/10** — phase-4 completion vote: **NO** (security), until
the one proven defect below is fixed (one line + targeted test).
Round 1 was 9.2 NO; all three round-1 defects are closed.

## Round-1 defects — verified closed
1. **JS backslash open-redirect**: `safeSearchUrl`
   (header-search.js) rejects `[\x00-\x20\x7f\\]` before the
   `/`-prefix/https checks; own probe: `/\evil.example`,
   `//evil.example`, `javascript:`, `https:evil` → `''`.
   Resolver `safeUrl` and ShellNav `safeLinkUrl` carry the same
   rejection; menu/panel/featured/group/child URLs all pass it.
2. **Degrade cap dead**: `MegaMenuCache::degradeSlot()` claims the
   exact `jaam_deg_*` slot keys it checks via CacheWpStore atomic
   add (INSERT IGNORE / CAS takeover), rate via atomic `incr()`,
   slot-before-rate; lock/slot/rate routed to the atomic store,
   DTO stays object-cache/transient. Builder source is now
   config-bounded (configured subtrees, magazine cap, `post__in`
   articles, referenced-URL live check), so the stampede payload
   shrank with the cap fixed.
3. **Draft/private page URL**: `PageUrl::isLivePage()` requires
   page+publish for Woo-assigned, page_for_posts, canonical and
   alias slugs; ShellNav fallback mirrors it. Memoised per request.

## New fix-round-1 surface — verified sound
- `PriceGuardHookManifest` trait is a pure move: multiset diff vs
  2f0e62f shows no line added except the trait declaration — no
  phase-3 price-guard hook lost in extraction.
- Panel megamenu warnings: `configWarnings()` titles rendered via
  `esc_html` in Panel; admin-only surface, no new endpoint/nonce.
- Menu target/class preservation: `_blank` only, classes
  allowlisted `[A-Za-z0-9_-]+` capped 4, templates add
  `rel="noopener noreferrer"`; badge/featured rendered escaped;
  raw-panel fallback capped by schema, icon allowlisted, unsafe
  URL dropped, valid-empty DTO never resurrects rejected groups.
- Logo srcset: every candidate re-checked by `safe_logo_url`,
  descriptor regex `^[0-9]+[wx]$`; footer srcset from WP API +
  `esc_attr`. Promo preset regex cannot traverse (`store|fallbacks`
  + single filename, `is_readable` gate).
- Own rerun: PHP Phase4Fix1+Integration **OK 12/174**; JS
  phase4-fix1+phase4-b **8/8**. Live 19/20 + axe SKIP accepted
  from fix-round-1/STATUS.md (axe not security-blocking).

## Proven defect (remaining)
1. **Unpublished page stays linked from cached megamenu DTO**
   (`MegaMenuCache.php` register()): `transition_post_status`
   bumps only for `product`/`post`; `post_updated` bumps only
   when the page is *still* publish. A referenced page moved
   publish→draft/private therefore keeps its permalink in the
   cached DTO (TTL 12h) for anonymous visitors — the round-1
   defect-3 slug/URL disclosure, surviving via cache invalidation
   gap (content itself stays WP-protected; PageUrl shell links
   are live-checked and unaffected). Fix: add `'page'` to the
   transition types (cheap; same line optionally covers product
   slug renames via post_updated) + targeted invalidation test.

## Accepted residuals
Admin-configured external https links (panel trust boundary);
absolute https search-result URLs trusted from own REST;
degrade slot release without token compare after 5s TTL expiry
(same accepted pattern as phase-3 CacheCatalog, builder now
bounded); bulk-import invalidation write volume (admin-triggered).
