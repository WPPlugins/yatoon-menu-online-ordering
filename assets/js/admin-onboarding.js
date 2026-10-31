/* Shared setup and currency controls; no payment credentials are stored in the browser. */
jQuery(function ($) {
  function updateCurrency(select) {
    var $picker = $(select).closest('.yatoon-currency-picker'), option = select.options[select.selectedIndex];
    if (!option) return;
    var symbol = option.getAttribute('data-symbol') || option.value, decimals = parseInt(option.getAttribute('data-decimals'), 10) || 0;
    $picker.find('[name=currency_symbol]').val(symbol);
    $picker.find('[name=currency_decimals]').val(decimals);
    var amount = (1234.5).toLocaleString(undefined, {minimumFractionDigits:decimals, maximumFractionDigits:decimals});
    $picker.find('.yatoon-currency-example').text('Example: ' + (($picker.closest('form').find('[name=currency_position]').val() || $picker.attr('data-position')) === 'right' ? amount + ' ' + symbol : symbol + amount) + ' · ' + option.value);
  }
  $('.yatoon-currency-select').each(function () { updateCurrency(this); }).on('change', function () { updateCurrency(this); });
  $('[name=currency_position]').on('change',function(){ $('.yatoon-currency-select').each(function(){ updateCurrency(this); }); });

  function initCategoryPicker($picker) {
    var isNew = $picker.find('.yatoon-category-select').val() === '';
    $picker.find('.yatoon-category-new').toggle(isNew);
    $picker.find('.yatoon-category-new input').prop('disabled', !isNew).prop('required', isNew && $picker.attr('data-category-required') === '1');
  }
  $('.yatoon-category-picker').each(function(){initCategoryPicker($(this));});
  $(document).on('change','.yatoon-category-select',function(){initCategoryPicker($(this).closest('.yatoon-category-picker'));});

  var $form = $('.yatoon-setup-form');
  if (!$form.length) return;
  var $steps = $form.find('[data-setup-step]'), current = 0;
  $form.attr('novalidate', 'novalidate');

  var $dishList = $form.find('[data-setup-dish-list]'), dishIndex = $dishList.children().length;
  function refreshDishes() {
    var skip = $form.find('[name=setup_skip_menu]').is(':checked');
    var hasItems = $form.find('.yatoon-setup-dishes').attr('data-has-items') === '1';
    var $rows = $dishList.children('.yatoon-setup-dish');
    $rows.each(function(index){
      var $row=$(this), filled=false;
      $row.find('input,select').each(function(){if(String($(this).val()||'').trim()!=='')filled=true;});
      var needed=!skip && (filled || (!hasItems && index===0));
      $row.find('input,select').prop('disabled',skip);
      $row.find('.yatoon-setup-dish-name,.yatoon-setup-dish-price').prop('required',needed);
      $row.find('.yatoon-category-picker').attr('data-category-required',needed?'1':'0').each(function(){initCategoryPicker($(this));});
      if(skip)$row.find('input,select').prop('disabled',true);
    });
    $form.find('[data-setup-add-dish]').prop('disabled',skip || $rows.length>=200);
    updateDishCurrency();
  }
  function updateDishCurrency() {
    var option=$form.find('.yatoon-currency-select option:selected')[0];
    if(!option)return;
    $form.find('.yatoon-setup-price-symbol').text(option.getAttribute('data-symbol')||option.value);
    $form.find('.yatoon-setup-dish-price').attr('step',parseInt(option.getAttribute('data-decimals'),10)===0?'1':'0.01');
  }
  function addDish() {
    if($dishList.children().length>=200)return;
    var template=document.getElementById('yatoon-setup-dish-template');
    if(!template)return;
    $dishList.append(template.innerHTML.replace(/__INDEX__/g,String(dishIndex++)));
    refreshDishes();
  }
  $form.on('click','[data-setup-add-dish]',function(){addDish();$dishList.children().last().find('input').first().trigger('focus');});
  $form.on('click','.yatoon-setup-remove-dish',function(){ $(this).closest('.yatoon-setup-dish').remove();if(!$dishList.children().length)addDish();refreshDishes(); });
  $form.on('input change','.yatoon-setup-dish input,.yatoon-setup-dish select,[name=setup_skip_menu]',refreshDishes);
  $form.find('.yatoon-currency-select').on('change',updateDishCurrency);
  refreshDishes();

  function show(index) {
    current = Math.max(0, Math.min($steps.length - 1, index));
    $steps.prop('hidden', true).eq(current).prop('hidden', false);
    $('.yatoon-setup-progress li').removeClass('is-current').removeAttr('aria-current').eq(current).addClass('is-current').attr('aria-current','step');
    $steps.eq(current).find('h2').attr('tabindex','-1');
    if (index !== 0 || $form.data('started')) { $steps.eq(current).find('h2')[0].focus(); }
    $form.data('started',true);
    $form.find('[data-setup-back]').prop('hidden', current === 0);
    $form.find('[data-setup-next]').prop('hidden', current === $steps.length - 1);
    $form.find('[name=yatoon_setup_save]').prop('hidden', current !== $steps.length - 1);
    if (current === $steps.length - 1) {
      var dishCount=$form.find('[name=setup_skip_menu]').is(':checked')?0:$dishList.find('.yatoon-setup-dish-name').filter(function(){return $.trim($(this).val())!=='';}).length;
      var $summary = $('#yatoon-setup-review');
      $summary.empty().append($('<li>').text('Restaurant: '+($form.find('[name=restaurant_name]').val() || 'Not set')))
        .append($('<li>').text('Currency: '+$form.find('[name=currency_code] option:selected').text()))
        .append($('<li>').text(dishCount ? 'New dishes to add: '+dishCount : 'Keep existing dishes; add more later.'))
        .append($('<li>').text($form.find('[name=create_pages]').is(':checked') ? 'Create or reuse your ordering and tracking pages.' : 'Keep your existing page setup.'))
        .append($('<li>').text($form.find('[name=ordering_enabled]').is(':checked') ? 'Accept pickup orders after saving.' : 'Keep checkout off until you are ready.'));
    }
  }
  function validStep(index) {
    refreshDishes();
    var valid = true;
    $steps.eq(index).find('input,select,textarea').each(function () { if (!this.checkValidity()) { valid = false; show(index); this.reportValidity(); return false; } });
    return valid;
  }
  $form.find('[data-setup-next]').on('click',function(){ if(validStep(current))show(current+1); });
  $form.find('[data-setup-back]').on('click',function(){ show(current-1); });
  $form.on('submit',function(e){if(current<$steps.length-1){e.preventDefault();if(validStep(current))show(current+1);return;}for(var i=0;i<$steps.length;i++){if(!validStep(i)){e.preventDefault();return;}}});
  show(0);
});
