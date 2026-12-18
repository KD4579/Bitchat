<?php
// What people who are not on Bitchat right now get told.
// - Bc_AppAlerts(): the Android app (1.0.7+) asks for this in the background and shows it as phone notifications.
// - Bc_AwayReminder(): one line about what someone missed, used by the app and by Bc_WebReminderTick().
// - Bc_WebReminderTick(): once a day from cron-job.php, browser push after 1, 3, 7, 14 and 30 days away. Wo_Config bc_web_reminders = 1 turns it on.
// Only real activity is counted: the automated "ghost" accounts are left out everywhere.

function Bc_GhostIds() {
    global $wo;
    $ids = array_filter(array_map('intval', explode(',', (string) ($wo['config']['ghost_activity_accounts'] ?? ''))));
    return empty($ids) ? '0' : implode(',', $ids);
}

function Bc_Value($sql) {
    global $sqlConnect;
    $query = mysqli_query($sqlConnect, $sql);
    $row   = $query ? mysqli_fetch_row($query) : null;
    return $row ? intval($row[0]) : 0;
}

function Bc_Plural($count, $one, $many) {
    return $count . ' ' . ($count == 1 ? $one : $many);
}

// Chats someone may hear about: not blocked in either direction, not muted
function Bc_MessageFilter($user_id) {
    return "m.to_id = {$user_id} AND m.page_id = 0 AND m.group_id = 0 AND m.seen = 0 AND m.deleted_two = '0' AND m.from_id <> {$user_id}"
        . " AND NOT EXISTS (SELECT 1 FROM " . T_BLOCKS . " b WHERE (b.blocker = {$user_id} AND b.blocked = m.from_id) OR (b.blocked = {$user_id} AND b.blocker = m.from_id))"
        . " AND NOT EXISTS (SELECT 1 FROM " . T_MUTE . " q WHERE q.user_id = {$user_id} AND q.chat_id = m.from_id AND q.type = 'user' AND q.notify = 'no')";
}

// Short text for one notification, or '' for the kinds that are not worth an alert
function Bc_NotificationLine($row) {
    global $wo;
    $keys = array(
        'following' => 'followed_you',
        'comment' => 'commented_on_post',
        'share_post' => 'share_post',
        'shared_your_post' => 'share_post',
        'liked_post' => 'liked_post',
        'comment_mention' => 'comment_mention',
        'post_mention' => 'post_mention',
        'comment_reply' => 'replied_to_comment',
        'comment_reply_mention' => 'comment_reply_mention',
        'also_replied' => 'also_replied',
        'liked_comment' => 'liked_comment',
        'profile_wall_post' => 'posted_on_timeline',
        'visited_profile' => 'profile_visted',
        'requested_to_join_group' => 'requested_to_join_group'
    );
    $type = $row['type'];
    $key  = $keys[$type] ?? '';
    if ($type == 'reaction') {
        $key = array('post' => 'reacted_to_your_post', 'comment' => 'reacted_to_your_comment', 'replay' => 'reacted_to_your_replay')[$row['text']] ?? '';
    } else if ($type == 'accepted_request') {
        $key = ($wo['config']['connectivitySystem'] == 1) ? 'accepted_friend_request' : 'accepted_follow_request';
    }
    if ($key == '' || empty($wo['lang'][$key])) {
        return '';
    }
    $words = trim(html_entity_decode(strip_tags((string) $row['text']), ENT_QUOTES));
    $text  = str_replace(array('{postType}', '{post}', '{comment}'), array($wo['lang']['post_n_label'], '', mb_substr($words, 0, 60)), $wo['lang'][$key]);
    return trim(str_replace('""', '', $text));
}

