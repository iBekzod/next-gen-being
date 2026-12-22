# Profile Builder mobile API v1 (M1)

Host: `portfolio.nextgenbeing.com` (config `profile.domain`, env PROFILE_DOMAIN), prefix `/api/v1`, JSON only. Code: `app/Domain/Profile`.

## Conventions
- Error body: `{"code": "...", "message": "...", "field": "slug"|null, ...extras}`. Switch on `code`, show `message`.
- Headers the app sends: `X-App-Version: 1.2.3` (below the minimum -> 426 `upgrade_required` + `min_version`), optional `X-App-Platform: ios|android`, `Accept-Language: uz|ru|en`, `Idempotency-Key` on POST /profiles and PATCH /profiles/{id}/slug (retry with the same key replays the answer, `Idempotent-Replayed: true`).
- Statuses: 401 `unauthenticated`/`invalid_token`/`invalid_refresh`/`refresh_reused`/`refresh_expired`, 403 `forbidden`/`profile_limit`/`account_disabled`, 404 `not_found` (also for foreign objects), 409 `account_exists`/`identity_taken`, 422 `validation_failed` (+`errors`)/`invalid_code`/`slug_unavailable` (+`reason`), 423 `account_pending_deletion`, 426, 429 `rate_limited`/`otp_*` (+`Retry-After`), 503 `maintenance`/`provider_unavailable`.
- Tokens: access 15 min (Bearer), refresh 60 days, rotated on every `/auth/refresh`. Replaying an old refresh token kills that device's session (`refresh_reused`): always store the NEWEST refresh token before using it.

Response shapes: `/me`, `/profiles*` return `{"data": ...}`; session endpoints return the session object (its `user` is the same as `data` of `/me`, unwrapped). Call `/auth/refresh` single-flight (one at a time) and persist the new refresh token before retrying anything.

