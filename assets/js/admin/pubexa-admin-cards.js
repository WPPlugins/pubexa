/* PubExa admin — Cards page.
   Config arrives in window.PubExaCardsAdmin (i18n strings + OG-fetch nonce).
   NOTE: pubexaCardPreview / pubexaBulkConfirm are declared at file scope on purpose —
   inline handlers in the page markup call them globally. */
var PUBEXA_PC = window.PubExaCardsAdmin || {};

	function pubexaCardPreview(){
		var img=document.getElementById('pc_pv_img');
		var t=document.getElementById('pc_pv_title');
		var d=document.getElementById('pc_pv_text');
		var iv=(document.getElementById('pc_image')||{}).value||'';
		var tv=(document.getElementById('pc_title')||{}).value||'';
		var dv=(document.getElementById('pc_text')||{}).value||'';
		if(img){ if(iv){img.src=iv;img.style.display='block';} else {img.removeAttribute('src');img.style.display='none';} }
		if(t) t.textContent=tv||PUBEXA_PC.your_card_title;
		if(d) d.textContent=dv;
	}
	function pubexaBulkConfirm(form){
		var act=(form.bulk_action && form.bulk_action.value) || '';
		var n=form.querySelectorAll('input[name="bulk_ids[]"]:checked').length;
		if(!act){alert(PUBEXA_PC.pick_action);return false;}
		if(!n){alert(PUBEXA_PC.pick_one_item);return false;}
		if(act==='delete')return confirm(PUBEXA_PC.confirm_delete_items);
		return true;
	}
	(function(){
		var sa=document.getElementById('pc_select_all');
		if(sa){sa.addEventListener('change',function(){var c=this.checked;document.querySelectorAll('.pc_bulk_cb').forEach(function(cb){cb.checked=c;});});}
	})();
	(function(){
		var btn=document.getElementById('pc_image_btn');
		if(!btn)return;
		btn.addEventListener('click',function(e){
			e.preventDefault();
			if(!(window.wp&&wp.media)){alert('Media library is still loading, try again in a moment.');return;}
			var f=wp.media({title:'Select card image',button:{text:'Use this image'},multiple:false,library:{type:'image'}});
			f.on('select',function(){
				var a=f.state().get('selection').first().toJSON();
				document.getElementById('pc_image').value=a.url;
				pubexaCardPreview();
			});
			f.open();
		});
	})();
	(function(){
		var btn=document.getElementById('pc_fetch_btn');
		if(!btn)return;
		var NONCE=(PUBEXA_PC.og_nonce||'');
		btn.addEventListener('click',function(){
			var url=(document.getElementById('pc_fetch_url').value||'').trim();
			var st=document.getElementById('pc_fetch_status');
			if(!url){st.style.color='#b32d2e';st.textContent=PUBEXA_PC.paste_link;return;}
			st.style.color='#666';st.textContent=PUBEXA_PC.fetching;btn.disabled=true;
			var body='action=pubexa_card_fetch_og&nonce='+encodeURIComponent(NONCE)+'&url='+encodeURIComponent(url);
			fetch(ajaxurl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body,credentials:'same-origin'})
			.then(function(r){return r.json();})
			.then(function(j){
				btn.disabled=false;
				if(!j||!j.success){st.style.color='#b32d2e';st.textContent=(j&&j.data&&j.data.message)||PUBEXA_PC.fetch_failed;return;}
				var d=j.data;
				if(d.title){document.getElementById('pc_title').value=d.title;}
				if(d.description){document.getElementById('pc_text').value=d.description;}
				if(d.url){document.getElementById('pc_url').value=d.url;}
				if(d.image_url){document.getElementById('pc_image').value=d.image_url;}
				pubexaCardPreview();
				st.style.color='#2a7a2a';st.textContent=d.self_hosted?PUBEXA_PC.loaded_saved:PUBEXA_PC.loaded;
			})
			.catch(function(){btn.disabled=false;st.style.color='#b32d2e';st.textContent=PUBEXA_PC.net_error;});
		});
	})();
	pubexaCardPreview();
	
