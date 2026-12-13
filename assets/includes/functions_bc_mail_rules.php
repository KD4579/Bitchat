<?php
// Rules for who a mail campaign writes to, in which order and how fast.
// - Dead address: goes to Wo_Mail_Suppression and is never written to again.
// - Full mailbox: tried again after 7 days, then after 21 more, then left alone for that campaign.
// - Fake address (throw-away, mistyped or impossible): goes to Wo_Mail_Suppression before the first email.
// - People who did the most on Bitchat come first.
// - The daily number only goes up after a full day with few bounces.
// Used by functions_mail_campaigns.php and tools/email-templates/bounce_sync.php (which loads only this file, so no
// database call may run while it loads).

define('BC_MAIL_FULL_TRIES', 3);
define('BC_MAIL_RAMP', array(30, 40, 55, 75, 100, 130, 170, 220, 280, 350, 450, 550, 700, 850, 1000));

/** What a delivery error means: full, dead, policy (our sending is refused, not the address) or other. */
function Bc_McBounceKind($text) {
    if (preg_match('/\b[45]\.7\.\d+|\b421\b|spam|black ?list|block ?list|reputation|rate limit|at a rate|too many|too quickly|grey ?list/i', $text)) {
        return 'policy';
    }
    if (preg_match('/\b[45]\.2\.2\b|mailbox (is )?full|inbox is full|over ?quota|quota exceeded|exceeded.{0,20}quota|out of storage|insufficient (system )?storage/i', $text)) {
        return 'full';
    }
    if (preg_match('/\b5\.1\.(1|2|3|6|10)\b|\b5\.2\.1\b|user unknown|unknown (user|recipient)|no such (user|recipient|mailbox)|does(n.t| not) exist|invalid recipient|address rejected'
        . '|mailbox (unavailable|not found|is disabled|disabled)|account.{0,30}(disabled|suspended|inactive|closed|deleted)|inactive email|unrouteable address'
        . '|all relevant MX records point to non-existent hosts|no mx|domain .{0,80}not found/i', $text)) {
        return 'dead';
    }
    return 'other';
}

/** Why an address cannot be a real inbox, or '' when it looks fine (also when the name servers give no clear answer). */
function Bc_McFakeReason($email, $source = '') {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'not a valid address';
    }
    list($name, $domain) = explode('@', $email);
    static $throwaway = null;
    if ($throwaway === null) {
        $throwaway = array_flip(array_map('strtolower', Wo_McDisposableDomains()));
    }
    for ($part = $domain; strpos($part, '.') !== false; $part = substr($part, strpos($part, '.') + 1)) {
        if (isset($throwaway[$part])) {
            return 'throw-away address';
        }
    }
    if (preg_match('/(^|\.)(example\.(com|net|org)|test|invalid|localhost|local)$/', $domain)) {
        return 'example address';
    }
    if (preg_match('/^(gmial|gmai|gamil|gmal|gnail|gmaill|gmali|gmil|hotmial|hotmal|hotmil|outlok|yaho|yahooo|iclod)\.com$|^(gmail|hotmail|yahoo|outlook|icloud)\.(con|cim|comm|om|cm)$|^gmail\.co$/', $domain)) {
        return 'mistyped address';
    }
    if (preg_match('/^(no-?reply|do-?not-?reply|postmaster|mailer-daemon)$/', $name)) {
        return 'not a person';
    }
    // Gmail names have 6 to 30 letters, digits and dots. A Google sign-up proves the address, whatever it looks like.
    if ($source != 'google' && ($domain == 'gmail.com' || $domain == 'googlemail.com')) {
        $plain = str_replace('.', '', explode('+', $name)[0]);
        if (!preg_match('/^[a-z0-9]{6,30}$/', $plain) || strpos($name, '..') !== false) {
            return 'impossible Gmail name';
        }
    }
    return Bc_McDomainTakesMail($domain) === false ? 'domain has no mail server' : '';
}

/** true or false, or null when the name servers did not answer. */
function Bc_McDomainTakesMail($domain) {
    static $known = array();
    if (array_key_exists($domain, $known)) {
        return $known[$domain];
    }
    $mx = @dns_get_record($domain . '.', DNS_MX);
    if ($mx === false) {
        return $known[$domain] = null;
    }
    foreach ($mx as $row) {
        if (trim($row['target'], '.') !== '') {
            return $known[$domain] = true;
        }
    }
    if (!empty($mx)) {
        return $known[$domain] = false;   // "null MX": the domain says it takes no mail
    }
    $host = @dns_get_record($domain . '.', DNS_A);
    if ($host === false) {
        return $known[$domain] = null;
    }
    return $known[$domain] = !empty($host);
}

/** Adds an address to the never-again list without changing why it is already there. */
function Bc_McNeverAgain($email, $reason, $detail) {
    global $sqlConnect;
    mysqli_query($sqlConnect, "INSERT IGNORE INTO " . T_MAIL_SUPPRESSION . " (email, reason, detail, time) VALUES ('"
        . mysqli_real_escape_string($sqlConnect, strtolower(trim($email))) . "', '" . mysqli_real_escape_string($sqlConnect, $reason) . "', '"
        . mysqli_real_escape_string($sqlConnect, mb_substr($detail, 0, 250)) . "', " . time() . ")");
    return mysqli_affected_rows($sqlConnect) > 0;
}

