<?php
// +------------------------------------------------------------------------+
// | Bitchat TRDC wallet helpers (2026-12-18)
// | - Live USD prices for BNB and USDT (TRDC comes from Bc_GetTrdcPriceInfo)
// | - USDT / BNB -> TRDC conversion at the live rate (withdrawals are TRDC only)
// | - Withdrawal risk check: flags suspicious claims for admin review
// | - Sweep of the old hidden `balance` column into the TRDC wallet
// +------------------------------------------------------------------------+

/** Tokens that can be converted to TRDC, and the Wo_Users column holding each. */
function Bc_ConvertTokens() {
    return array(
        'USDT' => array('column' => 'balance_usdt', 'decimals' => 4),
        'BNB'  => array('column' => 'balance_bnb',  'decimals' => 8),
    );
}

/**
 * Live USD prices of BNB and USDT. GeckoTerminal first, then Binance / CoinGecko.
 * Cached 60s (Redis, else cache/ file). Returns price 0 for a token with no price
 * younger than 5 minutes: callers must then refuse to convert.
 */
function Bc_GetTokenUsdPrices() {
    $key  = 'bc_token_usd_prices';
    $file = __DIR__ . '/../../cache/bc_token_usd_prices.json';
    $now  = time();
    $saved = null;
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        $saved = BitchatCache::get($key);
        if (is_string($saved)) {
            $saved = json_decode($saved, true);
        }
    }
    if (empty($saved) && is_file($file)) {
        $saved = json_decode((string) @file_get_contents($file), true);
    }
    if (!empty($saved['BNB']) && !empty($saved['USDT']) && ($now - intval($saved['time'])) < 60) {
        return $saved;
    }
    $bnb = 0;
    $usdt = 0;
    $source = '';
    $gt = Bc_TrdcFetchJson('https://api.geckoterminal.com/api/v2/simple/networks/bsc/token_price/0xbb4cdb9cbd36b01bd1cbaebf2de08d9173bc095c,0x55d398326f99059ff775485246999027b3197955');
    if (!empty($gt['data']['attributes']['token_prices'])) {
        $tp   = array_change_key_case($gt['data']['attributes']['token_prices'], CASE_LOWER);
        $bnb  = floatval($tp['0xbb4cdb9cbd36b01bd1cbaebf2de08d9173bc095c'] ?? 0);
        $usdt = floatval($tp['0x55d398326f99059ff775485246999027b3197955'] ?? 0);
        $source = 'geckoterminal';
    }
    if ($bnb <= 0) {
        $bn = Bc_TrdcFetchJson('https://api.binance.com/api/v3/ticker/price?symbol=BNBUSDT');
        if (!empty($bn['price'])) {
            $bnb = floatval($bn['price']);
            $source = 'binance';
        }
    }
    if ($bnb <= 0 || $usdt <= 0) {
        $cg = Bc_TrdcFetchJson('https://api.coingecko.com/api/v3/simple/price?ids=binancecoin,tether&vs_currencies=usd');
        if ($bnb <= 0 && !empty($cg['binancecoin']['usd'])) {
            $bnb = floatval($cg['binancecoin']['usd']);
            $source = 'coingecko';
        }
        if ($usdt <= 0 && !empty($cg['tether']['usd'])) {
            $usdt = floatval($cg['tether']['usd']);
        }
    }
    // USDT is a dollar stablecoin: a reading far from $1 is a bad feed, not a real price
    if ($usdt < 0.9 || $usdt > 1.1) {
        $usdt = 0;
    }
    if ($bnb > 0 && $usdt > 0) {
        $fresh = array('BNB' => $bnb, 'USDT' => $usdt, 'source' => $source, 'time' => $now);
        if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
            BitchatCache::set($key, json_encode($fresh), 600);
        }
        @file_put_contents($file, json_encode($fresh), LOCK_EX);
        return $fresh;
    }
    if (!empty($saved['BNB']) && !empty($saved['USDT']) && ($now - intval($saved['time'])) < 300) {
        $saved['stale'] = true;
        return $saved;
    }
    return array('BNB' => 0, 'USDT' => 0, 'source' => 'none', 'time' => $now);
}

/**
 * Can the withdrawal wallet pay the network fee? (BC 2026-12-26) Returns the message for members when its BNB
 * is below what the sender program needs (nodejs/withdrawal-processor stops under 0.005), else ''.
 * Public balance, cached 5 minutes; if it cannot be read we do not claim that it is empty.
 */
