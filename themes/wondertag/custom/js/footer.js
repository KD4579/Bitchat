/*
 * Bitchat — Safety net for content visibility, feed loading, and dark mode.
 *
 * 1. Removes stuck "opacity_start" class that hides the content area.
 * 2. Detects stuck skeleton loaders and directly loads the feed via AJAX
 *    (independent of the page's own loadposts function, works even if
 *    the user's browser has cached an older version of the page).
 * 3. Syncs .bc-dark-mode class on <html> for CSS custom properties
 *    (fallback for browsers without :has() support).
 */
(function() {
    // --- Part 0a: Tag native app for CSS hiding ---
    if (navigator.userAgent.indexOf('BitchatApp') !== -1) {
        document.documentElement.classList.add('bc-native-app');
    }

    // --- Part 0a2: Lightbox swipe navigation (native app only) ---
    if (document.documentElement.classList.contains('bc-native-app')) {
        var _lbStartX = 0, _lbStartY = 0;
        $(document).on('touchstart', '.wo_imagecombo_lbox', function(e) {
            var t = e.originalEvent.touches[0];
            _lbStartX = t.clientX;
            _lbStartY = t.clientY;
        });
        $(document).on('touchend', '.wo_imagecombo_lbox', function(e) {
            var t = e.originalEvent.changedTouches[0];
            var dx = t.clientX - _lbStartX;
            var dy = t.clientY - _lbStartY;
            if (Math.abs(dx) < 50 || Math.abs(dy) > Math.abs(dx)) return;
            var id = parseInt($(this).attr('data-post-id'));
            if (!id) return;
            if (dx < 0 && typeof Wo_NextPicture === 'function') {
                Wo_NextPicture(id);
            } else if (dx > 0 && typeof Wo_PreviousPicture === 'function') {
                Wo_PreviousPicture(id);
            }
        });
    }

    // --- Part 0b: Mobile search overlay close handler ---
    $(document).on('click', '.tag_toggle_search, .search-container.bc-search-open .search-dropdown-container a', function() {
        $('.search-container').removeClass('bc-search-open');
        $('.search-input').blur();
    });

    // --- Part 1: Prevent stuck invisible content area ---
    function ensureContentVisible() {
        var el = document.getElementById('ajax_loading');
        if (el && el.classList.contains('opacity_start')) {
            el.classList.remove('opacity_start');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ensureContentVisible);
    } else {
        ensureContentVisible();
    }

    setTimeout(ensureContentVisible, 1500);

    var target = document.getElementById('ajax_loading');
    if (target) {
        var opacityObserver = new MutationObserver(function(mutations) {
            mutations.forEach(function(m) {
                if (m.type === 'attributes' && m.attributeName === 'class') {
                    var el = m.target;
                    if (el.classList.contains('opacity_start')) {
                        setTimeout(function() {
                            if (el.classList.contains('opacity_start')) {
                                el.classList.remove('opacity_start');
                                if (typeof Wo_FinishBar === 'function') Wo_FinishBar();
                            }
                        }, 5000);
                    }
                }
            });
        });
        opacityObserver.observe(target, { attributes: true });
    }

    // --- Part 2: Detect stuck feed and load directly ---
    // Self-sufficient: makes its own AJAX call, does NOT depend on
    // the page's loadposts() function (which may be cached/old/broken).
    function rescueFeed() {
        var postsEl = document.getElementById('posts-laoded');
        if (!postsEl) return;

        // Check if real content exists (posts, empty state, etc.)
        var hasRealContent = postsEl.querySelector(
            '.post-container, .wo_post_sec, .post-card, .no_posts, .empty_state, [data-post-id], #posts'
        );

        if (hasRealContent) return; // Feed loaded fine, nothing to do

        // Feed is stuck — determine the AJAX URL
        var ajaxUrl = '';
        if (typeof Wo_Ajax_Requests_File === 'function') {
            ajaxUrl = Wo_Ajax_Requests_File();
        } else {
            // Fallback: construct URL from current page location
            var loc = window.location;
            ajaxUrl = loc.protocol + '//' + loc.host + '/requests.php';
        }

        // Direct AJAX call to load feed
        var xhr = new XMLHttpRequest();
        xhr.open('GET', ajaxUrl + '?f=load_posts&_=' + Date.now(), true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.timeout = 20000;
        xhr.onload = function() {
            if (xhr.status === 200 && xhr.responseText && xhr.responseText.trim().length > 50) {
                postsEl.innerHTML = xhr.responseText;
                // Execute any inline scripts in the response
                var scripts = postsEl.querySelectorAll('script');
                for (var i = 0; i < scripts.length; i++) {
                    try {
                        var s = document.createElement('script');
                        s.textContent = scripts[i].textContent;
                        scripts[i].parentNode.replaceChild(s, scripts[i]);
                    } catch(e) { console.warn('[Bitchat] Script injection error:', e.message); }
                }
            } else {
                postsEl.innerHTML = '<div style="text-align:center;padding:20px;">' +
                    '<p>Could not load feed.</p>' +
                    '<button onclick="location.reload()" style="padding:8px 20px;border-radius:20px;border:1px solid #ccc;background:#fff;cursor:pointer;">Refresh Page</button>' +
                    '</div>';
            }
        };
        xhr.onerror = function() {
            postsEl.innerHTML = '<div style="text-align:center;padding:20px;">' +
                '<p>Connection error. Please check your network.</p>' +
                '<button onclick="location.reload()" style="padding:8px 20px;border-radius:20px;border:1px solid #ccc;background:#fff;cursor:pointer;">Refresh Page</button>' +
                '</div>';
        };
        xhr.send();
    }

    // Check at 6s and 12s for stuck feed
    setTimeout(rescueFeed, 6000);
    setTimeout(rescueFeed, 12000);

    // --- Part 3: Dark mode class sync (fallback for browsers without :has()) ---
    function syncDarkMode() {
        var on = !!document.getElementById('night-mode-css');
        var h = document.documentElement.classList, b = document.body.classList;
        h.toggle('bc-dark-mode', on);
        h.toggle('night-mode', on);
        b.toggle('night_mode', on);
        b.toggle('night-mode', on);
    }

    syncDarkMode();

    var head = document.querySelector('head');
    if (head) {
        var darkObserver = new MutationObserver(syncDarkMode);
        darkObserver.observe(head, { childList: true });
    }
})();

/* ==========================================================================
   UI MASTER PLAN — JavaScript (Parts 2, 3, 8, 11)
   ========================================================================== */
(function() {

/* ---- Part 2: Market Strip Ticker ---- */
function updateTicker(el, label, price, change, isUp) {
    if (!el) return;
    var arrow = isUp ? '▲' : '▼';
    var cls = isUp ? 'bc-ticker-up' : 'bc-ticker-down';
    if (change === 0) { arrow = '–'; cls = 'bc-ticker-flat'; }
    var html =
        '<span class="bc-ticker-label">' + label + '</span>' +
        '<span class="bc-ticker-price">' + price + '</span>' +
        '<span class="bc-ticker-change ' + cls + '">' + arrow + ' ' + Math.abs(change).toFixed(2) + '%</span>';
    el.innerHTML = html;

    // Sync to cloned element if exists
    var cloneId = el.id + '-clone';
    var cloneEl = document.getElementById(cloneId);
    if (cloneEl) cloneEl.innerHTML = html;
    scheduleTickerSync();
}

/* Seamless, constant-speed marquee. The keyframe moves the wrapper by -50%,
   so the wrapper holds the items twice; the duration comes from the width of
   one set so every screen scrolls at the same pace (px per second). */
var _tickerSyncTimer = null;
function scheduleTickerSync() {
    clearTimeout(_tickerSyncTimer);
    _tickerSyncTimer = setTimeout(syncTicker, 250);
}
function syncTicker() {
    var strip = document.getElementById('bc-market-strip');
    var wrap = strip && strip.querySelector('.bc-ticker-wrapper');
    if (!wrap) return;
    var old = wrap.querySelectorAll('[data-bc-clone]');
    for (var i = 0; i < old.length; i++) old[i].parentNode.removeChild(old[i]);
    var items = Array.prototype.slice.call(wrap.children);
    var gapA = document.createElement('span');
    gapA.className = 'bc-ticker-sep';
    gapA.setAttribute('data-bc-clone', '1');
    gapA.textContent = '|';
    wrap.appendChild(gapA);
    items.forEach(function(n) {
        var c = n.cloneNode(true);
        if (c.id) c.id = c.id + '-clone';
        c.setAttribute('data-bc-clone', '1');
        c.setAttribute('aria-hidden', 'true');
        wrap.appendChild(c);
    });
    var gapB = gapA.cloneNode(true);
    gapB.setAttribute('aria-hidden', 'true');
    wrap.appendChild(gapB);
    var setWidth = wrap.scrollWidth / 2;
    if (!setWidth) return;
    var speed = window.innerWidth <= 768 ? 30 : 40; // px per second
    var secs = Math.max(12, Math.round(setWidth / speed));
    var cur = parseFloat(wrap.style.animationDuration) || 0;
    if (Math.abs(cur - secs) >= 2) wrap.style.animationDuration = secs + 's';
}
window.addEventListener('resize', scheduleTickerSync);
/* Tap pauses for a few seconds, then it scrolls again by itself (a tap used to pause it
   for good, which looked "stuck" on phones). */
var _tickerResume = null;
document.addEventListener('click', function(e) {
    var strip = e.target.closest && e.target.closest('#bc-market-strip');
    if (!strip) return;
    clearTimeout(_tickerResume);
    if (strip.classList.toggle('bc-ticker-paused')) {
        _tickerResume = setTimeout(function() { strip.classList.remove('bc-ticker-paused'); }, 5000);
    }
});

function fetchCrypto() {
    var strip = document.getElementById('bc-market-strip');
    if (!strip) return;
    var btcEl = document.getElementById('bc-tick-btc');
    var ethEl = document.getElementById('bc-tick-eth');
    var bnbEl = document.getElementById('bc-tick-bnb');
    var xrpEl = document.getElementById('bc-tick-xrp');
    var solEl = document.getElementById('bc-tick-sol');
    var trxEl = document.getElementById('bc-tick-trx');
    if (!btcEl || !ethEl) return;

    // One cached request to our own server (all coins + TRDC). CoinGecko directly only as
    // a fallback: it rate-limits shared mobile-carrier IPs, which left phones stuck.
    var own = new XMLHttpRequest();
    own.open('GET', Wo_Ajax_Requests_File() + '?f=trdc_price&s=markets&_=' + Date.now(), true);
    own.timeout = 10000;
    own.onload = function() {
        var ok = false;
        if (own.status === 200) {
            try {
                var r = JSON.parse(own.responseText);
                if (r.coins && r.coins.bitcoin) { renderCoins(r.coins); ok = true; }
                if (r.trdc && r.trdc.price > 0) { window._bcTrdcFromServer = r.trdc; }
            } catch (e) {}
        }
        if (!ok) direct();
    };
    own.onerror = own.ontimeout = direct;
    own.send();

    function direct() {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'https://api.coingecko.com/api/v3/simple/price?ids=bitcoin,ethereum,binancecoin,ripple,solana,tron&vs_currencies=usd&include_24hr_change=true', true);
    xhr.timeout = 10000;
    xhr.ontimeout = function() { console.warn('[Bitchat] Crypto ticker request timed out'); };
    xhr.onload = function() {
        if (xhr.status === 200) {
            try { renderCoins(JSON.parse(xhr.responseText)); }
            catch(e) { console.warn('[Bitchat] Crypto ticker parse error:', e.message); }
        }
    };
    xhr.send();
    }

    function renderCoins(d) {
                if (d.bitcoin) {
                    var btcP = '$' + Math.round(d.bitcoin.usd).toLocaleString('en-US');
                    var btcC = d.bitcoin.usd_24h_change || 0;
                    updateTicker(btcEl, 'BTC', btcP, btcC, btcC >= 0);
                }
                if (d.ethereum) {
                    var ethP = '$' + Math.round(d.ethereum.usd).toLocaleString('en-US');
                    var ethC = d.ethereum.usd_24h_change || 0;
                    updateTicker(ethEl, 'ETH', ethP, ethC, ethC >= 0);
                }
                if (d.binancecoin && bnbEl) {
                    var bnbP = '$' + Math.round(d.binancecoin.usd).toLocaleString('en-US');
                    var bnbC = d.binancecoin.usd_24h_change || 0;
                    updateTicker(bnbEl, 'BNB', bnbP, bnbC, bnbC >= 0);
                }
                if (d.ripple && xrpEl) {
                    var xrpP = '$' + d.ripple.usd.toFixed(2);
                    var xrpC = d.ripple.usd_24h_change || 0;
                    updateTicker(xrpEl, 'XRP', xrpP, xrpC, xrpC >= 0);
                }
                if (d.solana && solEl) {
                    var solP = '$' + Math.round(d.solana.usd).toLocaleString('en-US');
                    var solC = d.solana.usd_24h_change || 0;
                    updateTicker(solEl, 'SOL', solP, solC, solC >= 0);
                }
                if (d.tron && trxEl) {
                    var trxP = '$' + d.tron.usd.toFixed(3);
                    var trxC = d.tron.usd_24h_change || 0;
                    updateTicker(trxEl, 'TRX', trxP, trxC, trxC >= 0);
                }
    }
}

function fetchTRDC() {
    var trdcEl = document.getElementById('bc-tick-trdc');
    if (!trdcEl) return;

    // DexScreener has CORS enabled — use as primary
    var dexScreenerUrl = 'https://api.dexscreener.com/latest/dex/pairs/bsc/0x7b57fa13cca5093f5d724823d58503dfd02ff07c';
    // GeckoTerminal does NOT have CORS — use PHP proxy as fallback
    var geckoProxyUrl = Wo_Ajax_Requests_File() + '?f=trdc_price';

    function formatPrice(priceUSD) {
        if (priceUSD >= 1) return '$' + priceUSD.toFixed(2);
        if (priceUSD >= 0.01) return '$' + priceUSD.toFixed(4);
        if (priceUSD >= 0.0001) return '$' + priceUSD.toFixed(6);
        return '$' + priceUSD.toFixed(8);
    }

    function showTicker(priceUSD, change24h) {
        trdcEl.style.display = '';
        var prevSep = trdcEl.previousElementSibling;
        if (prevSep && prevSep.classList.contains('bc-ticker-sep')) prevSep.style.display = '';
        updateTicker(trdcEl, 'TRDC', formatPrice(priceUSD), change24h, change24h >= 0);
    }

    function fetchFromGeckoProxy() {
        var xhr2 = new XMLHttpRequest();
        xhr2.open('GET', geckoProxyUrl, true);
        xhr2.timeout = 10000;
        xhr2.onload = function() {
            if (xhr2.status === 200) {
                try {
                    var d = JSON.parse(xhr2.responseText);
                    if (d.price && d.price > 0) {
                        showTicker(d.price, d.change24h || 0);
                    }
                } catch(e) {}
            }
        };
        xhr2.onerror = function() {};
        xhr2.send();
    }

    // Primary: DexScreener (has CORS)
    var xhr = new XMLHttpRequest();
    xhr.open('GET', dexScreenerUrl, true);
    xhr.timeout = 10000;
    xhr.ontimeout = function() {
        fetchFromGeckoProxy();
    };
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var d = JSON.parse(xhr.responseText);
                var pair = d.pair || (d.pairs && d.pairs[0]);
                if (!pair) { fetchFromGeckoProxy(); return; }
                var priceUSD = parseFloat(pair.priceUsd);
                if (isNaN(priceUSD) || priceUSD <= 0) { fetchFromGeckoProxy(); return; }
                var change24h = (pair.priceChange && pair.priceChange.h24 != null) ? parseFloat(pair.priceChange.h24) : 0;
                showTicker(priceUSD, change24h);
            } catch(e) {
                fetchFromGeckoProxy();
            }
        } else {
            fetchFromGeckoProxy();
        }
    };
    xhr.onerror = function() {
        fetchFromGeckoProxy();
    };
    xhr.send();
}

