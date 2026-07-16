/* PubExa admin — help "?" tooltips (shared across settings pages). */
/* Help "?" tooltips — popup is position:fixed and placed by JS relative to the icon,
       so it floats above everything (escapes the panel's overflow:hidden). Hover on
       desktop, tap on touch, Esc / outside-click to close. */
    (function(){
        var active=null;
        function place(tip){
            var pop=tip.querySelector('.ff-tip-pop'); if(!pop) return;
            var r=tip.getBoundingClientRect();
            var pw=pop.offsetWidth, ph=pop.offsetHeight, m=10, pad=8;
            var top=r.top-ph-m;                    // prefer above the icon
            if(top<pad) top=r.bottom+m;            // not enough room → below
            var left=r.left+r.width/2-pw/2;        // center on the icon
            if(left<pad) left=pad;
            if(left+pw>window.innerWidth-pad) left=window.innerWidth-pw-pad;
            pop.style.top=Math.round(top)+'px';
            pop.style.left=Math.round(left)+'px';
        }
        function closeAll(except){
            var open=document.querySelectorAll('.ff-tip.is-open');
            for(var i=0;i<open.length;i++){ if(open[i]!==except) open[i].classList.remove('is-open'); }
        }
        document.addEventListener('mouseover',function(e){
            var tip=e.target.closest?e.target.closest('.ff-tip'):null;
            if(tip){ active=tip; place(tip); }
        });
        document.addEventListener('mouseout',function(e){
            var tip=e.target.closest?e.target.closest('.ff-tip'):null;
            if(tip&&tip===active&&!tip.classList.contains('is-open')) active=null;
        });
        document.addEventListener('focusin',function(e){
            var tip=e.target.closest?e.target.closest('.ff-tip'):null;
            if(tip){ active=tip; place(tip); }
        });
        document.addEventListener('click',function(e){
            var tip=e.target.closest?e.target.closest('.ff-tip'):null;
            if(tip){
                e.preventDefault(); e.stopPropagation();
                var was=tip.classList.contains('is-open');
                closeAll(tip);
                if(!was){ active=tip; place(tip); tip.classList.add('is-open'); }
                else active=null;
                return;
            }
            closeAll(null);
        });
        document.addEventListener('keydown',function(e){
            if(e.key==='Escape'){ closeAll(null); return; }
            var t=e.target;
            if(t&&t.classList&&t.classList.contains('ff-tip')&&(e.key==='Enter'||e.key===' ')){
                e.preventDefault();
                var was=t.classList.contains('is-open');
                closeAll(t);
                if(!was){ active=t; place(t); t.classList.add('is-open'); }
            }
        });
        // keep an open/hovered popup aligned if the page scrolls or resizes
        function reflow(){ if(active) place(active); }
        window.addEventListener('scroll', reflow, true);
        window.addEventListener('resize', reflow);
    })();
