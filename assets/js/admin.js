function yatoonAdminLabel(text){return jQuery('<span>').text(wp.i18n.__(text,'yatoon-menu-online-ordering')).html();}
(function ($) {
  'use strict';

  /* ---- Media Uploader ---- */
  var mediaFrame;
  $('#yatoon-media-btn').on('click', function (e) {
    e.preventDefault();
    if (mediaFrame) { mediaFrame.open(); return; }
    mediaFrame = wp.media({ title: wp.i18n.__("Choose Item Image",'yatoon-menu-online-ordering'), button: { text: wp.i18n.__("Use this image",'yatoon-menu-online-ordering') }, multiple: false });
    mediaFrame.on('select', function () {
      var attachment = mediaFrame.state().get('selection').first().toJSON();
      $('#yatoon-image-url').val(attachment.url);
      $('#yatoon-preview').attr('src', attachment.url).show();
    });
    mediaFrame.open();
  });

  /* ---- Restaurant logo media picker ---- */
  var restaurantLogoFrame;
  $(document).on('click', '.yatoon-restaurant-logo-select', function (e) {
    e.preventDefault();
    if (restaurantLogoFrame) { restaurantLogoFrame.open(); return; }
    restaurantLogoFrame = wp.media({
      title: wp.i18n.__("Choose restaurant logo",'yatoon-menu-online-ordering'),
      button: { text: wp.i18n.__("Use this logo",'yatoon-menu-online-ordering') },
      multiple: false,
      library: { type: 'image' }
    });
    restaurantLogoFrame.on('select', function () {
      var attachment = restaurantLogoFrame.state().get('selection').first().toJSON();
      $('#restaurant_logo_id').val(attachment.id);
      $('.yatoon-logo-preview').attr('src', attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url).prop('hidden', false);
      $('.yatoon-restaurant-logo-remove').prop('hidden', false);
    });
    restaurantLogoFrame.open();
  });
  $(document).on('click', '.yatoon-restaurant-logo-remove', function (e) {
    e.preventDefault();
    $('#restaurant_logo_id').val('0');
    $('.yatoon-logo-preview').attr('src', '').prop('hidden', true);
    $(this).prop('hidden', true);
  });

  /* ---- Order status buttons ---- */
  $(document).on('click', '.yatoon-status-btn, .yatoon-ready-btn', function () {
    var $btn   = $(this);
    var id     = $btn.data('id');
    var status = $btn.data('status') || 'ready';
    var label  = $btn.text();
    $btn.text(wp.i18n.__("Updating...",'yatoon-menu-online-ordering')).prop('disabled', true);
    $.post(yatoonAdmin.ajaxurl, {
      action:   'yatoon_update_order_status',
      nonce:    yatoonAdmin.nonce,
      order_id: id,
      status:   status,
      from:     $btn.data('from') || '',
    }, function (res) {
      if (res.success) { location.reload(); }
      else {
        alert(res.data || wp.i18n.__("The order could not be updated.",'yatoon-menu-online-ordering'));
        // Another terminal may have moved it already: always show the current state.
        location.reload();
      }
    }).fail(function () {
      alert(wp.i18n.__("Could not reach the server. Check your connection and try again.",'yatoon-menu-online-ordering'));
      $btn.text(label).prop('disabled', false);
    });
  });

  /* ---- Toggle featured ---- */
  $(document).on('click', '.yatoon-feat-toggle', function () {
    var $btn  = $(this);
    var id    = $btn.data('id');
    var nonce = $btn.data('nonce');
    $btn.prop('disabled', true);
    $.post(yatoonAdmin.ajaxurl, {
      action:  'yatoon_menu_toggle_featured',
      nonce:   nonce,
      item_id: id,
    }, function (res) {
      if (res.success) {
        var featured = res.data.featured;
        $btn.css('opacity', featured ? '1' : '0.3')
            .toggleClass('is-featured', featured);
      } else {
        alert(wp.i18n.__("Error: ",'yatoon-menu-online-ordering') + (res.data || wp.i18n.__("Unknown error",'yatoon-menu-online-ordering')));
      }
      $btn.prop('disabled', false);
    });
  });

  /* ---- Delete order ---- */
  $(document).on('click', '.yatoon-delete-order-btn', function () {
    if (!confirm(wp.i18n.__("Delete this order?",'yatoon-menu-online-ordering'))) return;
    var $btn = $(this);
    var id   = $btn.data('id');
    $.post(yatoonAdmin.ajaxurl, {
      action:   'yatoon_delete_order',
      nonce:    yatoonAdmin.nonce,
      order_id: id,
    }, function (res) {
      if (res.success) $btn.closest('.yatoon-order-card').fadeOut(300, function () { $(this).remove(); });
    });
  });

  /* ---- Tag checkboxes 鈫?hidden field sync ---- */
  function syncTagsHidden() {
    var selected = [];
    $('input[name="item_tags_cb[]"]:checked').each(function () {
      selected.push($(this).val());
    });
    $('#yatoon-tags-hidden').val(selected.join(','));
  }
  $(document).on('change', 'input[name="item_tags_cb[]"]', syncTagsHidden);

  /* ---- Hero promo toggle ---- */
  $('input[name="hero_enabled"]').on('change', function () {
    $('#yatoon-hero-fields').toggle(this.checked);
  });

  /* ---- Twilio SMS toggle ---- */
  $('input[name="sms_enabled"]').not('[disabled]').on('change', function () {
    $('#yatoon-twilio-fields').toggle(this.checked);
  });

  /* ---- Coupon Manager ---- */
  var couponRowTpl = '<tr class="yatoon-coupon-row" style="border-bottom:1px solid #f0f0f0">' +
    '<td style="padding:6px 10px"><input type="text" class="yc-code" style="width:100%;font-family:monospace;font-weight:600;text-transform:uppercase" placeholder="' + yatoonAdminLabel("CODE") + '"></td>' +
    '<td style="padding:6px 10px"><select class="yc-type" style="width:100%"><option value="percent">' + yatoonAdminLabel("% Off") + '</option><option value="fixed">' + yatoonAdminLabel("$ Fixed") + '</option></select></td>' +
    '<td style="padding:6px 10px"><input type="number" class="yc-amount" step="0.01" min="0" style="width:100%" value="0"></td>' +
    '<td style="padding:6px 10px"><input type="number" class="yc-min" step="0.01" min="0" style="width:100%" value="0"></td>' +
    '<td style="padding:6px 10px"><input type="text" class="yc-label" style="width:100%" placeholder="' + yatoonAdminLabel("Description") + '"></td>' +
    '<td style="padding:6px 10px;text-align:center"><button type="button" class="yatoon-del-coupon button" style="color:#d63638;border-color:#d63638;padding:2px 8px">' + yatoonAdminLabel("Remove") + '</button></td>' +
    '</tr>';

  $('#yatoon-add-coupon').on('click', function () {
    $('#yatoon-coupon-rows').append(couponRowTpl);
  });

  $(document).on('click', '.yatoon-del-coupon', function () {
    $(this).closest('tr').fadeOut(200, function () { $(this).remove(); });
  });

  /* Serialize coupon rows 鈫?hidden field before form submit */
  $('form').on('submit', function () {
    var lines = [];
    $('#yatoon-coupon-rows .yatoon-coupon-row').each(function () {
      var code   = $(this).find('.yc-code').val().trim().toUpperCase();
      var type   = $(this).find('.yc-type').val();
      var amount = $(this).find('.yc-amount').val().trim();
      var min    = $(this).find('.yc-min').val().trim() || '0';
      var label  = $(this).find('.yc-label').val().trim();
      if (code && amount) {
        lines.push([code, type, amount, min, label || code].join('|'));
      }
    });
    $('#yatoon-coupon-rules-hidden').val(lines.join('\n'));
    syncTagsHidden();
  });


  $(document).on('change', 'input[name="grid_columns"]', function () {
    $('.yatoon-col-option').removeClass('selected');
    $(this).closest('.yatoon-col-option').addClass('selected');
  });

  /* ---- Industry template picker highlight ---- */
  $(document).on('change', 'input[name="industry_template"]', function () {
    $('.yatoon-template-option').removeClass('is-selected');
    $(this).closest('.yatoon-template-option').addClass('is-selected');
  });

  /* ---- Radius picker highlight ---- */
  $(document).on('change', 'input[name="tab_radius"], input[name="btn_radius"]', function () {
    $(this).closest('.yatoon-radius-picker').find('.yatoon-radius-option').removeClass('selected');
    $(this).closest('.yatoon-radius-option').addClass('selected');
  });

  /* ---- Font size slider ---- */
  $('input[name=tab_fontsize]').on('input', function () {
    $('#tab_fontsize_val').text($(this).val() + 'px');
    updatePreview();
  });

  /* ---- Live theme preview ---- */
  function updatePreview() {
    var navBg       = $('input[name=nav_bg]').val()           || '#ffffff';
    var tabBg       = $('input[name=tab_bg]').val()           || '#f0f0f0';
    var tabColor    = $('input[name=tab_color]').val()        || '#333333';
    var activeBg    = $('input[name=tab_active_bg]').val()    || '#111111';
    var activeColor = $('input[name=tab_active_color]').val() || '#ffffff';
    var radius      = $('input[name=tab_radius]:checked').val()  || 24;
    var fontSize    = $('input[name=tab_fontsize]').val()       || 13;
    var headColor   = $('input[name=heading_color]').val()    || '#000000';
    var lineColor   = $('input[name=heading_line]').val()     || '#000000';
    var priceColor  = $('input[name=price_color]').val()      || '#000000';
    var btnBg       = $('input[name=btn_bg]').val()           || '#111111';
    var btnColor    = $('input[name=btn_color]').val()        || '#ffffff';
    var btnRadius   = $('input[name=btn_radius]:checked').val() || 6;

    // Nav bar bg
    $('#yatoon-nav-preview').css('background', navBg);

    // Tabs
    $('.yatoon-preview-tab').css({ borderRadius: radius + 'px', fontSize: fontSize + 'px', padding: '8px 16px', fontWeight: 700, display:'inline-block', cursor:'pointer' });
    $('.yatoon-preview-tab:first-child').css({ background: activeBg, color: activeColor });
    $('.yatoon-preview-tab:not(:first-child)').css({ background: tabBg, color: tabColor });

    // Heading
    $('.yatoon-preview-heading-wrap').css('borderBottomColor', lineColor);
    $('.yatoon-preview-heading-wrap span').css('color', headColor);

    // Price
    $('.yatoon-preview-price').css('color', priceColor);

    // Button
    $('.yatoon-preview-btn').css({ background: btnBg, color: btnColor, borderRadius: btnRadius + 'px', border: 'none', padding: '10px 20px', fontWeight: 700, fontSize: '14px', width: '100%', cursor: 'pointer' });

    // Update hex labels
    $('input[type=color]').each(function () {
      $(this).next('.yatoon-color-label').text($(this).val());
    });
  }

  $(document).on('input change', 'input[type=color], input[name=tab_radius], input[name=btn_radius]', updatePreview);

  /* ---- Visual rule editors ---- */
  var ruleSchemas = {
    locations: [
      ['key', wp.i18n.__("Key",'yatoon-menu-online-ordering'), 'text'], ['name', wp.i18n.__("Name",'yatoon-menu-online-ordering'), 'text'], ['hours', wp.i18n.__("Hours",'yatoon-menu-online-ordering'), 'text'], ['address', wp.i18n.__("Address",'yatoon-menu-online-ordering'), 'text']
    ],
    delivery_zones: [
      ['name', wp.i18n.__("Zone",'yatoon-menu-online-ordering'), 'text'], ['matches', wp.i18n.__("ZIP / Keywords",'yatoon-menu-online-ordering'), 'text'], ['minimum', wp.i18n.__("Min",'yatoon-menu-online-ordering'), 'number'], ['fee', wp.i18n.__("Fee",'yatoon-menu-online-ordering'), 'number'], ['eta', wp.i18n.__("ETA",'yatoon-menu-online-ordering'), 'text']
    ],
    closed_dates: [
      ['date', wp.i18n.__("Date",'yatoon-menu-online-ordering'), 'date'], ['message', wp.i18n.__("Message",'yatoon-menu-online-ordering'), 'text']
    ],
    reservation_slots: [
      ['time', wp.i18n.__("Time",'yatoon-menu-online-ordering'), 'time']
    ],
    qr_tables: [
      ['label', wp.i18n.__("Table / Spot",'yatoon-menu-online-ordering'), 'text']
    ]
  };

  function splitLines(value, kind) {
    if (kind === 'reservation_slots') {
      return (value || '').split(',').map(function (line) { return line.trim(); }).filter(Boolean);
    }
    return (value || '').split(/\r?\n/).map(function (line) { return line.trim(); }).filter(Boolean);
  }

  function renderRuleEditor($editor) {
    var kind = $editor.data('kind');
    var schema = ruleSchemas[kind];
    var $target = $('#' + $editor.data('target'));
    if (!schema || !$target.length) return;

    $target.addClass('yatoon-raw-rules-collapsed');
    var rows = splitLines($target.val(), kind);
    if (!rows.length) rows = [''];
    var html = '<div class="yatoon-rule-table"><div class="yatoon-rule-head">';
    schema.forEach(function (field) { html += '<span>' + field[1] + '</span>'; });
    html += '<span></span></div><div class="yatoon-rule-body">';
    rows.forEach(function (line) {
      html += ruleRowHtml(schema, kind, line);
    });
    html += '</div><button type="button" class="button yatoon-rule-add">' + yatoonAdminLabel("Add Row") + '</button> <button type="button" class="button-link yatoon-rule-toggle">' + yatoonAdminLabel("Show raw rules") + '</button></div>';
    $editor.html(html);
    syncRuleEditor($editor);
  }

  function ruleRowHtml(schema, kind, line) {
    var parts = kind === 'reservation_slots' || kind === 'qr_tables' ? [line] : line.split('|');
    var html = '<div class="yatoon-rule-row">';
    schema.forEach(function (field, index) {
      var type = field[2] || 'text';
      var step = type === 'number' ? ' step="0.01" min="0"' : '';
      html += '<input type="' + type + '" class="yatoon-rule-field" data-index="' + index + '"' + step + ' value="' + escAttr(parts[index] || '') + '">';
    });
    html += '<button type="button" class="button yatoon-rule-remove">' + yatoonAdminLabel("Remove") + '</button></div>';
    return html;
  }

  function escAttr(value) {
    return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  }

  function syncRuleEditor($editor) {
    var kind = $editor.data('kind');
    var $target = $('#' + $editor.data('target'));
    var lines = [];
    $editor.find('.yatoon-rule-row').each(function () {
      var values = [];
      $(this).find('.yatoon-rule-field').each(function () {
        values.push($(this).val().trim());
      });
      if (values.some(Boolean)) {
        lines.push(kind === 'reservation_slots' || kind === 'qr_tables' ? values[0] : values.join('|'));
      }
    });
    $target.val(kind === 'reservation_slots' ? lines.join(',') : lines.join('\n'));
  }

  $('.yatoon-rule-editor').each(function () { renderRuleEditor($(this)); });
  $(document).on('input change', '.yatoon-rule-field', function () { syncRuleEditor($(this).closest('.yatoon-rule-editor')); });
  $(document).on('click', '.yatoon-rule-add', function () {
    var $editor = $(this).closest('.yatoon-rule-editor');
    $editor.find('.yatoon-rule-body').append(ruleRowHtml(ruleSchemas[$editor.data('kind')], $editor.data('kind'), ''));
    syncRuleEditor($editor);
  });
  $(document).on('click', '.yatoon-rule-remove', function () {
    var $editor = $(this).closest('.yatoon-rule-editor');
    $(this).closest('.yatoon-rule-row').remove();
    syncRuleEditor($editor);
  });
  $(document).on('click', '.yatoon-rule-toggle', function () {
    var $editor = $(this).closest('.yatoon-rule-editor');
    var $target = $('#' + $editor.data('target'));
    $target.toggleClass('yatoon-raw-rules-collapsed');
    $(this).text($target.hasClass('yatoon-raw-rules-collapsed') ? wp.i18n.__("Show raw rules",'yatoon-menu-online-ordering') : wp.i18n.__("Hide raw rules",'yatoon-menu-online-ordering'));
  });

}(jQuery));

