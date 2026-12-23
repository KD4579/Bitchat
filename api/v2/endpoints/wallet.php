<?php
// +------------------------------------------------------------------------+
// | @author Deen Doughouz (DoughouzForest)
// | @author_url 1: http://www.wowonder.com
// | @author_url 2: http://codecanyon.net/user/doughouzforest
// | @author_email: wowondersocial@gmail.com   
// +------------------------------------------------------------------------+
// | WoWonder - The Ultimate Social Networking Platform
// | Copyright (c) 2018 WoWonder. All rights reserved.
// +------------------------------------------------------------------------+

$response_data = array(
    'api_status' => 400
);

$required_fields =  array(
                        'send',
                        'top_up',
                        'pay',
                    );



if (!empty($_POST['type']) && in_array($_POST['type'], $required_fields)) {

    if ($_POST['type'] == 'send') {

        $user_id  = (!empty($_POST['user_id']) && is_numeric($_POST['user_id'])) ? $_POST['user_id'] : 0;
        $amount   = (!empty($_POST['amount']) && is_numeric($_POST['amount'])) ? $_POST['amount'] : 0;
        $userdata = $db->where('user_id', $user_id)->where('active', '1')->getOne(T_USERS);
        $wallet   = $wo['user']['wallet'];
        if (empty($user_id) || empty($amount) || empty($userdata) || empty(floatval($wallet)) || $amount < 0) {
            $error_code    = 5;
            $error_message = 'Please check your details.';
        } else if ($wallet < $amount) {
            $error_code    = 6;
            $error_message = 'The amount exceded your current wallet!';
        } else if (($bcLocked = (function_exists('Bc_PrizeLocked') ? Bc_PrizeLocked($wo['user']['user_id']) : 0)) > 0 && $wallet - $bcLocked < $amount) {
            $error_code    = 6;
            $error_message = Bc_PrizeLockMessage(Bc_PrizeLockInfo($wo['user']['user_id'], $wallet));
        } else {
            $safe_amount    = floatval($amount);
            $safe_sender_id = intval($wo['user']['user_id']);
            $safe_recv_id   = intval($user_id);
            // SECURITY: atomic deduct prevents race condition / double-spend
            $deduct = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet - {$safe_amount} WHERE user_id = {$safe_sender_id} AND wallet >= {$safe_amount} + " . sprintf('%.8F', floatval($bcLocked ?? 0)));
            if (!$deduct || mysqli_affected_rows($sqlConnect) == 0) {
                $error_code    = 6;
                $error_message = 'Insufficient wallet balance.';
            } else {
                mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = wallet + {$safe_amount} WHERE user_id = {$safe_recv_id}");
            }
            if (empty($error_code)) {
                $currency       = Wo_GetCurrency($wo['config']['ads_currency']);
                $notif_msg      = $wo['lang']['sent_you'];
                cache($safe_sender_id, 'users', 'delete');
                cache($safe_recv_id, 'users', 'delete');
                $notification_data_array = array(
                    'recipient_id' => $safe_recv_id,
                    'type' => 'sent_u_money',
                    'user_id' => $safe_sender_id,
                    'text' => "$notif_msg $safe_amount$currency!",
                    'url' => 'index.php?link1=wallet'
                );
                Wo_RegisterNotification($notification_data_array);
                $response_data = array(
                                        'api_status' => 200,
                                        'message' => "Money successfully sent."
                                    );
            }
        }


    }

    if ($_POST['type'] == 'top_up') {
        if (!empty($_POST['user_id']) && is_numeric($_POST['user_id']) && $_POST['user_id'] > 0 && !empty($_POST['amount']) && is_numeric($_POST['amount']) && $_POST['amount'] > 0) {
            // SECURITY: only allow topping up own wallet via API; admin top_up is handled via admin panel
            if (!Wo_IsAdmin()) { // SECURITY: was 'own wallet or admin', which let any user add any amount to their own wallet for free
                $error_code    = 7;
                $error_message = 'Permission denied';
            } else {
            $user   = Wo_UserData(Wo_Secure($_POST['user_id']));
            $amount = floatval($_POST['amount']);
            if (!empty($user)) {
                //increase wallet value with posted amount
                $safe_uid = intval($user['user_id']);
                $result = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `wallet` = `wallet` + " . $amount . " WHERE `user_id` = " . $safe_uid);
                if ($result) {
                    cache($safe_uid, 'users', 'delete');
                    $create_payment_log = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (`userid`, `kind`, `amount`, `notes`) VALUES (" . $safe_uid . ", 'WALLET', " . $amount . ", 'paypal')");
                }
                $response_data = array(
                                    'api_status' => 200,
                                    'message' => "The money successfully added to your wallet."
                                );
            }
            else{
                $error_code    = 7;
                $error_message = 'user not found';
            }
            } // end else (permission check passed)
        }
        else{
            $error_code    = 5;
            $error_message = 'Please check your details.';
        }

    }
    if ($_POST['type'] == 'pay') {
        try {
            payValidation();

            if ($_POST['pay_type'] == 'pro') {
                $img = $wo["pro_packages"][$_POST['pro_type']]['name'];
                $price = $wo["pro_packages"][$_POST['pro_type']]['price'];
                $pro_type        = $_POST['pro_type'];
                
                $update_array = array(
                    'is_pro' => 1,
                    'pro_time' => time(),
                    'pro_' => 1,
                    'pro_type' => $pro_type
                );
                if (in_array($pro_type, array_keys($wo['pro_packages'])) && $wo["pro_packages"][$pro_type]['verified_badge'] == 1) {
                    $update_array['verified'] = 1;
                }
                // SECURITY: take the price first, atomically (this used to grant Pro without charging,
                // and paid the referrer each time). No money taken = no upgrade.
                $bc_uid   = intval($wo['user']['user_id']);
                $bc_price = sprintf('%.8F', floatval($price));
                $bc_pts   = (false /* BC 2026-12-23: BIT is its own balance now; spending TRDC never takes BIT */ && $wo['config']['point_level_system'] == 1 && $wo['config']['point_allow_withdrawal'] == 0) ? ', points = points - ' . floatval($price * $wo['config']['dollar_to_point_cost']) : '';
                $bc_debit = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) - {$bc_price}, 8){$bc_pts} WHERE user_id = {$bc_uid} AND CAST(wallet AS DECIMAL(30,8)) >= {$bc_price}");
                if (!$bc_debit || mysqli_affected_rows($sqlConnect) !== 1) {
                    throw new Exception("please top up your wallet");
                }
                $mysqli             = Bc_GrantPro($wo['user']['user_id'], $update_array['pro_type']);

                $notes = json_encode([
                    'pro_type' => $pro_type,
                    'method_type' => 'wallet'
                ]);

                $create_payment_log = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (`userid`, `kind`, `amount`, `notes`) VALUES ({$wo['user']['user_id']}, 'PRO', {$price}, '{$notes}')");
                $create_payment     = Wo_CreatePayment($pro_type);

                if (!empty($wo['user']['referrer']) || !empty($wo['user']['ref_user_id'])) {
                    affiliateRef($price);
                }
                // (updatePoints() removed: it wrote wallet = cached wallet - price, charging a second time)
                
                cache($wo['user']['user_id'], 'users', 'delete');

                $response_data = array(
                    'api_status' => 200,
                    'message' => "upgraded to pro"
                );
            }
            elseif ($_POST['pay_type'] == 'fund') {
                $fund_id = Wo_Secure($_POST['fund_id']);
                $price   = floatval($_POST['price']);
                $amount             = $price;
                // SECURITY: take the donation from the wallet first, atomically, only if it is covered
                // (this used to allow any amount, leaving the donor negative and crediting the owner)
                $bc_uid  = intval($wo['user']['user_id']);
                $bc_amt  = sprintf('%.8F', $price);
                $bc_debit = ($price > 0) ? mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) - {$bc_amt}, 8) WHERE user_id = {$bc_uid} AND CAST(wallet AS DECIMAL(30,8)) >= {$bc_amt}") : false;
                if (!$bc_debit || mysqli_affected_rows($sqlConnect) !== 1) {
                    throw new Exception("please top up your wallet");
                }
                $notes              = mb_substr($wo['fund']->title, 0, 100, "UTF-8");
                $create_payment_log = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (`userid`, `kind`, `amount`, `notes`) VALUES ({$wo['user']['user_id']}, 'DONATE', {$amount}, '{$notes}')");
                cache($wo['user']['user_id'], 'users', 'delete');
                $admin_com          = 0;
                if (!empty($wo['config']['donate_percentage']) && is_numeric($wo['config']['donate_percentage']) && $wo['config']['donate_percentage'] > 0) {
                    $admin_com = ($wo['config']['donate_percentage'] * $amount) / 100;
                    $amount    = $amount - $admin_com;
                }
                $user_data = Wo_UserData($wo['fund']->user_id);
                $db->where('user_id', $wo['fund']->user_id)->update(T_USERS, array(
                    'balance' => $user_data['balance'] + $amount
                ));
                cache($wo['fund']->user_id, 'users', 'delete');
                $fund_raise_id           = $db->insert(T_FUNDING_RAISE, array(
                    'user_id' => $wo['user']['user_id'],
                    'funding_id' => $fund_id,
                    'amount' => $amount,
                    'time' => time()
                ));
                $post_data               = array(
                    'user_id' => Wo_Secure($wo['user']['user_id']),
                    'fund_raise_id' => $fund_raise_id,
                    'time' => time(),
                    'multi_image_post' => 0
                );
                $id                      = Wo_RegisterPost($post_data);
                $notification_data_array = array(
                    'recipient_id' => $wo['fund']->user_id,
                    'type' => 'fund_donate',
                    'url' => 'index.php?link1=show_fund&id=' . $wo['fund']->hashed_id
                );
                Wo_RegisterNotification($notification_data_array);
                $response_data = array(
                    'api_status' => 200,
                    'message' => "Payment successfully done"
                );
            }
            
        } catch (Exception $e) {
            $error_code    = 5;
            $error_message = $e->getMessage();
        }
    }

}
else{
    $error_code    = 4;
    $error_message = 'type can not be empty';
}