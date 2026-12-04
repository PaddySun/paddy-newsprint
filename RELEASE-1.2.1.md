# Paddy Newsprint v1.2.1 — External Audit Fixes (PR #1), Merged with Corrections

Paddysun Newsprint 1.2.1

A maintenance release that merges external audit PR #1 (submitted by PaddyAIBot: 12 proposed fixes across mail, comment feeds, caching and content processing). Every proposal was reproduced and verified on the isolated test site before merging; three were corrected during the merge and two were declined with documented reasons.

## Merged as proposed

- **Hard deletes never invalidated the validators**: `wp_delete_post` (trash → permanent delete, direct hard delete) does not fire `save_post`, so deleted posts lingered in the archive/tag-index transients until TTL expiry, and clients/CDNs holding newer `If-Modified-Since` values received false `304`s for deleted content. *(Correction applied during merge: the proposed `after_delete_post` hook was inert — the post row is already gone, so its `get_post_type()` guard always returned false. The hook now fires on `delete_post`, where the row still exists.)*
- **Tag-index multilingual path counted drafts**: `get_objects_in_term` does not filter post status, inflating tag counts and mis-grouping tags on multilingual sites. Now filtered to `publish`, matching the single-language SQL path.
- **`get_term_link()` failures** (term deleted concurrently) returned `WP_Error` straight into URL building, aborting the whole archive rebuild and never writing the transient. Now guarded; failed terms fall back.
- **Footnote renumbering was global** (`static` state not partitioned per post): the second post onward in archive rendering lost its back links. Now reset per post.
- **Send log silently dropped entries** when the log option existed but held an empty array. Now keyed on option existence.
- **Mermaid SVG sanitization hardened**: `data:` / `blob:` / `vbscript:` pseudo-protocols and `on*` attributes are stripped; external `url()` inside `<style>` and style attributes is removed while internal `url(#id)` references are kept.
- **Markdown export**: link destinations encode CR/LF/TAB so exported documents cannot be structurally broken.
- **`List-Unsubscribe` URL strips CR/LF**: the last header-assembly outlet without injection guarding, now consistent with the `List-Id` handling.
- **Reply-notification dedup marker rolls back on send failure** — a transient SMTP failure (connection refused, in-request circuit breaker) no longer permanently swallows the notification. *Trade-off note: this supersedes 1.2.0's "prefer losing a mail over duplicating it" choice — a mail accepted by the SMTP server but reported as timed-out may now be delivered twice on retry; recoverable duplicates are preferred over unrecoverable loss.*
- **Index rebuild mutex**: first request after a version bump holds a 30-second lock; others render the previous cached version instead of stampeding the database.

## Declined (documented, with reproduction)

- **"Declared `text/plain` letters should not get the full-letter exemption"** — the core comment moderation/approved notifications declare `text/plain` and carry the theme's adapter letters; removing the exemption escapes those letters into visible source code (default mail flow regression, reproduced on the test site). The underlying injection vector remains the documented full-letter passthrough trade-off.
- **"`save_post` should advance the index version only for visible statuses"** — demoting a published post back to draft fires no other bump event, so filtering statuses leaves the demoted content live in front-end indexes with a forever-`304` validator.

## Candidate package

- **File:** `paddy-newsprint-1.2.1.zip`
- **SHA-256:** `fdf71d930583315816f7f84bea1f411164dc49e1efa44048421f3e3eb5ab047e`
- **Size:** 5,458,447 bytes
- **Theme files:** 242 (same set as 1.2.0)

## Verification summary

- Every accepted proposal was asserted on the isolated test site against the merged code; the mail routing matrix (declared/undeclared × text/HTML × full letters), hard-delete validator advancement, dedup rollback and unmodified default flows all re-verified after the corrections.
- Declined proposals were also reproduced (mail regression, demotion staleness) so the record shows behavior on both sides.
- `theme_version` consistency (1.2.1), release scan 0 errors, gettext msgid sets unchanged (448/448 — no new translatable strings).
