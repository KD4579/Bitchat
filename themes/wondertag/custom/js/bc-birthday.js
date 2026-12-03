/**
 * Birthday as three plain lists (Day / Month / Year) instead of a date-picker pop-up.
 * The flatpickr picker crashed some mobile browsers (broken min/max format, and stored
 * values like "0000-00-00" fed into it). Plain <select>s work on every phone.
 *
 * Usage: bcBirthdaySelects('#usr_birthday', {minAge: 14, maxAge: 100})
 * The original input becomes hidden and always holds "DD-MM-YYYY" (what the server expects)
 * or "" when incomplete.
 */
(function () {
    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    function daysIn(m, y) {
        if (!m) return 31;
        return new Date(y || 2000, m, 0).getDate(); // leap-year aware (2000 is a leap year)
    }
    function opt(value, text, selected) {
        var o = document.createElement('option');
        o.value = value; o.textContent = text;
        if (selected) o.selected = true;
        return o;
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }

    window.bcBirthdaySelects = function (selector, opts) {
        var input = document.querySelector(selector);
        if (!input || input.getAttribute('data-bc-bday')) return;
        input.setAttribute('data-bc-bday', '1');
        opts = opts || {};
        var minAge = opts.minAge || 14, maxAge = opts.maxAge || 100;
        var thisYear = new Date().getFullYear();

        // Accept stored "YYYY-MM-DD" or "DD-MM-YYYY"; ignore empty placeholders like 0000-00-00
        var v = (input.value || '').trim(), d = 0, m = 0, y = 0, a;
        if ((a = v.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/))) { y = +a[1]; m = +a[2]; d = +a[3]; }
        else if ((a = v.match(/^(\d{1,2})-(\d{1,2})-(\d{4})$/))) { d = +a[1]; m = +a[2]; y = +a[3]; }
        if (y < 1900 || m < 1 || m > 12 || d < 1 || d > 31) { d = m = y = 0; }

        var label = input.closest('label') || input.parentNode;
        var title = label.querySelector('span') ? label.querySelector('span').textContent : 'Birthday';
        var box = document.createElement('div');
        box.className = 'bc-bday';
        box.innerHTML = '<div class="bc-bday-title"></div><div class="bc-bday-row"></div>';
        box.querySelector('.bc-bday-title').textContent = title;
        var row = box.querySelector('.bc-bday-row');

        var sd = document.createElement('select'), sm = document.createElement('select'), sy = document.createElement('select');
        sd.setAttribute('aria-label', 'Day'); sm.setAttribute('aria-label', 'Month'); sy.setAttribute('aria-label', 'Year');
        sd.appendChild(opt('', 'Day', !d));
        for (var i = 1; i <= 31; i++) sd.appendChild(opt(i, i, i === d));
        sm.appendChild(opt('', 'Month', !m));
        for (var j = 1; j <= 12; j++) sm.appendChild(opt(j, MONTHS[j - 1], j === m));
        sy.appendChild(opt('', 'Year', !y));
        for (var k = thisYear - minAge; k >= thisYear - maxAge; k--) sy.appendChild(opt(k, k, k === y));
        row.appendChild(sd); row.appendChild(sm); row.appendChild(sy);

        // Keep the real input (hidden) inside the form; hide its old label
        input.type = 'hidden';
        label.parentNode.insertBefore(box, label);
        box.appendChild(input);
        label.style.display = 'none';

        function sync() {
            var dd = +sd.value, mm = +sm.value, yy = +sy.value, max = daysIn(mm, yy);
            // Disable impossible days (e.g. 31 February)
            for (var n = 29; n <= 31; n++) {
                var o = sd.querySelector('option[value="' + n + '"]');
                if (o) o.disabled = n > max;
            }
            if (dd > max) { sd.value = String(max); dd = max; }
            input.value = (dd && mm && yy) ? pad(dd) + '-' + pad(mm) + '-' + yy : '';
        }
        sd.addEventListener('change', sync); sm.addEventListener('change', sync); sy.addEventListener('change', sync);
        sync();
    };
})();
