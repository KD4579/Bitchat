<?php
// BIT -> TRDC conversion (2026-12-23). One way only: there is no TRDC -> BIT.
// Actions: quote (prices it, changes nothing), convert (carries it out).
if ($f == 'bit_convert') {
    header("Content-type: application/json");
    if (!$wo['loggedin'] || !Wo_CheckMainSession($hash_id)) {
        echo json_encode(array('status' => 400, 'message' => 'Please refresh the page and try again.'));
        exit();
    }
    $userId = intval($wo['user']['user_id']);
    $action = isset($_POST['action']) ? Wo_Secure($_POST['action']) : '';
    $amount = isset($_POST['amount']) ? trim((string) $_POST['amount']) : '';
    $amount = ($amount === 'all') ? 'all' : floatval($amount);

    // At most 20 conversion requests a minute per member
    $rk = 'bc_bitconv_' . $userId . '_' . floor(time() / 60);
    $_SESSION[$rk] = intval($_SESSION[$rk] ?? 0) + 1;
    if ($_SESSION[$rk] > 20) {
        echo json_encode(array('status' => 400, 'message' => 'Too many tries. Please wait a minute.'));
        exit();
    }

    if ($action === 'quote') {
        $q = Bc_BitConvertQuote($userId, $amount);
        if (empty($q['ok'])) {
            echo json_encode(array('status' => 400, 'message' => $q['message']));
            exit();
        }
        echo json_encode(array('status' => 200, 'quote' => $q));
        exit();
    }

    if ($action === 'convert') {
        $r = Bc_BitConvertExecute($userId, $amount, floatval($_POST['rate'] ?? 0), isset($_POST['fee']) ? $_POST['fee'] : null);
        if (empty($r['ok'])) {
            echo json_encode(array('status' => 400, 'message' => $r['message']));
            exit();
        }
        $b = mysqli_fetch_assoc(mysqli_query($sqlConnect, "SELECT wallet, points FROM " . T_USERS . " WHERE user_id = {$userId}"));
        echo json_encode(array(
            'status'   => 200,
            'message'  => $r['message'],
            'bit'      => $r['bit'],
            'trdc'     => $r['trdc'],
            'balances' => array(
                'trdc' => number_format(floatval($b['wallet']), 4, '.', ''),
                'bit'  => number_format(floatval($b['points']), 2, '.', ''),
            ),
        ));
        exit();
    }

    echo json_encode(array('status' => 400, 'message' => 'Unknown action'));
    exit();
}
