"""Build the theme's UTF-8 gettext template from literal PHP and JS messages."""
import json
import re
from collections import defaultdict
from pathlib import Path

repo_root = Path(__file__).resolve().parents[1]
root = repo_root / 'wp-content/themes/jaamstore'
style_css = (root / 'style.css').read_text(encoding='utf-8')
version_match = re.search(
    r'^\s*Version:\s*((?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?)\s*$',
    style_css,
    re.MULTILINE,
)
if not version_match:
    raise SystemExit('Could not find a valid SemVer Version header in wp-content/themes/jaamstore/style.css')
version = version_match.group(1)

messages = defaultdict(list)
pattern = re.compile(
    r'''\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e|_n_noop)\(\s*(['"])([^'"]*)\1\s*,\s*'''
    r'''(?:(['"])([^'"]*)\3\s*,\s*)?['"]jaamstore['"]\s*\)'''
)
for source in sorted(root.rglob('*')):
    if source.suffix not in {'.php', '.js'}:
        continue
    rel_parts = source.relative_to(root).parts
    if any(part.startswith('.') or part in {'node_modules', 'vendor', 'tests', 'test'} for part in rel_parts[:-1]):
        continue
    rel = source.relative_to(root).as_posix()
    for number, line in enumerate(source.read_text(encoding='utf-8').splitlines(), 1):
        for match in pattern.finditer(line):
            messages[match[2], match[4]].append(f'{rel}:{number}')
        template = re.search(r'Template Name: (.+?) \*/', line)
        if template:
            messages[template[1], None].append(f'{rel}:{number}')


def quote(value):
    return json.dumps(value, ensure_ascii=False)


output = ['msgid ""', 'msgstr ""']
for header in [
    f'Project-Id-Version: JaamStore {version}',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'X-Domain: jaamstore',
]:
    output.append(quote(header + '\n'))
for (message, plural), references in sorted(messages.items()):
    output.extend(['', '#: ' + ' '.join(references), 'msgid ' + quote(message)])
    if plural:
        output.extend(['msgid_plural ' + quote(plural), 'msgstr[0] ""', 'msgstr[1] ""'])
    else:
        output.append('msgstr ""')
folder = root / 'languages'
folder.mkdir(exist_ok=True)
pot_path = folder / 'jaamstore.pot'
tmp_pot = pot_path.with_suffix('.pot.tmp')
try:
    tmp_pot.write_bytes(('\n'.join(output) + '\n').encode('utf-8'))
    tmp_pot.replace(pot_path)
finally:
    if tmp_pot.exists():
        tmp_pot.unlink(missing_ok=True)
print(f'{len(messages)} gettext entries (version {version})')
