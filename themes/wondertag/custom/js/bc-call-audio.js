/* Ear speaker / loudspeaker switch for calls.
 *
 * BcCallAudio.start({track: microphone track from Agora, button: element, mode: 'ear' | 'speaker'})
 * BcCallAudio.stop()
 *
 * Android has no "play on the earpiece" call for web pages. The phone plays a call on the same
 * device it records from, so picking the "Headset earpiece" microphone moves the sound too.
 * The Bitchat app can also switch the phone itself (BitchatAudio, from app 1.0.6).
 * iPhone browsers choose the speaker themselves; the button is shown only where switching works. */
window.BcCallAudio = (function () {
    var EAR = /ear\s?piece|receiver/i;
    var LOUD = /speaker\s?phone|^speaker$/i;
    var HEADSET = /bluetooth|wired|usb|headphone|headset(?!\s*ear)/i;
    var track = null, button = null, mode = 'ear', busy = false, running = false;

    var ICONS = {
        ear: '<path fill="currentColor" d="M17 1H7a2 2 0 0 0-2 2v18a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2zm-7 2.5h4v1.3h-4zM17 18H7V7h10z"/>',
        speaker: '<path fill="currentColor" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 7.97v8.05A4.5 4.5 0 0 0 16.5 12zM14 3.23v2.06a7 7 0 0 1 0 13.42v2.06a9 9 0 0 0 0-17.54z"/>'
    };

    function bridge() { return window.BitchatAudio && window.BitchatAudio.setMode ? window.BitchatAudio : null; }

    function inputs() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) { return Promise.resolve([]); }
        return navigator.mediaDevices.enumerateDevices().then(function (list) {
            return list.filter(function (d) { return d.kind === 'audioinput' && d.deviceId !== 'default'; });
        }).catch(function () { return []; });
    }
    function find(list, re) { return list.filter(function (d) { return re.test(d.label); })[0]; }

    function draw(canSwitch) {
        if (!button) { return; }
        button.style.display = canSwitch ? '' : 'none';
        var loud = mode === 'speaker';
        button.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">' + ICONS[loud ? 'speaker' : 'ear'] + '</svg>';
        button.title = loud ? 'Loudspeaker is on' : 'Loudspeaker is off';
        button.setAttribute('aria-label', 'Loudspeaker');
        button.setAttribute('aria-pressed', loud ? 'true' : 'false');
        button.classList.toggle('bc-loud', loud);
    }

    /* onlyIfNeeded: the first run of a video call leaves the phone's own choice alone */
    function apply(wanted, onlyIfNeeded) {
        if (busy || !running) { return Promise.resolve(); }
        busy = true;
        var can = false;
        return inputs().then(function (list) {
            var ear = find(list, EAR), loud = find(list, LOUD), headset = find(list, HEADSET);
            can = !!bridge() || !!(ear && loud);
            if (!can || onlyIfNeeded) { return; }
            var target = wanted === 'speaker' ? loud : (headset || ear);
            var moved = target && track && track.setDevice ? track.setDevice(target.deviceId) : null;
            return Promise.resolve(moved).then(function () {
                if (running && bridge()) { bridge().setMode(wanted); }
            });
        }).then(function () { if (can) { mode = wanted; } }, function (err) {
            console.log('Could not switch the speaker', err);
        }).then(function () { busy = false; if (running) { draw(can); } });
    }

    function onClick(e) { e.preventDefault(); apply(mode === 'speaker' ? 'ear' : 'speaker'); }

    function stop() {
        if (!running) { return; }
        running = false;
        if (button) { button.removeEventListener('click', onClick); button.style.display = 'none'; }
        if (bridge()) { bridge().setMode('off'); }
        track = button = null;
    }
    window.addEventListener('pagehide', stop);
    /* Headphones plugged in or removed during the call */
    if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) {
        navigator.mediaDevices.addEventListener('devicechange', function () { if (running && mode === 'ear') { apply('ear'); } });
    }

    return {
        start: function (opt) {
            stop();
            track = opt.track; button = opt.button; mode = opt.mode || 'ear'; running = true;
            if (button) { button.addEventListener('click', onClick); }
            return apply(mode, mode === 'speaker');
        },
        stop: stop
    };
})();

