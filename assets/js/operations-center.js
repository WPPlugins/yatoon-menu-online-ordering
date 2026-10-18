(function($){
  'use strict';
  var cfg=window.yatoonOps;if(!cfg)return;
  var key='yatoon_kitchen_device',id;
  try{id=localStorage.getItem(key);if(!id){id=window.crypto&&crypto.randomUUID?crypto.randomUUID():'device-'+Date.now()+'-'+Math.random().toString(36).slice(2);localStorage.setItem(key,id);}}catch(e){id='device-'+Date.now()+'-'+Math.random().toString(36).slice(2);}
  function beat(){if(!navigator.onLine)return;$.post(cfg.url,{action:'yatoon_device_heartbeat',nonce:cfg.nonce,device_id:id,device_name:document.title.slice(0,80)});}
  $(document).on('yatoon:alert-check',beat);
  $(function(){if($('#yatoon-staff-alerts,.yatoon-alert-bar,#yatoon-kitchen-wrap,.yatoon-kitchen').length){beat();setInterval(beat,30000);}});
})(jQuery);