// Everything new since the app last asked. $last_n and $last_m: highest notification and message id it has seen, -1 on the first call.
function Bc_AppAlerts($user, $last_n, $last_m, $want_reminder) {
    global $wo, $sqlConnect;
    $user_id = intval($user['user_id']);
    $ghosts  = Bc_GhostIds();
    $recent  = time() - 3 * 86400;
    $site    = rtrim(Wo_SeoLink('index.php?link1=messages'), '/');
    $result  = array(
        'n' => Bc_Value("SELECT MAX(id) FROM " . T_NOTIFICATION . " WHERE recipient_id = {$user_id}"),
        'm' => Bc_Value("SELECT MAX(id) FROM " . T_MESSAGES . " WHERE to_id = {$user_id} OR group_id IN (SELECT group_id FROM " . T_GROUP_CHAT_USERS . " WHERE user_id = {$user_id})"),
        'items' => array()
    );
    if ($last_n < 0 || $last_m < 0) {
        return $result;
    }
    // Private messages, one alert per person. The text itself is left out: it would show on a locked screen.
    $query = mysqli_query($sqlConnect, "SELECT m.from_id, COUNT(*) AS total FROM " . T_MESSAGES . " m WHERE " . Bc_MessageFilter($user_id) . " AND m.id > {$last_m} AND m.time > {$recent} GROUP BY m.from_id ORDER BY MAX(m.id) DESC LIMIT 4");
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $sender = Wo_UserData($row['from_id']);
        if (!empty($sender['user_id'])) {
            $result['items'][] = array(
                'tag' => 'chat-' . $sender['user_id'],
                'channel' => 'messages',
                'title' => html_entity_decode($sender['name'], ENT_QUOTES),
                'text' => $row['total'] > 1 ? 'Sent you ' . intval($row['total']) . ' messages' : 'Sent you a message',
                'url' => $site . '/' . $sender['user_id']
            );
        }
    }
    // Group chats
    $query = mysqli_query($sqlConnect, "SELECT g.group_id, g.group_name, COUNT(*) AS total FROM " . T_GROUP_CHAT_USERS . " u JOIN " . T_MESSAGES . " m ON m.group_id = u.group_id JOIN " . T_GROUP_CHAT . " g ON g.group_id = u.group_id"
        . " WHERE u.user_id = {$user_id} AND u.active = '1' AND m.from_id <> {$user_id} AND m.id > {$last_m} AND m.time > {$recent} AND m.time > CAST(u.last_seen AS UNSIGNED)"
        . " AND NOT EXISTS (SELECT 1 FROM " . T_MUTE . " q WHERE q.user_id = {$user_id} AND q.chat_id = u.group_id AND q.type = 'group' AND q.notify = 'no') GROUP BY g.group_id, g.group_name LIMIT 3");
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $result['items'][] = array(
            'tag' => 'group-' . $row['group_id'],
            'channel' => 'messages',
            'title' => html_entity_decode($row['group_name'], ENT_QUOTES),
            'text' => Bc_Plural($row['total'], 'new message', 'new messages'),
            'url' => $site
        );
    }
    // Followers, comments, reactions. The person's own choices in Settings were applied when these were saved.
    $lines = array();
    $query = mysqli_query($sqlConnect, "SELECT * FROM " . T_NOTIFICATION . " WHERE recipient_id = {$user_id} AND seen = 0 AND id > {$last_n} AND time > {$recent} AND notifier_id > 0 AND notifier_id NOT IN ({$ghosts}) ORDER BY id DESC LIMIT 30");
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $line   = Bc_NotificationLine($row);
        $sender = $line == '' ? array() : Wo_UserData($row['notifier_id']);
        if (!empty($sender['user_id'])) {
            $lines[] = array(
                'tag' => 'n-' . $row['id'],
                'channel' => 'activity',
                'title' => html_entity_decode($sender['name'], ENT_QUOTES),
                'text' => $line,
                'url' => Wo_SeoLink($row['url'])
            );
        }
    }
    if (count($lines) > 3) {
        $lines = array(array(
            'tag' => 'activity',
            'channel' => 'activity',
            'title' => Bc_Plural(count($lines), 'new notification', 'new notifications'),
            'text' => $lines[0]['title'] . ' ' . $lines[0]['text'],
            'url' => rtrim($wo['config']['site_url'], '/') . '/'
        ));
    }
    $result['items'] = array_merge($result['items'], $lines);
    if (empty($result['items']) && $want_reminder) {
        $reminder = Bc_AwayReminder($user);
        if ($reminder) {
            $result['items'][] = $reminder;
        }
    }
    return $result;
}

