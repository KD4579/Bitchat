# AGENTS.md: rules for Codex and developers

Bitchat is a live social platform built on WoWonder 4.2.1 (PHP, MySQL, Redis, Node.js). It has real members, balances and search rankings. **The goal of these rules is to stop anyone from breaking what already works.** `CLAUDE.md` describes the architecture; the plan of work is in `docs/blueprint/` (start with `README.md`, then the card you were given in `07-codex-instructions.md`).

## Hard rules

1. Work only on the card you were assigned. No refactors, renames, reformatting or "while I'm here" fixes.
2. Edit only the live theme `themes/wondertag`. Never touch `themes/wowonder` or `themes/sunshine`.
3. New code goes in **new files**: `assets/includes/functions_bc_*.php`, `xhr/bc_*.php`, `sources/bc_*.php`, `themes/wondertag/layout/bc_*/`, `themes/wondertag/custom/js/bc-*.js`, `sql/NNN_*.sql`. Name functions `Bc_*`, config keys `bc_*`, tables `Wo_*` with a constant in `assets/includes/tabels.php`.
4. Core files `assets/includes/functions_one.php`, `functions_two.php`, `functions_three.php`, `assets/init.php`, `requests.php`, `index.php`, `cron-job.php` accept only small hooks named in the card, each marked `// BC: <card id>`.
5. Never edit: `assets/libraries/`, `admin-panel/vendors/`, `nodejs/models/`, `nodejs/node_modules/`, `upload/`, `cache/`, `script_backups/`, `config.php`, `nodejs/config.json`, `.user.ini`, `.htaccess`, `nginx.conf`.
6. **Database changes are additive** and idempotent, in a numbered file in `sql/` (next free number is **013**). Never `DROP`, `TRUNCATE`, narrow a column or rename in the same release as the replacement. Money is `DECIMAL(20,4)`. Use the table constant, not the literal name.
7. **TRDC balances change only through `Bc_Ledger_Post()`** once it exists. Do not write `wallet = wallet + x` anywhere new.
8. Every new feature is behind `Bc_Flag('name')`, **default off**.
9. Do not deploy, do not touch the live server, do not run migrations or scripts against production. Deployment is a separate, owner-approved step (`docs/blueprint/08-testing-deployment.md`).
10. Never commit secrets, dumps, `.env`, keys or exports. Never place files with sensitive data under the web root.

## Pitfalls that have already caused outages here

- **Line endings differ per file.** `functions_one.php`, `functions_general.php`, `xhr/save_user_location.php` and many others use Windows CRLF; others use LF. Check with `grep -c $'\r' <file>` before editing and keep the same endings. Converting a file turns the whole file into one giant diff.
- **MySQL is non-strict.** Too-long values are silently cut. `Wo_Users.email_code` was 32 characters while tokens were 64, so reset, activation and login codes could never match. Test on staging with `STRICT_ALL_TABLES`.
- **PHP 8.3 on PHP 7-era code.** `count(false)` and similar are fatal errors. Always guard values from `Wo_Get*()` functions with `is_array()` before `count()` or `foreach`, especially for logged-out visitors.
- **Config is cached.** After changing `Wo_Config` in SQL, run `redis-cli -n 2 del bitchat:site_config`. `Wo_SaveConfig()` does this itself.
- **Cached users.** `Wo_UserData()` is cached; after updating a user row call `cache($user_id, 'users', 'delete')` or read the value straight from SQL.
- **`ip-api.com` refuses HTTPS** on its free plan; do not use it. The site uses GeoJS for IP location.
- **New Hestia web domains do not inherit** the custom nginx security include.
- **Wo_Reactions has no timestamp**, and `Wo_Posts` already has more than 60 indexes: do not add more.

## Conventions

- PHP: follow the style of the file you edit; use `Wo_Secure()` on input and prepared or escaped SQL; JSON endpoints return `header("Content-type: application/json")` then `exit`.
- AJAX handlers live in `xhr/<name>.php`; the file name is the `f` parameter. Check `$wo['loggedin']` and `Wo_CheckMainSession($hash_id)` for anything that changes data. **Admin handlers begin with `if (!Wo_IsAdmin()) { 403 }`.**
- Admin pages: `admin-panel/pages/<slug>/content.phtml`, registered in `admin-panel/autoload.php` (see `docs/blueprint/04-admin-panel.md`).
- CSS: only in `themes/wondertag/custom/css/bc-ui.css`, each rule scoped `html.bcx:not(#_bcx1):not(#_bcx2) ...`, using the `--bcx-*` tokens. Test at 360 and 1366 px, dark and light.
- JS: one `bc-*.js` file per feature; add it in `container.phtml` using `bc_v()` for cache busting (the server sets `expires max` on static files).
- Language: English first, no sentences built from fragments.

## Checks to run before opening a pull request

```
for f in $(git diff --name-only main -- '*.php' '*.phtml'); do php -l "$f"; done
for f in $(git diff --name-only main -- '*.js'); do node --check "$f"; done
grep -rnE 'bitchat\.live|ip-api\.com' $(git diff --name-only main)      # must print nothing
git diff main -- sql/ | grep -iE 'DROP (TABLE|COLUMN)|TRUNCATE'          # must print nothing
tools/smoke/smoke.sh https://staging.bitchat.social                       # once staging exists
```

## Where things are

| Need | Look in |
|---|---|
| Page controllers / templates | `sources/`, `themes/wondertag/layout/<page>/content.phtml` |
| AJAX handlers | `xhr/` (295 files), routed by `requests.php` |
| Core functions | `assets/includes/functions_*.php` (36,500 lines) |
| TRDC rewards today | `functions_reward_engine.php`, `functions_reward_guards.php`, `functions_trdc_rewards.php`; boost in `xhr/trdc_boost_post.php` |
| Feed ranking | `assets/includes/functions_feed.php` |
| Real-time chat and calls | `nodejs/` (pm2 process `bitchat-socket`) |
| Email campaigns | `assets/includes/functions_mail_campaigns.php`, `assets/email-campaigns/` |
| Android app | outside this repository (`/Users/KD/Desktop/Bitchat/bitchat-android`); web side in `themes/wondertag/custom/js/footer.js` (`window.BC_APK`) |
| Sitemap generator | `tools/sitemap/generate_sitemap.php` |
| Migrations | `sql/` |

## When in doubt

Stop and ask. A paused task costs a day; a broken live site costs members' trust and money.
