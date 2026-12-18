<?php 
if ($f == 'pay_with_trdc') {
    if ($s == 'pay') {
        // Disabled: this was leftover demo code that showed sample bank details (not ours)
        // and logged a pending payment even for logged-out visitors. TRDC top-ups go through
        // the TRDC receipt flow instead.
        header("Content-type: application/json");
        echo json_encode(array('status' => 400, 'message' => 'This payment method is not available.'));
        exit();
    }
    if ($s == 'cancel_coinpayments') {
        $db->where('user_id', $wo['user']['user_id'])->where('method_name', 'coinpayments')->delete(T_PENDING_PAYMENTS);
        header('Location: ' . Wo_SeoLink('index.php?link1=wallet'));
        exit();
    }
}
