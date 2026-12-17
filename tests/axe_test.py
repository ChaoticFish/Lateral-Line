#!/usr/bin/env python3
"""axe-core on the site view, light and dark, for each Aquarium. Usage: axe_test.py <base-url> <path to axe.min.js>"""
import sys, json
from playwright.sync_api import sync_playwright
base, axe = sys.argv[1], open(sys.argv[2]).read()
PW = 'LLtest-Passw0rd!2026'
bad = 0
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    pg.goto(base + '/index.php?option=com_users&view=login'); pg.fill('#username', 'mgr1'); pg.fill('#password', PW)
    pg.click('button.btn-primary:has-text("Log in")'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(1000)
    for aq in (1, 2, 3):
        for theme in ('light', 'dark'):
            pg.goto(f'{base}/index.php?option=com_lateralline&view=aquarium&id={aq}', wait_until='networkidle')
            pg.evaluate("t => localStorage.setItem('lateralline:theme', t)", theme)
            pg.reload(wait_until='networkidle'); pg.wait_for_timeout(1500)
            pg.add_script_tag(content=axe)
            res = pg.evaluate("axe.run('.ll-root', {runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice']})")
            v = res['violations']
            print(f'aq{aq} {theme}: {len(v)} violations')
            for x in v:
                bad += 1
                print('  ', x['id'], x['impact'], x['help'], [n['target'] for n in x['nodes'][:3]])
    b.close()
print('AXE CLEAN' if not bad else 'AXE VIOLATIONS %d' % bad)
