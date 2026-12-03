# 03. Database and PHP file changes

Read [AGENTS.md](../../AGENTS.md) first. This chapter lists exactly what is added or changed so a developer never has to guess.

## Rules for every change

1. **Migrations live in `sql/NNN_name.sql`**, numbered after the last one (`012_widen_email_code.sql`, so start at **013**). Every file must be safe to run twice (`CREATE TABLE IF NOT EXISTS`, checked `ALTER`).
2. **Expand, migrate, contract.** Release 1 adds columns and tables and writes to both old and new. Release 2 switches reads. Release 3 (weeks later) removes the old path. Nothing is dropped or narrowed in the same release it is replaced.
3. **Match existing types.** `Wo_Users.user_id`, `Wo_Posts.id` and `post_id` are signed `INT`. Use `INT` for user and post references (no foreign keys, as in the rest of WoWonder).
4. **Money is `DECIMAL(20,4)`**, never float, never `varchar`.
5. **Add table constants** to `assets/includes/tabels.php` (`T_BC_*`). Use the constant in code, not the literal name.
6. **Do not add indexes to `Wo_Posts`.** It already has more than 60 (`SHOW INDEX FROM Wo_Posts`); extra ones slow every write. One composite index is allowed where stated.
7. **MySQL runs non-strict** (`sql_mode = NO_ENGINE_SUBSTITUTION`), so too-long values are silently cut. That is how the login-code bug happened. Test every migration and every new write path on staging with `STRICT_ALL_TABLES` enabled.
8. After changing `Wo_Config` directly in SQL, delete the cached copy: `redis-cli -n 2 del bitchat:site_config`.

## New tables

### 013_ledger.sql: single source of truth for TRDC

