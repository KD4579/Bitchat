<?php
// Asked by the Android app (1.0.7+) in the background. Read only: it does not mark anything as seen or the person as online.
if ($f == 'bc_app_push') {
    $data = array('status' => 400);
    if ($wo['loggedin'] == true) {
        if (function_exists('Bc_TrackAppUser')) { Bc_TrackAppUser(); }
        $last_n = isset($_GET['n']) ? intval($_GET['n']) : -1;
        $last_m = isset($_GET['m']) ? intval($_GET['m']) : -1;
        // A phone asks every 15 minutes
        if (!class_exists('BitchatSecurity') || BitchatSecurity::rateLimit('app_push', $wo['user']['user_id'], 60, 3600)) {
            $data = array('status' => 200, 'user' => intval($wo['user']['user_id'])) + Bc_AppAlerts($wo['user'], $last_n, $last_m, !empty($_GET['r']));
        }
    }
    header("Content-type: application/json");
    echo json_encode($data);
    exit();
}
