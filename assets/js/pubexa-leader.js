/* PubExa — desktop leaderboard (970x90).
   Config arrives in window.PubExaLeader ({server, track, sid}).
   Initialises every .pubexa-leader element on the page. */
(function () {
    'use strict';
    var CFG = window.PubExaLeader || {};
    var SERVER = CFG.server || '', TRACK = CFG.track || '', SID = CFG.sid || '';

    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); }

    function boot(el) {
        if (!el || el.__pubexaLeaderDone) return;
        el.__pubexaLeaderDone = true;

        // Desktop only — collapse and skip the request on mobile screens.
        if (window.matchMedia && window.matchMedia('(max-width:1024px)').matches) {
            el.style.display = 'none';
            return;
        }

        // Collapse the reserved space gently when there's nothing to show.
        function collapse() { el.classList.add('pubexa-leader--empty'); }

        function track(ad, event) {
            if (!ad || !ad.delivery_id || !TRACK) return;
            try {
                fetch(TRACK, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        delivery_id: ad.delivery_id,
                        event: event,
                        mode: 'desktop_leaderboard',
                        visitor_id: (window.pubexaVid ? window.pubexaVid() : ''),
                        owner: (window.pubexaOwner ? 1 : 0),
                        site_host: (window.pubexaHost || ''),
                        page_url: location.href,
                        device: {
                            type: 'desktop',
                            viewport_width: window.innerWidth,
                            viewport_height: window.innerHeight
                        },
                        placement: {
                            container_width: el.offsetWidth || null,
                            container_height: el.offsetHeight || null
                        },
                        occurred_at: new Date().toISOString()
                    }),
                    keepalive: true
                });
            } catch (e) { /* fail silent */ }
        }

        function render(ad) {
            if (!ad || !ad.image_url) { collapse(); return; }
            var rel = ['noopener'];
            if (ad.nofollow) rel.push('nofollow');
            rel.push('sponsored');
            var tgt = ad.new_tab ? ' target="_blank"' : '';
            el.innerHTML =
                '<a href="' + esc(ad.url || '#') + '" rel="' + rel.join(' ') + '"' + tgt + '>' +
                    '<img src="' + esc(ad.image_url) + '" alt="' + esc(ad.title || '') + '" width="970" height="90" loading="lazy" />' +
                '</a>';
            // Reveal on the next frame so the opacity transition runs (gentle fade, no jump).
            requestAnimationFrame(function () { el.classList.add('pubexa-leader--in'); });
            var link = el.querySelector('a');
            if (link) link.addEventListener('click', function () { track(ad, 'click'); });
            track(ad, 'impression');
        }

        fetch(SERVER, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                site_id: SID,
                mode: 'desktop_leaderboard',
                page: {
                    url: location.href,
                    title: document.title,
                    language: (document.documentElement.getAttribute('lang') || navigator.language || '').slice(0, 10),
                    categories: [],
                    tags: [],
                    headings: (window.pubexaHeadings ? window.pubexaHeadings() : [])
                },
                device: {
                    type: 'desktop',
                    viewport_width: window.innerWidth,
                    viewport_height: window.innerHeight,
                    user_agent: navigator.userAgent
                },
                placement: {
                    container_width: el.offsetWidth || null,
                    container_height: el.offsetHeight || null
                },
                geo: { permission: 'none', source: 'none' }
            }),
            keepalive: true
        })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
            if (!data || !Array.isArray(data.ads) || data.ads.length === 0) { collapse(); return; }
            var a = data.ads[0];
            render({
                delivery_id: a.delivery_id,
                image_url: a.image_url || '',
                title: a.title || '',
                url: a.click_url || '#',
                new_tab: !!a.new_tab,
                nofollow: !!a.nofollow
            });
        })
        .catch(function () { collapse(); });
    }

    function go() {
        var els = document.querySelectorAll('.pubexa-leader');
        for (var i = 0; i < els.length; i++) boot(els[i]);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go);
    else go();
})();
