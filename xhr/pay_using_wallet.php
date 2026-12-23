<?php
if ($f == 'pay_using_wallet') {
    // CSRF protection for financial operations
    if (Wo_CheckSession($hash_id) !== true) {
        header("Content-type: application/json");
        echo json_encode(array('status' => 403, 'message' => 'Invalid security token'));
        exit();
    }
    $type = (isset($_POST['type']) && is_numeric($_POST['type'])) ? $_POST['type'] : false;
    $html = "";
    $data = array(
        "status" => 404,
        "html" => $html
    );
    if ($type) {
        $can_buy              = false;
        $dollar_to_point_cost = $wo['config']['dollar_to_point_cost'];
        $price                = 0;
        $points               = 0;
        $img                  = "";
        // FIX: packages are numbered (1-4); the old code looked them up by name ('star', 'hot', ...),
        // found nothing, priced Pro at 0 and upgraded for free. Also charge first, atomically.
        if (isset($wo['pro_packages'][$type]) && floatval($wo['pro_packages'][$type]['price']) > 0) {
            $img   = $wo['pro_packages'][$type]['name'];
            $price = floatval($wo['pro_packages'][$type]['price']);
            $can_buy = true;
        }
        if ($can_buy == true) {
            $safe_price  = sprintf('%.8F', $price);
            $safe_uid    = intval($wo['user']['user_id']);
            $points_dec  = '';
            if (false /* BC 2026-12-23: BIT is its own balance now; spending TRDC never takes BIT */ && $wo['config']['point_level_system'] == 1 && $wo['config']['point_allow_withdrawal'] == 0) {
                $points_dec = ', `points` = `points` - ' . floatval($price * $dollar_to_point_cost);
            }
            $query_one = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `wallet` = ROUND(CAST(`wallet` AS DECIMAL(30,8)) - {$safe_price}, 8){$points_dec} WHERE `user_id` = {$safe_uid} AND CAST(`wallet` AS DECIMAL(30,8)) >= {$safe_price}");
            if (!$query_one || mysqli_affected_rows($sqlConnect) !== 1) {
                cache($wo['user']['user_id'], 'users', 'delete');
                header("Content-type: application/json");
                echo json_encode(array('status' => 400, 'message' => $wo['lang']['please_top_up_wallet']));
                exit();
            }
            $update_array = array(
                'is_pro' => 1,
                'pro_time' => time(),
                'pro_' => 1,
                'pro_type' => $type
            );
            if (!empty($wo['pro_packages'][$type]['verified_badge']) && $wo['pro_packages'][$type]['verified_badge'] == 1) {
                $update_array['verified'] = 1;
            }
            Bc_GrantPro($wo['user']['user_id'], $update_array['pro_type']);
            $notes = mysqli_real_escape_string($sqlConnect, json_encode(array('pro_type' => $type, 'method_type' => 'wallet')));
            mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (`userid`, `kind`, `amount`, `notes`) VALUES ({$safe_uid}, 'PRO', {$safe_price}, '{$notes}')");
            affiliateRef($price); // referral commission, only after a successful charge
            cache($wo['user']['user_id'], 'users', 'delete');
            // Notify Tradex24 to grant fee discount for this Pro user (fire-and-forget)
            if (function_exists('Wo_FireTradex24FeeDiscount')) {
                Wo_FireTradex24FeeDiscount($wo['user']['user_id'], $type, 'wallet_pro_purchase');
            }
            $data['status']     = 200;
            $data['url']        = Wo_SeoLink('index.php?link1=upgraded');
        }
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
