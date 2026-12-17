/**
 * Minimal TinyMCE table plugin for the classic editor (phase 1 §4.1).
 *
 * WordPress 7.2 bundles no TinyMCE table plugin, so the §4.1 toolbar
 * "table" button would be inert without this. It inserts a fixed,
 * editable 3-column table with a header row; the editor then types
 * into the cells. No user input is interpolated into markup, so there
 * is no HTML-injection surface. Row/column editing beyond typing is
 * deliberately out of scope for phase 1.
 */
(function () {
  'use strict';

  if (typeof window.tinymce === 'undefined') {
    return;
  }

  window.tinymce.PluginManager.add('jaamtable', function (editor) {
    editor.addButton('table', {
      icon: 'table',
      tooltip: 'درج جدول',
      onclick: function () {
        var html =
          '<table><thead><tr>' +
          '<th>عنوان ۱</th><th>عنوان ۲</th><th>عنوان ۳</th>' +
          '</tr></thead><tbody>' +
          '<tr><td></td><td></td><td></td></tr>' +
          '<tr><td></td><td></td><td></td></tr>' +
          '</tbody></table><p></p>';
        editor.insertContent(html);
        editor.focus();
      }
    });

    editor.addMenuItem('jaamtable', {
      icon: 'table',
      text: 'درج جدول',
      context: 'insert',
      onclick: function () {
        editor.buttons.table.onclick();
      }
    });
  });
})();
