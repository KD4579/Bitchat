# 06. TRDC reward and anti-fraud architecture

**Goal:** genuine participation earns TRDC; fake participation earns nothing and is cheap to detect and reverse. Rewards must be *funded* (a budget), *earned by other humans' attention* (not by self-actions), *delayed* (so fraud can be caught), and *recorded* (a ledger that always reconciles).

## 1. What exists today and what the data shows

| Area | Today | Problem (evidence) |
|---|---|---|
| Engine | `Wo_TriggerReward()` pays a fixed amount per action: post 24, comment 24, daily login 24, like received 2.4, share 24, plus one-time "first" bonuses [C][D] | Tokens are created per action with **no budget and no total cap** |
| Who got paid (30 days) | 1,184 payouts; **1,119 (94.5%) to 19 bot accounts**, 65 to real people; 1,172 of 1,184 were "like received" [D] | The system rewards fake engagement on bot posts (ghost reactions are enabled, up to 100 an hour) |
| Lifetime | 5,698 payouts, 30,258 TRDC (about $3); 87% of rows are "like received"; 66% of rows went to bots [D] | Almost no value reached humans |
| Guards | Daily cap, duplicate-text and comment-cooldown checks in `functions_reward_guards.php` look for keys `instant_post` and `instant_comment` [C]; **zero rows with those keys exist** [D] | Those checks never fire. Only the engine's own `max_per_day` applies |
| "Like received" farming | 0 minimum account age, up to 20 a day, no check on who reacted [C][D] | Cheap to farm with throwaway accounts |
| Sybil base | 5,692+ accounts on 5 throwaway domains; 6,736 accounts on 100 IPs (more than 3 per IP) [D] | The raw material for farming exists today |
| Wallet | `varchar(20)` on the user row, changed by direct SQL in 39 files; no history except the rewards and payments tables [C] | No audit trail, rounding risk, no safe way to reverse |
| Concentration | One wallet holds 487,722 of 539,921 TRDC (90%); 207 users hold any balance [D] | Treasury and user balances are mixed |
| Withdrawals | Disabled; limits already configured (min 100, max 50,000, fee 2%, daily 100,000, 24h cooldown) [D] | Keep disabled until sections 3 to 6 are live |

The worst case if withdrawals were opened today: every one of the 6,736 clustered accounts could earn up to about 670 TRDC a day under current caps (240 for posts, 240 for comments, 120 for shares, 48 for likes, 24 for login). That is a theoretical ceiling, but the point stands: **nothing limits total emission.**

## 2. Design principles

1. **Budget before payout.** A fixed pool per week; the sum of payouts can never exceed it.
2. **Earn from others, not from yourself.** Value comes from distinct, trusted people reacting, replying, saving or following. Self-actions earn nothing.
3. **Quality over volume.** Ten replies from one friend are worth less than three from strangers.
4. **Delay, then release.** Rewards sit *pending* for 7 days; fraud found in that window cancels them.
5. **One ledger.** Every movement of TRDC is a ledger row. Balances are derived, never edited.
6. **Instant feedback, slow money.** Users still see "+points" immediately (the existing toast keeps working); tokens move after review.
7. **Humans in the loop for risk and size.** Large or unusual payouts need an admin's approval (two people above a threshold).
8. **Transparent rules.** Users see why a reward was held or reduced. No silent confiscation.

## 3. The ledger (D1)

Schema in [chapter 3](03-database-and-files.md). Rules:

- A single PHP function `Bc_Ledger_Post(array $legs, string $idempotencyKey)` is the **only** code allowed to change a TRDC balance. It runs in a database transaction, locks the user row (`SELECT ... FOR UPDATE`), requires the legs to sum to zero, and refuses a repeated idempotency key.
- Account types: `user`, `treasury`, `pool` (weekly reward budget), `fees`, `escrow` (bounties, subscriptions in flight), `opening` (migration only).
- Entries are `pending`, `available` or `reversed`. A clawback creates a reversing entry; nothing is ever deleted.
- `Wo_Users.wallet` becomes a cached copy of the user's available balance, updated inside the same transaction.
- A nightly job `Bc_Ledger_Reconcile()` checks: legs sum to zero per transaction; sum of available per user equals the cached wallet; the sum of all accounts equals the treasury allocation. Any difference raises an admin alert and **pauses payouts** until cleared.

**Migration path (no big bang):** (1) add the trigger that logs every wallet change (shadow mode, no behaviour change); (2) create opening balances; (3) migrate the TRDC writers one at a time (tips, boost, bounties, withdrawals, deposits, staking, rewards); (4) after four clean weeks, convert the column to `DECIMAL(20,4)`.

## 4. Earning model: points and weekly epochs (D2)

### 4.1 What earns points

