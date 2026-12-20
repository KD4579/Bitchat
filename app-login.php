<?php
// The Android app opens this with a one-time code from xhr/bc_app_handoff.php (made by the same person,
// logged in on the web icon or in Chrome). The code works once, for 3 minutes; then the app is logged in
// the same way as a normal password login (xhr/login.php), and nobody types their password again.
require_once('assets/init.php');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$code = isset($_GET['c']) && is_string($_GET['c']) ? $_GET['c'] : '';
$ua   = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
$ok   = false;
if (preg_match('/^[a-f0-9]{64}$/D', $code) && strpos($ua, 'BitchatApp/') !== false) {
    $key = 'handoff_' . hash('sha256', $code);
    $rec = BitchatCache::get($key);
    // Deleting succeeds for exactly one request, so the code can never be used twice
    if (is_array($rec) && !empty($rec['u']) && BitchatCache::delete($key)) {
        $uid  = intval($rec['u']);
        $user = Wo_UserData($uid);
        if (!empty($user) && $user['active'] == '1' && $user['banned'] != '1') {
            session_regenerate_id(true);
            $session = Wo_CreateLoginSession($uid);
            if ($session) {
                $_SESSION['user_id'] = $session;
                setcookie('user_id', $session, [
                    'expires'  => time() + (30 * 24 * 60 * 60),
                    'path'     => '/',
                    'secure'   => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
                $ok = true;
            }
        }
    }
}
header('Location: ' . rtrim($wo['config']['site_url'], '/') . ($ok ? '/?bc_moved=1' : '/?bc_moved=0'));
exit();
