# 04. Admin panel modifications

The admin panel (`admin-panel/`, 136 pages) is the owner's control room. Today it has settings for almost everything but **no view of risk, no reward budget, no ledger and no review queue**. This chapter adds those, and trims what misleads.

## How an admin page is added here (pattern to copy)

1. Create `admin-panel/pages/<slug>/content.phtml` (copy `trdc-rewards` as the model).
2. Register the slug in the page list in `admin-panel/autoload.php` (the array near line 86) and add a menu item in the same file (the "Bitchat" menu group near line 1349).
3. Saving goes through an AJAX handler `xhr/<name>.php`, dispatched by `requests.php`. **Every admin handler must begin with `if (!Wo_IsAdmin()) { return 403 }`** (copy the first lines of `xhr/trdc_rewards.php`).
4. Read and write settings with `Wo_SaveConfig()`; it clears the cache. Log sensitive actions with the admin activity log (`functions_admin_log.php`).
5. Keep the visual style of the existing Bitchat pages; no new admin framework.

## New pages

| Slug | Purpose | Key content | Phase |
|---|---|---|---|
| `trdc-ledger` | See every TRDC movement | Search by user, type, date; totals; reconcile status (ledger sum versus wallet sum); export CSV | 1 |
| `reward-epochs` | Run the weekly reward cycle | Create epoch and pool, live points, preview payouts, approve, release; emission versus budget chart; kill switch | 2 |
| `fraud-console` | Review risky activity | Queue of open fraud events by severity; user card with devices, IPs, linked accounts, recent engagement graph; actions: dismiss, reduce weight, hold, freeze, ban, claw back | 1 |
| `risk-users` | Find clusters | Accounts per device and per IP, disposable-domain list, sign-up bursts, trust tier distribution | 1 |
| `creator-program` | Run creator applications | Queue, approve or reject with reason, tier changes, creator list with stats | 2 |
| `topics-communities` | Manage the taxonomy | Topics, starter-follow lists, seeded communities, community prompts | 1 |
| `moderation-queue` | One inbox for reports | Reports, flagged investment posts, bot posts; bulk actions; appeals | 2 |
| `feature-flags` | Safe rollouts | List of `bc_flags`, on/off, percent, admin-only; audit trail | 0 |
| `system-health` | Spot trouble early | Cron last-run times, error rate, 5xx ratio, FPM saturation, notification and email queue sizes, reward emission today, ledger reconcile status | 1 |

## Existing pages to modify

| Page | Change | Why |
|---|---|---|
| `trdc-rewards` | Replace per-action amounts with: points per action, weekly pool, per-user cap percent, minimum trust tier, hold days. Mark the old "instant" settings read-only | Chapter 6 |
| `trdc-withdrawals` | Add a risk panel per request (trust tier, devices, linked accounts, account age, last 7-day earnings); require approval above a threshold; show hot-wallet balance | Prevent drain |
| `manage-users` | Add columns: trust tier, risk score, devices count; actions: freeze rewards, clawback; flag "Bot" and "Fake" clearly | Day-to-day control |
| `growth-intelligence` | Add retention cohorts (day-1, day-7, day-30) and active members by topic | Measure the vision |
| `news-bots` | Per-bot daily cap, "Bot" label toggle, global cap on the share of feed from bots | Fix the 99.8% bot share |
| `ghost-activity` | Rename to "Seed activity (retiring)"; add a warning; disable by default; remove after phase 1 | Rewards were paid on ghost reactions |
| `send_email` and campaigns | Show bounce rate and warm-up cap; block sending to a segment with a disposable domain; show audience size by activity | Protect deliverability |
| `site-features` / navigation | One screen to hide empty modules (events, jobs, movies, games, offers, marketplace, funding, nearby shops) from menus | Reduce surface |
| `manage-reports` | Add categories: spam, scam, investment misinformation, impersonation | B8 |
| `system_status` | Show PHP version, MySQL `sql_mode`, disk, Redis, the pm2 process list | Visibility |
| `social-login` | Turn off providers without keys; show a red "not configured" tag | Remove dead buttons |

## Permissions

WoWonder admin has two levels (admin and moderator, `manage-permissions`). Add a third concept in the new pages: **read-only reviewer** who can see the fraud console but not approve payouts. Approval of any payout above the configured threshold needs a second admin (two-person rule), recorded in the admin log.

## Acceptance for any admin change

Works on a phone-width screen; every action asks for confirmation when it moves money or bans; every action writes to the admin log; page loads in under 2 seconds with 100,000 ledger rows (use pagination and indexes, never `SELECT *` over the ledger).
