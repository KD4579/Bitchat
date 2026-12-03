<?php
// +------------------------------------------------------------------------+
// | @author Deen Doughouz (DoughouzForest)
// | @author_url 1: http://www.wowonder.com
// | @author_url 2: http://codecanyon.net/user/doughouzforest
// | @author_email: wowondersocial@gmail.com   
// +------------------------------------------------------------------------+
// | WoWonder - The Ultimate Social Networking Platform
// | Copyright (c) 2017 WoWonder. All rights reserved.
// +------------------------------------------------------------------------+
require_once('assets/init.php');

// ── Tradex24 OAuth2 provider (handled before the Hybridauth flow) ─────────────
if (isset($_GET['provider']) && $_GET['provider'] === 'tradex24') {
    $tradex24_enabled = !empty($wo['config']['tradex24_oauth_enabled']);
    $tradex24_client_id = $wo['config']['tradex24_client_id'] ?? '';
    $tradex24_secret    = $wo['config']['tradex24_client_secret'] ?? '';
    $tradex24_base      = rtrim($wo['config']['tradex24_base_url'] ?? 'https://trade.bitchat.social', '/');
    $redirect_uri       = $wo['config']['site_url'] . '/login-with.php?provider=tradex24';

    if (!$tradex24_enabled || empty($tradex24_client_id)) {
        header('Location: ' . $wo['config']['site_url'] . '/login');
        exit();
    }

    if (isset($_GET['code']) && isset($_GET['state'])) {
        // ── Callback: verify CSRF state ──────────────────────────────────────
        if (empty($_SESSION['oauth2_state_tradex24']) || !hash_equals($_SESSION['oauth2_state_tradex24'], $_GET['state'])) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=state_mismatch');
            exit();
        }
        unset($_SESSION['oauth2_state_tradex24']);

        $code = Wo_Secure($_GET['code']);

        // ── Exchange code for token ──────────────────────────────────────────
        $token_url  = $tradex24_base . '/api/auth/oauth/token';
        $token_resp = @file_get_contents($token_url, false, stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => 'Content-Type: application/x-www-form-urlencoded',
                'content' => http_build_query([
                    'grant_type'    => 'authorization_code',
                    'code'          => $code,
                    'client_id'     => $tradex24_client_id,
                    'client_secret' => $tradex24_secret,
                    'redirect_uri'  => $redirect_uri,
                ]),
                'timeout' => 10,
            ],
        ]));

        if (!$token_resp) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=token_exchange_failed');
            exit();
        }

        $token_data = json_decode($token_resp, true);
        if (empty($token_data['access_token'])) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=no_access_token');
            exit();
        }

        // ── Fetch user info ──────────────────────────────────────────────────
        $me_url  = $tradex24_base . '/api/auth/oauth/me';
        $me_resp = @file_get_contents($me_url, false, stream_context_create([
            'http' => [
                'method'  => 'GET',
                'header'  => 'Authorization: Bearer ' . $token_data['access_token'],
                'timeout' => 10,
            ],
        ]));

        if (!$me_resp) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=user_fetch_failed');
            exit();
        }

        $tx_user = json_decode($me_resp, true);
        if (empty($tx_user['id']) || empty($tx_user['email'])) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=invalid_user_data');
            exit();
        }

        // Only a verified Tradex24 email may sign in to (or create) a Bitchat
        // account with that email, otherwise anyone could register the address
        // on Tradex24 and take over the Bitchat account.
        if (empty($tx_user['is_verified']) || !filter_var($tx_user['email'], FILTER_VALIDATE_EMAIL)) {
            header('Location: ' . $wo['config']['site_url'] . '/login?error=tradex24_email_unverified');
            exit();
        }

        $user_email = $tx_user['email'];
        $tx_id      = Wo_Secure((string)$tx_user['id']);

        // ── Find or create the Bitchat user ──────────────────────────────────
        if (Wo_EmailExists($user_email) !== true) {
            $id = substr(bin2hex(random_bytes(8)), 0, 9);
            $wo['config']['user_registration'] = 1;
            $registered = Wo_RegisterUser(array(
                'username'      => Wo_Secure((Wo_UserExists($id) === false) ? $id : 'u_' . $id, 0),
                'email'         => Wo_Secure($user_email, 0),
                'password'      => Wo_Secure(password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 0),
                'email_code'    => Wo_Secure(bin2hex(random_bytes(16)), 0),
                'first_name'    => Wo_Secure($tx_user['first_name'] ?? ''),
                'last_name'     => Wo_Secure($tx_user['last_name'] ?? ''),
                'avatar'        => Wo_Secure($wo['userDefaultAvatar']),
                'src'           => 'Tradex24',
                'startup_image' => 1,
                'lastseen'      => time(),
                'social_login'  => 1,
                'active'        => '1',
            ));
            if ($registered !== true) {
                header('Location: ' . $wo['config']['site_url'] . '/login?error=account_create_failed');
                exit();
            }
            $new_user_id = Wo_UserIdFromEmail($user_email);
            if (!empty($wo['config']['auto_friend_users'])) Wo_AutoFollow($new_user_id);
            if (!empty($wo['config']['auto_page_like']))    Wo_AutoPageLike($new_user_id);
            if (!empty($wo['config']['auto_group_join']))   Wo_AutoGroupJoin($new_user_id);
        }

        try {
            mysqli_query($sqlConnect, "UPDATE " . T_USERS . " SET `tradex24_user_id` = '{$tx_id}' WHERE `email` = '" . Wo_Secure($user_email) . "'");
        } catch (Throwable $e) {
            error_log('[Tradex24 login] could not store tradex24_user_id: ' . $e->getMessage());
        }

        // ── Log the user in (same as the other social logins) ────────────────
        Wo_SetLoginWithSession($user_email);
        header('Location: ' . $wo['config']['site_url'] . '/?cache=' . time());
        exit();

    } else {
        // ── Initiate: redirect to Tradex24 authorize endpoint ────────────────
        $state = bin2hex(random_bytes(16));
        $_SESSION['oauth2_state_tradex24'] = $state;

        $auth_url = $tradex24_base . '/api/auth/oauth/authorize?' . http_build_query([
            'client_id'     => $tradex24_client_id,
            'redirect_uri'  => $redirect_uri,
            'response_type' => 'code',
            'scope'         => 'profile',
            'state'         => $state,
        ]);
        header('Location: ' . $auth_url);
        exit();
    }
}
// ── End Tradex24 OAuth2 ───────────────────────────────────────────────────────

