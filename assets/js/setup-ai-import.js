/* Setup wizard: upload a menu photo/PDF, let AI read it, then fill the dish rows for review. */
jQuery(function ($) {
  var cfg = window.yatoonAiImport;
  var $box = $('[data-yatoon-ai-import]');
  var $form = $('.yatoon-setup-form');
  if (!cfg || !$box.length || !$form.length) return;
  var $status = $box.find('.yatoon-ai-import-status');
  var $file = $('#yatoon-ai-import-file');
  var allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

  function say(text, isError) {
    $status.text(text).toggleClass('is-error', !!isError);
  }

  function isEmptyRow($row) {
    return !String($row.find('.yatoon-setup-dish-name').val() || '').trim() && !String($row.find('.yatoon-setup-dish-price').val() || '').trim();
  }

  function setCategory($row, name) {
    var $select = $row.find('.yatoon-category-select');
    var match = '';
    $select.find('option').each(function () {
      if (this.value && this.value.toLowerCase() === String(name).toLowerCase()) { match = this.value; }
    });
    $select.val(match).trigger('change');
    if (!match) { $row.find('.yatoon-category-new input').val(name); }
  }

  function fill(dishes) {
    var $list = $form.find('[data-setup-dish-list]');
    $form.find('[name=setup_skip_menu]').prop('checked', false).trigger('change');
    $list.children('.yatoon-setup-dish').each(function () { if (isEmptyRow($(this))) { $(this).remove(); } });
    var $add = $form.find('[data-setup-add-dish]');
    dishes.forEach(function (dish) {
      $add.prop('disabled', false).trigger('click');
      var $row = $list.children('.yatoon-setup-dish').last();
      $row.find('.yatoon-setup-dish-name').val(dish.name);
      $row.find('.yatoon-setup-dish-price').val(dish.price);
      $row.find('.yatoon-setup-dish-description').val(dish.description || '');
      setCategory($row, dish.category || 'Menu');
    });
    if (!$list.children('.yatoon-setup-dish').length) { $add.trigger('click'); }
    $list.find('input').first().trigger('input');
  }

  $file.on('change', function () {
    var file = this.files && this.files[0];
    if (!file) return;
    if (allowed.indexOf(file.type) === -1) { say(cfg.text.badType, true); this.value = ''; return; }
    if (file.size > cfg.maxBytes) { say(cfg.text.tooBig, true); this.value = ''; return; }
    var data = new FormData();
    data.append('action', 'yatoon_setup_ai_menu');
    data.append('nonce', cfg.nonce);
    data.append('menu_file', file);
    var $label = $box.find('label[for=yatoon-ai-import-file]').attr('aria-disabled', 'true').addClass('disabled');
    $file.prop('disabled', true);
    say(cfg.text.reading, false);
    $.ajax({ url: cfg.ajaxurl, method: 'POST', data: data, processData: false, contentType: false, timeout: 180000 })
      .done(function (res) {
        if (!res || !res.success) { say((res && res.data) || cfg.text.failed, true); return; }
        var dishes = (res.data && res.data.dishes) || [];
        if (!dishes.length) { say(cfg.text.none, true); return; }
        fill(dishes);
        say(cfg.text.found.replace('%d', dishes.length), false);
        if ($box[0].scrollIntoView) { $box[0].scrollIntoView({ block: 'start', behavior: 'smooth' }); }
      })
      .fail(function (xhr) {
        say((xhr && xhr.responseJSON && xhr.responseJSON.data) || cfg.text.failed, true);
      })
      .always(function () {
        $label.removeAttr('aria-disabled').removeClass('disabled');
        $file.prop('disabled', false).val('');
      });
  });
});
