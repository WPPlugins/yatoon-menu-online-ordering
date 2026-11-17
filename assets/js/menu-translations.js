(function($){
  function field($panel, name){ return $panel.find('[name="item_'+name+'"]'); }
  function sourceCategory(){ return $('#yatoon-item-category').val() || $('[name="item_category"]').val() || ''; }
  $(document).on('click','.yatoon-translate-item',function(){
    var $button=$(this),$panel=$button.closest('.yatoon-translation-fields'),locale=$button.data('locale');
    var modifiers=[]; try{modifiers=JSON.parse($('#yatoon-modifiers-json').val()||'[]');}catch(e){}
    var data={action:'yatoon_translate_menu_item',nonce:yatoonAdmin.nonce,locale:locale,name:$('[name="item_name"]').val(),description:$('[name="item_description"]').val(),category:sourceCategory(),modifiers:JSON.stringify(modifiers)};
    var $status=$panel.find('.yatoon-translation-status');$button.prop('disabled',true);$status.text(wp.i18n.__(" Translating\u2026",'yatoon-menu-online-ordering'));
    $.post(yatoonAdmin.ajaxurl,data).done(function(response){
      if(!response||!response.success){$status.text(' '+((response&&response.data&&response.data.message)||wp.i18n.__("Translation failed.",'yatoon-menu-online-ordering')));return;}
      var result=response.data;
      $panel.find('[name="item_translations['+locale+'][name]"]').val(result.name);
      $panel.find('[name="item_translations['+locale+'][description]"]').val(result.description);
      $panel.find('[name="item_translations['+locale+'][category]"]').val(result.category);
      $panel.find('.yatoon-translated-modifiers').val(JSON.stringify(result.modifiers));
      $panel.find('.yatoon-translation-option').each(function(){var gi=Number($(this).attr('data-group')),oi=$(this).attr('data-option'),group=(result.modifiers||[])[gi]||{};$(this).val(oi==null?(group.name||''):(((group.options||[])[Number(oi)]||{}).name||''));});$status.text(wp.i18n.__(" Draft ready. Review before saving.",'yatoon-menu-online-ordering'));
    }).fail(function(xhr){$status.text(' '+((xhr.responseJSON&&xhr.responseJSON.data&&xhr.responseJSON.data.message)||wp.i18n.__("Translation request failed.",'yatoon-menu-online-ordering')));}).always(function(){$button.prop('disabled',false);});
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