function Bc_WithdrawalGasNotice() {
    static $notice = null;
    if ($notice !== null) { return $notice; }
    $sender = '0xD757858caBeF0FB38E21630b2971171F15E660F3';
    $file   = __DIR__ . '/../../cache/bc_withdraw_bnb.json';
    $saved  = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (!is_array($saved) || time() - intval($saved['time'] ?? 0) >= 300) {
        $bnb = null;
        foreach (array('https://bsc-dataseed1.binance.org', 'https://bsc-dataseed1.defibit.io') as $rpc) {
            $ch = curl_init($rpc);
            curl_setopt_array($ch, array(
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode(array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'eth_getBalance', 'params' => array($sender, 'latest'))),
                CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT        => 3,
            ));
            $r = json_decode((string) curl_exec($ch), true);
            curl_close($ch);
            if (is_string($r['result'] ?? null) && preg_match('/^0x[0-9a-f]+$/i', $r['result'])) {
                $bnb = hexdec($r['result']) / 1e18;
                break;
            }
        }
        // Not readable: remember that too, so that pages do not wait on every view
        $saved = array('bnb' => $bnb, 'time' => time());
        @file_put_contents($file, json_encode($saved), LOCK_EX);
    }
    $low = isset($saved['bnb']) && is_numeric($saved['bnb']) && $saved['bnb'] < 0.005;
    return $notice = $low
        ? 'Insufficient BNB balance: withdrawals are paused because our sending wallet does not have enough BNB to pay the network fee. Your TRDC stays safe in your Bitchat wallet. Please try again later.'
        : '';
}

function Bc_ConvertConfig() {
    global $wo;
    return array(
        'enabled'     => (($wo['config']['trdc_convert_enabled'] ?? '1') == '1'),
        'fee_percent' => max(0, min(20, floatval($wo['config']['trdc_convert_fee_percent'] ?? 1))),
        'min_usd'     => max(0, floatval($wo['config']['trdc_convert_min_usd'] ?? 1)),
        'max_usd_day' => max(0, floatval($wo['config']['trdc_convert_max_usd_day'] ?? 1000)),
    );
}

/** USD the user has converted since UTC midnight. */
function Bc_ConvertUsedTodayUsd($userId) {
    global $sqlConnect;
    $todayStart = (int) (time() / 86400) * 86400;
    $q = mysqli_query($sqlConnect, "SELECT COALESCE(SUM(usd_value), 0) AS total FROM Wo_TRDC_Conversions WHERE user_id = " . intval($userId) . " AND created_at >= {$todayStart}");
    return $q ? floatval(mysqli_fetch_assoc($q)['total']) : 0;
}

/**
 * Price a conversion. Returns array('ok'=>true, ...) or array('ok'=>false, 'message'=>...).
 * Nothing is changed.
 */
function Bc_ConvertQuote($userId, $token, $amount) {
    global $sqlConnect;
    $tokens = Bc_ConvertTokens();
    $token  = strtoupper((string) $token);
    if (!isset($tokens[$token])) {
        return array('ok' => false, 'message' => 'Only USDT and BNB can be converted to TRDC.');
    }
    $cfg = Bc_ConvertConfig();
    if (!$cfg['enabled']) {
        return array('ok' => false, 'message' => 'Conversion is switched off for now.');
    }
    $dec    = $tokens[$token]['decimals'];
    $factor = pow(10, $dec);
    $amount = floor(floatval($amount) * $factor) / $factor;
    if ($amount <= 0) {
        return array('ok' => false, 'message' => 'Enter an amount to convert.');
    }
    $col = $tokens[$token]['column'];
    $q   = mysqli_query($sqlConnect, "SELECT `{$col}` AS bal FROM " . T_USERS . " WHERE user_id = " . intval($userId) . " LIMIT 1");
    $bal = ($q && ($r = mysqli_fetch_assoc($q))) ? floatval($r['bal']) : 0;
    if ($amount > $bal + 1e-9) {
        return array('ok' => false, 'message' => 'You have only ' . rtrim(rtrim(number_format($bal, $dec, '.', ''), '0'), '.') . ' ' . $token . '.');
    }
    $prices = Bc_GetTokenUsdPrices();
    $tokenUsd = floatval($prices[$token] ?? 0);
    $trdcInfo = Bc_GetTrdcPriceInfo();
    $trdcUsd  = floatval($trdcInfo['price'] ?? 0);
    if ($tokenUsd <= 0 || $trdcUsd <= 0 || !empty($trdcInfo['stale'])) {
        return array('ok' => false, 'message' => 'Live prices are unavailable right now. Please try again in a minute.');
    }
    $usd = $amount * $tokenUsd;
    if ($usd < $cfg['min_usd']) {
        return array('ok' => false, 'message' => 'The smallest conversion is $' . number_format($cfg['min_usd'], 2) . ' worth.');
    }
    $used = Bc_ConvertUsedTodayUsd($userId);
    if ($cfg['max_usd_day'] > 0 && $used + $usd > $cfg['max_usd_day']) {
        $left = max(0, $cfg['max_usd_day'] - $used);
        return array('ok' => false, 'message' => 'Daily conversion limit is $' . number_format($cfg['max_usd_day'], 2) . '. You can convert $' . number_format($left, 2) . ' more today.');
    }
    $feeUsd = $usd * $cfg['fee_percent'] / 100;
    $trdc   = floor((($usd - $feeUsd) / $trdcUsd) * 10000) / 10000;
    if ($trdc <= 0) {
        return array('ok' => false, 'message' => 'Amount too small.');
    }
    return array(
        'ok'          => true,
        'token'       => $token,
        'amount'      => $amount,
        'token_usd'   => $tokenUsd,
        'trdc_usd'    => $trdcUsd,
        'usd_value'   => round($usd, 6),
        'fee_percent' => $cfg['fee_percent'],
        'fee_usd'     => round($feeUsd, 6),
        'trdc'        => $trdc,
        'rate'        => $tokenUsd / $trdcUsd, // TRDC per 1 token, before fee
    );
}

