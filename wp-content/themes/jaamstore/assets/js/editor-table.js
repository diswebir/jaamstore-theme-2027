tinymce.PluginManager.add('jaam_table', function (editor) {
  editor.addButton('jaam_table', {
    text: 'جدول',
    tooltip: 'درج جدول',
    onclick() {
      editor.windowManager.open({
        title: 'جدول جدید',
        body: [
          { type: 'textbox', name: 'rows', label: 'ردیف', value: '3' },
          { type: 'textbox', name: 'columns', label: 'ستون', value: '3' },
        ],
        onsubmit({ data }) {
          const count = (value) => Math.min(40, Math.max(1, parseInt(value, 10) || 1));
          const row = '<tr>' + '<td><br></td>'.repeat(count(data.columns)) + '</tr>';
          editor.insertContent(
            '<table><tbody>' + row.repeat(count(data.rows)) + '</tbody></table><p><br></p>',
          );
        },
      });
    },
  });
});
