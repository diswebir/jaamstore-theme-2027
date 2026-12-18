# Phase-3 entry audit — SECURITY + WP/Woo (strict)

Tree: `~/workspace/jaamstore-muse-edite`, HEAD `33dc6d6`, GW8-B +
GW21-A + E uncommitted. Inputs: `GW8-B.md`, `GW21-A.md`,
`E-integration.md`. No code edits, no commit/push, no live run by
this auditor (E's live evidence read, not repeated); probes are
unit-level against the tree plus pinned WP 7.2 / Woo 11.3.2 source
parity in `~/workspace/wordpress-test/`.

## Verdict

**Score 9.6/10. Seller verdict: YES** — the entry tree is safe to
put in front of the seller on the audited surfaces. No
seller-exploitable defect found. This is not a phase-3 start
authorization: G2 disposition + commit + 2 working days still gate
phase-3 code, exactly as E records.

Deductions: GW11 residual (detail still JS-only, 600s expiry —
honestly left open, −0.2); hook-callback identity change for
external `remove_action` (disclosed, fail-safe direction, −0.1);
onboarding `href` uses `esc_attr` not `esc_url` (pre-existing,
trusted-filter input only, −0.1).

## 1. Singular force-delete widening — no bypass found

The whole behaviour change is one character:
`#/(products|coupons)/(\d+)(?:/variations/(\d+))?$#i` →
`products?` (`RestDispatchGuard.php:205`). Family derivation
`rtrim(strtolower($m[1]), 's')` is singular-safe
(`product`→`product_force_delete_forbidden`).

Auditor probe (47 cases, `/tmp/jaam-entry-probe.php`, seller caps,
audit writer captured) — invariant held in every row: **every
route shape WP would dispatch to a product/variation delete
handler with a truthy force is refused with one audit row; every
guard pass with truthy force is a shape WP has no handler for.**

- Case/method: `/WP/V2/PRODUCT/11`, mixed case, lowercase
  `delete` — refused (pattern `i` flag; WP route match is also
  `@i`, and `WP_REST_Request::set_method` uppercases; `_method` /
  `X-HTTP-Method-Override` are applied in `serve_request` before
  dispatch, so the guard sees the effective method).
- Force values: `true/'true'/'TRUE'/'1'/'yes'/'on'/'00'/[1]`
  refused; absent/`false`/`'false'`/`'FALSE'`/`'0'`/`''`/`[]`
  pass as trash. `forceFlag` is exact `rest_sanitize_boolean`
  parity (verified against pinned WP source), so no value WP
  would sanitize to true slips past, and no trash spelling is
  over-refused. `get_param` reads JSON>POST>GET, same source the
  handler reads after sanitize.
- Encoding/shape: trailing slash, `%70roduct`, `product%2F11`,
  `;foo`, `%31%31` id, trailing space — guard passes but WP's
  anchored route regex (`@^/wp/v2/product/(?P<id>[\d]+)$@i` in
  `find_handler_for_request`) also does not match: 404, no
  handler, no delete. The route the guard sees is the route WP
  matches (`rest_api_loaded` untrailingslashes once, then both
  see the identical string; no decode step exists between
  `rest_pre_dispatch` and handler matching). Double-slash /
  dot-segment / no-leading-slash shapes are over-refused
  (suffix anchor) — safe direction.
- Batch: `products/batch`, `wc-analytics/products/batch`,
  `products/{id}/variations/batch`, uppercase batch — refused
  (`product_batch_delete_forbidden`); `delete:[0]`/`[]` pass as
  Woo no-ops. Generic `/batch/v1` outer request passes the guard
  (correctly — it is not itself a delete), but WP re-applies
  `rest_pre_dispatch` to each subrequest clone
  (`serve_batch_request_v1`), and the CPT posts controller sets
  `allow_batch v1`, so a subrequest
  `DELETE /wp/v2/product/11?force=true` lands in the widened
  pattern and is refused. Singular `product/batch` passes and
  has no handler (Woo registers batch plural-only).
- Analytics/namespaces: `wc-analytics/products/{id}` (+variations,
  any case), `wc/v2`, arbitrary `/anything/product/{id}` —
  refused; suffix-anchoring tradeoff as disclosed. `wc/v1`
  still refused earlier by the v1 rule; abilities product-delete
  still refused by the fail-closed abilities rule.
- Variation: `products/{id}/variations/{vid}` and
  `wc-analytics/…/variations/{vid}` refused; even the
  non-existent `product/{id}/variations/{vid}` is refused.
  `/wp/v2/product_variation/{id}` passes the guard but Woo
  registers `product_variation` (and `shop_coupon`) without
  `show_in_rest`, so no such route exists; singular
  `coupon/{id}` likewise has no route. Defence in depth behind
  all of it: `MetaCapGuard::preDeletePost` blocks a seller
  permanent delete of **any** post type and audits it, so even a
  hypothetical future route spelling cannot permanently delete —
  it would only lose the clean 403.
- Admin passes at guard entry, unaudited; anonymous force-delete
  is refused (handler caps would refuse anyway); trash/restore
  preserved. Matches E live probes 6–7.

## 2. Panel search / onboarding — caps and nonce unchanged

Independent line-multiset diff vs `HEAD:Panel.php`: PanelSearch's
only non-verbatim lines are the class header and the four
disclosed `Panel::` qualifications (`NONCE_ACTION`, `jsonError`
×2, `canView(currentCaps())`); PanelOnboarding's only
non-verbatim lines are the header and `onboardingHtml`
private→public. Panel.php's 56 added lines are exactly: two
`require_once`s, `currentCaps`/`jsonError` private→public
`@internal`, seam delegations, and the GW11 block. No cap list,
nonce action, or check order changed.

Auditor probe (`/tmp/jaam-entry-probe2.php`): search with bad
nonce → 403 `nonce_expired` (nonce checked first,
`check_ajax_referer('jaam_panel','_wpnonce',false)`); valid nonce
+ `read`/`edit_posts` → 403 `forbidden`; seller/admin → 200.
Registered callback identity unchanged
(`wp_ajax_jaam_panel_search_items` → `[Panel::class,
'ajaxSearchItems']`, no `nopriv`). Orders-only cap
(`jaam_manage_orders`) can search — pre-existing `canView`
semantics, results are published titles/categories only
(`ProductSearch` `post_status=publish`, LIMIT 20, 60s shared
transient: no draft/private leak through the shared cache).
`VIEW_CAPABILITIES` mirror test is real and exact-order
(mutation proof in GW8-B stands; suite green here).

Onboarding: no hooks, filter names
(`jaam_panel_onboarding_items/context`) unchanged, seller input
reaches only boolean context flags — labels/help/links are
static or `admin_url()`. Probe with hostile label/help/link:
script/img/onerror payloads escaped, href breakout escaped.
Residual (pre-existing, not GW8): link `href` is `esc_attr`, so
a `javascript:` URL supplied by the trusted-code filter would
survive; no seller-reachable path supplies it. `esc_url` would
be cheap hardening in a later round.

Visibility widenings (`Panel::currentCaps/jsonError`,
`PanelOnboarding::onboardingHtml`, core seam helpers incl.
`ParentPriceSync::apply`) expose PHP statics to other PHP code
only; none is registered on an AJAX/REST/hook surface a seller
can invoke. Not a seller surface.

## 3. GW11 notice — no leak, no XSS, cap-correct

- Per-user: transient key `jaam_price_result_<current_user_id>`;
  probe: owner peek true, other user false, uid 0 false. Peek
  does not consume (transient still present; shop-tab render
  stays read-once). `draft_saved` never counts.
- Cap gate: flag computed only on full page **and**
  `canViewTab('shop', caps)` (dashboard or bulk-prices; probe:
  orders-only false, storefront/prices true), inside
  `renderPage`'s existing `canView` 403 gate. An orders-only
  viewer never sees it; a storefront-only viewer could see
  existence-only of their own result — no detail, own user.
- XSS/leak: notice is a fully static Persian string + `#jaam-tab-shop`
  hash link, zero interpolation; probe planted
  `<script>alert(1)</script>` in the transient — absent from
  output. Notice renders before `role="tablist"`, outside lazy
  tabs; lazy-tab AJAX (`fullPage=false`) never sets it.
- Residual as E states: detail still needs JS, 600s expiry;
  GW11 0.10 correctly stays open pending owner acceptance.

## 4. Hook identity

- `rest_pre_dispatch` → `[RestDispatchGuard::class,'guard']`
  10/3 unchanged. Panel AJAX/menu/enqueue identities unchanged.
- Six grouped-child hooks moved `RestDispatchGuard` →
  `GroupedChildSync` at identical tags/priorities/arg counts
  (verbatim registration bodies; GW21 suite + fix-round
  18A/19A/20A wiring assertions green). Shutdown-11 closure
  unchanged in shape, still deduped by the pending map; WP
  dedupes repeat registration of the same class-method callback
  as before.
- No in-tree `remove_action/remove_filter/has_action` names the
  old identity (grepped). External code removing the old
  identity would silently stop matching — disclosed in GW21-A;
  direction is fail-safe (resync stays on). Facades keep the
  pre-split public API and shared queue state (probe-verified
  by GW21 suite), so direct callers are unaffected.

## 5. Tests run by this auditor

- `Phase3EntryGw21Test|Phase3EntryGw8Test`: OK 8 tests / 166
  assertions.
- `Phase2PanelTest|Phase2SearchTest` + entry: OK 39 / 473.
- Fix-round 18A/19A/20A + panel/search + entry: OK 62 / 1522.
- Auditor probes: 47-case force-delete matrix (invariant above),
  panel nonce/cap matrix, GW11 cross-user/XSS, onboarding XSS.
- Full-suite/live numbers are E's (732 PHPUnit, 527 Vitest,
  45/45 live) — read and consistent with the tree, not re-run
  here per no-live scope.

## To reach maximum

1. Owner disposition of GW11 residual (accept notice-only no-JS,
   or fund full no-JS result rendering) — the only open item
   this audit leaves on the entry itself.
2. `esc_url` on the onboarding link href (one line, next round).
3. If a future Woo/WP exposes `product_variation`/`shop_coupon`
   in `wp/v2`, widen the pattern then; today there is no route
   and the `pre_delete_post` backstop covers the delete itself.