/* Modifier Visual Builder */
(function ($) {
  'use strict';

  var $builder = $('#yatoon-modifier-builder');
  var $hidden  = $('#yatoon-modifiers-json');
  if (!$builder.length) return;

  var groups = [];
  try { groups = JSON.parse($hidden.val() || '[]'); } catch (e) { groups = []; }
  if (!Array.isArray(groups)) groups = [];

  function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function renderBuilder() {
    var html = '';
    if (!groups.length) {
      html = '<p class="yatoon-mod-empty">' + yatoonAdminLabel("No modifier groups yet. Click \"+ Add modifier group\" below.") + '</p>';
    }
    groups.forEach(function (group, gi) {
      html += '<div class="yatoon-mod-group" data-gi="'+gi+'">';
      html += '<div class="yatoon-mod-head">';
      html += '<label class="yatoon-mod-group-label" for="yatoon-mod-group-'+gi+'">' + yatoonAdminLabel("Option group") + '</label>';
      html += '<input type="text" id="yatoon-mod-group-'+gi+'" class="yatoon-mod-group-name" data-gi="'+gi+'" placeholder="Group name (e.g. Size)" aria-label="Group name" value="'+escHtml(group.name||'')+'">';
      html += '<div class="yatoon-mod-controls">';
      html += '<label class="yatoon-mod-check"><input type="checkbox" class="yatoon-mod-required" data-gi="'+gi+'"'+(group.required?' checked':'')+'>' + yatoonAdminLabel(" Required") + '</label>';
      html += '<label class="yatoon-mod-maxwrap">' + yatoonAdminLabel("Choose up to ") + '<input type="number" min="1" max="20" class="yatoon-mod-max" data-gi="'+gi+'" value="'+(group.max||1)+'"></label>';
      html += '<button type="button" class="button yatoon-mod-del-group" data-gi="'+gi+'" title="' + yatoonAdminLabel("Delete group") + '">' + yatoonAdminLabel("Remove group") + '</button>';
      html += '</div></div>';
      html += '<div class="yatoon-mod-options" data-gi="'+gi+'">';
      html += '<div class="yatoon-mod-opt-labels" aria-hidden="true"><span>' + yatoonAdminLabel("Option name") + '</span><span>' + yatoonAdminLabel("Extra price") + '</span><span></span></div>';
      (group.options || []).forEach(function (opt, oi) {
        html += '<div class="yatoon-mod-opt-row" data-gi="'+gi+'" data-oi="'+oi+'">';
        html += '<input type="text" class="yatoon-mod-opt-name" data-gi="'+gi+'" data-oi="'+oi+'" placeholder="Option name" aria-label="Option name" value="'+escHtml(opt.name||'')+'">';
        html += '<span class="yatoon-mod-money"><i>+'+escHtml((window.yatoonAdmin&&yatoonAdmin.currencySymbol)||'')+'</i><input type="number" step="0.01" min="0" class="yatoon-mod-opt-price" data-gi="'+gi+'" data-oi="'+oi+'" aria-label="Extra price" value="'+escHtml(opt.price||0)+'"></span>';
        html += '<button type="button" class="button yatoon-mod-del-opt" data-gi="'+gi+'" data-oi="'+oi+'" title="' + yatoonAdminLabel("Remove option") + '" aria-label="' + yatoonAdminLabel("Remove option") + '">' + yatoonAdminLabel("Remove") + '</button>';
        html += '</div>';
      });
      html += '</div>';
      html += '<button type="button" class="button button-small yatoon-mod-add-opt" data-gi="'+gi+'">' + yatoonAdminLabel("+ Add option") + '</button>';
      html += '</div>';
    });
    $builder.html(html);
    syncJSON();
  }

  $(document).on('yatoon:load-modifiers',function(event,next){groups=Array.isArray(next)?next:[];renderBuilder();});

  function syncJSON() {
    function makeId(prefix){return prefix+'-'+(window.crypto&&crypto.randomUUID?crypto.randomUUID():Date.now().toString(36)+Math.random().toString(36).slice(2));}
    groups.forEach(function(g){if(!g.id)g.id=makeId('g');(g.options||[]).forEach(function(o){if(!o.id)o.id=makeId('o');});});
    $hidden.val(JSON.stringify(groups));
  }

  function getGroup(gi) { return groups[parseInt(gi,10)]; }
  function getOpt(gi, oi) { var g = getGroup(gi); return g && g.options ? g.options[parseInt(oi,10)] : null; }

  $(document).on('input', '.yatoon-mod-group-name', function () {
    var gi = $(this).data('gi');
    if (getGroup(gi)) { groups[gi].name = $(this).val(); syncJSON(); }
  });
  $(document).on('change', '.yatoon-mod-required', function () {
    var gi = $(this).data('gi');
    if (getGroup(gi)) { groups[gi].required = $(this).is(':checked'); syncJSON(); }
  });
  $(document).on('input', '.yatoon-mod-max', function () {
    var gi = $(this).data('gi');
    if (getGroup(gi)) { groups[gi].max = Math.max(1, parseInt($(this).val(),10)||1); syncJSON(); }
  });
  $(document).on('input', '.yatoon-mod-opt-name', function () {
    var gi = $(this).data('gi'), oi = $(this).data('oi');
    var opt = getOpt(gi, oi);
    if (opt) { groups[gi].options[oi].name = $(this).val(); syncJSON(); }
  });
  $(document).on('input', '.yatoon-mod-opt-price', function () {
    var gi = $(this).data('gi'), oi = $(this).data('oi');
    var opt = getOpt(gi, oi);
    if (opt) { groups[gi].options[oi].price = parseFloat($(this).val())||0; syncJSON(); }
  });
  $(document).on('click', '.yatoon-mod-del-opt', function () {
    var gi = parseInt($(this).data('gi'),10), oi = parseInt($(this).data('oi'),10);
    if (getGroup(gi)) { groups[gi].options.splice(oi, 1); renderBuilder(); }
  });
  $(document).on('click', '.yatoon-mod-del-group', function () {
    var gi = parseInt($(this).data('gi'),10);
    groups.splice(gi, 1);
    renderBuilder();
  });
  $(document).on('click', '.yatoon-mod-add-opt', function () {
    var gi = parseInt($(this).data('gi'),10);
    if (getGroup(gi)) {
      if (!groups[gi].options) groups[gi].options = [];
      groups[gi].options.push({name:'', price:0});
      renderBuilder();
    }
  });
  $('#yatoon-add-modifier-group').on('click', function () {
    groups.push({name:'', required:false, max:1, options:[{name:'', price:0}]});
    renderBuilder();
  });

  $(document).on('click', '.yatoon-pref-insert, .yatoon-pref-insert-all', function () {
    var preferences;
    try { preferences = JSON.parse($(this).attr('data-preferences') || '[]'); } catch (e) { return; }
    if (!Array.isArray(preferences)) { return; }
    var added = 0;
    preferences.forEach(function (pref) {
      if (!pref || !pref.name || groups.some(function (group) { return group.name === pref.name; })) { return; }
      groups.push({ name: String(pref.name), required: !!pref.required, max: Math.max(1, parseInt(pref.max, 10) || 1), options: (Array.isArray(pref.options) ? pref.options : []).map(function (opt) { return {name: String(opt.name || ''), price: Math.max(0, parseFloat(opt.price) || 0)}; }) });
      added++;
    });
    if (added) { renderBuilder(); }
    $('#yatoon-modifier-message').text(added ? added + ' preference group' + (added === 1 ? '' : 's') + ' added.' : 'These preference groups are already added.');
  });

  renderBuilder();

}(jQuery));