/**
 * Carry out a quote. Balances change in one DB transaction; the token balance must still cover it.
 * Returns array('ok'=>bool, 'message'=>..., 'trdc'=>..., 'id'=>...).
 */
function Bc_ConvertExecute($userId, array $quote) {
    global $sqlConnect;
    $tokens = Bc_ConvertTokens();
    if (empty($quote['ok']) || !isset($tokens[$quote['token']])) {
        return array('ok' => false, 'message' => 'Invalid quote.');
    }
    $userId = intval($userId);
    $col    = $tokens[$quote['token']]['column'];
    $dec    = $tokens[$quote['token']]['decimals'];
    $amount = sprintf('%.' . $dec . 'F', $quote['amount']);
    $trdc   = sprintf('%.8F', $quote['trdc']);
    $now    = time();
    mysqli_begin_transaction($sqlConnect);
    try {
        $lock = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_USERS . " WHERE user_id = {$userId} FOR UPDATE");
        if (!$lock || mysqli_num_rows($lock) === 0) {
            throw new Exception('Account not found.');
        }
        $q1 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `{$col}` = `{$col}` - {$amount}, `wallet` = ROUND(CAST(`wallet` AS DECIMAL(30,8)) + {$trdc}, 8) WHERE user_id = {$userId} AND `{$col}` >= {$amount}");
        if (!$q1 || mysqli_affected_rows($sqlConnect) !== 1) {
            throw new Exception('Your ' . $quote['token'] . ' balance is too low.');
        }
        $tok = $quote['token'];
        $q2 = mysqli_query($sqlConnect, "INSERT INTO Wo_TRDC_Conversions (user_id, from_token, from_amount, token_usd, trdc_usd, usd_value, fee_percent, trdc_amount, created_at) VALUES ({$userId}, '{$tok}', {$amount}, " . sprintf('%.10F', $quote['token_usd']) . ", " . sprintf('%.12F', $quote['trdc_usd']) . ", " . sprintf('%.6F', $quote['usd_value']) . ", " . sprintf('%.2F', $quote['fee_percent']) . ", {$trdc}, {$now})");
        if (!$q2) {
            throw new Exception('Could not record the conversion.');
        }
        $id   = mysqli_insert_id($sqlConnect);
        $note = mysqli_real_escape_string($sqlConnect, "Converted {$amount} {$tok} to {$trdc} TRDC (#{$id})");
        mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'CONVERT_{$tok}_TRDC', {$trdc}, '{$note}')");
        mysqli_commit($sqlConnect);
    } catch (Exception $e) {
        mysqli_rollback($sqlConnect);
        return array('ok' => false, 'message' => $e->getMessage());
    }
    cache($userId, 'users', 'delete');
    return array('ok' => true, 'id' => $id, 'trdc' => floatval($trdc), 'message' => 'Converted ' . rtrim(rtrim($amount, '0'), '.') . ' ' . $quote['token'] . ' to ' . number_format($quote['trdc'], 4) . ' TRDC.');
}

/** Risk settings, with defaults. */
function Bc_WithdrawalRiskConfig() {
    global $wo;
    return array(
        'min_account_days' => max(0, intval($wo['config']['trdc_risk_min_account_days'] ?? 7)),
        'cluster_seconds'  => max(0, intval($wo['config']['trdc_risk_cluster_seconds'] ?? 120)),
        'cluster_min'      => max(1, intval($wo['config']['trdc_risk_cluster_min'] ?? 3)),
        'shared_ip_min'    => max(1, intval($wo['config']['trdc_risk_shared_ip_min'] ?? 2)),
        'large_amount'     => max(0, floatval($wo['config']['trdc_risk_large_amount'] ?? 10000)),
        'referrals_week'   => max(1, intval($wo['config']['trdc_risk_referrals_week'] ?? 5)),
    );
}

/**
 * Checks a withdrawal claim for signs of farming or multi-accounting.
 * Returns array('score' => number of flags, 'flags' => array of plain-English reasons).
 * A claim with any flag always waits for an admin; clean claims may be auto-approved.
 */
