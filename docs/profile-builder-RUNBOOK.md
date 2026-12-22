# Profile Builder backend: production runbook (branch feat/profile-builder-m2)

Written 2026-12-22 after the design review ("TO'XTAT" for prod merge). Nothing here is applied to a server by the code
change itself; every step below that touches production needs the owner's explicit "ha" (plan 1.3(3)).
Merging to `main` = immediate production deploy (`.github/workflows/deploy.yml`: `migrate --force`, `php8.4-fpm restart`,
`supervisorctl restart all`). There is no DB dump step in that chain, so the dump below is a manual precondition.

## 1. Required `.env` on production (check BEFORE merge)

| Key | Value | Why |
|---|---|---|
| `PROFILE_DOMAIN` | `portfolio.nextgenbeing.com` (now also the code default) | API + public pages host. Must differ from `profile.nextgenbeing.com`, which `routes/web.php` binds to the owner page (`/` only). Verified: no other `Route::domain(...)` exists, so the two never collide. |
| `CACHE_STORE` | `redis` | rate limits, OTP counters, the AI slot locks and the per-IP limits need a shared atomic store (`array`/`file` break the parallel ceiling: it answers `provider_unavailable`, fail closed). |
| `PROFILE_AI_DRIVER` | `fake` until step 3 is done, then `cli` | |
| `PROFILE_AI_MAX_PARALLEL` | `2` | global ceiling of simultaneous `claude -p` |
| `PROFILE_AI_CLI_RUN_AS` | `sudo,-n,-u,folia-ai,--` | token isolation (section 3) |
| `PROFILE_AI_CLI_BINARY` | `/usr/local/bin/folia-claude` | the wrapper |
| `PROFILE_GOOGLE_CLIENT_IDS`, `PROFILE_APPLE_CLIENT_IDS` | set, or leave empty | empty = login buttons off (`/config` flags false) and the endpoints answer 503 `provider_not_configured`, never 500 |

AI stays OFF at merge: `app_config.ai.enabled=false` and `daily_calls_limit=null` are the defaults. Enable stage by stage.

## 2. Database: why it stays in the shared DB, and the safety net

Decision (owner to confirm): the 19 profile tables go to the SAME `nextgenbeing` Postgres database, not a separate one.
Reasons: (a) all 19 are NEW tables, no existing table is altered (the only foreign keys are `user_id -> users` with
`cascadeOnDelete`, creating them takes a brief lock on `users`, no data change); (b) the mobile accounts reuse `users`
(OTP, email), a separate DB would duplicate identity; (c) Redis is separated by the key prefix `profile:` (`profile.cache_prefix`),
not by a Redis DB number. Cost: one backup/restore unit and one blast radius. The risks are therefore operational, hence:

### 2.1 Before the merge (manual, on the server, owner "ha")
```
# 1. dump the WHOLE database (custom format), keep it off the web root
sudo -u postgres pg_dump -Fc -f /var/backups/ngb-pre-profile-$(date +%F).dump <DB_NAME>
ls -l /var/backups/ngb-pre-profile-*.dump                   # size must be plausible, not 0
# 2. prove the dump restores: into a SCRATCH database, never into the live one
sudo -u postgres createdb ngb_restore_check
sudo -u postgres pg_restore -d ngb_restore_check --no-owner /var/backups/ngb-pre-profile-$(date +%F).dump
sudo -u postgres psql -d ngb_restore_check -c 'select count(*) from users;'   # compare with the live count
sudo -u postgres dropdb ngb_restore_check
# 3. record the last migration batch, to know what "ours" is
sudo -u www-data php artisan migrate:status | tail -25
```
(The production DB is a docker container `ngb-database` in `.env`; use `docker exec ngb-database pg_dump ...` if `psql` is not on the host.)

### 2.2 After the merge: checks
`/api/v1/config` on the profile host answers 200; `nextgenbeing.com` home, a blog post and login answer 200;
`failed_jobs` empty; `supervisorctl status` all RUNNING; `migrate:status` shows 19 new migrations in ONE batch.

### 2.3 Rollback
1. Code only (no data lost): redeploy the previous commit of `main`. The 19 tables stay, unused; harmless.
2. Remove the tables: `php artisan migrate:rollback --step=N` where N = the number of profile migrations in the last batch
   (all 19 are one batch). This DROPS profile data (accounts, profiles, messages). Only do it when nothing real exists yet.
   `2026_12_23_100001_move_privacy_and_template_into_theme_json` `down()` cannot restore rows that had no `theme_json`
   (partial loss): another reason to prefer path 1.
