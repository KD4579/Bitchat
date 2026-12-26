<?php
// +------------------------------------------------------------------------+
// | @author Deen Doughouz (DoughouzForest)
// | @author_url 1: http://www.wowonder.com
// | @author_url 2: http://codecanyon.net/user/doughouzforest
// | @author_email: wowondersocial@gmail.com
// +------------------------------------------------------------------------+
// | WoWonder - The Ultimate Social Networking Platform
// | Copyright (c) 2022 WoWonder. All rights reserved.
// +------------------------------------------------------------------------+
function Wo_IsLightColor($hex) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) == 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    return $luminance > 0.5;
}

function sanitize_output($buffer) {
    $search  = array(
        '/\>[^\S ]+/s', // strip whitespaces after tags, except space
        '/[^\S ]+\</s', // strip whitespaces before tags, except space
        '/(\s)+/s', // shorten multiple whitespace sequences
        '/<!--(.|\s)*?-->/'
        // Remove HTML comments
    );
    $replace = array(
        '>',
        '<',
        '\\1',
        ''
    );
    $buffer  = preg_replace($search, $replace, $buffer);
    return $buffer;
}
function Wo_LoadPage($page_url = '') {
    global $wo, $db;
    $create_file = false;
    if ($page_url == 'sidebar/content' && $wo['loggedin'] == true && $wo['config']['cache_sidebar'] == 1) {
        $file_path = './cache/sidebar-' . $wo['user']['user_id'] . '.tpl';
        if (file_exists($file_path)) {
            $get_file = file_get_contents($file_path);
            if (!empty($get_file)) {
                return $get_file;
            }
        } else {
            $create_file = true;
        }
    }
    $page         = './themes/' . $wo['config']['theme'] . '/layout/' . $page_url . '.phtml';
    $page_content = '';
    ob_start();
    require($page);
    $page_content = ob_get_contents();
    ob_end_clean();
    if ($create_file == true && $wo['config']['cache_sidebar'] == 1) {
        $create_sidebar_file = file_put_contents($file_path, $page_content);
        setcookie("last_sidebar_update", time(), time() + (10 * 365 * 24 * 60 * 60));
    }
    return $page_content;
}
function Wo_CleanCache($user_id = '', $where = 'sidebar') {
    global $wo;
    if ($wo['config']['cache_sidebar'] == 0 || $wo['loggedin'] == false) {
        return false;
    }
    $file_path = './cache/sidebar-' . $wo['user']['user_id'] . '.tpl';
    if (file_exists($file_path)) {
        unlink($file_path);
    }
}
function Wo_CustomCode($a = false, $code = array()) {
    global $wo;
    $theme       = $wo['config']['theme'];
    $data        = array();
    $result      = false;
    $custom_code = array(
        "themes/$theme/custom/js/head.js",
        "themes/$theme/custom/js/footer.js",
        "themes/$theme/custom/css/style.css"
    );
    if ($a == 'g') {
        foreach ($custom_code as $key => $filepath) {
            if (is_readable($filepath)) {
                $data[$key] = file_get_contents($filepath);
            }
        }
        $result = $data;
    } else if ($a == 'p' && !empty($code)) {
        foreach ($code as $key => $content) {
            if (!isset($custom_code[$key])) {
                continue;
            }
            $target_real = realpath(dirname($custom_code[$key]));
            $allowed_base = realpath("themes/$theme/custom");
            if ($target_real === false || $allowed_base === false || strpos($target_real, $allowed_base) !== 0) {
                continue;
            }
            if (is_writable($custom_code[$key])) {
                @file_put_contents($custom_code[$key], base64_decode($content));
            }
        }
        $result = true;
    }
    return $result;
}
function Wo_LoadAdminPage($page_url = '') {
    global $wo, $db, $sqlConnect;
    $page         = './admin-panel/pages/' . $page_url . '.phtml';
    $page_content = '';
    ob_start();
    require($page);
    $page_content = ob_get_contents();
    ob_end_clean();
    return $page_content;
}
function Wo_LoadAdminLinkSettings($link = '') {
    global $site_url;
    return $site_url . '/admin-cp/' . $link;
}
function Wo_LoadAdminLink($link = '') {
    global $site_url;
    return $site_url . '/admin-panel/' . $link;
}
function Wo_SizeUnits($bytes = 0) {
    if ($bytes >= 1073741824) {
        $bytes = round(($bytes / 1073741824)) . ' GB';
    } elseif ($bytes >= 1048576) {
        $bytes = round(($bytes / 1048576)) . ' MB';
    } elseif ($bytes >= 1024) {
        $bytes = round(($bytes / 1024)) . ' KB';
    }
    return $bytes;
}
function Wo_MultipleArrayFiles($file_post) {
    if (!is_array($file_post)) {
        return array();
    }
    $wo_file_array = array();
    $wo_file_count = count($file_post['name']);
    $wo_file_keys  = array_keys($file_post);
    for ($i = 0; $i < $wo_file_count; $i++) {
        foreach ($wo_file_keys as $key) {
            $wo_file_array[$i][$key] = $file_post[$key][$i];
        }
    }
    return $wo_file_array;
}
function Wo_IsValidMimeType($mimeTypes = array()) {
    if (!is_array($mimeTypes) || empty($mimeTypes)) {
        return false;
    }
    $result = true;
    foreach ($mimeTypes as $value) {
        $type = explode('/', $value);
        if ($type[0] != 'image' && $type[0] != 'video') {
            $result = false;
            break;
        }
    }
    return $result;
}
function url_slug($str, $options = array()) {
    // Make sure string is in UTF-8 and strip invalid UTF-8 characters
    $str      = mb_convert_encoding((string) $str, 'UTF-8', mb_list_encodings());
    $defaults = array(
        'delimiter' => '-',
        'limit' => null,
        'lowercase' => true,
        'replacements' => array(),
        'transliterate' => true
    );
    // Merge options
    $options  = array_merge($defaults, $options);
    $char_map = array(
        // Latin
        'À' => 'A',
        'Á' => 'A',
        'Â' => 'A',
        'Ã' => 'A',
        'Ä' => 'A',
        'Å' => 'A',
        'Æ' => 'AE',
        'Ç' => 'C',
        'È' => 'E',
        'É' => 'E',
        'Ê' => 'E',
        'Ë' => 'E',
        'Ì' => 'I',
        'Í' => 'I',
        'Î' => 'I',
        'Ï' => 'I',
        'Ð' => 'D',
        'Ñ' => 'N',
        'Ò' => 'O',
        'Ó' => 'O',
        'Ô' => 'O',
        'Õ' => 'O',
        'Ö' => 'O',
        'Ő' => 'O',
        'Ø' => 'O',
        'Ù' => 'U',
        'Ú' => 'U',
        'Û' => 'U',
        'Ü' => 'U',
        'Ű' => 'U',
        'Ý' => 'Y',
        'Þ' => 'TH',
        'ß' => 'ss',
        'à' => 'a',
        'á' => 'a',
        'â' => 'a',
        'ã' => 'a',
        'ä' => 'a',
        'å' => 'a',
        'æ' => 'ae',
        'ç' => 'c',
        'è' => 'e',
        'é' => 'e',
        'ê' => 'e',
        'ë' => 'e',
        'ì' => 'i',
        'í' => 'i',
        'î' => 'i',
        'ï' => 'i',
        'ð' => 'd',
        'ñ' => 'n',
        'ò' => 'o',
        'ó' => 'o',
        'ô' => 'o',
        'õ' => 'o',
        'ö' => 'o',
        'ő' => 'o',
        'ø' => 'o',
        'ù' => 'u',
        'ú' => 'u',
        'û' => 'u',
        'ü' => 'u',
        'ű' => 'u',
        'ý' => 'y',
        'þ' => 'th',
        'ÿ' => 'y',
        // Latin symbols
        '©' => '(c)',
        // Greek
        'Α' => 'A',
        'Β' => 'B',
        'Γ' => 'G',
        'Δ' => 'D',
        'Ε' => 'E',
        'Ζ' => 'Z',
        'Η' => 'H',
        'Θ' => '8',
        'Ι' => 'I',
        'Κ' => 'K',
        'Λ' => 'L',
        'Μ' => 'M',
        'Ν' => 'N',
        'Ξ' => '3',
        'Ο' => 'O',
        'Π' => 'P',
        'Ρ' => 'R',
        'Σ' => 'S',
        'Τ' => 'T',
        'Υ' => 'Y',
        'Φ' => 'F',
        'Χ' => 'X',
        'Ψ' => 'PS',
        'Ω' => 'W',
        'Ά' => 'A',
        'Έ' => 'E',
        'Ί' => 'I',
        'Ό' => 'O',
        'Ύ' => 'Y',
        'Ή' => 'H',
        'Ώ' => 'W',
        'Ϊ' => 'I',
        'Ϋ' => 'Y',
        'α' => 'a',
        'β' => 'b',
        'γ' => 'g',
        'δ' => 'd',
        'ε' => 'e',
        'ζ' => 'z',
        'η' => 'h',
        'θ' => '8',
        'ι' => 'i',
        'κ' => 'k',
        'λ' => 'l',
        'μ' => 'm',
        'ν' => 'n',
        'ξ' => '3',
        'ο' => 'o',
        'π' => 'p',
        'ρ' => 'r',
        'σ' => 's',
        'τ' => 't',
        'υ' => 'y',
        'φ' => 'f',
        'χ' => 'x',
        'ψ' => 'ps',
        'ω' => 'w',
        'ά' => 'a',
        'έ' => 'e',
        'ί' => 'i',
        'ό' => 'o',
        'ύ' => 'y',
        'ή' => 'h',
        'ώ' => 'w',
        'ς' => 's',
        'ϊ' => 'i',
        'ΰ' => 'y',
        'ϋ' => 'y',
        'ΐ' => 'i',
        // Turkish
        'Ş' => 'S',
        'İ' => 'I',
        'Ç' => 'C',
        'Ü' => 'U',
        'Ö' => 'O',
        'Ğ' => 'G',
        'ş' => 's',
        'ı' => 'i',
        'ç' => 'c',
        'ü' => 'u',
        'ö' => 'o',
        'ğ' => 'g',
        // Russian
        'А' => 'A',
        'Б' => 'B',
        'В' => 'V',
        'Г' => 'G',
        'Д' => 'D',
        'Е' => 'E',
        'Ё' => 'Yo',
        'Ж' => 'Zh',
        'З' => 'Z',
        'И' => 'I',
        'Й' => 'J',
        'К' => 'K',
        'Л' => 'L',
        'М' => 'M',
        'Н' => 'N',
        'О' => 'O',
        'П' => 'P',
        'Р' => 'R',
        'С' => 'S',
        'Т' => 'T',
        'У' => 'U',
        'Ф' => 'F',
        'Х' => 'H',
        'Ц' => 'C',
        'Ч' => 'Ch',
        'Ш' => 'Sh',
        'Щ' => 'Sh',
        'Ъ' => '',
        'Ы' => 'Y',
        'Ь' => '',
        'Э' => 'E',
        'Ю' => 'Yu',
        'Я' => 'Ya',
        'а' => 'a',
        'б' => 'b',
        'в' => 'v',
        'г' => 'g',
        'д' => 'd',
        'е' => 'e',
        'ё' => 'yo',
        'ж' => 'zh',
        'з' => 'z',
        'и' => 'i',
        'й' => 'j',
        'к' => 'k',
        'л' => 'l',
        'м' => 'm',
        'н' => 'n',
        'о' => 'o',
        'п' => 'p',
        'р' => 'r',
        'с' => 's',
        'т' => 't',
        'у' => 'u',
        'ф' => 'f',
        'х' => 'h',
        'ц' => 'c',
        'ч' => 'ch',
        'ш' => 'sh',
        'щ' => 'sh',
        'ъ' => '',
        'ы' => 'y',
        'ь' => '',
        'э' => 'e',
        'ю' => 'yu',
        'я' => 'ya',
        // Ukrainian
        'Є' => 'Ye',
        'І' => 'I',
        'Ї' => 'Yi',
        'Ґ' => 'G',
        'є' => 'ye',
        'і' => 'i',
        'ї' => 'yi',
        'ґ' => 'g',
        // Czech
        'Č' => 'C',
        'Ď' => 'D',
        'Ě' => 'E',
        'Ň' => 'N',
        'Ř' => 'R',
        'Š' => 'S',
        'Ť' => 'T',
        'Ů' => 'U',
        'Ž' => 'Z',
        'č' => 'c',
        'ď' => 'd',
        'ě' => 'e',
        'ň' => 'n',
        'ř' => 'r',
        'š' => 's',
        'ť' => 't',
        'ů' => 'u',
        'ž' => 'z',
        // Polish
        'Ą' => 'A',
        'Ć' => 'C',
        'Ę' => 'e',
        'Ł' => 'L',
        'Ń' => 'N',
        'Ó' => 'o',
        'Ś' => 'S',
        'Ź' => 'Z',
        'Ż' => 'Z',
        'ą' => 'a',
        'ć' => 'c',
        'ę' => 'e',
        'ł' => 'l',
        'ń' => 'n',
        'ó' => 'o',
        'ś' => 's',
        'ź' => 'z',
        'ż' => 'z',
        // Latvian
        'Ā' => 'A',
        'Č' => 'C',
        'Ē' => 'E',
        'Ģ' => 'G',
        'Ī' => 'i',
        'Ķ' => 'k',
        'Ļ' => 'L',
        'Ņ' => 'N',
        'Š' => 'S',
        'Ū' => 'u',
        'Ž' => 'Z',
        'ā' => 'a',
        'č' => 'c',
        'ē' => 'e',
        'ģ' => 'g',
        'ī' => 'i',
        'ķ' => 'k',
        'ļ' => 'l',
        'ņ' => 'n',
        'š' => 's',
        'ū' => 'u',
        'ž' => 'z'
    );
    // Make custom replacements
    $str      = preg_replace(array_keys($options['replacements']), $options['replacements'], $str);
    // Transliterate characters to ASCII
    if ($options['transliterate']) {
        $str = str_replace(array_keys($char_map), $char_map, $str);
    }
    // Replace non-alphanumeric characters with our delimiter
    $str = preg_replace('/[^\p{L}\p{Nd}]+/u', $options['delimiter'], $str);
    // Remove duplicate delimiters
    $str = preg_replace('/(' . preg_quote($options['delimiter'], '/') . '){2,}/', '$1', $str);
    // Truncate slug to max. characters
    $str = mb_substr($str, 0, ($options['limit'] ? $options['limit'] : mb_strlen($str, 'UTF-8')), 'UTF-8');
    // Remove delimiter from ends
    $str = trim($str, $options['delimiter']);
    return $options['lowercase'] ? mb_strtolower($str, 'UTF-8') : $str;
}
function Wo_SeoLink($query = '') {
    global $wo, $config;
    if ($wo['config']['seoLink'] == 1) {
        $query = preg_replace(array(
            '/^index\.php\?link1=search&query=(.*)$/i',
            '/^index\.php\?link1=developers&page=(.*)$/i',
            '/^index\.php\?link1=reviews&id=(.*)$/i',
            '/^index\.php\?link1=order&id=(.*)$/i',
            '/^index\.php\?link1=customer_order&id=(.*)$/i',
            '/^index\.php\?link1=edit_fund&id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=show_fund&id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=timeline&u=([A-Za-z0-9_]+)&type=([A-Za-z0-9_]+)&id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=jobs$/i',
            '/^index\.php\?link1=forumaddthred&fid=(\d+)$/i',
            '/^index\.php\?link1=welcome&link2=password_reset&user_id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=welcome&last_url=(.*)$/i',
            '/^index\.php\?link1=([^\/]+)&query=$/i',
            '/^index\.php\?link1=post&id=(.*)$/i',
            '/^index\.php\?link1=post&id=([A-Za-z0-9_]+)&ref=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=terms&page=contact-us$/i',
            '/^index\.php\?link1=([^\/]+)&u=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=timeline&u=([A-Za-z0-9_]+)&type=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=messages&user=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=setting&page=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=setting&user=([A-Za-z0-9_]+)&page=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=([^\/]+)&app_id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=([^\/]+)&hash=([^\/]+)$/i',
            '/^index\.php\?link1=([^\/]+)&link2=([^\/]+)$/i',
            '/^index\.php\?link1=([^\/]+)&type=([^\/]+)$/i',
            '/^index\.php\?link1=([^\/]+)&p=([^\/]+)$/i',
            '/^index\.php\?link1=([^\/]+)&g=([^\/]+)$/i',
            '/^index\.php\?link1=page-setting&page=([A-Za-z0-9_]+)&link3=([A-Za-z0-9_-]+)&name=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=page-setting&page=([A-Za-z0-9_]+)&link3=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=page-setting&page=([^\/]+)$/i',
            '/^index\.php\?link1=group-setting&group=([A-Za-z0-9_]+)&link3=([A-Za-z0-9_-]+)&name=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=group-setting&group=([A-Za-z0-9_]+)&link3=([A-Za-z0-9_-]+)$/i',
            '/^index\.php\?link1=group-setting&group=([^\/]+)$/i',
            '/^index\.php\?link1=admincp&page=([^\/]+)$/i',
            '/^index\.php\?link1=game&id=([^\/]+)$/i',
            '/^index\.php\?link1=albums&user=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=create-album&album=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=edit-product&id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=products&c_id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=products&c_id=([A-Za-z0-9_]+)&sub_id=([A-Za-z0-9_]+)$/i',
            '/^index\.php\?link1=site-pages&page_name=(.*)$/i',
            '/^index\.php\?link1=create-blog$/i',
            '/^index\.php\?link1=my-blogs$/i',
            '/^index\.php\?link1=forum$/i',
            '/^index\.php\?link1=forumsadd&fid=(\d+)$/i',
            '/^index\.php\?link1=forums&fid=(\d+)$/i',
            '/^index\.php\?link1=showthread&tid=(\d+)$/i',
            '/^index\.php\?link1=threadreply&tid=(\d+)$/i',
            '/^index\.php\?link1=threadquote&tid=(\d+)$/i',
            '/^index\.php\?link1=editreply&tid=(\d+)$/i',
            '/^index\.php\?link1=edithread&tid=(\d+)$/i',
            '/^index\.php\?link1=mythreads$/i',
            '/^index\.php\?link1=mymessages$/i',
            '/^index\.php\?link1=read-blog&id=([^\/]+)$/i',
            '/^index\.php\?link1=blog-category&id=([^\/]+)$/i',
            '/^index\.php\?link1=edit-blog&id=([^\/]+)$/i',
            '/^index\.php\?link1=forum-members$/i',
            '/^index\.php\?link1=forum-members-byname&char=([a-zA-Z])$/i',
            '/^index\.php\?link1=forum-search$/i',
            '/^index\.php\?link1=forum-search-result$/i',
            '/^index\.php\?link1=forum-events$/i',
            '/^index\.php\?link1=forum-help$/i',
            '/^index\.php\?link1=events$/i',
            '/^index\.php\?link1=show-event&eid=(\d+)$/i',
            '/^index\.php\?link1=create-event$/i',
            '/^index\.php\?link1=edit-event&eid=(\d+)$/i',
            '/^index\.php\?link1=events-going$/i',
            '/^index\.php\?link1=events-invited$/i',
            '/^index\.php\?link1=events-interested$/i',
            '/^index\.php\?link1=events-past$/i',
            '/^index\.php\?link1=my-events$/i',
            '/^index\.php\?link1=movies$/i',
            '/^index\.php\?link1=movies-genre&genre=([A-Za-z-]+)$/i',
            '/^index\.php\?link1=movies-country&country=([A-Za-z-]+)$/i',
            '/^index\.php\?link1=watch-film&film-id=(\d+)$/i',
            '/^index\.php\?link1=advertise$/i',
            '/^index\.php\?link1=wallet$/i',
            '/^index\.php\?link1=create-ads$/i',
            '/^index\.php\?link1=edit-ads&id=(\d+)$/i',
            '/^index\.php\?link1=chart-ads&id=(\d+)$/i',
            '/^index\.php\?link1=manage-ads&id=(\d+)$/i',
            '/^index\.php\?link1=create-status$/i',
            '/^index\.php\?link1=friends-nearby$/i',
            '/^index\.php\?link1=([^\/]+)$/i',
            '/^index\.php\?link1=welcome$/i'
        ), array(
            $config['site_url'] . '/search/$1',
            $config['site_url'] . '/developers?page=$1',
            $config['site_url'] . '/reviews/$1',
            $config['site_url'] . '/order/$1',
            $config['site_url'] . '/customer_order/$1',
            $config['site_url'] . '/edit_fund/$1',
            $config['site_url'] . '/show_fund/$1',
            $config['site_url'] . '/$1/$2&id=$3',
            $config['site_url'] . '/jobs',
            $config['site_url'] . '/forums/add/$1/',
            $config['site_url'] . '/password-reset/$1',
            $config['site_url'] . '/welcome/?last_url=$1',
            $config['site_url'] . '/search/$2',
            $config['site_url'] . '/post/$1',
            $config['site_url'] . '/post/$1?ref=$2',
            $config['site_url'] . '/terms/contact-us',
            $config['site_url'] . '/$2',
            $config['site_url'] . '/$1/$2',
            $config['site_url'] . '/messages/$1',
            $config['site_url'] . '/setting/$1',
            $config['site_url'] . '/setting/$1/$2',
            $config['site_url'] . '/$1/$2',
            $config['site_url'] . '/$1/$2',
            $config['site_url'] . '/$1/$2',
            $config['site_url'] . '/$1/$2',
            $config['site_url'] . '/p/$2',
            $config['site_url'] . '/g/$2',
            $config['site_url'] . '/page-setting/$1/$2?name=$3',
            $config['site_url'] . '/page-setting/$1/$2',
            $config['site_url'] . '/page-setting/$1',
            $config['site_url'] . '/group-setting/$1/$2?name=$3',
            $config['site_url'] . '/group-setting/$1/$2',
            $config['site_url'] . '/group-setting/$1',
            $config['site_url'] . '/admincp/$1',
            $config['site_url'] . '/game/$1',
            $config['site_url'] . '/albums/$1',
            $config['site_url'] . '/create-album/$1',
            $config['site_url'] . '/edit-product/$1',
            $config['site_url'] . '/products/$1',
            $config['site_url'] . '/products/$1/$2',
            $config['site_url'] . '/site-pages/$1',
            $config['site_url'] . '/create-blog/',
            $config['site_url'] . '/my-blogs/',
            $config['site_url'] . '/forum/',
            $config['site_url'] . '/forums/add/$1/',
            $config['site_url'] . '/forums/$1/',
            $config['site_url'] . '/forums/thread/$1/',
            $config['site_url'] . '/forums/thread/reply/$1/',
            $config['site_url'] . '/forums/thread/quote/$1/',
            $config['site_url'] . '/forums/thread/edit/$1/',
            $config['site_url'] . '/forums/user/threads/edit/$1/',
            $config['site_url'] . '/forums/user/threads/',
            $config['site_url'] . '/forums/user/messages/',
            $config['site_url'] . '/read-blog/$1',
            $config['site_url'] . '/blog-category/$1',
            $config['site_url'] . '/edit-blog/$1',
            $config['site_url'] . '/forum/members/',
            $config['site_url'] . '/forum/members/$1/',
            $config['site_url'] . '/forum/search/',
            $config['site_url'] . '/forum/search-result/',
            $config['site_url'] . '/forum/events/',
            $config['site_url'] . '/forum/help/',
            $config['site_url'] . '/events/',
            $config['site_url'] . '/events/$1/',
            $config['site_url'] . '/events/create-event/',
            $config['site_url'] . '/events/edit/$1/',
            $config['site_url'] . '/events/going/',
            $config['site_url'] . '/events/invited/',
            $config['site_url'] . '/events/interested/',
            $config['site_url'] . '/events/past/',
            $config['site_url'] . '/events/my/',
            $config['site_url'] . '/movies/',
            $config['site_url'] . '/movies/genre/$1/',
            $config['site_url'] . '/movies/country/$1/',
            $config['site_url'] . '/movies/watch/$1',
            $config['site_url'] . '/advertise',
            $config['site_url'] . '/wallet/',
            $config['site_url'] . '/ads/create/',
            $config['site_url'] . '/ads/edit/$1/',
            $config['site_url'] . '/ads/chart/$1/',
            $config['site_url'] . '/admin/ads/edit/$1/',
            $config['site_url'] . '/status/create/',
            $config['site_url'] . '/friends-nearby/',
            $config['site_url'] . '/$1',
            $config['site_url']
        ), $query);
    } else {
        $query = $config['site_url'] . '/' . $query;
    }
    return $query;
}
function Wo_IsLogged() {
    if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
        $id = Wo_GetUserFromSessionID($_SESSION['user_id']);
        if (is_numeric($id) && !empty($id)) {
            return true;
        }
    } else if (!empty($_COOKIE['user_id'])) {
        $id = Wo_GetUserFromSessionID($_COOKIE['user_id']);
        if (is_numeric($id) && !empty($id)) {
            // Restore session from persistent cookie (PHP session expired but cookie still valid)
            $_SESSION['user_id'] = $_COOKIE['user_id'];
            // Refresh cookie with proper security flags (30-day rolling window)
            $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            setcookie("user_id", $_COOKIE['user_id'], [
                'expires' => time() + (30 * 24 * 60 * 60),
                'path' => '/',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            return true;
        }
    }
    return false;
}
function Wo_Redirect($url) {
    return header("Location: {$url}");
}
function Wo_Link($string) {
    global $site_url;
    return $site_url . '/' . $string;
}
function Wo_Sql_Result($res, $row = 0, $col = 0) {
    $numrows = mysqli_num_rows($res);
    if ($numrows && $row <= ($numrows - 1) && $row >= 0) {
        mysqli_data_seek($res, $row);
        $resrow = (is_numeric($col)) ? mysqli_fetch_row($res) : mysqli_fetch_assoc($res);
        if (isset($resrow[$col])) {
            return $resrow[$col];
        }
    }
    return false;
}
function Wo_UrlDomain($url) {
    $host = @parse_url($url, PHP_URL_HOST);
    if (!$host) {
        $host = $url;
    }
    if (substr($host, 0, 4) == "www.") {
        $host = substr($host, 4);
    }
    if (strlen($host) > 50) {
        $host = substr($host, 0, 47) . '...';
    }
    return $host;
}
function Wo_Secure($string, $censored_words = 0, $br = true, $strip = 0,$cleanString = true) {
    global $sqlConnect;
    $string = trim($string);
    if ($cleanString) {
        $string = cleanString($string);
    }
    $string = mysqli_real_escape_string($sqlConnect, $string);
    $string = htmlspecialchars($string, ENT_QUOTES);
    if ($br == true) {
        $string = str_replace('\r\n', " <br>", $string);
        $string = str_replace('\n\r', " <br>", $string);
        $string = str_replace('\r', " <br>", $string);
        $string = str_replace('\n', " <br>", $string);
    } else {
        $string = str_replace('\r\n', "", $string);
        $string = str_replace('\n\r', "", $string);
        $string = str_replace('\r', "", $string);
        $string = str_replace('\n', "", $string);
    }
    if ($strip == 1) {
        $string = stripslashes($string);
    }
    // REMOVED: str_replace('&amp;#', '&#') was reversing htmlspecialchars encoding,
    // allowing HTML entity injection (&#60; → < etc.) to bypass XSS protection
    if ($censored_words == 1) {
        global $config;
        $censored_words = @explode(",", $config['censored_words']);
        foreach ($censored_words as $censored_word) {
            $censored_word = trim($censored_word);
            $string        = str_replace($censored_word, '****', $string);
        }
    }
    return $string;
}
function Wo_BbcodeSecure($string) {
    global $sqlConnect;
    $string = trim($string);
    $string = mysqli_real_escape_string($sqlConnect, $string);
    $string = htmlspecialchars($string, ENT_QUOTES);
    $string = str_replace('\r\n', "[nl]", $string);
    $string = str_replace('\n\r', "[nl]", $string);
    $string = str_replace('\r', "[nl]", $string);
    $string = str_replace('\n', "[nl]", $string);
    // REMOVED: str_replace('&amp;#', '&#') was bypassing htmlspecialchars encoding
    // allowing entity injection (&#60; → < etc.)
    $string = strip_tags($string);
    $string = stripslashes($string);
    return $string;
}
function Wo_Decode($string) {
    return htmlspecialchars_decode($string);
}
function Wo_GenerateKey($minlength = 20, $maxlength = 20, $uselower = true, $useupper = true, $usenumbers = true, $usespecial = false) {
    $charset = '';
    if ($uselower) {
        $charset .= "abcdefghijklmnopqrstuvwxyz";
    }
    if ($useupper) {
        $charset .= "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
    }
    if ($usenumbers) {
        $charset .= "123456789";
    }
    if ($usespecial) {
        $charset .= "~@#$%^*()_+-={}|][";
    }
    if ($minlength > $maxlength) {
        $length = mt_rand($maxlength, $minlength);
    } else {
        $length = mt_rand($minlength, $maxlength);
    }
    $key = '';
    for ($i = 0; $i < $length; $i++) {
        $key .= $charset[(mt_rand(0, strlen($charset) - 1))];
    }
    return $key;
}

/**
 * Avatar helpers (Bitchat).
 * bc_auto_orient_image(): rewrite a JPEG upload upright (camera EXIF orientation), metadata stripped.
 * bc_make_ideal_avatar(): upright, centre-cropped square, 400x400, metadata stripped.
 *   $keep_path = false -> writes <name>.jpg (JPEG q85, white background) and removes the original
 *   $keep_path = true  -> overwrites the same file in its own format (the path in the DB stays valid)
 */
function bc_auto_orient_image($path) {
    if (!class_exists('Imagick') || !is_file($path)) {
        return false;
    }
    $info = @getimagesize($path);
    if (!$info || $info[0] * $info[1] > 40000000 || $info[2] !== IMAGETYPE_JPEG) {
        return false; // only JPEG photos carry camera orientation
    }
    try {
        $im = new Imagick($path);
        if ($im->getImageOrientation() > 1 && method_exists($im, 'autoOrient')) {
            $im->autoOrient();
        }
        $im->stripImage();
        $im->setImageCompressionQuality(92);
        $im->writeImage($path);
        $im->clear();
        return true;
    } catch (Exception $e) {
        return false;
    }
}
function bc_make_ideal_avatar($path, $size = 400, $keep_path = false) {
    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) {
        return false; // unreadable or decompression bomb
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $fmt = ($keep_path && in_array($ext, array('png', 'gif', 'webp'), true)) ? $ext : 'jpeg';
    $out = $keep_path ? $path : preg_replace('/\.[a-z0-9]+$/i', '', $path) . '.jpg';
    try {
        if (class_exists('Imagick')) {
            $im = new Imagick($path);
            if ($im->getNumberImages() > 1) {
                $im = $im->coalesceImages();
                $im->setIteratorIndex(0);
                $im = new Imagick($im->getImageBlob()); // first frame of an animation
            }
            if (method_exists($im, 'autoOrient')) {
                $im->autoOrient();
            }
            if ($fmt === 'jpeg') {
                $im->setImageBackgroundColor('white'); // transparent PNGs get a white background
                $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            }
            $im->cropThumbnailImage($size, $size); // centre crop + resize
            $im->stripImage();
            $im->setImageFormat($fmt);
            if ($fmt === 'jpeg') {
                $im->setImageCompressionQuality(85);
                $im->setInterlaceScheme(Imagick::INTERLACE_PLANE); // progressive
            }
            $im->writeImage($out);
            $im->clear();
        } else {
            $src = @imagecreatefromstring(file_get_contents($path));
            if (!$src) {
                return false;
            }
            if (function_exists('exif_read_data') && $info[2] === IMAGETYPE_JPEG) {
                $exif = @exif_read_data($path);
                $o = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
                if ($o === 3) { $src = imagerotate($src, 180, 0); }
                elseif ($o === 6) { $src = imagerotate($src, -90, 0); }
                elseif ($o === 8) { $src = imagerotate($src, 90, 0); }
            }
            $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
            $dst = imagecreatetruecolor($size, $size);
            if ($fmt === 'jpeg') {
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            } else {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }
            imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $size, $size, $side, $side);
            if ($fmt === 'png') { imagepng($dst, $out, 8); }
            elseif ($fmt === 'gif') { imagegif($dst, $out); }
            elseif ($fmt === 'webp' && function_exists('imagewebp')) { imagewebp($dst, $out, 85); }
            else { imageinterlace($dst, true); imagejpeg($dst, $out, 85); }
            imagedestroy($src); imagedestroy($dst);
        }
    } catch (Exception $e) {
        return false;
    }
    clearstatcache(true, $out);
    if (!is_file($out) || filesize($out) < 300) {
        return false;
    }
    if ($out !== $path) {
        @unlink($path);
    }
    return $out;
}
$can = 0;
function Wo_CropAvatarImage($file = '', $data = array()) {
    global $wo;
    if (empty($file)) {
        return false;
    }
    if (!isset($data['x']) || !isset($data['y']) || !isset($data['w']) || !isset($data['h'])) {
        return false;
    }
    if (!file_exists($file)) {
        $get_media = file_put_contents($file, file_get_contents(Wo_GetMedia($file)));
    }
    if (!file_exists($file)) {
        return false;
    }
    $imgsize = @getimagesize($file);
    if (empty($imgsize)) {
        return false;
    }
    $width    = $data['w'];
    $height   = $data['h'];
    $source_x = $data['x'];
    $source_y = $data['y'];
    $mime     = $imgsize['mime'];
    $image    = "imagejpeg";
    switch ($mime) {
        case 'image/gif':
            $image_create = "imagecreatefromgif";
            break;
        case 'image/png':
            $image_create = "imagecreatefrompng";
            break;
        case 'image/jpeg':
            $image_create = "imagecreatefromjpeg";
            break;
        default:
            return false;
            break;
    }
    $dest = imagecreatetruecolor($width, $height);
    $src  = $image_create($file);
    $file = str_replace('_full', '', $file);
    imagecopy($dest, $src, 30, 30, $source_x, $source_y, $width, $height);
    $to_crop_array = array(
        'x' => $source_x,
        'y' => $source_y,
        'width' => $width,
        'height' => $height
    );
    $dest          = imagecrop($src, $to_crop_array);
    imagejpeg($dest, $file, 100);
    Wo_Resize_Crop_Image($wo['profile_picture_width_crop'], $wo['profile_picture_height_crop'], $file, $file, $wo['profile_picture_image_quality']); // avatar quality (was images_quality = 20)
    $s3 = Wo_UploadToS3($file);
    return true;
}
function Wo_Resize_Crop_Image($max_width, $max_height, $source_file, $dst_dir, $quality = 80) {
    $imgsize = @getimagesize($source_file);
    if (!$imgsize) return false;
    $width   = $imgsize[0];
    $height  = $imgsize[1];
    // SECURITY: Reject decompression bombs (small file, huge dimensions = memory exhaustion)
    if ($width > 10000 || $height > 10000 || ($width * $height) > 40000000) {
        return false;
    }
    $mime    = $imgsize['mime'];
    $image   = "imagejpeg";
    switch ($mime) {
        case 'image/gif':
            $image_create = "imagecreatefromgif";
            break;
        case 'image/png':
            $image_create = "imagecreatefrompng";
            break;
        case 'image/jpeg':
            $image_create = "imagecreatefromjpeg";
            break;
        case 'image/webp':
            $image_create = "imagecreatefromwebp";
            break;
        default:
            return false;
            break;
    }
    $dst_img = @imagecreatetruecolor($max_width, $max_height);
    $src_img = @$image_create($source_file);
    if (function_exists('exif_read_data')) {
        $exif          = @exif_read_data($source_file);
        $another_image = false;
        if (!empty($exif['Orientation'])) {
            switch ($exif['Orientation']) {
                case 3:
                    $src_img = @imagerotate($src_img, 180, 0);
                    @imagejpeg($src_img, $dst_dir, $quality);
                    $another_image = true;
                    break;
                case 6:
                    $src_img = @imagerotate($src_img, -90, 0);
                    @imagejpeg($src_img, $dst_dir, $quality);
                    $another_image = true;
                    break;
                case 8:
                    $src_img = @imagerotate($src_img, 90, 0);
                    @imagejpeg($src_img, $dst_dir, $quality);
                    $another_image = true;
                    break;
            }
        }
        if ($another_image == true) {
            $imgsize = @getimagesize($dst_dir);
            if ($width > 0 && $height > 0) {
                $width  = $imgsize[0];
                $height = $imgsize[1];
            }
        }
    }
    @$width_new = $height * $max_width / $max_height;
    @$height_new = $width * $max_height / $max_width;
    if ($width_new > $width) {
        $h_point = (($height - $height_new) / 2);
        @imagecopyresampled($dst_img, $src_img, 0, 0, 0, $h_point, $max_width, $max_height, $width, $height_new);
    } else {
        $w_point = (($width - $width_new) / 2);
        @imagecopyresampled($dst_img, $src_img, 0, 0, $w_point, 0, $max_width, $max_height, $width_new, $height);
    }
    @imagejpeg($dst_img, $dst_dir, $quality);
    if ($dst_img)
        @imagedestroy($dst_img);
    if ($src_img)
        @imagedestroy($src_img);
    return true;
}
function str_replace_first($search, $replace, $subject) {
    $pos = strpos($subject, $search);
    if ($pos !== false) {
        return substr_replace($subject, $replace, $pos, strlen($search));
    }
    return $subject;
}
function substitute($stringOrFunction, $number) {
    //$string = $stringOrFunction;
    return $number . ' ' . $stringOrFunction;
}
function Wo_Time_Elapsed_String_word($ptime)
{
    global $wo;
    $etime = time() - $ptime;
    if ($etime < 1) {
        return '0 seconds';
    }
    $a        = array(
        365 * 24 * 60 * 60 => $wo['lang']['year'],
        30 * 24 * 60 * 60 => $wo['lang']['month'],
        24 * 60 * 60 => $wo['lang']['day'],
        60 * 60 => $wo['lang']['hour'],
        60 => $wo['lang']['minute'],
        1 => $wo['lang']['second']
    );
    $a_plural = array(
        $wo['lang']['year'] => $wo['lang']['years'],
        $wo['lang']['month'] => $wo['lang']['months'],
        $wo['lang']['day'] => $wo['lang']['days'],
        $wo['lang']['hour'] => $wo['lang']['hours'],
        $wo['lang']['minute'] => $wo['lang']['minutes'],
        $wo['lang']['second'] => $wo['lang']['seconds']
    );
    foreach ($a as $secs => $str) {
        $d = $etime / $secs;
        if ($d >= 1) {
            $r = round($d);
            if ($wo['language_type'] == 'rtl') {
                $time_ago = $wo['lang']['time_ago'] . ' ' . $r . ' ' . ($r > 1 ? $a_plural[$str] : $str);
            } else {
                $time_ago = $r . ' ' . ($r > 1 ? $a_plural[$str] : $str) . ' ' . $wo['lang']['time_ago'];
            }
            return $time_ago;
        }
    }
}
function Wo_Time_Elapsed_String($ptime) {
    global $wo;
    $etime = (time()) - $ptime;
    if ($etime < 1) {
        //return '0 seconds';
        return 'Now';
    }
    $seconds = abs($etime);
    $minutes = $seconds / 60;
    $hours   = $minutes / 60;
    $days    = $hours / 24;
    $weeks   = $days / 7;
    $years   = $days / 365;
    if ($seconds < 45) {
        return substitute($wo['lang']['now'], '');
    } elseif ($seconds < 90) {
        return substitute($wo['lang']['_time_m'], 1);
    } elseif ($minutes < 45) {
        return substitute($wo['lang']['_time_m'], round($minutes));
    } elseif ($minutes < 90) {
        return substitute($wo['lang']['_time_h'], 1);
    } elseif ($hours < 24) {
        return substitute($wo['lang']['_time_hrs'], round($hours));
    } elseif ($hours < 42) {
        return substitute($wo['lang']['_time_d'], 1);
    } elseif ($days < 7) {
        return substitute($wo['lang']['_time_d'], round($days));
    } elseif ($weeks < 2) {
        return substitute($wo['lang']['_time_w'], 1);
    } elseif ($weeks < 52) {
        return substitute($wo['lang']['_time_w'], round($weeks));
    } elseif ($years < 1.5) {
        return substitute($wo['lang']['_time_y'], 1);
    } else {
        return substitute($wo['lang']['_time_yrs'], round($years));
    }
    // $a        = array(
    //     365 * 24 * 60 * 60 => $wo['lang']['year'],
    //     30 * 24 * 60 * 60 => $wo['lang']['month'],
    //     24 * 60 * 60 => $wo['lang']['day'],
    //     60 * 60 => $wo['lang']['hour'],
    //     60 => $wo['lang']['minute'],
    //     1 => $wo['lang']['second']
    // );
    // $a_plural = array(
    //     $wo['lang']['year'] => $wo['lang']['years'],
    //     $wo['lang']['month'] => $wo['lang']['months'],
    //     $wo['lang']['day'] => $wo['lang']['days'],
    //     $wo['lang']['hour'] => $wo['lang']['hours'],
    //     $wo['lang']['minute'] => $wo['lang']['minutes'],
    //     $wo['lang']['second'] => $wo['lang']['seconds']
    // );
    // foreach ($a as $secs => $str) {
    //     $d = $etime / $secs;
    //     if ($d >= 1) {
    //         $r = round($d);
    //         if ($wo['language_type'] == 'rtl') {
    //             //$time_ago = $wo['lang']['time_ago'] . ' ' . $r . ' ' . ($r > 1 ? $a_plural[$str] : $str);
    //             if ($secs > 1) {
    //                 $time_ago = $r . ' ' . ($r > 1 ? $a_plural[$str] : $str);
    //             }
    //             else{
    //                 $time_ago = $wo['lang']['now'];
    //             }
    //         } else {
    //             //$time_ago = $r . ' ' . ($r > 1 ? $a_plural[$str] : $str) . ' ' . $wo['lang']['time_ago'];
    //             if ($secs > 1) {
    //                 $time_ago = $r . ' ' . ($r > 1 ? $a_plural[$str] : $str);
    //             }
    //             else{
    //                 $time_ago = $wo['lang']['now'];
    //             }
    //         }
    //         return $time_ago;
    //     }
    // }
}
function Wo_FolderSize($dir) {
    $count_size = 0;
    $count      = 0;
    $dir_array  = scandir($dir);
    foreach ($dir_array as $key => $filename) {
        if ($filename != ".." && $filename != "." && $filename != ".htaccess") {
            if (is_dir($dir . "/" . $filename)) {
                $new_foldersize = Wo_FolderSize($dir . "/" . $filename);
                $count_size     = $count_size + $new_foldersize;
            } else if (is_file($dir . "/" . $filename)) {
                $count_size = $count_size + filesize($dir . "/" . $filename);
                $count++;
            }
        }
    }
    return $count_size;
}
function Wo_SizeFormat($bytes) {
    $kb = 1024;
    $mb = $kb * 1024;
    $gb = $mb * 1024;
    $tb = $gb * 1024;
    if (($bytes >= 0) && ($bytes < $kb)) {
        return $bytes . ' B';
    } elseif (($bytes >= $kb) && ($bytes < $mb)) {
        return ceil($bytes / $kb) . ' KB';
    } elseif (($bytes >= $mb) && ($bytes < $gb)) {
        return ceil($bytes / $mb) . ' MB';
    } elseif (($bytes >= $gb) && ($bytes < $tb)) {
        return ceil($bytes / $gb) . ' GB';
    } elseif ($bytes >= $tb) {
        return ceil($bytes / $tb) . ' TB';
    } else {
        return $bytes . ' B';
    }
}
function Wo_ClearCache() {
    $path = 'cache';
    if ($handle = opendir($path)) {
        while (false !== ($file = readdir($handle))) {
            if (strripos($file, '.tmp') !== false) {
                @unlink($path . '/' . $file);
            }
        }
    }
}
function Wo_GetThemes() {
    global $wo;
    $themes = glob('themes/*', GLOB_ONLYDIR);
    return $themes;
}
function Wo_ReturnBytes($val) {
    $val  = trim($val);
    $last = strtolower($val[strlen($val) - 1]);
    switch ($last) {
        case 'g':
            $val *= 1024;
        case 'm':
            $val *= 1024;
        case 'k':
            $val *= 1024;
    }
    return $val;
}
function getBaseUrl() {
    $currentPath = $_SERVER['PHP_SELF'];
    $pathInfo    = pathinfo($currentPath);
    $hostName    = $_SERVER['HTTP_HOST'];
    return $hostName . $pathInfo['dirname'];
}
function Wo_MaxFileUpload() {
    //select maximum upload size
    $max_upload   = Wo_ReturnBytes(ini_get('upload_max_filesize'));
    //select post limit
    $max_post     = Wo_ReturnBytes(ini_get('post_max_size'));
    //select memory limit
    $memory_limit = Wo_ReturnBytes(ini_get('memory_limit'));
    // return the smallest of them, this defines the real limit
    return min($max_upload, $max_post, $memory_limit);
}
function Wo_CompressImage($source_url, $destination_url, $quality = 50) {
    $imgsize = getimagesize($source_url);
    if (!$imgsize) return false;
    // SECURITY: Reject decompression bombs
    if ($imgsize[0] > 10000 || $imgsize[1] > 10000 || ($imgsize[0] * $imgsize[1]) > 40000000) {
        return false;
    }
    $finfof  = $imgsize['mime'];
    $image_c = 'imagejpeg';
    if ($finfof == 'image/jpeg') {
        $image = @imagecreatefromjpeg($source_url);
    } else if ($finfof == 'image/gif') {
        $image = @imagecreatefromgif($source_url);
    } else if ($finfof == 'image/png') {
        $image = @imagecreatefrompng($source_url);
    } else if ($finfof == 'image/webp') {
        $image = @imagecreatefromwebp($source_url);
    } else {
        $image = @imagecreatefromjpeg($source_url);
    }
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($source_url);
        if (!empty($exif['Orientation'])) {
            switch ($exif['Orientation']) {
                case 3:
                    $image = @imagerotate($image, 180, 0);
                    break;
                case 6:
                    $image = @imagerotate($image, -90, 0);
                    break;
                case 8:
                    $image = @imagerotate($image, 90, 0);
                    break;
            }
        }
    }
    @imagejpeg($image, $destination_url, $quality);
    return $destination_url;
}
function get_ip_address() {
    // Only trust X-Real-IP set by our Nginx reverse proxy (not client-spoofable headers)
    // This prevents attackers from bypassing IP-based rate limiting via header manipulation
    if (!empty($_SERVER['HTTP_X_REAL_IP']) && validate_ip($_SERVER['HTTP_X_REAL_IP'])) {
        return $_SERVER['HTTP_X_REAL_IP'];
    }
    return $_SERVER['REMOTE_ADDR'];
}
function validate_ip($ip) {
    if (strtolower($ip) === 'unknown')
        return false;
    $ip = ip2long($ip);
    if ($ip !== false && $ip !== -1) {
        $ip = sprintf('%u', $ip);
        if ($ip >= 0 && $ip <= 50331647)
            return false;
        if ($ip >= 167772160 && $ip <= 184549375)
            return false;
        if ($ip >= 2130706432 && $ip <= 2147483647)
            return false;
        if ($ip >= 2851995648 && $ip <= 2852061183)
            return false;
        if ($ip >= 2886729728 && $ip <= 2887778303)
            return false;
        if ($ip >= 3221225984 && $ip <= 3221226239)
            return false;
        if ($ip >= 3232235520 && $ip <= 3232301055)
            return false;
        if ($ip >= 4294967040)
            return false;
    }
    return true;
}
function Wo_Backup($sql_db_host, $sql_db_user, $sql_db_pass, $sql_db_name, $tables = false, $backup_name = false) {
    $mysqli = new mysqli($sql_db_host, $sql_db_user, $sql_db_pass, $sql_db_name);
    $mysqli->select_db($sql_db_name);
    $mysqli->query("SET NAMES 'utf8'");
    $queryTables = $mysqli->query('SHOW TABLES');
    while ($row = $queryTables->fetch_row()) {
        $target_tables[] = $row[0];
    }
    if ($tables !== false) {
        $target_tables = array_intersect($target_tables, $tables);
    }
    $content = "-- phpMyAdmin SQL Dump
-- http://www.phpmyadmin.net
--
-- Host Connection Info: " . $mysqli->host_info . "
-- Generation Time: " . date('F d, Y \a\t H:i A ( e )') . "
-- Server version: " . mysqli_get_server_info($mysqli) . "
-- PHP Version: " . PHP_VERSION . "
--\n
SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";
SET time_zone = \"+00:00\";\n
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;\n\n";
    foreach ($target_tables as $table) {
        $result        = $mysqli->query('SELECT * FROM ' . $table);
        $fields_amount = $result->field_count;
        $rows_num      = $mysqli->affected_rows;
        $res           = $mysqli->query('SHOW CREATE TABLE ' . $table);
        $TableMLine    = $res->fetch_row();
        $content       = (!isset($content) ? '' : $content) . "
-- ---------------------------------------------------------
--
-- Table structure for table : `{$table}`
--
-- ---------------------------------------------------------
\n" . $TableMLine[1] . ";\n";
        for ($i = 0, $st_counter = 0; $i < $fields_amount; $i++, $st_counter = 0) {
            while ($row = $result->fetch_row()) {
                if ($st_counter % 100 == 0 || $st_counter == 0) {
                    $content .= "\n--
-- Dumping data for table `{$table}`
--\n\nINSERT INTO " . $table . " VALUES";
                }
                $content .= "\n(";
                for ($j = 0; $j < $fields_amount; $j++) {
                    $row[$j] = str_replace("\n", "\\n", addslashes($row[$j]));
                    if (isset($row[$j])) {
                        $content .= '"' . $row[$j] . '"';
                    } else {
                        $content .= '""';
                    }
                    if ($j < ($fields_amount - 1)) {
                        $content .= ',';
                    }
                }
                $content .= ")";
                if ((($st_counter + 1) % 100 == 0 && $st_counter != 0) || $st_counter + 1 == $rows_num) {
                    $content .= ";\n";
                } else {
                    $content .= ",";
                }
                $st_counter = $st_counter + 1;
            }
        }
        $content .= "";
    }
    $content .= "
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;";
    if (!file_exists('script_backups/' . date('d-m-Y'))) {
        @mkdir('script_backups/' . date('d-m-Y'), 0777, true);
    }
    if (!file_exists('script_backups/' . date('d-m-Y') . '/' . time())) {
        mkdir('script_backups/' . date('d-m-Y') . '/' . time(), 0777, true);
    }
    if (!file_exists("script_backups/" . date('d-m-Y') . '/' . time() . "/index.html")) {
        $f = @fopen("script_backups/" . date('d-m-Y') . '/' . time() . "/index.html", "a+");
        @fwrite($f, "");
        @fclose($f);
    }
    if (!file_exists('script_backups/.htaccess')) {
        $f = @fopen("script_backups/.htaccess", "a+");
        @fwrite($f, "deny from all\nOptions -Indexes");
        @fclose($f);
    }
    if (!file_exists("script_backups/" . date('d-m-Y') . "/index.html")) {
        $f = @fopen("script_backups/" . date('d-m-Y') . "/index.html", "a+");
        @fwrite($f, "");
        @fclose($f);
    }
    if (!file_exists('script_backups/index.html')) {
        $f = @fopen("script_backups/index.html", "a+");
        @fwrite($f, "");
        @fclose($f);
    }
    $folder_name = "script_backups/" . date('d-m-Y') . '/' . time();
    $put         = @file_put_contents($folder_name . '/SQL-Backup-' . time() . '-' . date('d-m-Y') . '.sql', $content);
    if ($put) {
        $rootPath = realpath('./');
        $zip      = new ZipArchive();
        $open     = $zip->open($folder_name . '/Files-Backup-' . time() . '-' . date('d-m-Y') . '.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($open !== true) {
            return false;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootPath), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($files as $name => $file) {
            if (!preg_match('/\bscript_backups\b/', $file)) {
                if (!$file->isDir()) {
                    $filePath     = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($rootPath) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
        }
        $zip->close();
        $mysqli->query("UPDATE " . T_CONFIG . " SET `value` = '" . date('d-m-Y') . "' WHERE `name` = 'last_backup'");
        $mysqli->close();
        return true;
    } else {
        return false;
    }
}
function Wo_isSecure() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $_SERVER['SERVER_PORT'] == 443;
}
function copy_directory($src, $dst) {
    $dir = opendir($src);
    @mkdir($dst);
    while (false !== ($file = readdir($dir))) {
        if (($file != '.') && ($file != '..')) {
            if (is_dir($src . '/' . $file)) {
                copy_directory($src . '/' . $file, $dst . '/' . $file);
            } else {
                copy($src . '/' . $file, $dst . '/' . $file);
            }
        }
    }
    closedir($dir);
}
function delete_directory($dirname) {
    if (is_dir($dirname))
        $dir_handle = opendir($dirname);
    if (!$dir_handle)
        return false;
    while ($file = readdir($dir_handle)) {
        if ($file != "." && $file != "..") {
            if (!is_dir($dirname . "/" . $file))
                unlink($dirname . "/" . $file);
            else
                delete_directory($dirname . '/' . $file);
        }
    }
    closedir($dir_handle);
    rmdir($dirname);
    return true;
}
function Wo_CheckUserSessionID($user_id = 0, $session_id = '', $platform = 'web') {
    global $wo, $sqlConnect;
    if (empty($user_id) || !is_numeric($user_id) || $user_id < 0) {
        return false;
    }
    if (empty($session_id)) {
        return false;
    }
    $platform  = Wo_Secure($platform);
    $query     = mysqli_query($sqlConnect, "SELECT COUNT(`id`) as `session` FROM " . T_APP_SESSIONS . " WHERE `user_id` = '{$user_id}' AND `session_id` = '{$session_id}'");
    $query_sql = mysqli_fetch_assoc($query);
    if ($query_sql['session'] > 0) {
        return true;
    }
    return false;
}
function Wo_ValidateAccessToken($access_token = '') {
    global $wo, $sqlConnect;
    if (empty($access_token)) {
        return false;
    }
    $access_token = Wo_Secure($access_token);
    $query        = mysqli_query($sqlConnect, "SELECT user_id FROM " . T_APP_SESSIONS . " WHERE `session_id` = '{$access_token}' LIMIT 1");
    $query_sql    = mysqli_fetch_assoc($query);
    if ($query_sql['user_id'] > 0) {
        return $query_sql['user_id'];
    }
    return false;
}
function ip_in_range($ip, $range) {
    if (strpos($range, '/') == false) {
        $range .= '/32';
    }
    // $range is in IP/CIDR format eg 127.0.0.1/24
    list($range, $netmask) = explode('/', $range, 2);
    $range_decimal    = ip2long($range);
    $ip_decimal       = ip2long($ip);
    $wildcard_decimal = pow(2, (32 - $netmask)) - 1;
    $netmask_decimal  = ~$wildcard_decimal;
    return (($ip_decimal & $netmask_decimal) == ($range_decimal & $netmask_decimal));
}
function br2nl($st) {
    if (!empty($st)) {
        $breaks   = array(
            "\r\n",
            "\r",
            "\n"
        );
        $st       = str_replace($breaks, "", $st);
        $st_no_lb = preg_replace("/\r|\n/", "", $st);
        return preg_replace('/<br(\s+)?\/?>/i', "\r", $st_no_lb);
    }
    return $st;
}
function br2nlf($st) {
    $breaks   = array(
        "\r\n",
        "\r",
        "\n"
    );
    $st       = str_replace($breaks, "", $st);
    $st_no_lb = preg_replace("/\r|\n/", "", $st);
    $st       = preg_replace('/<br(\s+)?\/?>/i', "\r", $st_no_lb);
    return str_replace('[nl]', "\r", $st);
}
use Aws\S3\S3Client;
function makeFTPdir($ftp, $dir) {
}
use Google\Cloud\Storage\StorageClient;
function Wo_UploadToS3($filename, $config = array()) {
    global $wo;
    if ($wo['config']['amazone_s3'] == 0 && $wo['config']['ftp_upload'] == 0 && $wo['config']['spaces'] == 0 && $wo['config']['cloud_upload'] == 0 && $wo['config']['wasabi_storage'] == 0 && $wo['config']['backblaze_storage'] == 0) {
        return false;
    }
    if (empty($filename)) {
        return false;
    }
    if (!file_exists($filename)) {
        return false;
    }
    if ($wo['config']['ftp_upload'] == 1) {
        include_once('assets/libraries/ftp/vendor/autoload.php');
        $ftp = new \FtpClient\FtpClient();
        $ftp->connect($wo['config']['ftp_host'], false, $wo['config']['ftp_port']);
        $login = $ftp->login($wo['config']['ftp_username'], $wo['config']['ftp_password']);
        if ($login) {
            if (!empty($wo['config']['ftp_path'])) {
                if ($wo['config']['ftp_path'] != "./") {
                    $ftp->chdir($wo['config']['ftp_path']);
                }
            }
            $file_path      = substr($filename, 0, strrpos($filename, '/'));
            $file_path_info = explode('/', $file_path);
            $path           = '';
            if (!$ftp->isDir($file_path)) {
                foreach ($file_path_info as $key => $value) {
                    if (!empty($path)) {
                        $path .= '/' . $value . '/';
                    } else {
                        $path .= $value . '/';
                    }
                    if (!$ftp->isDir($path)) {
                        $mkdir = $ftp->mkdir($path);
                    }
                }
            }
            $ftp->chdir($file_path);
            $ftp->pasv(true);
            if ($ftp->putFromPath($filename)) {
                if (empty($config['delete'])) {
                    if (empty($config['amazon'])) {
                        @unlink($filename);
                    }
                }
                $ftp->close();
                return true;
            }
            $ftp->close();
        }
    } else if ($wo['config']['amazone_s3'] == 1) {
        if (empty($wo['config']['amazone_s3_key']) || empty($wo['config']['amazone_s3_s_key']) || empty($wo['config']['region']) || empty($wo['config']['bucket_name'])) {
            return false;
        }
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        $s3 = new S3Client(array(
            'version' => 'latest',
            'region' => $wo['config']['region'],
            'credentials' => array(
                'key' => $wo['config']['amazone_s3_key'],
                'secret' => $wo['config']['amazone_s3_s_key']
            )
        ));
        $s3->putObject(array(
            'Bucket' => $wo['config']['bucket_name'],
            'Key' => $filename,
            'Body' => fopen($filename, 'r+'),
            'ACL' => 'public-read',
            'CacheControl' => 'max-age=3153600'
        ));
        if (empty($config['delete'])) {
            if ($s3->doesObjectExist($wo['config']['bucket_name'], $filename)) {
                if (empty($config['amazon'])) {
                    @unlink($filename);
                }
                return true;
            }
        } else {
            return true;
        }
    } else if ($wo['config']['wasabi_storage'] == 1) {
        if (empty($wo['config']['wasabi_bucket_name']) || empty($wo['config']['wasabi_access_key']) || empty($wo['config']['wasabi_secret_key']) || empty($wo['config']['wasabi_bucket_region'])) {
            return false;
        }
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        $s3 = new S3Client(array(
                'version' => 'latest',
                'endpoint' => 'https://s3.'.$wo['config']['wasabi_bucket_region'].'.wasabisys.com',
                'region' => $wo['config']['wasabi_bucket_region'],
                'credentials' => array(
                    'key' => $wo['config']['wasabi_access_key'],
                    'secret' => $wo['config']['wasabi_secret_key']
                )
            ));
        $s3->putObject(array(
            'Bucket' => $wo['config']['wasabi_bucket_name'],
            'Key' => $filename,
            'Body' => fopen($filename, 'r+'),
            'ACL' => 'public-read',
            'CacheControl' => 'max-age=3153600'
        ));
        if (empty($config['delete'])) {
            if ($s3->doesObjectExist($wo['config']['wasabi_bucket_name'], $filename)) {
                if (empty($config['wasabi'])) {
                    @unlink($filename);
                }
                return true;
            }
        } else {
            return true;
        }
    } else if ($wo['config']['spaces'] == 1) {
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        $key        = $wo['config']['spaces_key'];
        $secret     = $wo['config']['spaces_secret'];
        $spaceName = $wo['config']['space_name'];
        $region     = $wo['config']['space_region'];
        $host = "digitaloceanspaces.com";
        if(!empty($spaceName)) {
            $endpoint = "https://".$spaceName.".".$region.".".$host;
        }
        else {
            $endpoint = "https://".$region.".".$host;
        }
        $s3 = new S3Client(array(
            'region' => $region,
            'version' => 'latest',
            'endpoint' => $endpoint,
            'credentials' => array(
                      'key'    => $key,
                      'secret' => $secret,
                  ),
            'bucket_endpoint' => true,
        ));
        $s3->putObject(array(
            'Bucket' => $wo['config']['space_name'],
            'Key' => $filename,
            'Body' => fopen($filename, 'r+'),
            'ACL' => 'public-read',
            'CacheControl' => 'max-age=3153600'
        ));
        if (empty($config['delete'])) {
            if ($s3->doesObjectExist($wo['config']['space_name'], $filename)) {
                if (empty($config['amazon'])) {
                    @unlink($filename);
                }
                return true;
            }
        } else {
            return true;
        }
    } elseif ($wo['config']['backblaze_storage'] == 1) {
        $info = BackblazeConnect(array('apiUrl' => 'https://api.backblazeb2.com',
                                       'uri' => '/b2api/v2/b2_authorize_account',
                                ));
        if (!empty($info)) {
            $result = json_decode($info,true);
            if (!empty($result['authorizationToken']) && !empty($result['apiUrl']) && !empty($result['accountId'])) {
                $info = BackblazeConnect(array('apiUrl' => $result['apiUrl'],
                                               'uri' => '/b2api/v2/b2_get_upload_url',
                                               'authorizationToken' => $result['authorizationToken'],
                                        ));
                if (!empty($info)) {
                    $info = json_decode($info,true);
                    if (!empty($info) && !empty($info['uploadUrl'])) {
                        $info = BackblazeConnect(array('apiUrl' => $info['uploadUrl'],
                                                       'uri' => '',
                                                       'file' => $filename,
                                                       'authorizationToken' => $info['authorizationToken'],
                                                        ));

                        if (!empty($info)) {
                            $info = json_decode($info,true);
                            if (!empty($info) && !empty($info['accountId'])) {
                                if (empty($config['delete'])) {
                                    @unlink($filename);
                                }
                                return true;
                            }
                        }
                    }
                }
            }
        }
        return false;

    } elseif ($wo['config']['cloud_upload'] == 1) {
        require_once 'assets/libraries/google-lib/vendor/autoload.php';
        try {
            $storage       = new StorageClient(array(
                'keyFilePath' => $wo['config']['cloud_file_path']
            ));
            // set which bucket to work in
            $bucket        = $storage->bucket($wo['config']['cloud_bucket_name']);
            $fileContent   = file_get_contents($filename);
            // upload/replace file
            $storageObject = $bucket->upload($fileContent, array(
                'name' => $filename
            ));
            if (!empty($storageObject)) {
                if (empty($config['delete'])) {
                    if (empty($config['amazon'])) {
                        @unlink($filename);
                    }
                }
                return true;
            }
        }
        catch (Exception $e) {
            // maybe invalid private key ?
            // print $e;
            // exit();
            return false;
        }
    }
    return false;
}
function Wo_DeleteFromToS3($filename, $config = array()) {
    global $wo;
    if ($wo['config']['amazone_s3'] == 0 && $wo['config']['ftp_upload'] == 0 && $wo['config']['spaces'] == 0 && $wo['config']['cloud_upload'] == 0 && $wo['config']['amazone_s3_2'] == 0 && $wo['config']['wasabi_storage'] == 0 && $wo['config']['backblaze_storage'] == 0) {
        return false;
    }
    if (empty($filename)) {
        return false;
    }
    if ($wo['config']['ftp_upload'] == 1) {
        include_once('assets/libraries/ftp/vendor/autoload.php');
        $ftp = new \FtpClient\FtpClient();
        $ftp->connect($wo['config']['ftp_host'], false, $wo['config']['ftp_port']);
        $login = $ftp->login($wo['config']['ftp_username'], $wo['config']['ftp_password']);
        if ($login) {
            if (!empty($wo['config']['ftp_path'])) {
                if ($wo['config']['ftp_path'] != "./") {
                    $ftp->chdir($wo['config']['ftp_path']);
                }
            }
            $file_path      = substr($filename, 0, strrpos($filename, '/'));
            $file_name      = substr($filename, strrpos($filename, '/') + 1);
            $file_path_info = explode('/', $file_path);
            $path           = '';
            if (!$ftp->isDir($file_path)) {
                return false;
            }
            $ftp->chdir($file_path);
            $ftp->pasv(true);
            if ($ftp->remove($file_name)) {
                return true;
            }
        }
    } else if ($wo['config']['amazone_s3'] == 1) {
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        if (empty($wo['config']['amazone_s3_key']) || empty($wo['config']['amazone_s3_s_key']) || empty($wo['config']['region']) || empty($wo['config']['bucket_name'])) {
            return false;
        }
        $s3 = new S3Client(array(
            'version' => 'latest',
            'region' => $wo['config']['region'],
            'credentials' => array(
                'key' => $wo['config']['amazone_s3_key'],
                'secret' => $wo['config']['amazone_s3_s_key']
            )
        ));
        $s3->deleteObject(array(
            'Bucket' => $wo['config']['bucket_name'],
            'Key' => $filename
        ));
        if (!$s3->doesObjectExist($wo['config']['bucket_name'], $filename)) {
            return true;
        }
    } else if ($wo['config']['wasabi_storage'] == 1) {
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        if (empty($wo['config']['wasabi_bucket_name']) || empty($wo['config']['wasabi_access_key']) || empty($wo['config']['wasabi_secret_key']) || empty($wo['config']['wasabi_bucket_region'])) {
            return false;
        }
        $s3 = new S3Client(array(
                'version' => 'latest',
                'endpoint' => 'https://s3.'.$wo['config']['wasabi_bucket_region'].'.wasabisys.com',
                'region' => $wo['config']['wasabi_bucket_region'],
                'credentials' => array(
                    'key' => $wo['config']['wasabi_access_key'],
                    'secret' => $wo['config']['wasabi_secret_key']
                )
            ));
        $s3->deleteObject(array(
            'Bucket' => $wo['config']['wasabi_bucket_name'],
            'Key' => $filename
        ));
        if (!$s3->doesObjectExist($wo['config']['wasabi_bucket_name'], $filename)) {
            return true;
        }
    } else if ($wo['config']['spaces'] == 1) {

        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        $key        = $wo['config']['spaces_key'];
        $secret     = $wo['config']['spaces_secret'];
        $spaceName = $wo['config']['space_name'];
        $region     = $wo['config']['space_region'];
        $host = "digitaloceanspaces.com";
        if(!empty($spaceName)) {
            $endpoint = "https://".$spaceName.".".$region.".".$host;
        }
        else {
            $endpoint = "https://".$region.".".$host;
        }
        $s3 = new S3Client(array(
            'region' => $region,
            'version' => 'latest',
            'endpoint' => $endpoint,
            'credentials' => array(
                      'key'    => $key,
                      'secret' => $secret,
                  ),
            'bucket_endpoint' => true,
        ));
        $s3->deleteObject(array(
            'Bucket' => $wo['config']['space_name'],
            'Key' => $filename
        ));
        if (!$s3->doesObjectExist($wo['config']['space_name'], $filename)) {
            return true;
        }
    } else if ($wo['config']['backblaze_storage'] == 1) {
        $info = BackblazeConnect(array('apiUrl' => 'https://api.backblazeb2.com',
                                       'uri' => '/b2api/v2/b2_authorize_account',
                                ));
        if (!empty($info)) {
            $result = json_decode($info,true);
            if (!empty($result['authorizationToken']) && !empty($result['apiUrl']) && !empty($result['accountId'])) {
                $info = BackblazeConnect(array('apiUrl' => $result['apiUrl'],
                                               'uri' => '/b2api/v2/b2_list_file_names',
                                               'authorizationToken' => $result['authorizationToken'],
                                        ));
                if (!empty($info)) {
                    $info = json_decode($info,true);
                    if (!empty($info) && !empty($info['files'])) {
                        foreach ($info['files'] as $key => $value) {
                            if ($value['fileName'] == $filename) {
                                $info = BackblazeConnect(array('apiUrl' => $result['apiUrl'],
                                                               'uri' => '/b2api/v2/b2_delete_file_version',
                                                               'authorizationToken' => $result['authorizationToken'],
                                                               'fileId' => $value['fileId'],
                                                               'fileName' => $value['fileName'],
                                                        ));
                                return true;
                            }
                        }
                    }
                }
            }
        }

    } else if ($wo['config']['cloud_upload'] == 1) {
        require_once 'assets/libraries/google-lib/vendor/autoload.php';
        try {
            $storage = new StorageClient(array(
                'keyFilePath' => $wo['config']['cloud_file_path']
            ));
            // set which bucket to work in
            $bucket  = $storage->bucket($wo['config']['cloud_bucket_name']);
            $object  = $bucket->object($filename);
            $delete  = $object->delete();
            if ($delete) {
                return true;
            }
        }
        catch (Exception $e) {
            // maybe invalid private key ?
            // print $e;
            // exit();
            return false;
        }
    }
    if ($wo['config']['amazone_s3_2'] == 1) {
        include_once('assets/libraries/s3-lib/vendor/autoload.php');
        if (empty($wo['config']['amazone_s3_key_2']) || empty($wo['config']['amazone_s3_s_key_2']) || empty($wo['config']['region_2']) || empty($wo['config']['bucket_name_2'])) {
            return false;
        }
        $s3 = new S3Client(array(
            'version' => 'latest',
            'region' => $wo['config']['region_2'],
            'credentials' => array(
                'key' => $wo['config']['amazone_s3_key_2'],
                'secret' => $wo['config']['amazone_s3_s_key_2']
            )
        ));
        $s3->deleteObject(array(
            'Bucket' => $wo['config']['bucket_name_2'],
            'Key' => $filename
        ));
        if (!$s3->doesObjectExist($wo['config']['bucket_name_2'], $filename)) {
            return true;
        }
    }
}
if (!function_exists('glob_recursive')) {
    function glob_recursive($pattern, $flags = 0) {
        $files = glob($pattern, $flags);
        foreach (glob(dirname($pattern) . '/*', GLOB_ONLYDIR | GLOB_NOSORT) as $dir) {
            $files = array_merge($files, glob_recursive($dir . '/' . basename($pattern), $flags));
        }
        return $files;
    }
}
function unzip_file($file, $destination) {
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) {
        return false;
    }
    // SECURITY: Validate each entry to prevent ZIP Slip (path traversal) attacks
    $destination = realpath($destination) ?: $destination;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryName = $zip->getNameIndex($i);
        $fullPath = realpath($destination . '/' . $entryName) ?: ($destination . '/' . $entryName);
        // Block any entry that escapes the destination directory
        if (strpos($entryName, '..') !== false || strpos($fullPath, $destination) !== 0) {
            $zip->close();
            return false;
        }
    }
    $zip->extractTo($destination);
    $zip->close();
    return true;
}
function Wo_CanBlog() {
    global $wo;
    if ($wo['config']['blogs'] == 1) {
        if ($wo['config']['can_use_blog']) {
            return true;
        }
        return false;
    }
    return false;
}
function shuffle_assoc($list) {
    if (!is_array($list))
        return $list;
    $keys = array_keys($list);
    shuffle($keys);
    $random = array();
    foreach ($keys as $key) {
        $random[$key] = $list[$key];
    }
    return $random;
}
function Wo_GetIcon($icon) {
    global $wo;
    return $wo['config']['theme_url'] . '/icons/png/' . $icon . '.png';
}
function Wo_IsFileAllowed($file_name, $fileType = '') {
    global $wo;
    $new_string        = pathinfo($file_name, PATHINFO_FILENAME) . '.' . strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    if ($wo['config']['audio_upload'] == 0) {
        $wo['config']['allowedExtenstion'] = str_replace(array(',mp3',',wav'), '', $wo['config']['allowedExtenstion']);
    }
    if ($wo['config']['video_upload'] == 0) {
        $wo['config']['allowedExtenstion'] = str_replace(array(',mp4',',flv',',mov',',avi',',webm',',mpeg'), '', $wo['config']['allowedExtenstion']);
    }
    $extension_allowed = explode(',', $wo['config']['allowedExtenstion']);
    $file_extension    = pathinfo($new_string, PATHINFO_EXTENSION);
    // SECURITY: Removed application/octet-stream — it bypasses MIME validation for binary executables
    $mime_types = explode(',', str_replace(' ', '', $wo['config']['mime_types'] . ',application/json'));
    if (Wo_IsAdmin()) {
        $mime_types = explode(',', str_replace(' ', '', $wo['config']['mime_types'] . ',application/json'));
    }
    if (!empty($fileType)) {
        if (!in_array($fileType, $mime_types)) {
            return false;
        }
    }
    if (!in_array($file_extension, $extension_allowed)) {
        return false;
    }
    return true;
}
function Wo_IsVideoNotAllowedMime($file_type) {
    global $wo;
    $mime_types = explode(',', $wo['config']['ffmpeg_mime_types']);
    if (!in_array($file_type, $mime_types)) {
        return true;
    }
    return false;
}
function Wo_IsFfmpegFileAllowed($file_name) {
    global $wo;
    $new_string        = pathinfo($file_name, PATHINFO_FILENAME) . '.' . strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    $extension_allowed = explode(',', $wo['config']['allowedffmpegExtenstion']);
    $file_extension    = pathinfo($new_string, PATHINFO_EXTENSION);
    if (in_array($file_extension, $extension_allowed)) {
        return true;
    }
    return false;
}
function Wo_ShortText($text = "", $len = 100) {
    if (empty($text) || !is_string($text) || !is_numeric($len) || $len < 1) {
        return "****";
    }
    if (strlen($text) > $len) {
        $text = mb_substr($text, 0, $len, "UTF-8") . "..";
    }
    return $text;
}
function Wo_DelexpiredEnvents() {
    global $wo, $sqlConnect;
    $t_events     = T_EVENTS;
    $t_events_inv = T_EVENTS_INV;
    $t_events_go  = T_EVENTS_GOING;
    $t_events_int = T_EVENTS_INT;
    $t_posts      = T_POSTS;
    $sql          = "SELECT `id` FROM `$t_events` WHERE `end_date` < CURDATE()";
    @mysqli_query($sqlConnect, "DELETE FROM `$t_posts` WHERE `event_id` IN ({$sql})");
    @mysqli_query($sqlConnect, "DELETE FROM `$t_posts` WHERE `page_event_id` IN ({$sql})");
    @mysqli_query($sqlConnect, "DELETE FROM `$t_events_inv` WHERE `event_id` IN ({$sql})");
    @mysqli_query($sqlConnect, "DELETE FROM `$t_events_go` WHERE `event_id` IN ({$sql})");
    @mysqli_query($sqlConnect, "DELETE FROM `$t_events_int` WHERE `event_id` IN ({$sql})");
    @mysqli_query($sqlConnect, "DELETE FROM `$t_events` WHERE `end_date` < CURDATE()");
}
function ToObject($array) {
    $object = new stdClass();
    foreach ($array as $key => $value) {
        if (is_array($value)) {
            $value = ToObject($value);
        }
        if (isset($value)) {
            $object->$key = $value;
        }
    }
    return $object;
}
function ToArray($obj) {
    if (is_object($obj))
        $obj = (array) $obj;
    if (is_array($obj)) {
        $new = array();
        foreach ($obj as $key => $val) {
            $new[$key] = ToArray($val);
        }
    } else {
        $new = $obj;
    }
    return $new;
}
function fetchDataFromURL($url = '') {
    if (empty($url)) {
        return false;
    }
    // SSRF protection: only allow http/https protocols
    $scheme = strtolower(parse_url($url, PHP_URL_SCHEME) ?? '');
    if (!in_array($scheme, ['http', 'https'])) {
        return false;
    }
    // SSRF protection: block requests to internal/private IP ranges
    $host = parse_url($url, PHP_URL_HOST);
    if (!empty($host)) {
        $ip = gethostbyname($host);
        if ($ip !== false && filter_var($ip, FILTER_VALIDATE_IP)) {
            // Block private, reserved, loopback, and link-local addresses
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows; U; Windows NT 5.0; en-US; rv:1.7.12) Gecko/20050915 Firefox/1.0.7");
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    return curl_exec($ch);
}

function resetCache($folder = '') {
    $pathScan = './cache';
    if (!empty($folder)) { 
        $pathScan = './cache/' . $folder;
    }
    foreach (glob_recursive($pathScan, '*.tmp') as $key => $value) {
        unlink($value);
    }
}
function glob_recursive($base, $pattern, $flags = 0) {
	$flags = $flags & ~GLOB_NOCHECK;
	
	if (substr($base, -1) !== DIRECTORY_SEPARATOR) {
		$base .= DIRECTORY_SEPARATOR;
	}

	$files = glob($base.$pattern, $flags);
	if (!is_array($files)) {
		$files = [];
	}

	$dirs = glob($base.'*', GLOB_ONLYDIR|GLOB_NOSORT|GLOB_MARK);
	if (!is_array($dirs)) {
		return $files;
	}
	
	foreach ($dirs as $dir) {
		$dirFiles = glob_recursive($dir, $pattern, $flags);
		$files = array_merge($files, $dirFiles);
	}

	return $files;
}

function getBrowser() {
    $u_agent  = $_SERVER['HTTP_USER_AGENT'];
    $bname    = 'Unknown';
    $platform = 'Unknown';
    $version  = "";
    // First get the platform?
    if (preg_match('/macintosh|mac os x/i', $u_agent)) {
        $platform = 'mac';
    } elseif (preg_match('/windows|win32/i', $u_agent)) {
        $platform = 'windows';
    } elseif (preg_match('/iphone|IPhone/i', $u_agent)) {
        $platform = 'IPhone Web';
    } elseif (preg_match('/android|Android/i', $u_agent)) {
        $platform = 'Android Web';
    } else if (preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\.browser|up\.link|webos|wos)/i", $u_agent)) {
        $platform = 'Mobile';
    } else if (preg_match('/linux/i', $u_agent)) {
        $platform = 'linux';
    }
    // Next get the name of the useragent yes seperately and for good reason
    if (preg_match('/MSIE/i', $u_agent) && !preg_match('/Opera/i', $u_agent)) {
        $bname = 'Internet Explorer';
        $ub    = "MSIE";
    } elseif (preg_match('/Firefox/i', $u_agent)) {
        $bname = 'Mozilla Firefox';
        $ub    = "Firefox";
    } elseif (preg_match('/Chrome/i', $u_agent)) {
        $bname = 'Google Chrome';
        $ub    = "Chrome";
    } elseif (preg_match('/Safari/i', $u_agent)) {
        $bname = 'Apple Safari';
        $ub    = "Safari";
    } elseif (preg_match('/Opera/i', $u_agent)) {
        $bname = 'Opera';
        $ub    = "Opera";
    } elseif (preg_match('/Netscape/i', $u_agent)) {
        $bname = 'Netscape';
        $ub    = "Netscape";
    }
    // finally get the correct version number
    $known   = array(
        'Version',
        $ub,
        'other'
    );
    $pattern = '#(?<browser>' . join('|', $known) . ')[/ ]+(?<version>[0-9.|a-zA-Z.]*)#';
    if (!preg_match_all($pattern, $u_agent, $matches)) {
        // we have no matching number just continue
    }
    // see how many we have
    $i = count($matches['browser']);
    if ($i != 1) {
        //we will have two since we are not using 'other' argument yet
        //see if version is before or after the name
        if (strripos($u_agent, "Version") < strripos($u_agent, $ub)) {
            $version = $matches['version'][0];
        } else {
            $version = $matches['version'][1];
        }
    } else {
        $version = $matches['version'][0];
    }
    // check if we have a number
    if ($version == null || $version == "") {
        $version = "?";
    }
    return array(
        'userAgent' => $u_agent,
        'name' => $bname,
        'version' => $version,
        'platform' => $platform,
        'pattern' => $pattern,
        'ip_address' => get_ip_address()
    );
}
function Wo_RunInBackground($data = array()) {
    if (!empty(ob_get_status())) {
        ob_end_clean();
        header("Content-Encoding: none");
        header("Connection: close");
        ignore_user_abort();
        ob_start();
        if (!empty($data)) {
            header('Content-Type: application/json');
            echo json_encode($data);
        }
        $size = ob_get_length();
        header("Content-Length: $size");
        ob_end_flush();
        flush();
        session_write_close();
        if (is_callable('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        if (is_callable('litespeed_finish_request')) {
            litespeed_finish_request();
        }
    }
}
function watermark_image($target) {
    global $wo;
    include_once('assets/libraries/SimpleImage-master/vendor/autoload.php');
    if ($wo['config']['watermark'] != 1) {
        return false;
    }
    try {
        $image = new \claviska\SimpleImage();
        $image->fromFile($target)->autoOrient()->overlay("./themes/{$wo['config']['theme']}/img/icon.png", 'top left', 1, 30, 30)->toFile($target, 'image/jpeg');
        return true;
    }
    catch (Exception $err) {
        return $err->getMessage();
    }
}

function cache($id, $folder, $type, $data = []) {
    global $wo, $sqlConnect, $cache, $db;
    if (empty($type) || empty($folder) || empty($id)) {
        return false;
    }
    if ($wo['config']['website_mode'] == 'linkedin') {
        return false;
    }
    $subfolder = '1000';
    if ($id <= 100) {
        $subfolder = '100';
    } else if ($id <= 500) {
        $subfolder = '500';
    } else if ($id <= 1000) {
        $subfolder = '1000';
    } else if ($id <= 2000) {
        $subfolder = '2000';
    } else if ($id <= 4000) {
        $subfolder = '4000';
    } else if ($id <= 6000) {
        $subfolder = '6000';
    } else if ($id <= 10000) {
        $subfolder = '10000';
    } else if ($id <= 15000) {
        $subfolder = '15000';
    } else if ($id <= 20000) {
        $subfolder = '20000';
    } else if ($id <= 40000) {
        $subfolder = '40000';
    } else if ($id <= 60000) {
        $subfolder = '60000';
    } else if ($id <= 80000) {
        $subfolder = '80000';
    } else if ($id <= 100000) {
        $subfolder = '100000';
    } else if ($id <= 150000) {
        $subfolder = '150000';
    } else if ($id <= 250000) {
        $subfolder = '250000';
    } else if ($id <= 450000) {
        $subfolder = '450000';
    } else {
        $subfolder = 'all';
    }
    $id = md5($id);
    if (!file_exists("cache/$folder/$subfolder")) {
        mkdir("cache/$folder/$subfolder", 0777, true);
    }
    $path = "$folder/$subfolder/$id.tmp";
    if ($type == 'delete' && is_writable("cache/$folder/$subfolder")) {
        return $cache->delete($path);
    } else if ($type == 'write') {
        return $cache->write($path, $data);
    } else if ($type == 'read') {
        return $cache->read($path);
    }
    return false;
}

function Wo_IsMobile() {
    $useragent = $_SERVER['HTTP_USER_AGENT'];
    if (preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows (ce|phone)|xda|xiino/i', $useragent) || preg_match('/1207|6310|6590|3gso|4thp|50[1-6]i|770s|802s|a wa|abac|ac(er|oo|s\-)|ai(ko|rn)|al(av|ca|co)|amoi|an(ex|ny|yw)|aptu|ar(ch|go)|as(te|us)|attw|au(di|\-m|r |s )|avan|be(ck|ll|nq)|bi(lb|rd)|bl(ac|az)|br(e|v)w|bumb|bw\-(n|u)|c55\/|capi|ccwa|cdm\-|cell|chtm|cldc|cmd\-|co(mp|nd)|craw|da(it|ll|ng)|dbte|dc\-s|devi|dica|dmob|do(c|p)o|ds(12|\-d)|el(49|ai)|em(l2|ul)|er(ic|k0)|esl8|ez([4-7]0|os|wa|ze)|fetc|fly(\-|_)|g1 u|g560|gene|gf\-5|g\-mo|go(\.w|od)|gr(ad|un)|haie|hcit|hd\-(m|p|t)|hei\-|hi(pt|ta)|hp( i|ip)|hs\-c|ht(c(\-| |_|a|g|p|s|t)|tp)|hu(aw|tc)|i\-(20|go|ma)|i230|iac( |\-|\/)|ibro|idea|ig01|ikom|im1k|inno|ipaq|iris|ja(t|v)a|jbro|jemu|jigs|kddi|keji|kgt( |\/)|klon|kpt |kwc\-|kyo(c|k)|le(no|xi)|lg( g|\/(k|l|u)|50|54|\-[a-w])|libw|lynx|m1\-w|m3ga|m50\/|ma(te|ui|xo)|mc(01|21|ca)|m\-cr|me(rc|ri)|mi(o8|oa|ts)|mmef|mo(01|02|bi|de|do|t(\-| |o|v)|zz)|mt(50|p1|v )|mwbp|mywa|n10[0-2]|n20[2-3]|n30(0|2)|n50(0|2|5)|n7(0(0|1)|10)|ne((c|m)\-|on|tf|wf|wg|wt)|nok(6|i)|nzph|o2im|op(ti|wv)|oran|owg1|p800|pan(a|d|t)|pdxg|pg(13|\-([1-8]|c))|phil|pire|pl(ay|uc)|pn\-2|po(ck|rt|se)|prox|psio|pt\-g|qa\-a|qc(07|12|21|32|60|\-[2-7]|i\-)|qtek|r380|r600|raks|rim9|ro(ve|zo)|s55\/|sa(ge|ma|mm|ms|ny|va)|sc(01|h\-|oo|p\-)|sdk\/|se(c(\-|0|1)|47|mc|nd|ri)|sgh\-|shar|sie(\-|m)|sk\-0|sl(45|id)|sm(al|ar|b3|it|t5)|so(ft|ny)|sp(01|h\-|v\-|v )|sy(01|mb)|t2(18|50)|t6(00|10|18)|ta(gt|lk)|tcl\-|tdg\-|tel(i|m)|tim\-|t\-mo|to(pl|sh)|ts(70|m\-|m3|m5)|tx\-9|up(\.b|g1|si)|utst|v400|v750|veri|vi(rg|te)|vk(40|5[0-3]|\-v)|vm40|voda|vulc|vx(52|53|60|61|70|80|81|83|85|98)|w3c(\-| )|webc|whit|wi(g |nc|nw)|wmlb|wonu|x700|yas\-|your|zeto|zte\-/i', substr($useragent, 0, 4))) {
        return true;
    }
    return false;
}
function cleanString($string) {
    return $string = preg_replace("/&#?[a-z0-9]+;/i", "", $string);
}
function checkHTTPS() {
    if(!empty($_SERVER['HTTPS'])) {
        if($_SERVER['HTTPS'] !== 'off') {
          return true;
        }
    } else {
      if($_SERVER['SERVER_PORT'] == 443) {
        return true;
      }
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
      if ($_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') {
         return true;
      }
    }
    return false;
}
function url_origin( $s, $use_forwarded_host = false )
{
    $ssl      = ( ! empty( $s['HTTPS'] ) && $s['HTTPS'] == 'on' );
    $sp       = strtolower( $s['SERVER_PROTOCOL'] );
    $protocol = substr( $sp, 0, strpos( $sp, '/' ) ) . ( ( $ssl ) ? 's' : '' );
    $port     = $s['SERVER_PORT'];
    $port     = ( ( ! $ssl && $port=='80' ) || ( $ssl && $port=='443' ) ) ? '' : ':'.$port;
    $host     = ( $use_forwarded_host && isset( $s['HTTP_X_FORWARDED_HOST'] ) ) ? $s['HTTP_X_FORWARDED_HOST'] : ( isset( $s['HTTP_HOST'] ) ? $s['HTTP_HOST'] : null );
    $host     = isset( $host ) ? $host : $s['SERVER_NAME'] . $port;
    return $host;
}
function full_url( $s, $use_forwarded_host = false )
{
    return url_origin( $s, $use_forwarded_host ) . $s['REQUEST_URI'];
}

function Wo_GetDynamicPlaceholder() {
    global $wo, $sqlConnect;

    $placeholders = array(
        "Share your insight\u{2026} earn BIT rewards.",
        "What's moving the markets today?",
        "Got an idea, signal, or update? Share it.",
        "Post something valuable \u{2014} your audience is watching.",
        "What's your next move?",
        "Share news, analysis, or your opinion\u{2026}",
        "Start a conversation. Insights earn visibility.",
        "What did you learn today?",
        "Drop your market thoughts or daily update.",
        "Your insight could trend today \xF0\x9F\x9A\x80",
    );

    $contextual = array(
        'had_media' => "Now share your analysis or insight\u{2026}",
        'had_text'  => "Add a chart, image, or link to your next post.",
        'new_user'  => "Welcome! Share your first insight and earn BIT.",
    );

    if (empty($wo['user']['user_id'])) {
        return $placeholders[array_rand($placeholders)];
    }

    $user_id = (int) $wo['user']['user_id'];
    $is_recent = (!empty($wo['user']['joined']) && $wo['user']['joined'] > (time() - 604800));

    $last_post = null;
    $query = mysqli_query($sqlConnect,
        "SELECT `postFile`, `postYoutube`, `postSticker`
         FROM " . T_POSTS . "
         WHERE `user_id` = {$user_id}
           AND `active` = '1'
           AND `postType` NOT IN ('profile_picture','profile_cover_picture')
         ORDER BY `id` DESC
         LIMIT 1"
    );
    if ($query && mysqli_num_rows($query) > 0) {
        $last_post = mysqli_fetch_assoc($query);
    }

    if ($last_post === null && $is_recent) {
        return $contextual['new_user'];
    }

    // 30% chance to show contextual prompt based on last post, 70% random rotation
    if ($last_post !== null && mt_rand(1, 10) <= 3) {
        $had_media = (!empty($last_post['postFile'])
                   || !empty($last_post['postYoutube'])
                   || !empty($last_post['postSticker']));
        return $had_media ? $contextual['had_media'] : $contextual['had_text'];
    }

    return $placeholders[array_rand($placeholders)];
}

/**
 * Live TRDC price in USD, shared by the ticker proxy and the TRDC post boost.
 * GeckoTerminal first, DexScreener as fallback; cached 60s (Redis, else cache/ file).
 * A last good price up to 30 minutes old is used if both sources fail.
 * Returns 0 when no trustworthy price is known; callers must then refuse to charge.
 */
function Bc_TrdcFetchJson($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => array('Accept: application/json'),
        CURLOPT_USERAGENT      => 'Bitchat/1.0',
    ));
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && !empty($body)) ? json_decode($body, true) : null;
}
function Bc_GetTrdcPriceInfo() {
    $key  = 'trdc_usd_price';
    $file = __DIR__ . '/../../cache/trdc_usd_price.json';
    $now  = time();
    $saved = null;
    if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
        $saved = BitchatCache::get($key);
        if (is_string($saved)) {
            $saved = json_decode($saved, true);
        }
    }
    if (empty($saved) && is_file($file)) {
        $saved = json_decode((string) @file_get_contents($file), true);
    }
    if (!empty($saved['price']) && $saved['price'] > 0 && ($now - intval($saved['time'])) < 60) {
        return $saved;
    }
    $fresh = null;
    $gecko = Bc_TrdcFetchJson('https://api.geckoterminal.com/api/v2/networks/bsc/tokens/0x39006641dB2d9C3618523a1778974c0D7e98e39d/pools?page=1');
    if (!empty($gecko['data'][0]['attributes'])) {
        $pool  = $gecko['data'][0]['attributes'];
        $price = floatval(isset($pool['base_token_price_usd']) ? $pool['base_token_price_usd'] : 0);
        if ($price > 0) {
            $fresh = array('price' => $price, 'change24h' => floatval(isset($pool['price_change_percentage']['h24']) ? $pool['price_change_percentage']['h24'] : 0), 'source' => 'geckoterminal', 'liquidity' => floatval(isset($pool['reserve_in_usd']) ? $pool['reserve_in_usd'] : 0));
        }
    }
    if ($fresh === null) {
        $dex  = Bc_TrdcFetchJson('https://api.dexscreener.com/latest/dex/pairs/bsc/0x7b57fa13cca5093f5d724823d58503dfd02ff07c');
        $pair = !empty($dex['pair']) ? $dex['pair'] : (!empty($dex['pairs'][0]) ? $dex['pairs'][0] : null);
        if (!empty($pair['priceUsd']) && floatval($pair['priceUsd']) > 0) {
            $fresh = array('price' => floatval($pair['priceUsd']), 'change24h' => floatval(isset($pair['priceChange']['h24']) ? $pair['priceChange']['h24'] : 0), 'source' => 'dexscreener', 'liquidity' => floatval(isset($pair['liquidity']['usd']) ? $pair['liquidity']['usd'] : 0));
        }
    }
    if ($fresh !== null) {
        $fresh['time'] = $now;
        if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
            BitchatCache::set($key, json_encode($fresh), 1800);
        }
        @file_put_contents($file, json_encode($fresh), LOCK_EX);
        return $fresh;
    }
    if (!empty($saved['price']) && $saved['price'] > 0 && ($now - intval($saved['time'])) < 1800) {
        $saved['stale'] = true;
        return $saved;
    }
    return array('price' => 0, 'change24h' => 0, 'source' => 'none', 'time' => $now);
}
function Bc_GetTrdcUsdPrice() {
    $info = Bc_GetTrdcPriceInfo();
    return floatval($info['price']);
}
/** Default boost tiers (USD). The admin edits these in TRDC Rewards; stored as JSON in trdc_boost_tiers. */
function Bc_TrdcBoostDefaultTiers() {
    return array(
        array('hours' => 1,   'usd' => 0.001, 'on' => 1),
        array('hours' => 6,   'usd' => 0.005, 'on' => 1),
        array('hours' => 12,  'usd' => 0.01,  'on' => 1),
        array('hours' => 24,  'usd' => 0.018, 'on' => 1),
        array('hours' => 48,  'usd' => 0.03,  'on' => 1),
        array('hours' => 72,  'usd' => 0.04,  'on' => 1),
        array('hours' => 168, 'usd' => 0.08,  'on' => 1),
        array('hours' => 336, 'usd' => 0.14,  'on' => 1),
        array('hours' => 504, 'usd' => 0.19,  'on' => 1),
        array('hours' => 720, 'usd' => 0.24,  'on' => 1),
    );
}
/** Human label for a boost length: 1h, 3 days, 2 weeks, 1 month, 6 months, 1 year. */
function Bc_TrdcBoostLabel($hours) {
    $h = intval($hours);
    if ($h >= 8760 && $h % 8760 === 0) { $n = $h / 8760; return $n . ($n == 1 ? ' year' : ' years'); }
    if ($h >= 720 && $h % 720 === 0)   { $n = $h / 720;  return $n . ($n == 1 ? ' month' : ' months'); }
    if ($h >= 168 && $h % 168 === 0)   { $n = $h / 168;  return $n . ($n == 1 ? ' week' : ' weeks'); }
    if ($h >= 48 && $h % 24 === 0)     { return ($h / 24) . ' days'; }
    return $h . 'h';
}
/** All tiers (including disabled ones when $all), cleaned and sorted by hours. */
function Bc_TrdcBoostTiers($all = false) {
    global $wo;
    $raw = isset($wo['config']['trdc_boost_tiers']) ? json_decode($wo['config']['trdc_boost_tiers'], true) : null;
    if (!is_array($raw) || empty($raw)) {
        $raw = Bc_TrdcBoostDefaultTiers();
    }
    $tiers = array();
    foreach ($raw as $t) {
        $h = intval(isset($t['hours']) ? $t['hours'] : 0);
        $u = floatval(isset($t['usd']) ? $t['usd'] : 0);
        $on = !isset($t['on']) || intval($t['on']) === 1;
        if ($h < 1 || $h > 8760 || $u <= 0 || isset($tiers[$h])) {
            continue;
        }
        if ($on || $all) {
            $tiers[$h] = array('hours' => $h, 'usd' => $u, 'on' => $on ? 1 : 0, 'label' => Bc_TrdcBoostLabel($h));
        }
    }
    ksort($tiers);
    return array_values($tiers);
}
/** Launch-offer badge text, or '' once trdc_boost_promo_ends (Y-m-d) has passed. */
function Bc_TrdcBoostPromoLabel() {
    global $wo;
    $label = trim(isset($wo['config']['trdc_boost_promo_label']) ? $wo['config']['trdc_boost_promo_label'] : '');
    $ends  = trim(isset($wo['config']['trdc_boost_promo_ends']) ? $wo['config']['trdc_boost_promo_ends'] : '');
    if ($label !== '' && $ends !== '' && strtotime($ends . ' 23:59:59') !== false && strtotime($ends . ' 23:59:59') < time()) {
        return '';
    }
    return $label;
}
/**
 * TRDC price of one tier (or of every enabled tier when $hours is null), at the live TRDC price.
 * trdc_cost is 0 when no live price is known: callers must refuse to charge.
 */
