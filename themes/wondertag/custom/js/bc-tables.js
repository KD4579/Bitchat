/* Tables with a heading row become cards on phones: each cell gets its column name
   (data-bc-l), bc-ui.css section 15 does the rest. Also covers tables loaded later. */
(function() {
    function mark(t) {
        if (t.closest('.datepicker, .highcharts-container, .mce-tinymce, .tox, .bc-no-cards') || !t.rows.length) return;
        var head = t.rows[0], n = head.cells.length;
        if (n < 3 || head.querySelector('td')) return;
        for (var i = 1; i < t.rows.length; i++) {
            var c = t.rows[i].cells;
            if (c.length !== n) continue;
            for (var j = 0; j < n; j++) if (!c[j].hasAttribute('data-bc-l')) c[j].setAttribute('data-bc-l', head.cells[j].textContent.trim());
        }
        head.classList.add('bc-cards-head');
        t.classList.add('bc-cards');
    }
    function scan(el) {
        if (el.nodeType !== 1) return;
        var t = el.closest('table');
        if (t) mark(t);
        else if (el.querySelectorAll) el.querySelectorAll('table').forEach(mark);
    }
    function start() {
        scan(document.body);
        new MutationObserver(function(list) {
            list.forEach(function(m) { m.addedNodes.forEach(scan); });
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
