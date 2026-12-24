<?php
// +------------------------------------------------------------------------+
// | Community Pot + daily TRDC budget (BC 2026-12-24)
// |
// | - The pot is a ledger (Wo_Reward_Pot_Ledger): money in from the withdrawal fee
// |   (counted once a claim is completed), the BIT->TRDC conversion fee, an optional
// |   share of tips and admin top-ups. Each inflow is split into 4 buckets:
// |   daily / weekly / monthly prizes and a reserve.
// | - Daily (top 10), weekly (top 24) and monthly (top 100) contests are ranked by a
// |   Score built from real people's activity, not raw BIT. Admins never win.
// | - Prize TRDC is spendable at once; it can be withdrawn or sent to another member
// |   only after pot_prize_lock_days (Wo_Prize_Locks).
// | - Everything is behind community_pot_enabled (0 = off). The budget-based BIT rate
// |   and fee are behind bit_budget_enabled (0 = off; the old USD-pegged rate is kept).
// +------------------------------------------------------------------------+

/** Default settings: written to Wo_Config once (missing rows only). */
function Bc_PotDefaults() {
    return array(
        'community_pot_enabled'    => '0',
        'community_pot_since'      => (string) time(),
        'pot_split_daily'          => '30',
        'pot_split_weekly'         => '30',
        'pot_split_monthly'        => '30',
        'pot_prize_lock_days'      => '30',
        'pot_min_account_days'     => '7',
        'pot_tips_percent'         => '0',
        'pot_daily_topup'          => '0',
        'pot_exclude_user_ids'     => '1',
        'pot_announce_user_id'     => '1',
        'pot_announce_posts'       => '1',
        'pot_last_daily'           => '',
        'pot_last_weekly'          => '',
        'pot_last_monthly'         => '',
        'bit_budget_enabled'       => '0',
        'bit_budget_daily_trdc'    => '1000',
        'bit_fee_min'              => '1',
        'bit_fee_max'              => '50',
        'bit_fee_full_at'          => '3',
        'bit_fee_streak_discount'  => '0.5',
        'bit_fee_streak_max'       => '5',
        'bit_price_min_liquidity'  => '100',
    );
}

