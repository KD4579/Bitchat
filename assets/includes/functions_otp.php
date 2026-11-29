<?php
/**
 * Bitchat phone verification router (OTP).
 *
 * Every code the site sends goes through Wo_SendSMSMessage(), which lives here and
 * routes messages that contain a verification code over the cheapest channel that
 * works for that person:
 *
 *   test mode  -> code e-mailed to the admin for listed test numbers (free, for development)
 *   telegram   -> Telegram Gateway   (~$0.01 per delivered code, worldwide)
 *   whatsapp   -> WhatsApp Cloud API authentication template (cheap in most countries)
 *   sms        -> the SMS provider chosen in Admin > E-mail & SMS (Twilio, MSG91, ...)
 *
 * Messages without a code (rare) go straight to SMS, exactly as before.
 *
 * Wo_Config keys (Admin > E-mail & SMS Setup > Phone verification):
 *   otp_channels               order, e.g. "telegram,whatsapp,sms"
 *   otp_test_mode              1 = test numbers never get a real message
 *   otp_test_numbers           comma list of E.164 numbers, e.g. "+919800000001"
 *   otp_test_email             where test codes are e-mailed (default: siteEmail)
 *   otp_allowed_country_codes  comma list of calling codes, e.g. "91,1,44"; empty = all
 *   telegram_gateway_token     API token from gateway.telegram.org
 *   whatsapp_token             permanent access token (Meta system user)
 *   whatsapp_phone_number_id   WhatsApp Business phone number ID
 *   whatsapp_template_name     approved AUTHENTICATION template, e.g. "bitchat_code"
 *   whatsapp_template_lang     template language code, default "en"
 *   twilio_messaging_service_sid  optional MGxxxx Messaging Service (better worldwide sender)
 */

if (!function_exists('Wo_SendSMSMessage')) {
    function Wo_SendSMSMessage($to, $message) {
        $r = bc_otp_send($to, $message);
        return !empty($r['ok']);
    }
}

function bc_otp_cfg($key, $default = '') {
    global $wo;
    return (isset($wo['config'][$key]) && $wo['config'][$key] !== '') ? trim($wo['config'][$key]) : $default;
}

/** "+91 98000-00001" / "919800000001" -> "+919800000001" */
function bc_otp_e164($to) {
    $digits = preg_replace('/[^0-9]/', '', (string) $to);
    return $digits === '' ? '' : '+' . $digits;
}

/** 4-8 digit code inside a message such as "Your Bitchat confirmation code is: 123456" */
function bc_otp_extract_code($message) {
    return preg_match('/\b(\d{4,8})\b/', (string) $message, $m) ? $m[1] : '';
}

function bc_otp_country_allowed($e164) {
    $list = bc_otp_cfg('otp_allowed_country_codes');
    if ($list === '') {
        return true;
    }
    foreach (preg_split('/[\s,]+/', $list) as $cc) {
        $cc = preg_replace('/[^0-9]/', '', $cc);
        if ($cc !== '' && strpos($e164, '+' . $cc) === 0) {
            return true;
        }
    }
    return false;
}

function bc_otp_is_test_number($e164) {
    if (bc_otp_cfg('otp_test_mode') !== '1') {
        return false;
    }
    foreach (preg_split('/[\s,]+/', bc_otp_cfg('otp_test_numbers')) as $n) {
        if ($n !== '' && bc_otp_e164($n) === $e164) {
            return true;
        }
    }
    return false;
}

/** Fraud limits: per number and per network address (SMS pumping protection). */
function bc_otp_rate_ok($e164) {
    if (!function_exists('bitchat_rate_limit')) {
        return true;
    }
    $ip = function_exists('get_ip_address') ? get_ip_address() : '';
    return bitchat_rate_limit('otp_phone_hour', $e164, 3, 3600)
        && bitchat_rate_limit('otp_phone_day', $e164, 6, 86400)
        && ($ip === '' || bitchat_rate_limit('otp_ip_day', $ip, 10, 86400));
}

function bc_otp_http($url, $payload, $headers, $json = true, $auth = null) {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $json ? json_encode($payload) : http_build_query($payload),
    ));
    if ($auth) {
        curl_setopt($ch, CURLOPT_USERPWD, $auth);
    }
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return array($code, $body === false ? '' : $body, $err);
}

