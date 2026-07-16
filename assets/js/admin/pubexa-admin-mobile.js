/* PubExa admin — Ad Source radio-card selection highlight. */
(function(){
'use strict';
// Highlight the selected Ad Source radio card.
    document.querySelectorAll('.ff-radio-card input[type=radio]').forEach(function(r){
        r.addEventListener('change',function(){
            document.querySelectorAll('.ff-radio-card').forEach(function(c){c.classList.remove('ff-selected');});
            r.closest('.ff-radio-card').classList.add('ff-selected');
        });
    });
})();