function fetchIndices() {
    // Yahoo Finance blocks CORS from browsers — hide NIFTY/SENSEX elements
    var ids = ['bc-tick-nifty', 'bc-tick-sensex'];
    ids.forEach(function(id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.display = 'none';
            var prev = el.previousElementSibling;
            if (prev && prev.classList.contains('bc-ticker-sep')) prev.style.display = 'none';
            var cloneEl = document.getElementById(id + '-clone');
            if (cloneEl) {
                cloneEl.style.display = 'none';
                var prevClone = cloneEl.previousElementSibling;
                if (prevClone && prevClone.classList.contains('bc-ticker-sep')) prevClone.style.display = 'none';
            }
        }
    });
    scheduleTickerSync();
}

var marketStrip = document.getElementById('bc-market-strip');
if (marketStrip) {
    fetchCrypto();
    fetchTRDC();
    fetchIndices(); // runs once — just hides NIFTY/SENSEX (no CORS-friendly API)
    var _cryptoInterval = setInterval(fetchCrypto, 60000);
    var _trdcInterval = setInterval(fetchTRDC, 60000);
    window.addEventListener('beforeunload', function() {
        clearInterval(_cryptoInterval);
        clearInterval(_trdcInterval);
    });
}

/* ---- Part 3: Install App Popup ---- */
/* Shows for 5s, hides, repeats every 5min, max 5 times.
   If user clicks Install or X → never shows again until logout.
   Uses localStorage (clears on logout/tab close).
   Random bg + font color from 15 presets each appearance.
   Also captures beforeinstallprompt for native PWA install.
   SKIPPED entirely when running inside the Bitchat Android app. */