function bc_otp_log($channel, $e164, $ok, $detail = '') {
    // Masked number only; never log the code itself
    $masked = strlen($e164) > 6 ? substr($e164, 0, 4) . str_repeat('*', strlen($e164) - 6) . substr($e164, -2) : $e164;
    error_log('Bitchat OTP ' . $channel . ' ' . ($ok ? 'sent' : 'FAILED') . ' to ' . $masked . ($detail !== '' ? ' (' . substr($detail, 0, 200) . ')' : ''));
}

/* ------------------------------------------------------------------ channels */

function bc_otp_send_test($e164, $code, $message) {
    global $wo;
    $email = bc_otp_cfg('otp_test_email', bc_otp_cfg('siteEmail'));
    if ($email === '' || !function_exists('Wo_SendMessage')) {
        return array(false, 'no test e-mail address');
    }
    $sent = Wo_SendMessage(array(
        'from_email' => $wo['config']['siteEmail'],
        'from_name'  => $wo['config']['siteName'],
        'to_email'   => $email,
        'to_name'    => 'Admin',
        'subject'    => '[TEST OTP] ' . $code . ' for ' . $e164,
        'charSet'    => 'utf-8',
        'message_body' => '<p>Test mode is on, so no SMS/WhatsApp/Telegram message was sent.</p><p>Number: <b>' . htmlspecialchars($e164) . '</b><br>Code: <b style="font-size:22px">' . htmlspecialchars($code) . '</b></p><p>Message that would have been sent: ' . htmlspecialchars($message) . '</p>',
        'is_html'    => true
    ));
    return array((bool) $sent, $sent ? '' : 'e-mail failed');
}

function bc_otp_send_telegram($e164, $code) {
    $token = bc_otp_cfg('telegram_gateway_token');
    if ($token === '') {
        return array(false, 'not configured');
    }
    list($http, $body, $err) = bc_otp_http('https://gatewayapi.telegram.org/sendVerificationMessage', array(
        'phone_number' => $e164,
        'code'         => $code,
        'ttl'          => 900,
    ), array('Authorization: Bearer ' . $token, 'Content-Type: application/json'));
    $d = json_decode($body, true);
    if ($http === 200 && !empty($d['ok'])) {
        return array(true, '');
    }
    // e.g. user has no Telegram account -> fall through to the next channel
    return array(false, $err !== '' ? $err : (isset($d['error']) ? $d['error'] : 'HTTP ' . $http));
}

