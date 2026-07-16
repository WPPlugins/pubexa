/* PubExa admin — deactivation feedback modal.
   Config arrives in window.PubExaDeactivate ({nonce, ajax}).

   The modal markup is printed on the admin_footer-plugins.php hook, which WordPress
   fires AFTER admin_print_footer_scripts — i.e. after this enqueued file runs. So all
   DOM wiring is deferred to DOMContentLoaded, by which point the markup exists. */
(function(){
    'use strict';

    function boot(){

        var ov=document.getElementById('ffd-overlay'),
            s1=document.getElementById('ffd-s1'),
            s2=document.getElementById('ffd-s2'),
            sp=document.getElementById('ffd-spin'),
            warn=document.getElementById('ffd-warn'),
            next=document.getElementById('ffd-next'),
            labels=[document.getElementById('ffd-l1'),document.getElementById('ffd-l2'),document.getElementById('ffd-l3')],
            radios=document.querySelectorAll('input[name="ffd_c"]'),
            deactHref=null,
            CFG=(window.PubExaDeactivate||{}),
            NONCE=CFG.nonce||'',
            AJAX=CFG.ajax||'';

        // The modal markup must be on the page. If it is not (unexpected hook order,
        // another plugin removing it), leave the native Deactivate link untouched
        // rather than throwing and breaking the Plugins screen.
        if(!ov||!s1||!s2||!sp||!warn||!next)return;
    
        // ── תפוס את קישור Deactivate של PubExa ──
        function hook(){
            var row=document.querySelector('tr[data-slug="pubexa"]')||
                    document.querySelector('tr[data-plugin="pubexa/pubexa.php"]');
            if(!row)return;
            row.querySelectorAll('a').forEach(function(a){
                if(a.dataset.ffdH)return;
                var t=(a.textContent||'').trim().toLowerCase();
                var h=a.href||'';
                if(t==='deactivate'||h.indexOf('action=deactivate')>-1){
                    a.dataset.ffdH='1';
                    deactHref=h; // שמור href של WP (עם nonce אמיתי)
                    a.addEventListener('click',function(e){
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        open_();
                    },true);
                }
            });
        }
        hook();
        new MutationObserver(hook).observe(document.body,{childList:true,subtree:true});
    
        function open_(){
            ov.style.display='flex';
            s1.style.display='block';s2.style.display='none';sp.style.display='none';
            radios.forEach(function(r){r.checked=false;});
            labels.forEach(function(l){l.className=l.className.replace(/\s*ffd-sel[-\w]*/g,'');});
            warn.style.display='none';next.disabled=true;
            document.getElementById('ffd-box').focus();
        }
        function close_(){ov.style.display='none';}
    
        document.getElementById('ffd-close').onclick=close_;
        document.getElementById('ffd-cancel').onclick=close_;
        ov.addEventListener('click',function(e){if(e.target===ov)close_();});
        document.addEventListener('keydown',function(e){if(e.key==='Escape'&&ov.style.display==='flex')close_();});
    
        function val(){var c=document.querySelector('input[name="ffd_c"]:checked');return c?c.value:'';}
        function sync(){
            var v=val();
            labels[0].classList.toggle('ffd-sel',v==='temp');
            labels[1].classList.toggle('ffd-sel',v==='remove_keep');
            labels[2].classList.toggle('ffd-sel',v==='remove_delete');
            labels[2].classList.toggle('ffd-sel-d',v==='remove_delete');
            warn.style.display=(v==='remove_delete')?'block':'none';
            next.disabled=(v==='');
        }
        radios.forEach(function(r){r.addEventListener('change',sync);});
        labels.forEach(function(l,i){l.addEventListener('click',function(){radios[i].checked=true;sync();});});
    
        document.getElementById('ffd-next').onclick=function(){
            var v=val();if(!v)return;
            if(v==='remove_delete'){s1.style.display='none';s2.style.display='block';}
            else go(v,'','');
        };
        // ── שלב 2: inline textarea מתחת לאפשרות שנבחרה ──
        var confirmBtn = document.getElementById('ffd-confirm');
        var catRadios  = document.querySelectorAll('input[name="ffd_cat"]');
    
        function syncCats() {
            var checked = document.querySelector('input[name="ffd_cat"]:checked');
            // עבור על כל 4 ה-wraps
            for (var i = 1; i <= 4; i++) {
                var wrap = document.getElementById('ffd-cw-' + i);
                var lbl  = document.getElementById('ffd-cat-' + i);
                var it   = document.getElementById('ffd-it-' + i);
                var rb   = document.getElementById('ffd-rc' + i);
                if (!wrap || !lbl || !it || !rb) continue;
                var isActive = checked && checked === rb;
                // label styling
                lbl.classList.toggle('ffd-cat-sel', isActive);
                // wrap styling — מרחק מוגדל לאפשרות הפעילה
                wrap.classList.toggle('ffd-cw-active', isActive);
                // הצג/הסתר inline textarea
                it.style.display = isActive ? 'block' : 'none';
                if (isActive) {
                    // focus ה-textarea
                    var ta = it.querySelector('textarea');
                    if (ta) setTimeout(function(t){ t.focus(); }, 50, ta);
                }
            }
            // כפתור confirm פעיל רק אחרי בחירה (טקסט אופציונלי)
            confirmBtn.disabled = !checked;
        }
    
        catRadios.forEach(function(r) {
            r.addEventListener('change', syncCats);
        });
        // לחיצה על label — מפעיל radio ו-sync
        for (var ci = 1; ci <= 4; ci++) {
            (function(i) {
                var lbl = document.getElementById('ffd-cat-' + i);
                var rb  = document.getElementById('ffd-rc' + i);
                if (lbl && rb) {
                    lbl.addEventListener('click', function(e) {
                        // מנע double-trigger אם לחצו על ה-input עצמו
                        if (e.target === rb) return;
                        rb.checked = true;
                        syncCats();
                    });
                }
            })(ci);
        }
    
        document.getElementById('ffd-skip').onclick = function() {
            go('remove_delete', '', '');
        };
        document.getElementById('ffd-confirm').onclick = function() {
            var cat = (document.querySelector('input[name="ffd_cat"]:checked') || {}).value || '';
            // קרא את ה-textarea של האפשרות הפעילה
            var activeTa = document.querySelector('.ffd-inline-txt[style*="block"] textarea') ||
                           document.querySelector('.ffd-cat-ta[data-cat="' + cat + '"]');
            var txt = activeTa ? activeTa.value.trim() : '';
            go('remove_delete', cat, txt);
        };
    
        function go(choice,cat,reason){
            s1.style.display='none';s2.style.display='none';sp.style.display='block';
            var fd=new FormData();
            fd.append('action','pubexa_deact_save');
            fd.append('nonce',NONCE);
            fd.append('choice',choice);
            fd.append('reason_category',cat||'');
            fd.append('reason',reason||'');
            var done=false;
            function proceed(){if(!done){done=true;window.location.href=deactHref;}}
            fetch(AJAX,{method:'POST',body:fd,keepalive:true})
                .then(function(){proceed();}).catch(function(){proceed();});
            setTimeout(proceed,4000);
        }
        
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
