# Bitchat Blueprint: audit and implementation plan

Snapshot date: **2026-12-02**. Evidence comes from the live database (read-only), the live server logs, the code in this repository, and tests run against the live site during the audit. Nothing in this folder changes the running site.

## The vision this plan serves

> Bitchat is not another place to share posts. It is a place where **creators build audiences**, **investors exchange knowledge**, **communities grow**, and **genuine participation has economic value**.

Every item in this plan is justified against that sentence. If it does not help one of those four things, it is out of scope.

## How to read this folder

| File | Question it answers |
|---|---|
| [01-audit-existing-features.md](01-audit-existing-features.md) | For each existing feature: keep, improve, fix, hide or retire? |
| [02-new-features.md](02-new-features.md) | What new features to build or integrate, in what order? |
| [03-database-and-files.md](03-database-and-files.md) | Exactly which tables, columns and PHP files change? |
| [04-admin-panel.md](04-admin-panel.md) | Which admin pages are added or modified? |
| [05-ui-mobile.md](05-ui-mobile.md) | What changes in the interface, mobile web and the app? |
| [06-trdc-rewards-antifraud.md](06-trdc-rewards-antifraud.md) | How rewards and anti-fraud must work before TRDC has real value |
| [07-codex-instructions.md](07-codex-instructions.md) | Task cards a developer or Codex can execute one at a time |
| [08-testing-deployment.md](08-testing-deployment.md) | How to ship without breaking the live website |
| [appendix-evidence.md](appendix-evidence.md) | The raw numbers behind every claim |

The repository root also gets an [AGENTS.md](../../AGENTS.md): the short rule sheet Codex reads before touching anything.

**Evidence tags used everywhere:** **[T]** tested on the live site during the audit, **[D]** read from live data, **[C]** read from code, **[U]** not verified, must be tested on staging first.

**Verdicts:** **KEEP** (works, do not touch), **IMPROVE** (works, upgrade), **FIX** (broken or unsafe), **HIDE** (switch off or remove from navigation until it has a purpose), **RETIRE** (remove).

## The platform in ten numbers

| # | Fact | Source |
|---|---|---|
| 1 | 28,146 accounts, but only **21 seen in the last 7 days** (0.07%) and 48 in 90 days | [D] |
| 2 | In 30 days: 1,342 posts, **1,339 (99.8%) from bot accounts**; 21 distinct posters; **1 commenter, 3 comments** | [D] |
| 3 | Groups 1, events 0, forum threads 0, jobs 0, products 1, stories 1: the many modules are empty | [D] |
| 4 | At least **5,692 accounts use 5 throwaway email domains**; **6,736 accounts share just 100 IP addresses** | [D] |
| 5 | In 30 days TRDC rewards paid 1,184 times; **94.5% of payouts went to bot accounts** (81% of the TRDC) | [D] |
| 6 | The reward guards look for key names that no longer exist, so several anti-abuse checks never fire | [C][D] |
| 7 | All TRDC ever rewarded is 30,258 (about $3 at today's price). One wallet holds 90% of all balances | [D] |
| 8 | In the latest 100,000 requests, **GPTBot and ClaudeBot made 94.6%**; real visitors are a rounding error | [D] |
| 9 | **6.2% of requests returned HTTP 500**, almost all from one guest-visible profile page (PHP 8 crash) | [T] |
| 10 | The server is idle: 32 GB RAM, load 0.4, 13% disk. Capacity is not the problem | [D] |

## What the audit concludes

1. **The product has plenty of features and almost no people.** Adding modules will not create a community. The next work is acquisition quality, onboarding, creator tools and retention, in that order.
2. **The TRDC reward engine mostly pays bots and cannot be opened to withdrawals as it is.** It mints tokens per action, has no budget, no ledger and weak guards. Chapter 6 replaces it with a budgeted, quality-weighted, fraud-checked design. Withdrawals stay off until that exists.
3. **The platform is stable but carries old-code risk.** It is a PHP 7-era codebase running on PHP 8.3 with non-strict MySQL. Two faults of that kind were found in the last week: login, activation and reset codes silently truncated (fixed 2026-12-01) and a profile page crashing for guests (still open, card T03). Expect more of the same family; chapter 8 adds the safety net.
4. **One security hole needs action today** (see P0-1 below).

## Priorities

### P0: this week, before any feature work

| ID | Item | Owner |
|---|---|---|
| P0-1 | **Daily database backups are downloadable by anyone who knows the filename.** `https://bitchat.social/script_backups/auto_db_YYYY-MM-DD_HHMMSS.sql.gz` returned HTTP 200 on 2026-12-01 [T]. The only two requests ever made for it were the auditor's own, so nothing has leaked. Block it in nginx and move backups out of the web root (card T01) | Server admin |
| P0-2 | Stop paying rewards to bots and ghost accounts; repair guard key names (card T02) | Developer |
| P0-3 | Fix the profile crash for guests (`/{user}/family_list`) and sweep for the same bug class (card T03) | Developer |
| P0-4 | Decide the AI-crawler policy and rate-limit it (card T04) | Owner + server admin |
| P0-5 | Create a staging copy and CI checks before more code ships (card T00) | Developer |
| P0-6 | Switch off sign-in flags that have no keys (Facebook, Twitter, LinkedIn, Discord) | Admin |

### Roadmap

| Phase | Weeks | Theme | Exit gate |
|---|---|---|---|
| 0 | this week | Safety and hygiene (P0 above) | All P0 done; staging and CI live |
| 1 | 1 to 4 | **Foundations**: ledger, risk score, device ID, sign-up friction, topics and onboarding, human/bot labelling | Ledger reconciles to the cent for 7 days; fake sign-ups down by 90% |
| 2 | 5 to 10 | **Creators and knowledge**: creator profile and studio, cashtags, analysis posts, Q&A bounties, reputation, reward points in shadow mode | 100 real creators onboarded; shadow payouts match expectations |
| 3 | 11 to 16 | **Economy**: epoch payouts live (limited), subscriptions, live AMAs, Play Store, withdrawal pilot | Fraud review queue under 24h; emission within budget 4 weeks running |

Success is measured by people, not features: weekly active members, share of posts by humans, creators with 100+ followers, questions answered, share of rewards paid to verified humans (target 100%).

## Golden rules (full list in AGENTS.md)

1. **Do not change what works.** Anything marked KEEP is read-only unless a task card says otherwise.
2. **Edit only the live theme `themes/wondertag`.** The `wowonder` and `sunshine` themes are inactive dead weight.
3. **New code goes in new files** (`assets/includes/functions_bc_*.php`, `xhr/bc_*.php`, `sql/NNN_*.sql`). Core WoWonder files get small marked hooks only.
4. **Every database change is additive** (expand, migrate, contract). Nothing is dropped or narrowed without a backup and a second release.
5. **Every new feature ships behind a flag, defaulting to off**, and is tested on staging first.
6. **TRDC balances move only through the ledger service.** No direct `wallet = wallet + x` anywhere else.
7. **Preserve each file's line endings** (some files use Windows CRLF; converting them rewrites the whole file in git).
