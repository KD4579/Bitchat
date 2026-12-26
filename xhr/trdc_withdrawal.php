<?php
// TRDC On-Chain Withdrawal — claim, history, cancel
if ($f == 'trdc_withdrawal') {
    $data = array('status' => 400, 'message' => 'Error');

    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        $data['message'] = 'Not authorized';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // Check if withdrawal is enabled
    if (empty($wo['config']['trdc_withdrawal_enabled']) || $wo['config']['trdc_withdrawal_enabled'] != '1') {
        $data['message'] = 'TRDC withdrawal is currently disabled';
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    $action = isset($_POST['action']) ? Wo_Secure($_POST['action']) : '';
    $userId = intval($wo['user']['user_id']);

    // ---- CLAIM (REQUEST) WITHDRAWAL ----
    if ($action === 'request') {
        // No BNB for the network fee: say so and leave the balance alone (BC 2026-12-26)
        $gasNotice = Bc_WithdrawalGasNotice();
        if ($gasNotice !== '') {
            $data['message'] = $gasNotice;
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;

        // Validate user has a verified Web3 wallet
        $walletQ = mysqli_query($sqlConnect, "SELECT wallet_address, wallet_verified, wallet FROM " . T_USERS . " WHERE user_id = {$userId} LIMIT 1");
        if (!$walletQ || !($walletRow = mysqli_fetch_assoc($walletQ))) {
            $data['message'] = 'Could not verify account';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        if (empty($walletRow['wallet_address']) || empty($walletRow['wallet_verified'])) {
            $data['message'] = 'Please connect and verify your Web3 wallet first (login with wallet)';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        $walletAddress = $walletRow['wallet_address'];
        $currentBalance = floatval($walletRow['wallet']);

        // Validate amount
        $minAmount = floatval($wo['config']['trdc_withdrawal_min'] ?? 100);
        $maxAmount = floatval($wo['config']['trdc_withdrawal_max'] ?? 50000);

        if ($amount < $minAmount) {
            $data['message'] = 'Minimum claim is ' . number_format($minAmount, 0) . ' TRDC';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        if ($amount > $maxAmount) {
            $data['message'] = 'Maximum claim is ' . number_format($maxAmount, 0) . ' TRDC';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Check balance
        if ($currentBalance < $amount) {
            $data['message'] = 'Insufficient TRDC balance. You have ' . number_format($currentBalance, 4) . ' TRDC';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Community Pot prizes: spendable at once, withdrawable only after the lock (BC 2026-12-24)
        $prizeLocked = function_exists('Bc_PrizeLocked') ? Bc_PrizeLocked($userId) : 0;
        if ($prizeLocked > 0 && $currentBalance - $prizeLocked < $amount) {
            $data['message'] = Bc_PrizeLockMessage(Bc_PrizeLockInfo($userId, $currentBalance));
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Rate limit: max 3 claims per hour per user
        $rateLimitQ = mysqli_query($sqlConnect, "SELECT COUNT(*) as cnt FROM " . T_TRDC_WITHDRAWALS . " WHERE user_id = {$userId} AND created_at > " . (time() - 3600));
        if ($rateLimitQ) {
            $rateLimitRow = mysqli_fetch_assoc($rateLimitQ);
            if ($rateLimitRow['cnt'] >= 3) {
                $data['message'] = 'Too many claim requests. Try again later.';
                header("Content-type: application/json");
                echo json_encode($data);
                exit();
            }
        }

        // Check cooldown between claims
        $cooldownHours = intval($wo['config']['trdc_withdrawal_cooldown_hours'] ?? 24);
        $cooldownQ = mysqli_query($sqlConnect, "SELECT id FROM " . T_TRDC_WITHDRAWALS . " WHERE user_id = {$userId} AND status IN ('completed','processing','approved') AND created_at > " . (time() - ($cooldownHours * 3600)) . " LIMIT 1");
        if ($cooldownQ && mysqli_num_rows($cooldownQ) > 0) {
            $data['message'] = 'Please wait ' . $cooldownHours . ' hours between claims';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Check max pending claims
        $maxPending = intval($wo['config']['trdc_withdrawal_max_pending'] ?? 1);
        $pendingQ = mysqli_query($sqlConnect, "SELECT COUNT(*) as cnt FROM " . T_TRDC_WITHDRAWALS . " WHERE user_id = {$userId} AND status IN ('pending','approved','processing')");
        if ($pendingQ) {
            $pendingRow = mysqli_fetch_assoc($pendingQ);
            if ($pendingRow['cnt'] >= $maxPending) {
                $data['message'] = 'You already have a pending claim. Please wait for it to be processed.';
                header("Content-type: application/json");
                echo json_encode($data);
                exit();
            }
        }

        // Check global daily limit
        $dailyLimit = floatval($wo['config']['trdc_withdrawal_daily_limit'] ?? 100000);
        $todayStart = (int)(time() / 86400) * 86400; // UTC midnight — avoids server timezone mismatch
        $dailyQ = mysqli_query($sqlConnect, "SELECT COALESCE(SUM(amount), 0) as total FROM " . T_TRDC_WITHDRAWALS . " WHERE status NOT IN ('cancelled','failed') AND created_at >= {$todayStart}");
        if ($dailyQ) {
            $dailyRow = mysqli_fetch_assoc($dailyQ);
            if (floatval($dailyRow['total']) + $amount > $dailyLimit) {
                $data['message'] = 'Daily withdrawal limit reached. Please try again tomorrow.';
                header("Content-type: application/json");
                echo json_encode($data);
                exit();
            }
        }

        // Calculate fee
        $feePercent = floatval($wo['config']['trdc_withdrawal_fee_percent'] ?? 2);
        $fee = round($amount * $feePercent / 100, 4);
        $netAmount = round($amount - $fee, 4);

        if ($netAmount <= 0) {
            $data['message'] = 'Amount too small after fee deduction';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Execute: deduct balance and create claim record (pending admin approval)
        $safeAmount = floatval($amount);
        $safeFee = floatval($fee);
        $safeNet = floatval($netAmount);
        $safeWalletAddress = Wo_Secure($walletAddress);
        $now = time();

        // Risk check: any flag keeps the claim waiting for an admin, with the reasons saved.
        // A clean claim is approved at once only when the admin switched auto-approve on.
        $risk = Bc_WithdrawalRiskCheck($userId, $safeAmount, $walletAddress);
        $riskScore = intval($risk['score']);
        $riskFlags = mysqli_real_escape_string($sqlConnect, json_encode($risk['flags']));
        $autoApprove = ($riskScore === 0
            && ($wo['config']['trdc_withdrawal_auto_approve'] ?? '0') == '1'
            && $safeAmount <= floatval($wo['config']['trdc_withdrawal_auto_max'] ?? 1000));
        $newStatus = $autoApprove ? 'approved' : 'pending';
        $approvedAt = $autoApprove ? $now : 'NULL';

        mysqli_begin_transaction($sqlConnect);
        try {
            // Lock the user row to prevent race condition on concurrent requests
            $lockQ = mysqli_query($sqlConnect, "SELECT wallet FROM " . T_USERS . " WHERE user_id = {$userId} FOR UPDATE");
            if (!$lockQ || mysqli_num_rows($lockQ) === 0) {
                throw new Exception('User not found');
            }

            // Re-check pending count inside transaction (prevents race condition bypass)
            $pendingRecheck = mysqli_query($sqlConnect, "SELECT COUNT(*) as cnt FROM " . T_TRDC_WITHDRAWALS . " WHERE user_id = {$userId} AND status IN ('pending','approved','processing')");
            if ($pendingRecheck) {
                $pendingRecheckRow = mysqli_fetch_assoc($pendingRecheck);
                if ($pendingRecheckRow['cnt'] >= $maxPending) {
                    throw new Exception('Pending claim already exists');
                }
            }

            // Atomic deduct
            $q1 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) - {$safeAmount}, 8) WHERE user_id = {$userId} AND CAST(wallet AS DECIMAL(30,8)) >= {$safeAmount} + " . sprintf('%.8F', $prizeLocked));
            if (!$q1 || mysqli_affected_rows($sqlConnect) == 0) {
                throw new Exception('Insufficient balance');
            }

            // Insert withdrawal record as 'pending' (awaiting admin approval)
            $q2 = mysqli_query($sqlConnect, "INSERT INTO " . T_TRDC_WITHDRAWALS . " (user_id, amount, fee, net_amount, wallet_address, status, risk_score, risk_flags, approved_by, approved_at, created_at) VALUES ({$userId}, {$safeAmount}, {$safeFee}, {$safeNet}, '{$safeWalletAddress}', '{$newStatus}', {$riskScore}, '{$riskFlags}', " . ($autoApprove ? '0' : 'NULL') . ", {$approvedAt}, {$now})");
            if (!$q2) {
                throw new Exception('Could not create claim request');
            }

            $withdrawalId = mysqli_insert_id($sqlConnect);

            // Log transaction
            $note = Wo_Secure("Claim #{$withdrawalId} to {$walletAddress}", 0);
            mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'WITHDRAWAL_REQUESTED', {$safeAmount}, '{$note}')");

            mysqli_commit($sqlConnect);
        } catch (Exception $e) {
            mysqli_rollback($sqlConnect);
            $data['message'] = $e->getMessage();
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        cache($userId, 'users', 'delete');

        // Notify admin
        $notification_data_array = array(
            'recipient_id' => 1,
            'type' => 'admin_notification',
            'url' => 'index.php?link1=admincp&page=trdc-withdrawals' . ($riskScore > 0 ? '&filter=suspicious' : ''),
            'text' => $autoApprove ? 'TRDC withdrawal claim #' . $withdrawalId . ' was auto-approved (no risk flags)'
                : ($riskScore > 0 ? 'Suspicious TRDC withdrawal claim #' . $withdrawalId . ' needs review (' . $riskScore . ' flag' . ($riskScore > 1 ? 's' : '') . ')' : 'New TRDC withdrawal claim needs approval'),
            'type2' => 'no_name'
        );
        Wo_RegisterNotification($notification_data_array);

        $newBalance = $currentBalance - $safeAmount;
        $data = array(
            'status' => 200,
            'message' => $autoApprove ? 'Claim approved! Your TRDC is on its way to your wallet.' : 'Claim submitted! Your request is pending admin approval. You will be notified once approved.',
            'withdrawal_id' => $withdrawalId,
            'new_balance' => $newBalance,
            'fee' => $safeFee,
            'net_amount' => $safeNet
        );

        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // ---- WITHDRAWAL HISTORY ----
    if ($action === 'history') {
        $withdrawals = array();
        $q = mysqli_query($sqlConnect, "SELECT id, amount, fee, net_amount, wallet_address, status, tx_hash, failure_reason, admin_note, created_at, approved_at, completed_at FROM " . T_TRDC_WITHDRAWALS . " WHERE user_id = {$userId} ORDER BY created_at DESC LIMIT 20");
        if ($q) {
            while ($row = mysqli_fetch_assoc($q)) {
                $row['amount'] = floatval($row['amount']);
                $row['fee'] = floatval($row['fee']);
                $row['net_amount'] = floatval($row['net_amount']);
                $row['created_at_formatted'] = date('M j, Y g:i A', intval($row['created_at']));
                $row['approved_at_formatted'] = !empty($row['approved_at']) ? date('M j, Y g:i A', intval($row['approved_at'])) : null;
                $row['completed_at_formatted'] = !empty($row['completed_at']) ? date('M j, Y g:i A', intval($row['completed_at'])) : null;
                $withdrawals[] = $row;
            }
        }

        $data = array('status' => 200, 'withdrawals' => $withdrawals);
        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // ---- CANCEL PENDING CLAIM ----
    if ($action === 'cancel') {
        $withdrawalId = isset($_POST['withdrawal_id']) ? intval($_POST['withdrawal_id']) : 0;

        if ($withdrawalId <= 0) {
            $data['message'] = 'Invalid claim ID';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        // Get withdrawal — must be pending and owned by user
        $wQ = mysqli_query($sqlConnect, "SELECT id, amount, status FROM " . T_TRDC_WITHDRAWALS . " WHERE id = {$withdrawalId} AND user_id = {$userId} LIMIT 1");
        if (!$wQ || !($wRow = mysqli_fetch_assoc($wQ))) {
            $data['message'] = 'Claim not found';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        if ($wRow['status'] !== 'pending') {
            $data['message'] = 'Only pending claims can be cancelled. Once approved by admin, it cannot be cancelled.';
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        $refundAmount = floatval($wRow['amount']);

        mysqli_begin_transaction($sqlConnect);
        try {
            // Claim the cancel first: only one request can move it out of 'pending'.
            // Stops a double refund from two quick taps, and a refund racing an admin approval.
            $q2 = mysqli_query($sqlConnect, "UPDATE " . T_TRDC_WITHDRAWALS . " SET status = 'cancelled' WHERE id = {$withdrawalId} AND user_id = {$userId} AND status = 'pending'");
            if (!$q2 || mysqli_affected_rows($sqlConnect) !== 1) {
                throw new Exception('This claim is no longer pending, so it cannot be cancelled.');
            }

            // Refund full amount (including fee)
            $q1 = mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET wallet = ROUND(CAST(wallet AS DECIMAL(30,8)) + {$refundAmount}, 8) WHERE user_id = {$userId}");
            if (!$q1 || mysqli_affected_rows($sqlConnect) !== 1) {
                throw new Exception('Refund failed');
            }

            // Log refund
            $note = Wo_Secure("Claim #{$withdrawalId} cancelled — refunded", 0);
            mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (userid, kind, amount, notes) VALUES ({$userId}, 'WITHDRAWAL_CANCELLED', {$refundAmount}, '{$note}')");

            mysqli_commit($sqlConnect);
        } catch (Exception $e) {
            mysqli_rollback($sqlConnect);
            $data['message'] = $e->getMessage();
            header("Content-type: application/json");
            echo json_encode($data);
            exit();
        }

        cache($userId, 'users', 'delete');

        $data = array(
            'status' => 200,
            'message' => 'Claim cancelled. ' . number_format($refundAmount, 4) . ' TRDC refunded to your balance.',
            'refunded' => $refundAmount
        );

        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    // ---- GET CONFIG (for frontend) ----
    if ($action === 'config') {
        $walletQ = mysqli_query($sqlConnect, "SELECT wallet_address, wallet_verified FROM " . T_USERS . " WHERE user_id = {$userId} LIMIT 1");
        $walletRow = $walletQ ? mysqli_fetch_assoc($walletQ) : null;

        $data = array(
            'status' => 200,
            'min' => floatval($wo['config']['trdc_withdrawal_min'] ?? 100),
            'max' => floatval($wo['config']['trdc_withdrawal_max'] ?? 50000),
            'fee_percent' => floatval($wo['config']['trdc_withdrawal_fee_percent'] ?? 2),
            'cooldown_hours' => intval($wo['config']['trdc_withdrawal_cooldown_hours'] ?? 24),
            'wallet_verified' => !empty($walletRow['wallet_verified']) ? 1 : 0,
            'prize_lock' => function_exists('Bc_PrizeLockInfo') ? Bc_PrizeLockInfo($userId) : null,
            'wallet_address' => !empty($walletRow['wallet_address']) ? $walletRow['wallet_address'] : null
        );

        header("Content-type: application/json");
        echo json_encode($data);
        exit();
    }

    $data['message'] = 'Invalid action';
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
