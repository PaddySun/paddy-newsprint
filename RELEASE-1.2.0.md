# Paddy Newsprint v1.2.0 — Newspaper-Style Outgoing Mail, Reply Notifications, and the Comment Desk

Paddysun Newsprint 1.2.0

The largest feature release since 1.0.0: a newspaper-style outgoing-mail system (template + six core-mail adapters + a settings page), per-comment reply notifications with a two-step unsubscribe, and the "投递凭单" comment-form desk — plus a batch of correctness and security fixes found by a full third-party audit and closed through independent re-verification.

## What's new

- **Outgoing mail** (`inc/email-style.php`, rewritten): a newspaper-style HTML template with table layout, inline styles, palette-aware colors (including style variants), and a plain-text fallback generated from the core original text. Six dedicated adapters consume core comment/user objects directly (password reset, new-user ×2, password changed, comment moderation, comment approved — password-reset and new-user mails extract the action link from the core original text; address-as-link, no button constructs). Remaining account/privacy mails go through the generic wrapper, which yields entirely to other mail-template plugins.
- **Reply notifications** (`inc/comment-notify.php`): the "回执" checkbox (visible to guests and logged-in users, never pre-checked) subscribes a commenter to a single newspaper-styled notification when an approved reply lands. Fires on `comment_post` / `transition_comment_status` / `rest_insert_comment`; a unique comment-meta flag guarantees exactly one mail. Per-comment unsubscribe links open a **confirmation page first** — the unsubscribe only happens on an explicit POST, so mail-scanner prefetching cannot change subscription state; the link token (`wp_hash(comment ID | email)`) remains the sole credential. `Reply-To` is always the site owner's address, never the replier's.
- **Mail settings page** (`inc/mail-settings.php`, new): "外观 → 邮件" — masthead logo (same-domain/protocol/port only), site-owner address, sender identity, notification switch, SMTP (off by default; 10-second timeout; in-request circuit breaker; password prefers a `wp-config.php` constant, otherwise sodium-encrypted at rest and never rendered), a 20-entry send log, and a test mail (POST + nonce). A two-layer takeover probe hands over to other mail/SMTP plugins and says so on-screen.
- **Comment desk "投递凭单"**: stamp-style "记住" / "回执" checkboxes (native inputs, full-row hit area ≥44px, core markup untouched), kai-style placeholder with auto-grow (capped 60vh), "寄出来信" submit feedback, and an inline hint when 回执 is checked without an address. No-JS baseline intact.

## Security and correctness fixes

- **Save-time block normalization never worked**: the core hands `content_save_pre` slash-escaped data, so all four normalization regexes missed every real save (code-block class names landed malformed). Rewritten slash-aware; also fixed a cross-block lazy-regex in the outer attribute group that could swallow a following code block on save (data loss, present since 1.1.2).
- **Comment feeds (RSS/Atom) produced invalid XML** when a commenter's name contained a bare `&` or `<` (upstream core omits escaping on `comment_author_rss`). The theme now filters `comment_author_rss` (decode historical entities once, escape once — no double escaping) and strips XML-illegal control characters.
- **CLI hardening**: `wp option update` on the mail/ads/llms options no longer bypasses sanitization and capability checks (registration moved from `admin_init` to `init`; writes without a current user are refused, so a plaintext SMTP password can never land in the database).
- **Author notifications survive poison names**: a commenter name containing `<` used to break the core `From` header and silently drop the mail; the theme now rebuilds the display name only in that narrow case. The recipient registry moved to the latest priority so late-appended recipients are covered by the privacy guard too.
- "Clear send log" is now a POST form with its own nonce (GET prefetch can no longer trigger it). The send log records successes and failures regardless of SMTP state.
- Fixes: archive page horizontal overflow at narrow viewports; "Copy Markdown" and code-copy buttons appear only once their scripts are ready (no dead buttons without JS); threaded-comment folding no longer hits lists inside comment bodies; JSON-LD no longer emits `"image": false`; markdown export fidelity (mermaid fences, inline-code delimiters, footnote ids); menu/ads/llms/toc saves now advance the `Last-Modified` validator.
- Language pack: ~30+ English translations re-escaped (mail subjects/bodies no longer show literal backslashes), regenerated from source with a three-layer verification and a full runtime value sweep.

## Candidate package

- **File:** `paddy-newsprint-1.2.0.zip`
- **SHA-256:** `2ae237f2a129f17ef1168032d3100c431dd4030882fe48d34f1164eab9ac94b8`
- **Size:** 5,454,558 bytes
- **Theme files:** 242 (4 new: `inc/mail-settings.php`, `inc/mail-smtp.php`, `inc/comment-notify.php`, `assets/js/comments-form.js`)

## Verification summary

- Third-party full audit (five tracks, whole theme + live behavior): **0 P0 / 0 P1** at close; every finding fixed and re-verified.
- Three independent retests: per-fix self-written assertions all green; penetration suite **282 probes, 0 FAIL** (plus new-entry probes for every changed surface); diff review confirmed zero regressions against owner decisions and ~700 further assertions on the final increments.
- Live delivery: three real mails through Tencent Enterprise Mail (465 SSL) asserted from the send log, including the full unsubscribe round trip (GET confirmation page → POST → state changed).
- Theme Check 0 REQUIRED / 0 WARNING (two known INFO); gettext alignment exact; source↔pot bidirectional zero diff; full runtime translation-value sweep (449 strings, zero stray backslashes); release scan 0 errors.

## Owner-side notes

- Upload `paddy-newsprint-1.2.0.zip` to COS (`paddy-newsprint/rel/`) and verify bytes against `SHA256SUMS.txt` above.
- Client rendering of the three live-sent mails was reviewed in Foxmail; QQ-webmail sanitizer behavior for paragraph styles remains worth a spot check.
