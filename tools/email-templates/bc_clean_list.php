<?php
// Puts fake addresses of the whole member list on the never-again list, before a campaign is created.
// Usage: php tools/email-templates/bc_clean_list.php [--apply]   (without --apply it only counts)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(dirname(__DIR__, 2));
require 'assets/init.php';
$apply = in_array('--apply', $argv);
if (Bc_McDomainTakesMail('gmail.com') !== true) {
    exit("The name servers do not answer, nothing checked\n");
}
$found = array();
$query = mysqli_query($sqlConnect, "SELECT u.email, u.src FROM " . T_USERS . " u WHERE " . Wo_McAudienceWhere('clean'));
while ($row = mysqli_fetch_assoc($query)) {
    $why = Bc_McFakeReason($row['email'], $row['src']);
    if ($why == '') {
        continue;
    }
    $domain = substr(strrchr($row['email'], '@'), 1);
    $found[$why][$domain] = ($found[$why][$domain] ?? 0) + 1;
    if ($apply) {
        Bc_McNeverAgain($row['email'], 'fake', $why);
    }
}
foreach ($found as $why => $domains) {
    arsort($domains);
    echo $why, ': ', array_sum($domains), ' (', implode(', ', array_slice(array_keys($domains), 0, 60)), ")\n";
}
echo $apply ? "Saved\n" : "Nothing saved\n";