/* The Android app release, used by the install card and the in-app update popup.
   To launch a new version: upload it as upload/Bitchat-v<version>.apk, then change "version"
   here and the link in get-app.html. Everyone with an older app then gets the update popup.
   published:false hides the APK download and the update popup. */
window.BC_APK = {
    version: '1.0.10',
    size: '2.7 MB',
    news: 'Updates now finish by themselves: you see the download progress, and if you leave the app it alerts you to tap and install.',
    published: true
};
window.BC_APK.url = '/download-app.php?v=' + window.BC_APK.version;

/* On Android the real app is the only install: a home-screen web app would be a second Bitchat icon. */
if (/Android/i.test(navigator.userAgent) && navigator.userAgent.indexOf('BitchatApp') === -1) {
    window.addEventListener('beforeinstallprompt', function(e) { e.preventDefault(); });
}

/* Smooth scrolling in the Android app: the app reports "can the page scroll up?" to Android on every
   finger move and scroll step (60-120 times a second), and each report briefly blocks the page. Only the
   changes matter, so pass those on and skip the rest. Android ends up with exactly the same value. */
(function() {
    var bridge = window.BitchatScroll;
    if (!bridge || typeof bridge.setScrollableTouch !== 'function' || window.__bcScrollWrapped) return;
    var last = null;
    var wrapper = {
        setScrollableTouch: function(v) {
            v = !!v;
            if (v === last) return;
            last = v;
            bridge.setScrollableTouch(v);
        }
    };
    try { window.BitchatScroll = wrapper; } catch (e) { return; }
    window.__bcScrollWrapped = (window.BitchatScroll === wrapper);
})();

/* Guided APK download, for Chrome and for apps older than 1.0.8 (they can only save the file). After the tap
   a card says exactly what to do next, and a second tap within 30 minutes does not download it again.
   (Apps 1.0.8+ install updates themselves: see Part 4.) */
window.bcApkDownload = function(force) {
    var apk = window.BC_APK;
    if (!apk) return;
    var KEY = 'bc_apk_dl', rec = null;
    try { rec = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) {}
    var recent = !!(rec && rec.v === apk.version && Date.now() - rec.t < 30 * 60 * 1000);
    var inApp = navigator.userAgent.indexOf('BitchatApp') !== -1;
    var file = 'Bitchat-v' + apk.version + '.apk';
    function download() {
        try { localStorage.setItem(KEY, JSON.stringify({ v: apk.version, t: Date.now() })); } catch (e) {}
        window.location.href = apk.url;
    }
    if (!recent || force) { download(); }
    var old = document.getElementById('bc-update-popup');
    if (old) old.remove();
    var box = document.createElement('div');
    box.id = 'bc-update-popup';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    var lead = (recent && !force) ? 'You downloaded it already. Now install it:' : 'Downloading ' + file + ' (' + apk.size + '). Then:';
    box.innerHTML = '<div class="bc-upd-card" id="bc-apk-guide">' +
        '<h3>' + (inApp ? 'Update Bitchat' : 'Install Bitchat') + '</h3>' +
        '<p class="bc-upd-lead">' + lead + '</p>' +
        (inApp ?
            '<ol class="bc-upd-steps"><li>Wait a few seconds for the download to finish.</li>' +
            '<li>Pull down from the top of the screen and tap <b>' + file + '</b> (or tap <b>Open the file</b> below).</li>' +
            '<li>If asked, allow installing from this source, then go back.</li>' +
            '<li>Tap <b>Update</b>. Bitchat restarts on the new version.</li></ol>' +
            '<a class="bc-upd-btn" style="display:block;text-align:center;text-decoration:none;" href="intent:#Intent;action=android.intent.action.VIEW_DOWNLOADS;end">Open the file</a>'
        :
            '<ol class="bc-upd-steps"><li>If Chrome says the file might be harmful, tap <b>Download anyway</b>.</li>' +
            '<li>When it finishes, tap <b>Open</b> at the bottom of the screen. Missed it? Pull down from the top of the screen and tap <b>' + file + '</b>.</li>' +
            '<li>If asked, tap <b>Settings</b>, switch on <b>Allow from this source</b>, then go back.</li>' +
            '<li>Tap <b>Install</b> (or <b>Update</b>), then <b>Open</b>.</li></ol>' +
            '<button type="button" class="bc-upd-btn" data-act="open">I installed it: open Bitchat</button>') +
        '<button type="button" class="bc-upd-later" data-act="again">Download again</button>' +
        '<button type="button" class="bc-upd-later" data-act="close">Close</button>' +
        '</div>';
    document.body.appendChild(box);
    box.addEventListener('click', function(e) {
        var act = e.target && e.target.getAttribute && e.target.getAttribute('data-act');
        if (act === 'close') { box.remove(); }
        else if (act === 'again') { box.remove(); window.bcApkDownload(true); }
        else if (act === 'open') { if (window.bcOpenInApp) { window.bcOpenInApp(); } }
    });
};

