"""Build French PO from the official WP-CLI POT extraction and validate placeholders.

Run make-pot first, then this script, then WP-CLI i18n make-mo/make-json.
English is the source language; bundled French works without network access.
"""
import json
import re
from collections import Counter
from pathlib import Path

root = Path(__file__).resolve().parents[1]
languages = root / 'simple-image-optimizer/languages'
catalog = json.loads((root / 'tools/translations-fr.json').read_text(encoding='utf-8'))
source = (languages / 'simple-image-optimizer.pot').read_text(encoding='utf-8')
quoted = lambda value: json.dumps(value, ensure_ascii=False)

def fields(block):
    data = {}
    current = None
    for line in block.splitlines():
        match = re.match(r'^(msgid_plural|msgid|msgctxt|msgstr(?:\[\d+\])?) (".*")$', line)
        if match:
            current = match[1]
            data[current] = json.loads(match[2])
        elif line.startswith('"') and current:
            data[current] += json.loads(line)
    return data

headers = {
    'Project-Id-Version': 'Simple Image Optimizer 1.1.0',
    'Report-Msgid-Bugs-To': 'https://sendix.fr',
    'Language': 'fr_FR', 'Language-Team': 'French', 'Last-Translator': 'SENDIX',
    'MIME-Version': '1.0', 'Content-Type': 'text/plain; charset=UTF-8',
    'Content-Transfer-Encoding': '8bit', 'Plural-Forms': 'nplurals=2; plural=(n > 1);',
    'PO-Revision-Date': '2026-10-15 12:00+0200', 'X-Domain': 'simple-image-optimizer',
    'X-Generator': 'WP-CLI extraction and tools/build-translations.py',
}
output = ['# French translation of Simple Image Optimizer.', '# Copyright (C) 2026 SENDIX', '# License: GPL-2.0-or-later', 'msgid ""', 'msgstr ""']
output += [quoted(f'{key}: {value}\n') for key, value in headers.items()]
count = 0
missing = []
placeholder = re.compile(r'%(?:\d+\$)?[-+0-9.]*[sdif]')
for block in source.split('\n\n'):
    data = fields(block)
    msgid = data.get('msgid', '')
    if not msgid:
        continue
    if msgid not in catalog:
        missing.append(msgid)
        continue
    translated = catalog[msgid]
    output += ['', *[line for line in block.splitlines() if line.startswith('#')], 'msgid ' + quoted(msgid)]
    plural = data.get('msgid_plural')
    if plural:
        assert isinstance(translated, dict) and translated['plural'] == plural, f'Plural mismatch: {msgid}'
        output += ['msgid_plural ' + quoted(plural)]
        targets = translated['fr']
        output += [f'msgstr[{i}] ' + quoted(value) for i, value in enumerate(targets)]
    else:
        assert isinstance(translated, str), msgid
        targets = [translated]
        output += ['msgstr ' + quoted(translated)]
    for value in targets:
        assert Counter(placeholder.findall(msgid)) == Counter(placeholder.findall(value)), f'Placeholder mismatch: {msgid}'
    count += 1
if missing:
    raise SystemExit('Missing translations:\n' + '\n'.join(missing))
(languages / 'simple-image-optimizer-fr_FR.po').write_text('\n'.join(output) + '\n', encoding='utf-8')
print(f'{count} messages translated; placeholders and plural forms validated.')