function Bc_TrdcBoostQuote($hours = null) {
    global $wo;
    $floor = floatval(isset($wo['config']['trdc_boost_cost']) ? $wo['config']['trdc_boost_cost'] : 0);
    $price = Bc_GetTrdcUsdPrice();
    $out = array();
    foreach (Bc_TrdcBoostTiers() as $t) {
        if ($hours !== null && intval($hours) !== $t['hours']) {
            continue;
        }
        $t['trdc_cost'] = ($price > 0) ? max($floor, ceil(($t['usd'] / $price) * 100) / 100) : 0;
        $t['usd_cost']  = $t['usd'];
        $t['price']     = $price;
        $out[] = $t;
    }
    if ($hours !== null) {
        return !empty($out) ? $out[0] : null;
    }
    return array('price' => $price, 'tiers' => $out);
}

/* ---------------- TRDC Boost Race ----------------
 * Boost power = USD paid for the boost / hours booked ($ per hour). The highest power
 * wins the feed's top Promoted spot; the second spot is a draw weighted by power. */
function Bc_TrdcBoostPower($row) {
    $usd   = floatval(isset($row['trdc_boost_usd']) ? $row['trdc_boost_usd'] : 0);
    $start = intval(isset($row['trdc_boost_started']) ? $row['trdc_boost_started'] : 0);
    $end   = intval(isset($row['trdc_boost_expires']) ? $row['trdc_boost_expires'] : 0);
    $hours = ($start > 0 && $end > $start) ? ($end - $start) / 3600 : 1;
    return $usd / max(1, $hours);
}
function Bc_TrdcBoostRaceOn() {
    global $wo;
    return !isset($wo['config']['trdc_boost_race_enabled']) || $wo['config']['trdc_boost_race_enabled'] !== '0';
}
/** Active public boosts, strongest first: [{rank, post_id, user_id, username, power, usd, ends, left}] */
function Bc_TrdcBoostLeaderboard($limit = 10) {
    global $sqlConnect;
    $now = time();
    $limit = max(1, intval($limit));
    $q = mysqli_query($sqlConnect, "SELECT p.id, p.user_id, u.username, p.trdc_boost_usd, p.trdc_boost_started, p.trdc_boost_expires
        FROM " . T_POSTS . " p JOIN " . T_USERS . " u ON u.user_id = p.user_id
        WHERE p.trdc_boosted = 1 AND p.trdc_boost_expires > {$now} AND p.active = '1' AND p.postPrivacy = '0'
          AND u.active = '1' AND u.banned = '0'");
    $rows = array();
    while ($q && ($r = mysqli_fetch_assoc($q))) {
        $rows[] = array(
            'post_id'  => intval($r['id']),
            'user_id'  => intval($r['user_id']),
            'username' => $r['username'],
            'power'    => Bc_TrdcBoostPower($r),
            'usd'      => floatval($r['trdc_boost_usd']),
            'ends'     => intval($r['trdc_boost_expires']),
            'left'     => intval($r['trdc_boost_expires']) - $now,
        );
    }
    usort($rows, function ($a, $b) {
        if ($a['power'] == $b['power']) { return $a['ends'] - $b['ends']; }
        return ($a['power'] < $b['power']) ? 1 : -1;
    });
    $rows = array_slice($rows, 0, $limit);
    foreach ($rows as $i => &$r) { $r['rank'] = $i + 1; }
    unset($r);
    return $rows;
}
/** Rank a boost with $power would have among the active boosts (excluding $postId itself). */
function Bc_TrdcBoostRankFor($power, $postId = 0) {
    $rank = 1; $total = 1;
    foreach (Bc_TrdcBoostLeaderboard(1000) as $r) {
        if ($r['post_id'] == $postId) { continue; }
        $total++;
        if ($r['power'] >= $power) { $rank++; }
    }
    return array('rank' => $rank, 'of' => $total);
}

/**
 * Email the author when an admin boosts their post for free. Transactional, one at a time,
 * from the site address. Skips empty/invalid/suppressed (bounced or unsubscribed) addresses.
 * Returns 'sent', 'skipped (...)' or 'failed'.
 */
function Bc_SendAdminBoostEmail($ownerId, $postUrl, $lengthLabel) {
    global $wo, $sqlConnect;
    $u = Wo_UserData(intval($ownerId));
    if (empty($u) || empty($u['email']) || !filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
        return 'skipped (no valid email)';
    }
    $email = mysqli_real_escape_string($sqlConnect, $u['email']);
    $sup = @mysqli_query($sqlConnect, "SELECT 1 FROM Wo_Mail_Suppression WHERE email = '{$email}' LIMIT 1");
    if ($sup && mysqli_num_rows($sup) > 0) {
        return 'skipped (address unsubscribed or bounced)';
    }
    $site  = rtrim($wo['config']['site_url'], '/');
    $first = trim(isset($u['first_name']) ? $u['first_name'] : '');
    $name  = htmlspecialchars($first !== '' ? $first : $u['username'], ENT_QUOTES, 'UTF-8');
    $len   = htmlspecialchars($lengthLabel, ENT_QUOTES, 'UTF-8');
    $url   = htmlspecialchars($postUrl, ENT_QUOTES, 'UTF-8');
    $logo  = htmlspecialchars($wo['config']['theme_url'] . '/img/email-logo.png', ENT_QUOTES, 'UTF-8');
    $p = 'margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#2b2540;';
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"></head>'
        . '<body style="margin:0;padding:0;background:#f1ecfa;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">Your post was picked by the Bitchat team and boosted for free.</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1ecfa;padding:24px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="background:linear-gradient(135deg,#ff7a2f,#e8336e,#8b3fd9);background-color:#e8336e;padding:28px 24px;text-align:center;">'
        . '<img src="' . $logo . '" alt="Bitchat" height="44" style="display:inline-block;height:44px;border:0;background:#fff;border-radius:22px;padding:6px 14px;">'
        . '<div style="margin-top:14px;font-family:Arial,Helvetica,sans-serif;font-size:24px;font-weight:bold;color:#ffffff;">&#127881; Your post has been boosted!</div></td></tr>'
        . '<tr><td style="padding:28px 28px 8px;">'
        . '<p style="' . $p . '">Hi ' . $name . ',</p>'
        . '<p style="' . $p . '">Great news: the Bitchat team has <b>boosted your post for ' . $len . ', free of cost</b>. '
        . 'Out of all our members, you were chosen and your post was picked to be promoted, so many more people will see it in the Promoted spots of their feeds.</p>'
        . '<p style="' . $p . '"><b>Keep it up!</b> Keep sharing good content on any topic, especially about <b>TRDC</b> and <b>Bitchat</b>. '
        . 'Great posts like yours can win you free TRDC rewards.</p>'
        . '<p style="margin:24px 0;text-align:center;"><a href="' . $url . '" style="display:inline-block;background:#e8336e;color:#ffffff;text-decoration:none;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;padding:14px 28px;border-radius:999px;">View your boosted post</a></p>'
        . '<p style="' . $p . 'font-size:14px;color:#6b6585;">Thank you for making Bitchat better.<br>The Bitchat Team</p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px 24px;border-top:1px solid #eee8f7;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#8a85a0;text-align:center;">'
        . 'You received this because your post on <a href="' . $site . '" style="color:#8a85a0;">bitchat.social</a> was boosted by our team.'
        . '</td></tr></table></td></tr></table></body></html>';
    $text = "Hi " . html_entity_decode($name, ENT_QUOTES, 'UTF-8') . ",\n\n"
        . "Great news: the Bitchat team has boosted your post for {$lengthLabel}, free of cost. Out of all our members, you were chosen and your post was picked to be promoted, so many more people will see it in the Promoted spots of their feeds.\n\n"
        . "Keep it up! Keep sharing good content on any topic, especially about TRDC and Bitchat. Great posts like yours can win you free TRDC rewards.\n\n"
        . "View your boosted post: {$postUrl}\n\nThank you for making Bitchat better.\nThe Bitchat Team";
    $ok = Wo_SendMessage(array(
        'from_email'   => $wo['config']['siteEmail'],
        'from_name'    => 'Bitchat',
        'to_email'     => $u['email'],
        'to_name'      => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
        'subject'      => 'Your post has been boosted by the Bitchat team, free!',
        'charSet'      => 'utf-8',
        'message_body' => $html,
        'alt_body'     => $text,
        'is_html'      => true,
    ));
    return $ok ? 'sent' : 'failed';
}

/**
 * Email a creator the moment someone tips their post (BC 2026-12-26). Sent directly: the normal
 * notification queue only goes out when the *sender* browses again. Respects "email notifications off"
 * and the unsubscribed/bounced list. Returns 'sent', 'skipped (...)' or 'failed'.
 */
function Bc_SendTipEmail($recipientId, $tipper, $postId, $amount, $received) {
    global $wo, $sqlConnect;
    if (empty($wo['config']['emailNotification']) || $wo['config']['emailNotification'] != 1) {
        return 'skipped (site emails are off)';
    }
    $u = Wo_UserData(intval($recipientId));
    if (empty($u) || empty($u['email']) || !filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
        return 'skipped (no valid email)';
    }
    if (isset($u['emailNotification']) && $u['emailNotification'] != 1) {
        return 'skipped (member switched emails off)';
    }
    if (Wo_IsBlocked($u['user_id'])) {
        return 'skipped (blocked)';
    }
    $email = mysqli_real_escape_string($sqlConnect, $u['email']);
    $sup = @mysqli_query($sqlConnect, "SELECT 1 FROM Wo_Mail_Suppression WHERE email = '{$email}' LIMIT 1");
    if ($sup && mysqli_num_rows($sup) > 0) {
        return 'skipped (address unsubscribed or bounced)';
    }
    // Names are stored HTML-encoded: decode once, then encode for HTML. No line breaks in the subject.
    $plain = function ($v) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode((string) $v, ENT_QUOTES, 'UTF-8'))); };
    $h     = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
    $num   = function ($n) { return rtrim(rtrim(number_format((float) $n, 4, '.', ','), '0'), '.'); };
    $first = $plain(isset($u['first_name']) ? $u['first_name'] : '');
    $name  = $first !== '' ? $first : $plain($u['username']);
    $from  = $plain(!empty($tipper['name']) ? $tipper['name'] : $tipper['username']);
    $amt   = $num($amount);
    $got   = $num($received);
    $cut   = $num($amount - $received);
    $post  = Wo_SeoLink('index.php?link1=post&id=' . intval($postId));
    $wal   = Wo_SeoLink('index.php?link1=wallet');
    $set   = Wo_SeoLink('index.php?link1=setting&page=email-setting');
    $logo  = $wo['config']['theme_url'] . '/img/email-logo.png';
    $share = ($amount - $received) > 0.00005;
    $p = 'margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#2b2540;';
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"></head>'
        . '<body style="margin:0;padding:0;background:#f1ecfa;">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $h($got) . ' TRDC is already in your Bitchat wallet.</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1ecfa;padding:24px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="background:linear-gradient(135deg,#ff7a2f,#e8336e,#8b3fd9);background-color:#e8336e;padding:28px 24px;text-align:center;">'
        . '<img src="' . $h($logo) . '" alt="Bitchat" height="44" style="display:inline-block;height:44px;border:0;background:#fff;border-radius:22px;padding:6px 14px;">'
        . '<div style="margin-top:14px;font-family:Arial,Helvetica,sans-serif;font-size:24px;font-weight:bold;color:#ffffff;">You earned ' . $h($got) . ' TRDC</div></td></tr>'
        . '<tr><td style="padding:28px 28px 8px;">'
        . '<p style="' . $p . '">Hi ' . $h($name) . ',</p>'
        . '<p style="' . $p . '"><b>' . $h($from) . '</b> liked your post enough to tip it <b>' . $h($amt) . ' TRDC</b>. '
        . ($share ? 'You received <b>' . $h($got) . ' TRDC</b>; ' . $h($cut) . ' TRDC went to the Community Pot, which pays prizes to active members.' : 'All of it is yours.')
        . '</p><p style="' . $p . '">It is already in your Bitchat wallet.</p>'
        . '<p style="margin:24px 0;text-align:center;"><a href="' . $h($post) . '" style="display:inline-block;background:#e8336e;color:#ffffff;text-decoration:none;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;padding:14px 28px;border-radius:999px;">See your post</a></p>'
        . '<p style="' . $p . 'text-align:center;"><a href="' . $h($wal) . '" style="color:#c2185b;">Open my wallet</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px 24px;border-top:1px solid #eee8f7;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#6b6585;text-align:center;">'
        . 'You received this because someone tipped your post on Bitchat. <a href="' . $h($set) . '" style="color:#6b6585;">Email settings</a>'
        . '</td></tr></table></td></tr></table></body></html>';
    $text = "Hi {$name},\n\n{$from} tipped your post {$amt} TRDC. "
        . ($share ? "You received {$got} TRDC; {$cut} TRDC went to the Community Pot, which pays prizes to active members." : 'All of it is yours.')
        . "\nIt is already in your Bitchat wallet.\n\nSee your post: {$post}\nOpen my wallet: {$wal}\n\nEmail settings: {$set}";
    $ok = Wo_SendMessage(array(
        'from_email'   => $wo['config']['siteEmail'],
        'from_name'    => 'Bitchat',
        'to_email'     => $u['email'],
        'to_name'      => $name,
        'subject'      => 'You earned ' . $got . ' TRDC: ' . mb_substr($from, 0, 40, 'UTF-8') . ' tipped your post',
        'charSet'      => 'utf-8',
        'message_body' => $html,
        'alt_body'     => $text,
        'is_html'      => true,
    ));
    return $ok ? 'sent' : 'failed';
}