function Bc_WithdrawalRiskCheck($userId, $amount, $address) {
    global $sqlConnect, $wo;
    $userId = intval($userId);
    $cfg    = Bc_WithdrawalRiskConfig();
    $flags  = array();
    $now    = time();
    $q = mysqli_query($sqlConnect, "SELECT joined, ip_address, daily_points, point_day_expire, is_pro, active, banned FROM " . T_USERS . " WHERE user_id = {$userId} LIMIT 1");
    $u = $q ? mysqli_fetch_assoc($q) : null;
    if (empty($u)) {
        return array('score' => 1, 'flags' => array('Account not found'));
    }
    $joined = intval($u['joined']);
    if (function_exists('Wo_GetGhostAccounts') && in_array($userId, Wo_GetGhostAccounts(), true)) {
        $flags[] = 'Bitchat system (ghost) account: should never withdraw';
    }

    if ($cfg['min_account_days'] > 0 && $joined > 0 && ($now - $joined) < $cfg['min_account_days'] * 86400) {
        $flags[] = 'New account: joined ' . max(0, floor(($now - $joined) / 86400)) . ' day(s) ago (rule: under ' . $cfg['min_account_days'] . ' days)';
    }
    if (!empty($u['banned']) || $u['active'] != '1') {
        $flags[] = 'Account is banned or not activated';
    }
    if ($cfg['cluster_seconds'] > 0 && $joined > 0) {
        $w = $cfg['cluster_seconds'];
        $c = mysqli_query($sqlConnect, "SELECT COUNT(*) AS n FROM " . T_USERS . " WHERE user_id <> {$userId} AND joined BETWEEN " . ($joined - $w) . " AND " . ($joined + $w));
        $n = $c ? intval(mysqli_fetch_assoc($c)['n']) : 0;
        if ($n >= $cfg['cluster_min']) {
            $flags[] = $n . ' other accounts were created within ' . $w . ' seconds of this one (bulk sign-up)';
        }
    }
    $ip = trim((string) $u['ip_address']);
    if ($ip !== '' && $ip !== '127.0.0.1' && $ip !== '::1') {
        $safeIp = mysqli_real_escape_string($sqlConnect, $ip);
        $c = mysqli_query($sqlConnect, "SELECT COUNT(*) AS n FROM " . T_USERS . " WHERE user_id <> {$userId} AND ip_address = '{$safeIp}'");
        $n = $c ? intval(mysqli_fetch_assoc($c)['n']) : 0;
        if ($n >= $cfg['shared_ip_min']) {
            $flags[] = $n . ' other accounts use the same IP address (' . $ip . ')';
        }
    }
    $addr = strtolower(trim((string) $address));
    if ($addr !== '') {
        $safeAddr = mysqli_real_escape_string($sqlConnect, $addr);
        $c = mysqli_query($sqlConnect, "SELECT COUNT(DISTINCT user_id) AS n FROM (SELECT user_id FROM " . T_TRDC_WITHDRAWALS . " WHERE LOWER(wallet_address) = '{$safeAddr}' AND user_id <> {$userId} UNION SELECT user_id FROM " . T_USERS . " WHERE LOWER(wallet_address) = '{$safeAddr}' AND user_id <> {$userId}) t");
        $n = $c ? intval(mysqli_fetch_assoc($c)['n']) : 0;
        if ($n > 0) {
            $flags[] = 'Withdrawal address is also used by ' . $n . ' other account(s)';
        }
    }
    $limit = !empty($u['is_pro']) ? floatval($wo['config']['pro_day_limit'] ?? 0) : floatval($wo['config']['free_day_limit'] ?? 0);
    if ($limit > 0 && intval($u['point_day_expire']) > $now && floatval($u['daily_points']) >= 0.9 * $limit) {
        $flags[] = 'Earned ' . number_format(floatval($u['daily_points'])) . ' BIT today, at the daily cap of ' . number_format($limit) . ' (farming pattern)';
    }
    $c = mysqli_query($sqlConnect, "SELECT COUNT(*) AS n, SUM(ip_address = '" . mysqli_real_escape_string($sqlConnect, $ip) . "' AND ip_address <> '') AS same_ip FROM " . T_USERS . " WHERE referrer = {$userId} AND joined >= " . ($now - 7 * 86400));
    if ($c && ($r = mysqli_fetch_assoc($c))) {
        if (intval($r['n']) >= $cfg['referrals_week']) {
            $flags[] = 'Referred ' . intval($r['n']) . ' new accounts in the last 7 days';
        }
        if (intval($r['same_ip']) > 0) {
            $flags[] = intval($r['same_ip']) . ' referred account(s) share this user\'s IP address';
        }
    }
    if ($cfg['large_amount'] > 0 && floatval($amount) >= $cfg['large_amount']) {
        $flags[] = 'Large amount: ' . number_format(floatval($amount), 2) . ' TRDC (rule: ' . number_format($cfg['large_amount']) . ' or more)';
    }
    return array('score' => count($flags), 'flags' => $flags);
}

/**
 * Move anything left in the old hidden `balance` column into the TRDC wallet.
 * Old code paths (store sales, legacy gateways) can still credit `balance`; cron runs this
 * every few minutes so it always ends up where users can see and use it.
 * Returns the number of users moved.
 */