// One true sentence about what someone missed, or null when there is nothing or they switched reminders off
function Bc_AwayReminder($user) {
    global $wo;
    $settings = $user['notification_settings'] ?? '';
    if (!is_array($settings)) {
        $settings = json_decode(html_entity_decode((string) $settings), true);
    }
    if (is_array($settings) && isset($settings['e_reminders']) && $settings['e_reminders'] != 1) {
        return null;
    }
    $user_id = intval($user['user_id']);
    $ghosts  = Bc_GhostIds();
    $since   = max(intval($user['lastseen']), time() - 30 * 86400);
    $item    = array('tag' => 'reminder', 'channel' => 'reminders', 'url' => rtrim($wo['config']['site_url'], '/') . '/');
    $count   = Bc_Value("SELECT COUNT(*) FROM " . T_MESSAGES . " m WHERE " . Bc_MessageFilter($user_id) . " AND m.time > " . (time() - 60 * 86400));
    if ($count > 0) {
        return array('title' => Bc_Plural($count, 'unread message', 'unread messages'), 'text' => 'Open your chats to read and reply.', 'url' => Wo_SeoLink('index.php?link1=messages')) + $item;
    }
    $count = Bc_Value("SELECT COUNT(*) FROM " . T_NOTIFICATION . " WHERE recipient_id = {$user_id} AND seen = 0 AND time > {$since} AND notifier_id > 0 AND notifier_id NOT IN ({$ghosts}) AND type IN ('following','comment','reaction','share_post','shared_your_post','comment_reply','post_mention','comment_mention')");
    if ($count > 0) {
        return array('title' => Bc_Plural($count, 'new notification', 'new notifications'), 'text' => 'People followed you or reacted while you were away.') + $item;
    }
    $count = Bc_Value("SELECT COUNT(*) FROM " . T_POSTS . " p JOIN " . T_FOLLOWERS . " f ON f.following_id = p.user_id AND f.follower_id = {$user_id} AND f.active = '1' WHERE p.time > {$since} AND p.active = 1 AND p.user_id NOT IN ({$ghosts})");
    if ($count > 0) {
        return array('title' => Bc_Plural(min($count, 99), 'new post', 'new posts') . ($count > 99 ? ' and more' : ''), 'text' => 'From people you follow on Bitchat.') + $item;
    }
    return null;
}

// Browser push for people who have been away. Runs once a day, so each step (1, 3, 7, 14, 30 days) is reached once.
function Bc_WebReminderTick() {
    global $wo, $sqlConnect;
    if (($wo['config']['bc_web_reminders'] ?? '0') != '1' || $wo['config']['web_push'] != 1) {
        return 0;
    }
    $today = gmdate('Y-m-d');
    if (($wo['config']['bc_web_reminders_day'] ?? '') == $today) {
        return 0;
    }
    if (!Wo_SaveConfig('bc_web_reminders_day', $today)) {   // first, so a failure cannot send twice
        return 0;
    }
    $steps = array();
    foreach (array(1, 3, 7, 14, 30) as $days) {
        $steps[] = '(lastseen > ' . (time() - ($days + 1) * 86400) . ' AND lastseen <= ' . (time() - $days * 86400) . ')';
    }
    $sent  = 0;
    $query = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_USERS . " WHERE web_device_id <> '' AND active = '1' AND banned = '0' AND user_id NOT IN (" . Bc_GhostIds() . ") AND (" . implode(' OR ', $steps) . ") LIMIT 300");
    while ($query && $row = mysqli_fetch_assoc($query)) {
        $user     = Wo_UserData($row['user_id']);
        $reminder = empty($user['user_id']) ? null : Bc_AwayReminder($user);
        if (!$reminder) {
            continue;
        }
        $sent += Wo_SendPushNotification(array(
            'send_to' => array($user['web_device_id']),
            'notification' => array(
                'notification_content' => $reminder['text'],
                'notification_title' => $reminder['title'],
                'notification_data' => array('type' => 'reminder', 'url' => $reminder['url'])
            ),
            // Early evening where the person is
            'options' => array('delayed_option' => 'timezone', 'delivery_time_of_day' => '6:30PM', 'web_push_topic' => 'reminder', 'ttl' => 43200)
        ), 'web') ? 1 : 0;
    }
    return $sent;
}

/**
 * Notes that this member uses the Android app and which version (user agent "BitchatApp/1.0.8").
 * At most once an hour per session, or when the version changes. Used to email people with an older app.
 */
function Bc_TrackAppUser() {
    global $wo, $sqlConnect;
    if (empty($wo['loggedin']) || empty($wo['user']['user_id'])) {
        return;
    }
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if (!preg_match('/BitchatApp\/(\d{1,3}\.\d{1,3}\.\d{1,3})/', $ua, $m)) {
        return;
    }
    $version = $m[1];
    $key     = 'bc_app_seen';
    if (isset($_SESSION[$key]) && $_SESSION[$key]['v'] === $version && $_SESSION[$key]['t'] > time() - 3600) {
        return;
    }
    $_SESSION[$key] = array('v' => $version, 't' => time());
    $uid = intval($wo['user']['user_id']);
    $now = time();
    try {
        @mysqli_query($sqlConnect, "INSERT INTO Wo_Bc_App_Users (user_id, version, first_seen, last_seen) VALUES ({$uid}, '{$version}', {$now}, {$now})
            ON DUPLICATE KEY UPDATE version = VALUES(version), last_seen = VALUES(last_seen)");
    } catch (Throwable $e) {
        // tracking must never break a page
    }
}
