# 07. Developer-ready Codex instructions

Work **one card at a time**, in order within a phase. Every card is written so a developer or Codex can start without asking questions, and so the diff stays small.

## How to run any card (paste this as the first instruction)

```
Read /AGENTS.md and /docs/blueprint/README.md first.
Work only on card <ID> from /docs/blueprint/07-codex-instructions.md.
1. Run `git status`; stop if the tree is not clean.
2. Create branch `bc/<ID>-<slug>` from main.
3. Make the smallest change that meets the acceptance list. Do not refactor, rename,
   reformat or "clean up" anything outside the card. Keep each file's line endings.
4. Put new code in new files. Core files (functions_one/two/three.php) get only the
   hooks the card names, each marked `// BC: <ID>`.
5. Every new feature sits behind a flag from Bc_Flag(); default OFF.
6. Run the checks in /docs/blueprint/08-testing-deployment.md (static, unit, DB tests).
7. Do NOT deploy, do NOT touch the server, do NOT run migrations on production.
8. Open a pull request using the template at the end of this file.
If anything in the card conflicts with the code you find, stop and report; do not improvise.
```

## Phase 0: safety (this week)

### T00. Staging, CI and smoke test
**Why:** nothing safe can ship without a copy of the site to break.
**Create:**
- (Server admin) `staging.bitchat.social`: Hestia web domain, HTTP basic auth, `Disallow: /` robots, a sanitised database copy (emails become `user<ID>@example.invalid`, password hashes reset, phone numbers removed, third-party keys blank, mail goes to a sink such as Mailpit, payments in sandbox, cron enabled, MySQL `sql_mode` set to `STRICT_ALL_TABLES`).
- `.github/workflows/ci.yml`: on every pull request run PHP 8.3 `php -l` on changed `.php` and `.phtml`; `node --check` on changed `.js`; the forbidden-pattern checks from chapter 8; the SQL safety check; the line-ending check.
- `tools/smoke/smoke.sh` (full text in chapter 8).
**Acceptance:** a deliberately bad commit (syntax error; `bitchat.live` string; `DROP TABLE` in `sql/`) turns CI red; a clean commit is green; the smoke script passes against staging and against production (read-only).
**Rollback:** none needed (no runtime change).

### T01. Backups and file exposure
**Why:** the daily database dump in `script_backups/` was publicly downloadable (HTTP 200) on 2026-12-01. No outside access was found in the logs.
**Server admin:** add to `/home/KamalDave/conf/web/bitchat.social/nginx.ssl.conf_security`:
```
location ^~ /script_backups/ { deny all; return 404; }
location ~* \.(sql|sql\.gz|bak)$ { deny all; return 404; }
location ~* ^/upload/.*\.(php|phtml|phar|php[345s])$ { deny all; return 404; }
```
Run `nginx -t` before `systemctl reload nginx`. Keep a dated copy of the file first.
**Developer:** change the backup job in `cron-job.php` (section "Automated Backup", about lines 337 to 384) to write to `/home/KamalDave/backups/db/` (outside the web root, mode 700), keep 14 days, and verify the gzip afterwards; move existing files there; update the path shown on the admin `backups` page. Remove the useless `php_flag engine off` line from `upload/.htaccess` (it errors under PHP-FPM; the nginx rule above does the job).
**Acceptance:** `curl -I https://bitchat.social/script_backups/<known file>` returns 404; a new backup appears at the new path and restores on staging; no `Invalid command 'php_flag'` entries in the error log.
**Rollback:** restore the dated nginx file; the backup job can be pointed back.

### T02. Reward hotfix
**Why:** 94.5% of recent payouts went to bots; three guard checks never fire.
**Change** (`assets/includes/functions_reward_engine.php`, `functions_reward_guards.php`, `functions_ghost.php`, config):
1. At the top of `Wo_TriggerReward()` return `false` if the user is in `Wo_Bot_Accounts`, has `src = 'Fake'`, or the triggering reactor is in `ghost_activity_accounts`.
2. Set `Wo_Rewards_Config.enabled = 0` where `reward_key = 'like_received'`.
3. Set `Wo_Config ghost_activity_enabled = 0`.
4. In the guards, replace `instant_post` and `instant_comment` with the keys the engine writes (`post_create`, `comment_create`) or remove the redundant checks; add a unit test per guard proving it fires.
5. Add config `bc_reward_daily_cap` (total TRDC the engine may award per day, default 2,000); once reached, `Wo_TriggerReward()` returns `false` and logs once.
**Acceptance:** a bot or ghost-triggered reward returns `false`; after 24 hours the query `SELECT COUNT(*) FROM Wo_TRDC_Rewards WHERE created_at > UNIX_TIMESTAMP()-86400 AND user_id IN (SELECT user_id FROM Wo_Bot_Accounts)` returns 0; real people still earn post, comment and login rewards.
**Rollback:** re-enable the config values; the code change is one early return.

