/**
 * Yatoon Menu – Cooking Preference Chip UI Patch
 * assets/js/cooking-prefs-patch.js
 *
 * This file monkey-patches the modifier rendering in menu.js so that modifier
 * groups with type="pref" get the Uber Eats-style chip UI instead of the default
 * radio/checkbox rows.
 *
 * HOW TO INTEGRATE:
 *  1. Enqueue this script AFTER yatoon-menu in shortcode.php:
 *
 *     wp_enqueue_script(
 *         'yatoon-cooking-prefs',
 *         YATOON_MENU_URL . 'assets/js/cooking-prefs-patch.js',
 *         ['yatoon-menu'],
 *         YATOON_MENU_VERSION,
 *         true
 *     );
 *
 *  2. The yatoonCookingPrefs object (localized in cooking-prefs.php) must be
 *     present on the page before this script runs.
 *
 * HOW IT WORKS:
 *  - Intercepts the $('#yatoon-modal-modifiers').html(html) call by overriding
 *    the custom renderModifierGroups step after the modal opens.
 *  - For groups with type === 'pref', replaces the radio/checkbox block with
 *    pill-shaped chip buttons that toggle the hidden input values.
 *  - Groups without type="pref" continue to render exactly as before.
 */
(function ($) {
  'use strict';

  var prefs    = window.yatoonCookingPrefs || {};
  var emojiMap = prefs.emojiMap || {};
  var PREF_TYPE = prefs.prefType || 'pref';

  /* ── Wait for the modal to open, then upgrade pref groups ── */

  $(document).on('click', '.yatoon-item, .yatoon-feat-card', function () {
    // The base menu.js opens the modal and renders HTML synchronously;
    // we re-render pref groups immediately after in the same tick.
    setTimeout(upgradePrefChips, 0);
  });

  /* ── Re-render pref modifier groups as chip strips ── */

  function upgradePrefChips() {
    var $container = $('#yatoon-modal-modifiers');
    if (!$container.length) return;

    // Each group is a .yatoon-form-row div rendered by menu.js.
    $container.find('.yatoon-form-row').each(function () {
      var $row    = $(this);
      // The label text is the group name. We need to check if the hidden inputs
      // for this group belong to a pref-type group.
      var $inputs = $row.find('input[data-group-name]');
      if (!$inputs.length) return;

      // Check if all inputs in this group have a data-pref flag set by our
      // PHP localization (we embed it into the option data attribute below).
      var $first = $inputs.first();
      if ($first.attr('data-pref') !== '1') return;

      // Build chip strip.
      var groupName  = $first.attr('data-group-name');
      var groupIndex = $first.attr('data-group-index');
      var max        = parseInt($row.find('input').length, 10); // crude but works
      var isMulti    = $inputs.first().attr('type') === 'checkbox';

      var $label = $row.find('label').first();
      var labelHtml = '<div class="yatoon-pref-group-label">' +
                      escHtml(groupName) +
                      '<span class="yatoon-pref-optional-tag">(' +
                      (prefs.i18n.optional || 'optional') +
                      ')</span></div>';

      var chipsHtml = '<div class="yatoon-pref-strip" data-group-index="' + escHtml(groupIndex) + '">';

      $inputs.each(function (i) {
        var $inp    = $(this);
        var name    = $inp.attr('data-option-name') || '';
        var price   = parseFloat($inp.attr('data-option-price') || '0');
        var emoji   = emojiMap[name] || '';
        var priceLabel = price > 0 ? ' +$' + price.toFixed(2) : '';

        chipsHtml +=
          '<button type="button"' +
          ' class="yatoon-pref-chip"' +
          ' data-level="' + i + '"' +
          ' data-group-index="' + escHtml(groupIndex) + '"' +
          ' data-group-name="' + escHtml(groupName) + '"' +
          ' data-option-name="' + escHtml(name) + '"' +
          ' data-option-price="' + price + '"' +
          ' data-multi="' + (isMulti ? '1' : '0') + '"' +
          '>' +
          (emoji ? '<span class="yatoon-pref-chip-emoji">' + escHtml(emoji) + '</span>' : '') +
          '<span>' + escHtml(name) + escHtml(priceLabel) + '</span>' +
          '</button>';
      });

      chipsHtml += '</div>';

      // Replace the row content (keep the hidden inputs so existing validation works).
      $row.html(labelHtml + chipsHtml + $inputs.hide().wrap('<span style="display:none">').parent().prop('outerHTML'));
      // Actually — we hide inputs and insert chip buttons that sync them.
      $row.empty().html(labelHtml + chipsHtml);

      // Re-inject hidden inputs (needed for collectModalModifiers to still work).
      var $hiddenWrap = $('<div style="display:none" aria-hidden="true"></div>');
      $inputs.each(function () {
        $hiddenWrap.append($(this).clone());
      });
      $row.append($hiddenWrap);
    });
  }

  /* ── Chip click handler ── */

  $(document).on('click', '.yatoon-pref-chip', function () {
    var $chip      = $(this);
    var groupIndex = $chip.attr('data-group-index');
    var optionName = $chip.attr('data-option-name');
    var isMulti    = $chip.attr('data-multi') === '1';
    var $strip     = $chip.closest('.yatoon-pref-strip');

    if (isMulti) {
      // Toggle individual chip.
      $chip.toggleClass('selected');
    } else {
      // Single-select: deselect siblings, select this one.
      $strip.find('.yatoon-pref-chip').removeClass('selected');
      $chip.addClass('selected');
    }

    // Sync to the hidden inputs so collectModalModifiers still works.
    var $hiddenRow = $strip.closest('.yatoon-form-row').find('input[data-group-index="' + groupIndex + '"]');
    $hiddenRow.prop('checked', false);

    $strip.find('.yatoon-pref-chip.selected').each(function () {
      var name = $(this).attr('data-option-name');
      $hiddenRow.filter('[data-option-name="' + name + '"]').prop('checked', true);
    });

    // Trigger the existing change handler so the price recalculates.
    $hiddenRow.first().trigger('change');
  });

  /* ── Minimal HTML escaper ── */
  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

}(jQuery));
