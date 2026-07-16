/* PubExa — first-party visitor id + on-page heading reader.
   Config arrives in window.PubExaVid ({owner, host}) via wp_add_inline_script. */
(function () {
    'use strict';
    var CFG = window.PubExaVid || {};
    window.pubexaOwner = CFG.owner ? 1 : 0;
    window.pubexaHost  = CFG.host || '';

    try {
        var k = 'pubexa_vid', v = null;
        try { v = localStorage.getItem(k); } catch (e) {}
        if (!v) { var m = document.cookie.match(/(?:^|; )pubexa_vid=([^;]+)/); if (m) v = decodeURIComponent(m[1]); }
        if (!v) { v = 'v' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12); }
        try { localStorage.setItem(k, v); } catch (e) {}
        try { document.cookie = k + '=' + encodeURIComponent(v) + '; path=/; max-age=31536000; SameSite=Lax'; } catch (e) {}
        window.pubexaVid = function () { return v; };
    } catch (e) {
        window.pubexaVid = function () { return ''; };
    }

    /* Reads on-page headings (H1–H6) from the live DOM so builder-rendered
       headings (Elementor etc.) are captured. Raw heading text only — stopword
       removal and topic matching happen server-side. Trimmed, deduped, capped. */
    window.pubexaHeadings = function () {
        try {
            var out = [], seen = {}, nodes = document.querySelectorAll('h1,h2,h3,h4,h5,h6');
            for (var i = 0; i < nodes.length; i++) {
                var t = (nodes[i].textContent || '').replace(/\s+/g, ' ').trim();
                if (!t) continue;
                if (t.length > 120) t = t.slice(0, 120);
                var key = t.toLowerCase();
                if (seen[key]) continue;
                seen[key] = 1; out.push(t);
                if (out.length >= 20) break;
            }
            return out;
        } catch (e) { return []; }
    };
})();