### T03. Guest crash and PHP 8 sweep
**Why:** `/{user}/family_list` returns HTTP 500 for guests because `count(false)` is fatal in PHP 8; it caused 6.2% of all requests to fail.
**Change:** in `themes/wondertag/layout/timeline/content.phtml` (the `family_list` branch, about line 556) make `$family` an array when `Wo_GetFamaly()` returns `false`. Then sweep: write `tools/smoke/php8-scan.php` that lists every `count($var)` / `foreach ($var ...)` in `themes/wondertag/layout` where `$var` comes from a `Wo_Get*` call that returns `false` when logged out; fix each with `is_array()` guards. Add a crawler test hitting every profile `type` (`activities`, `mutual_friends`, `following`, `followers`, `videos`, `photos`, `likes`, `groups`, `family_list`, `requests`) as a guest.
**Acceptance:** all ten profile types return 200 or 302 for a guest; 5xx share in the nginx log under 0.1% after 24 hours.
**Rollback:** revert the PR.

### T04. Crawler policy and PHP-FPM capacity
**Why:** GPTBot (75%) and ClaudeBot (19.6%) made 94.6% of the latest 100,000 requests while PHP-FPM allows only 4 workers.
**Owner decides first** (record in the PR): allow with a rate limit, or block AI training crawlers. Googlebot and Bingbot stay allowed.
**Server admin:** nginx `limit_req_zone` keyed by user-agent class (1 request per second for AI crawlers); `robots.txt` disallows expensive sub-routes (`/*/family_list`, `/*/followers`, `/*/following`, `/hashtag/`) for all bots; PHP-FPM `pm = dynamic`, `max_children` 12 (the server has 32 GB).
**Acceptance:** guest p95 first byte under 500 ms; the crawler share of requests under 30% or an explicit block; no 5xx from FPM saturation.

### T14a (small, do now). Hide dead sign-in providers
In admin `social-login` set `facebookLogin`, `twitterLogin`, `linkedinLogin`, `DiscordLogin` to off (their app IDs are empty). No code change.

## Phase 1: foundations

### T05. Sign-up friction and device ID
**Change:** new `functions_bc_risk.php`; hook `Wo_RegisterUser()` and `xhr/register.php` / `xhr/google_login.php` (`// BC: T05`). Rules: reject disposable domains with a clear message (reuse `disposable_domains.php`; allow-list override in admin); normalise Gmail dots and `+tag` to detect duplicates; count accounts per IP per 24 hours and challenge the third; set the first-party device cookie and store the hash in `Wo_Devices`; write a `Wo_Fraud_Events` row for each hit. Existing accounts are only *flagged* in `risk-users`, never deleted.
**Flag:** `signup_friction`. **Acceptance:** a disposable-domain sign-up is refused; a normal Gmail sign-up works; unit tests for each rule; existing logins unchanged.

### T06. Ledger service in shadow mode
**Change:** migration `013_ledger.sql`; `functions_bc_ledger.php` with `Bc_Ledger_Post()`, `Bc_Ledger_Balance()`, `Bc_Ledger_Reconcile()`; a database trigger logging wallet changes to `Wo_Wallet_Audit`; opening-balance script; read-only admin page `trdc-ledger`; a cron entry for the nightly reconcile. **Do not migrate any writer yet.**
**Acceptance:** unit tests (legs sum to zero; same idempotency key posts once; reversal restores the exact balance); on staging the reconcile shows `SUM(available) = SUM(wallet)`; one posting takes under 20 ms; the trigger adds no measurable delay to a wallet update.

### T07. Risk score, fraud events, console v1 (observe mode)
**Change:** migration `014_risk_and_devices.sql`; scoring rules from chapter 6 section 5.2 (start with `signup_disposable`, `signup_burst`, `shared_device`, `shared_ip_cluster`); nightly re-score job; admin pages `fraud-console` and `risk-users`. **No automatic action** in this card.
**Acceptance:** staging scoring on the real clusters puts the known throwaway-domain accounts at 40 or more; a clean long-standing account scores under 10; the console loads under 2 seconds.

