function yatoonEscapeText(value){return jQuery('<div>').text(value==null?'':String(value)).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
/**
 * Kitchen board. Tickets are keyed by order id and only rebuilt when their content changes, so a poll never
 * steals focus, resets scroll or swallows a tap. Every ticket shows when the food is due and how far off that is.
 */
(function(){
  'use strict';
  var cfg=window.yatoonKitchenData,root=document.getElementById('yk-wrap');if(!cfg||!root)return;
  var i18n=window.wp.i18n,__=i18n.__,sprintf=i18n.sprintf,D='yatoon-menu-online-ordering';
  var STAGES=['new','preparing','ready'];
  var notice='',noticeTimer=null,busy=false,cursor=0,next=0,history=[],timer=null,printed={},clockOffset=0,lateAfter=15,unacceptedAfter=3,canUndo=false,loaded=false;
  var records={},wakeLock=null;
  function el(tag,cls,text){var node=document.createElement(tag);if(cls)node.className=cls;if(text!=null)node.textContent=text;return node;}
  var storage='yatoon-kitchen:'+cfg.ajaxUrl,auto=root.querySelector('#yk-auto-print');
  function store(name,value){try{if(value===undefined)return localStorage.getItem(storage+':'+name);localStorage.setItem(storage+':'+name,value);}catch(e){}return null;}
  try{printed=JSON.parse(store('print-opened')||'{}');auto.checked=store('auto-print')==='1';}catch(e){}
  auto.addEventListener('change',function(){store('auto-print',auto.checked?'1':'0');});
  var status=root.querySelector('#yk-last-update'),pages=el('div','yk-pagination'),back=el('button','yk-btn yk-btn-ghost',__('Previous orders',D)),forward=el('button','yk-btn yk-btn-ghost',__('Next orders',D)),pageStatus=el('span');
  back.type=forward.type='button';pages.append(back,forward,pageStatus);root.appendChild(pages);
  back.onclick=function(){if(busy||!history.length)return;cursor=history.pop();fetchOrders();};
  forward.onclick=function(){if(busy||!next)return;history.push(cursor);cursor=next;fetchOrders();};

  /* ---------- Header tools: clock, sound, text size, full screen, keep-awake ---------- */
  var clock=root.querySelector('#yk-clock');
  function tickClock(){if(clock)clock.textContent=new Date().toLocaleTimeString([],{hour:'numeric',minute:'2-digit'});}
  tickClock();setInterval(tickClock,10000);

  var soundBtn=root.querySelector('#yk-sound');
  function muted(){try{return localStorage.getItem('yatoon-kitchen-muted')==='1';}catch(e){return false;}}
  function setMuted(on){try{localStorage.setItem('yatoon-kitchen-muted',on?'1':'0');}catch(e){}}
  function paintSound(){
    if(!soundBtn)return;var m=muted();soundBtn.setAttribute('aria-pressed',m?'true':'false');soundBtn.classList.toggle('is-off',m);
    soundBtn.querySelector('.yk-tool-txt').textContent=m?__('Sound off',D):__('Sound on',D);soundBtn.querySelector('.yk-tool-ico').textContent=m?'🔕':'🔔';
  }
  if(soundBtn){soundBtn.addEventListener('click',function(){setMuted(!muted());paintSound();});paintSound();}

  var sizeBtn=root.querySelector('#yk-size'),SIZES=['md','lg','xl'];
  function applySize(size){SIZES.forEach(function(s){root.classList.toggle('yk-size-'+s,s===size);});store('size',size);}
  applySize(SIZES.indexOf(store('size'))>-1?store('size'):'md');
  if(sizeBtn)sizeBtn.addEventListener('click',function(){var cur=SIZES.filter(function(s){return root.classList.contains('yk-size-'+s);})[0]||'md';applySize(SIZES[(SIZES.indexOf(cur)+1)%SIZES.length]);});

  var fsBtn=root.querySelector('#yk-fullscreen'),docEl=document.documentElement;
  function isFull(){return !!(document.fullscreenElement||document.webkitFullscreenElement);}
  if(fsBtn){
    if(!(docEl.requestFullscreen||docEl.webkitRequestFullscreen)){fsBtn.hidden=true;}
    fsBtn.addEventListener('click',function(){
      if(isFull()){(document.exitFullscreen||document.webkitExitFullscreen).call(document);return;}
      var p=(docEl.requestFullscreen||docEl.webkitRequestFullscreen).call(docEl);if(p&&p.catch)p.catch(function(){});
      holdAwake();
    });
    ['fullscreenchange','webkitfullscreenchange'].forEach(function(evt){document.addEventListener(evt,function(){root.classList.toggle('is-fullscreen',isFull());fsBtn.querySelector('.yk-tool-txt').textContent=isFull()?__('Exit full screen',D):__('Full screen',D);});});
  }
  /* A kitchen tablet that goes to sleep misses orders, so ask the browser to keep the screen on while this board is open. */
  var awake=root.querySelector('#yk-awake');
  function holdAwake(){
    if(!navigator.wakeLock||document.hidden||wakeLock)return;
    navigator.wakeLock.request('screen').then(function(lock){wakeLock=lock;if(awake)awake.hidden=false;lock.addEventListener('release',function(){wakeLock=null;if(awake)awake.hidden=true;});}).catch(function(){});
  }
  holdAwake();document.addEventListener('click',holdAwake,{once:true});

  /* Action errors stay visible for a few seconds, even though the board refreshes straight after them. */
  function flashNotice(message){notice=message;status.textContent=message;status.classList.add('is-error');clearTimeout(noticeTimer);noticeTimer=setTimeout(function(){notice='';},8000);}
  function nowSeconds(){return Math.floor(Date.now()/1000)+clockOffset;}
  function ageMinutes(ts){return ts?Math.max(0,Math.floor((nowSeconds()-ts)/60)):0;}
  function ageLabel(minutes){return minutes<1?__('Just now',D):sprintf(__('%d min ago',D),minutes);}
  function timeLabel(ts){return new Date(ts*1000).toLocaleTimeString([],{hour:'numeric',minute:'2-digit'});}

  function printOnce(order){
    if(!auto.checked||order.status!=='new'||printed[order.id]||!order.print_url)return;
    var popup=window.open(order.print_url,'_blank','width=420,height=700');
    if(!popup){status.textContent=__('Print popup blocked. Use Print ticket or allow popups for this site.',D);return;}
    printed[order.id]=Date.now();
    var keys=Object.keys(printed).slice(-1000),trimmed={};keys.forEach(function(k){trimmed[k]=printed[k];});printed=trimmed;
    store('print-opened',JSON.stringify(printed));
  }

  /* ---------- Countdown: re-colour tickets from the clock so they escalate between fetches ---------- */
  function refreshTimers(){
    var unaccepted=0;
    Object.keys(records).forEach(function(id){
      var rec=records[id],o=rec.order,node=rec.node,minutes=ageMinutes(o.created_ts);
      rec.age.textContent=sprintf(__('Received %s',D),ageLabel(minutes).toLowerCase());
      var waiting=o.status==='new'&&minutes>=unacceptedAfter,late=false,soon=false,text='';
      if(o.status==='ready'){text=__('Ready for pickup',D);}
      else if(o.due_ts){
        var diff=Math.round((o.due_ts-nowSeconds())/60);
        if(diff>=0){soon=diff<=10;text=diff===0?__('Due now',D):sprintf(__('in %d min',D),diff);}
        else{late=true;text=sprintf(__('%d min late',D),-diff);}
      }else{late=minutes>=lateAfter;text=ageLabel(minutes);}
      rec.count.textContent=text;
      node.classList.toggle('is-waiting',waiting);node.classList.toggle('is-late',late);node.classList.toggle('is-soon',soon&&!late);
      if(waiting)unaccepted++;
    });
    if(window.jQuery)jQuery(document).trigger('yatoon:unaccepted-orders',[unaccepted]);
  }

  function updateStatus(id,stage,from,undo){
    var body={action:'yatoon_update_order_status',nonce:cfg.nonce,order_id:id,status:stage,from:from};if(cfg.languageContext)body.yatoon_kitchen_ui='1';if(undo)body.undo='1';
    return fetch(cfg.ajaxUrl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams(body)})
      .then(function(r){if(!r.ok)throw Error(__('Update failed. Check your connection and sign-in.',D));return r.json();})
      .then(function(res){if(!res.success)throw Error(typeof res.data==='string'?res.data:__('Order update was rejected.',D));});
  }

  function sig(o){return JSON.stringify([o.status,o.items,o.notes,o.payment_status,o.payment_method,o.table_label,o.delivery_zone,o.delivery_address,o.pickup_slot,o.estimated_ready_at,o.kitchen_review,o.due_ts,o.is_asap,o.fulfillment_type,o.fulfillment_label,o.customer_name,o.total_label,canUndo]);}

  function buildTicket(o){
    var stage=o.status,ticket=el('article','yk-ticket yk-ticket-'+stage),type=String(o.fulfillment_type||'pickup').replace(/[^a-z-]/g,'');
    ticket.setAttribute('data-order-id',o.id);ticket.setAttribute('data-new',__('NEW',D));
    var head=el('header','yk-t-head'),idBox=el('div','yk-t-id');
    idBox.append(el('strong','yk-t-num','#'+o.order_number),el('span','yk-chip yk-type yk-type-'+type,o.fulfillment_label||o.fulfillment_type));
    var due=el('div','yk-t-due'),count=el('strong','yk-t-count'),dueTime=el('span','yk-t-duetime');
    if(o.due_ts&&stage!=='ready')dueTime.textContent=(o.is_asap?__('ASAP',D)+' · ':'')+timeLabel(o.due_ts);
    else if(o.is_asap&&stage!=='ready')dueTime.textContent=__('ASAP',D);
    else if(o.pickup_slot&&stage!=='ready')dueTime.textContent=o.pickup_slot;
    due.append(count,dueTime);head.append(idBox,due);ticket.appendChild(head);

    var who=el('div','yk-t-who'),where=o.table_label||o.delivery_zone||o.delivery_address;
    who.appendChild(el('strong',null,o.customer_name));if(where)who.appendChild(el('span','yk-t-where',where));
    var age=el('small','yk-t-age');who.appendChild(age);ticket.appendChild(who);

    var items=el('ul','yk-items');
    (o.items||[]).forEach(function(it){
      var li=el('li','yk-item'),body=el('div','yk-item-body');
      body.appendChild(el('strong','yk-item-name',it.name));
      (it.modifiers||[]).forEach(function(g){body.appendChild(el('span','yk-item-mod',(g.group?g.group+': ':'')+(g.options||[]).map(function(a){return a.name;}).join(', ')));});
      if(it.special_instructions)body.appendChild(el('span','yk-alert',it.special_instructions));
      li.append(el('span','yk-qty',it.qty),body);items.appendChild(li);
    });
    ticket.appendChild(items);
    if(o.notes)ticket.appendChild(el('p','yk-note',o.notes));
    if(o.kitchen_review)ticket.appendChild(el('p','yk-review',__('Overdue — check status; kitchen workload is still reserved.',D)));

    var payLabel=o.payment_status==='paid'?__('Paid',D):o.payment_method==='cash'?__('Pay at restaurant',D):o.payment_status||__('Check payment',D);
    var meta=el('div','yk-t-meta');meta.append(el('span','yk-chip yk-pay '+(o.payment_status==='paid'?'is-paid':'is-unpaid'),payLabel),el('span','yk-t-total',o.total_label||o.total));
    ticket.appendChild(meta);

    var action={new:['preparing',__('Accept & start preparing',D)],preparing:['ready',__('Mark ready',D)],ready:['done',__('Complete',D)]}[stage];
    var foot=el('footer','yk-t-foot'),button=el('button','yk-btn yk-btn-primary',action[1]);button.type='button';
    button.onclick=function(){
      button.disabled=true;
      updateStatus(o.id,action[0],stage,false).then(fetchOrders).catch(function(err){flashNotice(err.message);button.disabled=false;fetchOrders();});
    };
    foot.appendChild(button);

    var more=el('details','yk-more'),summary=el('summary','yk-more-btn');summary.setAttribute('aria-label',__('More actions',D));summary.textContent='⋯';
    var menu=el('div','yk-more-menu');
    var ops=el('button','yk-menu-item yatoon-workflow-open',__('Time, notifications & print',D));ops.type='button';ops.setAttribute('data-order-id',o.id);menu.appendChild(ops);
    if(o.print_url){var link=el('a','yk-menu-item',__('Print ticket',D));link.href=o.print_url;link.target='_blank';link.rel='noopener noreferrer';menu.appendChild(link);}
    var previous={preparing:'new',ready:'preparing'}[stage];
    if(previous&&canUndo){
      var undo=el('button','yk-menu-item yk-menu-danger',__('Move back one step',D));undo.type='button';var armed=null;
      undo.onclick=function(){
        if(!armed){undo.textContent=__('Tap again to confirm',D);undo.classList.add('is-armed');armed=setTimeout(function(){armed=null;undo.textContent=__('Move back one step',D);undo.classList.remove('is-armed');},4000);return;}
        clearTimeout(armed);undo.disabled=true;
        updateStatus(o.id,previous,stage,true).then(fetchOrders).catch(function(err){flashNotice(err.message);undo.disabled=false;fetchOrders();});
      };
      menu.appendChild(undo);
    }
    more.append(summary,menu);foot.appendChild(more);ticket.appendChild(foot);
    return {node:ticket,age:age,count:count};
  }

  function dueKey(o){return o.due_ts||(o.created_ts+1200);}
  function render(orders){
    var present={},fresh=[];
    orders.forEach(function(o){
      present[o.id]=true;var s=sig(o),rec=records[o.id];
      if(!rec||rec.sig!==s){
        var built=buildTicket(o);
        if(rec&&rec.node.parentNode)rec.node.parentNode.replaceChild(built.node,rec.node);
        else if(loaded)fresh.push(built.node);
        records[o.id]={sig:s,order:o,node:built.node,age:built.age,count:built.count};
        built.node.classList.toggle('is-fresh',!rec&&loaded);
      }else{rec.order=o;}
    });
    Object.keys(records).forEach(function(id){if(!present[id]){var n=records[id].node;if(n.parentNode)n.parentNode.removeChild(n);delete records[id];}});
    STAGES.forEach(function(stage){
      var col=document.getElementById('yk-col-'+stage),list=orders.filter(function(o){return o.status===stage;}).sort(function(a,b){return stage==='ready'?a.created_ts-b.created_ts:dueKey(a)-dueKey(b);});
      document.getElementById('yk-head-'+stage).textContent=list.length;
      var empty=col.querySelector('.yk-empty');
      if(!list.length){if(!empty){empty=el('div','yk-empty',__('No orders in this column',D));col.appendChild(empty);}}
      else if(empty){col.removeChild(empty);}
      list.forEach(function(o,i){
        var node=records[o.id].node,current=col.children[i];
        if(current!==node)col.insertBefore(node,current||null);
      });
    });
    loaded=true;
    fresh.forEach(function(node){setTimeout(function(){node.classList.remove('is-fresh');},9000);});
    refreshTimers();
    orders.forEach(printOnce);
  }

  function fetchOrders(){
    if(busy)return;busy=true;back.disabled=forward.disabled=true;
    var controller=new AbortController(),timeout=setTimeout(function(){controller.abort();},12000);
    return fetch(cfg.ajaxUrl+'?'+new URLSearchParams({action:'yatoon_kitchen_orders',nonce:cfg.nonce,workflow:1,after_id:cursor,yatoon_kitchen_ui:cfg.languageContext?'1':'0'}),{signal:controller.signal,cache:'no-store'})
      .then(function(r){if(!r.ok)throw Error(r.status===403?__('Session expired. Reload this kitchen page.',D):__('Kitchen connection lost. Retrying automatically.',D));return r.json();})
      .then(function(res){
        if(!res.success)throw Error(typeof res.data==='string'?res.data:__('Kitchen refresh failed.',D));
        var data=res.data,orders=Array.isArray(data)?data:data.orders;
        if(data.server_time)clockOffset=data.server_time-Math.floor(Date.now()/1000);
        if(data.late_after)lateAfter=data.late_after;if(data.unaccepted_after)unacceptedAfter=data.unaccepted_after;
        canUndo=!!data.can_undo;
        if(window.jQuery)jQuery(document).trigger('yatoon:practice-state',[data.practice]);
        next=data.next_id||0;
        if(notice){status.textContent=notice;}else{status.textContent=sprintf(__('Last kitchen update: %s',D),new Date().toLocaleTimeString());status.classList.remove('is-error');}
        render(orders);pageStatus.textContent=sprintf(__('%d active orders on this page',D),orders.length);
      })
      .catch(function(err){status.textContent=err.name==='AbortError'?__('Kitchen request timed out. Retrying automatically.',D):err.message;status.classList.add('is-error');})
      .finally(function(){clearTimeout(timeout);busy=false;back.disabled=!history.length;forward.disabled=!next;back.hidden=!history.length;forward.hidden=!next;clearTimeout(timer);timer=setTimeout(fetchOrders,document.hidden?30000:8000);});
  }
  setInterval(refreshTimers,15000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden){holdAwake();fetchOrders();}});
  window.addEventListener('online',fetchOrders);
  window.addEventListener('offline',function(){status.textContent=__('Offline. Existing tickets may be out of date.',D);status.classList.add('is-error');});
  document.addEventListener('yatoon:order-updated',fetchOrders);if(window.jQuery)jQuery(document).on('yatoon:order-updated',fetchOrders);
  /* Close an open "more" menu when tapping elsewhere. */
  document.addEventListener('click',function(e){root.querySelectorAll('.yk-more[open]').forEach(function(d){if(!d.contains(e.target))d.removeAttribute('open');});});
  /* Kitchen screens stay open for days, so fetch a fresh nonce before switching language; on failure submit as-is. */
  root.querySelectorAll('form.yk-language').forEach(function(form){
    var sending=false;
    form.addEventListener('submit',function(e){
      if(sending)return;
      var btn=e.submitter||document.activeElement;if(!btn||btn.name!=='yatoon_kitchen_language')return;
      e.preventDefault();sending=true;
      var go=function(){var keep=form.querySelector('input[type=hidden][name=yatoon_kitchen_language]');if(!keep){keep=document.createElement('input');keep.type='hidden';keep.name='yatoon_kitchen_language';form.appendChild(keep);}keep.value=btn.value;btn.disabled=true;form.submit();};
      var body=new URLSearchParams({action:'yatoon_menu_refresh_nonce'});
      fetch(cfg.ajaxUrl,{method:'POST',body:body,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(res){
        var field=form.querySelector('input[name=yatoon_kitchen_language_nonce]');
        if(field&&res&&res.success&&res.data&&res.data.kitchenLanguageNonce)field.value=res.data.kitchenLanguageNonce;
      }).catch(function(){}).then(go);
    });
  });
  fetchOrders();
})();
