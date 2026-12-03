# Appendix: the evidence behind the blueprint

All figures were read-only from the live database, server logs or the repository on **2026-12-01 to 2026-12-02**, unless marked. No personal data is recorded here. Reproduce any figure with the queries at the end.

## Accounts and activity

| Measure | Value |
|---|---|
| Accounts | 28,146 (28,102 flagged active) |
| Seen in last 1 / 7 / 30 / 90 days | 15 / 21 / 21 / 48 |
| Joined in last 30 days | 3 |
| Sign-up source | Google 15,883; site 12,011; Fake 178; other small |
| Verified badge / Pro | 111 / 15 |
| Accounts sharing an IP with more than 3 others | 6,736 accounts on 100 IPs |
| Throwaway-domain accounts (5 domains) | at least 5,692 (nqmo.com 1,300; qabq.com 1,278; end.tw 1,267; uuf.me 1,265; 6n9.net 582) |
| Gmail accounts | 19,208 |

## Content

| Item | Total | Last 30 days |
|---|---|---|
| Posts | 32,014 | 1,342 (1,339 by bot accounts; 21 distinct posters) |
| Comments | 6,484 | 3 (1 commenter) |
| Reactions | 113,061 | not dated (table has no timestamp) |
| Messages | 241 | 4 |
| Followers rows | 262,744 | 28,091 (automatic follow of the promo account) |
| Blogs | 5,605 | 0 |
| Groups / events / forum threads / jobs / products / stories | 1 / 0 / 0 / 0 / 1 / 1 | 0 |
| Pages | 69 | 0 |
| Notifications | 163,553 (121 MB, largest table) | 29,689 |
| Post types | post 24,077; profile picture 6,640; cover 847; trading signal 7 | |

## TRDC, rewards and wallets

| Measure | Value |
|---|---|
| Reward payouts, lifetime | 5,698 rows, 30,258 TRDC, 195 recipients |
| By type, lifetime (rows) | like_received 4,965; post_create 571; daily_login 116; first_post 16; welcome_back 8; others under 10 |
| To bot accounts, lifetime | 3,782 rows (66%), 9,077 TRDC (30%), 21 accounts |
| Last 30 days | 1,184 rows, 3,309 TRDC, 38 accounts |
| Last 30 days to bot accounts | 1,119 rows (94.5%), 2,686 TRDC (81.2%), 19 accounts |
| Last 30 days to real people | 65 rows, 623 TRDC, 19 accounts |
| Last 30 days by type | like_received 1,172 (2,813 TRDC); welcome_back 8; daily_login 2; first_post 1; post_create 1 |
| Rows with keys `instant_*` | 0 (the guards look for them) |
| Wallet total / largest wallet | 539,921 TRDC / 487,722 (90.3%); 207 accounts hold any balance |
| Wallet column type | `varchar(20)`; 39 PHP files write it |
| Payment records | PRO 291, RECEIVED/SENT 51 each, WALLET 21, TIP 14 each way, DONATE 10, Credits 6, TRDC_BOOST 1 |
| Withdrawals / deposits / stakes | 0 / 0 / 0 (withdrawals disabled) |
| TRDC price | about $0.000104 (GeckoTerminal, 2026-12-01) |
| Reward amounts configured | post 24, comment 24, daily login 24, like received 2.4, share 24 (per-day caps 10, 10, 1, 20, 5) |

## Traffic and server