/** Orders a campaign's queue by what people did on Bitchat, then by how recently they were here. */
function Bc_McPrioritise($campaign_id) {
    global $sqlConnect;
    $campaign_id = intval($campaign_id);
    $now         = time();
    $count       = function ($table, $column, $where = '1') {
        return "LEFT JOIN (SELECT {$column} AS person, COUNT(*) AS total FROM {$table} WHERE {$where} GROUP BY {$column})";
    };
    return mysqli_query($sqlConnect, "UPDATE " . T_MAIL_QUEUE . " q JOIN " . T_USERS . " u ON u.user_id = q.user_id "
        . $count(T_POSTS, 'user_id', "postType = 'post'") . " p ON p.person = q.user_id "
        . $count(T_COMMENTS, 'user_id') . " c ON c.person = q.user_id "
        . $count(T_COMMENTS_REPLIES, 'user_id') . " a ON a.person = q.user_id "
        . $count(T_MESSAGES, 'from_id') . " m ON m.person = q.user_id "
        . $count(T_REACTIONS, 'user_id') . " r ON r.person = q.user_id "
        . "SET q.priority = u.lastseen + 10000000000 * (
              4 * LEAST(COALESCE(p.total, 0), 50)
            + 3 * LEAST(COALESCE(c.total, 0) + COALESCE(a.total, 0), 50)
            + 3 * LEAST(COALESCE(m.total, 0), 50)
            + LEAST(COALESCE(r.total, 0), 100)
            + CASE WHEN u.lastseen > {$now} - 2592000 THEN 150 WHEN u.lastseen > {$now} - 7776000 THEN 100
                   WHEN u.lastseen > {$now} - 15552000 THEN 60 WHEN u.lastseen > {$now} - 31536000 THEN 30 ELSE 0 END
            + IF(u.src = 'google', 5, 0))
        WHERE q.campaign_id = {$campaign_id} AND q.status IN ('pending', 'full')");
}

/** Takes people out of a welcome-back campaign who are here already: the automated accounts and whoever an earlier email brought back. */
function Bc_McSkipPresent($campaign_id) {
    global $sqlConnect;
    $campaign_id = intval($campaign_id);
    mysqli_query($sqlConnect, "UPDATE " . T_MAIL_QUEUE . " q LEFT JOIN (SELECT DISTINCT user_id FROM " . T_MAIL_QUEUE . " WHERE returned_at > 0) b ON b.user_id = q.user_id
        SET q.status = 'skipped', q.error = 'already came back'
        WHERE q.campaign_id = {$campaign_id} AND q.status = 'pending' AND (b.user_id IS NOT NULL OR q.user_id IN (" . Bc_GhostIds() . "))");
    return mysqli_affected_rows($sqlConnect);
}

/** Last check right before sending. Returns '' to send, or why not. */
function Bc_McSkipReason($campaign, $row) {
    if (floatval($campaign['bonus_trdc']) > 0 && intval($row['lastseen']) > time() - 14 * 86400) {
        return 'already active';
    }
    $fake = Bc_McFakeReason($row['email'], $row['src']);
    if ($fake != '') {
        Bc_McNeverAgain($row['email'], 'fake', $fake);
        return $fake;
    }
    return '';
}

/* ------------------------------------------------------------ daily number */

function Bc_McRampCap($step) {
    $last = count(BC_MAIL_RAMP) - 1;
    return $step <= $last ? BC_MAIL_RAMP[max(0, $step)] : intval(round(BC_MAIL_RAMP[$last] * pow(1.1, $step - $last)));
}

/** The step for the next day. $sent: emails on the last sending day. $n and $bad: the last 100 emails and how many bounced. */
function Bc_McNextStep($step, $sent, $n, $bad) {
    $rate = $n > 0 ? $bad / $n : 0;
    if ($bad >= 3 && $rate > 0.035) {
        return max(0, $step - 1);
    }
    if ($bad >= 2 && $rate > 0.02) {
        return $step;
    }
    return $sent >= 0.8 * Bc_McRampCap($step) ? $step + 1 : $step;
}

/** Once a day, before the first email: decide whether today may be bigger than the last sending day. */
function Bc_McRampTick() {
    global $sqlConnect;
    $today = strtotime('today');
    $last  = intval(Wo_McConfig('campaign_ramp_day', 0));
    if ($last >= $today) {
        return;
    }
    if ($last > 0) {
        $sent  = mysqli_fetch_row(mysqli_query($sqlConnect, "SELECT COUNT(*) FROM " . T_MAIL_QUEUE . " WHERE status IN ('sent','bounced','full') AND sent_at >= {$last} AND sent_at < " . ($last + 86400)));
        $state = mysqli_fetch_row(mysqli_query($sqlConnect, "SELECT COUNT(*), COALESCE(SUM(status IN ('bounced','failed')), 0) FROM (SELECT q.status FROM " . T_MAIL_QUEUE . " q
            JOIN " . T_MAIL_CAMPAIGNS . " c ON c.id = q.campaign_id AND c.status = 'sending'
            WHERE q.status IN ('sent','bounced','failed') AND q.sent_at > " . (time() - 3 * 86400) . " ORDER BY q.sent_at DESC LIMIT 100) t"));
        $step  = intval(Wo_McConfig('campaign_ramp_step', 0));
        Wo_McSetConfig('campaign_ramp_step', Bc_McNextStep($step, intval($sent[0]), intval($state[0]), intval($state[1])));
    }
    Wo_McSetConfig('campaign_ramp_day', $today);
}