document.addEventListener('DOMContentLoaded', function() {
    var popup = document.getElementById('bc-install-popup');
    if (!popup) return;

    /* Don't show install popup if already inside the app */
    if (navigator.userAgent.indexOf('BitchatApp') !== -1) return;

    /* Already installed to the home screen */
    if (navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)) return;

    window.addEventListener('appinstalled', function() { markDone(); });

    /* Capture native PWA install prompt */
    var deferredPWAPrompt = null;
    window.addEventListener('beforeinstallprompt', function(e) {
        e.preventDefault();
        deferredPWAPrompt = e;
    });

    /* Set for good by installing, or by closing with X */
    var KEY = 'bc_install_v2';
    /* Otherwise it comes back at most once every 3 days */
    var LAST_KEY = 'bc_install_v2_last';
    var PAUSE = 3 * 24 * 60 * 60 * 1000;
    var FIRST_DELAY = 15000;    /* let people read first */
    var SHOW_DURATION = 7000;
    var hideTimer = null;

    if (localStorage.getItem(KEY)) return;
    if (Date.now() - parseInt(localStorage.getItem(LAST_KEY) || '0', 10) < PAUSE) return;

    /* Never on top of something the person is doing */
    function isBusy() {
        var el = document.activeElement;
        return document.hidden
            || (el && /^(INPUT|TEXTAREA|SELECT|IFRAME)$/.test(el.tagName)) || (el && el.isContentEditable)
            || !!document.querySelector('.modal.show, .modal.in, .dropdown-menu.show, .dropdown.open, .lightbox-container, .bc-search-open, #bc-consent-modal, body.side_open')
            || !!document.querySelector('.user-details, .story-container-large');
    }

    function showPopup() {
        if (localStorage.getItem(KEY)) return;
        /* Pages change without reloading: only the home feed has the card */
        if (!document.body.contains(popup) || location.pathname.replace(/\/$/, '') !== '') return;
        if (isBusy()) { setTimeout(showPopup, 10000); return; }

        localStorage.setItem(LAST_KEY, String(Date.now()));
        popup.style.display = 'flex';
        popup.offsetWidth; /* start the entrance animation from the hidden state */
        popup.classList.add('bc-install-visible');
        hideTimer = setTimeout(hidePopup, SHOW_DURATION);
        /* Scrolling or tapping anywhere else means "not now" */
        window.addEventListener('scroll', hidePopup, {passive: true});
        document.addEventListener('pointerdown', onOutside, true);
    }

    function onOutside(e) { if (!popup.contains(e.target)) hidePopup(); }

    /* Never show again: installed, downloaded, read the steps, or closed with X */
    function markDone() { localStorage.setItem(KEY, '1'); }

    /* Hide for now; unless markDone() was called it comes back another day */
    function hidePopup() {
        clearTimeout(hideTimer);
        window.removeEventListener('scroll', hidePopup);
        document.removeEventListener('pointerdown', onOutside, true);
        popup.classList.remove('bc-install-visible');
        setTimeout(function() { popup.style.display = 'none'; }, 250);
    }

    function dismiss() { markDone(); hidePopup(); }

    /* Show styled install guide modal for non-PWA browsers */
    function showInstallGuide() {
        if (document.getElementById('bc-install-guide-modal')) return;

        var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
        var isAndroid = /Android/.test(navigator.userAgent);
        var stepIcon, step1, step2;

        if (isIOS) {
            stepIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>';
            step1 = 'Tap the <b>Share</b> button <span style="font-size:18px">&#9757;</span> at the bottom of Safari';
            step2 = 'Scroll down and tap <b>"Add to Home Screen"</b>';
        } else if (isAndroid) {
            stepIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></svg>';
            step1 = 'Tap the <b>menu</b> button <b>&#8942;</b> in your browser\'s top-right corner';
            step2 = 'Tap <b>"Add to Home Screen"</b> or <b>"Install App"</b>';
        } else {
            stepIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></svg>';
            step1 = 'Click the <b>browser menu</b> (&#8942; or &#8943;) in the top-right corner';
            step2 = 'Select <b>"Install Bitchat"</b> or <b>"Add to Home Screen"</b>';
        }

        var overlay = document.createElement('div');
        overlay.id = 'bc-install-guide-modal';
        overlay.innerHTML =
            '<div class="bc-ig-card">' +
                '<button class="bc-ig-close" aria-label="Close">&times;</button>' +
                '<div class="bc-ig-icon">' + stepIcon + '</div>' +
                '<h3 class="bc-ig-title">Install Bitchat</h3>' +
                '<p class="bc-ig-subtitle">Add Bitchat to your home screen for a faster, app-like experience.</p>' +
                '<div class="bc-ig-steps">' +
                    '<div class="bc-ig-step"><span class="bc-ig-num">1</span><span>' + step1 + '</span></div>' +
                    '<div class="bc-ig-step"><span class="bc-ig-num">2</span><span>' + step2 + '</span></div>' +
                '</div>' +
                '<button class="bc-ig-done">Got it</button>' +
            '</div>';

        document.body.appendChild(overlay);

        /* Close handlers */
        function closeGuide() {
            overlay.classList.add('bc-ig-out');
            setTimeout(function() { overlay.remove(); }, 250);
        }
        overlay.querySelector('.bc-ig-close').addEventListener('click', closeGuide);
        overlay.querySelector('.bc-ig-done').addEventListener('click', function() { markDone(); closeGuide(); });
        overlay.addEventListener('click', function(e) {
            if (e.target === overlay) closeGuide();
        });

        /* Entrance animation */
        requestAnimationFrame(function() { overlay.classList.add('bc-ig-in'); });
    }

    /* Android install choice modal — PWA-first approach with APK fallback */
    function showAndroidInstallChoice() {
        if (!window.BC_APK.published) { showInstallGuide(); return; }
        if (document.getElementById('bc-android-install-modal')) return;

        var overlay = document.createElement('div');
        overlay.id = 'bc-android-install-modal';
        overlay.innerHTML =
            '<div class="bc-ig-card">' +
                '<button class="bc-ig-close" aria-label="Close">&times;</button>' +
                '<div class="bc-ig-icon"><svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg></div>' +
                '<h3 class="bc-ig-title">Install Bitchat</h3>' +
                '<p class="bc-ig-subtitle">Get the Bitchat app for Android (' + window.BC_APK.size + ').</p>' +
                '<div style="display:flex;flex-direction:column;gap:10px;margin-top:16px;">' +
                    '<button class="bc-ig-done" id="bc-android-apk-btn" style="background:#6C5CFF;border:none;color:#fff;padding:14px;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;">' +
                        '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>' +
                        'Download the Bitchat app' +
                    '</button>' +
                    '<p style="font-size:11px;color:#888;text-align:center;margin:4px 0 0;">Already have Bitchat? This updates it. You keep one Bitchat icon.</p>' +
                '</div>' +
            '</div>';

        document.body.appendChild(overlay);

        function closeModal() {
            overlay.classList.add('bc-ig-out');
            setTimeout(function() { overlay.remove(); }, 250);
        }

        overlay.querySelector('.bc-ig-close').addEventListener('click', closeModal);
        overlay.addEventListener('click', function(e) { if (e.target === overlay) closeModal(); });


        /* APK button — download with warning */
        overlay.querySelector('#bc-android-apk-btn').addEventListener('click', function() {
            closeModal();
            /* Brief warning then download */
            var warn = document.createElement('div');
            warn.id = 'bc-apk-warn';
            warn.innerHTML =
                '<div class="bc-ig-card" style="max-width:340px;">' +
                    '<h3 class="bc-ig-title" style="font-size:17px;">Download APK</h3>' +
                    '<div class="bc-ig-steps">' +
                        '<div class="bc-ig-step"><span class="bc-ig-num">1</span><span>Tap <b>Download</b> below</span></div>' +
                        '<div class="bc-ig-step"><span class="bc-ig-num">2</span><span>If Chrome warns, tap <b>"Download anyway"</b></span></div>' +
                        '<div class="bc-ig-step"><span class="bc-ig-num">3</span><span>Open the downloaded file and tap <b>Install</b> (or <b>Update</b> if you already have Bitchat)</span></div>' +
                        '<div class="bc-ig-step"><span class="bc-ig-num">4</span><span>If asked, enable <b>"Install unknown apps"</b> for Chrome</span></div>' +
                    '</div>' +
                    '<button class="bc-ig-done" id="bc-apk-download-go" style="background:#6C5CFF;color:#fff;width:100%;margin-top:12px;">Download Bitchat App (' + window.BC_APK.size + ')</button>' +
                    '<button class="bc-ig-done" style="background:transparent;border:1px solid #ddd;color:#666;width:100%;margin-top:8px;" id="bc-apk-cancel">Cancel</button>' +
                '</div>';
            document.body.appendChild(warn);
            requestAnimationFrame(function() { warn.classList.add('bc-ig-in'); });

            warn.querySelector('#bc-apk-download-go').addEventListener('click', function() {
                markDone();
                warn.remove();
                window.bcApkDownload();
            });
            warn.querySelector('#bc-apk-cancel').addEventListener('click', function() {
                warn.classList.add('bc-ig-out');
                setTimeout(function() { warn.remove(); }, 250);
            });
            warn.addEventListener('click', function(e) {
                if (e.target === warn) { warn.classList.add('bc-ig-out'); setTimeout(function() { warn.remove(); }, 250); }
            });
        });

        requestAnimationFrame(function() { overlay.classList.add('bc-ig-in'); });
    }

    /* Install button — Android gets PWA first (no warnings), APK as fallback.
       iOS gets PWA, desktop gets PWA. */
    document.getElementById('bc-install-btn').addEventListener('click', function() {
        hidePopup();
        var ua = navigator.userAgent.toLowerCase();
        var isAndroid = ua.indexOf('android') > -1;

        if (isAndroid && deferredPWAPrompt) {
            /* Best: native PWA install — no warnings, no sideloading */
            deferredPWAPrompt.prompt();
            deferredPWAPrompt.userChoice.then(function(choice) {
                deferredPWAPrompt = null;
                if (choice.outcome === 'accepted') {
                    markDone();
                } else if (window.BC_APK.published) {
                    /* User declined PWA — offer APK as fallback */
                    showAndroidInstallChoice();
                }
            });
        } else if (isAndroid) {
            /* No PWA prompt available — show choice modal */
            showAndroidInstallChoice();
        } else if (deferredPWAPrompt) {
            /* Native PWA Add to Home Screen */
            deferredPWAPrompt.prompt();
            deferredPWAPrompt.userChoice.then(function(choice) {
                deferredPWAPrompt = null;
                if (choice.outcome === 'accepted') markDone();
            });
        } else {
            /* Fallback: show styled install guide (iOS, desktop) */
            showInstallGuide();
        }
        /* Trigger OneSignal push notifications if available */
        if (window.OneSignalDeferred) {
            OneSignalDeferred.push(function(OneSignal) { OneSignal.Slidedown.promptPush(); });
        }
    });

    /* Close X button */
    document.getElementById('bc-install-close').addEventListener('click', dismiss);

    setTimeout(showPopup, FIRST_DELAY);
});