| Measure | Value |
|---|---|
| Latest 100,000 requests: status 200 / 500 / 302 / 404 | 92,160 / 6,221 / 1,387 / 189 |
| 500 responses on `/{user}/family_list` | 6,198 of 6,221 |
| User agents | GPTBot 75,012; ClaudeBot 19,589; browsers about 5,000 |
| Server | 32 GB RAM, load 0.4, disk 13%, Redis 173 MB, PHP 8.3.37, MySQL 8.0.46 (`sql_mode = NO_ENGINE_SUBSTITUTION`), WoWonder 4.2.1 |
| PHP-FPM | `pm = ondemand`, `max_children = 4` |
| Guest page first byte | `/` 0.57 s; post 1.10 s; profile 1.43 s; terms 0.53 s |
| Background | cron every 5 minutes (about 15 jobs); pm2: bitchat-socket, tradex24-backend, tradex24-frontend, tradex24-ticker-keepalive, deposit-monitor (all online) |
| Backups | daily dump in `script_backups/` (27 MB, publicly downloadable until fixed); Hestia nightly full backup 10 GB |
| Database | 161 tables, all InnoDB; `Wo_Posts` has more than 60 indexes |

## Integrations configured (yes/no only)

Set: Google sign-in, Agora calls and live, web push, Android push, OpenAI, SMTP, Twilio SMS, reCAPTCHA, Giphy, FFmpeg, bank-transfer payments. Empty: Facebook, Twitter, LinkedIn, Discord sign-in keys, PayPal, Stripe, Coinpayments, all cloud storage, Yandex maps.

## Smoke test of public pages as a guest (2026-12-02)

57 URLs: 31 returned 200, 21 returned 302 (login-gated pages, expected), 4 returned 404 (`/site-pages`, `/404`, `/directory`, `/videos`), **1 returned 500** (`/{user}/family_list`). Slowest: `/p/Binan` 3.0 s, `/Blogs` 2.2 s, a followers page 1.9 s.

## Security findings on 2026-12-01 to 2026-12-02

| Finding | Status |
|---|---|
| `script_backups/auto_db_*.sql.gz` returned 200 to anyone | **Open (T01)**; only two requests ever, both the auditor's |
| Login, activation and reset codes truncated by a 32-character column | Fixed 2026-12-01 |
| Unusual-login check passed everyone (lookup refused HTTPS) | Fixed 2026-12-01 |
| AI error message leaked part of an API key | Fixed 2026-11-29 |
| Guard checks that never fire; rewards paid to bots | Open (T02) |
| `upload/.htaccess` uses `php_flag` (invalid under PHP-FPM) | Open (T01); verify the nginx rule |

## What this audit did not test

Anything behind a login in a browser (the audit had no member session); the Android app on a physical phone; calls, live video, push delivery and email for web push; payment gateways and the deposit monitor with real funds; the admin panel pages visually; behaviour in strict SQL mode. Items tagged **[U]** in the other chapters depend on these and must be proven on staging.

## Reproducing the key figures (read-only SQL)

```sql
-- Active members
SELECT COUNT(*) FROM Wo_Users WHERE lastseen > UNIX_TIMESTAMP()-604800;
-- Bot share of posts in 30 days
SELECT SUM(user_id IN (SELECT user_id FROM Wo_Bot_Accounts)) bots, COUNT(*) total
  FROM Wo_Posts WHERE time > UNIX_TIMESTAMP()-2592000;
-- Rewards to bots in 30 days
SELECT COUNT(*), ROUND(SUM(amount)) FROM Wo_TRDC_Rewards
  WHERE created_at > UNIX_TIMESTAMP()-2592000 AND user_id IN (SELECT user_id FROM Wo_Bot_Accounts);
-- Guard keys that never appear
SELECT COUNT(*) FROM Wo_TRDC_Rewards WHERE milestone_type LIKE 'instant_%';
-- Accounts clustered by IP
SELECT COUNT(*), SUM(c) FROM (SELECT COUNT(*) c FROM Wo_Users WHERE ip_address <> ''
  GROUP BY ip_address HAVING COUNT(*) > 3) t;
-- Throwaway domains
SELECT SUBSTRING_INDEX(email,'@',-1) d, COUNT(*) FROM Wo_Users GROUP BY d ORDER BY 2 DESC LIMIT 6;
-- Wallet concentration
SELECT MAX(wallet+0), SUM(wallet+0) FROM Wo_Users;
```
