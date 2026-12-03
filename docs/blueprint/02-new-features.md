# 02. New features: Build and Integrate

**Build** = new code. **Integrate** = connect or extend something that already exists in WoWonder or Bitchat. Effort is in developer-days: **S** up to 3, **M** 4 to 10, **L** 11 to 25. Phases match the roadmap in the [README](README.md).

Principle: **reuse before build.** Several of these already have a working skeleton in the code (creator dashboard, forum, groups, scheduled posts, trading-signal posts, badges). The plan extends those instead of adding new modules.

## Pillar A: Creators build audiences

| ID | Feature | Type | Reuses | New | Phase | Effort |
|---|---|---|---|---|---|---|
| A1 | **Creator profile and program**: apply, review, badge tiers (Rising, Established, Pro), topics, links | Build | `functions_creator.php` (mode, rank), `creator-mode` admin page, badges (`bc-badges.js`) | `Wo_Creator_Profiles`, apply form, admin review | 2 | M |
| A2 | **Creator Studio**: reach, follower growth, top posts, best time to post, audience topics, earnings, scheduling, drafts | Integrate | `sources/creator_dashboard.php`, `Wo_GetCreatorStats`, scheduled posts | Charts, topic breakdown, export | 2 | L |
| A3 | **Audience tools**: pinned post, one broadcast to followers per week (rate-limited), follower list with filters | Build | Notifications, pin-post | Limits, UI | 2 | M |
| A4 | **Subscriptions and paid communities** (monthly TRDC) | Integrate | WoWonder "tiers" templates (`timeline/tiers.phtml`) and Pro payments, TRDC gate | Ledger-based billing, creator payout | 3 | L |
| A5 | **Earnings statement** for creators: tips, bounties, boosts shared, epoch rewards | Build | Ledger (D1) | Statement page and CSV | 3 | S |

## Pillar B: Investors exchange knowledge

| ID | Feature | Type | Reuses | New | Phase | Effort |
|---|---|---|---|---|---|---|
| B1 | **Cashtags and asset pages**: `$BTC`, `$ETH`, `$TRDC` parsed from posts; asset page lists posts, price, top voices | Build | Hashtag parser, `Bc_GetTrdcPriceInfo()`, price ticker | `Wo_Topics` (type asset), parser, asset page | 2 | M |
| B2 | **Analysis post type**: asset, thesis, timeframe, risk, "I hold this" disclosure, automatic "not financial advice" line | Build | `postType`, composer "More options" (`bc-modal.js`) | `Wo_Posts.bc_kind`, form, renderer | 2 | M |
| B3 | **Predictions and track record**: optional prediction on an analysis post, auto-resolved from price data, public accuracy score | Build | Price feed, reputation (D3) | `Wo_Predictions`, resolver cron | 2 | L |
| B4 | **Q&A with bounties**: ask a question with a TRDC bounty held in escrow; best answer paid; answers rated | Integrate | Forum tables (`Wo_Forum_Threads`, replies), ledger | Bounty table, escrow rules, best-answer UI | 2 | L |
| B5 | **Learn hub**: glossary, beginner paths, pinned best answers | Integrate | Blogs, pages, pinned posts | Curated category, landing page | 2 | M |
| B6 | **Live AMAs**: scheduled live sessions with replay | Integrate | Live video (Agora), events | Schedule page, reminder notifications | 3 | M |
| B7 | **Verified performance badge** from Tradex24 (read-only summary) | Integrate | Tradex24 SSO and API | Link flow, badge | 3 | L; needs legal review first |
| B8 | **Investor safety layer**: disclaimers, shill and pump pattern detection, report categories, cashtag rate limits | Build | `functions_spam.php`, reports | Rules, admin queue | 2 | M |

## Pillar C: Communities grow

| ID | Feature | Type | Reuses | New | Phase | Effort |
|---|---|---|---|---|---|---|
| C1 | **Topics, onboarding interests, starter follows, topic feeds** | Build | Hashtags, follow, feed ranking | `Wo_Topics`, `Wo_User_Topics`, onboarding step, feed filter | **1** | L |
| C2 | **Communities**: seed 10 official ones, roles, rules, weekly prompt, pinned content | Integrate | Groups | Seed data, mod roles, prompt scheduler | 1 | M |
| C3 | **Moderator toolkit and report queue** | Integrate | `manage-reports`, groups admin | Queue, bulk actions, appeals | 2 | M |
| C4 | **Invite loop v2**: personal invite link with context; both sides rewarded after the new member does verified actions | Integrate | Affiliates, referral guard | Deferred payout, fraud checks | 2 | M |
| C5 | **Re-engagement**: personalised digest, "someone replied" push, streak (cosmetic) | Integrate | Weekly digest, push | Topic-aware content | 2 | M |
| C6 | **Newsroom channel**: bots become one labelled channel humans discuss under | Build | News bots | "Bot" label, feed share cap, thread UI | 1 | S |

