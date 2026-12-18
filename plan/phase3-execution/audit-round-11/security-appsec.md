# Audit round 11 — security/AppSec (confirmatory, HEAD 2d61780)

Score: **9.6/10** — phase-3 completion vote: **YES** (security).

## Fix10 verified
- Manifest (`StoreApiPriceGuard.php:247-250`): `rest_post_dispatch`
  scrub at priority 9 + PHP_INT_MAX, same callback, no scrub-logic
  change (commit diff: +11 lines manifest/comment only in src).
- Core WP (pinned test tree): only data-transforming
  `rest_post_dispatch` filter is `rest_filter_response_fields`@10
  (skips error responses, only removes keys); Woo adds only auth
  headers@50. Pre-pass sees full id-bearing node; subset of scrubbed
  data stays safe for every `_fields` spelling/nesting, route case,
  batch sub-request (filter fires per sub-route), catalog + ability
  routes (same callback). Final pass catches id-bearing re-adds.
- Own rerun: Fix8+9+10 unit **OK 15/57**. Live evidence accepted
  from fix-round-10 STATUS: targeted 7/7, probe 104/104, restore OK.

## Fresh bypass attempts (own probe, manifest-driven pipeline)
All neutralised, no marker leak: draft root `_fields=prices`
(404 `rest_no_route`, fields-skip-on-error, 2nd pass stable);
hidden-in-list `_fields=prices` (removed, pagination headers
stripped); inquiry `_fields=extensions` (synonym wholesale null,
note stripped); `_fields=variations`; checkout `_fields=totals`
(totals null); ability `_fields=price` (inquiry blanked, normal
stands); uppercase route; collection-data `price_range` null;
error-node cart `_fields=data` (item dropped, totals null).
Normal exact Store shape `_fields=prices`: price stands.
Observation (safe direction, non-blocking): an unrealistic
id-less `prices` node lacking regular/sale keys is fail-closed
nulled by the final pass even for a normal product — over-scrub,
never a leak; real Store/cart prices always carry those keys
(live normal-stands confirms).

## Remaining (accepted, unchanged)
Multisite live SKIP; CI e2e SKIP (T47); plugin filter after
PHP_INT_MAX (incl. hypothetical id-less re-add between passes —
same accepted class); removed-item title in cart message;
editor exemption (revisit with page-cache). No proven defect
found; none blocks phase-3 completion on security grounds.