/**
 * Country of an IP address, for the unusual-login check. ip-api.com refuses HTTPS on its free
 * plan, which left the check silently off; GeoJS is used instead. Returns the keys the old code
 * stored (status, countryCode, timezone, city, regionName) or array('status' => 'fail').
 */
function Bc_LookupIpLocation($ip) {
    $fail = array('status' => 'fail');
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return $fail;
    }
    $ch = curl_init('https://get.geojs.io/v1/ip/geo/' . $ip . '.json');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 4, // never hold up a login for long
        CURLOPT_USERAGENT      => 'Bitchat/1.0',
    ));
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = ($code === 200) ? json_decode((string) $body, true) : null;
    if (empty($d['country_code']) || strlen($d['country_code']) !== 2) {
        return $fail;
    }
    return array(
        'status'      => 'success',
        'countryCode' => strtoupper($d['country_code']),
        'country'     => isset($d['country']) ? $d['country'] : '',
        'regionName'  => isset($d['region']) ? $d['region'] : '',
        'city'        => isset($d['city']) ? $d['city'] : '',
        'timezone'    => isset($d['timezone']) ? $d['timezone'] : '',
        'query'       => $ip,
    );
}

/**
 * SECURITY: a payment gateway may only process callbacks when the admin has
 * enabled it AND every secret it signs with is configured. An empty secret
 * makes HMAC/SHA1 signatures forgeable by anyone.
 */
