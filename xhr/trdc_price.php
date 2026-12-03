<?php
if ($f == 'trdc_price') {
    header('Content-Type: application/json');
    header('Cache-Control: public, max-age=30');
    if ($s == 'markets') {
        // Every price for the top ticker in one same-origin request. Phones no longer call
        // CoinGecko themselves: its free API rate-limits shared mobile-carrier IPs, which left
        // the ticker stuck on some phones. Cached for 60s, the last good copy is kept on failure.
        $key  = 'bc_ticker_markets';
        $file = __DIR__ . '/../cache/bc_ticker_markets.json';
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
        if (empty($saved['coins']) || ($now - intval($saved['time'])) >= 60) {
            $cg = Bc_TrdcFetchJson('https://api.coingecko.com/api/v3/simple/price?ids=bitcoin,ethereum,binancecoin,ripple,solana,tron&vs_currencies=usd&include_24hr_change=true');
            if (!empty($cg['bitcoin']['usd'])) {
                $coins = array();
                foreach (array('bitcoin', 'ethereum', 'binancecoin', 'ripple', 'solana', 'tron') as $id) {
                    if (!empty($cg[$id]['usd'])) {
                        $coins[$id] = array('usd' => floatval($cg[$id]['usd']), 'usd_24h_change' => floatval(isset($cg[$id]['usd_24h_change']) ? $cg[$id]['usd_24h_change'] : 0));
                    }
                }
                $saved = array('coins' => $coins, 'time' => $now);
                if (class_exists('BitchatCache') && BitchatCache::isEnabled()) {
                    BitchatCache::set($key, json_encode($saved), 3600);
                }
                @file_put_contents($file, json_encode($saved), LOCK_EX);
            }
        }
        $info = Bc_GetTrdcPriceInfo();
        echo json_encode(array(
            'coins' => !empty($saved['coins']) ? $saved['coins'] : new stdClass(),
            'trdc'  => array('price' => floatval($info['price']), 'change24h' => floatval($info['change24h'])),
            'time'  => !empty($saved['time']) ? intval($saved['time']) : 0,
        ));
        exit();
    }
    // Same cached live price the TRDC post boost charges with (functions_general.php)
    $info = Bc_GetTrdcPriceInfo();
    echo json_encode(array('price' => floatval($info['price']), 'change24h' => floatval($info['change24h'])));
    exit();
}
