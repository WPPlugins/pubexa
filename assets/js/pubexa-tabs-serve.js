/* PubExa — client-side mobile-tabs serve (reads DOM headings).
   Config arrives in window.PubExaServe ({url, sid, page}) via wp_add_inline_script. */
(function () {
    'use strict';
    if (window.__pubexaTabs) return;
    var CFG = window.PubExaServe || {};
    var SERVE_URL = CFG.url || '', SERVE_SID = CFG.sid || '', SERVE_PAGE = CFG.page || {};

    function serve() {
        if (window.__pubexaTabsP) return window.__pubexaTabsP;
        var body = {
            site_id: SERVE_SID,
            mode: 'mobile_tabs',
            visitor_id: (window.pubexaVid ? window.pubexaVid() : ''),
            owner: (window.pubexaOwner ? 1 : 0),
            site_host: (window.pubexaHost || ''),
            page: {
                url: SERVE_PAGE.url || location.href,
                title: SERVE_PAGE.title || document.title,
                language: SERVE_PAGE.language || '',
                categories: SERVE_PAGE.categories || [],
                tags: SERVE_PAGE.tags || [],
                headings: (window.pubexaHeadings ? window.pubexaHeadings() : [])
            },
            device: { type: 'mobile', user_agent: navigator.userAgent },
            placement: { container_width: null, container_height: null },
            geo: { permission: 'none', source: 'none' }
        };
        window.__pubexaTabsP = fetch(SERVE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
            keepalive: true
        }).then(function (r) { return r.ok ? r.json() : null; })
          .then(function (d) { return (d && Array.isArray(d.ads)) ? d.ads : []; })
          .catch(function () { return []; });
        return window.__pubexaTabsP;
    }

    /* Mirrors the PHP remote-ad mapping + the mobile-tab image filter:
       a network image is shown in tabs only when format==='mobile_tab'. */
    function map(raw) {
        var out = []; if (!raw) return out;
        for (var i = 0; i < raw.length; i++) {
            var a = raw[i]; if (!a || typeof a !== 'object') continue;
            var atype = (a.type === 'image') ? 'image' : 'text';
            var afmt = String(a.format || '');
            if (atype === 'image' && afmt !== 'mobile_tab') continue;
            out.push({
                id: String(a.delivery_id || ''),
                title: String(a.title || ''),
                description: String(a.description || ''),
                description2: String(a.description2 || ''),
                type: atype,
                image_url: (atype === 'image' ? String(a.image_url || '') : ''),
                width: (parseInt(a.width || a.image_width || 0, 10) || 0),
                height: (parseInt(a.height || a.image_height || 0, 10) || 0),
                url: String(a.click_url || '#'),
                nofollow: !!a.nofollow,
                new_tab: !!a.new_tab,
                is_local: false
            });
        }
        return out;
    }

    /* Hybrid interleave — mirrors the PHP loop (local[k], net[k], …). */
    function interleave(loc, net) {
        var out = [], n = Math.max(loc.length, net.length);
        for (var k = 0; k < n; k++) { if (loc[k]) out.push(loc[k]); if (net[k]) out.push(net[k]); }
        return out;
    }

    /* Bottom order — mirrors PHP array_reverse + the >2 mid-rotate. */
    function bottom(a) {
        var b = a.slice().reverse();
        if (b.length > 2) { var mid = b.splice(1, 1)[0]; b.push(mid); }
        return b;
    }

    window.__pubexaTabs = { serve: serve, map: map, interleave: interleave, bottom: bottom };
})();
