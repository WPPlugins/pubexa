/* PubExa — native content/ad card row + column.
   Shared config arrives in window.PubExaCards ({server, track, sid, ajax, cards_mode, local}).
   Per-instance config is read from data- attributes on each .pubexa-row element.
   Initialises every .pubexa-row on the page (including slots injected by the
   desktop auto-insert module, which are already in the DOM when this runs). */
(function () {
    'use strict';
    var CFG = window.PubExaCards || {};
    var SERVER     = CFG.server || '';
    var TRACK      = CFG.track || '';
    var SID        = CFG.sid || '';
    var AJAX       = CFG.ajax || '';
    var CARDS_MODE = CFG.cards_mode || 'external';
    var LOCAL      = CFG.local || [];

    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); }
    function host(u) { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return ''; } }
    function shuffle(a) { a = a.slice(); for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } return a; }

    function boot(root) {
        if (!root || root.__pubexaCardsDone) return;
        root.__pubexaCardsDone = true;

        var N    = parseInt(root.getAttribute('data-count'), 10) || 3;
        var MODE = root.getAttribute('data-mode') === 'column' ? 'column' : 'row';

        function track(ad, event) {
            if (!ad) return;
            if (ad.is_local) {
                if (!ad.local_id || !AJAX) return;
                try {
                    fetch(AJAX, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=pubexa_local_track&ad_id=' + encodeURIComponent(ad.local_id) + '&event=' + encodeURIComponent(event) + '&page_url=' + encodeURIComponent(location.href),
                        keepalive: true
                    });
                } catch (e) {}
                return;
            }
            if (!ad.delivery_id || !TRACK) return;
            try {
                fetch(TRACK, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        delivery_id: ad.delivery_id, event: event, mode: 'cardrow',
                        visitor_id: (window.pubexaVid ? window.pubexaVid() : ''),
                        owner: (window.pubexaOwner ? 1 : 0),
                        site_host: (window.pubexaHost || ''),
                        page_url: location.href,
                        device: { type: 'auto', viewport_width: window.innerWidth, viewport_height: window.innerHeight },
                        placement: { container_width: root.offsetWidth || null, container_height: null },
                        occurred_at: new Date().toISOString()
                    }),
                    keepalive: true
                });
            } catch (e) {}
        }

        function card(ad) {
            var rel = ['noopener']; if (ad.nofollow) rel.push('nofollow'); rel.push('sponsored');
            var tgt = ad.new_tab ? ' target="_blank"' : '';
            var img = (ad.type === 'image' && ad.image_url)
                ? '<span class="pubexa-row__imgwrap"><img src="' + esc(ad.image_url) + '" alt="' + esc(ad.title || '') + '" loading="lazy"></span>'
                : '<span class="pubexa-row__imgwrap"></span>';
            var src = host(ad.url || '');
            return '<a class="pubexa-row__card" href="' + esc(ad.url || '#') + '" rel="' + rel.join(' ') + '"' + tgt + ' data-did="' + esc(ad.delivery_id || '') + '">' +
                img +
                '<span class="pubexa-row__body">' +
                    '<span class="pubexa-row__title">' + esc(ad.title || '') + '</span>' +
                    (ad.description ? '<span class="pubexa-row__desc">' + esc(ad.description) + '</span>' : '') +
                    (src ? '<span class="pubexa-row__src" style="display:block;">' + esc(src) + '</span>' : '') +
                '</span>' +
            '</a>';
        }

        /* Aspect ratio for a card. Server sends format (card=16:9, card_square=1:1,
           leaderboard=970x90, mobile_tab=320x100) and, for the fixed banners, real
           image_width/image_height. Local publisher cards send neither. We start from
           this hint (prevents layout shift), then correct to the image's TRUE natural
           ratio once it loads — so nothing is ever cropped, whatever the source. */
        function arOf(ad) {
            var w = +ad.image_width || 0, h = +ad.image_height || 0;
            if (w > 0 && h > 0) return w / h;
            var f = String(ad.format || '');
            if (f === 'card_square') return 1;
            if (f === 'card') return 16 / 9;
            if (f === 'leaderboard') return 970 / 90;
            if (f === 'mobile_tab') return 320 / 100;
            return 16 / 9;
        }

        function render(ads) {
            if (!ads || !ads.length) { root.style.display = 'none'; return; }
            ads.forEach(function (ad) { ad._ar = arOf(ad); });
            var grid = document.createElement('div');
            grid.className = 'pubexa-row__grid';
            grid.innerHTML = ads.map(card).join('');
            root.appendChild(grid);
            var cards = [].slice.call(grid.children);
            var lab = document.createElement('div');
            lab.className = 'pubexa-row__label';
            lab.textContent = 'Sponsored';
            function ensureLabel() { if (lab.parentNode !== root) root.appendChild(lab); }

            /* Correct each aspect ratio to the real image once it decodes. */
            ads.forEach(function (ad, i) {
                var el = cards[i]; if (!el) return; el.__ad = ad;
                var im = el.querySelector('img'); if (!im) return;
                var done = function () {
                    var nw = im.naturalWidth, nh = im.naturalHeight;
                    if (nw > 0 && nh > 0 && Math.abs((nw / nh) - ad._ar) > 0.01) { ad._ar = nw / nh; schedule(); }
                };
                if (im.complete && im.naturalWidth > 0) { done(); } else { im.addEventListener('load', done, { once: true }); }
            });

            var raf = 0;
            function schedule() {
                if (raf) return;
                raf = (window.requestAnimationFrame || function (f) { return setTimeout(f, 16); })(function () { raf = 0; layout(); });
            }

            /* Balanced justified layout: decide how many rows fit, spread the cards
               evenly across them (no orphans), give every row one shared height, let
               full rows fill edge-to-edge and center the shorter trailing row. */
            function layout() {
                var W = grid.clientWidth || root.clientWidth || window.innerWidth || 1024; if (W < 50) W = 1024;
                var GAP = 16, ROWGAP = 18;
                grid.style.display = 'flex'; grid.style.flexDirection = 'column'; grid.style.gap = ROWGAP + 'px';
                var ars = cards.map(function (el) { return Math.max(0.2, el.__ad._ar || 16 / 9); });

                /* One card per line at natural ratio: sidebar column AND narrow phones. */
                if (MODE === 'column' || W < 480) {
                    grid.innerHTML = '';
                    cards.forEach(function (el, i) {
                        el.style.flex = '0 0 auto'; el.style.width = '100%'; el.style.maxWidth = '100%';
                        var wrap = el.querySelector('.pubexa-row__imgwrap');
                        if (wrap) { wrap.style.height = ''; wrap.style.aspectRatio = String(ars[i]); }
                        grid.appendChild(el);
                    });
                    ensureLabel(); return;
                }

                /* ST = target width-units per row (~4 on a wide screen). A square is 1
                   unit, a 16:9 card ~1.78 units, so a row holds about 4 squares OR 2 wide
                   cards. */
                var UNIT = 270, ST = Math.max(1, Math.min(5, Math.round(W / UNIT)));

                /* Rows for one group of same-shape cards. Target cards-per-row T comes from
                   the group's own aspect (4 for squares, 2 for wide). Pick the row count
                   closest to T, preferring even splits, penalising going OVER T (so squares
                   avoid 5-per-row unless forced), and never leaving a lonely single card. */
                function bucketRows(idxs) {
                    var M = idxs.length; if (!M) return [];
                    var avg = 0; idxs.forEach(function (k) { avg += ars[k]; }); avg /= M;
                    var T = Math.max(1, Math.round(ST / avg));
                    var maxR = (M >= 4) ? Math.floor(M / 2) : 1, R = 1, best = Infinity;
                    for (var Rc = 1; Rc <= maxR; Rc++) {
                        var cpr = M / Rc, sc = Math.abs(cpr - T) - ((Rc >= 2 && M % Rc === 0) ? 0.6 : 0) + Math.max(0, cpr - T);
                        if (sc < best - 1e-9) { best = sc; R = Rc; }
                    }
                    var base = Math.floor(M / R), rem = M % R, rows = [], p = 0;
                    for (var r = 0; r < R; r++) { var sz = base + (r < rem ? 1 : 0); rows.push(idxs.slice(p, p + sz)); p += sz; }
                    return rows;
                }

                /* Keep 16:9 cards and 1:1 cards in separate rows so each format stays true
                   to its shape; wide cards come first, then squares. But if one format
                   arrives as a SINGLE lone card, fold everything into one mixed layout so it
                   joins a row instead of sitting alone — mixing shapes is fine when it saves
                   a card from standing by itself. */
                var wideIdx = [], sqIdx = [];
                cards.forEach(function (el, i) { (ars[i] >= 1.3 ? wideIdx : sqIdx).push(i); });
                var groups;
                if (wideIdx.length && sqIdx.length && (wideIdx.length === 1 || sqIdx.length === 1)) {
                    groups = bucketRows(wideIdx.concat(sqIdx));
                } else {
                    groups = [].concat(bucketRows(wideIdx), bucketRows(sqIdx));
                }

                /* Every row is justified to fill the full width at its OWN height, so two
                   rows with the same card count are never different widths, and a short
                   row (e.g. the 3 in 4+4+3) grows until it fills the row too. A height
                   ceiling stops a stray 1-2 card row from ballooning — that one centers. */
                var targetCardH = (W - (ST - 1) * GAP) / ST, capH = Math.round(targetCardH * 1.5);

                var frag = document.createDocumentFragment();
                groups.forEach(function (g) {
                    var n = g.length, sum = 0; g.forEach(function (k) { sum += ars[k]; });
                    var H = (W - (n - 1) * GAP) / sum, centered = false;
                    if (H > capH) { H = capH; centered = true; }
                    if (H < 120) H = 120;
                    H = Math.round(H);
                    var widths = g.map(function (k) { return Math.round(ars[k] * H); });
                    var rowW = widths.reduce(function (a, b) { return a + b; }, 0) + (n - 1) * GAP;
                    if (!centered) { widths[n - 1] += (W - rowW); if (widths[n - 1] < 40) widths[n - 1] = 40; }
                    var rowEl = document.createElement('div');
                    rowEl.style.display = 'flex'; rowEl.style.flexWrap = 'nowrap'; rowEl.style.gap = GAP + 'px';
                    rowEl.style.width = '100%'; rowEl.style.alignItems = 'stretch';
                    rowEl.style.justifyContent = centered ? 'center' : 'flex-start';
                    g.forEach(function (k, j) {
                        var el = cards[k];
                        el.style.flex = '0 0 auto'; el.style.width = widths[j] + 'px'; el.style.maxWidth = 'none';
                        var wrap = el.querySelector('.pubexa-row__imgwrap');
                        if (wrap) { wrap.style.aspectRatio = ''; wrap.style.height = H + 'px'; }
                        rowEl.appendChild(el);
                    });
                    frag.appendChild(rowEl);
                });
                grid.innerHTML = ''; grid.appendChild(frag);
                ensureLabel();
            }

            layout();
            window.addEventListener('resize', schedule, { passive: true });

            var seen = {};
            var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (es) {
                es.forEach(function (e) {
                    if (e.isIntersecting) {
                        var ad = e.target.__ad;
                        if (ad) { var key = ad.is_local ? ad.local_id : ad.delivery_id; if (key && !seen[key]) { seen[key] = 1; track(ad, 'impression'); } }
                        io.unobserve(e.target);
                    }
                });
            }, { threshold: .4 }) : null;
            cards.forEach(function (el) {
                el.addEventListener('click', function () { track(el.__ad, 'click'); });
                if (io) io.observe(el); else track(el.__ad, 'impression');
            });
        }

        function mapNet(a) {
            return {
                is_local: false, delivery_id: a.delivery_id, type: 'image',
                image_url: a.image_url || '', title: a.title || '', description: a.description || '',
                url: a.click_url || '#', new_tab: !!a.new_tab, nofollow: !!a.nofollow,
                format: a.format || '', image_width: +a.image_width || 0, image_height: +a.image_height || 0
            };
        }

        function fmtKey(a) {
            var f = String(a.format || '');
            if (f === 'card_square') return 'sq';
            if (f === 'card') return 'wide';
            var w = +a.image_width || +a.width || 0, h = +a.image_height || +a.height || 0;
            if (w > 0 && h > 0) return (w / h >= 1.3) ? 'wide' : 'sq';
            return 'wide';
        }

        function interleave(a, b) {
            var out = [], i = 0, j = 0;
            while (i < a.length || j < b.length) { if (i < a.length) out.push(a[i++]); if (j < b.length) out.push(b[j++]); }
            return out;
        }

        function build(netAds) {
            var locals = shuffle((LOCAL || []).filter(function (a) { return a.type === 'image' && a.image_url; }));
            var nets = (netAds || []).filter(function (a) { return a.type === 'image' && a.image_url; }).map(mapNet);
            // Group by shape, keeping the publisher's own (local) cards separate from
            // advertiser (net) cards so we can alternate them.
            var lg = { wide: [], sq: [] }, ng = { wide: [], sq: [] };
            for (var i = 0; i < locals.length; i++) { lg[fmtKey(locals[i])].push(locals[i]); }
            for (var j = 0; j < nets.length; j++) { ng[fmtKey(nets[j])].push(nets[j]); }
            // One shape per row: pick a single format for this render, rotating between the
            // two when both are available so every card in the set is the same size.
            var availW = lg.wide.length + ng.wide.length, availS = lg.sq.length + ng.sq.length, pick;
            if (availW && availS) { pick = (Math.random() < 0.5) ? 'wide' : 'sq'; }
            else { pick = availW ? 'wide' : 'sq'; }
            // Within the shape, alternate: publisher card, advertiser card, publisher, ...
            var out;
            if (CARDS_MODE === 'internal') { out = lg[pick].slice(0, N); }
            else if (CARDS_MODE === 'external') { out = ng[pick].slice(0, N); }
            else { out = interleave(lg[pick], ng[pick]).slice(0, N); }
            render(out);
        }

        if (CARDS_MODE === 'internal') { build([]); return; }

        fetch(SERVER, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                site_id: SID, mode: 'cardrow', count: N,
                visitor_id: (window.pubexaVid ? window.pubexaVid() : ''),
                owner: (window.pubexaOwner ? 1 : 0),
                site_host: (window.pubexaHost || ''),
                page: {
                    url: location.href, title: document.title,
                    language: (document.documentElement.getAttribute('lang') || navigator.language || '').slice(0, 10),
                    categories: [], tags: [],
                    headings: (window.pubexaHeadings ? window.pubexaHeadings() : [])
                },
                device: { type: 'auto', viewport_width: window.innerWidth, viewport_height: window.innerHeight, user_agent: navigator.userAgent },
                placement: { container_width: root.offsetWidth || null, container_height: null },
                geo: { permission: 'none', source: 'none' }
            }),
            keepalive: true
        })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) { build(data && Array.isArray(data.ads) ? data.ads : []); })
        .catch(function () { build([]); });
    }

    function go() {
        var els = document.querySelectorAll('.pubexa-row');
        for (var i = 0; i < els.length; i++) boot(els[i]);
    }

    window.PubExaCardsBoot = go;

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go);
    else go();
})();
