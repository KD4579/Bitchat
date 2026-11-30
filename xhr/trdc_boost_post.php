<?php
// TRDC Post Boost — pick a tier (1h … 1 month, admin-editable in trdc_boost_tiers, priced in USD)
// and pay it in TRDC at the live TRDC price. Boosted posts fill the feed's Promoted slots.
//   s=quote          → all tiers priced now + balance + limits; charges nothing
//   POST post_id,hours → boost (price always recomputed here from the server tier table)
if ($f == 'trdc_boost_post') {
    header("Content-type: application/json");
    $data = array('status' => 400, 'message' => 'Error');

    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        $data['message'] = 'Not authorized';
        echo json_encode($data);
        exit();
    }
    if (isset($wo['config']['trdc_boost_enabled']) && $wo['config']['trdc_boost_enabled'] === '0') {
        $data['message'] = 'TRDC boosting is turned off right now.';
        echo json_encode($data);
        exit();
    }

    $userId    = intval($wo['user']['user_id']);
    $now       = time();
    $maxActive = max(1, intval(isset($wo['config']['trdc_boost_max_active']) ? $wo['config']['trdc_boost_max_active'] : 3));
    $active    = intval($db->where('user_id', $userId)->where('trdc_boosted', 1)->where('trdc_boost_expires', $now, '>')->getValue(T_POSTS, 'COUNT(*)'));

    if ($s == 'quote') {
        $q      = Bc_TrdcBoostQuote();
        $wallet = floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet'));
        $tiers  = array();
        foreach ($q['tiers'] as $t) {
            $tiers[] = array('hours' => $t['hours'], 'label' => $t['label'], 'usd' => $t['usd'], 'trdc' => $t['trdc_cost']);
        }
        echo json_encode(array(
            'status'     => ($q['price'] > 0 && !empty($tiers)) ? 200 : 400,
            'message'    => ($q['price'] > 0) ? '' : 'TRDC price is unavailable. Please try again in a minute.',
            'price'      => $q['price'],
            'tiers'      => $tiers,
            'balance'    => round($wallet, 2),
            'active'     => $active,
            'max_active' => $maxActive,
            'promo'      => Bc_TrdcBoostPromoLabel(),
        ));
        exit();
    }

    $postId = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $hours  = isset($_POST['hours']) ? intval($_POST['hours']) : 0;
    if ($postId <= 0) {
        $data['message'] = 'Invalid post';
        echo json_encode($data);
        exit();
    }
    $tier = Bc_TrdcBoostQuote($hours);
    if (empty($tier)) {
        $data['message'] = 'Please choose a boost length.';
        echo json_encode($data);
        exit();
    }

    // Only the post's owner can boost it
    $post = Wo_PostData($postId);
    if (empty($post) || $post['user_id'] != $wo['user']['user_id']) {
        $data['message'] = 'You can only boost your own posts';
        echo json_encode($data);
        exit();
    }
    if (!empty($post['trdc_boosted']) && $post['trdc_boost_expires'] > $now) {
        $data['message'] = 'This post is already boosted.';
        echo json_encode($data);
        exit();
    }
    if ($active >= $maxActive) {
        $data['message'] = 'You already have ' . $active . ' boosted posts (the limit is ' . $maxActive . '). Try again when one ends.';
        echo json_encode($data);
        exit();
    }

    $boostCost = floatval($tier['trdc_cost']);
    if ($boostCost <= 0) {
        $data['message'] = 'TRDC price is unavailable. Please try again in a minute.';
        echo json_encode($data);
        exit();
    }
    $expires  = $now + $tier['hours'] * 3600;
    $safeCost = number_format($boostCost, 2, '.', '');

    // Debit and boost atomically (no double-spend; no boost without payment)
    mysqli_begin_transaction($sqlConnect);
    $debit = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet - {$safeCost} WHERE user_id = {$userId} AND wallet >= {$safeCost}");
    if (!$debit || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $data['message'] = 'Not enough TRDC. ' . $tier['label'] . ' costs ' . $safeCost . ' TRDC ($' . $tier['usd'] . ').';
        echo json_encode($data);
        exit();
    }
    $boost = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET trdc_boosted = 1, trdc_boost_expires = {$expires} WHERE id = {$postId} AND (trdc_boosted = 0 OR trdc_boost_expires <= {$now})");
    if (!$boost || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $data['message'] = 'This post is already boosted.';
        echo json_encode($data);
        exit();
    }
    $priceTxt = rtrim(rtrim(number_format($tier['price'], 10, '.', ''), '0'), '.');
    $note = mysqli_real_escape_string($sqlConnect, 'Boosted post #' . $postId . ' for ' . $tier['label'] . ' ($' . $tier['usd'] . ' at $' . $priceTxt . '/TRDC)');
    mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'TRDC_BOOST', {$safeCost}, '{$note}')");
    mysqli_commit($sqlConnect);

    cache($userId, 'users', 'delete');
    $newBalance = floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet'));

    echo json_encode(array(
        'status'      => 200,
        'message'     => 'Post boosted for ' . $tier['label'] . '! Charged ' . $safeCost . ' TRDC.',
        'charged'     => floatval($safeCost),
        'price'       => $tier['price'],
        'new_balance' => round($newBalance, 2),
        'expires'     => $expires,
        'hours'       => $tier['hours'],
        'label'       => $tier['label'],
    ));
    exit();
}