/* Spreadsheet-style resizable admin tables */
(function ($) {
  'use strict';

  enhanceResizableTables();
  $(window).on('resize', function () {
    $('.yatoon-wrap table.yatoon-resizable-table').each(function () {
      syncResizableTableWidth($(this));
    });
  });

  function enhanceResizableTables() {
    // Phones and small tablets use the stacked card layout instead of resizable columns.
    if (window.matchMedia && window.matchMedia('(max-width: 782px)').matches) {
      return;
    }
    $('.yatoon-wrap table.wp-list-table, .yatoon-wrap table.widefat, .yatoon-wrap table.yatoon-items-table').not('.form-table').each(function (tableIndex) {
      var $table = $(this);
      if ($table.data('yatoonResizableReady') || !$table.find('thead th').length) {
        return;
      }

      $table.data('yatoonResizableReady', true).addClass('yatoon-resizable-table');
      if (!$table.parent().hasClass('yatoon-admin-table-scroll')) {
        $table.wrap('<div class="yatoon-admin-table-scroll"></div>');
      }

      var page = new URLSearchParams(location.search).get('page') || 'page';
      var storageKey = 'yatoon-menu-table-widths:' + location.pathname + ':' + page + ':' + ($table.attr('id') || tableIndex);
      var savedWidths = {};
      try {
        savedWidths = JSON.parse(localStorage.getItem(storageKey) || '{}');
      } catch (err) {
        savedWidths = {};
      }

      $table.find('thead th').each(function (colIndex) {
        var $th = $(this);
        if ($th.attr('colspan')) {
          return;
        }
        var saved = parseInt(savedWidths[colIndex], 10);
        var defaultWidths = { image: 56, name: 150, category: 76, price: 52, stock: 62, status: 66, featured: 66, sort: 44, actions: 150 };
        var current = saved || defaultWidths[$.trim($th.text()).toLowerCase()] || Math.max(56, Math.round($th.outerWidth()));
        setColumnWidth($table, colIndex, current);
        $('<span class="yatoon-col-resizer" aria-hidden="true"></span>').appendTo($th).on('mousedown touchstart', function (e) {
          var point = e.originalEvent.touches ? e.originalEvent.touches[0] : e;
          var startX = point.pageX;
          var startWidth = $th.outerWidth();
          var $handle = $(this).addClass('is-dragging');
          $('body').addClass('yatoon-table-resizing');
          e.preventDefault();

          $(document).on('mousemove.yatoonResize touchmove.yatoonResize', function (moveEvent) {
            var movePoint = moveEvent.originalEvent.touches ? moveEvent.originalEvent.touches[0] : moveEvent;
            var nextWidth = Math.max(44, Math.round(startWidth + movePoint.pageX - startX));
            setColumnWidth($table, colIndex, nextWidth);
            savedWidths[colIndex] = nextWidth;
            syncResizableTableWidth($table);
          });

          $(document).on('mouseup.yatoonResize touchend.yatoonResize touchcancel.yatoonResize', function () {
            localStorage.setItem(storageKey, JSON.stringify(savedWidths));
            $handle.removeClass('is-dragging');
            $('body').removeClass('yatoon-table-resizing');
            $(document).off('.yatoonResize');
          });
        });
      });

      $table.find('tbody td').each(function () {
        var $cell = $(this);
        var text = $.trim($cell.text());
        if (text && !$cell.attr('title')) {
          $cell.attr('title', text);
        }
      });
      syncResizableTableWidth($table);
    });
  }

  function setColumnWidth($table, colIndex, width) {
    $table.find('tr').each(function () {
      $(this).children('th,td').eq(colIndex).css({
        width: width + 'px',
        minWidth: width + 'px',
        maxWidth: width + 'px'
      });
    });
  }

  function syncResizableTableWidth($table) {
    var total = 0;
    $table.find('thead th').each(function () {
      total += Math.max(44, Math.round($(this).outerWidth()));
    });
    if (total > 0) {
      $table.css('min-width', Math.max(total, 1120) + 'px');
    }
  }

}(jQuery));