/* ---- Part 4: App Update Popup ---- */
/* Inside the Android app only. When the installed app is older than window.BC_APK.version, a popup
   asks the person to update each time they open the app. "Later" hides it until the app is opened again.
   It waits while someone is on a call or typing. */
(function() {
    var apk = window.BC_APK;
    var match = navigator.userAgent.match(/BitchatApp\/([\d.]+)/);
    if (!apk || !apk.published || !match) return;

    function isOlder(installed, latest) {
        var a = installed.split('.').map(Number), b = latest.split('.').map(Number);
        for (var i = 0; i < Math.max(a.length, b.length); i++) {
            if ((a[i] || 0) !== (b[i] || 0)) return (a[i] || 0) < (b[i] || 0);
        }
        return false;
    }
    if (!isOlder(match[1], apk.version)) return;

    var KEY = 'bc_update_later';
    function saidLater() { try { return sessionStorage.getItem(KEY) === apk.version; } catch (e) { return false; } }
    function busy() {
        var el = document.activeElement;
        return /video-call/.test(location.href) ||
            !!document.querySelector('.video-con, #re-calling-modal, #calling-modal, #re-talking-modal, .modal.in') ||
            !!(el && (/^(INPUT|TEXTAREA)$/.test(el.tagName) || el.isContentEditable));
    }

    function open() {
        var box = document.createElement('div');
        box.id = 'bc-update-popup';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', 'bc-update-title');
        box.innerHTML =
            '<div class="bc-upd-card">' +
                '<div class="bc-upd-icon"><svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg></div>' +
                '<h3 id="bc-update-title">Update Bitchat</h3>' +
                '<p class="bc-upd-lead">Version ' + apk.version + ' is ready. You have ' + match[1] + '.</p>' +
                (apk.news ? '<p class="bc-upd-news"><strong>New:</strong> ' + apk.news + '</p>' : '') +
                '<ol class="bc-upd-steps" hidden><li>Wait for the download to finish.</li><li>Pull down from the top of your screen and tap the Bitchat file.</li><li>Tap <b>Update</b>. If your phone asks, allow installing from this app.</li></ol>' +
                '<p class="bc-upd-keep">Your account and messages stay the same. The update replaces this app, so you keep one Bitchat icon.</p>' +
                '<button type="button" class="bc-upd-btn">Update now</button>' +
                '<button type="button" class="bc-upd-later">Later</button>' +
            '</div>';
        document.body.appendChild(box);
        var update = box.querySelector('.bc-upd-btn'), later = box.querySelector('.bc-upd-later');
        var lead = box.querySelector('.bc-upd-lead');
        var fails = 0;
        /* App 1.0.8 and later download and install the update themselves (bridge BitchatUpdate) */
        window.bcUpdateStatus = function(state) {
            var pct = /^progress:(\d+)$/.exec(state);
            if (pct) { lead.textContent = 'Downloading version ' + apk.version + '... ' + pct[1] + '%. Keep Bitchat open.'; startedAt = Date.now(); return; }
            var text = {
                downloading: 'Downloading version ' + apk.version + '... Keep Bitchat open: in a few seconds Android asks you to tap Update.',
                stuck: 'Did Android not ask you to tap Update? Tap Install now and keep Bitchat open until it asks.',
                permission: 'Allow Bitchat to install updates (one time), then come back here.',
                installing: 'Tap Update on the next screen. Bitchat restarts on the new version.',
                current: 'You already have the latest version.',
                failed: 'The update did not finish. Check your connection and tap Try again.'
            }[state];
            if (state === 'failed') {
                fails++;
                // Twice in a row: the other way, through Chrome
                if (fails >= 2) { text = 'Still not working? Open Chrome, go to bitchat.social/get-app.html and tap Download. It updates this app.'; }
                update.disabled = false; update.textContent = 'Try again';
            }
            if (state === 'stuck') { update.disabled = false; update.textContent = 'Install now'; }
            if (text) { lead.textContent = text; }
            if (state === 'current') { box.remove(); }
            lastState = state;
            if (state === 'downloading') { startedAt = Date.now(); }
        };
        /* Apps 1.0.8 and 1.0.9 open Android's Update screen only if Bitchat is on screen when the download ends.
           Someone who switched away comes back to nothing: offer Install now (it downloads again, a few seconds). */
        var lastState = '', startedAt = 0, leftDuring = false;
        document.addEventListener('visibilitychange', function() {
            if (!document.body.contains(box)) return;
            if (document.hidden) { if (lastState === 'downloading') leftDuring = true; return; }
            if (leftDuring && lastState === 'downloading') { leftDuring = false; window.bcUpdateStatus('stuck'); }
        });
        setInterval(function() {
            if (document.body.contains(box) && !document.hidden && lastState === 'downloading' && startedAt && Date.now() - startedAt > 45000) {
                window.bcUpdateStatus('stuck');
            }
        }, 5000);
        update.addEventListener('click', function() {
            if (window.BitchatUpdate && typeof window.BitchatUpdate.install === 'function') {
                if (box.querySelector('.bc-upd-news')) { box.querySelector('.bc-upd-news').remove(); }
                update.disabled = true;
                update.textContent = 'Updating...';
                later.textContent = 'Close';
                window.bcUpdateStatus('downloading');
                window.BitchatUpdate.install(location.origin + apk.url);
                return;
            }
            // Apps before 1.0.8 can only save the file: a guide says what to do next
            box.remove();
            window.bcApkDownload();
        });
        later.addEventListener('click', function() {
            try { sessionStorage.setItem(KEY, apk.version); } catch (e) {}
            box.remove();
        });
    }

    function wait() {
        if (saidLater() || document.getElementById('bc-update-popup')) return;
        if (!document.body || busy()) { setTimeout(wait, 3000); return; }
        open();
    }
    wait();
    /* "Later" lasts until the next time they open Bitchat: a fresh start, or coming back after 30+ minutes away */
    var hiddenAt = 0;
    document.addEventListener('visibilitychange', function() {
        if (document.hidden) { hiddenAt = Date.now(); return; }
        if (hiddenAt && Date.now() - hiddenAt >= 30 * 60 * 1000) {
            try { sessionStorage.removeItem(KEY); } catch (e) {}
            wait();
        }
        hiddenAt = 0;
    });
})();

