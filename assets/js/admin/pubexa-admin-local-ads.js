/* PubExa admin — Local Ads page.
   Config arrives in window.PubExaLocalAds (i18n strings).
   NOTE: pubexaTabPreview / pubexaToggleType / pubexaBulkConfirmLB are declared at
   file scope on purpose — inline handlers in the page markup call them globally. */
var PUBEXA_LA = window.PubExaLocalAds || {};

			function pubexaTabPreview(){
				var t=document.getElementById('la_title'), d=document.getElementById('la_text');
				var pt=document.getElementById('la_pv_title'), pd=document.getElementById('la_pv_desc');
				if(pt) pt.textContent=(t&&t.value)||PUBEXA_LA.your_headline;
				if(pd) pd.textContent=(d&&d.value)||'';
			}
			pubexaTabPreview();
			

	function pubexaToggleType(t){
		document.querySelectorAll('.pubexa-row-text').forEach(function(r){r.style.display=(t==='image')?'none':'';});
		var ir=document.querySelector('.pubexa-row-image'); if(ir)ir.style.display=(t==='image')?'':'none';
		var ti=document.getElementById('la_title'), im=document.getElementById('la_image');
		if(ti)ti.required=(t!=='image'); if(im)im.required=(t==='image');
	}
	(function(){
		var cur=document.querySelector('input[name="ad_type"]:checked');
		pubexaToggleType(cur?cur.value:'text');
		var btn=document.getElementById('la_image_btn');
		if(btn){btn.addEventListener('click',function(e){e.preventDefault();if(!(window.wp&&wp.media)){alert('Media library is still loading, try again in a moment.');return;}var f=wp.media({title:'Select banner image',button:{text:'Use this image'},multiple:false,library:{type:'image'}});f.on('select',function(){var a=f.state().get('selection').first().toJSON();document.getElementById('la_image').value=a.url;document.getElementById('la_image_prev').innerHTML='<img src="'+a.url+'" style="max-width:320px;height:auto;border:1px solid #ddd;border-radius:6px;"/>';});f.open();});}
	})();
	

	(function(){
		var sa=document.getElementById('lb_select_all');
		if(sa){sa.addEventListener('change',function(){var c=this.checked;document.querySelectorAll('.lb_bulk_cb').forEach(function(cb){cb.checked=c;});});}
	})();
	function pubexaBulkConfirmLB(form){
		var act=(form.bulk_action&&form.bulk_action.value)||'';
		var n=form.querySelectorAll('input[name="bulk_ids[]"]:checked').length;
		if(!act){alert(PUBEXA_LA.pick_action);return false;}
		if(!n){alert(PUBEXA_LA.pick_one_ad);return false;}
		if(act==='delete')return confirm(PUBEXA_LA.confirm_delete_ads);
		return true;
	}
	
