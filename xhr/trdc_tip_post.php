<?php
// TRDC Post Tip — send TRDC tokens to a post's creator
if ($f == 'trdc_tip_post') {
    $data = array('status' => 400, 'message' => 'Error');

    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        $data['message'] = 'Not authorized';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Check if tipping is enabled
    if (empty($wo['config']['trdc_tip_enabled']) || $wo['config']['trdc_tip_enabled'] != '1') {
        $data['message'] = 'Tipping is currently disabled';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    $postId = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $tipAmount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;

    if ($postId <= 0 || $tipAmount <= 0) {
        $data['message'] = 'Invalid tip amount';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Validate amount against allowed presets (or custom if enabled)
    $allowedAmounts = array_map('floatval', explode(',', $wo['config']['trdc_tip_amounts'] ?? '1,5,10,25,50'));
    $customEnabled = !empty($wo['config']['trdc_tip_custom_enabled']) && $wo['config']['trdc_tip_custom_enabled'] == '1';

    if (!$customEnabled && !in_array($tipAmount, $allowedAmounts)) {
        $data['message'] = 'Invalid tip amount';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Cap custom tips at 1000 TRDC
    if ($tipAmount > 1000) {
        $data['message'] = 'Maximum tip is 1000 TRDC';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Get post data
    $post = Wo_PostData($postId);
    if (empty($post)) {
        $data['message'] = 'Post not found';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Who receives the tip: the post's author, or for a Page post the Page's owner
    $recipientId = intval($post['user_id']);
    if ($recipientId <= 0 && !empty($post['page_id'])) {
        $pageOwnerQ = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_PAGES . " WHERE page_id = " . intval($post['page_id']) . " LIMIT 1");
        $pageOwnerRow = $pageOwnerQ ? mysqli_fetch_assoc($pageOwnerQ) : null;
        $recipientId = $pageOwnerRow ? intval($pageOwnerRow['user_id']) : 0;
    }
    $recipientOk = false;
    if ($recipientId > 0) {
        $recipientQ = mysqli_query($sqlConnect, "SELECT active FROM " . T_USERS . " WHERE user_id = {$recipientId} LIMIT 1");
        $recipientRow = $recipientQ ? mysqli_fetch_assoc($recipientQ) : null;
        $recipientOk = !empty($recipientRow) && $recipientRow['active'] == '1';
    }
    if (!$recipientOk) {
        $data['message'] = 'This post cannot receive tips';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Can't tip your own post
    if ($recipientId == $wo['user']['user_id']) {
        $data['message'] = "You can't tip your own post";
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Check wallet balance
    $userData = Wo_UserData($wo['user']['user_id']);
    if (floatval($userData['wallet']) < $tipAmount) {
        $data['message'] = 'Insufficient TRDC balance';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Rate limit: max 20 tips per hour per user
    $tipCountQuery = mysqli_query($sqlConnect, "SELECT COUNT(*) as cnt FROM " . T_PAYMENT_TRANSACTIONS . " WHERE userid = " . intval($wo['user']['user_id']) . " AND kind = 'TIP_SENT' AND transaction_dt > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    if ($tipCountQuery) {
        $tipCountRow = mysqli_fetch_assoc($tipCountQuery);
        if ($tipCountRow['cnt'] >= 20) {
            $data['message'] = 'Tip limit reached. Try again later.';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }
    }

    // Execute tip: deduct from sender, add to recipient
    $senderId = intval($wo['user']['user_id']);
    $safeTipAmount = floatval($tipAmount);
    // Community Pot share of tips (admin setting, 0% by default)
    $bcPotPct = function_exists('Bc_PotTipPercent') ? Bc_PotTipPercent() : 0;
    $bcPotCut = $bcPotPct > 0 ? floor($safeTipAmount * $bcPotPct / 100 * 10000) / 10000 : 0;
    $bcRecvAmount = round($safeTipAmount - $bcPotCut, 8);

    mysqli_begin_transaction($sqlConnect);
    try {
        // Deduct from sender
        $q1 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) - {$safeTipAmount}, 8) WHERE user_id = {$senderId} AND CAST(wallet AS DECIMAL(30,8)) >= {$safeTipAmount}");
        if (!$q1 || mysqli_affected_rows($sqlConnect) == 0) {
            throw new Exception('Insufficient balance');
        }

        // Add to recipient
        $q2 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) + " . sprintf('%.8F', $bcRecvAmount) . ", 8) WHERE user_id = {$recipientId}");
        if (!$q2 || mysqli_affected_rows($sqlConnect) !== 1) {
            throw new Exception('Transfer failed');
        }

        // Log transactions (transaction_dt auto-timestamps)
        $senderNote = Wo_Secure("Tipped post #{$postId}", 0);
        $recipientNote = Wo_Secure("Tip received on post #{$postId}", 0);
        mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$senderId}, 'TIP_SENT', {$safeTipAmount}, '{$senderNote}')");
        mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$recipientId}, 'TIP_RECEIVED', " . sprintf('%.8F', $bcRecvAmount) . ", '{$recipientNote}')");
        if ($bcPotCut > 0) {
            $tipTxId = mysqli_insert_id($sqlConnect);
            if (!Bc_PotAdd('tips', $bcPotCut, $tipTxId, 'Tip share ' . $bcPotPct . '% on post #' . intval($postId))) {
                throw new Exception('Transfer failed');
            }
        }


        mysqli_commit($sqlConnect);
    } catch (Exception $e) {
        mysqli_rollback($sqlConnect);
        $data['message'] = $e->getMessage();
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Clear user caches
    cache($senderId, 'users', 'delete');
    cache($recipientId, 'users', 'delete');

    // Tell the creator at once, on the site and by email (BC 2026-12-26).
    // No post_id in the notification: for a Page post that would also tell every page admin, who earns nothing.
    $fmt = function ($n) { return rtrim(rtrim(number_format($n, 4, '.', ','), '0'), '.'); };
    $tipText = 'tipped your post ' . $fmt($safeTipAmount) . ' TRDC'
        . ($bcPotCut > 0 ? ' - you received ' . $fmt($bcRecvAmount) . ' TRDC' : '');
    Wo_RegisterNotification(array(
        'recipient_id' => $recipientId,
        'type' => 'sent_u_money', // the "you received money" type: known to the site and the apps
        'text' => $tipText,
        'url' => 'index.php?link1=post&id=' . $postId
    ));

    $newBalance = floatval($userData['wallet']) - $safeTipAmount;
    $data = array(
        'status' => 200,
        'message' => 'Tipped ' . $safeTipAmount . ' TRDC!',
        'new_balance' => $newBalance,
        'recipient_id' => empty($post['page_id']) ? $recipientId : 0 // a Page's owner stays private
    );

    // Answer the tipper first; the email then goes out in the same request, so a slow mail server delays nobody
    // (Wo_RunInBackground() sends nothing when PHP output buffering is off, so not used here).
    $reply = json_encode($data);
    ignore_user_abort(true);
    while (ob_get_level() > 0 && @ob_end_clean()) {}
    header("Content-type: application/json");
    if (!is_callable('fastcgi_finish_request')) {
        header('Connection: close');
        header('Content-Length: ' . strlen($reply));
    }
    echo $reply;
    session_write_close();
    if (is_callable('fastcgi_finish_request')) { fastcgi_finish_request(); } else { flush(); }
    try {
        Bc_SendTipEmail($recipientId, $wo['user'], $postId, $safeTipAmount, $bcRecvAmount);
    } catch (Throwable $e) {
        error_log('[tip email] post ' . $postId . ': ' . $e->getMessage());
    }
    exit();
}