/* ---- Part 4b: Android home-screen web app -> the real app ---- */
/* Someone who added Bitchat to the home screen from Chrome has a web shortcut next to the app: two Bitchat icons.
   Each time the shortcut opens: "Open in the Bitchat app". The app opens already logged in (a one-time code,
   xhr/bc_app_handoff.php + app-login.php), or the download page opens if the app is not installed yet.
   Once they have moved, the shortcut asks to be removed. */
window.bcOpenInApp = function(done) {
    var fallback = encodeURIComponent('https://bitchat.social/get-app.html?from=webicon');
    function go(path) {
        window.location.href = 'intent://bitchat.social' + path + '#Intent;scheme=https;package=live.bitchat.app;S.browser_fallback_url=' + fallback + ';end';
        if (done) done();
    }
    var hashEl = document.querySelector('.main_session');
    if (!hashEl || !hashEl.value || !window.fetch) { go('/'); return; }
    var body = 'hash=' + encodeURIComponent(hashEl.value);
    fetch('/requests.php?f=bc_app_handoff', { method: 'POST', credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' }, body: body })
        .then(function(r) { return r.json(); })
        .then(function(d) { go(d && d.status === 200 && /^[a-f0-9]{64}$/.test(d.code) ? '/app-login.php?c=' + d.code : '/'); })
        .catch(function() { go('/'); });
};
(function() {
    var ua = navigator.userAgent;
    var standalone = window.matchMedia && (window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(display-mode: minimal-ui)').matches);
    if (!/Android/i.test(ua) || ua.indexOf('BitchatApp') !== -1 || !standalone) return;
    if (!window.BC_APK || !window.BC_APK.published) return;
    var moved = false;
    try { moved = !!localStorage.getItem('bc_moved_at'); if (sessionStorage.getItem('bc_webapp_note_seen')) return; } catch (e) {}
    function show() {
        if (!document.body || document.getElementById('bc-webapp-note')) return;
        if (document.getElementById('bc-update-popup')) { setTimeout(show, 3000); return; }
        try { sessionStorage.setItem('bc_webapp_note_seen', '1'); } catch (e) {}
        var box = document.createElement('div');
        box.id = 'bc-update-popup';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.innerHTML = moved ?
            '<div class="bc-upd-card" id="bc-webapp-note">' +
                '<h3>Remove this web shortcut</h3>' +
                '<p class="bc-upd-lead">You have the Bitchat app now. This icon is an old web shortcut, so you see Bitchat twice. Remove it and keep the app.</p>' +
                '<ol class="bc-upd-steps"><li>Go to your home screen.</li><li>Press and hold this Bitchat icon (the web shortcut).</li><li>Tap <b>Remove</b> or <b>Uninstall</b>.</li></ol>' +
                '<p class="bc-upd-keep">Your account and messages are in the app.</p>' +
                '<button type="button" class="bc-upd-btn">Open the Bitchat app</button>' +
                '<button type="button" class="bc-upd-later">OK</button>' +
            '</div>'
            :
            '<div class="bc-upd-card" id="bc-webapp-note">' +
                '<h3>Open in the Bitchat app</h3>' +
                '<p class="bc-upd-lead">You are using a web shortcut. Switch to the Bitchat app: you stay logged in, no password needed. You also get alerts when it is closed, and better calls.</p>' +
                '<ol class="bc-upd-steps"><li>Tap <b>Open in the Bitchat app</b>.</li><li>No app yet? The download page opens: install it, then open this icon again and tap the button once more.</li><li>Then remove this web shortcut, so you have one Bitchat icon.</li></ol>' +
                '<button type="button" class="bc-upd-btn">Open in the Bitchat app</button>' +
                '<button type="button" class="bc-upd-later">Not now</button>' +
            '</div>';
        document.body.appendChild(box);
        var btn = box.querySelector('.bc-upd-btn');
        btn.addEventListener('click', function() {
            btn.disabled = true;
            btn.textContent = 'Opening the app...';
            // The app opened if this page goes to the background without being replaced by the download page
            var leaving = false;
            window.addEventListener('pagehide', function() { leaving = true; }, { once: true });
            document.addEventListener('visibilitychange', function onHide() {
                if (document.hidden && !leaving) {
                    try { localStorage.setItem('bc_moved_at', String(Date.now())); } catch (e) {}
                    document.removeEventListener('visibilitychange', onHide);
                }
            });
            window.bcOpenInApp(function() { setTimeout(function() { btn.disabled = false; btn.textContent = moved ? 'Open the Bitchat app' : 'Open in the Bitchat app'; }, 4000); });
        });
        box.querySelector('.bc-upd-later').addEventListener('click', function() { box.remove(); });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function() { setTimeout(show, 2500); }); }
    else { setTimeout(show, 2500); }
})();

/* ---- Part 4d: just installed the app from Chrome (get-app.html "I installed it") -> open it logged in ---- */
(function() {
    var ua = navigator.userAgent;
    if (!/Android/i.test(ua) || ua.indexOf('BitchatApp') !== -1 || !/[?&]bc_open_app=1/.test(location.search)) return;
    function show() {
        if (!document.body) return;
        if (document.getElementById('bc-update-popup')) { setTimeout(show, 2000); return; }
        var box = document.createElement('div');
        box.id = 'bc-update-popup';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.innerHTML = '<div class="bc-upd-card" id="bc-open-app-note">' +
            '<h3>Open the Bitchat app</h3>' +
            '<p class="bc-upd-lead">Tap below and the app opens already logged in, no password needed.</p>' +
            '<button type="button" class="bc-upd-btn">Open in the Bitchat app</button>' +
            '<button type="button" class="bc-upd-later">Not now</button></div>';
        document.body.appendChild(box);
        box.querySelector('.bc-upd-btn').addEventListener('click', function() { box.remove(); window.bcOpenInApp(); });
        box.querySelector('.bc-upd-later').addEventListener('click', function() { box.remove(); });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function() { setTimeout(show, 600); }); } else { setTimeout(show, 600); }
})();

/* ---- Part 4c: inside the app: remove the old web shortcut, welcome after a move ---- */
/* App 1.0.9+ can see a Chrome web shortcut for Bitchat on the phone (window.BitchatShortcut) and open Android's
   own "Uninstall?" box for it: one tap on OK and the second icon is gone. Shown each time the app opens until
   no shortcut is left. Older apps (and plain shortcuts Android does not report) get the steps instead. */
(function() {
    if (navigator.userAgent.indexOf('BitchatApp') === -1) return;
    var justMoved = /[?&]bc_moved=1/.test(location.search);
    function list() {
        try { var l = JSON.parse(window.BitchatShortcut.list()); return Array.isArray(l) ? l : []; } catch (e) { return []; }
    }
    function card(html, onMain) {
        if (!document.body || document.getElementById('bc-update-popup')) return false;
        var box = document.createElement('div');
        box.id = 'bc-update-popup';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.innerHTML = '<div class="bc-upd-card" id="bc-shortcut-note">' + html + '</div>';
        document.body.appendChild(box);
        var main = box.querySelector('.bc-upd-btn');
        if (main) main.addEventListener('click', function() { onMain(box); });
        box.querySelector('.bc-upd-later').addEventListener('click', function() {
            try { sessionStorage.setItem('bc_shortcut_later', '1'); } catch (e) {}
            box.remove();
        });
        return true;
    }
    function check() {
        try { if (sessionStorage.getItem('bc_shortcut_later')) return; } catch (e) {}
        var hasBridge = window.BitchatShortcut && typeof window.BitchatShortcut.list === 'function';
        var asked = {};
        try { asked = JSON.parse(sessionStorage.getItem('bc_shortcut_asked') || '{}') || {}; } catch (e) {}
        // A shortcut already offered this session (they tapped Cancel in Android's box) is not asked again until next time
        var found = (hasBridge ? list() : []).filter(function(x) { return x && x.pkg && !asked[x.pkg]; });
        if (found.length) {
            var ok = card(
                '<h3>Remove the old Bitchat icon</h3>' +
                '<p class="bc-upd-lead">There is a second Bitchat icon on your phone: an old web shortcut. Remove it so you have just this app.</p>' +
                '<ol class="bc-upd-steps"><li>Tap <b>Remove it</b>.</li><li>Android asks if you want to uninstall it: tap <b>OK</b>.</li></ol>' +
                '<p class="bc-upd-keep">Only the shortcut goes. Your account and messages stay here in the app.</p>' +
                '<button type="button" class="bc-upd-btn">Remove it</button>' +
                '<button type="button" class="bc-upd-later">Not now</button>',
                function(box) {
                    box.remove();
                    asked[found[0].pkg] = 1;
                    try { sessionStorage.setItem('bc_shortcut_asked', JSON.stringify(asked)); } catch (e) {}
                    try { window.BitchatShortcut.remove(found[0].pkg); } catch (e) {}
                });
            if (!ok) setTimeout(check, 3000);
        } else if (justMoved) {
            justMoved = false;
            var ok2 = card(
                '<h3>You are in the Bitchat app</h3>' +
                '<p class="bc-upd-lead">You are logged in. Now remove the old web shortcut so you have one Bitchat icon.</p>' +
                '<ol class="bc-upd-steps"><li>Go to your home screen.</li><li>Press and hold the <b>old</b> Bitchat icon.</li><li>Tap <b>Remove</b> or <b>Uninstall</b>. Keep this app.</li></ol>' +
                '<button type="button" class="bc-upd-later">OK</button>');
            if (!ok2) { justMoved = true; setTimeout(check, 3000); }
        }
    }
    function start() { setTimeout(check, justMoved ? 800 : 3500); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
    // After Android's uninstall box closes, look again (there may be a second one)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden && window.BitchatShortcut && !document.getElementById('bc-update-popup')) { setTimeout(check, 600); }
    });
})();