3. Total loss of the shared DB: `pg_restore -c -d <DB_NAME> /var/backups/ngb-pre-profile-<date>.dump` (needs downtime, `php artisan down` first).

## 3. Claude token ownership (finding 1)

Problem: `claude -p` ran inside the php-fpm request as `www-data`, so the setup-token had to be readable by `www-data`: any
LFI/RCE in the shared site would hand over the owner's whole Claude account.
Fix in code: `profile.ai.cli.run_as_prefix` (`PROFILE_AI_CLI_RUN_AS`). With a prefix PHP builds
`sudo -n -u folia-ai -- /usr/local/bin/folia-claude -p ...`, passes the prompt on stdin and never opens the token file.
Without a prefix, a web request refuses to read the token (`provider_unavailable`); queue workers / CLI (own OS user) still may.
Why this variant (not "move chat to a queue worker"): the chat must answer in the same HTTP call (the app waits for the
patch), moving it to a queue would change the API contract and add polling; the sudo wrapper keeps the contract and
isolates the secret the same way. CV analysis already runs in a queue worker; run that worker as `folia-ai` too, or set the
same prefix there.

Server setup (root, owner "ha"; NOT done by this change):
```
useradd --system --create-home --home-dir /var/lib/folia-ai --shell /usr/sbin/nologin folia-ai
install -d -o folia-ai -g folia-ai -m 0700 /etc/folia-ai
install -o folia-ai -g folia-ai -m 0600 /dev/stdin /etc/folia-ai/claude_oauth_token   # paste the setup-token, Ctrl-D
install -o root -g root -m 0755 ops/folia-claude.sh /usr/local/bin/folia-claude        # in the repo: ops/folia-claude.sh
# /etc/folia-ai/env (optional): FOLIA_AI_CLAUDE_BIN=/usr/local/bin/claude  FOLIA_AI_TOKEN_FILE=/etc/folia-ai/claude_oauth_token
echo 'www-data ALL=(folia-ai) NOPASSWD: /usr/local/bin/folia-claude' > /etc/sudoers.d/folia-ai && chmod 440 /etc/sudoers.d/folia-ai && visudo -c
```
Verify: `sudo -u www-data cat /etc/folia-ai/claude_oauth_token` must be "Permission denied";
`sudo -u www-data sudo -n -u folia-ai /usr/local/bin/folia-claude --version` must work.
Note: `www-data` can still USE the wrapper (that is the point) but cannot read or exfiltrate the token itself.

## 4. Parallel AI ceiling and server limits (finding 2)

- `App\Domain\Profile\Services\AiConcurrency`: `PROFILE_AI_MAX_PARALLEL` (default 2) slot locks in the cache store; a chat that finds
  no free slot answers 503 `ai_busy` immediately, before quota is reserved and before a job row is written. Slot TTL =
  chat deadline + 15 s, so a crashed request frees its slot.
- The CV pipeline runs in the queue worker; its concurrency is the number of workers (keep `nextgenbeing-queue.service` at 1 for now).
- Still required before AI is enabled (ops, not code): a `MemoryMax=` on the php-fpm / worker units, `pm.max_children` sized for 2 GB,
  and a STAGING load test: 5 parallel chat requests -> 2 served, 3 get `ai_busy`, `free -m` and site latency stay normal.

## 5. Cloudflare real client IP (finding 5)