function Bc_SweepBalanceToWallet($limit = 500) {
    global $sqlConnect;
    $limit = max(1, intval($limit));
    $moved = 0;
    // Ghost (system) accounts are left out: their BIT came from automatic reactions
    $ghosts = function_exists('Wo_GetGhostAccounts') ? Wo_GetGhostAccounts() : array();
    $skip   = empty($ghosts) ? '' : ' AND user_id NOT IN (' . implode(',', array_map('intval', $ghosts)) . ')';
    $q = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_USERS . " WHERE CAST(balance AS DECIMAL(30,8)) > 0{$skip} LIMIT {$limit}");
    if (!$q) {
        return 0;
    }
    while ($row = mysqli_fetch_assoc($q)) {
        $uid = intval($row['user_id']);
        mysqli_begin_transaction($sqlConnect);
        $l = mysqli_query($sqlConnect, "SELECT CAST(balance AS DECIMAL(30,8)) AS b FROM " . T_USERS . " WHERE user_id = {$uid} FOR UPDATE");
        $b = ($l && ($r = mysqli_fetch_assoc($l))) ? $r['b'] : '0';
        if (floatval($b) <= 0) {
            mysqli_rollback($sqlConnect);
            continue;
        }
        $ok = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) + {$b}, 8), balance = '0' WHERE user_id = {$uid}");
        $ok = $ok && mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$uid}, 'EARNED_TO_WALLET', {$b}, 'Earned TRDC (BIT) moved into the TRDC wallet')");
        if ($ok) {
            mysqli_commit($sqlConnect);
            cache($uid, 'users', 'delete');
            $moved++;
        } else {
            mysqli_rollback($sqlConnect);
        }
    }
    return $moved;
}

// +------------------------------------------------------------------------+
// | Automatic BIT rate (2026-12-18)
// | Keeps 1 BIT worth a fixed USD amount: BIT per TRDC = avg TRDC price / BIT USD target.
// | Hourly price samples; the rate is reset once a day from the 24h average, moving at most
// | bit_rate_max_change_pct per day, inside [bit_rate_min, bit_rate_max]. Only future earnings
// | change. Fixed TRDC rewards scale by bit_rate_reference / current rate while auto is on.
// +------------------------------------------------------------------------+

function Bc_BitRateConfig() {
    global $wo;
    return array(
        'auto'       => (($wo['config']['bit_auto_rate'] ?? '0') == '1'),
        'usd_target' => max(0, floatval($wo['config']['bit_usd_target'] ?? 0.000001)),
        'min'        => max(1, floatval($wo['config']['bit_rate_min'] ?? 10)),
        'max'        => max(1, floatval($wo['config']['bit_rate_max'] ?? 100000)),
        'max_change' => max(1, min(100, floatval($wo['config']['bit_rate_max_change_pct'] ?? 25))),
        'reference'  => max(0, floatval($wo['config']['bit_rate_reference'] ?? 100)),
        'current'    => max(0, floatval($wo['config']['dollar_to_point_cost'] ?? 100)),
    );
}

/** Factor applied to fixed TRDC rewards: 1 when auto rate is off. */
function Bc_RewardScale() {
    $c = Bc_BitRateConfig();
    if (!$c['auto'] || $c['reference'] <= 0 || $c['current'] <= 0) {
        return 1.0;
    }
    return $c['reference'] / $c['current'];
}

/** A fixed reward (set at the reference rate) in TRDC at today's rate. */
function Bc_ScaleReward($amount) {
    return round(floatval($amount) * Bc_RewardScale(), 4);
}

/** Round to 2 significant figures: 103 -> 100, 127 -> 130, 1540 -> 1500. */
function Bc_RoundNice($x) {
    if ($x <= 0) {
        return 0;
    }
    $p = pow(10, floor(log10($x)) - 1);
    return round($x / $p) * $p;
}

function Bc_BitRateAverage($hours = 24) {
    global $sqlConnect;
    $q = mysqli_query($sqlConnect, "SELECT AVG(price) AS avg_price, COUNT(*) AS n FROM Wo_TRDC_Price_Samples WHERE created_at >= " . (time() - intval($hours) * 3600));
    $r = $q ? mysqli_fetch_assoc($q) : null;
    return array('avg' => floatval($r['avg_price'] ?? 0), 'samples' => intval($r['n'] ?? 0));
}

/**
 * Work out tomorrow's rate from an average price. Pure: no database writes.
 * Returns array('rate' => new rate, 'target' => unclamped target, 'note' => why it differs).
 */
function Bc_BitRateNext($current, $avgPrice, array $c) {
    $target = $avgPrice / $c['usd_target'];
    $lo = $current * (1 - $c['max_change'] / 100);
    $hi = $current * (1 + $c['max_change'] / 100);
    $note = '';
    $rate = Bc_RoundNice($target);
    if ($rate < $lo || $rate > $hi) {
        $rate = max($lo, min($hi, $rate));
        $note = 'limited to ' . $c['max_change'] . '% a day';
    }
    if ($rate < $c['min'] || $rate > $c['max']) {
        $rate = max($c['min'], min($c['max'], $rate));
        $note = 'held inside the floor/ceiling';
    }
    return array('rate' => round($rate, 2), 'target' => $target, 'note' => $note);
}