/* ---- Part 5: Composer "More Options" Button ---- */
(function() {
    function injectComposerMoreBtn() {
        var footer = document.querySelector('.pub-footer-upper');
        if (!footer || footer.querySelector('.bc-composer-more-btn')) return;
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'bc-composer-more-btn';
        btn.innerHTML = '••• More';
        btn.onclick = function() {
            if (!window._bcToolsLoaded && !window._bcToolsLoading) {
                bcLoadAdvancedTools();
            } else if (window._bcToolsLoaded) {
                footer.classList.toggle('bc-composer-expanded');
                btn.innerHTML = footer.classList.contains('bc-composer-expanded') ? '\u2039 Less' : '\u2022\u2022\u2022 More';
            }
        };
        footer.appendChild(btn);
    }
    // Inject when composer opens
    document.addEventListener('click', function(e) {
        if (e.target.closest('[data-target="#tagPostBox"], .tag_pub_box_bg_camlve, .tag_pub_box_bg_text')) {
            setTimeout(injectComposerMoreBtn, 200);
        }
    });
    // Also try on modal shown
    document.addEventListener('shown.bs.modal', function(e) {
        if (e.target && e.target.id === 'tagPostBox') { injectComposerMoreBtn(); }
    });
    if (typeof $ !== 'undefined') {
        $(document).on('shown.bs.modal', '#tagPostBox', injectComposerMoreBtn);
    }
})();

/* ---- Part 8: Like Bounce Animation ---- */
document.addEventListener('click', function(e) {
    var btn = e.target.closest('.post_react_btn, .wow_react_btn, [data-type="reaction"], .like_post_btn, .wo_like_btn');
    if (btn) {
        var icon = btn.querySelector('svg, img, span');
        var target = icon || btn;
        target.classList.remove('bc-liked-bounce');
        void target.offsetWidth; // reflow to restart animation
        target.classList.add('bc-liked-bounce');
        setTimeout(function() { target.classList.remove('bc-liked-bounce'); }, 500);
    }
}, { passive: true });

/* ---- Part 9: Settings Sidebar Toggle Fix ---- */
/* The mobile back button (.setting_navigation) in settings pages calls
   fadeIn(50) on .tag_sett_sidebar. On screens ≤992px, the CSS sets
   display: none which should lose to jQuery's inline display: block,
   but in practice it can fail. This handler reinforces with !important. */
document.addEventListener('click', function(e) {
    if (e.target.closest('.setting_navigation')) {
        var sidebar = document.querySelector('.tag_sett_sidebar');
        if (sidebar) {
            sidebar.style.setProperty('display', 'block', 'important');
            sidebar.style.setProperty('opacity', '1', 'important');
        }
    }
}, false);

/* ---- Part 11: Mobile Bottom Nav — REMOVED ---- */
/* #bc-mobile-nav is hidden (display:none). Using WoWonder native bottom bar instead. */

})();

/* ==========================================================================
   Mobile bottom bar: Alerts, + and Search
   The header menus close on any click that reaches the document, so opening one directly from
   the tap closed it again straight away. Open it after the tap has finished.
   Pages without a header or post box (Messages, Wallet...) go to the feed and open it there.
   ========================================================================== */