/* Small helpers shared by the voice and video call screens */
window.BcCall = (function () {
    var inApp = /BitchatApp\//.test(navigator.userAgent);

    return {
        /* Plain-language reason why the microphone or camera did not start. what: 'camera', 'microphone' or both */
        mediaMessage: function (err, what) {
            var code = String((err && (err.code || err.name)) || ''), are = what.indexOf(' and ') > 0 ? ' are' : ' is', text = code + ' ' + String((err && err.message) || '');
            if (/NOT_FOUND|NotFound/i.test(text)) { return 'No ' + what + ' was found on this device.'; }
            if (/PERMISSION|NotAllowed|denied|SecurityError/i.test(text)) {
                if (inApp) { return 'Your ' + what + are + ' off for Bitchat. Tap How to fix, allow Camera and Microphone, then tap Try again.'; }
                return 'Your ' + what + are + ' blocked for Bitchat. Tap How to fix, then Try again.';
            }
            return 'Your ' + what + ' could not start. Close other apps that use it, then tap Try again.';
        },
        /* A box with the reason and two buttons: "Try again" runs retry(), "How to fix" shows the steps for this device. */
        mediaProblem: function (err, what, retry) {
            var self = this, kind = what === 'camera' ? 'camera' : /camera/.test(what) ? 'call' : 'voice';
            var box = $('<div class="alert alert-danger bc-media-problem" role="alert"></div>');
            box.append($('<div></div>').text(self.mediaMessage(err, what)));
            var row = $('<div style="margin-top:10px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap;"></div>');
            var again = $('<button type="button" class="btn btn-sm btn-light">Try again</button>');
            var how = $('<button type="button" class="btn btn-sm btn-outline-light">How to fix</button>');
            var code = String((err && (err.code || err.name)) || 'Error');
            if (window.BcAsk && BcAsk.log) { BcAsk.log('call-media', /camera/.test(what) ? 'camera' : 'mic', code, String((err && err.message) || '').slice(0, 200)); }
            again.on('click', function () { box.remove(); retry(); });
            how.on('click', function () {
                if (window.BcAsk && BcAsk.mediaHelp && document.documentElement.classList.contains('bcx')) {
                    // Agora wraps the browser error: hand over the browser's own name when there is one
                    var inner = err && err.originError ? err.originError : err;
                    if (inner && !inner.name && /PERMISSION_DENIED/.test(code)) { inner = { name: 'NotAllowedError' }; }
                    BcAsk.mediaHelp(kind, inner).then(function (tryNow) {
                        // In the app the button opened phone settings: they come back and press Try again themselves
                        if (tryNow && !window.BitchatPerm) { box.remove(); retry(); }
                    });
                } else {
                    alert(inApp ? 'Open phone Settings, then Apps, Bitchat, Permissions, and allow Camera and Microphone.'
                        : 'Click the icon to the left of the web address and set Camera and Microphone to Allow. On Windows also check Settings, Privacy & security, Camera and Microphone.');
                }
            });
            if (!/NOT_FOUND|NotFound/i.test(code)) {
                row.append(how);
                // Show the "switch it back on" sheet straight away; the box stays for later
                setTimeout(function () { if (document.contains(box[0])) { how.trigger('click'); } }, 400);
            }
            row.append(again);
            return box.append(row);
        },
        /* Tell the server the call is over, then go. Never waits long: the person pressed hang up. */
        finish: function (leaving, go) {
            var done = false;
            function end() { if (!done) { done = true; go(); } }
            setTimeout(end, 1200);
            Promise.all([
                new Promise(function (ok) { $.get(Wo_Ajax_Requests_File(), {f: 'cancel_call'}).always(ok); }),
                Promise.resolve(leaving).catch(function () {})
            ]).then(end);
        }
    };
})();