### T08. Reward points engine in shadow mode
**Change:** migration `015_reward_points_epochs.sql`; `functions_bc_rewards.php`; `Bc_Engagement_Record()` hooks at reaction and comment creation (`// BC: T08`) writing to `Wo_Engagement_Events`; points computed per chapter 6 section 4; admin `reward-epochs` with a **dry-run** payout preview. **Nothing is paid.**
**Acceptance:** a dry run over the last 4 weeks of staging data lists the top 20 recipients; no bot accounts; self-reactions and clustered reactors contribute zero; total never exceeds the pool; flag `new_rewards` off by default.

### T09. Topics, onboarding and seeded communities
**Change:** migration `016_topics.sql`; `functions_bc_topics.php`; onboarding step after sign-up (`xhr/bc_onboarding.php`); starter-follow suggestions of real human accounts chosen by staff in `topics-communities`; seed 10 communities by converting groups; topic chip row under the feed tabs; topic boost in `functions_feed.php` weights via config (no code rewrite of the ranker).
**Flag:** `topics`. **Acceptance:** a new test account picks 3 topics and receives 10 human suggestions and 3 communities; the feed shows a matching topic filter; skipping works; no bot is ever suggested.

### T14. Human and bot labels, bot cap, notification pruning
**Change:** a "Bot" chip on posts and profiles for accounts in `Wo_Bot_Accounts` (template change in `story/includes/post-layout.phtml` and the profile header); a config `bc_bot_feed_max_pct` applied in `Wo_GetRankedPosts`; a cron job pruning read notifications older than 90 days and all older than 180.
**Acceptance:** bot posts carry the chip; with the cap at 30% no page shows more than 3 bot posts in 10; `Wo_Notifications` stops growing.

### T15. Feature flags and system health
**Change:** `functions_bc_flags.php` (`Bc_Flag($name, $userId)` reading `bc_flags`, percent rollout by `user_id % 100`, admins always on when set); admin pages `feature-flags` and `system-health`; `cron-job.php` writes `bc_cron_last_run`.
**Acceptance:** flipping a flag changes behaviour within 60 seconds; the health page shows cron age, 5xx ratio (read from a small log summary), queue sizes and PHP and MySQL settings.

## Phase 2: creators and knowledge (compact cards)

| Card | Scope | Depends on | Key acceptance |
|---|---|---|---|
| T10 | Creator profile, application, admin review; extend `creator_dashboard` into the Studio (reach, followers, top posts, best time, topics, export) | T09 | 10 test creators; studio numbers match raw SQL |
| T11 | Cashtags parser, asset pages, Analysis post type, safety layer (disclaimer, disclosure, shill and referral-link flags, cashtag rate limit) | T09, T15 | `$BTC` links to its page; analysis form validates; flagged links reach the moderation queue |
| T12 | Q&A on the Forum with escrowed bounties | T06 | Bounty held in escrow, paid to best answer, refunded after expiry; ledger reconciles |
| T13 | Predictions, auto-resolution, reputation score | T11 | Predictions immutable; resolver tested with historical prices; accuracy needs 10 resolved |
| T08b | Turn on pilot epoch (flag `new_rewards`), manual review of every payout | T06, T07, T08 | Chapter 6 rollout step 4 gate met |

## Phase 3: economy and scale (compact)

Subscriptions and paid communities (A4), Live AMAs (B6), withdrawal pilot (D6), Google Play release (E6), verified performance badge (B7). Each needs its own card written when phase 2 gates are met; do not start earlier.

## Pull request template

```
Card: <ID>   Flag: <name or none>   Migrations: <files or none>
What changed (3 lines):
Files touched (new / modified):
Hooks added in core files (list with `// BC:` markers):
How to test (steps and expected result):
Screenshots (360 px and 1366 px, dark mode) if UI:
Rollback: <how to switch off or revert>
Risk to the live site: <none / low / medium and why>
Checklist: [ ] CI green  [ ] unit tests added  [ ] staging smoke passed  [ ] line endings preserved
[ ] no direct wallet writes  [ ] no schema drops  [ ] flag default off
```

## Definition of done

CI green; staging smoke green; acceptance list demonstrated in the pull request; flag exists and defaults off; rollback written; reviewed by the owner for any card that touches money, sign-in or core files.