/** Cron: record an hourly price; once a day set the new rate. Returns a short status line. */
function Bc_BitRateCron() {
    global $sqlConnect;
    $now = time();
    $last = mysqli_query($sqlConnect, "SELECT MAX(created_at) AS t FROM Wo_TRDC_Price_Samples");
    $lastT = $last ? intval(mysqli_fetch_assoc($last)['t']) : 0;
    if ($now - $lastT >= 3300) {
        $info = Bc_GetTrdcPriceInfo();
        $p = floatval($info['price'] ?? 0);
        $minLiq = function_exists('Bc_PotCfg') ? floatval(Bc_PotCfg('bit_price_min_liquidity')) : 0;
        $liqOk  = !isset($info['liquidity']) || $minLiq <= 0 || floatval($info['liquidity']) >= $minLiq;
        if ($p > 0 && empty($info['stale']) && $liqOk) {
            mysqli_query($sqlConnect, "INSERT INTO Wo_TRDC_Price_Samples (price, source, created_at) VALUES (" . sprintf('%.12F', $p) . ", '" . mysqli_real_escape_string($sqlConnect, (string) ($info['source'] ?? '')) . "', {$now})");
        }
        mysqli_query($sqlConnect, "DELETE FROM Wo_TRDC_Price_Samples WHERE created_at < " . ($now - 90 * 86400));
    }
    $c = Bc_BitRateConfig();
    if (!$c['auto'] || $c['usd_target'] <= 0) {
        return 'auto rate off';
    }
    $lu = mysqli_query($sqlConnect, "SELECT value FROM " . T_CONFIG . " WHERE name = 'bit_rate_last_update'");
    $lastUpdate = $lu ? intval(mysqli_fetch_assoc($lu)['value'] ?? 0) : 0;
    if ($now - $lastUpdate < 86100) {
        return 'not due';
    }
    $cur = $c['current'] > 0 ? $c['current'] : 100;
    if (function_exists('Bc_BitBudgetEnabled') && Bc_BitBudgetEnabled()) {
        // Daily TRDC budget (KD 2026-12-24): demand steers the rate; the 7-day main-pool
        // price may only push it up, never make conversions pay out more TRDC.
        $avg  = Bc_BitPriceAverage7d();
        $next = Bc_BitBudgetRateNext($cur, Bc_BitConvertedSince($now - 86400), $avg['samples'] >= 24 ? $avg['avg'] : 0, $c);
    } else {
    $avg = Bc_BitRateAverage(24);
    if ($avg['samples'] < 12 || $avg['avg'] <= 0) {
        return 'waiting for price samples (' . $avg['samples'] . '/12)';
    }
    $next = Bc_BitRateNext($cur, $avg['avg'], $c);
    }
    mysqli_query($sqlConnect, "UPDATE " . T_CONFIG . " SET value = '{$now}' WHERE name = 'bit_rate_last_update'");
    if (abs($next['rate'] - $cur) > 1e-9) {
        mysqli_query($sqlConnect, "UPDATE " . T_CONFIG . " SET value = '" . $next['rate'] . "' WHERE name = 'dollar_to_point_cost'");
    }
    mysqli_query($sqlConnect, "INSERT INTO Wo_BIT_Rate_Log (old_rate, new_rate, avg_price, samples, note, created_at) VALUES ({$cur}, {$next['rate']}, " . sprintf('%.12F', $avg['avg']) . ", {$avg['samples']}, '" . mysqli_real_escape_string($sqlConnect, $next['note']) . "', {$now})");
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        BitchatCache::delete('site_config');
    }
    return 'rate ' . $cur . ' -> ' . $next['rate'];
}

// +------------------------------------------------------------------------+
// | Earn in BIT, spend in TRDC (2026-12-23)
// | Everything the site pays for activity (points, creator rewards, referrals) is BIT.
// | Members turn BIT into TRDC with the Convert button (one way only), at the live
// | BIT rate (dollar_to_point_cost = BIT per 1 TRDC). Spending is TRDC only.
// +------------------------------------------------------------------------+

/** BIT per 1 TRDC of a fixed reward amount (rewards are set in TRDC at the reference rate). */
function Bc_BitRewardFactor() {
    $c = Bc_BitRateConfig();
    return $c['reference'] > 0 ? $c['reference'] : 100;
}

/** A fixed reward amount (TRDC at the reference rate) in BIT: 24 -> 2,400 BIT. */
function Bc_RewardToBit($amount) {
    return round(floatval($amount) * Bc_BitRewardFactor(), 2);
}

/** Format a BIT amount for people: 2400 -> "2,400", 12.5 -> "12.5". */
function Bc_FormatBit($bit) {
    $bit = floatval($bit);
    return (abs($bit - round($bit)) < 0.005) ? number_format(round($bit)) : rtrim(rtrim(number_format($bit, 2), '0'), '.');
}