| Action | Points (starting values, tuned by the admin) | Counted only when |
|---|---|---|
| Your post receives a reaction | 1 per distinct reactor, times that reactor's trust weight | Reactor is not you, not in your device or IP cluster, and not in a reciprocal ring (4.3) |
| Your post receives a reply | 3 per distinct replier | Reply is at least 40 characters and not a duplicate |
| Your post is saved or shared outside | 2 each | Distinct, trusted accounts |
| New follower who stays active 14 days | 5 | Follower is tier 1 or higher |
| Your answer is accepted or highly rated (Q&A) | 20 (accepted) | Asker is not linked to you |
| Referral becomes an active human | 25 | Referee reaches tier 1, no shared device or IP (4.3) |
| Your prediction resolves correctly | 10 | Sample rules in chapter 2 (B3) |

No points for: posting, commenting or logging in by themselves; reacting to your own content; actions on bot posts; actions by or between linked accounts.

### 4.2 The weekly cycle

1. **Open** an epoch with a fixed pool, for example 50,000 TRDC per week (set by the owner from a treasury allocation, see section 8).
2. Points accrue in `Wo_Reward_Points`, each row recording the reactor's trust weight at that moment.
3. At week end the engine **closes** the epoch and calculates `payout = pool x points / total points`, with a **per-user cap** (default 5% of the pool) and a **minimum payout** (for example 10 TRDC) so dust is not paid.
4. Payouts go to the ledger as **pending** with `available_at = now + 7 days`.
5. The admin sees a **review** screen: top 50 earners with their risk panel, total paid versus pool, anything flagged. Large payouts need approval.
6. After the hold, a job moves entries to **available**. Entries tied to an account confirmed as fraud are reversed instead.

If total points are tiny (as today), the pool does not pay out in full: payout is capped at `points x max_rate`, so a pool of 50,000 TRDC is never dumped on 20 people. Unspent pool rolls forward or returns to the treasury.

### 4.3 Making each point hard to fake

A point from account B to account A counts only if **all** pass:
- B is at trust tier 1 or higher (section 5) and its age is at least 7 days;
- B and A share no device ID and no IP address within 30 days;
- B is not in a **reciprocal ring** with A: if more than 50% of A's recent points come from three accounts, or A and B exchange reactions in both directions at a high rate, the points are down-weighted to zero;
- B's engagement shows human pacing (not dozens of reactions per minute; see the engagement event log).
Weights are not binary: a borderline source counts at 0.25 or 0.5 rather than 0 or 1.

## 5. Trust tiers and the risk score (D3, D4)

### 5.1 Trust tiers

| Tier | Meaning | How to reach | What it allows |
|---|---|---|---|
| 0 | New or unknown | Sign-up | Use the site; earn points that stay *held* |
| 1 | Basic human | Email verified, account 7+ days, one device, risk score under 40 | Payouts after hold; counts as a valid reactor |
| 2 | Verified | Tier 1 + phone or wallet verified + 30 days + risk under 25 | Withdrawals up to a daily limit; can open bounties |
| 3 | Trusted | Tier 2 + 90 days + clean history + reputation above threshold | Higher limits; fast release; can be a moderator |

### 5.2 Risk score (0 clean to 100 certain abuse)

The score is the sum of weighted **fraud events** with decay (an old event counts less). Starting rules:

| Rule key | Signal | Score |
|---|---|---|
| `signup_disposable` | Throwaway email domain (use `assets/includes/disposable_domains.php`) | +40 |
| `signup_burst` | Same IP or ASN created 3+ accounts in 24h | +25 |
| `shared_device` | Device ID seen on 3+ accounts | +30 |
| `shared_ip_cluster` | More than 3 accounts on one IP over 30 days | +15 |
| `reaction_ring` | Reciprocal engagement ratio above threshold | +30 |
| `reactor_concentration` | Top 3 reactors give more than 50% of engagement | +20 |
| `burst_pacing` | More than 30 reactions or replies in 5 minutes | +20 |
| `duplicate_content` | Near-identical text across posts (reuse `Wo_GenerateTextHash`) | +15 |
| `link_spam` | Many outbound or referral links (reuse `functions_spam.php`) | +15 |
| `wallet_reuse` | One withdrawal address linked to several accounts | +40 |
| `new_wallet_rapid_out` | Deposit then withdrawal within 24h | +25 |
| `report_confirmed` | Moderator-confirmed report | +20 |

Positive signals reduce the score: verified phone (-15), long clean history (-10), peer endorsements (-10).

### 5.3 Automatic actions

| Score | Action |
|---|---|
| 0 to 29 | Normal |
| 30 to 59 | Points weighted down; payouts held 14 days; shown in the review queue |
| 60 to 79 | Rewards frozen; admin review required before any release |
| 80 and above | Account restricted; pending rewards reversed after review; ban at admin discretion |

Every automatic action is logged with its evidence and can be appealed from the user's wallet page.

## 6. Data collection for detection (privacy-respecting)