function Wo_PaymentGatewayReady($gateway) {
    global $wo;
    $map = array(
        'cashfree' => array('enabled' => 'cashfree_payment', 'secrets' => array('cashfree_client_key', 'cashfree_secret_key')),
        'yoomoney' => array('enabled' => 'yoomoney_payment', 'secrets' => array('yoomoney_wallet_id', 'yoomoney_notifications_secret')),
        // fortumo_secret has no admin field yet, so Fortumo stays off until one is added on purpose
        'fortumo'  => array('enabled' => 'fortumo_payment', 'secrets' => array('fortumo_service_id', 'fortumo_secret')),
    );
    if (!isset($map[$gateway])) {
        return false;
    }
    $enabled = isset($wo['config'][$map[$gateway]['enabled']]) ? strtolower(trim((string) $wo['config'][$map[$gateway]['enabled']])) : '';
    if (!in_array($enabled, array('1', 'yes', 'on'), true)) {
        return false;
    }
    foreach ($map[$gateway]['secrets'] as $key) {
        if (!isset($wo['config'][$key]) || trim((string) $wo['config'][$key]) === '') {
            return false;
        }
    }
    return true;
}

/**
 * SECURITY: replay protection for payment callbacks. Atomically records the
 * gateway's transaction id; returns true only the first time an id is seen.
 */