/* Settings page: expand / collapse all groups */
jQuery(function ($) {
  $(document).on('click', '.yatoon-set-toggle-all', function () {
    var open = String($(this).data('open')) === '1';
    $('.yatoon-set-group').prop('open', open);
  });
});

/* Pro settings: collapsible sections + quick nav */
jQuery(function ($) {
  var $form = $('.yatoon-wrap form').not('.yatoon-setup-form').has('input[name="restaurant_name"]').first();
  if (!$form.length) { return; }
  var KEY = 'yatoonProCards';
  var saved = {};
  try { saved = JSON.parse(window.localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }
  function persist() { try { window.localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) {} }
  var defaults = { 'Restaurant Basics': 1 };
  var $cards = $form.children('.yatoon-card').filter(function () { return $(this).children('h2').length && $(this).find('.form-table').length; });
  if (!$cards.length) { return; }
  var $nav = $('<nav class="yatoon-sec-nav" aria-label="' + yatoonAdminLabel("Settings sections") + '"></nav>');

  $cards.each(function (i) {
    var $c = $(this), $h = $c.children('h2').first(), title = $.trim($h.text());
    if (!$c.attr('id')) { $c.attr('id', 'yatoon-sec-' + i); }
    var $body = $('<div class="yatoon-card-body"></div>').append($c.children().not($h));
    $c.append($body).addClass('yatoon-collapsible');
    var open = saved.hasOwnProperty(title) ? !!saved[title] : !!defaults[title];
    function set(o, store) {
      $c.toggleClass('is-open', o);
      $h.attr('aria-expanded', o ? 'true' : 'false');
      if (store) { saved[title] = o ? 1 : 0; persist(); }
    }
    $h.attr({ role: 'button', tabindex: 0 }).addClass('yatoon-card-toggle');
    set(open, false);
    $h.on('click keydown', function (e) {
      if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) { return; }
      e.preventDefault();
      set(!$c.hasClass('is-open'), true);
    });
    $c.data('yatoonSet', set);
    $('<a href="#' + $c.attr('id') + '"></a>').text(title.replace(/&amp;/g, '&')).on('click', function (e) {
      e.preventDefault();
      set(true, true);
      $c[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
    }).appendTo($nav);
  });
  $form.prepend($nav);

  /* Payments rows: each provider is its own accordion item */
  $('#yatoon-settings-payments .form-table > tbody > tr, #yatoon-settings-payments .form-table > tr').each(function () {
    var $tr = $(this), $th = $tr.children('th').first();
    if (!$th.length) { return; }
    $tr.addClass('yatoon-acc-row');
    $th.attr({ role: 'button', tabindex: 0, 'aria-expanded': 'false' });
    function toggle(o) { $tr.toggleClass('is-open', o); $th.attr('aria-expanded', o ? 'true' : 'false'); }
    $th.on('click keydown', function (e) {
      if (e.type === 'keydown' && e.which !== 13 && e.which !== 32) { return; }
      e.preventDefault();
      toggle(!$tr.hasClass('is-open'));
    });
    $tr.data('yatoonToggle', toggle);
    /* keep a provider open when it is switched on */
    if ($tr.find('input[type=checkbox]:checked').first().is('[name$="_enabled"]')) { toggle(true); }
  });

  function reveal() {
    var h = window.location.hash;
    if (!h || h.length < 2) { return; }
    var $t;
    try { $t = $(h); } catch (e) { return; }
    if (!$t.length) { return; }
    var $card = $t.closest('.yatoon-collapsible');
    if ($card.length && $card.data('yatoonSet')) { $card.data('yatoonSet')(true, false); }
    var $row = $t.closest('.yatoon-acc-row');
    if ($row.length && $row.data('yatoonToggle')) { $row.data('yatoonToggle')(true); }
    window.setTimeout(function () { $t[0].scrollIntoView({ block: 'start' }); }, 30);
  }
  $(window).on('hashchange', reveal);
  reveal();

  /* open any section that holds a native validation error */
  $form[0].addEventListener('invalid', function (e) {
    var $c = $(e.target).closest('.yatoon-collapsible');
    if ($c.length && !$c.hasClass('is-open') && $c.data('yatoonSet')) { $c.data('yatoonSet')(true, false); }
    var $r = $(e.target).closest('.yatoon-acc-row');
    if ($r.length && !$r.hasClass('is-open') && $r.data('yatoonToggle')) { $r.data('yatoonToggle')(true); }
  }, true);
});

/* Currency: picking an ISO code fills in its usual symbol */
jQuery(function ($) {
  var map = (window.yatoonAdmin && yatoonAdmin.currencyMap) || {};
  var $code = $('input[name="currency_code"]'), $sym = $('input[name="currency_symbol"]');
  if (!$code.length || !$sym.length) { return; }
  var known = {}; $.each(map, function (k, v) { known[v] = 1; });
  $code.on('input change', function () {
    var c = $.trim($(this).val()).toUpperCase();
    if (c.length !== 3 || !map[c]) { return; }
    var cur = $.trim($sym.val());
    if (cur === '' || known[cur] || cur === $sym.data('auto')) { $sym.val(map[c]).data('auto', map[c]); }
  });
});

/* Open the Free settings section linked from the item currency shortcut. */
jQuery(function ($) {
  function revealFreeSettings() {
    var id = window.location.hash.slice(1);
    if (!/^yatoon-settings-[a-z-]+$/.test(id)) { return; }
    var target = document.getElementById(id);
    if (target && target.tagName === 'DETAILS') { target.open = true; target.scrollIntoView({block:'start'}); }
  }
  revealFreeSettings();
  $(window).on('hashchange', revealFreeSettings);
});
jQuery(function($){
  $(document).on('click','.yatoon-review-payment',function(){
    var button=$(this).prop('disabled',true);
    $.post(yatoonAdmin.ajaxurl,{action:'yatoon_accept_reviewed_payment',nonce:yatoonAdmin.nonce,order_id:button.data('id')}).done(function(r){
      if(r.success) window.location.reload();
      else button.after($('<p role="alert">').text(r.data || 'Review could not be saved.'));
    }).always(function(){button.prop('disabled',false);});
  });
});

    /* Open a collapsed editor section when one of its fields fails validation, so the browser can show the message. */
    document.addEventListener('invalid', function (e) {
      var fold = e.target && e.target.closest ? e.target.closest('details.yatoon-editor-fold, details.yatoon-translation-locale') : null;
      if (fold) { fold.open = true; }
    }, true);
    