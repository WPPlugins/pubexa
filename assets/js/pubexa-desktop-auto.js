/* PubExa — desktop auto-insert: moves the pre-rendered hidden card slots from the
   footer into the article body at the publisher's chosen positions.
   Config arrives in window.PubExaDesktopAuto ({prefer_sc}). */
(function () {
    'use strict';
    var CFG = window.PubExaDesktopAuto || {};
    var PREFER_SC = CFG.prefer_sc ? 1 : 0;

    function go() {
        var slots = document.querySelectorAll('.pubexa-di-slot');
        if (!slots.length) return;

        // If a manual desktop ad is already on the page and shortcode is preferred, stand down.
        if (PREFER_SC && document.querySelector('.pubexa-desktop')) {
            for (var q = 0; q < slots.length; q++) { slots[q].parentNode.removeChild(slots[q]); }
            return;
        }

        // Anchor to the real content paragraphs in document order, skipping site chrome
        // and any existing PubExa units.
        var all = document.querySelectorAll('p'), paras = [];
        for (var i = 0; i < all.length; i++) {
            var p = all[i];
            if ((p.textContent || '').replace(/\s+/g, ' ').trim().length < 15) continue;
            if (p.closest('header,nav,footer,aside,[role=navigation],[role=contentinfo],[role=banner],.pubexa-row,.pubexa-di-slot')) continue;
            paras.push(p);
        }
        if (!paras.length) return;

        function place(slot) {
            var pos = slot.getAttribute('data-pos'), anchor, after = true;
            if (pos === 'before') { anchor = paras[0]; after = false; }
            else if (pos === 'after') { anchor = paras[paras.length - 1]; after = true; }
            else { anchor = (paras.length >= 2 ? paras[1] : paras[paras.length - 1]); after = true; }
            if (after) anchor.parentNode.insertBefore(slot, anchor.nextSibling);
            else anchor.parentNode.insertBefore(slot, anchor);
            slot.style.display = '';
        }

        for (var s = 0; s < slots.length; s++) { place(slots[s]); }

        // The card rows first laid out while hidden (zero width); nudge them to re-flow
        // now that they sit in the content at their real width.
        try { window.dispatchEvent(new Event('resize')); } catch (e) {}
        setTimeout(function () { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }, 450);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go);
    else go();
})();
