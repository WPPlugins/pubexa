/* PubExa — top (scroll-in) mobile ad tabs.
   Config arrives in window.PubExaTabs via wp_add_inline_script. */
(function () {
    'use strict';
    var CFG = window.PubExaTabs || {};
    var ADS            = (CFG.ads || []).slice();
    var SERVE_CLIENT   = !!CFG.serve_client;
    var IS_HYBRID      = !!CFG.is_hybrid;
    var EMBEDDED_LOCAL = ADS.slice();
    var GAP            = parseInt(CFG.gap, 10) || 300;
    var ANIM           = CFG.anim || '';
    var HEADER_OFFSET  = parseInt(CFG.header_offset, 10) || 0;
    var DIR            = CFG.dir || 'ltr';
    var COLORS         = CFG.colors || [];
    var TRACK          = CFG.track || '';
    var AJAX           = CFG.ajax || '';
    var NONCE          = CFG.nonce || '';
    var SID            = CFG.sid || '';
    var PURL           = CFG.purl || '';
    var VIP            = CFG.vip || '';

    var tabs = [], dismissed = {}, impressions = {}, tabH = 80;

    /* Android fix: Visual Viewport API gives correct height when URL bar hides/shows */
    function recalcH() {
        tabH = 100; /* fixed tab height: matches the 320x100 banner format */
        document.documentElement.style.setProperty('--fl-h', tabH + 'px');
        document.documentElement.style.setProperty('--fl-top', HEADER_OFFSET + 'px');
    }

    function getTx(p) {
        var ip = 1 - p;
        if (ANIM === 'slide_down')        return 'translateY(' + (-tabH * ip).toFixed(1) + 'px)';
        if (ANIM === 'slide_left')        return 'translateX(' + (-100 * ip).toFixed(1) + '%)';
        if (ANIM === 'slide_right')       return 'translateX(' + (100 * ip).toFixed(1) + '%)';
        if (ANIM === 'diagonal_left')     return 'translate(' + (-100 * ip).toFixed(1) + '%,' + (-tabH * ip).toFixed(1) + 'px)';
        if (ANIM === 'diagonal_right')    return 'translate(' + (100 * ip).toFixed(1) + '%,' + (-tabH * ip).toFixed(1) + 'px)';
        if (ANIM === 'diagonal_up_left')  return 'translate(' + (-100 * ip).toFixed(1) + '%,' + (tabH * ip).toFixed(1) + 'px)';
        if (ANIM === 'diagonal_up_right') return 'translate(' + (100 * ip).toFixed(1) + '%,' + (tabH * ip).toFixed(1) + 'px)';
        return 'translateY(' + (-tabH * ip).toFixed(1) + 'px)';
    }

    function getHide() {
        if (ANIM === 'slide_down')        return 'translateY(-100%)';
        if (ANIM === 'slide_left')        return 'translateX(-100%)';
        if (ANIM === 'slide_right')       return 'translateX(100%)';
        if (ANIM === 'diagonal_left')     return 'translate(-100%,-100%)';
        if (ANIM === 'diagonal_right')    return 'translate(100%,-100%)';
        if (ANIM === 'diagonal_up_left')  return 'translate(-100%,' + tabH + 'px)';
        if (ANIM === 'diagonal_up_right') return 'translate(100%,' + tabH + 'px)';
        return 'translateY(-100%)';
    }

    function onScroll() {
        var sy = window.scrollY || window.pageYOffset;
        for (var i = 0; i < ADS.length; i++) {
            var ad = ADS[i], el = tabs[i]; if (!el) continue;
            if (dismissed[ad.id]) { el.style.opacity = '0'; el.style.transform = getHide(); continue; }
            var s = i * GAP, e = s + GAP, p = sy <= s ? 0 : sy >= e ? 1 : (sy - s) / GAP;
            if (p === 0) { el.style.opacity = '0'; el.style.transform = getHide(); continue; }
            el.style.opacity = Math.min(1, p * 3).toFixed(2);
            el.style.transform = getTx(p);
            if (p >= 1 && !impressions[ad.id]) { impressions[ad.id] = true; track(ad.id, 'impression', ad.is_local); }
        }
        maybeExtend(sy);
    }

    function makeTab(ad, idx) {
        var el = document.createElement('a');
        el.className = 'pubexa-tab'; el.href = ad.url;
        if (ad.new_tab) el.target = '_blank';
        var rel = ['noopener']; if (ad.nofollow) rel.push('nofollow'); rel.push('sponsored');
        el.rel = rel.join(' ');
        el.setAttribute('aria-label', ad.title);
        el.style.zIndex = 999990 + idx;
        el.style.backgroundColor = COLORS[idx % COLORS.length];
        el.style.opacity = '0'; el.style.transform = getHide(); el.style.direction = DIR;
        var _c = (ad.type === 'image' && ad.image_url)
            ? ('<img class="pubexa-tab__img" src="' + esc(ad.image_url) + '" alt="' + esc(ad.title || '') + '" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;z-index:0;">')
            : ('<span class="pubexa-tab__text"><span class="pubexa-tab__title">' + esc(trunc(ad.title, 50)) + '</span><span class="pubexa-tab__desc">' + esc(trunc(ad.description, 160)) + '</span></span>');
        if (ad.type === 'image' && ad.image_url) { el.style.backgroundColor = '#ffffff'; el.style.padding = '0'; }
        el.innerHTML = _c + '<span class="pubexa-tab__close" role="button" aria-label="Close" tabindex="0">&#x2715;</span>';
        var btn = el.querySelector('.pubexa-tab__close');
        if (ad.type === 'image' && ad.image_url) {
            btn.style.position = 'absolute'; btn.style.top = '6px'; btn.style.right = '8px';
            btn.style.margin = '0'; btn.style.zIndex = '3'; btn.style.background = 'rgba(255,255,255,.85)';
        }
        btn.addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            dismissed[ad.id] = true; el.style.opacity = '0';
            track(ad.id, 'dismiss', ad.is_local);
        });
        btn.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); btn.click(); }
        });
        el.addEventListener('click', function (e) {
            if (e.target === btn || btn.contains(e.target)) return;
            track(ad.id, 'click', ad.is_local);
        });
        document.body.appendChild(el);
        return el;
    }

    function track(adId, ev, isLocal) {
        if (isLocal) {
            var fd = new FormData();
            fd.append('action', 'pubexa_local_track');
            fd.append('nonce', NONCE);
            fd.append('ad_id', adId);
            fd.append('event', ev);
            fd.append('page_url', PURL);
            try { fetch(AJAX, { method: 'POST', body: fd, keepalive: true }); } catch (e) {}
            return;
        }
        if (!TRACK || !adId) return;
        var p = {
            delivery_id: adId, event: ev, mode: 'mobile_tabs',
            visitor_id: (window.pubexaVid ? window.pubexaVid() : ''),
            owner: (window.pubexaOwner ? 1 : 0),
            site_host: (window.pubexaHost || ''),
            page_url: PURL,
            device: { type: 'mobile', viewport_width: window.innerWidth, viewport_height: window.innerHeight },
            placement: { container_width: null, container_height: null },
            occurred_at: new Date().toISOString()
        };
        try { fetch(TRACK, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(p), keepalive: true }); } catch (e) {}
    }

    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); }
    function trunc(s, n) { s = String(s); return s.length > n ? s.substring(0, n) + '…' : s; }

    /* More tabs as the reader keeps scrolling: when the last few tabs are near,
       fetch the next network batch; when there is none, repeat earlier ads so the
       strip keeps going to the end of the page. A repeated ad is never counted
       again (one impression per ad per page view). */
    var MAX_TABS = 200, LOOKAHEAD = 3, consumed = 1, extending = false, done = false, pool = [], seen = {}, recycleAt = 0;

    function append(list) {
        for (var j = 0; j < list.length && ADS.length < MAX_TABS; j++) {
            var ad = list[j]; if (!ad) continue;
            if (!seen[ad.id]) { seen[ad.id] = true; pool.push(ad); }
            ADS.push(ad); tabs.push(makeTab(ad, ADS.length - 1));
        }
    }

    function recycle() {
        var live = pool.filter(function (a) { return !dismissed[a.id]; });
        if (!live.length) return false;
        var add = [];
        for (var j = 0; j < 10; j++) add.push(live[(recycleAt + j) % live.length]);
        recycleAt += 10;
        append(add);
        return true;
    }

    function maybeExtend(sy) {
        if (done || extending || !ADS.length || ADS.length >= MAX_TABS) return;
        if (sy < (ADS.length - LOOKAHEAD) * GAP) return;
        extending = true;
        var api = window.__pubexaTabs;
        if (SERVE_CLIENT && api && api.batch) {
            api.batch(consumed).then(function (raw) {
                var net = (raw && raw.length) ? api.map(raw) : [];
                if (raw) consumed++;
                if (net.length) {
                    var add = IS_HYBRID ? api.interleave(EMBEDDED_LOCAL, net) : net;
                    append(add);
                } else if (!recycle()) {
                    done = true;
                }
                extending = false;
                onScroll();
            }, function () { if (!recycle()) done = true; extending = false; });
        } else {
            if (!recycle()) done = true;
            extending = false;
        }
    }

    function init() {
        ADS.forEach(function (ad, i) { tabs.push(makeTab(ad, i)); if (!seen[ad.id]) { seen[ad.id] = true; pool.push(ad); } });
        recalcH();
        /* Visual Viewport API for Android Chrome */
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', recalcH);
            window.visualViewport.addEventListener('scroll', recalcH);
        } else {
            window.addEventListener('resize', recalcH, { passive: true });
        }
        window.addEventListener('orientationchange', function () { setTimeout(recalcH, 350); });
        window.addEventListener('scroll', onScroll, { passive: true });
        requestAnimationFrame(function () { onScroll(); });
    }

    function start(fn) { document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fn) : fn(); }

    if (SERVE_CLIENT && window.__pubexaTabs) {
        start(function () {
            window.__pubexaTabs.serve().then(function (raw) {
                var net = window.__pubexaTabs.map(raw);
                ADS = IS_HYBRID ? window.__pubexaTabs.interleave(EMBEDDED_LOCAL, net) : net;
                if (!ADS.length) return;
                init();
            });
        });
    } else {
        start(init);
    }
})();
