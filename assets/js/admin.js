(function ($) {
  'use strict';

  /* ---- Media Uploader ---- */
  var mediaFrame;
  $('#yatoon-media-btn').on('click', function (e) {
    e.preventDefault();
    if (mediaFrame) { mediaFrame.open(); return; }
    mediaFrame = wp.media({ title: 'Choose Item Image', button: { text: 'Use this image' }, multiple: false });
    mediaFrame.on('select', function () {
      var attachment = mediaFrame.state().get('selection').first().toJSON();
      $('#yatoon-image-url').val(attachment.url);
      $('#yatoon-preview').attr('src', attachment.url).show();
    });
    mediaFrame.open();
  });

  /* ---- Order status buttons ---- */
  $(document).on('click', '.yatoon-status-btn, .yatoon-ready-btn', function () {
    var $btn   = $(this);
    var id     = $btn.data('id');
    var status = $btn.data('status') || 'ready';
    var label  = $btn.text();
    $btn.text('Updating...').prop('disabled', true);
    $.post(yatoonAdmin.ajaxurl, {
      action:   'yatoon_update_order_status',
      nonce:    yatoonAdmin.nonce,
      order_id: id,
      status:   status,
    }, function (res) {
      if (res.success) { location.reload(); }
      else { alert('Error: ' + (res.data || 'Unknown error')); $btn.text(label).prop('disabled', false); }
    });
  });

  /* ---- Toggle featured ---- */
  $(document).on('click', '.yatoon-feat-toggle', function () {
    var $btn  = $(this);
    var id    = $btn.data('id');
    var nonce = $btn.data('nonce');
    $btn.prop('disabled', true);
    $.post(yatoonAdmin.ajaxurl, {
      action:  'yatoon_toggle_featured',
      nonce:   nonce,
      item_id: id,
    }, function (res) {
      if (res.success) {
        var featured = res.data.featured;
        $btn.css('opacity', featured ? '1' : '0.3')
            .toggleClass('is-featured', featured);
      } else {
        alert('Error: ' + (res.data || 'Unknown error'));
      }
      $btn.prop('disabled', false);
    });
  });

  /* ---- Delete order ---- */
  $(document).on('click', '.yatoon-delete-order-btn', function () {
    if (!confirm('Delete this order?')) return;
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
    '<td style="padding:6px 10px"><input type="text" class="yc-code" style="width:100%;font-family:monospace;font-weight:600;text-transform:uppercase" placeholder="CODE"></td>' +
    '<td style="padding:6px 10px"><select class="yc-type" style="width:100%"><option value="percent">% Off</option><option value="fixed">$ Fixed</option></select></td>' +
    '<td style="padding:6px 10px"><input type="number" class="yc-amount" step="0.01" min="0" style="width:100%" value="0"></td>' +
    '<td style="padding:6px 10px"><input type="number" class="yc-min" step="0.01" min="0" style="width:100%" value="0"></td>' +
    '<td style="padding:6px 10px"><input type="text" class="yc-label" style="width:100%" placeholder="Description"></td>' +
    '<td style="padding:6px 10px;text-align:center"><button type="button" class="yatoon-del-coupon button" style="color:#d63638;border-color:#d63638;padding:2px 8px">Remove</button></td>' +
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
      ['key', 'Key', 'text'], ['name', 'Name', 'text'], ['hours', 'Hours', 'text'], ['address', 'Address', 'text']
    ],
    delivery_zones: [
      ['name', 'Zone', 'text'], ['matches', 'ZIP / Keywords', 'text'], ['minimum', 'Min', 'number'], ['fee', 'Fee', 'number'], ['eta', 'ETA', 'text']
    ],
    closed_dates: [
      ['date', 'Date', 'date'], ['message', 'Message', 'text']
    ],
    reservation_slots: [
      ['time', 'Time', 'time']
    ],
    qr_tables: [
      ['label', 'Table / Spot', 'text']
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
    html += '</div><button type="button" class="button yatoon-rule-add">Add Row</button> <button type="button" class="button-link yatoon-rule-toggle">Show raw rules</button></div>';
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
    html += '<button type="button" class="button yatoon-rule-remove">Remove</button></div>';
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
    $(this).text($target.hasClass('yatoon-raw-rules-collapsed') ? 'Show raw rules' : 'Hide raw rules');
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
      html = '<p style="padding:14px;color:#888;margin:0">No modifier groups yet. Click "+ Add modifier group" below.</p>';
    }
    groups.forEach(function (group, gi) {
      html += '<div class="yatoon-mod-group" data-gi="'+gi+'" style="border-bottom:1px solid #eee;padding:14px 16px">';
      html += '<div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">';
      html += '<input type="text" class="regular-text yatoon-mod-group-name" data-gi="'+gi+'" placeholder="Group name (e.g. Size)" value="'+escHtml(group.name||'')+'" style="flex:1">';
      html += '<label style="white-space:nowrap"><input type="checkbox" class="yatoon-mod-required" data-gi="'+gi+'"'+(group.required?' checked':'')+'>Required</label>';
      html += '<label style="white-space:nowrap">Max&nbsp;<input type="number" min="1" max="20" class="small-text yatoon-mod-max" data-gi="'+gi+'" value="'+(group.max||1)+'" style="width:50px"></label>';
      html += '<button type="button" class="button yatoon-mod-del-group" data-gi="'+gi+'" style="color:#d63638;border-color:#d63638" title="Delete group">Remove</button>';
      html += '</div>';
      // options
      html += '<div class="yatoon-mod-options" data-gi="'+gi+'" style="padding-left:8px">';
      (group.options || []).forEach(function (opt, oi) {
        html += '<div class="yatoon-mod-opt-row" style="display:flex;gap:8px;align-items:center;margin-bottom:6px" data-gi="'+gi+'" data-oi="'+oi+'">';
        html += '<input type="text" class="regular-text yatoon-mod-opt-name" data-gi="'+gi+'" data-oi="'+oi+'" placeholder="Option name" value="'+escHtml(opt.name||'')+'" style="flex:1">';
        html += '<span style="color:#666">+$</span><input type="number" step="0.01" min="0" class="small-text yatoon-mod-opt-price" data-gi="'+gi+'" data-oi="'+oi+'" value="'+escHtml(opt.price||0)+'" style="width:72px">';
        html += '<button type="button" class="yatoon-mod-del-opt button-link" data-gi="'+gi+'" data-oi="'+oi+'" style="color:#d63638" title="Remove option">Remove</button>';
        html += '</div>';
      });
      html += '</div>';
      html += '<button type="button" class="button button-small yatoon-mod-add-opt" data-gi="'+gi+'">+ Add option</button>';
      html += '</div>';
    });
    $builder.html(html);
    syncJSON();
  }

  function syncJSON() {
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
        var current = saved || Math.max(56, Math.round($th.outerWidth()));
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

