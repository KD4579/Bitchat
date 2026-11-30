<?php
// TRDC Post Boost — pay a fixed USD amount (trdc_boost_cost_usd, default $0.01) in TRDC
// at the live TRDC price to boost your own post in the ranked feed for trdc_boost_duration_hours.
//   GET/POST s=quote  → current price quote, charges nothing
//   POST post_id      → boost (cost is always recomputed here, never taken from the client)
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

    $quote  = Bc_TrdcBoostQuote();
    $userId = intval($wo['user']['user_id']);

    if ($s == 'quote') {
        $wallet = floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet'));
        echo json_encode(array(
            'status'    => $quote['trdc_cost'] > 0 ? 200 : 400,
            'message'   => $quote['trdc_cost'] > 0 ? '' : 'TRDC price is unavailable. Please try again in a minute.',
            'trdc_cost' => $quote['trdc_cost'],
            'usd_cost'  => $quote['usd_cost'],
            'price'     => $quote['price'],
            'hours'     => $quote['hours'],
            'balance'   => round($wallet, 2),
        ));
        exit();
    }

    $postId = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    if ($postId <= 0) {
        $data['message'] = 'Invalid post';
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
    if (!empty($post['trdc_boosted']) && $post['trdc_boost_expires'] > time()) {
        $data['message'] = 'This post is already boosted.';
        echo json_encode($data);
        exit();
    }

    $boostCost = floatval($quote['trdc_cost']);
    if ($boostCost <= 0) {
        $data['message'] = 'TRDC price is unavailable. Please try again in a minute.';
        echo json_encode($data);
        exit();
    }
    $boostHours = intval($quote['hours']);
    $expires    = time() + $boostHours * 3600;
    $safeCost   = number_format($boostCost, 2, '.', '');

    // Debit and boost atomically (no double-spend; no boost without payment)
    mysqli_begin_transaction($sqlConnect);
    $debit = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet - {$safeCost} WHERE user_id = {$userId} AND wallet >= {$safeCost}");
    if (!$debit || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $data['message'] = 'Not enough TRDC. You need ' . $safeCost . ' TRDC ($' . $quote['usd_cost'] . ').';
        echo json_encode($data);
        exit();
    }
    $boost = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET trdc_boosted = 1, trdc_boost_expires = {$expires} WHERE id = {$postId} AND (trdc_boosted = 0 OR trdc_boost_expires <= " . time() . ")");
    if (!$boost || mysqli_affected_rows($sqlConnect) === 0) {
        mysqli_rollback($sqlConnect);
        $data['message'] = 'This post is already boosted.';
        echo json_encode($data);
        exit();
    }
    $note = mysqli_real_escape_string($sqlConnect, 'Boosted post #' . $postId . ' for ' . $boostHours . 'h ($' . $quote['usd_cost'] . ' at $' . rtrim(rtrim(number_format($quote['price'], 10, '.', ''), '0'), '.') . '/TRDC)');
    mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'TRDC_BOOST', {$safeCost}, '{$note}')");
    mysqli_commit($sqlConnect);

    cache($userId, 'users', 'delete');
    $newBalance = floatval($db->where('user_id', $userId)->getValue(T_USERS, 'wallet'));

    echo json_encode(array(
        'status'      => 200,
        'message'     => 'Post boosted for ' . $boostHours . ' hours! Charged ' . $safeCost . ' TRDC.',
        'charged'     => floatval($safeCost),
        'price'       => $quote['price'],
        'new_balance' => round($newBalance, 2),
        'expires'     => $expires,
        'hours'       => $boostHours,
    ));
    exit();
}
