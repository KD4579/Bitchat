<?php
require_once('assets/init.php');
$f = '';
$s = '';
if (isset($_GET['f'])) {
    $f = Wo_Secure($_GET['f'], 0);
}
if (isset($_GET['s'])) {
    $s = Wo_Secure($_GET['s'], 0);
}
$hash_id = '';
if (!empty($_POST['hash_id'])) {
    $hash_id = $_POST['hash_id'];
} else if (!empty($_GET['hash_id'])) {
    $hash_id = $_GET['hash_id'];
} else if (!empty($_GET['hash'])) {
    $hash_id = $_GET['hash'];
} else if (!empty($_POST['hash'])) {
    $hash_id = $_POST['hash'];
}
$data = array();
$allow_array = array(
    'upgrade',
    'paystack',
    'cashfree',
    'payment',
    'pay_with_bitcoin',
    'pay_with_trdc',
    'coinpayments_callback',
    'paypro_with_bitcoin',
    'upload-blog-image',
    'wallet',
    'download_user_info',
    'movies',
    'funding',
    'stripe',
    'coinbase',
    'load_more_products',
    'yoomoney',
    'iyzipay',
    'fluttewave',
    'fortumo',
    'aamarpay',
    'busd_bep20', // Add your payment method handlers here
    'usdt_bep20',
    'fdusd_bep20',
    'usdt_trc20',
    'trdc_bep20',
    'trdc_withdrawal',
    'deposit_address',
    'complete_profile',
    'trdc_price',
);
if ($f == 'certification' && $s == 'download_user_certification' && !empty($_GET['id']) && is_numeric($_GET['id']) && $_GET['id'] > 0) {
    $allow_array[] = 'certification';
}
$non_login_array = array(
    'session_status',
    'open_lightbox',
    'get_welcome_users',
    'load_posts',
    'save_user_location',
    'load-more-groups',
    'load-more-pages',
    'load-more-users',
    'load_profile_posts',
    'confirm_user_unusal_login',
    'confirm_user',
    'confirm_sms_user',
    'resned_code',
    'resned_code_ac',
    'resned_ac_email',
    'contact_us',
    'google_login',
    'login',
    'register',
    'recover',
    'recoversms',
    'reset_password',
    // SECURITY: search and get_search_filter removed from non_login_array
    // to prevent unauthenticated user/content enumeration
    'update_announcement_views',
    'get_more_hashtag_posts',
    'open_album_lightbox',
    'get_next_album_image',
    'get_previous_album_image',
    'get_next_product_image',
    'get_previous_product_image',
    'open_multilightbox',
    'get_next_image',
    'get_previous_image',
    'load-blogs',
    'load-recent-blogs',
    'get_no_posts_name',
    'search-blog-read',
    'search-blog',
    'coinbase',
    'load_more_products',
    'yoomoney',
    'iyzipay',
    'fluttewave',
    'fortumo',
    'aamarpay',
    'pay_with_bitcoin',
    'pay_with_trdc',
    'resend_two_factor',
    'wallet_nonce',
    'wallet_login',
    'cashfree',
    'busd_bep20', // Add your payment method handlers here
    'usdt_bep20',
    'fdusd_bep20',
    'usdt_trc20',
    'trdc_bep20',
);
if ($wo['config']['membership_system'] == 1) {
    $non_login_array[] = 'pro_register';
    $non_login_array[] = 'get_payment_method';
    $non_login_array[] = 'cashfree';
    $non_login_array[] = 'paystack';
    $non_login_array[] = 'pay_using_wallet';
    $non_login_array[] = 'get_paypal_url';
    $non_login_array[] = 'stripe_payment';
    $non_login_array[] = 'paypro_with_bitcoin';
    $non_login_array[] = '2checkout_pro';
    $non_login_array[] = 'trdc_payments';
    $non_login_array[] = 'stripe';
    $non_login_array[] = 'pay_with_trdc'; // Add your payment method handlers here
    $non_login_array[] = 'busd_bep20'; // Add your payment method handlers here
    $non_login_array[] = 'usdt_bep20';
    $non_login_array[] = 'fdusd_bep20';
    $non_login_array[] = 'usdt_trc20';
    $non_login_array[] = 'trdc_bep20';
}
if (!in_array($f, $allow_array)) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
            exit("Restrcited Area");
        }
    } else {
        exit("Restrcited Area");
    }
}
if (!in_array($f, $non_login_array)) {
    if ($wo['loggedin'] == false && ($s != 'load_more_posts')) {
        if ($s != 'load-comments') {
            // Return JSON response for session expiry (better for AJAX handling)
            header("Content-type: application/json");
            echo json_encode(array(
                'status' => 401,
                'error' => 'session_expired',
                'message' => 'Please login or signup to continue.'
            ));
            exit();
        }
    }
}
if ($wo['loggedin'] && $wo['user']['banned'] == 1 && !in_array($f, $non_login_array)) {
    exit();
}
$files = scandir('xhr');
unset($files[0]);
unset($files[1]);
if ($f != 'admin_setting' && $f != 'admincp') {
    if ($wo["loggedin"] && !empty($wo['user']) && $wo['user']['is_pro'] && !empty($wo["pro_packages"][$wo['user']['pro_type']]) && !empty($wo["pro_packages"][$wo['user']['pro_type']]['max_upload'])) {
        $wo['config']['maxUpload'] = $wo["pro_packages"][$wo['user']['pro_type']]['max_upload'];
    }
}
// SECURITY: a payment gateway switched off in Admin > Payment must not run at all. Several
// verify callbacks with a signature built from their secret, and an empty secret makes the
// signature forgeable (Fortumo even credited wallets from the URL alone). Stripe, 2Checkout,
// PayPal and CoinPayments are left out: they refuse empty keys and confirm with the provider.
$bc_gateway_flags = array(
    'paysera' => 'paysera_payment', 'razorpay' => 'razorpay_payment', 'paystack' => 'paystack_payment',
    'cashfree' => 'cashfree_payment', 'iyzipay' => 'iyzipay_payment', 'aamarpay' => 'aamarpay_payment',
    'fluttewave' => 'fluttewave_payment', 'ngenius' => 'ngenius_payment', 'yoomoney' => 'yoomoney_payment',
    'securionpay' => 'securionpay_payment', 'authorize' => 'authorize_payment', 'fortumo' => 'fortumo_payment',
    'braintree' => 'braintree_payment', 'coinbase' => 'coinbase_payment'
);
if (isset($bc_gateway_flags[$f]) && !in_array(strtolower(trim((string) ($wo['config'][$bc_gateway_flags[$f]] ?? ''))), array('1', 'yes', 'on'), true)) {
    header("Content-type: application/json");
    echo json_encode(array('status' => 400, 'message' => 'This payment method is not available.'));
    exit();
}
if (file_exists('xhr/' . $f . '.php') && in_array($f . '.php', $files)) {
    include 'xhr/' . $f . '.php';
}
elseif (!empty($_GET['mode_type']) && in_array($_GET['mode_type'], array('linkedin','instagram'))) {
    include 'xhr/modes/' . Wo_Secure($_GET['mode_type']) . '.php';
}
mysqli_close($sqlConnect);
unset($wo);
exit();
