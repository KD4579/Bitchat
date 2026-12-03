# 08. Testing and deployment plan that protects the live website

The live site works and has real accounts, balances and search rankings. The plan below makes every change **small, reversible and tested somewhere else first.** Today code is pulled straight onto the live server; this chapter ends that.

## Principles

1. **Nothing reaches production untested on staging.**
2. **Additive only.** New tables, new columns, new files, new flags. Old code keeps working with the new schema so a rollback never needs a database restore.
3. **Flags default off.** A feature is released dark, then opened to admins, then 5%, 25%, 100%.
4. **One change per release** for anything touching money, sign-in or core files.
5. **Every release has a written rollback** and a recent backup.

## Environments

| | Local | Staging | Production |
|---|---|---|---|
| Purpose | Write and lint | Test everything with realistic data | The real site |
| URL | developer machine | `staging.bitchat.social` (basic auth, `noindex`) | `bitchat.social` |
| Database | sanitised copy | sanitised nightly copy; MySQL `STRICT_ALL_TABLES` | live; non-strict (do not change without staging proof) |
| Mail | log only | mail sink (Mailpit) | real SMTP |
| Payments, chain | none | sandbox / testnet | live |
| Cron and Node | optional | same as production | live |

**Sanitising the copy:** emails become `user<ID>@example.invalid`; password hashes reset to a known test value; phone numbers and wallet addresses removed; every third-party key blank. Never copy production secrets (`config.php`, `nodejs/config.json`, API keys) to staging.

## Source control rules

- `main` equals production. No direct pushes: every change is a pull request from `bc/<card>-<slug>`.
- Turn on GitHub branch protection for `main` and a `CODEOWNERS` file that requires the owner's review for: `assets/includes/functions_one.php`, `functions_two.php`, `functions_three.php`, `assets/init.php`, `requests.php`, `index.php`, `cron-job.php`, `xhr/trdc_*`, `xhr/wallet*.php`, `sql/`, `.github/`, `nginx.conf`, `.htaccess`.
- The repository has two push targets (`Velentino007/Bitchat` and `KD4579/Bitchat`); keep both updated after merge, as today.
- Commit messages: `type(scope): what and why`; reference the card ID.

## Test layers

| Layer | What | Tool | When |
|---|---|---|---|
| 1. Static | `php -l`, `node --check`, forbidden patterns, SQL safety, line endings | CI script | every pull request |
| 2. Unit | Pure logic: ledger math, points, risk rules, cashtag parser, disposable check, label helpers | PHPUnit (single `phpunit.phar` in `tools/`; the project has no Composer) | every pull request |
| 3. Database integration | Real functions against the staging database, each test inside a transaction that is rolled back | PHP CLI scripts (same pattern used during the audit) | every pull request touching PHP data code |
| 4. Smoke | Public pages, key forms, forbidden URLs | `tools/smoke/smoke.sh` | staging after merge; production after deploy |
| 5. End-to-end | Sign-up and activation (via mail sink), login, reset, post, comment, boost, tip, nearby, app install page | Playwright (headless) | nightly on staging; before each release |
| 6. Security | Non-admin gets 403 on every admin handler; CSRF; rate limits; no secrets in responses | Scripted checks | before each release |
| 7. Performance | 5 key pages, 50 concurrent users | `ab` or k6 | before releases that touch queries |
| 8. Visual | Screenshots at 360 and 1366 px, dark mode, 12 key pages, compared to approved images | Headless Chrome | before each UI release |
| 9. Data | Ledger reconcile; reward emission versus pool | cron job and admin page | nightly in production |
| 10. Restore drill | Restore last night's backup to staging and run the smoke test | manual | monthly |

### CI forbidden patterns (fail the build)

```
bitchat\.live                         # dead domain
ip-api\.com                           # refuses HTTPS on the free plan
wallet *= *wallet                     # direct balance change (outside the ledger file)
fetchDataFromURL\("https://ip-api    # old lookup
random_bytes\(32\)[^;]*email_code    # tokens longer than the column once allowed
DROP (TABLE|COLUMN)|TRUNCATE          # in sql/ unless the file name ends _contract.sql
```
Also fail on: mixed line endings inside one file; a new `.php` file in `upload/`; a changed file under `assets/libraries/`, `themes/wowonder/` or `themes/sunshine/`.

## Smoke script (`tools/smoke/smoke.sh`)

