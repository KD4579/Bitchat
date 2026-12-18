/* Bitchat permission dialog.
   One friendly sheet before every "Allow?" box of the browser or phone: notifications, location, camera, microphone.
   It stands in front of getUserMedia and getCurrentPosition, so pages keep calling those as usual.
   "Not now" is remembered: location 3 days, notifications 3, then 7, then 30 days.
   Camera and microphone are asked for every time a feature needs them (calls, voice notes, live). When the answer was
   no, a "switch it back on" sheet shows the steps for the device in hand, and "Try again" carries on with the feature.
   Every answer and error is logged for admins (xhr/bc_media_log.php, Admin > Call Problems).
   Styles: section "Permission dialog" in custom/css/bc-ui.css. */
(function() {
    if (window.BcAsk) { return; }

    var DAY = 86400000;
    var inApp = navigator.userAgent.indexOf('BitchatApp') !== -1;
    var bridge = window.BitchatPerm || null;   // Android app 1.0.7 and newer
    function styled() { return document.documentElement.classList.contains('bcx'); }   // old design: plain system boxes
    var ua = navigator.userAgent;
    var isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isAndroid = /Android/i.test(ua);
    // Installed from the browser to the home screen: there is no address bar to tap
    var homeApp = !inApp && ((window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true);

    function read(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }
    function write(key, value) { try { value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value); } catch (e) {} }

    var ICON = {
        chat: '<path d="M21 11.5a8.4 8.4 0 01-12.2 7.5L3 21l2-5.8A8.5 8.5 0 1121 11.5z"/>',
        phone: '<path d="M22 16.9v3a2 2 0 01-2.2 2A19.8 19.8 0 012.1 4.2 2 2 0 014.1 2h3a2 2 0 012 1.7c.1 1 .4 1.9.7 2.8a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.3-1.3a2 2 0 012.1-.4c.9.3 1.8.6 2.8.7a2 2 0 011.7 2z"/>',
        heart: '<path d="M20.8 4.6a5.5 5.5 0 00-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 10-7.8 7.8l1 1L12 21.2l7.8-7.8 1-1a5.5 5.5 0 000-7.8z"/>',
        pin: '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/>',
        user: '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        cam: '<path d="M23 7l-7 5 7 5V7z"/><rect x="1" y="5" width="15" height="14" rx="3"/>',
        mic: '<rect x="9" y="1" width="6" height="13" rx="3"/><path d="M19 10v2a7 7 0 01-14 0v-2M12 19v4"/>',
        lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>',
        gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 01-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 010-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 014 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 010 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
        plug: '<path d="M9 2v6M15 2v6M6 8h12v4a6 6 0 01-12 0V8zM12 18v4"/>',
        busy: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>'
    };
    function icon(name) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICON[name] + '</svg>';
    }
    function note(name) { return '<span class="bc-ask-note"><i>' + icon(name) + '</i><b></b><b></b></span>'; }

    var ART = {
        notify: '<div class="bc-ask-notes">' + note('chat') + note('phone') + note('heart') + '</div>',
        location: '<div class="bc-ask-map"><span class="bc-ask-pulse"></span><span class="bc-ask-pin">' + icon('pin') + '</span><span class="bc-ask-near n1">' + icon('user') + '</span><span class="bc-ask-near n2">' + icon('user') + '</span><span class="bc-ask-near n3">' + icon('user') + '</span></div>',
        camera: '<div class="bc-ask-call"><span class="bc-ask-face">' + icon('user') + '</span><span class="bc-ask-self">' + icon('cam') + '</span></div>',
        mic: '<div class="bc-ask-voice">' + icon('mic') + '<span><b></b><b></b><b></b><b></b><b></b><b></b><b></b></span></div>'
    };

    // "Switch it back on" picture: the place to tap, then the switch turning on
    function fixArt(kind, mode) {
        var cam = /^(call|live|camera)$/.test(kind);
        if (mode === 'nodevice' || mode === 'busy') {
            return '<div class="bc-ask-fix is-' + mode + '"><span class="bc-ask-fix-big">' + icon(cam ? 'cam' : 'mic') + '<em>' + icon(mode === 'busy' ? 'busy' : 'plug') + '</em></span></div>';
        }
        var place = bridge || inApp ? [icon('gear'), 'Settings › Apps › Bitchat'] : (isIOS && homeApp) ? [icon('gear'), 'Settings › Safari'] : [icon('lock'), location.host];
        function row(name, label, delay) {
            return '<div class="bc-ask-fix-row"><i>' + icon(name) + '</i><span>' + label + '</span><b class="bc-ask-switch" style="animation-delay:' + delay + 's"></b></div>';
        }
        return '<div class="bc-ask-fix"><div class="bc-ask-fix-bar"><i>' + place[0] + '</i><span>' + place[1] + '</span></div>' +
            '<div class="bc-ask-fix-panel">' + (cam ? row('cam', 'Camera', 0) : '') + (kind !== 'camera' ? row('mic', 'Microphone', cam ? 0.35 : 0) : '') + '</div></div>';
    }

    var TEXT = {
        notify: { art: 'notify', thing: 'Notifications', many: 1, title: 'Know when someone writes to you', text: 'Get an alert for new messages, followers and replies, even when Bitchat is closed.', small: 'Choose what you hear about in Settings.', yes: 'Turn on notifications' },
        location: { art: 'location', thing: 'Location', title: 'See who is around you', text: 'Share your location to find people and shops near you on the map.', small: 'You can switch this off in your phone or browser settings.', yes: 'Use my location' },
        place: { art: 'location', thing: 'Location', title: 'Add your location', text: 'It helps people nearby find what you post here.', small: 'You can also leave it out and carry on.', yes: 'Use my location' },
        call: { art: 'camera', thing: 'Camera and microphone', many: 1, title: 'Ready for your video call', text: 'Turn on your camera and microphone so you can see and hear each other.', small: 'They are only on during the call.', yes: 'Turn on and join' },
        live: { art: 'camera', thing: 'Camera and microphone', many: 1, title: 'Ready to go live', text: 'Turn on your camera and microphone so people can watch and hear you.', small: 'They go off when you end the live video.', yes: 'Turn on camera' },
        camera: { art: 'camera', thing: 'Camera', title: 'Turn on your camera', text: 'Bitchat needs your camera for this.', small: 'It is only on while you use it.', yes: 'Turn on camera' },
        voice: { art: 'mic', thing: 'Microphone', title: 'Ready for your call', text: 'Turn on your microphone so the other person can hear you.', small: 'It is only on during the call.', yes: 'Turn on and talk' },
        mic: { art: 'mic', thing: 'Microphone', title: 'Record your voice', text: 'Turn on your microphone to record and send your voice.', small: 'It is only on while you use it.', yes: 'Turn on microphone' }
    };

    /* --- The sheet -------------------------------------------------------- */
    var line = Promise.resolve();   // one sheet at a time

    // answer: true (yes) or false (not now). The sheet stays up after "yes" until close() is called.
    // How to switch it back on, for the device in hand. thing: 'microphone', 'camera and microphone', ...
    function blockedSteps(kind, thing) {
        var back = /^(call|voice|live|camera|mic)$/.test(kind) ? 'Come back and tap Try again.' : 'Reload this page.';
        if (kind === 'notify') {
            return bridge ? ['Tap the button below.', 'Switch notifications on.', 'Come back to Bitchat.']
                : ['Tap the icon to the left of the web address.', 'Set Notifications to Allow.', 'Reload this page.'];
        }
        if (bridge) { return ['Tap the button below.', 'Tap Permissions and allow ' + thing + '.', 'Come back to Bitchat.']; }
        if (inApp) { return ['Open your phone settings, then Apps, then Bitchat.', 'Tap Permissions and allow ' + thing + '.', 'Come back to Bitchat.']; }
        if (isIOS) {
            return homeApp
                ? ['Open the Settings app, then Safari.', 'Under Settings for Websites, set Camera and Microphone to Ask or Allow.', 'Open Bitchat again from your home screen and tap Try again.']
                : ['Tap the aA button (or the page icon) in the address bar.', 'Tap Website Settings and set ' + thing + ' to Allow.', back];
        }
        if (isAndroid) {
            return homeApp
                ? ['Open Chrome and go to bitchat.social.', 'Tap the icon to the left of the web address, then Permissions.', 'Turn on ' + thing + ', then come back here and tap Try again.']
                : ['Tap the icon to the left of the web address.', 'Tap Permissions and turn on ' + thing + '.', back];
        }
        return ['Click the icon to the left of the web address (a lock or sliders).', 'Set ' + thing + ' to Allow.',
            'On Windows, also check Settings, Privacy & security, ' + (/camera/.test(thing) ? 'Camera and Microphone' : 'Microphone') + ': access must be on.', back];
    }
    // mode: undefined (first ask), 'blocked', 'again' (the question was closed), 'nodevice', 'busy'
    function sheet(kind, mode) {
        if (mode === true) { mode = 'blocked'; }
        var blocked = mode === 'blocked';
        var t = TEXT[kind], thing = t.thing.toLowerCase();
        var box = document.createElement('div');
        box.className = 'bc-ask';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', 'bc-ask-title');
        var media = /^(call|voice|live|camera|mic)$/.test(kind);
        box.innerHTML = '<div class="bc-ask-card' + (mode ? ' is-fix' : '') + '" tabindex="-1"><div class="bc-ask-art">' + (mode && media ? fixArt(kind, mode) : ART[t.art]) + '</div>' +
            '<h3 id="bc-ask-title"></h3><p class="bc-ask-text" aria-live="polite"></p><ol class="bc-ask-steps" hidden></ol><p class="bc-ask-small"></p>' +
            '<button type="button" class="bc-ask-yes"></button><button type="button" class="bc-ask-no">Not now</button></div>';
        var q = function(s) { return box.querySelector(s); };
        var it = t.many ? 'them' : 'it', is = t.many ? ' are' : ' is';
        var why = { call: 'to see and hear each other', voice: 'so the other person can hear you', live: 'so people can watch you',
            camera: 'for this', mic: 'to record your voice' }[kind] || '';
        var words = {
            blocked: [t.thing + is + ' off for Bitchat', (inApp ? 'Your phone' : 'Your browser') + ' said no last time, so Bitchat cannot ask again by itself. Switching ' + it + ' on takes a few seconds:', ''],
            again: ['Bitchat needs your ' + thing, 'The question closed before you answered. We need ' + it + ' ' + why + '. Tap below and choose Allow.', 'Nothing is recorded until you start.'],
            nodevice: ['No ' + thing + ' found', 'Plug in a headset, or check that your ' + thing + (t.many ? ' are' : ' is') + ' connected and switched on in your device settings.', ''],
            busy: ['Your ' + thing + is + ' busy', 'Another app is using ' + it + ', like another call or a recorder. Close that app, then try again.', '']
        }[mode] || [t.title, t.text, t.small];
        q('h3').textContent = words[0];
        q('.bc-ask-text').textContent = words[1];
        q('.bc-ask-small').textContent = words[2];
        q('.bc-ask-yes').textContent = !mode ? t.yes : mode === 'again' ? 'Ask me again' : blocked && bridge ? 'Open phone settings' : media ? 'Try again' : 'OK';
        if (blocked) {
            blockedSteps(kind, thing).forEach(function(s) { var li = document.createElement('li'); li.textContent = s; q('ol').appendChild(li); });
            q('ol').hidden = false;
            if (!bridge && !media) { q('.bc-ask-no').hidden = true; }
            if (media) { q('.bc-ask-no').textContent = 'Not now'; }
        }
        var before = document.activeElement, answered;
        var answer = new Promise(function(done) { answered = done; });
        function onKey(e) {
            if (e.key === 'Escape') { e.stopPropagation(); answered(false); }
            if (e.key === 'Tab') {   // keep the keyboard inside the sheet
                var b = [].filter.call(box.querySelectorAll('button'), function(x) { return !x.hidden && !x.disabled; });
                var i = b.indexOf(document.activeElement);
                e.preventDefault();
                if (b.length) { b[(i + (e.shiftKey ? b.length - 1 : 1)) % b.length].focus(); }
            }
        }
        document.addEventListener('keydown', onKey, true);
        q('.bc-ask-yes').addEventListener('click', function() { answered(true); });
        q('.bc-ask-no').addEventListener('click', function() { answered(false); });
        document.body.appendChild(box);
        void box.offsetWidth;
        box.classList.add('is-open');
        q('.bc-ask-card').focus({ preventScroll: true });
        return {
            answer: answer,
            cancel: function() { answered(null); },
            waiting: function() {
                q('.bc-ask-text').textContent = 'One more tap: choose Allow in the box from your ' + (inApp ? 'phone.' : 'browser.');
                q('.bc-ask-small').textContent = '';
                q('.bc-ask-yes').disabled = true;
                q('.bc-ask-yes').textContent = 'Waiting for your answer';
                q('.bc-ask-no').hidden = true;
            },
            close: function() {
                document.removeEventListener('keydown', onKey, true);
                box.classList.remove('is-open');
                setTimeout(function() { box.remove(); }, 260);
                if (before && before !== document.body && document.contains(before)) { before.focus({ preventScroll: true }); }
            }
        };
    }

    function ready() {
        return new Promise(function(done) {
            if (document.body) { done(); } else { document.addEventListener('DOMContentLoaded', done, { once: true }); }
        });
    }
    function inLine(job) {
        var mine = line.then(ready).then(job);
        line = mine.catch(function() {});
        return mine;
    }
    // Resolves true when the person pressed "Try again" / "Ask me again", or came back from the phone settings (app)
    function showProblem(kind, mode) {
        return inLine(function() {
            var s = sheet(kind, mode || 'blocked');
            return s.answer.then(function(yes) {
                s.close();
                if (yes && bridge && (mode || 'blocked') === 'blocked') {
                    bridge.openSettings(kind === 'notify' ? 'notify' : 'app');
                    if (kind === 'notify') { return true; }
                    return new Promise(function(done) {   // back from the settings screen: try again by itself
                        var gone = false;
                        function back() {
                            if (document.hidden) { gone = true; return; }
                            if (gone) { document.removeEventListener('visibilitychange', back); done(true); }
                        }
                        document.addEventListener('visibilitychange', back);
                        setTimeout(function() { document.removeEventListener('visibilitychange', back); done(true); }, 120000);
                    });
                }
                return !!yes;
            });
        });
    }
    function showBlocked(kind) { return showProblem(kind, 'blocked'); }

    /* --- What is allowed already: 'granted', 'ask' or 'blocked' ----------- */
    function state(name) {   // name: notify, location, camera, mic
        if (bridge) { return Promise.resolve(bridge.state(name)); }
        if (name === 'notify') {
            if (inApp || !('Notification' in window)) { return Promise.resolve('none'); }
            return Promise.resolve(Notification.permission === 'granted' ? 'granted' : Notification.permission === 'denied' ? 'blocked' : 'ask');
        }
        // Safari and older apps keep saying "ask" after a yes. Our sheet is not needed a second time there.
        function unsure() { return read('bc_ok_' + name) ? 'granted' : 'ask'; }
        if (!navigator.permissions || !navigator.permissions.query) { return Promise.resolve(unsure()); }
        return navigator.permissions.query({ name: { location: 'geolocation', camera: 'camera', mic: 'microphone' }[name] }).then(function(r) {
            return r.state === 'granted' ? 'granted' : r.state === 'denied' ? 'blocked' : unsure();
        }).catch(unsure);
    }
    function overall(names) {
        return Promise.all(names.map(state)).then(function(list) {
            return list.indexOf('blocked') !== -1 ? 'blocked' : list.indexOf('ask') !== -1 ? 'ask' : 'granted';
        });
    }
    function remember(names, ok) { names.forEach(function(n) { write('bc_ok_' + n, ok ? '1' : null); }); }

    var said = {}, helped = {};   // this page only
    function snooze(kind) {
        said[kind] = Date.now();
        if (kind === 'location' || kind === 'place') { write('bc_ask_later_' + kind, Date.now() + 3 * DAY); }
    }
    function byTap() { return !!(navigator.userActivation && navigator.userActivation.isActive); }
    function snoozed(kind) {
        if (Date.now() - (said[kind] || 0) < 6000) { return true; }   // the page trying again by itself
        if (byTap()) { return false; }   // they pressed a button for it: always answer
        return !!said[kind] || +read('bc_ask_later_' + kind) > Date.now();
    }
    function mayHelp(kind) {
        if (helped[kind] || (/^(location|place)$/.test(kind) && !byTap())) { return false; }
        return (helped[kind] = true);
    }

    // Runs native() with our sheet in front when the person has not decided yet. later() makes the refusal.
    function guard(kind, names, native, later, refused) {
        if (!styled()) { return native(); }
        return overall(names).then(function(s) {
            if (s !== 'ask') {
                var help = s === 'blocked' && mayHelp(kind);
                return native().then(function(r) { remember(names, true); return r; }, function(err) {
                    if (refused(err)) { remember(names, false); if (help) { showBlocked(kind); } }
                    throw err;
                });
            }
            return inLine(function() {
                return overall(names).then(function(now) {   // may have been answered while we waited in line
                    if (now !== 'ask') { return native(); }
                    if (snoozed(kind)) { throw later(); }
                    var box = sheet(kind);
                    return box.answer.then(function(yes) {
                        if (!yes) { box.close(); snooze(kind); throw later(); }
                        box.waiting();
                        return native().then(function(r) {
                            box.close();
                            remember(names, true);
                            $(document).trigger('bc:allowed', [names]);
                            return r;
                        }, function(err) { box.close(); if (refused(err)) { snooze(kind); } throw err; });
                    });
                });
            });
        });
    }

    /* --- Log for admins (Admin > Call Problems) ---------------------------- */
    function device() {
        var os = isIOS ? 'iOS' : isAndroid ? 'Android' : /Windows/.test(ua) ? 'Windows' : /Mac OS/.test(ua) ? 'Mac' : /Linux|CrOS/.test(ua) ? 'Linux' : 'Other';
        var br = inApp ? 'app' : /EdgA?\//.test(ua) ? 'Edge' : /OPR\/|Opera/.test(ua) ? 'Opera' : /SamsungBrowser/.test(ua) ? 'Samsung' :
            /FBAN|FBAV|Instagram|Line\//.test(ua) ? 'in-app browser' : /CriOS|Chrome\//.test(ua) ? 'Chrome' : /FxiOS|Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : 'other';
        var v = (ua.match(/(?:Chrome|CriOS|Version|Firefox|FxiOS)\/(\d+)/) || [])[1];
        return os + ' ' + br + (v ? ' ' + v : '');
    }
    function where() { return bridge ? 'app' : inApp ? 'oldapp' : homeApp ? 'homeapp' : 'browser'; }
    var logged = 0;
    function log(event, kind, result, detail, side) {
        if (logged++ > 40 || typeof Wo_Ajax_Requests_File !== 'function' || !window.jQuery) { return; }
        try {
            jQuery.post(Wo_Ajax_Requests_File() + '?f=bc_media_log', { event: event || '', kind: kind || '', result: String(result || ''),
                detail: String(detail || '').slice(0, 250), side: side || '', where: where(), device: device() });
        } catch (e) {}
    }
    function errName(err) { return (err && (err.name || err.code)) || 'Error'; }

    /* --- Camera and microphone -------------------------------------------- */
    function mediaKind(c) {
        if (/video-call/.test(location.href)) { return 'call'; }
        if (document.querySelector('.tag_live_skel')) { return 'live'; }
        if (c.video) { return 'camera'; }
        return document.getElementById('re-talking-modal') ? 'voice' : 'mic';
    }
    // Which sheet fits this refusal. tries: how many times it failed in this go.
    function problemMode(names, err, tries) {
        var n = String(errName(err));
        if (/NotFound|DevicesNotFound|Overconstrained/.test(n)) { return Promise.resolve('nodevice'); }
        if (/NotReadable|TrackStart|AbortError/.test(n)) { return Promise.resolve('busy'); }
        if (tries > 1) { return Promise.resolve('blocked'); }
        // "Not allowed" while the browser still says "ask": the box was closed or never shown. Ask again first.
        return overall(names).then(function(s) { return s === 'ask' && !bridge ? 'again' : 'blocked'; }, function() { return 'blocked'; });
    }
    // Camera and microphone asked together but only one is off: name just that one
    function narrow(kind, names) {
        if (names.length < 2) { return Promise.resolve(kind); }
        return Promise.all([state('camera'), state('mic')]).then(function(st) {
            if (st[0] === 'blocked' && st[1] !== 'blocked') { return 'camera'; }
            if (st[1] === 'blocked' && st[0] !== 'blocked') { return kind === 'live' ? kind : 'voice'; }
            return kind;
        }, function() { return kind; });
    }
    var media = navigator.mediaDevices, realMedia = null;
    // Runs native() (the real question). On a refusal it shows the fitting sheet; "Try again" runs it again, so the
    // feature carries on where it was. opts.explain: our friendly sheet first while nothing was decided yet.
    function mediaAsk(kind, names, native, opts) {
        opts = opts || {};
        var tries = 0;
        function notNow() { var e = new DOMException('Not now', 'NotAllowedError'); e.bcNotNow = true; return e; }
        function first() {
            if (!opts.explain || !styled()) { return native(); }
            return overall(names).then(function(s) {
                if (s !== 'ask') { return native(); }
                return inLine(function() {
                    return overall(names).then(function(now) {   // may have been answered while we waited in line
                        if (now !== 'ask') { return native(); }
                        if (Date.now() - (said[kind] || 0) < 6000) { throw notNow(); }   // the page trying again by itself
                        var box = sheet(kind);
                        return box.answer.then(function(yes) {
                            if (!yes) { box.close(); said[kind] = Date.now(); log('request', kind, 'not-now', '', opts.side); throw notNow(); }
                            box.waiting();
                            return native().then(function(r) { box.close(); return r; }, function(err) { box.close(); throw err; });
                        });
                    });
                });
            });
        }
        function go(run) {
            return run().then(function(r) {
                remember(names, true);
                log('request', kind, tries ? 'retry-ok' : 'granted', opts.detail, opts.side);
                $(document).trigger('bc:allowed', [names]);
                return r;
            }, function(err) {
                if (err && err.bcNotNow) { throw err; }
                if (errName(err) === 'NotAllowedError') { remember(names, false); }
                tries++;
                log('request', kind, errName(err), (err && err.message || '') + (opts.detail ? ' | ' + opts.detail : ''), opts.side);
                if (!styled() || tries > 4 || opts.noHelp) { throw err; }
                return Promise.all([problemMode(names, err, tries), narrow(kind, names)]).then(function(how) {
                    var mode = how[0];
                    return showProblem(mode === 'blocked' ? how[1] : kind, mode).then(function(again) {
                        if (again) { return go(native); }
                        log('request', kind, 'gave-up', mode, opts.side);
                        throw err;
                    });
                });
            });
        }
        return go(first);
    }
    if (media && media.getUserMedia) {
        realMedia = media.getUserMedia.bind(media);
        media.getUserMedia = function(c) {
            var names = [];
            if (c && c.video) { names.push('camera'); }
            if (c && c.audio) { names.push('mic'); }
            if (!names.length) { return realMedia(c); }
            var kind = mediaKind(c);
            if (kind === 'call' || kind === 'voice' || document.querySelector('#re-talking-modal, #calling-modal, #re-calling-modal')) {
                // A call: the person just pressed Call or Answer. Ask the browser or phone at once, with no sheet of
                // our own in front and no queue behind other sheets, so nothing can hide or delay the real question.
                // The call screen shows its own Try again / How to fix box when this fails (BcCall.mediaProblem).
                closeNotifyOffer();
                return mediaAsk(kind, names, function() { return realMedia(c); }, { noHelp: true, detail: 'in call' });
            }
            return mediaAsk(kind, names, function() { return realMedia(c); }, { explain: true });
        };
        navigator.getUserMedia = function(c, ok, fail) { media.getUserMedia(c).then(ok, fail); };
    }
    // Before a call rings (caller) or is answered (person called): ask for the microphone (and camera) right on the
    // tap, so the question shows up at once, and a "no" is sorted out before anybody waits.
    // Resolves true when the call can go ahead with a microphone, false when they gave up.
    function prepare(kind, side) {
        closeNotifyOffer();
        var video = kind === 'call';
        var names = video ? ['camera', 'mic'] : ['mic'];
        if (!realMedia || !styled()) { return Promise.resolve(true); }
        function stop(st) { if (st && st.getTracks) { st.getTracks().forEach(function(t) { t.stop(); }); } return true; }
        function native() {
            return realMedia(video ? { audio: true, video: true } : { audio: true }).then(stop, function(err) {
                // No camera (or it is busy): a video call still works with sound only
                if (video && /NotFound|NotReadable|Overconstrained|TrackStart/.test(String(errName(err)))) {
                    log('request', 'camera', errName(err), 'video call goes on with sound only', side);
                    return realMedia({ audio: true }).then(stop);
                }
                throw err;
            });
        }
        return overall(names).then(function(s) {
            if (s === 'granted') { return true; }
            // iPhone forgets a yes when the page changes: a video call asks on its own page, so do not ask twice
            if (s === 'ask' && isIOS && video) { return true; }
            return mediaAsk(video ? 'call' : 'voice', names, native, { side: side, detail: 'before ' + (side === 'caller' ? 'calling' : 'answering') })
                .then(function() { return true; }, function() { return false; });
        });
    }

    /* --- Location --------------------------------------------------------- */
    var geo = navigator.geolocation;
    if (geo && geo.getCurrentPosition) {
        var realGeo = geo.getCurrentPosition.bind(geo);
        geo.getCurrentPosition = function(ok, fail, options) {
            guard(/nearby/.test(location.href) ? 'location' : 'place', ['location'], function() {
                return new Promise(function(yes, no) { realGeo(yes, no, options); });
            }, function() { return { code: 1, PERMISSION_DENIED: 1, message: 'Not now' }; },
            function(e) { return !!e && e.code === 1; }).then(function(pos) { if (ok) { ok(pos); } }, function(err) { if (fail) { fail(err); } });
        };
    }

    /* --- Notifications ---------------------------------------------------- */
    var turnOn = null;   // set by the page in a browser; the app does it by itself
    function canNotify() { return styled() && !!(bridge || turnOn); }
    function askPhone() {
        return new Promise(function(done) {
            window.BcAskResult = function(name, result) { if (name === 'notify') { done(result === 'granted'); } };
            bridge.request('notify');
        });
    }
    // force: the person pressed a button in Settings
    function notify(force) {
        if (!canNotify()) { return Promise.resolve(false); }
        return state('notify').then(function(s) {
            if (s === 'granted') { return force && turnOn ? turnOn() : true; }
            if (s === 'none') { return false; }
            var wait = {};
            try { wait = JSON.parse(read('bc_ask_notify')) || {}; } catch (e) {}
            if (!force && wait.until > Date.now()) { return false; }
            function notNow(month) {
                var n = (wait.n || 0) + 1;
                write('bc_ask_notify', JSON.stringify({ n: n, until: Date.now() + (month || n > 2 ? 30 : n === 2 ? 7 : 3) * DAY }));
                return false;
            }
            if (s === 'blocked') {
                if (!force && !bridge) { return false; }   // a browser that said no is left alone
                notNow(true);
                return showBlocked('notify').then(function() { return false; });
            }
            return inLine(function() {
                var box = sheet('notify');
                notifyBox = box;
                return box.answer.then(function(yes) {
                    notifyBox = null;
                    if (yes === null) { box.close(); return false; }   // a call came in: ask another time
                    if (!yes) { box.close(); return notNow(); }
                    box.waiting();
                    return (bridge ? askPhone() : turnOn()).then(function(on) {
                        box.close();
                        return on ? true : notNow();
                    }, function() { box.close(); return notNow(); });
                });
            });
        });
    }
    var notifyBox = null;
    function closeNotifyOffer() { if (notifyBox) { notifyBox.cancel(); } }
    // A call screen must never be covered by the notifications offer
    if (window.MutationObserver) {
        new MutationObserver(function() {
            if (notifyBox && document.querySelector('#re-calling-modal, #calling-modal, #re-talking-modal')) { closeNotifyOffer(); }
        }).observe(document.documentElement, { childList: true, subtree: true });
    }
    function busy() {
        var el = document.activeElement;
        return document.hidden || /video-call/.test(location.href) ||
            !!(el && (/^(INPUT|TEXTAREA|SELECT|IFRAME)$/.test(el.tagName) || el.isContentEditable)) ||
            !!document.querySelector('.modal.show, .modal.in, .video-con, #re-calling-modal, #calling-modal, #re-talking-modal, #bc-update-popup, #bc-consent-modal, .bc-install-visible, .bc-ask, .lightbox-container, .story-container-large, body.side_open, .dropdown-menu.show, #bc-mobile-profile-panel.open');
    }
    function offer() {
        if (!canNotify()) { return; }
        if (busy()) { setTimeout(offer, 3000); return; }
        notify(false);
    }

    window.BcAsk = {
        state: state,
        notify: notify,
        canNotify: canNotify,
        setTurnOn: function(how) { turnOn = how; $(document).trigger('bc:can-notify'); },
        offerNotify: function(delay) { setTimeout(offer, delay); },
        // Call screens: explain how to switch the microphone/camera back on. Resolves true for "Try again".
        // kind: 'voice' (microphone) or 'call' (camera and microphone)
        mediaHelp: function(kind, err) {
            var k = kind === 'voice' ? 'voice' : kind === 'camera' ? 'camera' : 'call';
            var names = k === 'call' ? ['camera', 'mic'] : k === 'camera' ? ['camera'] : ['mic'];
            return problemMode(names, err, err ? 1 : 2).then(function(mode) { return showProblem(k, mode); });
        },
        prepare: prepare,
        log: log,
        where: where
    };
})();
