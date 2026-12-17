#!/usr/bin/env python3
"""Build pkg_lateralline-<version>.zip (and the source zip) into dist/. Prints SHA-256s."""
import hashlib, os, re, subprocess, sys, zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
os.chdir(ROOT)
ver = re.search(r'<version>([^<]+)</version>', open('pkg/pkg_lateralline.xml').read()).group(1)
os.makedirs('dist', exist_ok=True)
subprocess.check_call([sys.executable, 'tools/build_css.py', 'src-css/ll.css', 'com_lateralline/media/css/ll.min.css'])
subprocess.check_call([sys.executable, 'tools/build_css.py', 'src-css/ll-admin.css', 'com_lateralline/media/css/ll-admin.min.css'])

def sha(p):
    return hashlib.sha256(open(p, 'rb').read()).hexdigest()

def add_tree(z, src, dest=''):
    for d, _, fs in os.walk(src):
        for f in sorted(fs):
            if f.startswith('.') and f != '.htaccess':
                continue
            p = os.path.join(d, f)
            z.write(p, os.path.join(dest, os.path.relpath(p, src)))

# fixed timestamps so the same files give the same zip
def zipit(path, items):
    with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
        for arc, data in items:
            zi = zipfile.ZipInfo(arc, (2026, 12, 16, 0, 0, 0))
            zi.compress_type = zipfile.ZIP_DEFLATED
            zi.external_attr = 0o644 << 16
            z.writestr(zi, data)

def files_of(src, dest=''):
    out = []
    for d, _, fs in os.walk(src):
        for f in sorted(fs):
            p = os.path.join(d, f)
            out.append((os.path.join(dest, os.path.relpath(p, src)).replace(os.sep, '/'), open(p, 'rb').read()))
    return sorted(out)

comp = 'dist/com_lateralline.zip'
zipit(comp, files_of('com_lateralline'))
script = open('pkg/script.php').read()
expected = "[\n                    'com_lateralline.zip' => '%s',\n                ]" % sha(comp)
script = script.replace('/*EXPECTED*/ []', expected)
pkg = 'dist/pkg_lateralline-%s.zip' % ver
zipit(pkg, [
    ('pkg_lateralline.xml', open('pkg/pkg_lateralline.xml', 'rb').read()),
    ('script.php', script.encode()),
    ('packages/com_lateralline.zip', open(comp, 'rb').read()),
])
os.remove(comp)
src = 'dist/lateralline-source-%s.zip' % ver
items = []
for top in ['com_lateralline', 'pkg', 'src-css', 'tools', 'tests']:
    items += files_of(top, top)
for f in ['README.md']:
    if os.path.exists(f):
        items.append((f, open(f, 'rb').read()))
zipit(src, sorted(items))
for p in (pkg, src):
    print(sha(p), p, os.path.getsize(p))
