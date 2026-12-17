"""Build the theme's UTF-8 gettext template from literal PHP and JS messages."""
import json
import re
from collections import defaultdict
from pathlib import Path

root = Path(__file__).resolve().parents[1] / 'wp-content/themes/jaamstore'
messages = defaultdict(list)
pattern = re.compile(
    r'''\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|_n_noop)\(\s*(['"])([^'"]*)\1\s*,\s*'''
    r'''(?:(['"])([^'"]*)\3\s*,\s*)?['"]jaamstore['"]\s*\)'''
)
for source in sorted(root.rglob('*')):
    if source.suffix not in {'.php', '.js'}:
        continue
    for number, line in enumerate(source.read_text().splitlines(), 1):
        for match in pattern.finditer(line):
            messages[match[2], match[4]].append(f'{source.relative_to(root)}:{number}')
        template = re.search(r'Template Name: (.+?) \*/', line)
        if template:
            messages[template[1], None].append(f'{source.relative_to(root)}:{number}')


def quote(value):
    return json.dumps(value, ensure_ascii=False)


output = ['msgid ""', 'msgstr ""']
for header in ['Project-Id-Version: JaamStore 1.1.0', 'MIME-Version: 1.0',
               'Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit',
               'X-Domain: jaamstore']:
    output.append(quote(header + '\n'))
for (message, plural), references in sorted(messages.items()):
    output.extend(['', '#: ' + ' '.join(references), 'msgid ' + quote(message)])
    if plural:
        output.extend(['msgid_plural ' + quote(plural), 'msgstr[0] ""', 'msgstr[1] ""'])
    else:
        output.append('msgstr ""')
folder = root / 'languages'
folder.mkdir(exist_ok=True)
(folder / 'jaamstore.pot').write_text('\n'.join(output) + '\n')
print(f'{len(messages)} gettext entries')
