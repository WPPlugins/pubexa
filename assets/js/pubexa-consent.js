/* PubExa — cookie consent bar behaviour. */
(function () {
    'use strict';
    function boot() {
        var bar = document.getElementById('pubexa-cookie-bar');
        if (!bar) return;
        var ok = false;
        try { ok = document.cookie.indexOf('pubexa_cookie_ok=1') > -1; } catch (e) {}
        if (!ok) bar.style.display = 'block';
        var b = document.getElementById('pubexa-cookie-ok');
        if (b) {
            b.addEventListener('click', function () {
                try { document.cookie = 'pubexa_cookie_ok=1; path=/; max-age=15552000; SameSite=Lax'; } catch (e) {}
                bar.style.display = 'none';
            });
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
