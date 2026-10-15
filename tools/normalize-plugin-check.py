"""Convert the official CLI's per-file JSON blocks into one auditable JSON report."""
import json
import re
import sys
from collections import Counter
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')
source = Path(sys.argv[1]).read_text(encoding='utf-8-sig')
rows = []
decoder = json.JSONDecoder()
offset = 0
while True:
    start = source.find('[{', offset)
    if start < 0:
        break
    file_headers = list(re.finditer(r'^FILE: (.+)$', source[offset:start], re.M))
    filename = file_headers[-1][1].strip() if file_headers else ''
    values, size = decoder.raw_decode(source[start:])
    for value in values:
        value['file'] = filename
    rows.extend(values)
    offset = start + size
if not rows and 'Checks complete. No errors found.' not in source:
    raise SystemExit('No valid Plugin Check result found. Inspect the raw output.')
destination = Path(sys.argv[2]) if len(sys.argv)>2 else Path(sys.argv[1]).with_suffix('.json')
destination.write_text(json.dumps(rows, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
print(f'{len(rows)} findings: {dict(Counter(row["type"] for row in rows))}')
for (level,code), count in Counter((row['type'],row['code']) for row in rows).items():
    print(f'{level} {code}: {count}')
