#!/usr/bin/env python3
"""Rewrite library versions in h5p/*.h5p to those installed on your site.
docker compose exec -T db psql -U moodle -d moodle -At -F, -c "select machinename,majorversion,minorversion from mdl_h5p_libraries" > versions.csv
python scripts/fit_h5p_versions.py versions.csv      # writes h5p/fitted/"""
import csv, json, re, sys, zipfile
from pathlib import Path
have = {}
for n, a, b in csv.reader(open(sys.argv[1])):
    have[n] = max(have.get(n, (0, 0)), (int(a), int(b)))
out = Path('h5p/fitted'); out.mkdir(exist_ok=True)
for f in sorted(Path('h5p').glob('*.h5p')):
    missing = set()
    with zipfile.ZipFile(f) as z, zipfile.ZipFile(out / f.name, 'w', zipfile.ZIP_DEFLATED) as o:
        for n in z.namelist():
            data = z.read(n)
            if n == 'h5p.json':
                j = json.loads(data)
                for d in j['preloadedDependencies']:
                    if d['machineName'] in have: d['majorVersion'], d['minorVersion'] = have[d['machineName']]
                    else: missing.add(d['machineName'])
                data = json.dumps(j)
            elif n == 'content/content.json':
                data = re.sub(r'(H5P\.\w+) (\d+)\.(\d+)', lambda m: "%s %d.%d" % (m[1], *have.get(m[1], (int(m[2]), int(m[3])))), data.decode())
            o.writestr(n, data)
    print(f.name, 'MISSING: ' + ', '.join(missing) if missing else 'ok')
