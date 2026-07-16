/* PubExa admin — Desktop settings page interactions. */
// Radio-card highlight.
    document.querySelectorAll('.ff-radio-card input[type=radio]').forEach(function(r){
        r.addEventListener('change',function(){
            var grid = r.closest('.ff-radio-grid');
            if (!grid) return;
            grid.querySelectorAll('.ff-radio-card').forEach(function(c){c.classList.remove('ff-selected');});
            r.closest('.ff-radio-card').classList.add('ff-selected');
        });
    });

    // Live toggle of "Automatic insertion position" checkboxes based on the
    // current Desktop placement radio selection. No save, no reload needed.
    // Uses delegation on document so it survives DOM quirks and timing issues.
    (function(){
        function apply(){
            var val = '';
            var radios = document.querySelectorAll('input[name="pubexa_desktop_placement"]');
            for (var i = 0; i < radios.length; i++) {
                if (radios[i].checked) { val = radios[i].value; break; }
            }
            var isAuto = (val === 'auto_only' || val === 'shortcode_and_auto');
            var checks = document.querySelectorAll('input[name^="pubexa_desktop_auto_pos_"]');
            for (var j = 0; j < checks.length; j++) {
                checks[j].disabled = !isAuto;
            }
            var hint = document.getElementById('ff-auto-pos-disabled-hint');
            if (hint) hint.style.display = isAuto ? 'none' : '';
        }
        function maybeApply(e){
            var t = e && e.target ? e.target : null;
            if (!t) return;
            if (t.name === 'pubexa_desktop_placement') { apply(); return; }
            // Radio-card label click — re-check on a microtask after the radio's
            // checked state has been updated by the browser.
            if (t.closest && t.closest('.ff-radio-card')) {
                setTimeout(apply, 0);
            }
        }
        document.addEventListener('change', maybeApply, true);
        document.addEventListener('click',  maybeApply, true);
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', apply);
        } else {
            apply();
        }
    })();
