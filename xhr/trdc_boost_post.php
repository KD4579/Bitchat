<?php
// TRDC Post Boost + Boost Race.
// Tiers (trdc_boost_tiers, USD) are the minimum price for a length. Users may add an extra USD
// amount (paid in TRDC at the live price) to raise the boost's power ($ per hour); the strongest
// boost wins the feed's top Promoted spot, the next spot is a draw weighted by power.
//   s=quote                       → tiers priced now, balance, limits, race leaderboard
//   POST post_id, hours, extra_usd → new boost
//   s=topup, POST post_id, extra_usd → add power to your active boost (length unchanged)
if ($f == 'trdc_boost_post') {
    header("Content-type: application/json");
    $data = array('status' => 400, 'message' => 'Error');
    $bcOut = function ($arr) { echo json_encode($arr); exit(); };

    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        $bcOut(array('status' => 400, 'message' => 'Not authorized'));
    }
    if (isset($wo['config']['trdc_boost_enabled']) && $wo['config']['trdc_boost_enabled'] === '0') {
        $bcOut(array('status' => 400, 'message' => 'TRDC boosting is turned off right now.'));
    }

    $userId    = intval($wo['user']['user_id']);
    $now       = time();
    $raceOn    = Bc_TrdcBoostRaceOn();
    $maxExtra  = max(0, floatval(isset($wo['config']['trdc_boost_max_extra_usd']) ? $wo['config']['trdc_boost_max_extra_usd'] : 5));
    $minTopup  = max(0.0001, floatval(isset($wo['config']['trdc_boost_min_topup_usd']) ? $wo['config']['trdc_boost_min_topup_usd'] : 0.001));
    $maxActive = max(1, intval(isset($wo['config']['trdc_boost_max_active']) ? $wo['config']['trdc_boost_max_active'] : 3));
    $active    = intval($db->where('user_id', $userId)->where('trdc_boosted', 1)->where('trdc_boost_expires', $now, '>')->getValue(T_POSTS, 'COUNT(*)'));
    $extraUsd  = $raceOn ? round(min($maxExtra, max(0, floatval(isset($_POST['extra_usd']) ? $_POST['extra_usd'] : 0))), 4) : 0;
    $postId    = isset($_POST['post_id']) ? intval($_POST['post_id']) : (isset($_GET['post_id']) ? intval($_GET['post_id']) : 0);

    $raceView = function ($limit = 5) {
        $out = array();
        foreach (Bc_TrdcBoostLeaderboard($limit) as $r) {
            $out[] = array('rank' => $r['rank'], 'post_id' => $r['post_id'], 'power' => round($r['power'], 6), 'left' => $r['left']);
        }
        return $out;
    };

    // ------------------------------------------------------------------ quote
    if ($s == 'quote') {
        $q      = Bc_TrdcBoostQuote();
        $wallet = floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet'));
        $tiers  = array();
        foreach ($q['tiers'] as $t) {
            $tiers[] = array('hours' => $t['hours'], 'label' => $t['label'], 'usd' => $t['usd'], 'trdc' => $t['trdc_cost']);
        }
        $mine = null;
        if ($postId > 0) {
            $p = $db->where('id', $postId)->where('user_id', $userId)->getOne(T_POSTS, array('id', 'trdc_boosted', 'trdc_boost_usd', 'trdc_boost_started', 'trdc_boost_expires'));
            if ($p && $p->trdc_boosted == 1 && $p->trdc_boost_expires > $now) {
                $row   = (array) $p;
                $power = Bc_TrdcBoostPower($row);
                $rank  = Bc_TrdcBoostRankFor($power, $postId);
                $mine  = array('power' => round($power, 6), 'rank' => $rank['rank'], 'of' => $rank['of'], 'left' => $p->trdc_boost_expires - $now,
                               'hours' => max(1, ($p->trdc_boost_expires - $p->trdc_boost_started) / 3600), 'usd' => floatval($p->trdc_boost_usd));
            }
        }
        $bcOut(array(
            'status'     => ($q['price'] > 0 && !empty($tiers)) ? 200 : 400,
            'message'    => ($q['price'] > 0) ? '' : 'TRDC price is unavailable. Please try again in a minute.',
            'price'      => $q['price'],
            'tiers'      => $tiers,
            'balance'    => round($wallet, 2),
            'active'     => $active,
            'max_active' => $maxActive,
            'promo'      => Bc_TrdcBoostPromoLabel(),
            'race'       => $raceOn ? $raceView(5) : array(),
            'race_on'    => $raceOn,
            'max_extra'  => $maxExtra,
            'min_topup'  => $minTopup,
            'mine'       => $mine,
        ));
    }

    // ------------------------------------------------------------------ admin: free boost of any post
    if ($s == 'admin_boost') {
        if (!Wo_IsAdmin()) {
            $bcOut(array('status' => 400, 'message' => 'Only admins can do this.'));
        }
        $hours = isset($_POST['hours']) ? intval($_POST['hours']) : 0;
        $tier  = null;
        foreach (Bc_TrdcBoostTiers(true) as $t) {
            if ($t['hours'] === $hours) { $tier = $t; }
        }
        $post = $postId > 0 ? Wo_PostData($postId) : null;
        if (empty($post) || empty($post['user_id'])) {
            $bcOut(array('status' => 400, 'message' => 'Post not found.'));
        }
        if (empty($tier)) {
            $bcOut(array('status' => 400, 'message' => 'Please choose a boost length.'));
        }
        if (!empty($post['trdc_boosted']) && $post['trdc_boost_expires'] > $now) {
            $bcOut(array('status' => 400, 'message' => 'This post is already boosted.'));
        }
        $ownerId  = intval($post['user_id']);
        $totalUsd = $tier['usd'] + $extraUsd; // free: the power is set as if this was paid, no TRDC is charged
        $expires  = $now + $tier['hours'] * 3600;
        $safeUsd  = number_format($totalUsd, 6, '.', '');
        $ok = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET trdc_boosted = 1, trdc_boost_expires = {$expires}, trdc_boost_started = {$now}, trdc_boost_usd = {$safeUsd}
            WHERE id = {$postId} AND (trdc_boosted = 0 OR trdc_boost_expires <= {$now})");
        if (!$ok || mysqli_affected_rows($sqlConnect) === 0) {
            $bcOut(array('status' => 400, 'message' => 'This post is already boosted.'));
        }
        $power = $totalUsd / $tier['hours'];
        $note  = mysqli_real_escape_string($sqlConnect, 'Free admin boost of post #' . $postId . ' for ' . $tier['label'] . ' by admin #' . $userId . ' (power $' . round($power, 6) . '/h)');
        mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$ownerId}, 'ADMIN_BOOST', 0, '{$note}')");

        $postUrl = rtrim($wo['config']['site_url'], '/') . '/post/' . $postId;
        if ($ownerId !== $userId) {
            Wo_RegisterNotification(array(
                'recipient_id' => $ownerId,
                'type'         => 'remaining',
                'text'         => 'Your post was boosted by the Bitchat team for ' . $tier['label'] . ', free of cost. Keep it up!',
                'url'          => 'index.php?link1=post&id=' . $postId,
            ));
        }
        $mail = 'not requested';
        if (!empty($_POST['notify']) && $_POST['notify'] !== '0') {
            $mail = Bc_SendAdminBoostEmail($ownerId, $postUrl, $tier['label']);
        }
        $rank = Bc_TrdcBoostRankFor($power, $postId);
        $bcOut(array(
            'status'  => 200,
            'message' => 'Boosted free for ' . $tier['label'] . ' (#' . $rank['rank'] . ' of ' . $rank['of'] . '). Email: ' . $mail . '.',
            'label'   => $tier['label'],
            'rank'    => $rank['rank'],
            'of'      => $rank['of'],
            'email'   => $mail,
        ));
    }

    if ($postId <= 0) {
        $bcOut(array('status' => 400, 'message' => 'Invalid post'));
    }
    $post = Wo_PostData($postId);
    if (empty($post) || $post['user_id'] != $wo['user']['user_id']) {
        $bcOut(array('status' => 400, 'message' => 'You can only boost your own posts'));
    }
    $price = Bc_GetTrdcUsdPrice();
    if ($price <= 0) {
        $bcOut(array('status' => 400, 'message' => 'TRDC price is unavailable. Please try again in a minute.'));
    }
    $priceTxt = rtrim(rtrim(number_format($price, 10, '.', ''), '0'), '.');
    $floor    = floatval(isset($wo['config']['trdc_boost_cost']) ? $wo['config']['trdc_boost_cost'] : 0);

    // ------------------------------------------------------------------ top up
    if ($s == 'topup') {
        if (!$raceOn) {
            $bcOut(array('status' => 400, 'message' => 'The boost race is turned off right now.'));
        }
        if (empty($post['trdc_boosted']) || $post['trdc_boost_expires'] <= $now) {
            $bcOut(array('status' => 400, 'message' => 'This post has no active boost to top up.'));
        }
        if ($extraUsd < $minTopup) {
            $bcOut(array('status' => 400, 'message' => 'The smallest top-up is $' . $minTopup . '.'));
        }
        $cost     = ceil(($extraUsd / $price) * 100) / 100;
        $safeCost = number_format($cost, 2, '.', '');
        $safeUsd  = number_format($extraUsd, 6, '.', '');
        mysqli_begin_transaction($sqlConnect);
        $debit = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet - {$safeCost} WHERE user_id = {$userId} AND wallet >= {$safeCost}");
        if (!$debit || mysqli_affected_rows($sqlConnect) === 0) {
            mysqli_rollback($sqlConnect);
            $bcOut(array('status' => 400, 'message' => 'Not enough TRDC. This top-up costs ' . $safeCost . ' TRDC ($' . $extraUsd . ').'));
        }
        $up = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET trdc_boost_usd = trdc_boost_usd + {$safeUsd} WHERE id = {$postId} AND user_id = {$userId} AND trdc_boosted = 1 AND trdc_boost_expires > {$now}");
        if (!$up || mysqli_affected_rows($sqlConnect) === 0) {
            mysqli_rollback($sqlConnect);
            $bcOut(array('status' => 400, 'message' => 'This boost just ended. Nothing was charged.'));
        }
        $row   = array('trdc_boost_usd' => floatval($post['trdc_boost_usd']) + $extraUsd, 'trdc_boost_started' => $post['trdc_boost_started'], 'trdc_boost_expires' => $post['trdc_boost_expires']);
        $power = Bc_TrdcBoostPower($row);
        $note  = mysqli_real_escape_string($sqlConnect, 'Top-up post #' . $postId . ' +$' . $extraUsd . ' (power $' . round($power, 6) . '/h, at $' . $priceTxt . '/TRDC)');
        mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'TRDC_BOOST_TOPUP', {$safeCost}, '{$note}')");
        mysqli_commit($sqlConnect);
        cache($userId, 'users', 'delete');
        $rank = Bc_TrdcBoostRankFor($power, $postId);
        $bcOut(array(
            'status'      => 200,
            'message'     => 'Topped up! Your boost is now #' . $rank['rank'] . ' of ' . $rank['of'] . '. Charged ' . $safeCost . ' TRDC.',
            'charged'     => floatval($safeCost),
            'power'       => round($power, 6),
            'rank'        => $rank['rank'],
            'of'          => $rank['of'],
            'new_balance' => round(floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet')), 2),
        ));
    }

    // ------------------------------------------------------------------ new boost
    $hours = isset($_POST['hours']) ? intval($_POST['hours']) : 0;
    $tier  = Bc_TrdcBoostQuote($hours);
    if (empty($tier)) {
        $bcOut(array('status' => 400, 'message' => 'Please choose a boost length.'));
    }
    if (!empty($post['trdc_boosted']) && $post['trdc_boost_expires'] > $now) {
        $bcOut(array('status' => 400, 'message' => 'This post is already boosted. Use Top up to raise it.'));
    }
    if ($active >= $maxActive) {
        $bcOut(array('status' => 400, 'message' => 'You already have ' . $active . ' boosted posts (the limit is ' . $maxActive . '). Try again when one ends.'));
    }
    $totalUsd  = $tier['usd'] + $extraUsd;
    $boostCost = max($floor, ceil(($totalUsd / $price) * 100) / 100);
    $expires   = $now + $tier['hours'] * 3600;
    $safeCost  = number_format($boostCost, 2, '.', '');
    $safeUsd   = number_format($totalUsd, 6, '.', '');

    // Debit and boost atomically (no double-spend; no boost without payment)
    mysqli_begin_transaction($sqlConnect);
    $debit = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet - {$safeCost} WHERE user_id = {$userId} AND wallet >= {$safeCost}");
    if (!$debit || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $bcOut(array('status' => 400, 'message' => 'Not enough TRDC. This boost costs ' . $safeCost . ' TRDC ($' . round($totalUsd, 4) . ').'));
    }
    $boost = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET trdc_boosted = 1, trdc_boost_expires = {$expires}, trdc_boost_started = {$now}, trdc_boost_usd = {$safeUsd}
        WHERE id = {$postId} AND (trdc_boosted = 0 OR trdc_boost_expires <= {$now})");
    if (!$boost || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $bcOut(array('status' => 400, 'message' => 'This post is already boosted.'));
    }
    $power = $totalUsd / $tier['hours'];
    $note  = mysqli_real_escape_string($sqlConnect, 'Boosted post #' . $postId . ' for ' . $tier['label'] . ' ($' . $tier['usd'] . ($extraUsd > 0 ? ' + race $' . $extraUsd : '') . ', power $' . round($power, 6) . '/h, at $' . $priceTxt . '/TRDC)');
    mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'TRDC_BOOST', {$safeCost}, '{$note}')");
    mysqli_commit($sqlConnect);

    cache($userId, 'users', 'delete');
    $rank = Bc_TrdcBoostRankFor($power, $postId);
    $bcOut(array(
        'status'      => 200,
        'message'     => 'Post boosted for ' . $tier['label'] . ($raceOn ? ' (#' . $rank['rank'] . ' of ' . $rank['of'] . ')' : '') . '! Charged ' . $safeCost . ' TRDC.',
        'charged'     => floatval($safeCost),
        'price'       => $price,
        'new_balance' => round(floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet')), 2),
        'expires'     => $expires,
        'hours'       => $tier['hours'],
        'label'       => $tier['label'],
        'power'       => round($power, 6),
        'rank'        => $rank['rank'],
        'of'          => $rank['of'],
    ));
}