- **Device ID**: a random first-party identifier stored in a cookie and local storage, hashed with a server salt. This is not browser fingerprinting. State it in the privacy policy; keep 180 days.
- **IP**: store as binary; keep 90 days; use for clustering, not for blocking whole networks.
- **Engagement events**: because `Wo_Reactions` has no timestamp, write every reaction, comment, share and follow to `Wo_Engagement_Events` (actor, target, post, device, IP, time). This is the input for ring and pacing detection.
- **No** personal data in fraud evidence beyond IDs; evidence JSON stores rule inputs.

## 7. Circuit breakers (protect the budget automatically)

| Breaker | Trigger | Effect |
|---|---|---|
| Emission cap | Epoch payouts would exceed the pool | Payout scales down; never above the pool |
| Daily velocity | Points today above 3 times the 7-day average | Pause new payouts, alert the admin |
| Per-user cap | Any user above 5% of the pool | Excess returns to the pool |
| Cluster cap | One device or IP cluster above 1% of the pool | Excess returns to the pool |
| Reconcile fail | Ledger and wallet differ | Pause all payouts and withdrawals |
| Hot-wallet floor | On-chain balance below the pending withdrawals | Pause withdrawals |
| Kill switch | One toggle in `reward-epochs` | Stops points and payouts instantly |

## 8. Money in, money out: the part the owner must decide

A reward pool is only honest if it is funded. Today TRDC is created by a database update. Before phase 3 the owner needs to decide, in writing:

1. **Treasury allocation:** how much TRDC is set aside for rewards, and over what period (for example 5% of treasury over 24 months).
2. **Funding sources:** boost fees, Pro memberships, ads and tips fees flowing into the pool, so rewards scale with revenue rather than with printing.
3. **Fee policy:** the 2% withdrawal fee, tip fee, bounty fee; where fees go (pool, treasury, burn).
4. **Who holds the main wallet:** the 487,722 TRDC wallet should be a clearly labelled treasury account in the ledger, not a normal user.
5. **Legal review:** rewards for activity, paid bounties and any investment-related content may need legal advice in the user's key countries. Keep language free of promises of returns.

## 9. Withdrawal controls (opened last)

| Control | Rule |
|---|---|
| Eligibility | Trust tier 2 or higher; risk score under 25 |
| Address | Allow-list; a new address waits 24 hours and sends an email; one address per account |
| Limits | Per request min and max (existing settings), per day per user, per day global |
| Approval | Manual above a threshold; two admins above a higher one |
| Delay | 24-hour cooldown (existing); instant cancel by the user inside it |
| Source of funds | Only `available` ledger balance; never pending |
| Monitoring | Withdrawal volume versus pool; new-account withdrawal alerts |

The existing processor in `nodejs/withdrawal-processor` and the page `trdc-withdrawals` are reused; they gain the checks above.

## 9a. Interim fixes (card T02, this week)

These are small, safe and do not wait for the new engine:

1. Never award TRDC to accounts in `Wo_Bot_Accounts`, to accounts with `src = 'Fake'`, or for reactions made by the ghost accounts (`ghost_activity_accounts`).
2. Switch the instant "like received" reward off (set its `enabled` to 0 in `Wo_Rewards_Config`), keeping all other rewards.
3. Disable `ghost_activity_enabled`.
4. Repair the guard key names: the guards must read the keys the engine writes (`post_create`, `comment_create`), or be removed in favour of the engine's own caps.
5. Add a global daily emission cap in `Wo_TriggerReward()` (new config `bc_reward_daily_cap`).

## 10. Rollout (shadow, then pilot, then live)

| Step | What happens | Gate to continue |
|---|---|---|
| 1. Shadow ledger | Trigger logs wallet changes; opening balances posted; reconcile runs nightly | 7 clean days |
| 2. Shadow points | New engine records points but pays nothing; old engine keeps its (reduced) rules | Compare: do the top earners look like real people? |
| 3. Risk in observe mode | Score computed and shown; no automatic action | False-positive review on 100 accounts |
| 4. Pilot epoch | One epoch, small pool, tier 1+ only, manual review of every payout | Fraud rate under 2%; no reconcile errors |
| 5. Live | Weekly epochs, automatic actions on, withdrawals pilot for tier 2+ | Four clean epochs |

## 11. KPIs and alarms

Share of rewards paid to verified humans (target 100%); fraud events per 1,000 active users; share of points down-weighted; time to review a flagged account (target under 24h); emission versus budget; ledger reconcile errors (target 0); pending reversed because of fraud; withdrawal approval time; complaints per 1,000 payouts.

## 12. Test cases the developer must automate

Self-reaction earns nothing. A device shared by two accounts: one is ignored. A reciprocal pair earns zero. A throwaway-domain account earns held points only. A payout never exceeds the pool. A repeated idempotency key posts once. A reconcile difference pauses payouts. A reversed entry restores the exact balance. A user with 0 history who reaches the per-user cap is capped. A pending entry cannot be withdrawn.
