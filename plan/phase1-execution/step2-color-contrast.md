# Step-2 color contrast evidence (01/02 §4.1/§4.2, JS-P1-T17)

Recomputed from tokens.css values (WCAG relative luminance). Core pairs
are asserted in tests/css/step2-css.test.mjs. Generated --c-<hex> tokens
below are only those used as text `color:`; ratio vs white is the worst
light background — a value <4.5 means that usage sits on a dark/colored
background in the reference (or is large/icon text) and needs its pair
checked in the phase visual/a11y gate; it is NOT silently approved.

| token | value | vs white | vs ink | used in |
|---|---|---:|---:|---|
| `--alert` | `#b52a3d` | 6.24:1 | 2.81:1 | admin-panel.css, compare.css, navigation.css, orders.css, shop.css |
| `--c-0c0e10` | `#0c0e10` | 19.34:1 | 1.10:1 | navigation.css |
| `--c-101115` | `#101115` | 18.87:1 | 1.07:1 | storefront.css |
| `--c-111` | `#111` | 18.88:1 | 1.08:1 | globals.css |
| `--c-121317` | `#121317` | 18.56:1 | 1.06:1 | navigation.css |
| `--c-121318` | `#121318` | 18.55:1 | 1.06:1 | navigation.css |
| `--c-141519` | `#141519` | 18.24:1 | 1.04:1 | content.css |
| `--c-15161b` | `#15161b` | 18.06:1 | 1.03:1 | navigation.css |
| `--c-16181d` | `#16181d` | 17.76:1 | 1.01:1 | navigation.css |
| `--c-181911` | `#181911` | 17.71:1 | 1.01:1 | globals.css |
| `--c-18191f` | `#18191f` | 17.53:1 | 1.00:1 | content.css, navigation.css |
| `--c-181a21` | `#181a21` | 17.38:1 | 1.01:1 | orders.css |
| `--c-191a1d` | `#191a1d` | 17.40:1 | 1.01:1 | navigation.css |
| `--c-1a1b20` | `#1a1b20` | 17.19:1 | 1.02:1 | navigation.css |
| `--c-1f2024` | `#1f2024` | 16.27:1 | 1.08:1 | globals.css |
| `--c-202139` | `#202139` | 15.69:1 | 1.12:1 | storefront.css |
| `--c-22232b` | `#22232b` | 15.63:1 | 1.12:1 | navigation.css |
| `--c-22242a` | `#22242a` | 15.51:1 | 1.13:1 | storefront.css |
| `--c-26272d` | `#26272d` | 14.89:1 | 1.18:1 | shop.css |
| `--c-28261d` | `#28261d` | 15.16:1 | 1.16:1 | globals.css |
| `--c-2c2b3f` | `#2c2b3f` | 13.78:1 | 1.27:1 | storefront.css |
| `--c-2d3139` | `#2d3139` | 13.04:1 | 1.35:1 | navigation.css |
| `--c-323136` | `#323136` | 12.90:1 | 1.36:1 | storefront.css |
| `--c-332f18` | `#332f18` | 13.46:1 | 1.31:1 | globals.css |
| `--c-333640` | `#333640` | 12.05:1 | 1.46:1 | orders.css |
| `--c-343641` | `#343641` | 12.00:1 | 1.46:1 | compare.css |
| `--c-373941` | `#373941` | 11.51:1 | 1.53:1 | navigation.css |
| `--c-38584b` | `#38584b` | 7.88:1 | 2.23:1 | orders.css |
| `--c-393d46` | `#393d46` | 10.88:1 | 1.61:1 | navigation.css |
| `--c-3e340b` | `#3e340b` | 12.35:1 | 1.42:1 | storefront.css |
| `--c-44412f` | `#44412f` | 10.28:1 | 1.71:1 | content.css |
| `--c-464955` | `#464955` | 8.96:1 | 1.96:1 | globals.css |
| `--c-474a55` | `#474a55` | 8.83:1 | 1.99:1 | content.css |
| `--c-474b56` | `#474b56` | 8.72:1 | 2.01:1 | compare.css, navigation.css |
| `--c-484c55` | `#484c55` | 8.60:1 | 2.04:1 | content.css |
| `--c-494c56` | `#494c56` | 8.57:1 | 2.05:1 | shop.css |
| `--c-494d57` | `#494d57` | 8.46:1 | 2.08:1 | shop.css |
| `--c-505566` | `#505566` | 7.41:1 | 2.37:1 | compare.css |
| `--c-51545f` | `#51545f` | 7.55:1 | 2.33:1 | shop.css |
| `--c-524520` | `#524520` | 9.41:1 | 1.87:1 | shop.css |
| `--c-525563` | `#525563` | 7.40:1 | 2.37:1 | orders.css |
| `--c-535763` | `#535763` | 7.21:1 | 2.43:1 | compare.css |
| `--c-545864` | `#545864` | 7.10:1 | 2.47:1 | shop.css |
| `--c-555965` | `#555965` | 6.99:1 | 2.51:1 | shop.css |
| `--c-555b68` | `#555b68` | 6.81:1 | 2.58:1 | compare.css |
| `--c-564400` | `#564400` | 9.45:1 | 1.86:1 | storefront.css |
| `--c-585c67` | `#585c67` | 6.68:1 | 2.63:1 | navigation.css |
| `--c-595333` | `#595333` | 7.75:1 | 2.27:1 | orders.css |
| `--c-595e69` | `#595e69` | 6.50:1 | 2.70:1 | navigation.css |
| `--c-5b606b` | `#5b606b` | 6.31:1 | 2.79:1 | navigation.css |
| `--c-5f6370` | `#5f6370` | 5.99:1 | 2.93:1 | globals.css |
| `--c-605221` | `#605221` | 7.70:1 | 2.28:1 | shop.css |
| `--c-606570` | `#606570` | 5.85:1 | 3.00:1 | navigation.css, storefront.css |
| `--c-615120` | `#615120` | 7.76:1 | 2.26:1 | globals.css |
| `--c-616572` | `#616572` | 5.81:1 | 3.02:1 | shop.css |
| `--c-626670` | `#626670` | 5.75:1 | 3.06:1 | navigation.css |
| `--c-626770` | `#626770` | 5.69:1 | 3.09:1 | navigation.css |
| `--c-636873` | `#636873` | 5.59:1 | 3.14:1 | navigation.css |
| `--c-646772` | `#646772` | 5.64:1 | 3.12:1 | navigation.css |
| `--c-686b75` | `#686b75` | 5.32:1 | 3.30:1 | shop.css |
| `--c-696d78` | `#696d78` | 5.17:1 | 3.40:1 | globals.css |
| `--c-6a6d76` | `#6a6d76` | 5.17:1 | 3.40:1 | navigation.css |
| `--c-6c707b` | `#6c707b` | 4.95:1 | 3.55:1 | shop.css |
| `--c-6f7582` | `#6f7582` | 4.62:1 | 3.80:1 | content.css |
| `--c-705410` | `#705410` | 7.08:1 | 2.48:1 | content.css |
| `--c-737882` | `#737882` | 4.43:1 | 3.96:1 | navigation.css, storefront.css |
| `--c-745c05` | `#745c05` | 6.41:1 | 2.74:1 | storefront.css |
| `--c-747985` | `#747985` | 4.36:1 | 4.03:1 | navigation.css |
| `--c-775f00` | `#775f00` | 6.14:1 | 2.86:1 | compare.css |
| `--c-797e88` | `#797e88` | 4.08:1 | 4.31:1 | navigation.css |
| `--c-80848d` | `#80848d` | 3.75:1 | 4.69:1 | navigation.css |
| `--c-808690` | `#808690` | 3.66:1 | 4.79:1 | globals.css |
| `--c-816300` | `#816300` | 5.65:1 | 3.11:1 | content.css |
| `--c-828691` | `#828691` | 3.64:1 | 4.82:1 | orders.css |
| `--c-8a8f9a` | `#8a8f9a` | 3.24:1 | 5.42:1 | navigation.css |
| `--c-8c6e00` | `#8c6e00` | 4.83:1 | 3.63:1 | navigation.css |
| `--c-8e6f00` | `#8e6f00` | 4.75:1 | 3.70:1 | shop.css |
| `--c-906a00` | `#906a00` | 4.94:1 | 3.55:1 | navigation.css |
| `--c-906c00` | `#906c00` | 4.85:1 | 3.62:1 | navigation.css |
| `--c-916e00` | `#916e00` | 4.74:1 | 3.71:1 | storefront.css |
| `--c-936e00` | `#936e00` | 4.70:1 | 3.74:1 | orders.css |
| `--c-969aa3` | `#969aa3` | 2.82:1 | 6.23:1 | globals.css |
| `--c-976d00` | `#976d00` | 4.66:1 | 3.77:1 | navigation.css |
| `--c-97730a` | `#97730a` | 4.40:1 | 3.99:1 | compare.css |
| `--c-e04458` | `#e04458` | 4.09:1 | 4.30:1 | storefront.css |
| `--c-e5ad00` | `#e5ad00` | 2.04:1 | 8.62:1 | storefront.css |
| `--c-ffcc00` | `#ffcc00` | 1.51:1 | 11.62:1 | storefront.css |
| `--c-ffd000` | `#ffd000` | 1.47:1 | 11.94:1 | navigation.css |
| `--gold-text` | `#8a6400` | 5.38:1 | 3.26:1 | editor-style.css |
| `--green` | `#157657` | 5.58:1 | 3.15:1 | admin-panel.css, compare.css, globals.css, orders.css, shop.css |
| `--ink` | `#18191d` | 17.56:1 | 1.00:1 | admin-panel.css, compare.css, content.css, editor-style.css, globals.css, navigation.css, orders.css, shop.css, storefront.css |
| `--secondary` | `#62666f` | 5.75:1 | 3.05:1 | admin-panel.css, compare.css, content.css, globals.css, navigation.css, orders.css, reset.css, shop.css, storefront.css |
| `--selection-ink` | `#151612` | 18.18:1 | 1.03:1 | editor-style.css, globals.css |
| `--text` | `#303239` | 12.80:1 | 1.37:1 | admin-panel.css, content.css, editor-style.css, globals.css, orders.css, shop.css |
| `--white` | `#fff` | 1.00:1 | 17.56:1 | globals.css, navigation.css |
| `--yellow` | `#ffda20` | 1.37:1 | 12.80:1 | compare.css, globals.css, navigation.css |

Text tokens: 96. Below 4.5:1 on BOTH white and ink (pair must be verified per component): `--c-737882`, `--c-747985`, `--c-797e88`, `--c-97730a`, `--c-e04458`.

All 256 generated tokens (incl. border/shadow/background-only) are in
tokens.css; non-text tokens need no text contrast row but may not be
used as text color without adding a row here (test enforces the list).