$provider = "";
$types = array(
    'Google',
    'Facebook',
    'Twitter',
    'LinkedIn',
    'Vkontakte',
    'Instagram',
    'QQ',
    'WeChat',
    'Discord',
    'Mailru',
    'OkRu',
    'TikTok'
);
if (!empty($_GET['state']) && !empty($_GET['code'])) {
    // Validate OkRu OAuth state token against session
    if (!empty($_SESSION['okru_oauth_state']) && hash_equals($_SESSION['okru_oauth_state'], $_GET['state'])) {
        $_GET['provider'] = 'OkRu';
        unset($_SESSION['okru_oauth_state']);
    }
}
if (isset($_GET['provider']) && in_array($_GET['provider'], $types)) {
    $provider = Wo_Secure($_GET['provider']);
}
if (!empty($provider)) {
    if (!empty($_COOKIE['provider'])) {
        $_COOKIE['provider'] = '';
        unset($_COOKIE['provider']);
        setcookie('provider', '', -1);
        setcookie('provider', '', -1, '/');
    }
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('provider', $provider, [
        'expires' => time() + 3600, 'path' => '/', 'secure' => $isSecure,
        'httponly' => true, 'samesite' => 'Lax'
    ]);
}
else if(!empty($_COOKIE['provider']) && in_array($_COOKIE['provider'], $types)){
    
    $provider = Wo_Secure($_COOKIE['provider']);
}
if (!empty($provider) && $provider != 'OkRu') {
    require_once('assets/libraries/social-login/config.php');
    require_once('assets/libraries/social-login/vendor/autoload.php');
}
else if($provider == 'OkRu'){
    if (empty($_GET['code'])) {
        // Generate cryptographic state token for CSRF protection on OAuth callback
        $okru_state = bin2hex(random_bytes(16));
        $_SESSION['okru_oauth_state'] = $okru_state;
        header("Location: https://connect.ok.ru/oauth/authorize?client_id=".$wo['config']['OkAppId']."&scope=VALUABLE_ACCESS&response_type=code&redirect_uri=".urlencode($wo['config']['site_url']."/login-with.php")."&layout=w&state=".$okru_state);
        exit();
    }
    require_once('assets/libraries/odnoklassniki_sdk.php');
}

