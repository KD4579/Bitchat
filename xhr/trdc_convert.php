<?php
// USDT / BNB -> TRDC conversion at the live rate.
// Actions: rates, quote (prices a conversion and holds it 30s), convert (carries out the held quote).
if ($f == 'trdc_convert') {
    header("Content-type: application/json");
    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        echo json_encode(array('status' => 400, 'message' => 'Not authorized'));
        exit();
    }
    $userId = intval($wo['user']['user_id']);
    $action = isset($_POST['action']) ? Wo_Secure($_POST['action']) : '';
    $cfg    = Bc_ConvertConfig();

    if ($action === 'rates') {
        $p    = Bc_GetTokenUsdPrices();
        $t    = Bc_GetTrdcPriceInfo();
        $trdc = floatval($t['price'] ?? 0);
        $ok   = ($trdc > 0 && empty($t['stale']) && $p['USDT'] > 0 && $p['BNB'] > 0);
        echo json_encode(array(
            'status'      => 200,
            'enabled'     => $cfg['enabled'],
            'available'   => $ok,
            'trdc_usd'    => $trdc,
            'usdt_usd'    => floatval($p['USDT']),
            'bnb_usd'     => floatval($p['BNB']),
            'trdc_per_usdt' => $ok ? floatval($p['USDT']) / $trdc : 0,
            'trdc_per_bnb'  => $ok ? floatval($p['BNB']) / $trdc : 0,
            'fee_percent' => $cfg['fee_percent'],
            'min_usd'     => $cfg['min_usd'],
            'max_usd_day' => $cfg['max_usd_day'],
            'used_today_usd' => Bc_ConvertUsedTodayUsd($userId),
        ));
        exit();
    }

    if ($action === 'quote') {
        $q = Bc_ConvertQuote($userId, $_POST['token'] ?? '', $_POST['amount'] ?? 0);
        if (empty($q['ok'])) {
            echo json_encode(array('status' => 400, 'message' => $q['message']));
            exit();
        }
        $qid = bin2hex(random_bytes(8));
        $_SESSION['bc_convert_quote'] = array('id' => $qid, 'user_id' => $userId, 'expires' => time() + 30, 'quote' => $q);
        echo json_encode(array('status' => 200, 'quote_id' => $qid, 'expires_in' => 30, 'quote' => $q));
        exit();
    }

    if ($action === 'convert') {
        $held = $_SESSION['bc_convert_quote'] ?? null;
        $qid  = (string) ($_POST['quote_id'] ?? '');
        if (empty($held) || $qid === '' || !hash_equals((string) $held['id'], $qid) || intval($held['user_id']) !== $userId) {
            echo json_encode(array('status' => 400, 'message' => 'This price has expired. Please get a new quote.'));
            exit();
        }
        if (time() > intval($held['expires'])) {
            unset($_SESSION['bc_convert_quote']);
            echo json_encode(array('status' => 400, 'message' => 'This price has expired. Please get a new quote.'));
            exit();
        }
        unset($_SESSION['bc_convert_quote']);
        if (!$cfg['enabled']) {
            echo json_encode(array('status' => 400, 'message' => 'Conversion is switched off for now.'));
            exit();
        }
        // The daily limit is checked again: two quotes taken together must not pass it
        $used = Bc_ConvertUsedTodayUsd($userId);
        if ($cfg['max_usd_day'] > 0 && $used + floatval($held['quote']['usd_value']) > $cfg['max_usd_day'] + 1e-6) {
            echo json_encode(array('status' => 400, 'message' => 'Daily conversion limit reached.'));
            exit();
        }
        $r = Bc_ConvertExecute($userId, $held['quote']);
        if (empty($r['ok'])) {
            echo json_encode(array('status' => 400, 'message' => $r['message']));
            exit();
        }
        $b = mysqli_fetch_assoc(mysqli_query($sqlConnect, "SELECT wallet, balance_usdt, balance_bnb FROM " . T_USERS . " WHERE user_id = {$userId}"));
        echo json_encode(array(
            'status'   => 200,
            'message'  => $r['message'],
            'trdc'     => $r['trdc'],
            'balances' => array(
                'trdc' => number_format(floatval($b['wallet']), 4, '.', ''),
                'usdt' => number_format(floatval($b['balance_usdt']), 4, '.', ''),
                'bnb'  => number_format(floatval($b['balance_bnb']), 8, '.', ''),
            ),
        ));
        exit();
    }

    echo json_encode(array('status' => 400, 'message' => 'Unknown action'));
    exit();
}
