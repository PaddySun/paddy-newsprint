# Paddy Newsprint v1.3.0 — Article Engagement, Image Viewer, External-Link Confirmation

Paddysun Newsprint 1.3.0

A feature release developed in the open: an article engagement layer (post likes, share, comment likes, a floating quick-access rail, "same-section articles"), a native-dialog image viewer, an external-link confirmation step, WordPress 7.2 compatibility, and a batch of fixes closed after a pre-release review in which every reported defect was reproduced before it was fixed or declined.

## What's new

- **Article engagement** (`inc/engagement.php`, `assets/js/engagement.js`, `assets/js/comments-page.js`): post likes in the byline and in a floating rail (click to toggle; a liked heart is solid red, the count sits beside it and is abbreviated from 1,000 up), share via the Web Share API with a copy-to-clipboard fallback, comment likes (icon only, no count), a floating quick-access rail on article pages (home / random article / jump to comments / back to top, shown at ≥1400px), and up to three "same-section" articles after the comment section. Comment pagination is fetched in place. Counts are stored as post / comment meta; the like endpoint is anonymous and not rate-limited — an accepted trade-off for a fully cached page.
- **Image viewer** (`assets/js/img-zoom.js`): a magnifier button on body images opens a native `<dialog>` with the original — fits the window on open, double-click to zoom, pan with the mouse, wheel zoom; keyboard: `+` / `-` to zoom, `0` to reset, arrow keys to pan. Site-wide switch under "外观 → 互动与展示".
- **External-link confirmation** (`assets/js/link-confirm.js`, `inc/appearance-settings.php`): a left click on an off-site link shows an inline confirmation with the full target URL; trusted domains can be whitelisted with suffix matching. No link is rewritten, so crawlers see the same markup, and the page passes through without JS. Site-wide switch.
- **WordPress 7.2 compatibility**: "random article" uses the core `/random/` endpoint on 7.2+ and falls back to the theme's REST endpoint elsewhere; `theme.json` opts out of the new text-shadow and preset styles; "Tested up to 7.2".

## Fixes

- Comment-return race with full-page caching: the post-submit redirect carries `np_comment=1`, which the bundled EdgeOne rule template (`docs/edgeone-cache-rules-template.json`) sends to origin.
- `Last-Modified` now includes the theme's `style.css` mtime, so deploying a theme version invalidates browser and CDN copies without a manual purge.
- Multi-line `$$` blocks pasted into a paragraph render again (adjacent text nodes are merged before KaTeX runs); existing posts self-heal without re-saving.
- Markdown export keeps image links (`[![alt](image)](url)`) and prepends a `> 原文：` / `> 简介：` header with the canonical link and excerpt.
- Footnote pipeline hardening: definitions are no longer written as empty entries for WXR-style imports, malformed definition rows are repaired, and renumbering works on the editor / REST save paths.
- JS assets are versioned by file mtime instead of a hand-maintained cache-buster.

## Pre-release review (PR #12)

A 22-item review was reproduced item by item before anything was changed; 15 fixes landed and four reported defects did not reproduce, so they were left untouched:

- `/tags` no longer fatal-errors when a `term_link` filter returns `WP_Error`; names fall back to plain text.
- Ad-slot re-probing no longer condemns a healthy slot merely because `fetch` was rejected (a CSP without `connect-src`, extensions that hook `fetch`); it now requires corroborating evidence before replacing or removing a slot.
- Comment pagination: a hung request times out after 15 s and falls back to full navigation; back / forward-driven failures reload instead of sticking in a loading state.
- The floating rail no longer forces a layout on every scroll frame.
- The image viewer gained keyboard operation and defers the "small image" decision until the image has loaded.
- `window.open` after link confirmation carries `noopener`.
- `comments-form.js` registers its window-level listeners once per page (previously one pair per comment page).
- Three `render_block` filters are registered with three arguments, so the reading-time / comments / search titles resolve the right post inside query loops; the home briefing and sidebar no longer duplicate the pinned lead post.
- The uncompressed `mermaid.js` (7.9 MB, unused at runtime) was removed from the package.

## Candidate package

- **File:** `paddy-newsprint-1.3.0.zip`
- **SHA-256:** `85bbf6bfc0b898e6283528508936c9a72128a55d74292376cdb7bf3ca1a5b5ab`
- **Size:** 4,093,221 bytes
- **Theme files:** 249 (1.2.1 had 242 — 8 added: `inc/engagement.php`, `inc/appearance-settings.php`, `assets/js/engagement.js`, `assets/js/comments-page.js`, `assets/js/img-zoom.js`, `assets/js/link-confirm.js`, `patterns/article-rail.php`, `patterns/article-related.php`; 1 removed: `assets/vendor/mermaid/mermaid.js`)

## Verification summary

- CI on every merged PR and on main: PHP 8.2 / 8.3 quality jobs (php -l, phpcs, phpstan, unit tests) and WordPress 7.1 / 7.2 integration tests on MariaDB and MySQL — all green.
- Isolated test site (WordPress 7.1 + SQLite): a real mouse / keyboard-event regression suite (72 assertions) and an in-page-anchor / comment-pagination regression (16 assertions) passed on the code merged as PR #12; each review finding was verified individually before and after its fix. PR #13 afterwards changed only an example string, a comment and the changelog.
- An independent read-only review of those fixes found no must-fix item; its three suggestions were handled.
- Release scan 0 errors; version markers consistent (1.3.0); `release-check`: every ZIP member byte-equal to the source tree, which is byte-equal to `paddysun-newsprint/` on main; Theme Check 0 REQUIRED / 0 WARNING (two known INFO); gettext: po↔pot aligned, all 491 MO entries match the PO, 487 translations verified at runtime under `en_US`.

## Owner-side notes

- Upload `paddy-newsprint-1.3.0.zip` to COS (`paddy-newsprint/rel/`); the download link in the README is marked "pending upload" until that is done and the bytes are verified against `SHA256SUMS`.
- Known scope: likes have no rate limiting; comment likes show no count; pinch-zoom is not implemented in the image viewer.