/** Create the tables and missing config rows. Safe to run again. */
function Bc_PotInstall() {
    global $sqlConnect, $wo;
    $ok = true;
    $ok = mysqli_query($sqlConnect, "CREATE TABLE IF NOT EXISTS `Wo_Reward_Pot_Ledger` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `direction` ENUM('in','out') NOT NULL,
        `bucket` ENUM('daily','weekly','monthly','reserve') NOT NULL,
        `source` VARCHAR(24) NOT NULL,
        `amount` DECIMAL(30,8) NOT NULL,
        `ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `note` VARCHAR(255) NOT NULL DEFAULT '',
        `created_at` INT UNSIGNED NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_src_ref_bucket` (`source`, `ref_id`, `bucket`, `direction`),
        KEY `idx_bucket` (`bucket`, `direction`),
        KEY `idx_created` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $ok;
    $ok = mysqli_query($sqlConnect, "CREATE TABLE IF NOT EXISTS `Wo_Contest_Results` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `period` ENUM('daily','weekly','monthly') NOT NULL,
        `period_key` VARCHAR(10) NOT NULL,
        `rank` SMALLINT UNSIGNED NOT NULL,
        `user_id` INT UNSIGNED NOT NULL,
        `score` DECIMAL(12,2) NOT NULL DEFAULT 0,
        `prize` DECIMAL(30,8) NOT NULL DEFAULT 0,
        `unlock_at` INT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` INT UNSIGNED NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_rank` (`period`, `period_key`, `rank`),
        UNIQUE KEY `uniq_user` (`period`, `period_key`, `user_id`),
        KEY `idx_user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $ok;
    $ok = mysqli_query($sqlConnect, "CREATE TABLE IF NOT EXISTS `Wo_Prize_Locks` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` INT UNSIGNED NOT NULL,
        `amount` DECIMAL(30,8) NOT NULL,
        `unlock_at` INT UNSIGNED NOT NULL,
        `result_id` INT UNSIGNED NOT NULL,
        `created_at` INT UNSIGNED NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_result` (`result_id`),
        KEY `idx_user_unlock` (`user_id`, `unlock_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") && $ok;
    foreach (Bc_PotDefaults() as $k => $v) {
        $ks = mysqli_real_escape_string($sqlConnect, $k);
        $vs = mysqli_real_escape_string($sqlConnect, $v);
        mysqli_query($sqlConnect, "INSERT INTO " . T_CONFIG . " (`name`, `value`) SELECT '{$ks}', '{$vs}' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM " . T_CONFIG . " WHERE `name` = '{$ks}')");
        if (!isset($wo['config'][$k])) {
            $wo['config'][$k] = $v;
        }
    }
    return (bool) $ok;
}

function Bc_PotCfg($key) {
    global $wo;
    $d = Bc_PotDefaults();
    return isset($wo['config'][$key]) ? $wo['config'][$key] : ($d[$key] ?? '');
}

function Bc_PotEnabled() {
    return Bc_PotCfg('community_pot_enabled') == '1';
}

function Bc_PotTablesReady() {
    global $sqlConnect;
    static $ready = null;
    if ($ready === null) {
        $q = @mysqli_query($sqlConnect, "SHOW TABLES LIKE 'Wo_Prize_Locks'");
        $ready = ($q && mysqli_num_rows($q) > 0);
    }
    return $ready;
}

/** Bucket shares in percent; the reserve takes what is left. */
function Bc_PotSplit() {
    $d = max(0, floatval(Bc_PotCfg('pot_split_daily')));
    $w = max(0, floatval(Bc_PotCfg('pot_split_weekly')));
    $m = max(0, floatval(Bc_PotCfg('pot_split_monthly')));
    if ($d + $w + $m > 100) {
        $t = $d + $w + $m;
        $d = $d * 100 / $t; $w = $w * 100 / $t; $m = $m * 100 / $t;
    }
    return array('daily' => $d, 'weekly' => $w, 'monthly' => $m, 'reserve' => max(0, 100 - $d - $w - $m));
}

/**
 * Add money to the pot, split over the 4 buckets. ($source, $refId) is unique: the same
 * inflow is never counted twice. Runs inside the caller's transaction if there is one.
 * $bucket: null = split by the settings, or one bucket name (admin top-up into one bucket).
 */
function Bc_PotAdd($source, $amount, $refId = 0, $note = '', $bucket = null, $at = null) {
    global $sqlConnect;
    $amount = floor(floatval($amount) * 1e8) / 1e8;
    if ($amount <= 0 || !Bc_PotTablesReady()) {
        return false;
    }
    $src  = mysqli_real_escape_string($sqlConnect, substr(preg_replace('/[^a-z0-9_]/', '', strtolower($source)), 0, 24));
    $ref  = intval($refId);
    $nt   = mysqli_real_escape_string($sqlConnect, mb_substr((string) $note, 0, 250));
    $at   = $at ? intval($at) : time();
    $parts = array();
    if ($bucket !== null) {
        if (!in_array($bucket, array('daily', 'weekly', 'monthly', 'reserve'), true)) {
            return false;
        }
        $parts[$bucket] = $amount;
    } else {
        $split = Bc_PotSplit();
        $left = $amount;
        foreach (array('daily', 'weekly', 'monthly') as $b) {
            $parts[$b] = floor($amount * $split[$b] / 100 * 1e8) / 1e8;
            $left -= $parts[$b];
        }
        $parts['reserve'] = max(0, round($left, 8));
    }
    $vals = array();
    foreach ($parts as $b => $a) {
        if ($a > 0) {
            $vals[] = "('in', '{$b}', '{$src}', " . sprintf('%.8F', $a) . ", {$ref}, '{$nt}', {$at})";
        }
    }
    if (empty($vals)) {
        return false;
    }
    $ok = mysqli_query($sqlConnect, "INSERT IGNORE INTO Wo_Reward_Pot_Ledger (direction, bucket, source, amount, ref_id, note, created_at) VALUES " . implode(',', $vals));
    return $ok && mysqli_affected_rows($sqlConnect) > 0;
}

/** Bucket balances (TRDC): array('daily' => x, 'weekly' => y, 'monthly' => z, 'reserve' => r, 'total' => t). */
function Bc_PotBalances() {
    global $sqlConnect;
    $out = array('daily' => 0.0, 'weekly' => 0.0, 'monthly' => 0.0, 'reserve' => 0.0);
    if (Bc_PotTablesReady()) {
        $q = mysqli_query($sqlConnect, "SELECT bucket, SUM(IF(direction = 'in', amount, -amount)) AS bal FROM Wo_Reward_Pot_Ledger GROUP BY bucket");
        while ($q && ($r = mysqli_fetch_assoc($q))) {
            $out[$r['bucket']] = round(floatval($r['bal']), 8);
        }
    }
    $out['total'] = round($out['daily'] + $out['weekly'] + $out['monthly'] + $out['reserve'], 8);
    return $out;
}

/**
 * Cron: count the 10% (admin-set) withdrawal fee into the pot once a claim is completed.
 * Cancelled, refunded and failed claims never count. Only claims made since the pot started.
 */
function Bc_PotCollectWithdrawFees() {
    global $sqlConnect;
    if (!Bc_PotEnabled() || !Bc_PotTablesReady()) {
        return 0;
    }
    $since = intval(Bc_PotCfg('community_pot_since'));
    $q = mysqli_query($sqlConnect, "SELECT w.id, w.fee, COALESCE(w.completed_at, w.created_at) AS t FROM " . T_TRDC_WITHDRAWALS . " w
        LEFT JOIN Wo_Reward_Pot_Ledger l ON l.source = 'withdraw_fee' AND l.ref_id = w.id
        WHERE w.status = 'completed' AND w.fee > 0 AND w.created_at >= {$since} AND l.id IS NULL LIMIT 200");
    $n = 0;
    while ($q && ($r = mysqli_fetch_assoc($q))) {
        if (Bc_PotAdd('withdraw_fee', $r['fee'], $r['id'], 'Withdrawal fee, claim #' . intval($r['id']), null, intval($r['t']))) {
            $n++;
        }
    }
    return $n;
}

// ---------------------------------------------------------------- prize lock

/** Prize TRDC still locked for a member (not withdrawable / not sendable yet). */
function Bc_PrizeLocked($userId) {
    global $sqlConnect;
    if (!Bc_PotTablesReady()) {
        return 0.0;
    }
    $q = mysqli_query($sqlConnect, "SELECT COALESCE(SUM(amount), 0) AS a, MIN(unlock_at) AS nxt FROM Wo_Prize_Locks WHERE user_id = " . intval($userId) . " AND unlock_at > " . time());
    $r = $q ? mysqli_fetch_assoc($q) : null;
    return round(floatval($r['a'] ?? 0), 8);
}

/** array('locked' => x, 'next_unlock' => ts|0, 'withdrawable' => wallet - locked, >= 0). */
function Bc_PrizeLockInfo($userId, $wallet = null) {
    global $sqlConnect;
    $locked = 0.0; $next = 0;
    if (Bc_PotTablesReady()) {
        $q = mysqli_query($sqlConnect, "SELECT COALESCE(SUM(amount), 0) AS a, MIN(unlock_at) AS nxt FROM Wo_Prize_Locks WHERE user_id = " . intval($userId) . " AND unlock_at > " . time());
        $r = $q ? mysqli_fetch_assoc($q) : null;
        $locked = round(floatval($r['a'] ?? 0), 8);
        $next = intval($r['nxt'] ?? 0);
    }
    if ($wallet === null) {
        $w = mysqli_query($sqlConnect, "SELECT wallet FROM " . T_USERS . " WHERE user_id = " . intval($userId));
        $wallet = ($w && ($wr = mysqli_fetch_assoc($w))) ? floatval($wr['wallet']) : 0;
    }
    return array('locked' => $locked, 'next_unlock' => $next, 'withdrawable' => max(0, round(floatval($wallet) - $locked, 8)));
}

/** Message for a refused withdrawal/transfer because of locked prize TRDC. */
function Bc_PrizeLockMessage($info) {
    return 'Prize TRDC (' . number_format($info['locked'], 4) . ') can be spent in Bitchat now, but can be withdrawn or sent only from '
        . date('j M Y', $info['next_unlock']) . '. You can move up to ' . number_format($info['withdrawable'], 4) . ' TRDC now.';
}

// ---------------------------------------------------------------- periods

/** Period bounds in UTC. $which = 'current' or 'previous'. */
function Bc_ContestPeriod($type, $which = 'current', $now = null) {
    $now = $now ? intval($now) : time();
    if ($type === 'daily') {
        $start = intdiv($now, 86400) * 86400;
        if ($which === 'previous') { $start -= 86400; }
        return array('start' => $start, 'end' => $start + 86400, 'key' => gmdate('Y-m-d', $start), 'label' => gmdate('j M Y', $start));
    }
    if ($type === 'weekly') {
        $day = intdiv($now, 86400) * 86400;
        $dow = intval(gmdate('N', $day)); // 1 = Monday
        $start = $day - ($dow - 1) * 86400;
        if ($which === 'previous') { $start -= 7 * 86400; }
        return array('start' => $start, 'end' => $start + 7 * 86400, 'key' => gmdate('o-\WW', $start), 'label' => 'week of ' . gmdate('j M Y', $start));
    }
    $y = intval(gmdate('Y', $now)); $m = intval(gmdate('n', $now));
    if ($which === 'previous') { $m--; if ($m < 1) { $m = 12; $y--; } }
    $start = gmmktime(0, 0, 0, $m, 1, $y);
    $end = gmmktime(0, 0, 0, $m + 1, 1, $y);
    return array('start' => $start, 'end' => $end, 'key' => gmdate('Y-m', $start), 'label' => gmdate('F Y', $start));
}

/** Prize table: % of the bucket for each rank (index 0 = 1st place). */
function Bc_ContestTable($type) {
    if ($type === 'daily') {
        return array(25, 18, 13, 10, 8, 7, 6, 5, 4, 4);
    }
    if ($type === 'weekly') {
        $t = array(15, 10, 8);
        for ($i = 0; $i < 7; $i++) { $t[] = 4; }
        $rest = (100 - array_sum($t)) / 14;
        for ($i = 0; $i < 14; $i++) { $t[] = $rest; }
        return $t;
    }
    $t = array(10, 6, 4);
    for ($i = 0; $i < 7; $i++) { $t[] = 2; }
    for ($i = 0; $i < 40; $i++) { $t[] = 1; }
    $rest = (100 - array_sum($t)) / 50;
    for ($i = 0; $i < 50; $i++) { $t[] = $rest; }
    return $t;
}

// ---------------------------------------------------------------- score

/** Accounts that never count as "real people" when they react or comment (ghost activity accounts). */
function Bc_ScoreFakeIds() {
    $g = function_exists('Wo_GetGhostAccounts') ? Wo_GetGhostAccounts() : array();
    return array_values(array_filter(array_map('intval', $g)));
}

/**
 * Days in a row (ending today or yesterday, UTC) with at least one post or comment.
 * Cheap: one query per table, last 60 days only.
 */
function Bc_ActivityStreak($userId, $now = null) {
    global $sqlConnect;
    $uid = intval($userId);
    $now = $now ? intval($now) : time();
    $since = $now - 60 * 86400;
    $days = array();
    foreach (array("SELECT DISTINCT FLOOR(`time` / 86400) AS d FROM " . T_POSTS . " WHERE user_id = {$uid} AND `time` >= {$since} AND `time` <= {$now}",
                   "SELECT DISTINCT FLOOR(`time` / 86400) AS d FROM " . T_COMMENTS . " WHERE user_id = {$uid} AND `time` >= {$since} AND `time` <= {$now}") as $sql) {
        $q = mysqli_query($sqlConnect, $sql);
        while ($q && ($r = mysqli_fetch_assoc($q))) {
            $days[intval($r['d'])] = true;
        }
    }
    $d = intdiv($now, 86400);
    if (empty($days[$d])) {
        $d--;
    }
    $n = 0;
    while (!empty($days[$d]) && $n < 60) {
        $n++; $d--;
    }
    return $n;
}

/**
 * Scores for everyone active in [start, end). Returns array(user_id => array(score, parts...)),
 * highest first. Only real people's actions count: not ghost accounts, not 'Fake' sign-ups,
 * never your own posts. Points:
 *   3 x distinct people who reacted to your posts
 *   4 x distinct people who commented on your posts
 *   3 x distinct people who shared your posts
 *   1 x distinct other people's posts you commented on (at most 10 a day of the period)
 *  10 x invited members who stayed active 7 days (counted on their 7th day)
 *   + TRDC spent in Bitchat: 1 point per 100 TRDC, at most 25% of the points above (20% of the total)
 *   x streak bonus: +5% per day in a row with a post or comment, at most +50%
 */
function Bc_ContestScores($start, $end, $limit = 200) {
    global $sqlConnect;
    $start = intval($start); $end = intval($end);
    $days  = max(1, ceil(($end - $start) / 86400));
    $fake  = Bc_ScoreFakeIds();
    $notFake = empty($fake) ? '' : ' AND x.user_id NOT IN (' . implode(',', $fake) . ')';
    $realJoin = "JOIN " . T_USERS . " x ON x.user_id = %s AND x.src != 'Fake' AND x.active = '1'{$notFake}";
    $s = array();
    $add = function ($uid, $part, $n) use (&$s) {
        $uid = intval($uid);
        if ($uid <= 0) { return; }
        if (!isset($s[$uid])) { $s[$uid] = array('reactions' => 0, 'comments' => 0, 'shares' => 0, 'replies' => 0, 'invites' => 0, 'spent' => 0.0); }
        $s[$uid][$part] += $n;
    };
    // Reactions on your posts (Wo_Activities has the time; Wo_Reactions does not)
    $q = mysqli_query($sqlConnect, "SELECT p.user_id AS owner, COUNT(DISTINCT a.user_id) AS n FROM Wo_Activities a
        JOIN " . T_POSTS . " p ON p.id = a.post_id " . sprintf($realJoin, 'a.user_id') . "
        WHERE a.activity_type LIKE 'reaction|post|%' AND a.`time` >= {$start} AND a.`time` < {$end} AND a.user_id != p.user_id AND p.user_id > 0
        GROUP BY p.user_id");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $add($r['owner'], 'reactions', intval($r['n'])); }
    // Comments on your posts
    $q = mysqli_query($sqlConnect, "SELECT p.user_id AS owner, COUNT(DISTINCT c.user_id) AS n FROM " . T_COMMENTS . " c
        JOIN " . T_POSTS . " p ON p.id = c.post_id " . sprintf($realJoin, 'c.user_id') . "
        WHERE c.`time` >= {$start} AND c.`time` < {$end} AND c.user_id != p.user_id AND p.user_id > 0
        GROUP BY p.user_id");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $add($r['owner'], 'comments', intval($r['n'])); }
    // Shares of your posts
    $q = mysqli_query($sqlConnect, "SELECT o.user_id AS owner, COUNT(DISTINCT sp.user_id) AS n FROM " . T_POSTS . " sp
        JOIN " . T_POSTS . " o ON o.id = sp.parent_id " . sprintf($realJoin, 'sp.user_id') . "
        WHERE sp.parent_id > 0 AND sp.`time` >= {$start} AND sp.`time` < {$end} AND sp.user_id != o.user_id AND o.user_id > 0
        GROUP BY o.user_id");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $add($r['owner'], 'shares', intval($r['n'])); }
    // Your comments on other people's posts (distinct posts, capped per day)
    $q = mysqli_query($sqlConnect, "SELECT c.user_id AS uid, COUNT(DISTINCT c.post_id) AS n FROM " . T_COMMENTS . " c
        JOIN " . T_POSTS . " p ON p.id = c.post_id
        WHERE c.`time` >= {$start} AND c.`time` < {$end} AND c.user_id != p.user_id
        GROUP BY c.user_id");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $add($r['uid'], 'replies', min(intval($r['n']), 10 * $days)); }
    // Invited members who stayed: their 7th day falls in the period and they were seen after it
    $q = mysqli_query($sqlConnect, "SELECT x.referrer AS uid, COUNT(*) AS n FROM " . T_USERS . " x
        WHERE x.referrer > 0 AND x.src != 'Fake' AND x.active = '1' AND x.joined + 604800 >= {$start} AND x.joined + 604800 < {$end}
          AND x.lastseen >= x.joined + 604800{$notFake}
        GROUP BY x.referrer");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $add($r['uid'], 'invites', intval($r['n'])); }
    if (empty($s)) {
        return array();
    }
    // TRDC spent inside Bitchat
    $ids = implode(',', array_keys($s));
    $q = mysqli_query($sqlConnect, "SELECT userid, SUM(amount) AS a FROM " . T_PAYMENT_TRANSACTIONS . "
        WHERE userid IN ({$ids}) AND kind IN ('PRO','TIP_SENT','DONATE','TRDC_BOOST','ADS','STORE','PURCHASE')
          AND transaction_dt >= FROM_UNIXTIME({$start}) AND transaction_dt < FROM_UNIXTIME({$end})
        GROUP BY userid");
    while ($q && ($r = mysqli_fetch_assoc($q))) { $s[intval($r['userid'])]['spent'] = floatval($r['a']); }
    $out = array();
    foreach ($s as $uid => $p) {
        $base = 3 * $p['reactions'] + 4 * $p['comments'] + 3 * $p['shares'] + $p['replies'] + 10 * $p['invites'];
        if ($base <= 0) {
            continue;
        }
        $spend = min($p['spent'] / 100, $base * 0.25);
        $p['base'] = $base;
        $p['spend_points'] = round($spend, 2);
        $out[$uid] = $p;
    }
    // Streak bonus only for the people who can still rank (keeps queries low)
    uasort($out, function ($a, $b) { return ($b['base'] + $b['spend_points']) <=> ($a['base'] + $a['spend_points']); });
    $out = array_slice($out, 0, max(1, intval($limit)) * 2, true);
    foreach ($out as $uid => &$p) {
        $p['streak'] = Bc_ActivityStreak($uid, $end - 1);
        $p['multiplier'] = 1 + min(0.5, 0.05 * $p['streak']);
        $p['score'] = round(($p['base'] + $p['spend_points']) * $p['multiplier'], 2);
    }
    unset($p);
    uasort($out, function ($a, $b) { return $b['score'] <=> $a['score']; });
    return array_slice($out, 0, max(1, intval($limit)), true);
}

/**
 * Can this member win a prize? Admins never; also the site's own announcer accounts
 * (pot_exclude_user_ids), banned or inactive accounts, accounts younger than
 * pot_min_account_days, and accounts the withdrawal risk check flags. Bots may win (KD).
 * Returns '' when eligible, else the reason.
 */
function Bc_ContestIneligible($userId) {
    global $sqlConnect;
    $uid = intval($userId);
    $ex = array_filter(array_map('intval', explode(',', (string) Bc_PotCfg('pot_exclude_user_ids'))));
    if (in_array($uid, $ex, true)) {
        return 'site account';
    }
    $q = mysqli_query($sqlConnect, "SELECT admin, active, banned, joined FROM " . T_USERS . " WHERE user_id = {$uid}");
    $u = $q ? mysqli_fetch_assoc($q) : null;
    if (!$u) {
        return 'no account';
    }
    if (in_array((string) $u['admin'], array('1', '2'), true)) {
        return 'admin';
    }
    if ((string) $u['active'] !== '1' || intval($u['banned']) !== 0) {
        return 'inactive or banned';
    }
    $minDays = max(0, intval(Bc_PotCfg('pot_min_account_days')));
    if (intval($u['joined']) > time() - $minDays * 86400) {
        return 'account younger than ' . $minDays . ' days';
    }
    if (function_exists('Bc_WithdrawalRiskCheck')) {
        $risk = Bc_WithdrawalRiskCheck($uid, 0, '');
        // Bots may win (KD 2026-12-24): the "system (ghost) account" flag does not block a prize.
        // Their prize can still never be withdrawn: the same check holds every claim they make.
        $flags = array_values(array_filter((array) $risk['flags'], function ($f) { return stripos($f, 'ghost') === false; }));
        if (!empty($flags)) {
            return 'risk check: ' . implode('; ', array_slice($flags, 0, 2));
        }
    }
    return '';
}

/** Ranked eligible list for a period: array of array(user_id, score, parts, prize_pct). */
function Bc_ContestRanking($type, $start, $end) {
    $table = Bc_ContestTable($type);
    $n = count($table);
    $scores = Bc_ContestScores($start, $end, $n * 3);
    $ranked = array();
    $skipped = array();
    foreach ($scores as $uid => $p) {
        $why = Bc_ContestIneligible($uid);
        if ($why !== '') {
            $skipped[$uid] = $why;
            continue;
        }
        $ranked[] = array('user_id' => $uid, 'score' => $p['score'], 'parts' => $p, 'pct' => $table[count($ranked)]);
        if (count($ranked) >= $n) {
            break;
        }
    }
    return array('ranked' => $ranked, 'skipped' => $skipped);
}

/**
 * Pay one finished period. Idempotent: results are UNIQUE per (period, key, rank) and per
 * user, the lock per result, the ledger row per result. Unused shares (fewer winners than
 * places, or rounding) stay in the bucket for the next period.
 * Returns array('paid' => n, 'total' => trdc, 'winners' => [...]).
 */
function Bc_ContestPay($type, $period) {
    global $sqlConnect;
    $res = array('paid' => 0, 'total' => 0.0, 'winners' => array(), 'pot' => 0.0);
    if (!Bc_PotTablesReady()) {
        return $res;
    }
    $key = mysqli_real_escape_string($sqlConnect, $period['key']);
    $done = mysqli_query($sqlConnect, "SELECT COUNT(*) AS n FROM Wo_Contest_Results WHERE period = '{$type}' AND period_key = '{$key}'");
    if ($done && intval(mysqli_fetch_assoc($done)['n']) > 0) {
        return $res; // already paid
    }
    $bal = Bc_PotBalances();
    $pot = floor(max(0, $bal[$type]) * 1e4) / 1e4;
    $res['pot'] = $pot;
    if ($pot <= 0) {
        return $res;
    }
    $r = Bc_ContestRanking($type, $period['start'], $period['end']);
    $lockDays = max(0, intval(Bc_PotCfg('pot_prize_lock_days')));
    $now = time();
    $unlock = $now + $lockDays * 86400;
    foreach ($r['ranked'] as $i => $w) {
        $prize = floor($pot * $w['pct'] / 100 * 1e4) / 1e4;
        if ($prize <= 0) {
            continue;
        }
        $uid = intval($w['user_id']);
        $rank = $i + 1;
        $prizeS = sprintf('%.8F', $prize);
        mysqli_begin_transaction($sqlConnect);
        try {
            $ok = mysqli_query($sqlConnect, "INSERT INTO Wo_Contest_Results (period, period_key, `rank`, user_id, score, prize, unlock_at, created_at)
                VALUES ('{$type}', '{$key}', {$rank}, {$uid}, " . sprintf('%.2F', $w['score']) . ", {$prizeS}, {$unlock}, {$now})");
            if (!$ok || mysqli_affected_rows($sqlConnect) !== 1) {
                throw new Exception('result exists');
            }
            $rid = mysqli_insert_id($sqlConnect);
            $ok = mysqli_query($sqlConnect, "INSERT INTO Wo_Reward_Pot_Ledger (direction, bucket, source, amount, ref_id, note, created_at)
                VALUES ('out', '{$type}', 'prize_{$type}', {$prizeS}, {$rid}, '" . mysqli_real_escape_string($sqlConnect, ucfirst($type) . ' prize #' . $rank . ', ' . $period['key']) . "', {$now})");
            if (!$ok || mysqli_affected_rows($sqlConnect) !== 1) {
                throw new Exception('ledger');
            }
            $ok = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) + {$prizeS}, 8) WHERE user_id = {$uid}");
            if (!$ok || mysqli_affected_rows($sqlConnect) !== 1) {
                throw new Exception('wallet');
            }
            if ($lockDays > 0) {
                $ok = mysqli_query($sqlConnect, "INSERT INTO Wo_Prize_Locks (user_id, amount, unlock_at, result_id, created_at) VALUES ({$uid}, {$prizeS}, {$unlock}, {$rid}, {$now})");
                if (!$ok) {
                    throw new Exception('lock');
                }
            }
            $note = mysqli_real_escape_string($sqlConnect, 'Community Pot ' . $type . ' prize, #' . $rank . ' for ' . $period['label']);
            $ok = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$uid}, 'CONTEST_PRIZE', {$prizeS}, '{$note}')");
            if (!$ok) {
                throw new Exception('transaction');
            }
            mysqli_commit($sqlConnect);
        } catch (Exception $e) {
            mysqli_rollback($sqlConnect);
            continue;
        }
        cache($uid, 'users', 'delete');
        $res['paid']++;
        $res['total'] += $prize;
        $res['winners'][] = array('rank' => $rank, 'user_id' => $uid, 'prize' => $prize, 'score' => $w['score']);
        // Direct insert: cron has no logged-in user, so Wo_RegisterNotification would do nothing
        $ntxt = mysqli_real_escape_string($sqlConnect, 'You won ' . number_format($prize, 4) . ' TRDC: #' . $rank . ' in the ' . $type . ' Community Pot (' . $period['label'] . '). Spend it now; withdraw from ' . date('j M Y', $unlock) . '.');
        $nfrom = max(1, intval(Bc_PotCfg('pot_announce_user_id')));
        $nlink = mysqli_real_escape_string($sqlConnect, rtrim($GLOBALS['wo']['config']['site_url'] ?? '', '/') . '/leaderboard');
        mysqli_query($sqlConnect, "INSERT INTO " . T_NOTIFICATION . " (notifier_id, recipient_id, type, type2, text, url, full_link, time)
            VALUES ({$nfrom}, {$uid}, 'admin_notification', 'no_name', '{$ntxt}', 'index.php?link1=leaderboard', '{$nlink}', {$now})");
    }
    return $res;
}

/** One public post with the winners. Plain words; no price claims. */
function Bc_ContestAnnounce($type, $period, $res) {
    global $sqlConnect;
    if (Bc_PotCfg('pot_announce_posts') != '1' || empty($res['winners'])) {
        return false;
    }
    $poster = intval(Bc_PotCfg('pot_announce_user_id'));
    if ($poster <= 0) {
        return false;
    }
    if (!function_exists('pb_insert_post')) {
        @include_once(__DIR__ . '/functions_promo_bot.php');
    }
    if (!function_exists('pb_insert_post')) {
        return false;
    }
    $title = array('daily' => 'Today\'s', 'weekly' => 'This week\'s', 'monthly' => 'This month\'s');
    $lines = array();
    foreach (array_slice($res['winners'], 0, 10) as $w) {
        $u = function_exists('Wo_UserData') ? Wo_UserData($w['user_id']) : null;
        $name = !empty($u['username']) ? '@' . $u['username'] : ('member #' . $w['user_id']);
        $lines[] = '#' . $w['rank'] . ' ' . $name . ': ' . number_format($w['prize'], 2) . ' TRDC';
    }
    $names = array();
    foreach ($res['winners'] as $w) {
        $u = function_exists('Wo_UserData') ? Wo_UserData($w['user_id']) : null;
        $names[$w['user_id']] = !empty($u['username']) ? '@' . $u['username'] : ('member #' . $w['user_id']);
    }
    $more = count($res['winners']) > 10 ? "\n…and " . (count($res['winners']) - 10) . ' more winners.' : '';
    $text = '🏆 Community Pot: ' . ucfirst($type) . ' winners, ' . $period['label'] . "\n\n"
        . implode("\n", $lines) . $more . "\n\n"
        . number_format($res['total'], 2) . ' TRDC shared by ' . count($res['winners']) . ' members. '
        . 'The pot is filled by withdrawal and conversion fees. Score comes from real people reacting, commenting and sharing, plus invites that stay. '
        . 'See the live ranking: ' . rtrim($GLOBALS['wo']['config']['site_url'] ?? '', '/') . '/leaderboard #CommunityPot';
    $img = '';
    try {
        $img = Bc_ContestWinnersImage($type, $period, $res, $names);
    } catch (Throwable $e) {
        $img = '';
    }
    return pb_insert_post($poster, $text, $img ?: '');
}

/**
 * 1200x675 JPEG "winners" card for the announcement post (GD, Poppins).
 * Returns the relative upload path, or '' when GD/fonts are missing.
 */
function Bc_ContestWinnersImage($type, $period, $res, $names) {
    if (!function_exists('imagettftext') || empty($res['winners'])) {
        return '';
    }
    $root = dirname(__DIR__, 2);
    $fB = $root . '/assets/fonts/poppins/Poppins-ExtraBold.ttf';
    $fS = $root . '/assets/fonts/poppins/Poppins-SemiBold.ttf';
    $fR = $root . '/assets/fonts/poppins/Poppins-Regular.ttf';
    $fU = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    if (!is_file($fB) || !is_file($fS)) {
        return '';
    }
    $W = 1200;
    $H = 675;
    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    imageantialias($im, true);
    // Deep purple -> magenta diagonal gradient, per type a different accent end
    $ends = array('daily' => array(214, 51, 132), 'weekly' => array(124, 58, 237), 'monthly' => array(234, 88, 12));
    $a = array(30, 16, 64);
    $b = isset($ends[$type]) ? $ends[$type] : $ends['daily'];
    for ($y = 0; $y < $H; $y++) {
        for ($x = 0; $x < $W; $x += 2) {
            $t = min(1, max(0, ($x * 0.7 + $y * 0.9) / ($W * 0.7 + $H * 0.9)));
            $t = $t * $t;
            $c = ((int) ($a[0] + ($b[0] - $a[0]) * $t) << 16) | ((int) ($a[1] + ($b[1] - $a[1]) * $t) << 8) | (int) ($a[2] + ($b[2] - $a[2]) * $t);
            imagesetpixel($im, $x, $y, $c);
            imagesetpixel($im, $x + 1, $y, $c);
        }
    }
    // Soft glows + gold confetti
    mt_srand(crc32($type . $period['key']));
    for ($i = 0; $i < 4; $i++) {
        $r = mt_rand(80, 220);
        imagefilledellipse($im, mt_rand(-60, $W + 60), mt_rand(-60, $H + 60), $r * 2, $r * 2, imagecolorallocatealpha($im, 255, 255, 255, 121));
    }
    $gold = array(array(255, 209, 102), array(255, 236, 160), array(255, 255, 255), array(255, 170, 60));
    for ($i = 0; $i < 60; $i++) {
        $x = mt_rand(0, $W);
        $y = mt_rand(0, $H);
        if ($x > 40 && $x < 1160 && $y > 30 && $y < 610) {
            continue;
        }
        $c = $gold[mt_rand(0, 3)];
        imagefilledellipse($im, $x, $y, mt_rand(6, 14), mt_rand(6, 14), imagecolorallocatealpha($im, $c[0], $c[1], $c[2], mt_rand(10, 50)));
    }
    $white = imagecolorallocate($im, 255, 255, 255);
    $soft = imagecolorallocatealpha($im, 255, 255, 255, 30);
    $goldC = imagecolorallocate($im, 255, 209, 102);
    $dark = imagecolorallocate($im, 40, 22, 70);
    $panel = imagecolorallocatealpha($im, 255, 255, 255, 105);
    $tw = function ($s, $f, $t) { $bb = imagettfbbox($s, 0, $f, $t); return abs($bb[2] - $bb[0]); };
    $fit = function ($s, $f, $t, $max) use ($tw) {
        while ($s > 12 && $tw($s, $f, $t) > $max) { $s -= 2; }
        return $s;
    };
    $titles = array('daily' => "Today's winners", 'weekly' => "This week's winners", 'monthly' => "This month's winners");
    imagettftext($im, 20, 0, 70, 78, $goldC, $fS, 'BITCHAT  COMMUNITY POT');
    $t = isset($titles[$type]) ? $titles[$type] : 'Winners';
    imagettftext($im, $fit(44, $fB, $t, 700), 0, 68, 140, $white, $fB, $t);
    $lab = $period['label'];
    imagettftext($im, 20, 0, $W - 70 - $tw(20, $fS, $lab), 78, $soft, $fS, $lab);
    // Total badge (top right)
    $tot = number_format($res['total'], 2) . ' TRDC';
    $ts = $fit(30, $fB, $tot, 330);
    $bw = $tw($ts, $fB, $tot) + 56;
    $bx = $W - 70 - $bw;
    imagefilledrectangle($im, $bx + 24, 98, $bx + $bw - 24, 158, $goldC);
    imagefilledellipse($im, $bx + 24, 128, 60, 60, $goldC);
    imagefilledellipse($im, $bx + $bw - 24, 128, 60, 60, $goldC);
    imagettftext($im, $ts, 0, $bx + 28, 128 + (int) ($ts * 0.5), $dark, $fB, $tot);
    // Winner rows: up to 5 (two columns when more than 5: up to 10)
    $list = array_slice($res['winners'], 0, 10);
    $two = count($list) > 5;
    $colW = $two ? 520 : 1060;
    $medal = array(1 => array(255, 209, 102), 2 => array(220, 226, 235), 3 => array(230, 160, 100));
    foreach ($list as $i => $w) {
        $col = $two ? intdiv($i, 5) : 0;
        $row = $two ? $i % 5 : $i;
        $x = 70 + $col * 540;
        $y = 190 + $row * 78;
        imagefilledrectangle($im, $x + 32, $y, $x + $colW - 32, $y + 62, $panel);
        imagefilledarc($im, $x + 31, $y + 31, 62, 63, 90, 270, $panel, IMG_ARC_PIE);
        imagefilledarc($im, $x + $colW - 31, $y + 31, 62, 63, 270, 90, $panel, IMG_ARC_PIE);
        $mc = isset($medal[$w['rank']]) ? $medal[$w['rank']] : array(255, 255, 255);
        imagefilledellipse($im, $x + 31, $y + 31, 50, 50, imagecolorallocate($im, $mc[0], $mc[1], $mc[2]));
        $rk = (string) $w['rank'];
        imagettftext($im, 18, 0, $x + 31 - (int) ($tw(18, $fB, $rk) / 2), $y + 41, $dark, $fB, $rk);
        $nm = isset($names[$w['user_id']]) ? $names[$w['user_id']] : ('member #' . $w['user_id']);
        $nf = preg_match('/[^\x20-\x7E]/', $nm) && is_file($fU) ? $fU : $fS;
        $pz = number_format($w['prize'], 2) . ' TRDC';
        $pw = $tw(20, $fB, $pz);
        $ns = $fit(22, $nf, $nm, $colW - 140 - $pw);
        imagettftext($im, $ns, 0, $x + 72, $y + 41, $white, $nf, $nm);
        imagettftext($im, 20, 0, $x + $colW - 24 - $pw, $y + 41, $goldC, $fB, $pz);
    }
    $foot = count($res['winners']) . ' members shared the pot  ·  Score = real people reacting, commenting & sharing  ·  bitchat.social/leaderboard';
    imagettftext($im, $fit(17, $fR, $foot, 1060), 0, 70, $H - 38, $soft, is_file($fR) ? $fR : $fS, $foot);
    $dir = 'upload/photos/' . gmdate('Y/m');
    if (!is_dir($root . '/' . $dir)) {
        @mkdir($root . '/' . $dir, 0755, true);
    }
    $rel = $dir . '/pot_' . $type . '_' . preg_replace('/[^0-9A-Za-z-]/', '', $period['key']) . '_' . bin2hex(random_bytes(4)) . '.jpg';
    $ok = imagejpeg($im, $root . '/' . $rel, 90);
    imagedestroy($im);
    return $ok ? $rel : '';
}

/**
 * Small public summary for the home strip and the login/sign-up card (cached 2 minutes).
 * null when the pot is switched off.
 */
function Bc_PotPublicSummary() {
    if (!Bc_PotEnabled() || !Bc_PotTablesReady()) {
        return null;
    }
    $key = 'bc_pot_public';
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        $c = BitchatCache::get($key);
        if (is_string($c)) { $c = json_decode($c, true); }
        if (is_array($c) && isset($c['total'])) { return $c; }
    }
    $bal = Bc_PotBalances();
    $out = array('total' => 0, 'lock_days' => intval(Bc_PotCfg('pot_prize_lock_days')));
    foreach (array('daily', 'weekly', 'monthly') as $t) {
        $p = Bc_ContestPeriod($t, 'current');
        $out[$t] = max(0, floor($bal[$t] * 100) / 100);
        $out[$t . '_end'] = intval($p['end']);
        $out[$t . '_places'] = count(Bc_ContestTable($t));
        $out['total'] += $out[$t];
    }
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        BitchatCache::set($key, json_encode($out), 120);
    }
    return $out;
}

/** Cron: pay finished periods (daily after 00:05 UTC, weekly on Monday, monthly on the 1st). */
function Bc_ContestCron() {
    global $sqlConnect;
    if (!Bc_PotEnabled()) {
        return 'pot off';
    }
    Bc_PotInstall();
    $log = array();
    $log[] = 'fees +' . Bc_PotCollectWithdrawFees();
    // Automatic daily top-up from the treasury (admin setting, 0 = off). Once per UTC day:
    // the ledger key (auto_topup, day number) is unique, so cron running every 5 minutes adds it once.
    $auto = floatval(Bc_PotCfg('pot_daily_topup'));
    if ($auto > 0 && $auto <= 1000000) {
        $day = intdiv(time(), 86400);
        if (Bc_PotAdd('auto_topup', $auto, $day, 'Daily automatic top-up ' . gmdate('Y-m-d', $day * 86400))) {
            $log[] = 'auto top-up +' . $auto;
        }
    }
    if (time() % 86400 < 300) {
        return implode(', ', $log) . ', waiting for 00:05 UTC';
    }
    foreach (array('daily', 'weekly', 'monthly') as $type) {
        $p = Bc_ContestPeriod($type, 'previous');
        $since = intval(Bc_PotCfg('community_pot_since'));
        if ($p['end'] <= $since) {
            continue; // the period ended before the pot started
        }
        $lastKey = Bc_PotCfg('pot_last_' . $type);
        if ($lastKey === $p['key']) {
            continue;
        }
        $res = Bc_ContestPay($type, $p);
        $ks = mysqli_real_escape_string($sqlConnect, $p['key']);
        mysqli_query($sqlConnect, "UPDATE " . T_CONFIG . " SET value = '{$ks}' WHERE name = 'pot_last_{$type}'");
        $GLOBALS['wo']['config']['pot_last_' . $type] = $p['key'];
        if ($res['paid'] > 0) {
            Bc_ContestAnnounce($type, $p, $res);
        }
        $log[] = $type . ' ' . $p['key'] . ': ' . $res['paid'] . ' paid ' . number_format($res['total'], 4);
    }
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        BitchatCache::delete('site_config');
    }
    return implode(', ', $log);
}

/** Live ranking for the leaderboard (cached 5 minutes). */
function Bc_ContestLive($type) {
    $key = 'bc_contest_live_' . $type;
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        $c = BitchatCache::get($key);
        if (is_string($c)) { $c = json_decode($c, true); }
        if (is_array($c) && isset($c['ranked'])) { return $c; }
    }
    $p = Bc_ContestPeriod($type, 'current');
    $r = Bc_ContestRanking($type, $p['start'], min(time() + 1, $p['end']));
    $bal = Bc_PotBalances();
    $pot = max(0, $bal[$type]);
    $rows = array();
    foreach ($r['ranked'] as $i => $w) {
        $rows[] = array('rank' => $i + 1, 'user_id' => $w['user_id'], 'score' => $w['score'], 'prize' => floor($pot * $w['pct'] / 100 * 1e4) / 1e4);
    }
    $out = array('period' => $p, 'pot' => $pot, 'ranked' => $rows, 'places' => count(Bc_ContestTable($type)), 'time' => time());
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        BitchatCache::set($key, json_encode($out), 300);
    }
    return $out;
}

/** Past winners of a type (most recent period first). */
function Bc_ContestPast($type, $periods = 3) {
    global $sqlConnect;
    if (!Bc_PotTablesReady()) {
        return array();
    }
    $out = array();
    $q = mysqli_query($sqlConnect, "SELECT period_key FROM Wo_Contest_Results WHERE period = '" . mysqli_real_escape_string($sqlConnect, $type) . "' GROUP BY period_key ORDER BY period_key DESC LIMIT " . intval($periods));
    while ($q && ($r = mysqli_fetch_assoc($q))) {
        $k = mysqli_real_escape_string($sqlConnect, $r['period_key']);
        $w = mysqli_query($sqlConnect, "SELECT `rank`, user_id, prize, score FROM Wo_Contest_Results WHERE period = '{$type}' AND period_key = '{$k}' ORDER BY `rank` LIMIT 10");
        $list = array();
        while ($w && ($x = mysqli_fetch_assoc($w))) { $list[] = $x; }
        $out[$r['period_key']] = $list;
    }
    return $out;
}

// ---------------------------------------------------------------- BIT budget: rate + fee

/** TRDC (before fee) converted from BIT since $since. */
function Bc_BitConvertedSince($since) {
    global $sqlConnect;
    $q = mysqli_query($sqlConnect, "SELECT COALESCE(SUM(trdc_amount / GREATEST(1 - fee_percent / 100, 0.01)), 0) AS t FROM Wo_TRDC_Conversions WHERE from_token = 'BIT' AND created_at >= " . intval($since));
    return $q ? floatval(mysqli_fetch_assoc($q)['t']) : 0.0;
}

function Bc_BitBudgetEnabled() {
    return Bc_PotCfg('bit_budget_enabled') == '1';
}

/**
 * Conversion fee in percent for converting $grossTrdc now (before fee).
 * 1% while today's conversions (UTC) stay inside the daily budget; then a straight line up
 * to 50% at bit_fee_full_at x the budget. Streak discount: -0.5% per full week in a row,
 * at most -5%, never below the minimum. 0 when the budget mode is off.
 */
function Bc_BitFeeQuote($userId, $grossTrdc) {
    if (!Bc_BitBudgetEnabled()) {
        return array('fee' => 0.0, 'used' => 0.0, 'today' => 0.0, 'budget' => 0.0, 'discount' => 0.0, 'level' => 'off');
    }
    $budget = max(1, floatval(Bc_PotCfg('bit_budget_daily_trdc')));
    $min = max(0, floatval(Bc_PotCfg('bit_fee_min')));
    $max = max($min, min(90, floatval(Bc_PotCfg('bit_fee_max'))));
    $full = max(1.01, floatval(Bc_PotCfg('bit_fee_full_at')));
    $today = Bc_BitConvertedSince(intdiv(time(), 86400) * 86400);
    $used = ($today + max(0, floatval($grossTrdc))) / $budget;
    $fee = $used <= 1 ? $min : $min + ($max - $min) * min(1, ($used - 1) / ($full - 1));
    $weeks = intdiv(Bc_ActivityStreak($userId), 7);
    $disc = min(max(0, floatval(Bc_PotCfg('bit_fee_streak_max'))), $weeks * max(0, floatval(Bc_PotCfg('bit_fee_streak_discount'))));
    $fee = max($min, $fee - $disc);
    $level = $used <= 1 ? 'green' : ($used <= ($full + 1) / 2 ? 'amber' : 'red');
    return array('fee' => round($fee, 2), 'used' => round($used, 4), 'today' => round($today, 4), 'budget' => $budget, 'discount' => round($disc, 2), 'level' => $level);
}

/**
 * Budget-mode daily rate (BIT per 1 TRDC). Pure, no writes.
 *  demand = TRDC converted in the last 24h / daily budget
 *  demand > 1: rate up by min(demand - 1, 10%) (more BIT per TRDC, less TRDC goes out)
 *  demand < 0.5: rate down 5% (BIT worth a little more, to invite converting)
 *  The market price may only push the rate UP (by at most 5%), when the USD value of
 *  1 BIT would be above bit_usd_target: a price drop never makes conversions pay more TRDC.
 *  Kept inside [bit_rate_min, bit_rate_max].
 */
function Bc_BitBudgetRateNext($current, $converted24h, $avgPrice, array $c) {
    $budget = max(1, floatval(Bc_PotCfg('bit_budget_daily_trdc')));
    $demand = $converted24h / $budget;
    $f = 1.0; $note = 'demand ' . round($demand, 2) . 'x budget';
    if ($demand > 1) {
        $f = 1 + min(0.10, $demand - 1);
    } elseif ($demand < 0.5) {
        $f = 0.95;
    }
    $rate = $current * $f;
    if ($avgPrice > 0 && $c['usd_target'] > 0) {
        $peg = $avgPrice / $c['usd_target'];
        if ($peg > $rate) {
            $rate = min($peg, $rate * 1.05);
            $note .= ', price guide +' . round(($rate / ($current * $f) - 1) * 100, 1) . '%';
        }
    }
    if ($rate < $c['min'] || $rate > $c['max']) {
        $rate = max($c['min'], min($c['max'], $rate));
        $note .= ', held inside the floor/ceiling';
    }
    return array('rate' => round($rate, 2), 'demand' => $demand, 'note' => $note);
}

/** 7-day average of the hourly price samples taken from the main pool only. */
function Bc_BitPriceAverage7d() {
    global $sqlConnect;
    $q = mysqli_query($sqlConnect, "SELECT AVG(price) AS p, COUNT(*) AS n FROM Wo_TRDC_Price_Samples WHERE created_at >= " . (time() - 7 * 86400) . " AND source IN ('geckoterminal','dexscreener')");
    $r = $q ? mysqli_fetch_assoc($q) : null;
    return array('avg' => floatval($r['p'] ?? 0), 'samples' => intval($r['n'] ?? 0));
}

/** Tips: share of each tip that goes to the pot (0 = off). */
function Bc_PotTipPercent() {
    if (!Bc_PotEnabled()) {
        return 0.0;
    }
    return max(0, min(50, floatval(Bc_PotCfg('pot_tips_percent'))));
}