Seed communities: TRDC and Bitchat, Crypto Basics, Trading, Stocks and Indian Markets, DeFi, Web3 and NFTs, Creators Lounge, Builders, News Discussion, Off Topic.

## Pillar D: Participation has economic value

Detailed design is in [06-trdc-rewards-antifraud.md](06-trdc-rewards-antifraud.md).

| ID | Feature | Type | Phase | Effort |
|---|---|---|---|---|
| D1 | **TRDC ledger service** (single writer for balances, double-entry, idempotent) | Build | **1** | L |
| D2 | **Reward points and weekly epochs** paid from a budget pool (replaces per-action minting) | Build | 2 | L |
| D3 | **Trust score and reputation** | Build | 1 to 2 | M |
| D4 | **Fraud engine**: events, risk score, holds, review queue, clawback | Build | 1 to 2 | L |
| D5 | **Wallet UX**: pending versus available, history, explanations | Improve | 2 | M |
| D6 | **Withdrawal pilot** with tier, delay and manual approval | Integrate | 3 | M |
| D7 | **Budget and treasury dashboard** | Build | 2 | M |

## Pillar E: Platform enablers

| ID | Feature | Type | Phase | Effort |
|---|---|---|---|---|
| E1 | Human and bot labels; cap bot share of feed; bots never rewarded | Build | **0 to 1** | S |
| E2 | Notification preferences and 90-day pruning | Improve | 1 | S |
| E3 | Feature-flag service (`bc_flags` config, percent rollout, admin kill switch) | Build | **0** | S |
| E4 | System health page (cron heartbeat, error rate, queues, FPM, reward emission) | Build | 1 | M |
| E5 | Guest page caching and crawler policy | Improve | 0 | S |
| E6 | PWA polish and Google Play release | Integrate | 3 | M |
| E7 | PHP 8 compatibility sweep and strict-mode test | Improve | 0 to 1 | M |
| E8 | Staging environment, CI, smoke tests | Build | **0** | M |

## Specifications for the five features that matter most

### C1. Topics and onboarding (the retention engine)
**Why:** 28,000 accounts exist and nearly all are dormant. People return only when they find content that interests them and people who reply.
**MVP:** after sign-up, a one-screen picker of 3 to 8 topics from about 30 (from `Wo_Topics`). The system then suggests 10 real human accounts and 3 communities per topic, pre-ticked. The "For You" feed gets a topic filter and a boost for followed topics. Posts are tagged to topics from hashtags, cashtags and community.
**Rules:** never suggest bots as people; the starter list is staff-curated at first.
**Metric:** day-7 return rate of new members; share who follow 5+ people in the first session.

### B2 + B3. Analysis posts and track record (the investor value)
**Why:** this is what separates Bitchat from a generic feed.
**MVP:** a post type with fields: asset(s), view (bullish, bearish, neutral), timeframe, thesis text (min 200 characters), risk note, and "I hold this asset" checkbox. A fixed footer says "Not financial advice". Predictions are optional, immutable after posting, and resolved from the price feed at the horizon. Accuracy is shown as hit rate over resolved predictions with a minimum sample of 10.
**Rules:** no editing the prediction; edits to the thesis are logged and shown; no guarantee language; links to referral or exchange codes are flagged by the safety layer (B8).

### B4. Q&A bounties
**Why:** knowledge exchange needs a place where good answers are rewarded and findable.
**MVP:** the Forum becomes "Questions". The asker may attach a bounty (10 to 1,000 TRDC) held in escrow via the ledger. After 7 days or on acceptance the best answer is paid; if nobody answers, the bounty is refunded. Answers can be upvoted only by accounts at trust tier 1 or higher.
**Rules:** bounties are never paid to the asker's linked accounts (device and IP check).

### A2. Creator Studio
**Why:** creators stay where they can see their audience grow.
**MVP:** extend the existing creator dashboard: 7/30-day reach, followers gained and lost, top 5 posts, best hour to post, audience topics, earnings. One export button. Scheduling uses the existing scheduler.

### D2. Reward points and epochs
Summarised: instant "per action" token payouts end. Actions earn **points** weighted by who engaged and how. At week end a fixed **pool** is split pro-rata, held 7 days, then released. Users still see instant feedback ("+points"), but tokens move only after checks.

## Explicitly out of scope

Do not build: an NFT marketplace, an in-app token swap or DEX, new payment gateways, more trading-signal features, short video or reels, more staking products, or any feature that promises returns. Each adds legal exposure or surface area without helping the four goals. Revisit after phase 3.
