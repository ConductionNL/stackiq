#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# Regenerates lib/Settings/register.d/bio-measures.json from the public BIO2 source.
# Usage: git clone https://github.com/MinBZK/Baseline-Informatiebeveiliging-Overheid bio
#        python3 scripts/bio-measures-from-minbzk.py bio/docs/maatregelen/index.md \
#          lib/Settings/register.d/bio-measures.json "$(git -C bio rev-parse HEAD)"
# Bump each changed seed's @self.version by hand so the import updates it.
import json, re, sys
src, out, sha = sys.argv[1], sys.argv[2], sys.argv[3]
lines = open(src, encoding='utf-8').read().split('\n')
BASE = 'https://github.com/MinBZK/Baseline-Informatiebeveiliging-Overheid/blob/main/docs/maatregelen/index.md'
THEMES = {}
theme = None; code = None; buf = []; items = []
def flush():
    if code is None: return
    text = '\n'.join(buf)
    text = re.sub(r'<p class="note".*?</p>', '', text, flags=re.S)
    text = re.sub(r'<br\s*/?>\s*<br\s*/?>', '\n\n', text)
    text = re.sub(r'<br\s*/?>', '\n', text)
    text = re.sub(r'<[^>]+>', '', text)
    text = text.replace('```', '')
    text = re.sub(r'[ \t]+\n', '\n', text)
    text = re.sub(r'\n{3,}', '\n\n', text).strip()
    if not text or re.match(r'(```)?(Verplaatst naar|Geen overheidsmaatregel|Vervallen|Vervalt|Zie overheidsmaatregel|Dit maatregelnummer is vervallen|Deze maatregel is ondergebracht in)', text):
        return
    items.append((code, theme, text))
for ln in lines:
    m = re.match(r'^## Categorie (\d+): (.+?)\s*$', ln)
    if m:
        flush(); code = None; buf = []; theme = m.group(2); continue
    m = re.match(r'^### (\d+\.\d+\.\d+)\s*$', ln)
    if m:
        flush(); code = m.group(1); buf = []; continue
    if code is not None: buf.append(ln)
flush()
objs = []
for c, t, x in items:
    objs.append({
        '@self': {'register': 'stackiq', 'schema': 'bioMeasure', 'slug': 'bio2-' + c.replace('.', '-'), 'version': '1.0.0'},
        'code': c, 'name': c, 'omschrijving': x, 'thema': t, 'bioVersion': 'BIO 2.0',
        'bron': BASE + '#' + c.replace('.', ''),
    })
doc = {
  'x-stackiq-fragment': {
    'change': 'bio-measures-shipped-and-not-met',
    'source': 'https://github.com/MinBZK/Baseline-Informatiebeveiliging-Overheid (docs/maatregelen/index.md, BIO2 v2.0 working version, commit ' + sha + ')',
    'note': 'Every overheidsmaatregel of BIO2 v2.0: code, category theme, measure text and source URL (attribution kept). name is the code; BIO2 has no BBN levels. Controls without an overheidsmaatregel and moved, merged and withdrawn numbers (Verplaatst, Zie, ondergebracht, Vervallen) are not measures and are left out. Seeds are matched on code: a measure an administrator entered with the same code is kept (OCA\\Stackiq\\Service\\Settings\\SeedNaturalKeys).'
  },
  'components': {'objects': objs}}
json.dump(doc, open(out, 'w', encoding='utf-8'), ensure_ascii=False, indent=2)
open(out, 'a').write('\n')
print(len(objs), max(len(o['omschrijving']) for o in objs), sorted(set(o['thema'] for o in objs)))
