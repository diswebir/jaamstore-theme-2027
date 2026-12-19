# Audit round 3 — security/AppSec (phase 4, HEAD b76e5fc)

Score: **9.6/10** — phase-4 completion vote: **YES** (security).
Round 2 was 9.4 NO; its one proven defect is closed, no new proven
defect in the fix-round-2 surface.

## Round-2 defect — verified closed
- **Unpublished page in cached DTO**: `MegaMenuCache::register()`
  `transition_post_status` now covers `['product','post','page']`
  on publish-boundary crossings. Own rerun: Phase4Fix2Test
  **OK 7/56** (incl. page-transition bump); live probe in repo
  20/20 incl. `page-transition-invalidates-dto` before=true
  after=false (fix-round-2/live-probe-output.txt, accepted).

## Fix-round-2 surface — verified sound
- `referencedLiveUrls`/`refLiveUrl`: control/backslash rejected,
  non-http(s) scheme rejected, foreign host returns null (safeUrl
  https rule decides), term archives only via public taxonomies
  and return the canonical `get_term_link` (wrong-parent path
  never enters the known set), account endpoints judged against
  the real published Woo account page + configured slugs,
  post/page/product requires publish. Config-size bounded by
  panel schema; builder still behind degrade cap.
- `safeUrl` path-liveness: own probe — `//evil.example`,
  `/\evil.example`, `/compare/%2e%2e/wp-admin/` → null; query
  re-encoded via http_build_query RFC3986; fragment rendered
  through esc_url in templates, no innerHTML in megamenu/
  navigation JS.
- Cache invalidate never-skip: loser writes unique
  microtime+random generation (>current, fits int64); any
  overwrite only orphans a key/forces rebuild, no stale DTO
  resurrection path found. YEAR_IN_SECONDS guard harmless.
- Magazine picker: PanelSearch type allowlist
  `[category, magazine]` behind existing nonce+canView;
  ProductSearch taxonomy allowlist (category vs product_cat,
  never arbitrary); FieldRenderer reads matching taxonomy.
- Menu hierarchy: menuTree cycle/orphan-safe (seen+reached),
  flattenLinks depth is int-cast at render; target `_blank`
  always paired with rel=noopener noreferrer, class esc_attr,
  label esc_html in footer/drawer/desktop templates.
- Lazy header-search: static same-origin dynamic import,
  replay is a plain input event; Enqueue preload removal only.

## Accepted residuals (unchanged)
Admin-configured external https links incl. userinfo-shaped and
query/fragment variants of live paths (panel trust boundary,
esc_url at render); account-endpoint manual links incl.
customer-logout are admin-configured only; degrade slot release
without token compare (bounded builder); bulk-import
invalidation write volume (admin-triggered).
