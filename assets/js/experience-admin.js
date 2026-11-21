(function($){'use strict';$(function(){
  var categoryForm=document.getElementById('yatoon-category-order-form');
  if(categoryForm){
    var categoryPositions=Array.prototype.slice.call(document.querySelectorAll('[data-category-position]'));
    categoryPositions.forEach(function(input){
      input.addEventListener('change',function(){
        if(!input.checkValidity()){input.reportValidity();return;}
        var current=categoryPositions.indexOf(input),target=Number(input.value)-1;
        input.value=target+1;
        if(current===target)return;
        categoryPositions.splice(current,1);
        categoryPositions.splice(target,0,input);
        categoryPositions.forEach(function(field,index){field.value=index+1;});
        var status=document.getElementById('yatoon-category-order-status');
        if(status)status.textContent=status.getAttribute('data-changed-message');
      });
    });
  }
  var $list=$('.yatoon-menu-manager-list'), saving=false;
  function saveOrder(before){if(saving)return;saving=true;var ids=$list.find('[data-menu-id]').map(function(){return $(this).data('menu-id');}).get();$('.yatoon-sort-status').text('Saving menu order…');$.post(yatoonAdmin.ajaxurl,{action:'yatoon_sort_menu',nonce:yatoonAdmin.nonce,ids:ids}).done(function(res){if(!res.success){before.forEach(function(node){$list.append(node);});$('.yatoon-sort-status').text(res.data||'Order could not be saved.');}else $('.yatoon-sort-status').text('Menu order saved.');}).fail(function(){before.forEach(function(node){$list.append(node);});$('.yatoon-sort-status').text('Connection lost. Original order restored.');}).always(function(){saving=false;});}
  if($list.length&&$.fn.sortable){var before=[];$list.sortable({items:'> .yatoon-manager-item',handle:'.yatoon-menu-drag',placeholder:'yatoon-sort-placeholder',start:function(){before=$list.children().toArray();},update:function(){saveOrder(before);},cancel:'input,select,a,form'});}
  $list.on('click','[data-move]',function(){if(saving)return;var before=$list.children().toArray(),$item=$(this).closest('[data-menu-id]');if($(this).data('move')<0){var $prev=$item.prev('[data-menu-id]');if(!$prev.length)return;$item.insertBefore($prev);}else{var $next=$item.next('[data-menu-id]');if(!$next.length)return;$item.insertAfter($next);}saveOrder(before);$(this).trigger('focus');});
  $('.yatoon-menu-bulk select[name="menu_action"]').on('change',function(){$('.yatoon-bulk-category').toggle($(this).val()==='move');}).trigger('change');
  $('.yatoon-menu-bulk').on('submit',function(e){var n=$('input[form="yatoon-menu-bulk"]:checked').length;if(!n){e.preventDefault();$('.yatoon-sort-status').text('Select at least one dish first.');return;}if(!window.confirm('Apply this action to '+n+' selected dishes?'))e.preventDefault();});
  $('.yatoon-menu-delete').on('click',function(e){if(!window.confirm('Delete this dish? Previous order records are kept.'))e.preventDefault();});
  function stockToggle(){var unlimited=$('input[name="item_unlimited"]').prop('checked');$('input[name="item_stock"]').prop('disabled',unlimited);}$('input[name="item_unlimited"]').on('change',stockToggle);stockToggle();
  var $rows=$('.yatoon-item-editor .form-table > tbody > tr');
  var $advanced=$rows.filter(function(){return $(this).find('[name="item_order"],[name="item_max_per_order"],[name="item_location_keys"],input[type="time"]').length;});
  if($advanced.length){var $details=$('<details class="yatoon-editor-advanced"><summary>Availability, limits & sorting</summary><table class="form-table"><tbody></tbody></table></details>');$details.insertAfter($rows.closest('table').first());$details.find('tbody').append($advanced);}
});})(jQuery);

/* Menu list: filter dishes as you type (name, description, category, tags, translations). */
(function ($) {
  'use strict';
  $(function () {
    var $input = $('input[data-yatoon-live-search]');
    if (!$input.length) { return; }
    var $items = $('.yatoon-menu-manager-list .yatoon-manager-item');
    var $count = $('.yatoon-menu-count');
    var $none = $('.yatoon-menu-nomatch');
    function run() {
      var words = $.trim($input.val()).toLowerCase().split(/\s+/).filter(Boolean);
      var shown = 0;
      $items.each(function () {
        var text = String($(this).attr('data-search') || ''), ok = true, i;
        for (i = 0; i < words.length; i++) { if (text.indexOf(words[i]) === -1) { ok = false; break; } }
        $(this).css('display', ok ? '' : 'none');
        if (ok) { shown++; } else { $(this).find('input[type="checkbox"]').prop('checked', false); }
      });
      if ($count.length) { $count.text((words.length ? shown : $count.data('total')) + ' ' + $count.data('label')); }
      $none.css('display', shown ? 'none' : 'block');
    }
    $input.on('input search', run).on('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); }
      if (e.key === 'Escape') { $input.val(''); run(); }
    });
    run();
  });
}(jQuery));
