<?php
// Refer Now (BC 2026-12-26): the one page about inviting friends and earning on Bitchat.
// /refer and /affiliates both open it. Every number comes from the live settings.
if ($wo['loggedin'] == false) {
    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
    exit();
}

$wo['description'] = $wo['config']['siteDesc'];
$wo['keywords']    = $wo['config']['siteKeywords'];
$wo['page']        = 'refer';
$wo['title']       = 'Refer & Earn';

$uid = intval($wo['user']['user_id']);
$cfg = $wo['config'];
$rf  = array();

$rf['link']    = $cfg['site_url'] . '/register?ref=' . rawurlencode($wo['user']['username']);
$rf['invited'] = intval(Wo_CountRefs($uid));
$rf['earned']  = 0;
$rf['share']   = 0;
$q = mysqli_query($sqlConnect, "SELECT COALESCE(" . Bc_EarnedBitSql() . ", 0) AS total, milestone_type FROM " . T_TRDC_REWARDS . "
    WHERE user_id = {$uid} AND milestone_type IN ('tradex24_referral','referral_fixed','referral_percent','referral_signup','referral_staking')
    GROUP BY milestone_type");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $rf['earned'] += floatval($r['total']);
    if ($r['milestone_type'] === 'referral_staking') { $rf['share'] = floatval($r['total']); }
}

// Reward Engine: only rewards that are switched on. BIT amounts, daily limits.
$rf['rewards'] = array();
$q = mysqli_query($sqlConnect, "SELECT reward_key, reward_amount, max_per_day, min_account_age_days FROM Wo_Rewards_Config WHERE enabled = 1 AND reward_amount > 0");
while ($q && ($r = mysqli_fetch_assoc($q))) {
    $rf['rewards'][$r['reward_key']] = array(
        'bit' => Bc_RewardToBit($r['reward_amount']),
        'max' => intval($r['max_per_day']),
        'age' => intval($r['min_account_age_days']),
    );
}

$rf['share_percent'] = max(0, floatval($cfg['staking_affiliate_percent'] ?? 10));

// Pro commission: AddNewRef() pays percent / 1, / 2, / 3 ... up the invite chain
$rf['pro_levels'] = array();
$proPercent = floatval($cfg['amount_percent_ref'] ?? 0);
if ($cfg['pro'] == 1 && $proPercent > 0) {
    for ($i = 1; $i <= max(1, min(10, intval($cfg['affiliate_level'] ?? 1))); $i++) {
        $rf['pro_levels'][$i] = rtrim(rtrim(number_format($proPercent / $i, 2), '0'), '.');
    }
}

$rf['bit_rate']     = floatval($cfg['dollar_to_point_cost'] ?? 100); // BIT for 1 TRDC today
$rf['bit_fee_min']  = 0;
$rf['bit_fee_max']  = 0;
if (function_exists('Bc_BitBudgetEnabled') && Bc_BitBudgetEnabled()) {
    $rf['bit_fee_min'] = floatval(Bc_PotCfg('bit_fee_min'));
    $rf['bit_fee_max'] = floatval(Bc_PotCfg('bit_fee_max'));
}
$rf['wd_on']   = ($cfg['trdc_withdrawal_enabled'] ?? '0') == '1';
$rf['wd_min']  = floatval($cfg['trdc_withdrawal_min'] ?? 0);
$rf['wd_fee']  = floatval($cfg['trdc_withdrawal_fee_percent'] ?? 0);
$rf['wd_note'] = $rf['wd_on'] ? Bc_WithdrawalGasNotice() : '';
$rf['tips_on'] = ($cfg['trdc_tip_enabled'] ?? '0') == '1';
$rf['tip_cut'] = function_exists('Bc_PotTipPercent') ? floatval(Bc_PotTipPercent()) : 0;
$rf['pot']     = function_exists('Bc_PotPublicSummary') ? Bc_PotPublicSummary() : null;

// Tradex24: set Wo_Config tradex24_trading_open = 1 once real TRDC orders AND withdrawals work there.
// Until then the page says that they are not open yet, so nobody sends money in by mistake.
$rf['tx_open'] = ($cfg['tradex24_trading_open'] ?? '0') == '1';
$rf['tx_url']  = 'https://tradex24.exchange/?utm_source=bitchat&utm_medium=refer_page';
$rf['tx_trdc'] = 'https://tradex24.exchange/trade/TRDC_USDT?utm_source=bitchat&utm_medium=refer_page';

$rf['contract'] = '0x39006641dB2d9C3618523a1778974c0D7e98e39d';
$rf['pancake']  = 'https://pancakeswap.finance/swap?outputCurrency=' . $rf['contract'] . '&chain=bsc&inputCurrency=0x55d398326f99059fF775485246999027B3197955';

$wo['refer']   = $rf;
$wo['content'] = Wo_LoadPage('refer/content');
