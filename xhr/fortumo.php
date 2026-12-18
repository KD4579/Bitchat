<?php
if ($f == 'fortumo') {
	if ($s == 'pay') {
	    $data['status'] = 200;
		$data['url'] = 'https://pay.fortumo.com/mobile_payments/'.$wo['config']['fortumo_service_id'].'?cuid='.$wo['user']['user_id'];
		header("Content-type: application/json");
        echo json_encode($data);
        exit();
	}
	if ($s == 'success_fortumo') {
		// SECURITY: this used to add money from the URL alone (anyone could credit any wallet).
		// Now: gateway must be on with a secret, Fortumo's signature must match, and each
		// payment_id is credited once.
		$fortumoOk = false;
		if (Wo_PaymentGatewayReady('fortumo') && !empty($_GET['sig']) && is_string($_GET['sig']) && !empty($_GET['payment_id'])) {
			$fortumoParams = $_GET;
			unset($fortumoParams['sig'], $fortumoParams['f'], $fortumoParams['s'], $fortumoParams['hash'], $fortumoParams['hash_id']);
			ksort($fortumoParams);
			$fortumoStr = '';
			foreach ($fortumoParams as $fk => $fv) {
				$fortumoStr .= $fk . '=' . (is_string($fv) ? $fv : '');
			}
			$fortumoOk = hash_equals(md5($fortumoStr . $wo['config']['fortumo_secret']), strtolower($_GET['sig']))
				&& Wo_ClaimPaymentTxn('fortumo', (string) $_GET['payment_id'], intval($_GET['cuid'] ?? 0));
		}
		if ($fortumoOk && !empty($_GET['amount']) && !empty($_GET['status']) && $_GET['status'] == 'completed' && !empty($_GET['cuid']) && !empty($_GET['price'])) {
	        $user_id = Wo_Secure($_GET['cuid']);
	        $amount = (int) Wo_Secure($_GET['price']);
	        $user = $db->objectBuilder()->where('user_id',$user_id)->getOne(T_USERS);
	        if (!empty($user)) {
	        	$db->where('user_id', $user->user_id)->update(T_USERS, array(
                    'wallet' => $db->inc($amount)
                ));

				cache($user->user_id, 'users', 'delete');

                $create_payment_log = mysqli_query($sqlConnect, "INSERT INTO " . T_PAYMENT_TRANSACTIONS . " (`userid`, `kind`, `amount`, `notes`) VALUES ('" . $user->user_id . "', 'WALLET', '" . $amount . "', 'fortumo')");
                $_SESSION['replenished_amount'] = $amount;
	        }
	    }
	    if (!empty($_COOKIE['redirect_page'])) {
            $parsed_redir  = parse_url($_COOKIE['redirect_page']);
            $site_host     = parse_url($wo['config']['site_url'], PHP_URL_HOST);
            $has_host      = !empty($parsed_redir['host']);
            $same_host     = $has_host && $parsed_redir['host'] === $site_host;
            $is_relative   = !$has_host && strncmp($_COOKIE['redirect_page'], '//', 2) !== 0;
            $redirect_page = ($is_relative || $same_host) ? $_COOKIE['redirect_page'] : Wo_SeoLink('index.php?link1=wallet');
        	header("Location: " . $redirect_page);
        }
        else{
        	header("Location: " . Wo_SeoLink('index.php?link1=wallet'));
        }
        exit();
	}
}