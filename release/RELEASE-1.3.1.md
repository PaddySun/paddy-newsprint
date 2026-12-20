# Paddy Newsprint v1.3.1 — Hotfix: Floating Quick-Access Rail No Longer Pushed Aside by the Expanded Table of Contents

Paddysun Newsprint 1.3.1

A single-fix maintenance release. On 1.3.0, expanding the floating table of contents on an article page made the floating quick-access rail (bottom right) jump to the left edge of the table of contents, over the article body. Reported on the production site on the day 1.3.0 shipped; fixed in PR #14.

## Fix

- **Rail collision check** (`assets/js/engagement.js`, `positionRail()`): the horizontal half of the "obstacle intrudes" test only compared the rail's right edge with the obstacle's left edge — always true for a rail pinned to the viewport's right edge, so only the vertical-overlap half was effective. A collapsed table of contents (49px tall) did not overlap the rail; the expanded one (up to 540px) did, and the rail was pushed left by 25vw although the two never overlapped horizontally (at 1440px: rail at x 1376–1422, table of contents at x 1080–1318). The check now requires a real intersection on both axes. Push direction, the 25vw cap and the recalculation triggers are unchanged — a genuine overlap still moves the rail aside.

## Candidate package

- **File:** `paddy-newsprint-1.3.1.zip`
- **SHA-256:** `20e2373b99559cd8572951e172917a547eebf36dbd34ae040b87d7c677e88ec9`
- **Size:** 4,093,663 bytes
- **Theme files:** 249 (same set as 1.3.0; content changed in `assets/js/engagement.js`, `style.css`, `readme.txt`, `functions.php`, `assets/resource-licenses.json`)

## Verification summary

- Reproduced on a byte-level mirror of the reported production page (26-entry table of contents): before the fix the rail moved 342 / 462 / 366px at 1440×900 / 1920×950 / 1536×730; after the fix it does not move at those sizes or at 1440×1000. Widening the rail so that it genuinely intersects the table of contents still pushes it aside.
- Isolated test site (20-entry table of contents, rail ad present): no movement at 1440×900, 1440×760, 1920×800; site regression 72/72, in-page-anchor regression 16/16, zero layout reads per scroll frame.
- CI on the fix PR (#14) and on main: PHP 8.2 / 8.3 quality jobs (php -l, phpcs, phpstan, unit tests) and WordPress 7.1 / 7.2 integration tests on MariaDB and MySQL — all green.
- Release scan 0 errors; version markers consistent (1.3.1); `release-check`: every ZIP member byte-equal to the source tree, which is byte-equal to `paddysun-newsprint/` on main; Theme Check 0 REQUIRED / 0 WARNING (two known INFO).

## Owner-side notes

- Upload `paddy-newsprint-1.3.1.zip` to COS (`paddy-newsprint/rel/`); the download link in the README is marked "pending upload" until the bytes are verified against `SHA256SUMS`.
- After upgrading, hard-refresh once. Since 1.3.0 the `Last-Modified` validator includes the theme's `style.css` mtime, so cached pages are refreshed by the upgrade itself; purge at the CDN only if a page still looks stale.
