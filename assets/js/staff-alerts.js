function yatoonEscapeText(value){return jQuery('<div>').text(value==null?'':String(value)).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
/** Staff alerts: visible connection state, explicit audio activation, and browser-local deduplication. */
(function($){
  'use strict';
  var cfg=window.yatoonNotify||{};if(!cfg.restUrl)return;
  var __=window.wp.i18n.__,sprintf=window.wp.i18n.sprintf;
  function t(s){return __(s,'yatoon-menu-online-ordering');}
  var key='yatoon-alerts:'+cfg.restUrl,seen={},pending={},active={},polling=false,timer=null,audio=null,audioReady=false,last=0,refreshed=false,bootstrap=!last;
  try{seen=JSON.parse(localStorage.getItem(key+':seen')||'{}')||{};last=parseInt(localStorage.getItem(key+':last')||'0',10);}catch(e){}
  var $bar,$state,$stamp,$audioState,$badge,origTitle=document.title,flashTimer;
  function save(name,value){try{localStorage.setItem(key+':'+name,JSON.stringify(value));}catch(e){}}
  function connection(ok,message){if(!$bar)return;$bar.toggleClass('is-offline',!ok);$state.text(message);var $summary=$('#yatoon-staff-orders .ys-alert-summary');$summary.text(message+(cfg.soundEnabled&&!audioReady?' · '+t('Test sound before service'):''));$summary.closest('details').toggleClass('is-offline',!ok);}
  function badge(){var count=Object.keys(pending).length;if(cfg.isAdmin){if(!$badge){var $link=$('.ys-primary-nav a[href*="yatoon-menu-orders"]').first();if(!$link.length)$link=$('a[href*="yatoon-menu-orders"]').first();$badge=$('<span class="awaiting-mod"><span class="pending-count"></span></span>').appendTo($link);}$badge.find('.pending-count').text(count);$badge.toggle(count>0);}return count;}
  function kitchenMuted(){try{return localStorage.getItem('yatoon-kitchen-muted')==='1';}catch(e){return false;}}
  function playSound(force){
    if(!force&&kitchenMuted())return Promise.resolve(false);
    if(!cfg.soundEnabled&&!force)return Promise.resolve(false);
    if(!audioReady&&!force){$audioState.text(t(wp.i18n.__("Sound needs a click: use Test sound.","yatoon-menu-online-ordering")));return Promise.resolve(false);}
    if(cfg.soundUrl){var sound=new Audio(cfg.soundUrl);sound.volume=.8;return sound.play().then(function(){audioReady=true;$audioState.text(t(wp.i18n.__("Sound enabled on this tab","yatoon-menu-online-ordering")));return true;}).catch(function(){audioReady=false;$audioState.text(t(wp.i18n.__("Sound was blocked. Use Test sound again.","yatoon-menu-online-ordering")));return false;});}
    try{
      if(!audio)audio=new(window.AudioContext||window.webkitAudioContext)();
      return audio.resume().then(function(){[880,660].forEach(function(freq,i){var oscillator=audio.createOscillator(),gain=audio.createGain(),at=audio.currentTime+i*.28;oscillator.connect(gain);gain.connect(audio.destination);oscillator.frequency.value=freq;gain.gain.setValueAtTime(.25,at);gain.gain.exponentialRampToValueAtTime(.001,at+.3);oscillator.start(at);oscillator.stop(at+.35);});audioReady=audio.state==='running';$audioState.text(audioReady?t(wp.i18n.__("Sound enabled on this tab","yatoon-menu-online-ordering")):t(wp.i18n.__("Sound is suspended. Click Test sound.","yatoon-menu-online-ordering")));return audioReady;}).catch(function(){$audioState.text(t(wp.i18n.__("Sound could not start. Check browser permissions.","yatoon-menu-online-ordering")));return false;});
    }catch(e){$audioState.text(t(wp.i18n.__("Audio is unavailable in this browser.","yatoon-menu-online-ordering")));return Promise.resolve(false);}
  }
  function push(order){
    if(!('Notification'in window)||Notification.permission!=='granted')return;
    var n=new Notification((cfg.i18n.newOrder||t(wp.i18n.__("New order","yatoon-menu-online-ordering")))+' #'+order.order_number,{body:order.customer_name+' · '+(order.total_label||order.total),tag:key+':'+order.id,requireInteraction:true});
    n.onclick=function(){window.focus();if(cfg.isAdmin&&cfg.ordersUrl)window.location.href=cfg.ordersUrl;n.close();};
  }
  function claim(order){
    function lease(){try{var name=key+':claimed:'+order.id;if(localStorage.getItem(name))return false;localStorage.setItem(name,String(Date.now()));return true;}catch(e){return true;}}
    if(navigator.locks&&navigator.locks.request)return navigator.locks.request(key+':claim:'+order.id,{ifAvailable:true},function(lock){return !!lock&&lease();});
    return Promise.resolve(lease());
  }
  function flash(n){if(flashTimer)clearInterval(flashTimer);var count=0;flashTimer=setInterval(function(){document.title=count++%2?origTitle:n+' '+t('orders waiting');if(count>10){clearInterval(flashTimer);document.title=origTitle;}},900);}
  function refreshAuth(){return $.getJSON(cfg.ajaxUrl,{action:'yatoon_menu_refresh_nonce'}).then(function(res){if(!res.success||!res.data.restNonce)throw Error(t(wp.i18n.__("Sign in again to restore order alerts.","yatoon-menu-online-ordering")));cfg.nonce=res.data.restNonce;if(window.yatoonKitchenData&&res.data.adminNonce)window.yatoonKitchenData.nonce=res.data.adminNonce;if(window.yatoonWorkflow&&res.data.adminNonce)window.yatoonWorkflow.nonce=res.data.adminNonce;});}
  function poll(afterId){
    afterId=typeof afterId==='number'?afterId:0;if(polling||!navigator.onLine)return;polling=true;if(!afterId)active={};
    $.ajax({url:cfg.restUrl,timeout:12000,headers:{'X-WP-Nonce':cfg.nonce},data:{since:last,include_waiting:!bootstrap,after_id:afterId}}).done(function(res){
      if(!res||!Array.isArray(res.orders)||!res.server_time){connection(false,t('Alert connection lost. Retrying automatically.'));return;}
      refreshed=false;connection(true,t(wp.i18n.__("Order alerts connected","yatoon-menu-online-ordering")));$stamp.text(sprintf(t(wp.i18n.__("Last alert check: %s","yatoon-menu-online-ordering")),window.yatoonRestaurantTime(Date.now())));
      var orders=res.orders||[],newOrders=[];orders.forEach(function(o){active[o.id]=true;if(bootstrap){seen[o.id]=true;return;}if(!pending[o.id]&&!seen[o.id]){pending[o.id]=true;newOrders.push(o);}});if(bootstrap){bootstrap=false;save('seen',seen);}badge();
      Promise.all(newOrders.map(function(o){return claim(o).then(function(won){return won?o:null;});})).then(function(claimed){claimed=claimed.filter(Boolean);if(claimed.length){playSound(false);claimed.forEach(push);flash(claimed.length);}}).catch(function(){});
      last=Math.max(0,(res.server_time||last)-1);save('last',last);
      if(res.next_id){setTimeout(function(){poll(res.next_id);},0);}else{Object.keys(pending).forEach(function(id){if(!active[id])delete pending[id];});badge();}
      $(document).trigger('yatoon:alert-check',[res]);
    }).fail(function(xhr){
      connection(false,xhr.status===401||xhr.status===403?t(wp.i18n.__("Session expired. Restoring order alerts…","yatoon-menu-online-ordering")):t(wp.i18n.__("Alert connection lost. Retrying automatically.","yatoon-menu-online-ordering")));
      if((xhr.status===401||xhr.status===403)&&!refreshed){refreshed=true;refreshAuth().then(function(){setTimeout(poll,100);}).catch(function(err){connection(false,err.message);});}
    }).always(function(){polling=false;});
  }
  function acknowledge(){Object.keys(pending).forEach(function(id){seen[id]=true;});var limited={};Object.keys(seen).slice(-1000).forEach(function(id){limited[id]=true;});seen=limited;save('seen',seen);pending={};badge();document.title=origTitle;if(flashTimer)clearInterval(flashTimer);}
  /* An order nobody has accepted yet keeps nagging once a minute on open kitchen screens. */
  var lastReminder=0;
  $(document).on('yatoon:unaccepted-orders',function(e,count){
    if(!count||Date.now()-lastReminder<60000)return;lastReminder=Date.now();
    playSound(false);flash(count);
  });
  $(function(){
    $bar=$('<div class="yatoon-connection-bar" role="status"><strong></strong><small class="yatoon-alert-stamp"></small><small class="yatoon-audio-state"></small></div>');
    $state=$bar.find('strong').text(t(wp.i18n.__("Connecting order alerts…","yatoon-menu-online-ordering")));$stamp=$bar.find('.yatoon-alert-stamp');$audioState=$bar.find('.yatoon-audio-state').text(cfg.soundEnabled?t(wp.i18n.__("Test sound on this device before service.","yatoon-menu-online-ordering")):t(wp.i18n.__("Sound disabled in restaurant settings.","yatoon-menu-online-ordering")));
    var $target=cfg.isAdmin?$('#wpbody-content .wrap').first():$('#yk-wrap');if(!$target.length)$target=$('body');var $host=$('#yatoon-staff-orders .ys-alert-host');if($host.length){$bar.appendTo($host);}else{$bar.insertBefore($target);}
    $('<button class="button" type="button">').text(t(wp.i18n.__("Test sound","yatoon-menu-online-ordering"))).prop('disabled',!cfg.soundEnabled).appendTo($bar).on('click',function(){playSound(true);});
    $('<button class="button" type="button">').text(t(wp.i18n.__("Check now","yatoon-menu-online-ordering"))).appendTo($bar).on('click',function(){poll();});
    $('<button class="button" type="button">').text(t(wp.i18n.__("Mark alerts seen","yatoon-menu-online-ordering"))).appendTo($bar).on('click',acknowledge);
    if('Notification'in window&&Notification.permission!=='granted')$('<button class="button" type="button">').text(t(wp.i18n.__("Enable browser notifications","yatoon-menu-online-ordering"))).appendTo($bar).on('click',function(){var button=this;Notification.requestPermission().then(function(permission){if(permission==='granted')button.remove();else connection(true,t(wp.i18n.__("Order alerts connected; browser notifications are blocked in browser settings.","yatoon-menu-online-ordering")));});});
    var $help=$('<details><summary></summary><p></p></details>').appendTo($bar);$help.find('summary').text(t(wp.i18n.__("How alerts work","yatoon-menu-online-ordering")));$help.find('p').text(t(wp.i18n.__("Alerts are checked every 30 seconds and when this tab resumes. An order alerts once per browser; other devices have their own alerts. Sound needs activation in each tab. Marking alerts seen does not accept an order. Keep the kitchen page open and check physical tickets.","yatoon-menu-online-ordering")));
    timer=setInterval(poll,cfg.intervalMs||30000);poll();
    document.addEventListener('visibilitychange',function(){if(!document.hidden)poll();});
    window.addEventListener('online',function(){connection(true,t(wp.i18n.__("Reconnected. Checking missed orders…","yatoon-menu-online-ordering")));poll();});
    window.addEventListener('offline',function(){connection(false,t(wp.i18n.__("Offline. Orders and alerts may be out of date.","yatoon-menu-online-ordering")));});
    window.addEventListener('storage',function(e){if(e.key===key+':seen'){try{seen=JSON.parse(e.newValue||'{}');Object.keys(seen).forEach(function(id){delete pending[id];});badge();}catch(err){}}});
  });
})(jQuery);
