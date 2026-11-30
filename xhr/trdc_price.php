<?php
if ($f == 'trdc_price') {
    header('Content-Type: application/json');
    header('Cache-Control: public, max-age=30');
    // Same cached live price the TRDC post boost charges with (functions_general.php)
    $info = Bc_GetTrdcPriceInfo();
    echo json_encode(array('price' => floatval($info['price']), 'change24h' => floatval($info['change24h'])));
    exit();
}
