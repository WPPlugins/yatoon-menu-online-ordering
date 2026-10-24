(function($){
  'use strict';
  var cfg=window.yatoonOps;if(!cfg)return;
  var key='yatoon_kitchen_device',id;
  try{id=localStorage.getItem(key);if(!id){id=window.crypto&&crypto.randomUUID?crypto.randomUUID():'device-'+Date.now()+'-'+Math.random().toString(36).slice(2);localStorage.setItem(key,id);}}catch(e){id='device-'+Date.now()+'-'+Math.random().toString(36).slice(2);}
  var sending=false,lastBeat=0,refreshing=false;
  function beat(event,result){
    if(!navigator.onLine||sending||!result||!Array.isArray(result.orders)||!result.server_time||Date.now()-lastBeat<15000)return;
    sending=true;
    $.ajax({url:cfg.url,type:'POST',timeout:10000,data:{action:'yatoon_device_heartbeat',nonce:cfg.nonce,device_id:id,device_name:document.title.slice(0,80),order_poll:1}})
      .done(function(res){
        if(!res||!res.success)return;
        lastBeat=Date.now();
        var $label=$('#yatoon-receiver-id');
        if(!$label.length)$label=$('<span id="yatoon-receiver-id" class="yatoon-receiver-id">').appendTo('.yatoon-connection-bar');
        $label.text((cfg.deviceLabel||'Receiving device')+': '+String(res.data.device_key||'').slice(0,8));
      })
      .fail(function(xhr){
        if(xhr.status!==403||refreshing)return;
        refreshing=true;
        $.ajax({url:cfg.url,type:'POST',timeout:8000,data:{action:'yatoon_menu_refresh_nonce'}}).done(function(res){if(res&&res.success&&res.data.adminNonce)cfg.nonce=res.data.adminNonce;}).always(function(){refreshing=false;});
      }).always(function(){sending=false;});
  }
  // A connected tab alone cannot keep a receiver alive if reading orders fails.
  $(document).on('yatoon:alert-check',beat);
})(jQuery);
