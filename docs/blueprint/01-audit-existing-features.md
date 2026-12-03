# 01. Audit of existing features: Keep / Improve / Fix

Legend: **[T]** tested live, **[D]** live data, **[C]** code, **[U]** unverified. Numbers are from the 2026-12-01/02 snapshot (see [appendix-evidence.md](appendix-evidence.md)).

Scale of the codebase: 114 page controllers (`sources/`), 295 AJAX handlers (`xhr/`), 136 admin pages, 175 API v2 endpoints, 65 phone-API endpoints, 161 database tables, about 36,500 lines in `assets/includes/`. WoWonder version 4.2.1 on PHP 8.3, MySQL 8.0, Redis, Node.js socket server.

## A. Accounts and access

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| Email sign-up and activation | Activation links could never match (code column held 32 chars, links carry 64) since 2026-03-20; fixed 2026-12-01 [T]. 30 accounts were stuck; 26 re-sent. No disposable-email block at sign-up [C] | **FIXED, then IMPROVE** | Keep the fix. Add sign-up friction (card T05) |
| Password reset | Same bug; fixed and verified [T] | **FIXED, KEEP** | Add a post-deploy smoke test for it |
| Two-step login (email code) | Same bug; fixed [T]. 81 members enabled it; none seen in 90 days | **FIXED, KEEP** | None |
| Unusual-login check | Lookup service refused HTTPS, so it passed everyone; now uses GeoJS, challenges on country change only [T] | **FIXED, KEEP** | Monitor challenge rate |
| Google sign-in | Configured [D]; 15,883 accounts came this way | **KEEP** | In the Android app Google may refuse embedded sign-in [U]: test on a device |
| Facebook, Twitter, LinkedIn, Discord sign-in | Flags on, app IDs empty [D] | **HIDE** | Turn the flags off (P0-6) |
| Wallet (MetaMask) sign-in | Nonce flow present [C] | **KEEP** | Link wallet address to risk score (chapter 6) |
| Tradex24 single sign-on | Present [C] | **KEEP** | Do not touch |
| Phone OTP (Telegram, WhatsApp, SMS) | Built, disabled, test mode on [D] | **KEEP, finish later** | Needs provider keys; enable only with fraud limits |
| reCAPTCHA on sign-up | On [D] | **KEEP** | None |
| Rate limiting (`BitchatSecurity`) | Present [C] | **KEEP, IMPROVE** | Add per-device limits (T05) |

## B. Feed and posting

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| Ranked "For You" feed | Works [T]. Only scores the last 48h [C]. Content is 99.8% bots [D] | **IMPROVE** | Add topic and quality signals; keep the ranking code, change weights via config |
| Composer (text, photo, video, GIF, poll, link, feeling, location) | Present [C]; mobile fit not fully verified | **KEEP, IMPROVE (mobile)** | Chapter 5 |
| Reactions, comments, replies | 113,061 reactions, 6,484 comments, but 3 comments in 30 days [D] | **KEEP** | Demand problem, not a code problem |
| Share / repost | Present [C] | **KEEP** | Share rewards removed in chapter 6 |
| Hashtags and mentions | 5,612 hashtags [D] | **KEEP** | Add cashtags `$BTC`, `$TRDC` (card T11) |
| Stories | 1 story ever [D] | **KEEP, de-emphasise** | Do not invest |
| Live video (Agora) | Configured [D]; not exercised [U] | **IMPROVE later** | Becomes Live AMAs in phase 3 |
| Albums, photos | 7,491 media [D] | **KEEP** | None |
| Polls | 6 [D] | **KEEP** | Reuse for community voting |
| Saved posts, memories | Present [C] | **KEEP** | None |
| Scheduled posts | Admin page, 1 scheduled [D] | **KEEP** | Expose to creators in the studio |
| Search | 1.4 s response [T]; no topic search [C] | **IMPROVE** | Index topics and cashtags |
| Explore, trending, hashtag pages | Public hashtag page works [T] | **IMPROVE** | Topic-based discovery (T09) |
| Pokes, waves | 6 waves [D] | **KEEP, low priority** | None |