use Hybridauth\Hybridauth;
use Hybridauth\HttpClient;
if (isset($provider) && in_array($provider, $types)) {
    try {
        if ($provider == 'OkRu') {
            OdnoklassnikiSDK::SetOkInfo();
            if (!is_null(OdnoklassnikiSDK::getCode())){
                if(OdnoklassnikiSDK::changeCodeToToken(OdnoklassnikiSDK::getCode())){
                    $current_user = OdnoklassnikiSDK::makeRequest("users.getCurrentUser", null);
                    if (!empty($current_user)) {
                        $user_profile = ToObject($current_user);
                        $user_profile->identifier = $user_profile->uid;
                        $user_profile->lastName = $user_profile->last_name;
                        if (!empty($user_profile->pic_3)) {
                            $user_profile->photoURL = $user_profile->pic_3;
                        }
                        else if (!empty($user_profile->pic_2)) {
                            $user_profile->photoURL = $user_profile->pic_2;
                        }
                        else if (!empty($user_profile->pic_1)) {
                            $user_profile->photoURL = $user_profile->pic_1;
                        }
                    }
                    else{
                        header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
                        exit();
                    }
                }
                else{
                    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
                    exit();
                }
            }
            else{
                header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
                exit();
            }
        }
        else if ($provider == 'TikTok') {
            require_once('./assets/libraries/tiktok/src/Connector.php');
            $_TK = new Connector($wo['config']['tiktok_client_key'], $wo['config']['tiktok_client_secret'], $LoginWithConfig['callback']);
            if (Connector::receivingResponse()) { 
                try {
                    $token = $_TK->verifyCode($_GET[Connector::CODE_PARAM]);
                    // Your logic to store the access token
                    $user_profile = $_TK->getUser();
                    $user_profile->identifier = $user_profile->union_id;
                    $user_profile->displayName = $user_profile->display_name;
                    $user_profile->firstName = $user_profile->display_name;
                    $user_profile->email = '';
                    $user_profile->profileURL = '';
                    $user_profile->lastName = '';
                    $user_profile->photoURL = $user_profile->avatar_larger;
                    $user_profile->description = '';
                    $user_profile->gender = '';
                    // Your logic to manage the User info
                    //$videos = $_TK->getUserVideoPages();
                    // Your logic to manage the Video info
                } catch (Exception $e) {
                    error_log('[Bitchat Social Login] TikTok error: ' . $e->getMessage());
                    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
                    exit();
                }
            } else {
                header("Location: " . $_TK->getRedirect());
                exit();
            }
        }
        else{
            $hybridauth = new Hybridauth( $LoginWithConfig );

            $authProvider = $hybridauth->authenticate($provider);
            $tokens = $authProvider->getAccessToken();
            $user_profile = $authProvider->getUserProfile();
        }
            
        if ($user_profile && isset($user_profile->identifier)) {
            $name = $user_profile->firstName;
            if ($provider == 'Google') {
                $notfound_email     = 'go_';
                $notfound_email_com = '@google.com';
            } else if ($provider == 'Facebook') {
                $notfound_email     = 'fa_';
                $notfound_email_com = '@facebook.com';
            } else if ($provider == 'Twitter') {
                $notfound_email     = 'tw_';
                $notfound_email_com = '@twitter.com';
            } else if ($provider == 'LinkedIn') {
                $notfound_email     = 'li_';
                $notfound_email_com = '@linkedIn.com';
            } else if ($provider == 'Vkontakte') {
                $notfound_email     = 'vk_';
                $notfound_email_com = '@vk.com';
            } else if ($provider == 'Instagram') {
                $notfound_email     = 'in_';
                $notfound_email_com = '@instagram.com';
                $name = $user_profile->displayName;
            } else if ($provider == 'QQ') {
                $notfound_email     = 'qq_';
                $notfound_email_com = '@qq.com';
                $name = $user_profile->displayName;
            } else if ($provider == 'WeChat') {
                $notfound_email     = 'wechat_';
                $notfound_email_com = '@wechat.com';
                $name = $user_profile->displayName;
            } else if ($provider == 'Discord') {
                $notfound_email     = 'discord_';
                $notfound_email_com = '@discord.com';
                $name = $user_profile->displayName;
            } else if ($provider == 'Mailru') {
                $notfound_email     = 'mailru_';
                $notfound_email_com = '@mailru.com';
                $name = $user_profile->displayName;
            } else if ($provider == 'OkRu') {
                $notfound_email     = 'okru_';
                $notfound_email_com = '@okru.com';
                $name = $user_profile->first_name;
            }
            $user_name  = $notfound_email . $user_profile->identifier;
            $user_email = $user_name . $notfound_email_com;
            if (!empty($user_profile->email)) {
                // Block unverified emails from ALL providers to prevent account takeover
                // An attacker with a social account using an unverified matching email could hijack accounts
                $emailVerified = !empty($user_profile->emailVerified) || !empty($user_profile->email_verified);
                // Google and Facebook always verify emails; trust them
                $trustedProviders = ['Google', 'Facebook'];
                if (!in_array($provider, $trustedProviders) && !$emailVerified) {
                    error_log('[Bitchat Social Login] ' . $provider . ': unverified email blocked');
                    // Use provider-specific synthetic email instead of unverified email
                    $user_email = $user_name . $notfound_email_com;
                } else {
                    $user_email = $user_profile->email;
                }
            }
            if (Wo_EmailExists($user_email) === true) {
                Wo_SetLoginWithSession($user_email);
                header("Location: " . $config['site_url']);
                exit();
            } else {
                $id           = substr(bin2hex(random_bytes(8)), 0, 9); // SECURITY: was md5(microtime()) — microsecond-based, predictable
                $user_uniq_id = (Wo_UserExists($id) === false) ? $id : 'u_' . $id;
                $social_url   = substr($user_profile->profileURL, strrpos($user_profile->profileURL, '/') + 1);
                $imported_image = Wo_ImportImageFromLogin($user_profile->photoURL, 1);
                if (empty($imported_image)) {
                    $imported_image = $wo['userDefaultAvatar'];
                }
                $password = bin2hex(random_bytes(16)); // Strong random password for social accounts
                $re_data      = array(
                    'username' => Wo_Secure($user_uniq_id, 0),
                    'email' => Wo_Secure($user_email, 0),
                    'password' => Wo_Secure(password_hash($password, PASSWORD_DEFAULT), 0),
                    'email_code' => Wo_Secure(bin2hex(random_bytes(16)), 0),
                    'first_name' => Wo_Secure($name),
                    'last_name' => Wo_Secure($user_profile->lastName),
                    'avatar' => Wo_Secure($imported_image),
                    'src' => Wo_Secure($provider),
                    'startup_image' => 1,
                    'lastseen' => time(),
                    'social_login' => 1,
                    'active' => '1'
                );
                if ($provider == 'Google') {
                    $re_data['about']  = Wo_Secure($user_profile->description);
                    $re_data['google'] = Wo_Secure($social_url);
                }
                if ($provider == 'Facebook') {
                    $fa_social_url       = @explode('/', $user_profile->profileURL);
                    if (!empty($fa_social_url[4])) {
                        $re_data['facebook'] = Wo_Secure($fa_social_url[4]);
                    }
                    $re_data['gender'] = 'male';
                    if (!empty($user_profile->gender)) {
                        if ($user_profile->gender == 'male') {
                            $re_data['gender'] = 'male';
                        } else if ($user_profile->gender == 'female') {
                            $re_data['gender'] = 'female';
                        }
                    }
                }
                if ($provider == 'Twitter') {
                    $re_data['twitter'] = Wo_Secure($social_url);
                }
                if ($provider == 'LinkedIn') {
                    $re_data['about']    = Wo_Secure($user_profile->description);
                    $re_data['linkedIn'] = Wo_Secure($social_url);
                }
                if ($provider == 'Vkontakte') {
                    $re_data['about'] = Wo_Secure($user_profile->description);
                    $re_data['vk']    = Wo_Secure($social_url);
                }
                if ($provider == 'Instagram') {
                    $re_data['instagram']   = Wo_Secure($user_profile->username);
                }
                if ($provider == 'QQ') {
                    $re_data['qq']   = Wo_Secure($social_url);
                }
                if ($provider == 'WeChat') {
                    $re_data['wechat']   = Wo_Secure($social_url);
                }
                if ($provider == 'Discord') {
                    $re_data['discord']   = Wo_Secure($social_url);
                }
                if ($provider == 'Mailru') {
                    $re_data['mailru']   = Wo_Secure($social_url);
                }
                if ($provider == 'OkRu') {
                    $re_data['okru']   = Wo_Secure($user_profile->uid);
                }
                // Restore referral from cookie if session lost
                if (empty($_SESSION['ref']) && !empty($_COOKIE['ref'])) {
                    $_SESSION['ref'] = Wo_Secure($_COOKIE['ref']);
                }
                if (!empty($_SESSION['ref']) && $wo['config']['affiliate_type'] == 0) {
                    $ref_user_id = Wo_UserIdFromUsername($_SESSION['ref']);
                    if (!empty($ref_user_id) && is_numeric($ref_user_id)) {
                        $ref_user = Wo_UserData($ref_user_id);
                        $is_admin = (!empty($ref_user['admin']) && $ref_user['admin'] == '1');
                        $same_ip = (!empty($ref_user['ip_address']) && $ref_user['ip_address'] === Wo_Secure($_SERVER['REMOTE_ADDR'] ?? ''));
                        if (!$is_admin && !$same_ip) {
                            $re_data['referrer'] = Wo_Secure($ref_user_id);
                            $re_data['src']      = Wo_Secure('Referrer');
                            if ($wo['config']['affiliate_level'] < 2) {
                                // Referral TRDC reward (via Reward Engine)
                                if (function_exists('Wo_TriggerReward')) {
                                    Wo_TriggerReward($ref_user_id, 'referral_signup', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
                                }
                            }
                        }
                        unset($_SESSION['ref']);
                        @setcookie('ref', '', time() - 3600, '/');
                    }
                } elseif (!empty($_SESSION['ref']) && $wo['config']['affiliate_type'] == 1) {
                    $ref_user_id = Wo_UserIdFromUsername($_SESSION['ref']);
                    if (!empty($ref_user_id) && is_numeric($ref_user_id)) {
                        $ref_user = Wo_UserData($ref_user_id);
                        $is_admin = (!empty($ref_user['admin']) && $ref_user['admin'] == '1');
                        $same_ip = (!empty($ref_user['ip_address']) && $ref_user['ip_address'] === Wo_Secure($_SERVER['REMOTE_ADDR'] ?? ''));
                        if (!$is_admin && !$same_ip) {
                            $re_data['ref_user_id'] = Wo_Secure($ref_user_id);
                        }
                        unset($_SESSION['ref']);
                        @setcookie('ref', '', time() - 3600, '/');
                    }
                }
                $wo['config']['user_registration'] = 1;
                if (Wo_RegisterUser($re_data) === true) {
                    Wo_SetLoginWithSession($user_email);
                    $user_id = Wo_UserIdFromEmail($user_email);
                    if (!empty($re_data['referrer']) && is_numeric($wo['config']['affiliate_level']) && $wo['config']['affiliate_level'] > 1) {
                        AddNewRef($re_data['referrer'],$user_id,$wo['config']['amount_ref']);
                    }
                    if (!empty($wo['config']['auto_friend_users'])) {
                        $autoFollow = Wo_AutoFollow($user_id);
                    }
                    if (!empty($wo['config']['auto_page_like'])) {
                        Wo_AutoPageLike($user_id);
                    }
                    if (!empty($wo['config']['auto_group_join'])) {
                        Wo_AutoGroupJoin($user_id);
                    }
                    if (!empty($user_profile->photoURL) && $imported_image != $wo['userDefaultAvatar'] && $imported_image != $wo['userDefaultFAvatar']) {
                        $explode2  = @end(explode('.', $imported_image));
                        $explode3  = @explode('.', $imported_image);
                        $last_file = $explode3[0] . '_full.' . $explode2;
                        $compress = Wo_CompressImage($imported_image, $last_file, $wo['config']['images_quality']);
                        if ($compress) {
                            $upload_s3 = Wo_UploadToS3($last_file);
                            $query = mysqli_query($sqlConnect, "INSERT INTO " . T_POSTS . " (`user_id`, `postFile`, `time`, `postType`, `postPrivacy`) VALUES ('$user_id', '" . Wo_Secure($last_file) . "', '" . Wo_Secure(time()) . "', 'profile_picture_deleted', '0')");
                            $sql_id = mysqli_insert_id($sqlConnect);
                            $sql_id = Wo_Secure($sql_id);
                            $update_query = mysqli_query($sqlConnect, "UPDATE " . T_POSTS . " SET `post_id` = '$sql_id' WHERE `id` = '$sql_id'");
                            Wo_Resize_Crop_Image($wo['profile_picture_width_crop'], $wo['profile_picture_height_crop'], $imported_image, $imported_image, $wo['profile_picture_image_quality']);
                            $upload_s3 = Wo_UploadToS3($imported_image);
                        }
                    }
                    $wo['user'] = $re_data;
                    $wo['pass'] = $password;
                    $body       = Wo_LoadPage('emails/login-with');
                    $headers    = "From: " . $config['siteName'] . " <" . $config['siteEmail'] . ">\r\n";
                    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                    @mail($re_data['email'], 'Thank you for your registration.', $body, $headers);
                    header("Location: " . $config['site_url'] . '/?cache=' . time());
                    exit();
                }
            }
        }
    }
    catch (Exception $e) {
        // Log the error for debugging
        error_log('[Bitchat Social Login] ' . $provider . ' error: ' . $e->getMessage());
        // Show a styled error page instead of raw text
        $loginUrl = Wo_SeoLink('index.php?link1=welcome');
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Login Error - ' . htmlspecialchars($wo['config']['siteName']) . '</title>';
        echo '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f5f5f5;color:#333}.card{background:#fff;border-radius:12px;padding:40px;max-width:400px;text-align:center;box-shadow:0 2px 12px rgba(0,0,0,.1)}.card h2{margin:0 0 12px;font-size:22px}.card p{color:#666;margin:0 0 24px;font-size:15px}.btn{display:inline-block;padding:12px 32px;background:#4a90d9;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;font-size:15px}.btn:hover{background:#3a7bc8}</style></head><body>';
        echo '<div class="card"><h2>Login Failed</h2><p>Something went wrong with ' . htmlspecialchars($provider) . ' login. Please try again or use a different login method.</p>';
        echo '<a href="' . htmlspecialchars($loginUrl) . '" class="btn">Back to Login</a></div></body></html>';
        exit();
    }
} else {
    header("Location: " . Wo_SeoLink('index.php?link1=welcome'));
    exit();
}