```bash
#!/usr/bin/env bash
# usage: smoke.sh https://staging.bitchat.social   (also safe against production: read-only GETs)
B=${1:?base url}; fail=0
check() { code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$B$2"); \
  [[ " $1 " == *" $code "* ]] && echo "ok   $code $2" || { echo "FAIL $code $2 (want $1)"; fail=1; }; }
for p in / /welcome /register /forgot-password /contact-us /terms/about-us /terms/privacy-policy \
         /blogs /forum /search /hashtag/bitcoin /post/9581 /Mouhamed /p/Binan /read-blog/3083 \
         /robots.txt /sitemap.xml /manifest.json /get-app.html /sw.js; do check "200" "$p"; done
for t in followers following videos photos likes groups family_list mutual_friends; do check "200 302" "/Mouhamed/$t"; done   # guest profile sub-pages
for p in /groups /pages /jobs /events /explore /friends-nearby; do check "302" "$p"; done                                   # login-gated
for p in /config.php /nodejs/config.json /.git/config /script_backups/ /sql/001_feed_algorithm.sql /cron-job.php /upload/.htaccess; do \
  check "403 404" "$p"; done                                                                                              # must not be readable
check "200" "/requests.php?f=trdc_price" 2>/dev/null || true
exit $fail
```
Add checks for each new public page a card introduces. The script must pass before a release is called done.

## Release process (every deploy)

| Step | Who | Detail |
|---|---|---|
| 1 | Developer | Pull request green; reviewer approved; staging smoke and the card's tests passed |
| 2 | Owner | Approves the release and the rollback; picks a quiet hour (no Friday evening deploys) |
| 3 | Server admin | **Backup:** `mysqldump` of the database to `/root/pre-release-<tag>.sql.gz`; `git tag release-YYYYMMDD-N` |
| 4 | Server admin | `cd /home/KamalDave/web/bitchat.live/public_html && git pull origin main` |
| 5 | Server admin | Run new migrations (`php tools/migrate.php` once that exists, or the `sql/NNN` files by hand); each is idempotent |
| 6 | Server admin | `redis-cli -n 2 del bitchat:site_config`; restart `bitchat-socket` only if `nodejs/` changed (`pm2 restart bitchat-socket`) |
| 7 | Server admin | Run `smoke.sh https://bitchat.social`; check `system-health` |
| 8 | Owner and developer | Watch 5xx ratio, cron age, error log and the feature's metric for 30 minutes |
| 9 | Developer | Open the flag in stages (below); record the date |

### Flag rollout

Admins only for 24 hours, then 5%, 25%, 100% with at least 24 hours between steps and a metric check at each. Kill switch: set the flag to off in `feature-flags`; takes effect within a minute. For money features, run the shadow and pilot steps in chapter 6 first.

## Rollback runbook

| Situation | Action (fastest first) |
|---|---|
| Feature misbehaves | Turn its flag off (1 minute) |
| Rewards misbehave | `reward-epochs` kill switch; pause payouts; run ledger reconcile |
| Code defect | `git checkout <previous tag>` on the server; clear the Redis config key; smoke test. Because the schema is additive, old code still works |
| Whole site unstable | Set `maintenance_mode = 1` in config (shows the maintenance page), fix or roll back, then set 0 |
| Data corruption (rare) | Restore the pre-release dump to staging first, compare, then restore only the affected tables to production |
| Server problem | Hestia nightly backup (about 10 GB) is the last resort |

## Monitoring and alerts

| Signal | Source | Alert when |
|---|---|---|
| Availability | External uptime check on `/` and `/post/9581` every minute | down 2 minutes |
| 5xx ratio | nginx log summary | over 1% for 5 minutes |
| Cron heartbeat | `bc_cron_last_run` | older than 15 minutes |
| PHP-FPM saturation | FPM log `max_children reached` | any |
| Disk, memory | server | disk over 80% |
| Email | bounce rate per campaign | over 2% (existing auto-pause) |
| Ledger | nightly reconcile | any difference |
| Reward emission | epoch page | over 80% of pool before epoch end |
| Withdrawals | queue size and amount | above daily limit |

Send alerts to email and a Telegram chat; one named person on call each week.

## Incident response

1. Stop the harm: flag off, reward kill switch, maintenance mode.
2. Preserve evidence: copy logs and the affected rows before changing anything.
3. Roll back or fix forward; smoke test.
4. Tell affected members plainly and promptly.
5. Within 48 hours write a short note: what happened, how it was found, what prevents a repeat.

## Backups and restore

- Database: daily dump **outside the web root** (T01), 14 days kept, plus the Hestia nightly full backup.
- Off-server copy: nightly upload to object storage with a different provider; encrypted.
- Restore drill monthly (layer 10). A backup that has not been restored is not a backup.
- Never place dumps, `.env`, keys or exports under the web root.

## Security hygiene

Secrets only on the server (never in git); separate staging credentials; two-factor sign-in for every admin account; database user for the site gets only the privileges it needs (plus `TRIGGER` for the wallet audit trigger); review third-party code before updating; keep PHP and MySQL patched; review nginx security rules after any new Hestia web domain (the custom include does not carry over to new domains).

## Definition of done for a release

All test layers relevant to the card passed; smoke green on staging and production; flag at the intended stage; rollback verified; monitoring watched for 30 minutes; owner informed; this folder updated if behaviour or schema changed.
