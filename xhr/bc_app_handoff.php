<?php
// Web icon or browser -> Android app: a one-time code that opens the app logged in as the same person,
// so nobody has to type their password again. Used by footer.js; the app opens /app-login.php?c=<code>.
// The code is random (256 bits), works once, for 3 minutes, and only its hash is stored.
if ($f == 'bc_app_handoff') {
    $data = array('status' => 400);
    if ($wo['loggedin'] == true && $_SERVER['REQUEST_METHOD'] === 'POST' && Wo_CheckMainSession($hash_id)) {
        $uid = intval($wo['user']['user_id']);
        if (class_exists('BitchatSecurity') && !BitchatSecurity::rateLimit('app_handoff', $uid, 10, 600)) {
            $data = array('status' => 429);
        } else {
            $code = bin2hex(random_bytes(32));
            if (BitchatCache::set('handoff_' . hash('sha256', $code), array('u' => $uid, 't' => time()), 180)) {
                $data = array('status' => 200, 'code' => $code);
            } else {
                $data = array('status' => 500);
            }
        }
    }
    header('Cache-Control: no-store');
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