## Auth (no Bearer)  - 10 req/min per IP
| Call | Body | Result |
|---|---|---|
| `POST /auth/nonce` | - | `{nonce, expires_in}` one-time; required for Apple AND Google (the id_token's nonce claim may be the raw nonce or its sha256 hex) |
| `POST /auth/google` | `id_token`, `nonce` (required; from /auth/nonce, pass it to the Google SDK), `device_name?`, `platform?` | session (201 new user / 200) |
| `POST /auth/apple` | `id_token`, `nonce` (raw; send sha256(nonce) to Apple), `authorization_code?`, `name?` | session |
| `POST /auth/email/request` | `email` | 202 `{ok, resend_after}` (same answer for unknown emails) |
| `POST /auth/email/verify` | `email`, `code` (6 digits) | session |
| `POST /auth/phone/request` / `verify` | `phone` (+998...), `code` | 404 `feature_disabled` unless `flags.phone_otp` in /config |
| `POST /auth/refresh` | `refresh_token` | new tokens |
| `POST /auth/logout` | `refresh_token?` (or Bearer) | 204 |

Session = `{token_type, access_token, access_expires_at, refresh_token, refresh_expires_at, is_new_user, user}`.
OTP: code 10 min (phone 5), 60 s resend, 3 wrong codes = 15 min block (`otp_blocked`), 10/day per email, 5/day per phone.
`409 account_exists` (+`methods`): the verified email already belongs to another account; sign in with that method, then link from settings. Accounts are never merged automatically.

## With Bearer
`GET /me`, `PATCH /me {name, locale: uz|uz-Cyrl|ru|en, theme: system|light|dark}`, `DELETE /me {confirm:"DELETE"}` (202, 30-day grace, page 404 at once, logged out everywhere), `POST /me/restore`, `POST /auth/logout-all`, `GET /auth/devices`, `DELETE /auth/devices/{id}`, `POST /auth/identities/request {provider: email|phone, email|phone}` then `POST /auth/identities {provider, id_token|email+code|phone+code, nonce?}` (link a method to the CURRENT account), `DELETE /auth/identities/{id}` (never the last one), `GET /slugs/check?slug=` (30/min) -> `{slug, available, reason: invalid_format|reserved|impersonation|taken|null}`, `GET /profiles`, `POST /profiles {slug}` (1 free profile), `GET /profiles/{id}`, `PATCH /profiles/{id}/slug` (once per 30 days; the old slug redirects 30 days).
While deletion is pending only `/me`, `/me/restore` and logout work (423 otherwise).

## Public
`GET /config` (no auth, cached 60 s): `min_app_version`, `maintenance`, `quotas`, `flags`, `announcement`, `server_time`. `GET /{slug}` on the profile host: 200 only for published profiles of active users, 404 otherwise (HTML rendering comes with templates).

## Ops
- `php artisan profile:prune` (scheduled daily 03:10): purges accounts after 30 days (profile data deleted, shared `users` row anonymised), expired OTP/refresh/idempotency rows, expired slug holds.
- Secrets only in `.env` (see `.env.example` PROFILE_*). Google/Apple unconfigured = those routes answer 503 `provider_not_configured` (fail closed).

## Not in M1 / differences from the first Flutter assumptions
- `409 account_exists` carries `methods: ["google","email",...]` (not a single `provider`); `field` is `email`.
- `422 invalid_code` has NO `attempts_left` (after 3 wrong codes the next call is `429 otp_blocked` with `retry_after` seconds + `Retry-After`).
- `503 maintenance` has `message` and a `Retry-After: 300` header; no `maintenance_minutes`. `/config` is the source: `maintenance: {enabled, message}`.
- `/config` min version field is `min_app_version: {default, ios, android}` (not `min_version`); `426` responses carry `min_version`.
- Slug suggestions are NOT implemented: `422 slug_unavailable` / `/slugs/check` return only `reason`.
- A slug claim endpoint EXISTS already: `POST /profiles {slug}` creates the draft profile (1 free profile), `PATCH /profiles/{id}/slug` renames (once per 30 days). The app may call it right after login instead of holding a pending slug locally.

## Deploy checklist
- `app/helpers.php` had a UTF-8 BOM (every response body started with U+FEFF). BOM bytes removed, nothing else changed; blog responses are not affected except that the stray leading character is gone.
- Run `composer install` (firebase/php-jwt is now a direct dependency), `php artisan migrate`, set PROFILE_* env keys.

---
## M2 (chat, quota) - backend branch `feat/profile-builder-m2`

All routes: Bearer, `{data: ...}` envelope, errors `{code, message, field?, ...}`. **`Idempotency-Key` is REQUIRED** on `POST /profiles/{id}/messages` and `POST /profiles/{id}/messages/{mid}/undo` (missing = 400 `idempotency_key_required`). A retry with the same key replays the answer (`Idempotent-Replayed: true`, rebuilt from the database, so `profile.version`/`quota` are current) and is never charged twice.

| Method | Path | Notes |
|---|---|---|
| GET | `/profiles/{id}/messages?limit=30&before=<messageId>` | `{data:[Message], next_cursor}` oldest to newest; only `status=done` |
| POST | `/profiles/{id}/messages` | `{text 1..2000, base_version?, locale?}` -> `{user_message, assistant_message, profile{version,updated_at,data,theme,profile_lang}, patch, quota{used,limit,remaining,resets_at,chat_day}, pii[]}` |
| POST | `/profiles/{id}/messages/{mid}/undo` | last patch only -> `{message, profile}`; no quota |
| GET | `/quota` | `{period, resets_at, chat{used,limit,remaining}, files{...}, chat_day{used,limit}, capabilities{cv_upload}}` |
| GET | `/profiles/{id}` | now also `version`, `profile_lang`, `data`, `theme` |

Names are fixed: section `experience` (not `jobs`), `profile_lang` (not `langRu`), `theme.tone`. `Message = {id, role, kind, text, file, changes[{kind added|modified|removed, section, detail}], undoable, undone, suggestions[], created_at, job_id}`.

Errors: 400 `idempotency_key_required`; 409 `version_conflict` (+`current_version`), `chat_busy`, `undo_stale`, `request_in_progress`; 422 `validation_failed`, `idempotency_key_reuse`; 423 `account_pending_deletion`; 429 `quota_exceeded` (`scope`, `used`, `limit`, `resets_at`), `daily_limit` (`scope: chat_day`), `rate_limited` (10/min), `ai_new_account_limit`; 502 `ai_bad_output`; 503 `ai_budget` (AI off / daily call limit), `ai_busy` (global parallel-AI ceiling, retry in a few seconds), `provider_unavailable`; 504 `ai_timeout`.
Transient codes (409 `chat_busy`/`version_conflict`, 429, >=500, 401/423/426) are NOT stored: retry with the SAME key. Deterministic ones (`undo_stale`, ...) are stored and replayed.
Quota month/day are Asia/Tashkent; `resets_at` carries `+05:00`. The default `chat_per_day` is 10, `chat_per_month` 30. `GET /config` never exposes `ai.*`.

### CV upload (M2 block b)
`POST /profiles/{id}/cv` (multipart `file` PDF|DOCX|TXT|JPG|PNG <= 10 MB, OR JSON/form `text` 200..30000 chars; `consent=1`; `locale?`; `Idempotency-Key` required) -> **202** `{job{id,status,stage}, user_message{kind:file, file{name,size,type}, pending:true}, quota}`. Poll `GET /profiles/{id}/jobs/{job}` every 2 s -> `{id,status queued|extracting|analyzing|done|failed|canceled,stage,progress,error{code,message}|null,result|null}`; `result = {assistant_message, profile, changes}` (the assistant message is `undoable`, undo restores the pre-CV snapshot, the file quota is not refunded). The CV message is in `GET /messages` with `pending:true` and `job_id` until the job ends; failed ones are hidden.
Order of checks: 403 `cv_disabled` (flag off and not allowlisted; before the key is claimed) -> 400 key -> 422 `consent_required` -> 422 `validation_failed` (file xor text, text length) -> 413 `file_too_large` -> 415 `unsupported_type` (magic bytes) -> 503 `ai_budget` / `provider_unavailable` (no real queue) -> 429 `ai_new_account_limit` / `quota_exceeded` (scope `files`) -> 409 `cv_busy` (one CV per profile at a time). `rate_limited`: 5 per hour. Job errors (polling): `file_unreadable`, `pdf_encrypted`, `too_many_pages` (>10), `no_text_found` (also images when the server has no tesseract), `ai_bad_output`, `ai_timeout`, `provider_unavailable`, `stale`. A failed job refunds the file quota.
`GET /quota` -> `capabilities.cv_upload` tells the client whether to show the upload button.

#### Server prerequisites for CV (checked read-only on the DO host, 2026-12-21)
- `QUEUE_CONNECTION=redis` and `nextgenbeing-queue.service` is active (`queue:work --sleep=3 --tries=3 --max-time=3600`, no `--queue`, so only the `default` queue). `PROFILE_CV_QUEUE` therefore defaults to `default`; a dedicated queue needs `--queue=cv,default` in that unit. The job sets its own `timeout=600` and `tries=1`; keep redis `retry_after` above 600 (a re-delivery is harmless: the pipeline claims `queued -> extracting` atomically).
- **With `QUEUE_CONNECTION=sync` the extraction and the AI call (up to ~4 min) run inside the upload request.** `POST /cv` refuses that with 503 `provider_unavailable` unless `PROFILE_CV_ALLOW_SYNC_QUEUE=true` (dev/tests only).
- **poppler** was installed on the DO host on 2026-12-21 with the owner's approval (`pdftotext` 25.03), so PDF uploads work there. **`tesseract` is still NOT installed**: images always end as `no_text_found` and scanned PDFs too (needs tesseract + `uzb`, `uzb_cyrl`, `rus`, `eng` traineddata). The client should offer the pasted-text path as the fallback.
- Local Mac: poppler present, tesseract absent (PDF test runs, OCR path is tested with a fake runner).

### Versions (M2 block c)
- `GET /profiles/{id}/versions` -> `{data:[{version, reason chat|cv|restore|manual, created_at, message_id|null, summary|null, current}]}`, newest first, at most the last 20. The document itself is never in the list. `version 0` / `manual` is the pre-change baseline.
- `POST /profiles/{id}/versions/{v}/restore` (**`Idempotency-Key` required**, no quota) -> `{data:{profile}}`; the old snapshot becomes a NEW version (`reason: restore`), history is not rewritten, so a restore can itself be restored. Errors: 404 unknown/pruned version or foreign profile, 409 `already_current`, 423 pending deletion. A chat patch made before the restore is no longer undoable (`undo_stale`).

### PDF export (M2 block c)
- `POST /profiles/{id}/exports` (**`Idempotency-Key` required**; body `{format: pdf|pdf-ats = pdf, paper: a4|letter = a4, lang?: uz|uz-Cyrl|ru|en = profile language or uz}`) -> **202** `{data:{export:{id,status,format,paper,lang,profile_version,size,expires_at,url,error}}}`. 6 NEW renders per hour per user (429 `rate_limited` + `retry_after`; the same key can be retried afterwards). Replays and cache hits are free. The same (profile, version, format, paper, lang, contacts-shown) reuses a live export (ready, or queued/rendering for under 5 minutes) instead of rendering again.
- `GET /exports/{id}` (owner only, else 404): poll every 2 s. `status`: `queued|rendering|ready|failed|expired`. When `ready`: `url` is a **signed link valid 15 minutes** (request a new one by polling again), `size`, `expires_at` (+24 h). `failed` carries `error`: `renderer_unavailable`, `render_failed`, `render_timeout`, `version_gone`, `queue_unavailable`, `stale` (stuck over 5 minutes; swept every 10 minutes by `profile:sweep-exports`, which also deletes expired PDF files).
- `GET /exports/{id}/download?...signature` needs no bearer token; it streams `application/pdf` as an attachment (`<slug>-cv.pdf`). Invalid or expired signature = 403, expired file = 404.
- The PDF is rendered from the snapshot of the version that was current at request time. Contacts are printed only if `theme.privacy.contact_visibility` is exactly `public` (checked again when a queued export renders; hiding contacts expires ready exports that carry them). `pdf-ats` is single column, no colours.
- **Renderer: `PROFILE_EXPORT_DRIVER=dompdf` (default) is pure PHP (dompdf 3.1, PHP >= 7.1, works on the DO PHP 8.4) and needs NOTHING installed on the server.** Font: bundled DejaVu Sans (Latin, Cyrillic, Uzbek letters and the o'/g' modifier letters). Remote resources, embedded PHP and JS are off, chroot is an empty temp dir. `chrome` (headless chromium/google-chrome, `PROFILE_CHROME_BIN`) is an optional alternative with fuller CSS and is NOT installed on DO; if selected without a browser the export ends `failed / renderer_unavailable`. `fake` is a stub PDF for tests only.
- The HTML template uses tables (no flex/grid) so both renderers give the same layout.
- The chrome driver runs with JS disabled, `--no-sandbox` (the host user is unprivileged and the input is our own escaped HTML with a deny-all CSP), a 30 s timeout, DNS blocked (`--host-resolver-rules=MAP * ~NOTFOUND`), a throw-away profile directory removed afterwards.

### Templates, privacy, publish (P0a, templates plan v0.5)
All four writers need `Idempotency-Key`, are owner-only (foreign profile = 404) and answer `{data:{profile:{version,status,published_at,updated_at,data,theme,profile_lang}}}`. `data.extras` is `{common:{},it:{},chef:{}}` (empty families are `{}`), `data` schema v2.
- `PUT /profiles/{id}/template` `{template, base_version?}`: id from `GET /config` `templates` (unknown or hidden = 422 `validation_failed`, `field: template`; `base_version` mismatch = 409 `version_conflict` with `current_version`). No quota, no AI. Same template = no change and no new version. A new version has `reason: template`. Unknown ids already stored render as `plain`.
- `PUT /profiles/{id}/privacy` `{contact_visibility?: hidden|public, index_allowed?: bool, base_version?}` (at least one of the two). Only this endpoint can change `theme.privacy`; the AI (chat, CV) cannot (`design.privacy` in a patch = `ai_bad_output`). Restore and undo never change privacy (the CURRENT value is kept). `reason: privacy`.
- `POST /profiles/{id}/publish`: needs a non-empty name (422 `not_publishable`, field `data.name`), suspended = 403 `profile_suspended`; already published = no-op. `POST /profiles/{id}/unpublish` is symmetric. No version bump.
- Chat can set `design.template` too; undoing such a patch after any later write is 409 `undo_stale` (use restore).
- `GET /config` has `templates` (active and beta only) and `templates_version`.
