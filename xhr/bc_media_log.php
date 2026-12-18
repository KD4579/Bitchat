<?php
// Microphone/camera questions and call errors, sent by custom/js/bc-ask.js and the call screens.
// Shown to admins in Admin > Bitchat Growth > Call Problems.
if ($f == 'bc_media_log') {
    $data = array('status' => 400);
    if ($wo['loggedin'] == true && isset($_POST['event'])) {
        $uid = intval($wo['user']['user_id']);
        $clip = function ($k, $len) {
            $v = isset($_POST[$k]) ? preg_replace('/[^\w .,:;()\/\-+=#@!?\'"]/u', '', (string) $_POST[$k]) : '';
            return mysqli_real_escape_string($GLOBALS['sqlConnect'], mb_substr($v, 0, $len));
        };
        // At most 120 rows a person a day: enough to see a whole bad evening, not enough to fill the table
        $ok = !class_exists('BitchatSecurity') || BitchatSecurity::rateLimit('media_log', $uid, 120, 86400);
        if ($ok) {
            $now = time();
            mysqli_query($sqlConnect, "INSERT INTO Wo_Bc_Media_Log (user_id, time, kind, event, result, side, wherein, device, detail) VALUES ("
                . $uid . ", " . $now . ", '" . $clip('kind', 16) . "', '" . $clip('event', 32) . "', '" . $clip('result', 40) . "', '"
                . $clip('side', 10) . "', '" . $clip('where', 10) . "', '" . $clip('device', 40) . "', '" . $clip('detail', 255) . "')");
            if (mt_rand(1, 200) == 1) {
                mysqli_query($sqlConnect, "DELETE FROM Wo_Bc_Media_Log WHERE time < " . ($now - 30 * 86400) . " LIMIT 5000");
            }
            $data = array('status' => 200);
        }
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