```sql
CREATE TABLE IF NOT EXISTS Wo_TRDC_Ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  txn_id BIGINT UNSIGNED NOT NULL,                 -- groups the legs of one movement; legs sum to 0
  account_type ENUM('user','treasury','pool','fees','escrow','opening') NOT NULL DEFAULT 'user',
  user_id INT NULL,                                -- set when account_type = 'user'
  amount DECIMAL(20,4) NOT NULL,                   -- signed: credit +, debit -
  status ENUM('pending','available','reversed') NOT NULL DEFAULT 'available',
  available_at INT NULL,                           -- when a pending entry may be released
  entry_type VARCHAR(40) NOT NULL,                 -- reward_epoch, tip, boost, bounty, deposit, withdrawal, adjustment...
  ref_type VARCHAR(30) NULL,
  ref_id BIGINT NULL,
  idempotency_key VARCHAR(100) NOT NULL,           -- same key can never post twice
  meta JSON NULL,
  created_at INT NOT NULL,
  UNIQUE KEY uq_idem (idempotency_key, account_type, user_id),
  KEY idx_user_status (user_id, status),
  KEY idx_txn (txn_id),
  KEY idx_type_time (entry_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Wo_Wallet_Audit (        -- shadow log filled by a trigger (see "Shadow mode")
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  old_balance VARCHAR(20) NOT NULL,
  new_balance VARCHAR(20) NOT NULL,
  delta DECIMAL(20,4) NOT NULL,
  changed_at INT NOT NULL,
  KEY idx_user_time (user_id, changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Shadow mode.** 39 PHP files change `Wo_Users.wallet` today (list at the end of this chapter). Do not rewrite them first. Add a `BEFORE UPDATE` trigger on `Wo_Users` that writes a row to `Wo_Wallet_Audit` whenever `wallet` changes. This logs every writer with no code change [U: confirm the database user has the `TRIGGER` privilege]. After two weeks of data the team knows which writers matter and migrates them one by one to `Bc_Ledger_Post()`.

**Opening balances.** One `opening_balance` entry per user with `wallet > 0` (207 users, 539,921 TRDC), offset against the `opening` account. A reconcile job must show `SUM(ledger available) = SUM(wallet)` before any writer is migrated.

### 014_risk_and_devices.sql: identity and fraud signals

```sql
CREATE TABLE IF NOT EXISTS Wo_Devices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  device_hash CHAR(64) NOT NULL,                   -- salted SHA-256 of a first-party random ID (cookie + localStorage)
  user_id INT NOT NULL,
  first_seen INT NOT NULL, last_seen INT NOT NULL,
  last_ip VARBINARY(16) NULL, ua_hash CHAR(32) NULL,
  UNIQUE KEY uq_dev_user (device_hash, user_id),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Wo_Engagement_Events (   -- needed: Wo_Reactions has NO timestamp column
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id INT NOT NULL, target_user_id INT NOT NULL, post_id INT NULL,
  event_type VARCHAR(20) NOT NULL,                 -- reaction, comment, share, follow, view_qualified
  device_hash CHAR(64) NULL, ip VARBINARY(16) NULL,
  created_at INT NOT NULL,
  KEY idx_actor_time (actor_id, created_at),
  KEY idx_target_time (target_user_id, created_at),
  KEY idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Wo_Fraud_Events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  rule_key VARCHAR(50) NOT NULL,                   -- e.g. signup_disposable, reaction_ring, shared_device
  severity TINYINT NOT NULL,                       -- 1 low, 2 medium, 3 high
  score_delta SMALLINT NOT NULL,
  evidence JSON NULL,
  status ENUM('open','confirmed','dismissed') NOT NULL DEFAULT 'open',
  created_at INT NOT NULL, reviewed_by INT NULL, reviewed_at INT NULL,
  KEY idx_user (user_id), KEY idx_status_time (status, created_at), KEY idx_rule (rule_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Wo_Risk_Scores (
  user_id INT NOT NULL PRIMARY KEY,
  score SMALLINT NOT NULL DEFAULT 0,               -- 0 clean to 100 certain abuse
  tier TINYINT NOT NULL DEFAULT 0,                 -- trust tier 0..3 (see chapter 6)
  flags JSON NULL, updated_at INT NOT NULL,
  KEY idx_score (score), KEY idx_tier (tier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Also: `ALTER TABLE Wo_Users ADD COLUMN bc_trust_tier TINYINT NOT NULL DEFAULT 0, ADD COLUMN bc_risk_score SMALLINT NOT NULL DEFAULT 0, ADD COLUMN bc_signup_device CHAR(64) NULL, ADD COLUMN bc_verified_at INT NULL;` (guard each with an `information_schema` check).

**Privacy:** the device ID is a random first-party identifier, not browser fingerprinting. Hash it with a server-side salt, keep it 180 days, and say so in the privacy policy.

### 015_reward_points_epochs.sql

```sql
CREATE TABLE IF NOT EXISTS Wo_Reward_Epochs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  starts_at INT NOT NULL, ends_at INT NOT NULL,
  status ENUM('open','closing','review','paid','cancelled') NOT NULL DEFAULT 'open',
  pool_amount DECIMAL(20,4) NOT NULL, per_user_cap_pct DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  total_points DECIMAL(20,4) NULL, paid_amount DECIMAL(20,4) NULL,
  created_at INT NOT NULL, closed_at INT NULL,
  KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Wo_Reward_Points (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  epoch_id INT UNSIGNED NOT NULL, user_id INT NOT NULL,
  action_key VARCHAR(40) NOT NULL,                 -- post_quality, answer_accepted, helpful_comment, referral_activated...
  points DECIMAL(12,4) NOT NULL, trust_weight DECIMAL(5,4) NOT NULL DEFAULT 1,
  source_user_id INT NULL, post_id INT NULL,
  status ENUM('counted','held','rejected') NOT NULL DEFAULT 'counted',
  reason VARCHAR(60) NULL, created_at INT NOT NULL,
  UNIQUE KEY uq_point (epoch_id, user_id, action_key, post_id, source_user_id),
  KEY idx_epoch_user (epoch_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

`Wo_TRDC_Rewards` and `Wo_Rewards_Config` stay as they are (read-only history); the new engine does not write to them.

### 016 to 020 (shorter)

| Migration | Tables and columns | Used by |
|---|---|---|
| `016_topics.sql` | `Wo_Topics(id, slug, name, type ENUM('topic','asset'), parent_id, active)`, `Wo_User_Topics(user_id, topic_id, source ENUM('chosen','inferred'), weight)`, `Wo_Post_Topics(post_id, topic_id)` | C1, B1 |
| `017_creator.sql` | `Wo_Creator_Profiles(user_id PK, headline, topics JSON, links JSON, tier, status ENUM('applied','active','paused'), approved_by, approved_at)` | A1 |
| `018_analysis_predictions.sql` | `ALTER Wo_Posts ADD bc_kind VARCHAR(20) NULL` plus one index `(bc_kind, time)`; `Wo_Predictions(id, post_id, user_id, asset, direction, target_price DECIMAL(24,8), created_price DECIMAL(24,8), horizon_at, status ENUM('open','hit','miss','void'), resolved_at, resolved_price)` | B2, B3 |
| `019_bounties.sql` | `Wo_Bounties(id, thread_id, asker_id, amount DECIMAL(20,4), status ENUM('open','awarded','refunded'), winner_reply_id, expires_at, created_at)` | B4 |
| `020_reputation.sql` | `Wo_Reputation(user_id PK, score, level, components JSON, updated_at)` | D3 |

Feature flags need no table: store JSON in `Wo_Config` key `bc_flags`, e.g. `{"topics":{"on":1,"pct":10},"studio":{"on":0}}`.

## Changes to existing tables

| Table | Change | Release |
|---|---|---|
| `Wo_Users` | add four `bc_*` columns (above) | 1 |
| `Wo_Users.wallet` | stays `varchar(20)` as a cached display value; written only by the ledger service. Converting it to `DECIMAL(20,4)` is the **contract** step, after 4 weeks of clean reconcile | 3 |
| `Wo_Posts` | add `bc_kind` only | 2 |
| `Wo_Payment_Transactions.amount` | already widened to `DECIMAL(20,4)` on 2026-12-01 | done |
| `Wo_Notifications` (121 MB) | no schema change; add a pruning job (delete read items older than 90 days, all older than 180) | 1 |
| `Wo_TRDC_Rewards` | none (frozen as history) | n/a |

## PHP files: where code goes

New code lives in **new files**, loaded from `assets/init.php` after line 57 (after `functions_admin_log.php`). Name everything with the `Bc_` prefix.

| New file | Contents |
|---|---|
| `assets/includes/functions_bc_ledger.php` | `Bc_Ledger_Post()`, `Bc_Ledger_Balance()`, `Bc_Ledger_Reconcile()`, escrow helpers |
| `assets/includes/functions_bc_risk.php` | `Bc_Device_Register()`, `Bc_Risk_Event()`, `Bc_Risk_Score()`, `Bc_Risk_Tier()` |
| `assets/includes/functions_bc_rewards.php` | `Bc_Points_Add()`, `Bc_Epoch_Close()`, `Bc_Epoch_Pay()`, emission breakers |
| `assets/includes/functions_bc_topics.php` | topic CRUD, user topics, starter-follow suggestions, topic feed filter |
| `assets/includes/functions_bc_creator.php` | profile, application, studio statistics |
| `assets/includes/functions_bc_invest.php` | cashtag parser, analysis renderer, prediction resolver, disclaimers |
| `assets/includes/functions_bc_flags.php` | `Bc_Flag($name, $userId)` with percent rollout |
| `xhr/bc_*.php` | one handler per feature (`bc_onboarding.php`, `bc_creator.php`, `bc_bounty.php`...) |
| `sources/bc_*.php` and `themes/wondertag/layout/bc_*/content.phtml` | new pages |
| `themes/wondertag/custom/js/bc-*.js` | one script per feature; load in `container.phtml` with the existing `bc_v()` cache-busting helper |

### Small marked hooks in core files (allowed, keep to a few lines each)

Mark each with a comment `// BC: <card id>` so reviewers can find them.

| Core file and function | Hook | Card |
|---|---|---|
| `functions_one.php` `Wo_RegisterUser()` (about line 850) | call `Bc_Risk_SignupCheck($registration_data)` before the insert | T05 |
| `functions_one.php` `Wo_AddReactions()` (about line 7500) | replace the `Wo_TriggerReward('like_received', ...)` call with `Bc_Engagement_Record(...)` | T02, T08 |
| `functions_one.php` `Wo_RegisterPost()` (about line 5834) | remove the ghost-reaction queue call; add `Bc_Topics_TagPost()` | T02, T09 |
| `xhr/posts.php` comment insert (about line 1712) | replace `Wo_TriggerReward('comment_create')` with `Bc_Engagement_Record(...)` | T08 |
| `xhr/register.php`, `xhr/google_login.php` | record the device ID after sign-up | T05 |
| `assets/includes/functions_reward_engine.php` | `Wo_TriggerReward()` becomes a thin wrapper that returns `false` once the flag `new_rewards` is on | T08 |

### Wallet writers to migrate (39 files, found by search)

Priority 1 (TRDC value): `functions_reward_engine.php`, `functions_trdc_rewards.php`, `xhr/trdc_tip_post.php`, `xhr/trdc_boost_post.php`, `xhr/trdc_withdrawal.php`, `xhr/staking.php`, `xhr/trading_bot_dashboard.php`, `xhr/wallet.php`, `xhr/pay_using_wallet.php`, `xhr/update_general_settings.php`, `functions_three.php`, `functions_two.php`, `cron-job.php`.
Priority 2 (legacy WoWonder payments, mostly unused): the payment gateway files in `xhr/` and `api/v2/endpoints/` (`stripe`, `braintree`, `coinpayments`, `fluttewave`, `iyzipay`, `ngenius`, `aamarpay`, `fortumo`, `yoomoney`, `checkout`, `market`, `wallet`), `xhr/admin_setting.php`, `xhr/products.php`.
The trigger in "Shadow mode" covers all of them until each is migrated.

## Never edit

`assets/libraries/`, `admin-panel/vendors/`, `themes/wowonder/`, `themes/sunshine/`, `nodejs/models/` (generated), `nodejs/node_modules/`, `config.php`, `nodejs/config.json`, `.user.ini`, `upload/`, `cache/`, `script_backups/`, `.htaccess` and `nginx.conf` (server administrators only). `functions_one.php`, `functions_two.php`, `functions_three.php` take **hooks only**.