/**
 * Add BIT to a member's BIT balance (points). Does not count towards the daily
 * point limit (daily_points), which is only for likes/comments/posts points.
 */
function Bc_CreditBIT($userId, $bit) {
    global $sqlConnect;
    $userId = intval($userId);
    $bit    = round(floatval($bit), 2);
    if ($userId <= 0 || $bit <= 0) {
        return false;
    }
    $ok = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `points` = `points` + " . sprintf('%.2F', $bit) . " WHERE `user_id` = {$userId}");
    if ($ok && mysqli_affected_rows($sqlConnect) === 1) {
        cache($userId, 'users', 'delete');
        return true;
    }
    return false;
}

/** The member's BIT balance, read fresh from the database. */
function Bc_BitBalance($userId) {
    global $sqlConnect;
    $q = mysqli_query($sqlConnect, "SELECT `points` FROM " . T_USERS . " WHERE `user_id` = " . intval($userId) . " LIMIT 1");
    return ($q && ($r = mysqli_fetch_assoc($q))) ? floatval($r['points']) : 0;
}

function Bc_BitConvertConfig() {
    global $wo;
    return array(
        'enabled' => (($wo['config']['bit_convert_enabled'] ?? '1') == '1'),
        'min_bit' => max(1, floatval($wo['config']['bit_convert_min'] ?? 100)),
        'rate'    => max(0, floatval($wo['config']['dollar_to_point_cost'] ?? 100)), // BIT per 1 TRDC
    );
}

/** Price a BIT -> TRDC conversion. $bit = 'all' or a number. Nothing is changed. */
function Bc_BitConvertQuote($userId, $bit) {
    $cfg = Bc_BitConvertConfig();
    if (!$cfg['enabled']) {
        return array('ok' => false, 'message' => 'Converting BIT is switched off for now.');
    }
    if ($cfg['rate'] <= 0) {
        return array('ok' => false, 'message' => 'The BIT rate is not set. Please try again later.');
    }
    $balance = floor(Bc_BitBalance($userId) * 100) / 100;
    $bit     = ($bit === 'all') ? $balance : floor(floatval($bit) * 100) / 100;
    if ($bit <= 0) {
        return array('ok' => false, 'message' => 'Enter how much BIT to convert.');
    }
    if ($bit < $cfg['min_bit']) {
        return array('ok' => false, 'message' => 'The smallest conversion is ' . Bc_FormatBit($cfg['min_bit']) . ' BIT.');
    }
    if ($bit > $balance + 1e-9) {
        return array('ok' => false, 'message' => 'You have only ' . Bc_FormatBit($balance) . ' BIT.');
    }
    $gross = floor(($bit / $cfg['rate']) * 10000) / 10000;
    // Conversion fee (budget mode only, else 0): goes to the Community Pot
    $fq = function_exists('Bc_BitFeeQuote') ? Bc_BitFeeQuote($userId, $gross) : array('fee' => 0, 'level' => 'off');
    $feeTrdc = floor($gross * $fq['fee'] / 100 * 10000) / 10000;
    $trdc = round($gross - $feeTrdc, 4);
    if ($trdc <= 0) {
        return array('ok' => false, 'message' => 'Amount too small.');
    }
    return array('ok' => true, 'bit' => $bit, 'rate' => $cfg['rate'], 'gross' => $gross, 'fee_percent' => $fq['fee'], 'fee_trdc' => $feeTrdc,
        'fee_level' => $fq['level'], 'fee_discount' => $fq['discount'] ?? 0, 'trdc' => $trdc, 'balance' => $balance);
}

/**
 * Carry out a BIT -> TRDC conversion in one DB transaction. The BIT balance must still
 * cover it (a double tap converts once). $expectRate: the rate the member saw; if the
 * daily rate changed in between, nothing happens and they are asked to look again.
 */