function bc_otp_send_whatsapp($e164, $code) {
    $token = bc_otp_cfg('whatsapp_token');
    $phone = bc_otp_cfg('whatsapp_phone_number_id');
    $tpl   = bc_otp_cfg('whatsapp_template_name');
    if ($token === '' || $phone === '' || $tpl === '') {
        return array(false, 'not configured');
    }
    list($http, $body, $err) = bc_otp_http('https://graph.facebook.com/v21.0/' . rawurlencode($phone) . '/messages', array(
        'messaging_product' => 'whatsapp',
        'to'                => ltrim($e164, '+'),
        'type'              => 'template',
        'template'          => array(
            'name'       => $tpl,
            'language'   => array('code' => bc_otp_cfg('whatsapp_template_lang', 'en')),
            'components' => array(
                array('type' => 'body', 'parameters' => array(array('type' => 'text', 'text' => $code))),
                // Authentication templates carry a copy-code button that also needs the code
                array('type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => array(array('type' => 'text', 'text' => $code))),
            ),
        ),
    ), array('Authorization: Bearer ' . $token, 'Content-Type: application/json'));
    $d = json_decode($body, true);
    if ($http >= 200 && $http < 300 && !empty($d['messages'][0]['id'])) {
        return array(true, '');
    }
    return array(false, $err !== '' ? $err : (isset($d['error']['message']) ? $d['error']['message'] : 'HTTP ' . $http));
}

function bc_otp_send_sms($e164, $message) {
    global $wo;
    // Twilio Messaging Service: Twilio picks a suitable sender per country (works worldwide)
    $mg = bc_otp_cfg('twilio_messaging_service_sid');
    if (bc_otp_cfg('sms_provider') === 'twilio' && $mg !== '' && bc_otp_cfg('sms_twilio_username') !== '' && bc_otp_cfg('sms_twilio_password') !== '') {
        $sid = bc_otp_cfg('sms_twilio_username');
        list($http, $body, $err) = bc_otp_http('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json', array(
            'To' => $e164, 'MessagingServiceSid' => $mg, 'Body' => $message,
        ), array('Content-Type: application/x-www-form-urlencoded'), false, $sid . ':' . bc_otp_cfg('sms_twilio_password'));
        $d = json_decode($body, true);
        if ($http >= 200 && $http < 300 && !empty($d['sid'])) {
            return array(true, '');
        }
        return array(false, $err !== '' ? $err : (isset($d['message']) ? $d['message'] : 'HTTP ' . $http));
    }
    // Otherwise the provider configured in the admin panel (Twilio number, MSG91, Infobip, BulkSMS)
    if (function_exists('Wo_SendSMSDirect')) {
        $ok = Wo_SendSMSDirect($e164, $message) === true;
        return array($ok, $ok ? '' : 'provider returned an error');
    }
    return array(false, 'no SMS provider');
}

/* -------------------------------------------------------------------- router */

/**
 * Send a message that may contain a verification code.
 * $prefer: 'telegram' | 'whatsapp' | 'sms' to try that channel first (e.g. "send by SMS instead").
 * Returns array('ok' => bool, 'channel' => string, 'error' => string).
 */
function bc_otp_send($to, $message, $prefer = '') {
    $e164 = bc_otp_e164($to);
    $code = bc_otp_extract_code($message);
    $GLOBALS['bc_otp_last_channel'] = '';
    if ($e164 === '' || strlen($e164) < 8) {
        return array('ok' => false, 'channel' => '', 'error' => 'invalid number');
    }
    if (!bc_otp_country_allowed($e164)) {
        bc_otp_log('blocked', $e164, false, 'country not allowed');
        return array('ok' => false, 'channel' => '', 'error' => 'country not allowed');
    }
    if (!bc_otp_rate_ok($e164)) {
        bc_otp_log('blocked', $e164, false, 'rate limit');
        return array('ok' => false, 'channel' => '', 'error' => 'too many codes requested, try again later');
    }
    if ($code !== '' && bc_otp_is_test_number($e164)) {
        list($ok, $err) = bc_otp_send_test($e164, $code, $message);
        bc_otp_log('test', $e164, $ok, $err);
        $GLOBALS['bc_otp_last_channel'] = $ok ? 'test' : '';
        return array('ok' => $ok, 'channel' => 'test', 'error' => $err);
    }
    $order = array_values(array_filter(array_map('trim', explode(',', strtolower(bc_otp_cfg('otp_channels', 'telegram,whatsapp,sms'))))));
    if ($code === '') {
        $order = array('sms'); // Telegram/WhatsApp only carry codes
    }
    if ($prefer !== '' && in_array($prefer, array('telegram', 'whatsapp', 'sms'), true)) {
        $order = array_values(array_unique(array_merge(array($prefer), $order)));
    }
    $last = 'no channel configured';
    foreach ($order as $ch) {
        if ($ch === 'telegram') {
            list($ok, $err) = bc_otp_send_telegram($e164, $code);
        } elseif ($ch === 'whatsapp') {
            list($ok, $err) = bc_otp_send_whatsapp($e164, $code);
        } elseif ($ch === 'sms') {
            list($ok, $err) = bc_otp_send_sms($e164, $message);
        } else {
            continue;
        }
        if ($err !== 'not configured') {
            bc_otp_log($ch, $e164, $ok, $err);
        }
        if ($ok) {
            $GLOBALS['bc_otp_last_channel'] = $ch;
            return array('ok' => true, 'channel' => $ch, 'error' => '');
        }
        $last = $ch . ': ' . $err;
    }
    return array('ok' => false, 'channel' => '', 'error' => $last);
}

/** Phone sign-up is offered when switched on, or in test mode for listed numbers. */
function bc_phone_signup_allowed($to = '') {
    if (bc_otp_cfg('phone_signup_enabled') === '1') {
        return true;
    }
    return $to !== '' && bc_otp_is_test_number(bc_otp_e164($to));
}

/** Friendly name for "Code sent via …" messages */
function bc_otp_channel_label($ch) {
    $map = array('telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'test' => 'test e-mail');
    return isset($map[$ch]) ? $map[$ch] : '';
}