## C. Messaging, calls, notifications

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| Chat, group chat, page chat (Node socket) | Server online, 4 restarts [D]; 241 messages ever [D] | **KEEP** | Add process monitoring (T15) |
| Audio and video calls (Agora) | Keys set [D]; not exercised [U] | **KEEP** | Test on staging before promoting |
| In-app notifications | Table is 121 MB; 29,689 added in 30 days; mostly system and nearby [D] | **FIX (retention), IMPROVE** | Add pruning and per-type preferences (T14) |
| Web push (OneSignal) and Android push (FCM) | Keys set [D]; delivery not verified [U] | **KEEP, test** | Staging test |
| Transactional email | Delivers to Gmail [T]; new-domain deferrals at Gmail [D] | **KEEP** | Keep warm-up discipline |
| Email campaigns (throttled queue) | Campaign 1 auto-paused at 3% bounces; campaign 2 (29 active members) went out 2026-12-01 [D] | **KEEP, IMPROVE** | Clean list before resuming; segment by activity |
| Weekly digest | Switched off during warm-up [D] | **IMPROVE, then re-enable** | Personalise by topic (phase 2) |

## D. Community and content modules

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| Groups | 1 group [D] | **IMPROVE (rebuild as Communities)** | Seed 10 topic communities, roles, weekly prompts (card T09) |
| Pages | 69 pages, none active in 30 days [D] | **KEEP** | None |
| Events | 0 [D] | **HIDE** until Live AMAs | Remove from navigation |
| Forum | 0 threads [D] | **IMPROVE (becomes Q&A)** | Card T12 |
| Blogs / articles | 5,605 bulk articles from the 2025 batch, now noindex [D]; 291 duplicates deleted | **KEEP, FIX policy** | Allow real long-form from humans; keep legacy hidden from search |
| Movies, games, offers, jobs, marketplace, funding, directory, nearby shops and business | 0 to 1 items each, funding 70 old [D]; `/directory` returns 404 [T] | **HIDE** | Remove from navigation and sitemap; keep code. Each module is surface for bugs and moderation |
| Friends Nearby | Rebuilt 2026-12-01: recent activity only, nearest first, rounded positions [T] | **KEEP** | Revisit privacy after launch |
| Affiliates and referrals | Enabled; 0 affiliate requests [D] | **IMPROVE** | Fraud checks, tiered payout (chapter 6) |

## E. Money, rewards, trading

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| Wallet balance | Stored as `varchar(20)` on the user row, changed by direct SQL in many places [C][D] | **FIX** | Ledger service (T06); the column becomes a cache |
| TRDC reward engine | Mints per action; no budget cap; 94.5% of recent payouts to bots [D]; three guard checks inert because they look for `instant_*` keys that were never written [C][D] | **FIX now, REPLACE in phase 2** | Cards T02 then T08 |
| "Like received" reward | 87% of all reward rows, up to 20 a day, 0 days minimum account age [D][C] | **FIX / RETIRE** | Convert to quality points; no instant payout |
| Ghost reactions | Enabled, up to 100/hour; reactions land on bot posts and trigger rewards [D][C] | **RETIRE** (disable the reward trigger now) | T02, then remove |
| News bots (20+ accounts) | Produce 99.8% of posts [D] | **IMPROVE** | Label "Bot", cap their share of feed, never rewarded (T14) |
| Tips | 14 tips [D] | **KEEP** | Record in ledger (amount column was whole numbers, widened 2026-12-01) |
| Paid posts (TRDC gate) | 0 gated posts [D] | **KEEP** | Make discoverable in composer |
| Boost: TRDC tiers, race, top-up, admin free boost | Built and tested; 1 real boost [T][D] | **KEEP** | Do not touch; see "do not redo" below |
| Pro memberships | 15 Pro members; 4 plans [D] | **KEEP** | Review pricing later |
| Staking | 0 stakes [D] | **HIDE** | Until token economics are decided |
| Crypto deposits (BNB, USDT, TRDC) | Enabled, 0 deposits, monitor process online [D] | **KEEP, test [U]** | End-to-end test on staging with small amounts |
| Withdrawals | Disabled; limits configured (min 100, max 50,000, fee 2%, daily 100,000, cooldown 24h) [D] | **KEEP DISABLED** | Open only after chapter 6 controls |
| Trading bot, signals, Tradex24 | Separate processes (pm2) [D] | **KEEP, ring-fence** | Separate legal and risk review; keep out of social core |
| Ads (6 active) and user ads | Present [D] | **KEEP** | None |
| AI tools (post, blog, image) | Enabled; key replaced 2026-11-30; billing had run out [D] | **KEEP** | Add spend alert |

