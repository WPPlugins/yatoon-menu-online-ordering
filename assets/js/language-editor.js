/* Ordered language list editor for Checkout & language and Kitchen settings. */
(function () {
  'use strict';
  var labels = window.yatoonLanguageEditor || {};

  function button(text, attr, value, aria) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'button';
    b.textContent = text;
    b.setAttribute(attr, value);
    if (aria) { b.setAttribute('aria-label', aria); }
    return b;
  }

  // Mark the first language as the default and keep arrow buttons meaningful at the ends of the list.
  function refresh(list) {
    Array.prototype.forEach.call(list.children, function (li, index) {
      var badge = li.querySelector('.yt-language-default');
      if (index === 0 && !badge) {
        badge = document.createElement('span');
        badge.className = 'yt-language-default';
        badge.textContent = labels.defaultLabel || 'Default';
        li.querySelector('.yt-language-name').after(badge);
      } else if (index > 0 && badge) {
        badge.remove();
      }
      var up = li.querySelector('[data-move="up"]'), down = li.querySelector('[data-move="down"]'), remove = li.querySelector('[data-remove]');
      if (up) { up.disabled = index === 0; }
      if (down) { down.disabled = index === list.children.length - 1; }
      if (remove) { remove.disabled = list.children.length < 2; }
    });
  }

  function addRow(editor, code, text) {
    var list = editor.querySelector('ol'), row = document.createElement('li'), input = document.createElement('input'), name = document.createElement('span');
    row.dataset.code = code;
    input.type = 'hidden';
    input.name = editor.dataset.name + '[]';
    input.value = code;
    name.className = 'yt-language-name';
    name.textContent = text;
    row.append(input, name,
      button('↑', 'data-move', 'up', (labels.moveUp || 'Move up') + ': ' + text),
      button('↓', 'data-move', 'down', (labels.moveDown || 'Move down') + ': ' + text),
      button(labels.remove || 'Remove', 'data-remove', '', (labels.remove || 'Remove') + ': ' + text));
    list.append(row);
  }

  document.addEventListener('click', function (e) {
    var editor = e.target.closest('.yt-language-editor');
    if (!editor) { return; }
    var list = editor.querySelector('ol'), li = e.target.closest('li');
    if (e.target.matches('[data-remove]') && li) {
      if (list.children.length > 1) {
        var next = li.nextElementSibling || li.previousElementSibling;
        li.remove();
        if (next) { next.querySelector('[data-remove]').focus(); }
      }
    } else if (e.target.matches('[data-move]') && li) {
      if (e.target.dataset.move === 'up' && li.previousElementSibling) { list.insertBefore(li, li.previousElementSibling); }
      if (e.target.dataset.move === 'down' && li.nextElementSibling) { list.insertBefore(li.nextElementSibling, li); }
      refresh(list);
      if (!e.target.disabled) { e.target.focus(); } else { li.querySelector('[data-remove]').focus(); }
      return;
    } else if (e.target.matches('.yt-language-add-button')) {
      var select = editor.querySelector('select'), option = select.selectedOptions[0];
      if (!select.value || Array.prototype.some.call(list.children, function (row) { return row.dataset.code === select.value; })) { return; }
      addRow(editor, select.value, option.textContent);
      select.value = '';
    } else {
      return;
    }
    refresh(list);
  });

  document.querySelectorAll('.yt-language-editor ol').forEach(refresh);
}());