window.bcMobNav = function(action) {
    var panel = document.getElementById('bc-mobile-profile-panel');
    if (panel) panel.classList.remove('open');

    var bell = document.querySelector('.tag_hdr_notitog');
    var alertsOpen = !!bell && $(bell).parent().hasClass('show');
    var ready = { alerts: bell, search: document.querySelector('.search-container'), create: document.getElementById('tagPostBox') }[action];

    if (!ready) {
        try { sessionStorage.setItem('bc_open_on_feed', action); } catch (e) {}
        window.location.href = (typeof websiteUrl !== 'undefined' ? websiteUrl : '') + '/';
        return;
    }
    if (action !== 'search') $('.search-container').removeClass('bc-search-open');

    if (action === 'alerts') {
        // Already open: this same tap closes it
        if (!alertsOpen) setTimeout(function() { bell.click(); }, 0);
    } else if (action === 'search') {
        // focus() must stay inside the tap or iOS will not show the keyboard
        if ($('.search-container').toggleClass('bc-search-open').hasClass('bc-search-open')) {
            $('.search-container .search-input').first().focus();
        }
    } else {
        $('#tagPostBox').modal('show');
    }
};
$(function() {
    var action = null;
    try {
        action = sessionStorage.getItem('bc_open_on_feed');
        sessionStorage.removeItem('bc_open_on_feed');
    } catch (e) {}
    // Only when the target is on this page, so a feed without a post box cannot loop
    var target = { alerts: '.tag_hdr_notitog', search: '.search-container', create: '#tagPostBox' }[action];
    if (target && $(target).length) setTimeout(function() { window.bcMobNav(action); }, 300);
});

/* ==========================================================================
   FIX-4: Post Composer Modal
   Moves #tagPostBox to <body> to escape CSS containment contexts.
   Prevents double-open via show.bs.modal gate.
   NO inline style forcing — CSS rules (#tagPostBox.show) handle visibility.
   Inline !important styles were causing the "double popup" artifact by
   persisting during Bootstrap's fade-out transition.
   ========================================================================== */
(function() {
    if (typeof $ === 'undefined' || window.__FIX4_LOADED) return;
    window.__FIX4_LOADED = true;

    // Dedupe + move #tagPostBox to <body>
    function moveToBody() {
        var all = document.querySelectorAll('#tagPostBox');
        for (var i = 1; i < all.length; i++) all[i].parentNode.removeChild(all[i]);
        var $tp = $('#tagPostBox');
        if ($tp.length && !$tp.parent().is('body')) $tp.detach().appendTo('body');
    }

    $(function() { moveToBody(); });
    $(document).ajaxComplete(moveToBody);

    // Gate: prevent double-open
    $(document).on('show.bs.modal', '#tagPostBox', function(e) {
        // Ask the element itself: a separate flag got stuck after page changes and blocked the + button
        if (e.target === this && $(this).hasClass('show')) {
            e.preventDefault();
            return false;
        }
    });

    // After shown: only clean extra backdrops (no inline styles!)
    $(document).on('shown.bs.modal', '#tagPostBox', function() {
        var bds = document.querySelectorAll('.modal-backdrop');
        for (var i = 1; i < bds.length; i++) bds[i].parentNode.removeChild(bds[i]);
    });

    // Reset on hide
    $(document).on('hidden.bs.modal', '#tagPostBox', function() {
        $('.modal-backdrop').remove();
        $('body').removeClass('modal-open');
    });

    // Click overlay to close
    $(document).on('click', '#tagPostBox', function(e) {
        if (e.target === this) {
            $(this).modal('hide');
        }
    });
})();

/* =========================================================================
   Part 5: Sidebar "Load More" for native app — show 5 items at a time
   ========================================================================= */
(function() {
    if (!document.documentElement.classList.contains('bc-native-app')) return;

    var ITEMS_PER_PAGE = 5;

    function initLoadMore() {
        var sections = document.querySelectorAll('.tag_sidebar_section');
        sections.forEach(function(section) {
            if (section.querySelector('.bc-sidebar-load-more')) return; // already init
            var items = section.querySelectorAll(':scope > a');
            if (items.length <= ITEMS_PER_PAGE) return;

            // Hide items beyond the first 5
            for (var i = ITEMS_PER_PAGE; i < items.length; i++) {
                items[i].style.display = 'none';
                items[i].setAttribute('data-bc-hidden', '1');
            }

            var btn = document.createElement('button');
            btn.className = 'bc-sidebar-load-more';
            btn.textContent = 'Load More...';
            btn.style.display = 'block';
            btn.addEventListener('click', function() {
                var hidden = section.querySelectorAll('a[data-bc-hidden="1"]');
                var count = 0;
                for (var j = 0; j < hidden.length && count < ITEMS_PER_PAGE; j++) {
                    hidden[j].style.display = '';
                    hidden[j].removeAttribute('data-bc-hidden');
                    count++;
                }
                if (section.querySelectorAll('a[data-bc-hidden="1"]').length === 0) {
                    btn.style.display = 'none';
                }
            });
            section.appendChild(btn);
        });
    }

    // Run on load and after AJAX navigation
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLoadMore);
    } else {
        initLoadMore();
    }
    $(document).ajaxComplete(function() { setTimeout(initLoadMore, 300); });
})();

/* Me panel. Was inside the app-only block above, so it never ran in phone browsers. */
(function() {
    // --- Part 9: Mobile Profile Panel — close on link tap & backdrop ---
    $(document).on('click', '#bc-mobile-profile-panel.open a[href]:not([href^="javascript"])', function() {
        document.getElementById('bc-mobile-profile-panel').classList.remove('open');
    });
    // Close panel when tapping outside (above the panel)
    $(document).on('click touchstart', function(e) {
        var panel = document.getElementById('bc-mobile-profile-panel');
        if (panel && panel.classList.contains('open') && !panel.contains(e.target) && e.target.id !== 'bc-mob-profile-btn' && !$(e.target).closest('#bc-mob-profile-btn').length) {
            panel.classList.remove('open');
        }
    });
})();

/* ---- Fresh security token for pages left open ----
   Every action sends the token the page loaded with. After a logout and login in another tab (or on
   the welcome page), that token is dead and actions fail ("Invalid request"). Swap in the current
   token when the tab comes back into view and every 10 minutes while it is in view.
   bcRefreshToken(cb) gets it at once; cb(true) when the person is still logged in. */
(function () {
    if (!window.jQuery) return;
    var $ = window.jQuery;
    function setToken(h) {
        if (!h || !/^[a-f0-9]{8,64}$/.test(h)) return;
        window.bcToken = h;
        $('.main_session').val(h);
        try { $.ajaxSetup({ data: { hash: h } }); } catch (e) {}
    }
    function url() {
        return (typeof Wo_Ajax_Requests_File === 'function' ? Wo_Ajax_Requests_File() : '/requests.php') + '?f=session_status';
    }
    window.bcRefreshToken = function (cb) {
        $.ajax({ url: url(), type: 'POST', dataType: 'json', timeout: 10000, global: false })
            .done(function (d) {
                if (d && d.logged_in && d.hash) { setToken(d.hash); if (cb) cb(true); }
                else if (cb) cb(false);
            })
            .fail(function () { if (cb) cb(false); });
    };
    $(document).ajaxSuccess(function (e, xhr, o, d) {
        if (o && /f=session_status/.test(o.url || '') && d && d.hash) setToken(d.hash);
    });
    if ($('.main_session').length) {
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') window.bcRefreshToken();
        });
        setInterval(function () {
            if (document.visibilityState === 'visible') window.bcRefreshToken();
        }, 600000);
    }
})();
