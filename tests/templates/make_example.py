#!/usr/bin/env python3
"""Construit le template d'exemple (ZIP importable) : python3 make_example.py <sortie.zip> [id]. Entrée : chemin de sortie ; sortie : ZIP conforme au format 1."""
import json, sys, zipfile, os
ICONS = {
 'input': 'M3 12h10M9 8l4 4-4 4M13 4h7v16h-7',
 'output': 'M10 12h11M17 8l4 4-4 4M10 4H4v16h6',
 'advanced': 'M4 7h9M17 7h3M13 4.5v5M4 17h3M11 17h9M7 14.5v5',
 'dsp': 'M4 10v4M7.5 7v10M12 4v16M16.5 7v10M20 10v4',
 'equalizer': 'M6 4v16M12 4v16M18 4v16M3.5 14h5M9.5 8h5M15.5 12h5',
 'subwoofer': 'M5 3h14v18H5zM12 15m-3.6 0a3.6 3.6 0 107.2 0a3.6 3.6 0 10-7.2 0',
 'play_mode': 'M17 2l3 3-3 3M4 11V9a4 4 0 014-4h12M7 22l-3-3 3-3M20 13v2a4 4 0 01-4 4H4',
 'services': 'M7 18a4 4 0 010-8 5 5 0 019.5-1A4.5 4.5 0 0117 18z',
 'radio': 'M3 9h18v11H3zM7 9l11-5M13 13h5M13 16h5',
 'volume': 'M4 9h4l5-4v14l-5-4H4zM16 9a4 4 0 010 6M18.5 6.5a8 8 0 010 11',
 'power': 'M12 3v8M7 6.5a8 8 0 1010 0',
 'screen': 'M3 4h18v12H3zM8 20h8M12 16v4',
}
here = os.path.dirname(os.path.abspath(__file__))
out = sys.argv[1]
tid = sys.argv[2] if len(sys.argv) > 2 else 'exemple'
t = json.load(open(os.path.join(here, '../../core/templates/saphir.json')))
t.update(id=tid, nom='Exemple', famille='Exemple', description='Template d\'exemple, copie de Saphir.', licence='Exemple libre (CC0)')
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('template.json', json.dumps(t, ensure_ascii=False, indent=1))
    z.writestr('LICENSE', 'Template d\'exemple : domaine public (CC0).\n')
    for k, d in ICONS.items():
        z.writestr('icons/%s.svg' % k, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="%s" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' % d)
    d = os.path.join(here, '../../core/template/polices')
    for f in ('michroma-latin-400-normal.woff2',):
        pass
