function yatoonEscapeText(value){return jQuery('<div>').text(value==null?'':String(value)).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
(function(){
  'use strict';
  var cfg=window.yatoonKitchenData,root=document.getElementById('yk-wrap');if(!cfg||!root)return;
  var i18n=window.wp.i18n,__=i18n.__,sprintf=i18n.sprintf,D='yatoon-menu-online-ordering';
  var notice='',noticeTimer=null,busy=false,cursor=0,next=0,history=[],timer=null,printed={},clockOffset=0,lateAfter=15,unacceptedAfter=3,canUndo=false,tickets=[];
  function el(tag,cls,text){var node=document.createElement(tag);if(cls)node.className=cls;if(text!=null)node.textContent=text;return node;}
  var storage='yatoon-kitchen:'+cfg.ajaxUrl,auto=root.querySelector('#yk-auto-print');
  try{printed=JSON.parse(localStorage.getItem(storage+':print-opened')||'{}');auto.checked=localStorage.getItem(storage+':auto-print')==='1';}catch(e){}
  auto.addEventListener('change',function(){try{localStorage.setItem(storage+':auto-print',auto.checked?'1':'0');}catch(e){}});
  var status=root.querySelector('#yk-last-update'),pages=el('div','yatoon-kds-pagination'),back=el('button','button',__('Previous orders',D)),forward=el('button','button',__('Next orders',D)),pageStatus=el('span');
  back.type=forward.type='button';pages.append(back,forward,pageStatus);root.appendChild(pages);
  back.onclick=function(){if(busy||!history.length)return;cursor=history.pop();fetchOrders();};
  forward.onclick=function(){if(busy||!next)return;history.push(cursor);cursor=next;fetchOrders();};

  /* Action errors stay visible for a few seconds, even though the board refreshes straight after them. */
  function flashNotice(message){notice=message;status.textContent=message;status.classList.add('is-error');clearTimeout(noticeTimer);noticeTimer=setTimeout(function(){notice='';},8000);}
  function nowSeconds(){return Math.floor(Date.now()/1000)+clockOffset;}
  function ageMinutes(ts){return ts?Math.max(0,Math.floor((nowSeconds()-ts)/60)):0;}
  function ageLabel(minutes){return minutes<1?__('Just now',D):sprintf(__('%d min ago',D),minutes);}

  function printOnce(order){
    if(!auto.checked||order.status!=='new'||printed[order.id]||!order.print_url)return;
    var popup=window.open(order.print_url,'_blank','width=420,height=700');
    if(!popup){status.textContent=__('Print popup blocked. Use Print ticket or allow popups for this site.',D);return;}
    printed[order.id]=Date.now();
    var keys=Object.keys(printed).slice(-1000),trimmed={};keys.forEach(function(k){trimmed[k]=printed[k];});printed=trimmed;
    try{localStorage.setItem(storage+':print-opened',JSON.stringify(printed));}catch(e){}
  }

  /* Re-colour tickets from the clock so waiting orders escalate without waiting for the next fetch. */
  function refreshTimers(){
    var unaccepted=0;
    tickets.forEach(function(t){
      var minutes=ageMinutes(t.order.created_ts);
      t.age.textContent=ageLabel(minutes);
      var waiting=t.order.status==='new'&&minutes>=unacceptedAfter,late=t.order.status!=='ready'&&minutes>=lateAfter;
      t.node.classList.toggle('is-waiting',waiting);t.node.classList.toggle('is-late',late);
      if(waiting)unaccepted++;
    });
    if(window.jQuery)jQuery(document).trigger('yatoon:unaccepted-orders',[unaccepted]);
  }

  function updateStatus(id,stage,from,undo){
    var body={action:'yatoon_update_order_status',nonce:cfg.nonce,order_id:id,status:stage,from:from};if(undo)body.undo='1';
    return fetch(cfg.ajaxUrl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams(body)})
      .then(function(r){if(!r.ok)throw Error(__('Update failed. Check your connection and sign-in.',D));return r.json();})
      .then(function(res){if(!res.success)throw Error(typeof res.data==='string'?res.data:__('Order update was rejected.',D));});
  }

  function render(orders){
    tickets=[];
    ['new','preparing','ready'].forEach(function(stage){
      var col=document.getElementById('yk-col-'+stage),list=orders.filter(function(o){return o.status===stage;});
      col.replaceChildren();
      document.getElementById('yk-count-'+stage).textContent=list.length;document.getElementById('yk-head-'+stage).textContent=list.length;
      if(!list.length)col.appendChild(el('div','yatoon-kds-empty',__('No orders in this column',D)));
      list.forEach(function(o){
        var ticket=el('article','yatoon-kds-ticket yatoon-kds-ticket-'+stage),head=el('div','yatoon-kds-ticket-head'),name=el('div');
        name.append(el('strong',null,'#'+o.order_number),el('span',null,o.customer_name));
        var age=el('small','yatoon-kds-age');name.append(age);
        head.append(name,el('b',null,o.total_label||o.total));ticket.appendChild(head);
        var where=o.table_label||o.delivery_zone||o.delivery_address;
        if(where)ticket.appendChild(el('div','yatoon-kds-location',where));
        ticket.appendChild(el('div','yatoon-kds-payment',(o.payment_status==='paid'?__('Paid',D):o.payment_method==='cash'?__('Pay at restaurant',D):o.payment_status||__('Check payment',D))));
        var items=el('ul','yatoon-kds-items');
        (o.items||[]).forEach(function(it){
          var li=el('li'),text=el('span',null,it.name);li.append(el('strong',null,it.qty),text);
          (it.modifiers||[]).forEach(function(g){text.append(el('br'),el('small',null,g.group+': '+(g.options||[]).map(function(a){return a.name;}).join(', ')));});
          if(it.special_instructions)text.append(el('br'),el('b',null,it.special_instructions));
          items.appendChild(li);
        });
        ticket.appendChild(items);
        if(o.notes)ticket.appendChild(el('p','yatoon-kds-notes',__('Order note: ',D)+o.notes));
        var meta=el('div','yatoon-kds-meta');meta.append(el('span',null,o.fulfillment_type),el('span',null,o.pickup_slot));ticket.appendChild(meta);
        if(o.kitchen_review)ticket.appendChild(el('p','yatoon-kds-notes',__('Overdue — check status; kitchen workload is still reserved.',D)));
        if(o.estimated_ready_at)ticket.appendChild(el('p','yatoon-kds-eta',sprintf(__('Estimated ready: %s',D),o.estimated_ready_at)));
        var action={new:['preparing',__('Accept & start preparing',D)],preparing:['ready',__('Mark ready',D)],ready:['done',__('Complete',D)]}[stage],button=el('button','yk-btn yk-btn-primary',action[1]);
        button.type='button';
        button.onclick=function(){
          button.disabled=true;
          updateStatus(o.id,action[0],stage,false).then(fetchOrders).catch(function(err){flashNotice(err.message);button.disabled=false;fetchOrders();});
        };
        ticket.appendChild(button);
        var previous={preparing:'new',ready:'preparing'}[stage];
        if(previous&&canUndo){
          var undo=el('button','button yatoon-kds-undo',__('Move back',D));undo.type='button';
          undo.onclick=function(){
            if(!window.confirm(sprintf(__('Move order #%s back one step?',D),o.order_number)))return;
            undo.disabled=true;
            updateStatus(o.id,previous,stage,true).then(fetchOrders).catch(function(err){flashNotice(err.message);undo.disabled=false;fetchOrders();});
          };
          ticket.appendChild(undo);
        }
        var ops=el('button','button yatoon-workflow-open',__('Time, notifications & print',D));ops.type='button';ops.setAttribute('data-order-id',o.id);ticket.appendChild(ops);
        if(o.print_url){var link=el('a','button',__('Print ticket',D));link.href=o.print_url;link.target='_blank';link.rel='noopener noreferrer';ticket.appendChild(link);}
        col.appendChild(ticket);tickets.push({node:ticket,age:age,order:o});printOnce(o);
      });
    });
    refreshTimers();
  }

  function fetchOrders(){
    if(busy)return;busy=true;back.disabled=forward.disabled=true;
    var controller=new AbortController(),timeout=setTimeout(function(){controller.abort();},12000);
    return fetch(cfg.ajaxUrl+'?'+new URLSearchParams({action:'yatoon_kitchen_orders',nonce:cfg.nonce,workflow:1,after_id:cursor}),{signal:controller.signal,cache:'no-store'})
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
      .finally(function(){clearTimeout(timeout);busy=false;back.disabled=!history.length;forward.disabled=!next;clearTimeout(timer);timer=setTimeout(fetchOrders,document.hidden?30000:8000);});
  }
  setInterval(refreshTimers,30000);
  document.addEventListener('visibilitychange',function(){if(!document.hidden)fetchOrders();});
  window.addEventListener('online',fetchOrders);
  window.addEventListener('offline',function(){status.textContent=__('Offline. Existing tickets may be out of date.',D);status.classList.add('is-error');});
  document.addEventListener('yatoon:order-updated',fetchOrders);if(window.jQuery)jQuery(document).on('yatoon:order-updated',fetchOrders);
  fetchOrders();
})();
