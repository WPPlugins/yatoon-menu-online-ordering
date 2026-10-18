(function($){
 'use strict';
 var __=wp.i18n.__,sprintf=wp.i18n.sprintf,translationActive=false;
 function t(s){return __(s,'yatoon-menu-online-ordering');}
 function request(action,data){return $.post(yatoonAdmin.ajaxurl,$.extend({action:action,nonce:yatoonAdmin.nonce},data||{}));}
 function setStatus(message){$('#yatoon-translation-progress').text(message);}
 function finish(message){translationActive=false;setStatus(message);$('#yatoon-queue-menu-translations').prop('disabled',false);}
 function coverage(){
  if(!$('#yatoon-translation-coverage').length)return;
  request('yatoon_translation_coverage').done(function(r){
   if(!r.success)return;
   var languages=r.data.languages||r.data,jobs=r.data.jobs||{pending:0,processing:0,failed:0},$box=$('#yatoon-translation-coverage').empty(),$table=$('<table class="widefat"><thead><tr></tr></thead><tbody></tbody></table>').appendTo($box),total=0,complete=0,allUiReady=true,count=0,remaining=Number(jobs.pending||0)+Number(jobs.processing||0),failed=Number(jobs.failed||0);
   [t('Language'),t('Translated'),t('Outdated'),t('Manual'),t('Interface ready')].forEach(function(s){$('<th>').text(s).appendTo($table.find('thead tr'));});
   Object.keys(languages).forEach(function(locale){var row=languages[locale],fresh=Math.max(0,Number(row.translated||0)-Number(row.stale||0))+Number(row.manual||0);total+=Number(row.total||0);complete+=Math.min(Number(row.total||0),fresh);allUiReady=allUiReady&&!!row.ui_ready;count++;var $tr=$('<tr>').appendTo($table.find('tbody'));[row.label,row.translated+' / '+row.total,row.stale,row.manual,row.ui_ready?t('Ready'):t('Pending')].forEach(function(s){$('<td>').text(s).appendTo($tr);});});
   if(!translationActive&&(remaining>0||failed>0)){translationActive=remaining>0;$('#yatoon-queue-menu-translations').prop('disabled',translationActive);if(translationActive)setStatus(t('Translation is already running. Progress will update automatically below.'));else setStatus(sprintf(t('Some translation tasks failed (%d). Open Background tasks and retries to retry them.'),failed));}
   if(!translationActive)return;
   if(remaining===0&&failed>0){finish(sprintf(t('Translation stopped with %d failed tasks. Open Background tasks and retries to retry them.'),failed));return;}
   if(remaining===0&&failed===0&&complete>=total&&allUiReady){finish(t('Translation complete. All selected menu languages and interface tasks are finished.'));return;}
   if(remaining===0&&failed===0&&complete>=total&&!allUiReady){finish(t('Menu translations are complete, but some interface catalogues are still pending. Check Background tasks and retries.'));return;}
   if(remaining===0&&failed===0&&complete<total){finish(sprintf(t('The queue is empty, but %1$d menu translations remain incomplete across %2$d languages. Check Background tasks and retries.'),total-complete,count));return;}
   if(complete>=total){setStatus(sprintf(t('Menu translations are complete. Finishing interface translations: %d background tasks remaining.'),remaining));return;}
   setStatus(sprintf(t('Translation in progress: %1$d of %2$d menu translations complete across %3$d languages; %4$d background tasks remaining.'),complete,total,count,remaining));
  });
 }
 $(function(){coverage();if($('#yatoon-translation-coverage').length)setInterval(function(){if(!document.hidden)coverage();},12000);});
 $(document).on('click','#yatoon-queue-menu-translations',function(){var $button=$(this);translationActive=true;$button.prop('disabled',true);setStatus(t('Starting the full menu and interface translation…'));request('yatoon_translation_start').done(function(r){if(!r.success){finish((r.data||{}).message||t('Could not start translation.'));return;}setStatus(sprintf(t('Translation started. %d menu item-language pairs checked. Missing or outdated entries are being translated; progress updates automatically and this may take several minutes.'),Number(r.data.queued||0)));coverage();}).fail(function(xhr){finish(((xhr.responseJSON||{}).data||{}).message||t('Could not start translation.'));});});
 $(document).on('input','.yatoon-translation-option',function(){var $panel=$(this).closest('.yatoon-translation-fields'),raw=$panel.find('.yatoon-translated-modifiers').val(),mods=[];try{mods=JSON.parse(raw||'[]');}catch(e){}var gi=Number($(this).attr('data-group')),oi=$(this).attr('data-option');if(!mods[gi])mods[gi]={name:'',options:[]};if(oi==null)mods[gi].name=$(this).val();else{oi=Number(oi);if(!mods[gi].options)mods[gi].options=[];if(!mods[gi].options[oi])mods[gi].options[oi]={name:''};mods[gi].options[oi].name=$(this).val();}$panel.find('.yatoon-translated-modifiers').val(JSON.stringify(mods));});
 $(document).on('click','#yatoon-build-combo',function(){var groups=[],valid=true;$('.yatoon-combo-builder [data-combo]').each(function(){var options=$(this).val().split(/\r?\n/).map(function(s){return s.trim();}).filter(Boolean);if(!options.length){valid=false;return;}groups.push({name:$(this).attr('data-label'),required:true,max:1,options:options.map(function(name){return {name:name,price:0};})});});if(!valid){window.alert(t('Enter at least one choice for each combo group.'));return;}if(!window.confirm(t('Replace the current option groups with these combo choices?')))return;$(document).trigger('yatoon:load-modifiers',[groups]);});
})(jQuery);
