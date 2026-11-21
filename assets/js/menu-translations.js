(function($){
  /* Show a status message; when the server supplies link_text/link_url, that phrase becomes a link to the settings page. */
  function showStatus($status, data, fallback){
    var msg=' '+((data&&data.message)||fallback), text=data&&data.link_text, url=data&&data.link_url, at=text?msg.indexOf(text):-1;
    if(at<0||!url){$status.text(msg);return;}
    $status.empty().append(document.createTextNode(msg.slice(0,at)),$('<a>',{href:url,text:text}),document.createTextNode(msg.slice(at+text.length)));
  }
  function field($panel, name){ return $panel.find('[name="item_'+name+'"]'); }
  function sourceCategory(){ return $('#yatoon-item-category').val() || $('[name="item_category"]').val() || ''; }
  $(document).on('click','.yatoon-translate-item',function(){
    var $button=$(this),$panel=$button.closest('.yatoon-translation-fields'),locale=$button.data('locale');
    var modifiers=[]; try{modifiers=JSON.parse($('#yatoon-modifiers-json').val()||'[]');}catch(e){}
    var data={action:'yatoon_translate_menu_item',nonce:yatoonAdmin.nonce,locale:locale,name:$('[name="item_name"]').val(),description:$('[name="item_description"]').val(),category:sourceCategory(),modifiers:JSON.stringify(modifiers)};
    var $status=$panel.find('.yatoon-translation-status');$button.prop('disabled',true);$status.text(wp.i18n.__(" Translating\u2026",'yatoon-menu-online-ordering'));
    $.post(yatoonAdmin.ajaxurl,data).done(function(response){
      if(!response||!response.success){showStatus($status,response&&response.data,wp.i18n.__("Translation failed.",'yatoon-menu-online-ordering'));return;}
      var result=response.data;
      $panel.find('[name="item_translations['+locale+'][name]"]').val(result.name);
      $panel.find('[name="item_translations['+locale+'][description]"]').val(result.description);
      $panel.find('[name="item_translations['+locale+'][category]"]').val(result.category);
      $panel.find('.yatoon-translated-modifiers').val(JSON.stringify(result.modifiers));
      $panel.find('.yatoon-translation-option').each(function(){var gi=Number($(this).attr('data-group')),oi=$(this).attr('data-option'),group=(result.modifiers||[])[gi]||{};$(this).val(oi==null?(group.name||''):(((group.options||[])[Number(oi)]||{}).name||''));});$status.text(wp.i18n.__(" Draft ready. Review before saving.",'yatoon-menu-online-ordering'));
    }).fail(function(xhr){showStatus($status,xhr.responseJSON&&xhr.responseJSON.data,wp.i18n.__("Translation request failed.",'yatoon-menu-online-ordering'));}).always(function(){$button.prop('disabled',false);});
  });


  $(document).on('click','#yatoon-test-translation-key',function(){
    var $button=$(this),$status=$('#yatoon-test-translation-status');
    $button.prop('disabled',true);$status.text(wp.i18n.__(" Testing\u2026",'yatoon-menu-online-ordering'));
    $.post(yatoonAdmin.ajaxurl,{action:'yatoon_test_google_translate',nonce:yatoonAdmin.nonce,api_key:$('#yatoon-google-translate-key').val()})
      .done(function(response){$status.text(response&&response.success?' '+response.data.message:' '+((response&&response.data&&response.data.message)||wp.i18n.__("Connection test failed.",'yatoon-menu-online-ordering')));})
      .fail(function(xhr){$status.text(' '+((xhr.responseJSON&&xhr.responseJSON.data&&xhr.responseJSON.data.message)||wp.i18n.__("Connection test failed.",'yatoon-menu-online-ordering')));})
      .always(function(){$button.prop('disabled',false);});
  });
  $(document).on('click','#yatoon-translate-all-menu',function(){
    var $button=$(this),$status=$('#yatoon-translate-all-status');$button.prop('disabled',true);
    $.post(yatoonAdmin.ajaxurl,{action:'yatoon_translation_start',nonce:yatoonAdmin.nonce}).done(function(r){$status.text(r.success?r.data.message:((r.data||{}).message||wp.i18n.__(wp.i18n.__("Translation failed.",'yatoon-menu-online-ordering'),'yatoon-menu-online-ordering')));}).always(function(){$button.prop('disabled',false);});
  });
})(jQuery);

    (function ($) {
      'use strict';
      /* Add a language to this dish: reveal its (already rendered) fields and drop it from the picker. */
      $(document).on('click', '.yatoon-translation-add-button', function () {
        var $wrap = $(this).closest('.yatoon-translation-add'), $select = $wrap.find('.yatoon-translation-add-select'), code = $select.val();
        if (!code) { $select.trigger('focus'); return; }
        var $panel = $wrap.parent().find('details.yatoon-translation-locale').filter(function () { return $(this).attr('data-locale') === code; }).first();
        $panel.prop('hidden', false).prop('open', true);
        $select.find('option').filter(function () { return this.value === code; }).remove();
        $select.val('');
        if ($select.find('option').length < 2) { $wrap.prop('hidden', true); }
        $panel.find('input[type=text]').first().trigger('focus');
      });
    })(jQuery);
    