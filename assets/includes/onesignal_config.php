<?php
function Wo_SendPushNotification($data = array(), $push_type = 'chat') {
    global $sqlConnect, $wo;
    if (empty($data)) {
        return false;
    }
    if (empty($data['notification']['notification_content'])) {
        return false;
    }
    if (empty($data['send_to'])) {
        return false;
    }
    if ($wo['config']['push'] == 0) {
        return false;
    }
    $app_id  = '';
    $app_key = '';
    if ($push_type == 'android_messenger') {
        $app_id  = $wo['config']['android_m_push_id'];
        $app_key = $wo['config']['android_m_push_key'];
    } else if ($push_type == 'ios_messenger') {
        $app_id  = $wo['config']['ios_m_push_id'];
        $app_key = $wo['config']['ios_m_push_key'];
    } else if ($push_type == 'android_native') {
        $app_id  = $wo['config']['android_n_push_id'];
        $app_key = $wo['config']['android_n_push_key'];
    } else if ($push_type == 'ios_native') {
        $app_id  = $wo['config']['ios_n_push_id'];
        $app_key = $wo['config']['ios_n_push_key'];
    } else if ($push_type == 'web') {
        $app_id  = $wo['config']['web_push_id'];
        $app_key = $wo['config']['web_push_key'];
    }
    if (empty($app_id) || empty($app_key)) {
        error_log("Bitchat Push: OneSignal keys not configured for push_type=$push_type. Set keys in Admin Panel > General Settings > Push Notifications.");
        return false;
    }
    $data['notification']['notification_content'] = Wo_EmoPhone($data['notification']['notification_content']);
    $data['notification']['notification_content'] = Wo_EditMarkup($data['notification']['notification_content']);
    $final_request_data                           = array(
        'app_id' => $app_id,
        'include_player_ids' => $data['send_to'],
        'send_after' => new \DateTime('1 second'),
        'isChrome' => false,
        'contents' => array(
            'en' => $data['notification']['notification_content']
        ),
        'headings' => array(
            'en' => $data['notification']['notification_title']
        ),
        'android_led_color' => 'FF0000FF',
        'priority' => 10
    );
    if (!empty($data['notification']['notification_data'])) {
        $final_request_data['data'] = $data['notification']['notification_data'];
    }
    if (!empty($data['notification']['notification_image'])) {
        $final_request_data['large_icon'] = $data['notification']['notification_image'];
    }
    if ($push_type == 'web') {
        // Open the post, profile or page the notification is about, and show the sender's picture
        $link = !empty($data['notification']['notification_data']['url']) ? $data['notification']['notification_data']['url'] : '';
        $final_request_data['url'] = preg_match('#^https?://#i', $link) ? $link : Wo_SeoLink($link);
        if (!empty($data['notification']['notification_image'])) {
            $final_request_data['chrome_web_icon'] = $data['notification']['notification_image'];
        }
    }
    if (!empty($data['options'])) {
        $final_request_data = array_merge($final_request_data, $data['options']);
        unset($final_request_data['send_after']);
    }
    $fields = json_encode($final_request_data);
    $ch     = curl_init();
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_URL, "https://onesignal.com/api/v1/notifications");
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json; charset=utf-8',
        'Authorization: Basic ' . $app_key
    ));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
    curl_setopt($ch, CURLOPT_HEADER, FALSE);
    curl_setopt($ch, CURLOPT_POST, TRUE);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, TRUE);
    $response = curl_exec($ch);
    curl_close($ch);
    $response = json_decode($response);
    if (!empty($response->id)) {
        return $response->id;
    }
    return false;
}
// Browser notification for a call. $state: 'calling' or 'missed'. The missed one replaces the calling one.
function Wo_SendWebCallPush($to_id, $type, $state = 'calling') {
    global $wo;
    $to = Wo_UserData(intval($to_id));
    if ($wo['config']['web_push'] != 1 || empty($to['web_device_id']) || $to['user_id'] == $wo['user']['user_id'] || Wo_IsBlocked($to['user_id'])) {
        return false;
    }
    if ($state == 'calling' && class_exists('BitchatSecurity') && !BitchatSecurity::rateLimit('call_push', $wo['user']['user_id'] . '-' . $to['user_id'], 5, 120)) {
        return false;
    }
    $site  = rtrim($wo['config']['site_url'], '/');
    $label = ($type == 'audio') ? 'voice call' : 'video call';
    return Wo_SendPushNotification(array(
        'send_to' => array($to['web_device_id']),
        'notification' => array(
            'notification_content' => ($state == 'missed') ? 'Missed ' . $label : 'Incoming ' . $label . '. Tap to answer.',
            'notification_title' => $wo['user']['name'],
            'notification_image' => $wo['user']['avatar'],
            'notification_data' => array(
                'type' => 'call',
                'url' => ($state == 'missed') ? $site . '/messages/' . $wo['user']['user_id'] : $site . '/?call=1'
            )
        ),
        'options' => array(
            'web_push_topic' => 'call-' . $wo['user']['user_id'],
            'ttl' => ($state == 'missed') ? 86400 : 35
        )
    ), 'web');
}
?>