// Switch Pro on for a user AFTER their payment has been taken or verified. Wo_UpdateUserData refuses
// Pro fields for non-admins (since the March 2026 audit) and does nothing when nobody is logged in (cron),
// so purchases took money without upgrading. Only the Pro columns can be set here.
function Bc_GrantPro($user_id, $pro_type) {
    global $wo, $db;
    $user_id  = intval($user_id);
    $pro_type = intval($pro_type);
    if ($user_id < 1 || !isset($wo['pro_packages'][$pro_type])) {
        return false;
    }
    $update = array('is_pro' => '1', 'pro_time' => time(), 'pro_type' => $pro_type); // (there is no pro_ column)
    if (!empty($wo['pro_packages'][$pro_type]['verified_badge']) && $wo['pro_packages'][$pro_type]['verified_badge'] == 1) {
        $update['verified'] = '1';
    }
    try {
        $ok = $db->where('user_id', $user_id)->update(T_USERS, $update);
    } catch (Exception $e) {
        $ok = false;
    }
    cache($user_id, 'users', 'delete');
    return (bool) $ok;
}
function Wo_ClaimPaymentTxn($gateway, $txn_id, $user_id = 0) {
    global $sqlConnect;
    $txn_id = trim((string) $txn_id);
    if ($txn_id === '' || strlen($txn_id) > 128) {
        return false;
    }
    $stmt = mysqli_prepare($sqlConnect, "INSERT IGNORE INTO `Wo_Payment_Txn_Claims` (`gateway`, `txn_id`, `user_id`, `created`) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        return false;
    }
    $uid = intval($user_id);
    $now = time();
    mysqli_stmt_bind_param($stmt, 'ssii', $gateway, $txn_id, $uid, $now);
    $ok = mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    return $ok;
}
