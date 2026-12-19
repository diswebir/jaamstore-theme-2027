"""Build Jed catalogues from fa_IR.po without removing JS entries (polib 1.2)."""
import hashlib
import json
from pathlib import Path
import polib

folder = Path(__file__).resolve().parents[1] / 'wp-content/themes/jaamstore/languages'
po = polib.pofile(str(folder / 'fa_IR.po'))
source = 'assets/js/admin-panel.js'
messages = {'': {'domain': 'messages', 'lang': po.metadata['Language'],
                 'plural-forms': po.metadata['Plural-Forms']}}
for entry in po.translated_entries():
    if any(path == source for path, line in entry.occurrences):
        messages[entry.msgid] = [entry.msgstr]
result = {'source': source, 'domain': 'messages', 'locale_data': {'messages': messages}}
# make-json uses the PO basename; core's non-default domain lookup also needs the prefix.
name = 'fa_IR-' + hashlib.md5(source.encode(), usedforsecurity=False).hexdigest() + '.json'
for prefix in ('', 'jaamstore-'):
    (folder / (prefix + name)).write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
print(len(messages) - 1, 'script translations')