`App\Http\Middleware\CloudflareRealIp` (global, first) replaces `REMOTE_ADDR` with `CF-Connecting-IP` only when the TCP peer is inside
`config/cloudflare.php` (Cloudflare's published ranges, checked 2026-12-22); any other peer cannot spoof the header. `trustProxies`
uses the same ranges for `X-Forwarded-*`. If nginx already applies `real_ip` (set_real_ip_from + CF-Connecting-IP) the peer is no
longer a Cloudflare address and the middleware is a no-op, which is also correct. Refresh the ranges when Cloudflare changes them.
Staging check: `curl -H 'CF-Connecting-IP: 1.2.3.4' https://<origin-direct>/api/v1/config` must NOT change the rate-limit key.

## 6. Open items (not code-complete)

- **ClaudeApiProvider fallback (spec 4.1(6)): NEXT STAGE.** Only `ClaudeCliProvider` and `FakeProvider` exist; the `ai.key` /
  `anthropic_version` config keys are reserved. Writing it is not free (new provider, billing/cost accounting, its own tests) and the
  owner accepted the setup-token path for MVP. If the CLI path is down the chat answers `provider_unavailable` and the app shows the
  usual "AI unavailable" state; `ai.enabled` is the kill switch. Take the fallback out of the MVP acceptance list.
- **70% budget Telegram alert: NOT in code (verified: nothing in app/Domain/Profile talks to Telegram).** TODO: a scheduled
  `profile:ai-budget-check` that counts today's `ai_jobs` against `ai.daily_calls_limit` and sends once at 70% and 100% through the existing
  `App\Services\Telemetry\ErrorReporter` bot. Until then watch `ai_jobs` manually after enabling AI; keep `daily_calls_limit` small (e.g. 50).
- ToS risk of the setup-token and the weekly 68-95% shared limit stay an accepted owner risk (spec "TEKSHIRILMAGAN").
- nginx: a separate `/app/` block with `no-cache` for `index.html`, `main.dart.js`, `flutter_service_worker.js`, plus a Cloudflare
  Cache-Bypass rule for `/api/v1/*` and `/app/index.html`. `nginx-update.yml` replaces the WHOLE prod config (manual "YES"): back it up and run `nginx -t`.
- Real CVs stay off (`PROFILE_AI_REAL_CV=false`) until the lawyer's answer.
- CI: PR run must show green; locally 26 tests outside the profile module fail on a bare checkout because `public/build/manifest.json`
  (Vite) is missing, identically on the branch base. Profile suites need Postgres and `php -d memory_limit=2G`.

## AI on the Mac, fallback on the server (2026-12-22)

`PROFILE_AI_DRIVER=http,cli` = try the Mac AI service first (reverse SSH tunnel), fall back to the on-server `cli` (folia-claude) only when the Mac is
unreachable. `http` alone = Mac only (tunnel down = fast 503 `provider_unavailable`, the site keeps working). Unknown driver names throw at boot.

| Env | Value |
|---|---|
| `PROFILE_AI_HTTP_URL` | `http://127.0.0.1:9777` (the tunnel's server end, loopback only) |
| `PROFILE_AI_HTTP_SECRET` | same value as `FOLIA_AI_SECRET` in the Mac's `~/.config/folia-ai/env` (HMAC key, never sent raw) |
| `PROFILE_AI_FALLBACK_PARALLEL` | `1` (own semaphore, separate from `PROFILE_AI_MAX_PARALLEL`) |
| `PROFILE_AI_FALLBACK_MIN_MEM_MB` | `300`: below this MemAvailable the fallback is skipped and the chat answers `ai_busy` at once |
| `PROFILE_AI_FALLBACK_MAX_SWAP_PCT` | `100` = swap not checked (a box whose swap is already full would refuse forever); lower it deliberately |
| `PROFILE_AI_FALLBACK_CV` | `false`: CV analysis (up to 240 s) never falls back to the server |

Mac side (repo `jarvis`, `tools/folia-ai-svc.js`, launchd `uz.jarvis.folia-ai` + `uz.jarvis.folia-tunnel`): claude runs with tools off and an empty cwd;
2 parallel (1 of them at most for CV), 20/min, 400/day, bodies <= 1 MB, models allow-listed, request AND response HMAC-signed, +-30 s clock, nonce replay cache.
Secret rotation: set `FOLIA_AI_SECRET_PREV` on the Mac to the old value, change the server `.env`, restart both, then drop PREV.

Tunnel user on the server: `folia-tunnel` (nologin, locked password). Its only key line (authorized_keys):
`restrict,port-forwarding,permitopen="127.0.0.1:9",permitlisten="127.0.0.1:9777",command="/bin/false"` (checked: no shell, `-R` to another port and `-L` refused).
A sleeping Mac leaves a stale listener until sshd's ClientAlive (30 s x 3) drops it; the provider's 2 s `/health` pre-check (when nothing succeeded
in the last 20 s) turns that into a fast 503/fallback instead of a hung request.

Memory cap of the fallback child = the cgroup of the php-fpm unit: stage has `MemoryMax=450M` in `php8.4-fpm-folia-stage.service`. PROD STILL NEEDS the same
`MemoryMax` (and ideally `MemorySwapMax=0`) on its fpm unit before `cli` may run there (owner "ha").
