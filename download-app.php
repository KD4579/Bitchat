<?php
// Sends the Android app with the right file type, so the phone offers to install it when the download ends.
// Use: /download-app.php?v=1.0.4  -> upload/Bitchat-v1.0.4.apk
$version = isset($_GET['v']) && is_string($_GET['v']) ? $_GET['v'] : '';
$file    = __DIR__ . '/upload/Bitchat-v' . $version . '.apk';
if (!preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/D', $version) || !is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('This version of the Bitchat app was not found.');
}
header('Content-Type: application/vnd.android.package-archive');
header('Content-Disposition: attachment; filename="Bitchat-v' . $version . '.apk"');
header('Content-Length: ' . filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    readfile($file);
}