function Bc_BitConvertExecute($userId, $bit, $expectRate = 0, $expectFee = null) {
    global $sqlConnect;
    $userId = intval($userId);
    $q = Bc_BitConvertQuote($userId, $bit);
    if (empty($q['ok'])) {
        return $q;
    }
    if ($expectRate > 0 && abs($expectRate - $q['rate']) > 1e-9) {
        return array('ok' => false, 'message' => 'The BIT rate has just changed. Please check the new amount and try again.');
    }
    if ($expectFee !== null && $expectFee !== '' && abs(floatval($expectFee) - floatval($q['fee_percent'])) > 0.005) {
        return array('ok' => false, 'message' => 'The conversion fee has just changed to ' . $q['fee_percent'] . '%. Please check the new amount and try again.');
    }
    $bitS  = sprintf('%.2F', $q['bit']);
    $trdcS = sprintf('%.8F', $q['trdc']);
    $now   = time();
    $info    = function_exists('Bc_GetTrdcPriceInfo') ? Bc_GetTrdcPriceInfo() : array();
    $trdcUsd = (!empty($info['price']) && empty($info['stale'])) ? floatval($info['price']) : 0;
    mysqli_begin_transaction($sqlConnect);
    try {
        $lock = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_USERS . " WHERE user_id = {$userId} FOR UPDATE");
        if (!$lock || mysqli_num_rows($lock) === 0) {
            throw new Exception('Account not found.');
        }
        $q1 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `points` = `points` - {$bitS}, `converted_points` = `converted_points` + {$bitS}, `wallet` = ROUND(CAST(`wallet` AS DECIMAL(30,8)) + {$trdcS}, 8) WHERE user_id = {$userId} AND `points` >= {$bitS}");
        if (!$q1 || mysqli_affected_rows($sqlConnect) !== 1) {
            throw new Exception('Your BIT balance is too low.');
        }
        $q2 = mysqli_query($sqlConnect, "INSERT INTO Wo_TRDC_Conversions (user_id, from_token, from_amount, token_usd, trdc_usd, usd_value, fee_percent, trdc_amount, created_at) VALUES ({$userId}, 'BIT', {$bitS}, " . sprintf('%.10F', $q['rate'] > 0 ? $trdcUsd / $q['rate'] : 0) . ", " . sprintf('%.12F', $trdcUsd) . ", " . sprintf('%.6F', $q['trdc'] * $trdcUsd) . ", " . sprintf('%.2F', $q['fee_percent'] ?? 0) . ", {$trdcS}, {$now})");
        if (!$q2) {
            throw new Exception('Could not record the conversion.');
        }
        $id   = mysqli_insert_id($sqlConnect);
        if (!empty($q['fee_trdc']) && $q['fee_trdc'] > 0 && function_exists('Bc_PotAdd')) {
            if (!Bc_PotAdd('convert_fee', $q['fee_trdc'], $id, 'BIT conversion fee ' . $q['fee_percent'] . '%, #' . $id)) {
                throw new Exception('Could not record the conversion fee.');
            }
        }
        $note = mysqli_real_escape_string($sqlConnect, "Converted " . Bc_FormatBit($q['bit']) . " BIT to {$trdcS} TRDC at " . $q['rate'] . " BIT/TRDC" . (!empty($q['fee_trdc']) ? " (fee " . $q['fee_percent'] . "% = " . sprintf('%.4F', $q['fee_trdc']) . " TRDC to the Community Pot)" : '') . " (#{$id})");
        $q3 = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'CONVERT_BIT_TRDC', {$trdcS}, '{$note}')");
        if (!$q3) {
            throw new Exception('Could not record the conversion.');
        }
        mysqli_commit($sqlConnect);
    } catch (Exception $e) {
        mysqli_rollback($sqlConnect);
        return array('ok' => false, 'message' => $e->getMessage());
    }
    cache($userId, 'users', 'delete');
    return array('ok' => true, 'id' => $id, 'bit' => $q['bit'], 'trdc' => $q['trdc'], 'rate' => $q['rate'], 'fee_percent' => $q['fee_percent'] ?? 0, 'fee_trdc' => $q['fee_trdc'] ?? 0,
        'message' => 'Converted ' . Bc_FormatBit($q['bit']) . ' BIT to ' . number_format($q['trdc'], 4) . ' TRDC' . (!empty($q['fee_trdc']) ? ' (fee ' . number_format($q['fee_trdc'], 4) . ' TRDC went to the Community Pot)' : '') . '.');
}

/**
 * SQL for "total earned, in BIT" over Wo_TRDC_Rewards: new rows are BIT; rows from before
 * 2026-12-23 were paid in TRDC and count at the reference rate (1 TRDC = 100 BIT).
 * $alias: table alias, e.g. 'r'. Wrap in COALESCE(..., 0) yourself if needed.
 */
function Bc_EarnedBitSql($alias = '') {
    $p = ($alias !== '') ? preg_replace('/[^a-z0-9_]/i', '', $alias) . '.' : '';
    $f = sprintf('%.4F', Bc_BitRewardFactor());
    return "SUM(IF({$p}`unit` = 'BIT', {$p}`amount`, {$p}`amount` * {$f}))";
}

/** "+2,400 BIT" or, for an old row, "+0.2400 TRDC". */
function Bc_RewardRowAmount($row) {
    if (($row['unit'] ?? 'TRDC') === 'BIT') {
        return Bc_FormatBit($row['amount']) . ' BIT';
    }
    return number_format(floatval($row['amount']), 4) . ' TRDC';
}

/** Same as Bc_EarnedBitSql, but in TRDC at the reference rate (for Tradex24's ecosystem stats). */
function Bc_EarnedTrdcSql($alias = '') {
    $p = ($alias !== '') ? preg_replace('/[^a-z0-9_]/i', '', $alias) . '.' : '';
    $f = sprintf('%.4F', Bc_BitRewardFactor());
    return "SUM(IF({$p}`unit` = 'BIT', {$p}`amount` / {$f}, {$p}`amount`))";
}
