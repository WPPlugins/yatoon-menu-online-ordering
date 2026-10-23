(function($){
 'use strict';var cfg=window.yatoonUpgrade||{},menu=window.yatoonMenu;if(!menu)return;var __=wp.i18n.__;
 function t(s){return __(s,'yatoon-menu-online-ordering');}
 function viewport(){if(window.visualViewport){document.documentElement.style.setProperty('--yatoon-visible-height',Math.round(visualViewport.height)+'px');}}
 if(window.visualViewport){visualViewport.addEventListener('resize',viewport);viewport();}
 var session='';try{session=sessionStorage.getItem('yatoon_metric_session')||'';if(!session){var bytes=new Uint8Array(16);crypto.getRandomValues(bytes);session=Array.from(bytes).map(function(n){return n.toString(16).padStart(2,'0');}).join('');sessionStorage.setItem('yatoon_metric_session',session);}}catch(e){}
 window.yatoonMetricSession=session;
 function event(name){if(!cfg.metrics||!session||!(window.yatoonAnalyticsConsent||{}).analytics)return;$.post(menu.ajaxurl,{action:'yatoon_funnel',nonce:menu.nonce,event:name,session:session,consent:1,locale:cfg.language,device:matchMedia('(max-width:640px)').matches?'mobile':'desktop',location:menu.location_key||''});}
 document.addEventListener('yatoon:analytics-ready',function(){event('menu_view');});
 document.addEventListener('yatoon:ecommerce',function(e){if(e.detail&&e.detail.event!=='purchase')event(e.detail.event);});
 function call(operation,code){return $.post(menu.ajaxurl,{action:'yatoon_loyalty',nonce:menu.nonce,operation:operation,code:code||''});}
 var rewardsLoading=false;
 function rewards(){if(!cfg.loyalty||!(window.yatoonAuth||menu.auth||{}).loggedIn||rewardsLoading)return;rewardsLoading=true;call('status').done(renderRewards).always(function(){rewardsLoading=false;});}
 function renderRewards(response){
  if(!response||!response.success||!response.data.enabled)return;var data=response.data,$host=$('#yatoon-account-dash'),$panel=$('#yatoon-rewards-panel');if(!$host.length)return;
  if(!$panel.length)$panel=$('<section id="yatoon-rewards-panel" class="yatoon-rewards-panel" aria-live="polite">').appendTo($host);$panel.empty();
  $('<h3>').text(t('Rewards')).appendTo($panel);$('<p>').text(data.balance+' '+t('points')).appendTo($panel);
  $('<button type="button" class="yatoon-edit-cart-btn">').text(t('Redeem reward')+' · '+data.cost+' '+t('points')+' → '+data.value).prop('disabled',data.balance<data.cost).appendTo($panel).on('click',function(){var button=this;button.disabled=true;call('redeem').done(function(r){if(r.success)renderRewards(r);else $('<p role="alert">').text((r.data||{}).message||t('Please try again.')).appendTo($panel);}).always(function(){button.disabled=false;});});
  (data.rewards||[]).forEach(function(reward){var $row=$('<div class="yatoon-reward-row">').appendTo($panel);$('<code>').text(reward.code).appendTo($row);$('<span>').text(reward.label).appendTo($row);
   if(!reward.used){$('<button type="button" class="yatoon-edit-cart-btn">').text(t('Apply reward')).appendTo($row).on('click',function(){$('#yatoon-coupon-code').val(reward.code);$('#yatoon-coupon-apply').trigger('click');$('<p role="status">').text(t('Reward code added. Check the checkout total before placing your order.')).appendTo($panel);});$('<button type="button" class="yatoon-edit-cart-btn">').text(t('Return unused reward')).appendTo($row).on('click',function(){call('cancel',reward.code).done(function(r){if(r.success)renderRewards(r);else $('<p role="alert">').text((r.data||{}).message||t('Please try again.')).appendTo($panel);});});}
  });
  var $details=$('<details><summary></summary><ul></ul></details>').appendTo($panel);$details.find('summary').text(t('Points history'));(data.ledger||[]).forEach(function(row){$('<li>').text(row.created_at+' · '+row.kind+' · '+row.points).appendTo($details.find('ul'));});$('#yatoon-stat-points').text(data.balance);
 }
 document.addEventListener('yatoon:auth-updated',rewards);
 $(document).on('click','#yatoon-account-btn,.yatoon-header-account',rewards);
 $(function(){
  $('#yatoon-wrap').attr({lang:cfg.language.replace('_','-'),dir:cfg.language==='ar'?'rtl':'ltr'});if(cfg.language==='ar')$('#yatoon-modal-overlay,#yatoon-checkout-overlay,#yatoon-drawer').attr('dir','rtl');
  if(matchMedia('(max-width:640px)').matches){
   var $hours=$('.yatoon-app-topbar .yatoon-order-hours-text').filter(function(){return !$(this).closest('.yatoon-hours-details').length;});if($hours.length){var $details=$('<details class="yatoon-hours-details"><summary></summary></details>').insertBefore($hours);$details.find('summary').text(t('Ordering hours'));$details.append($hours);}
   var $nav=$('#yatoon-cat-nav'),$featured=$('#yatoon-featured-wrap'),$assistant=$('#yatoon-ai-food-helper'),$hero=$('.yatoon-hero-banner');if($assistant.length&&$nav.length)$assistant.insertAfter($featured.length?$featured:$nav);if($hero.length&&$assistant.length)$hero.insertAfter($assistant);
  }
  $('input[type=email]').attr({autocomplete:'email',inputmode:'email'});$('#yatoon-cust-name').attr('autocomplete','name');$('#yatoon-cust-phone').attr({autocomplete:'tel-national',inputmode:'tel'});
  event('menu_view');rewards();
 });
})(jQuery);
