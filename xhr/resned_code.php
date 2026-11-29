<?php
if ($f == 'resned_code') {
    // Rate limit SMS resend: 3 per hour per IP to prevent SMS toll fraud
    if (!bitchat_rate_limit('resend_sms', get_ip_address(), 3, 3600)) {
        $errors = $wo['lang']['login_attempts'];
    }

    if (empty($errors) && isset($_POST['user_id']) && is_numeric($_POST['user_id']) && $_POST['user_id'] > 0) {
        $user = Wo_UserData($_POST['user_id']);
        if (empty($user) || empty($_POST['user_id'])) {
            $errors = $wo['lang']['failed_to_send_code'];
        }

        // SECURITY: Always send to the user's registered phone number, never accept phone from POST
        // This prevents attackers from redirecting SMS codes to their own phone
        if (empty($errors) && empty($user['phone_number'])) {
            $errors = $wo['lang']['failed_to_send_code'];
        }

        // Per-user rate limit
        if (empty($errors) && !bitchat_rate_limit('resend_sms_user_' . $_POST['user_id'], $_POST['user_id'], 3, 3600)) {
            $errors = $wo['lang']['login_attempts'];
        }

        if (empty($errors)) {
            $random_activation = random_int(100000, 999999); // 6-digit, cryptographically secure
            // Stored plain like at sign-up: Wo_ConfirmSMSUser compares the typed code directly
            // (the old md5 here meant a resent code could never be confirmed)
            $plain_code        = Wo_Secure($random_activation);
            $message           = "Your Bitchat confirmation code is: {$random_activation}";
            $user_id           = intval($_POST['user_id']);
            $query             = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `sms_code` = '{$plain_code}', `time_code_sent` = " . time() . " WHERE `user_id` = {$user_id}");
            if ($query) {
                cache($user_id, 'users', 'delete');
                $bc_prefer = (isset($_POST['channel']) && in_array($_POST['channel'], array('sms', 'whatsapp', 'telegram'), true)) ? $_POST['channel'] : '';
                $bc_res    = function_exists('bc_otp_send') ? bc_otp_send($user['phone_number'], $message, $bc_prefer) : array('ok' => Wo_SendSMSMessage($user['phone_number'], $message) === true, 'channel' => 'sms');
                if (!empty($bc_res['ok'])) {
                    $bc_label = function_exists('bc_otp_channel_label') ? bc_otp_channel_label($bc_res['channel']) : '';
                    $data = array(
                        'status' => 200,
                        'channel' => $bc_res['channel'],
                        'message' => $success_icon . ($bc_label !== '' ? 'Code sent via ' . $bc_label : $wo['lang']['sms_has_been_sent'])
                    );
                } else {
                    $errors = $wo['lang']['error_while_sending_sms'];
                }
            }
        }
    }
    header("Content-type: application/json");
    if (!empty($errors)) {
        echo json_encode(array(
            'errors' => $errors
        ));
    } else {
        echo json_encode($data);
    }
    exit();
}