## F. Platform and operations

| Feature | Evidence | Verdict | Action |
|---|---|---|---|
| **Backups** | Daily DB dump (27 MB) in `script_backups/` inside the web root and **publicly downloadable** [T]; Hestia also keeps a nightly 10 GB backup [D] | **FIX (P0-1)** | Block in nginx; write dumps outside the web root (T01) |
| Cron (every 5 minutes, about 15 jobs) | Running [D] | **KEEP** | Add a heartbeat check (T15) |
| Inactive-account purge | Cron deletes, 50 per run every 5 minutes, any account older than 30 days that never returned after sign-up, has no posts and a default avatar [C]. About **5,700 accounts appear to be gone already** (highest id 33,837 versus 28,146 rows) [D]. The rule does not check wallet balance, referrals or verification [C]. Nothing matches it today [D] | **IMPROVE (before it deletes the next cohort)** | Exclude accounts with any TRDC, referral or verified email; write each deletion to the admin log; wait 90 days, not 30, and email a warning first; decide with the owner whether it should run at all |
| Node socket server | Online [D] | **KEEP** | Monitor |
| Redis cache | 173 MB [D] | **KEEP** | After editing `Wo_Config` in SQL, delete the cached key (see AGENTS.md) |
| SEO: sitemap, canonicals, noindex | Fixed 2026-11-30 [T] | **KEEP** | None |
| PWA manifest, Android app 1.0.4, `/get-app.html` | Published 2026-12-01 [T]; on-device test by the owner [U] | **KEEP** | Play Store later |
| **Guest crash on `/{user}/family_list`** | HTTP 500 for guests [T]; cause: `count(false)` is fatal in PHP 8 [T] | **FIX (P0-3)** | Card T03 |
| **AI crawler load** | GPTBot 75% + ClaudeBot 19.6% of recent requests [D] | **FIX (policy)** | Card T04 |
| PHP 8.3 compatibility | Old code, non-strict MySQL (`NO_ENGINE_SUBSTITUTION`) [D] | **IMPROVE** | Sweep and strict-mode test on staging |
| `upload/.htaccess` uses `php_flag` | Logs "Invalid command" under PHP-FPM [D]; PHP execution in `upload/` must be blocked by nginx instead [U] | **FIX (verify)** | Confirm the nginx rule exists (T01) |
| Public page speed | First byte 0.5 to 1.4 s [T]; PHP-FPM limited to 4 workers [D] | **IMPROVE** | After crawler policy, raise workers; page cache for guests |
| Three themes in the repo | Only `wondertag` is live [C] | **KEEP as is** | Never edit `wowonder` or `sunshine` |
| 23 languages plus English | New Bitchat strings are English only [C] | **IMPROVE** | Put new strings through the language table (low priority) |
| Admin panel (136 pages) | About 18 Bitchat pages added [C] | **IMPROVE** | Chapter 4 |
| API v1, v2, phone, Windows | 175 + 65 endpoints [C] | **KEEP** | Do not extend; the app is a web view |

## Already fixed in Nov to Dec 2026: do not redo

Floating-label overlap and 11 other UI overlaps; price ticker speed; AI error leaking the API key; search-engine duplicates, noindex and sitemap; 291 duplicate articles removed; TRDC boost (tiers, race, admin free boost, live-price conversion); "we're back" and "new app" emails; Android app rebuilt for the new domain; install popup and `/get-app.html`; Friends Nearby; `email_code` column widened; unusual-login lookup replaced; 26 activation emails re-sent. `git log` has the details.
