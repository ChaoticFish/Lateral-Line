#!/usr/bin/env python3
"""Browser test of the Hatchery (0.2.0). Usage: hatchery_test.py <base-url> <db-name> [axe.min.js]
Needs the sample Aquariums (with Hatchery) and the users from setup_access.py. Resets the test users' saved layouts when done."""
import sys, subprocess
from playwright.sync_api import sync_playwright
base, db = sys.argv[1], sys.argv[2]
axe = open(sys.argv[3]).read() if len(sys.argv) > 3 else None
PW = 'LLtest-Passw0rd!2026'
fails = []

def check(name, ok, info=''):
    print(('PASS ' if ok else 'FAIL ') + name + ((' :: ' + str(info)) if info and not ok else ''))
    if not ok:
        fails.append(name)

def sql(q):
    return subprocess.run(['mysql', '-ull', '-pllpass', db, '-N', '-e', q], capture_output=True, text=True).stdout.strip()

def login(pg, user):
    pg.goto(base + '/index.php?option=com_users&view=login')
    pg.fill('#username', user); pg.fill('#password', PW)
    pg.click('button.btn-primary:has-text("Log in")'); pg.wait_for_load_state('networkidle')

def open_aq(pg, i):
    pg.goto(f'{base}/index.php?option=com_lateralline&view=aquarium&id={i}', wait_until='networkidle')
    pg.wait_for_timeout(900)

def ids(pg):
    return pg.evaluate("Array.from(document.querySelectorAll('.ll-fish')).map(e => e.getAttribute('data-ll-id'))")

def names(pg):
    return pg.evaluate("Array.from(document.querySelectorAll('[data-ll-hatchery] .ll-h-name')).map(e => e.firstChild.textContent.trim())")

sql("delete from jll_lateralline_layouts")

with sync_playwright() as p:
    b = p.chromium.launch()

    # ---- guest on the public Aquarium
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    open_aq(pg, 1)
    btn = pg.locator('[data-ll-hatchery-btn]')
    check('guest sees the Hatchery button', btn.count() == 1)
    check('panel starts closed', pg.locator('[data-ll-hatchery]').is_hidden() and btn.get_attribute('aria-expanded') == 'false')
    check('7 fish to start', len(ids(pg)) == 7, ids(pg))
    btn.click()
    check('panel opens, expanded true', pg.locator('[data-ll-hatchery]').is_visible() and btn.get_attribute('aria-expanded') == 'true')
    check('focus moves into the panel', pg.evaluate("document.activeElement.id") == 'll-hatchery-t')
    check('guest told to sign in', 'Sign in to keep' in pg.locator('[data-ll-hatchery]').inner_text())
    n = names(pg)
    check('catalog of 8 for a guest', len(n) >= 7 + 8 and 'Bar Chart' in n and 'Campaign Summary' in n and 'Budget' not in n, n)
    pg.locator('[data-ll-add="h-bar"]').click()
    pg.wait_for_timeout(1500)
    check('Bar Chart added', 'h-bar' in ids(pg) and len(ids(pg)) == 8, ids(pg))
    check('added chart drew', pg.locator('[data-ll-id="h-bar"] svg').count() >= 1)
    check('focus moved to the new Remove button', pg.evaluate("document.activeElement.getAttribute('data-ll-remove')") == 'h-bar')
    pg.locator('[data-ll-add="h-campaign"]').click()
    pg.wait_for_timeout(1200)
    t = pg.locator('[data-ll-id="h-campaign"]').inner_text()
    check('Campaign Summary shows file text', 'Spring Hiring Campaign' in t and 'Updated' in t and 'referrals' in t, t[:200])
    check('Campaign Summary has no raw tags', '<' not in t)
    pg.locator('[data-ll-remove="headcount"]').click()
    check('own fish removed', 'headcount' not in ids(pg))
    check('removed fish offered again', pg.locator('[data-ll-add="headcount"]').count() == 1)
    pg.locator('[data-ll-add="headcount"]').click(); pg.wait_for_timeout(900)
    check('restored fish draws', pg.locator('[data-ll-id="headcount"] .ll-kpi-v').count() == 1)
    # a filter still reaches the added fish
    pg.click('#ll-c-dept'); pg.check('[data-ll-multi="dept"] .ll-mlist input[value="Operations"]'); pg.keyboard.press('Escape'); pg.wait_for_timeout(1200)
    check('filter applies to an added fish', pg.locator('[data-ll-id="h-bar"] svg').count() >= 1 and pg.locator('[data-ll-id="h-bar"] .ll-msg').count() == 0)
    pg.keyboard.press('Escape')
    check('Escape closes and focus returns', pg.locator('[data-ll-hatchery]').is_hidden() and pg.evaluate("document.activeElement.hasAttribute('data-ll-hatchery-btn')"))
    check('guest has no saved layout', sql("select count(*) from jll_lateralline_layouts") == '0')
    open_aq(pg, 1)
    check('guest changes end with the page', len(ids(pg)) == 7, ids(pg))
    # a guest cannot post a layout
    st = pg.evaluate("fetch(document.querySelector('[data-ll-aquarium]').dataset.llSave,{method:'POST',body:new URLSearchParams({'x':'1'})}).then(r=>r.status)")
    check('guest layout post refused', st == 403, st)
    check('no page errors (guest)', not errs, errs[:3])
    ctx.close()

    # ---- team user on the Team Aquarium
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    login(pg, 'team1'); open_aq(pg, 2)
    check('team starts with 2 fish', sorted(ids(pg)) == ['grade', 'type'], ids(pg))
    pg.locator('[data-ll-hatchery-btn]').click()
    n = names(pg)
    check('Team does not see Budget (Management stream)', 'Budget' not in n and 'Line Chart' in n, n)
    check('member told changes are saved', 'saved to your account' in pg.locator('[data-ll-hatchery]').inner_text())
    pg.locator('[data-ll-add="h-line"]').click(); pg.wait_for_timeout(1500)
    pg.locator('[data-ll-remove="grade"]').click(); pg.wait_for_timeout(900)
    row = sql("select layout from jll_lateralline_layouts l join jll_users u on u.id=l.user_id where u.username='team1'")
    check('layout saved for team1', '"h-line"' in row and '"grade"' in row, row)
    check('save status shown', 'Saved' in pg.locator('[data-ll-h-status]').inner_text(), pg.locator('[data-ll-h-status]').inner_text())
    open_aq(pg, 2)
    check('layout kept after reload', sorted(ids(pg)) == ['h-line', 'type'], ids(pg))
    check('reloaded added fish has data', pg.locator('[data-ll-id="h-line"] svg').count() >= 1 and pg.locator('[data-ll-id="h-line"] .ll-msg').count() == 0)
    # tampering
    tok = pg.evaluate("document.querySelector('[data-ll-aquarium]').dataset.llToken")
    save = pg.evaluate("document.querySelector('[data-ll-aquarium]').dataset.llSave")
    api = pg.evaluate("document.querySelector('[data-ll-aquarium]').dataset.llApi")
    r = pg.evaluate("""([u,t]) => { const b = new URLSearchParams(); b.append(t,'1'); b.append('add[]','h-budget'); b.append('add[]','nonsense'); b.append('add[]','h-bar'); b.append('remove[]','zzz'); return fetch(u,{method:'POST',body:b}).then(r=>r.json()) }""", [save, tok])
    check('layout cleaned: unreadable and unknown ids dropped', r.get('layout', {}).get('add') == ['h-bar'] and r['layout']['remove'] == [], r)
    r = pg.evaluate("([u]) => fetch(u,{method:'POST',body:new URLSearchParams({'add[]':'h-bar'})}).then(r=>r.status)", [save])
    check('no token, refused', r == 403, r)
    r = pg.evaluate("([u]) => fetch(u).then(r=>r.status)", [save])
    check('GET layout refused', r == 405, r)
    r = pg.evaluate("([u]) => fetch(u+'&f=h-budget').then(r=>r.json())", [api])
    check('Management-only Hatchery fish cannot be fetched by Team', not r.get('fish'), r)
    r = pg.evaluate("([u]) => fetch(u+'&f=h-bar').then(r=>r.json())", [api])
    check('Team can fetch a readable Hatchery fish by name', 'h-bar' in r.get('fish', {}) and 'rows' in r['fish']['h-bar'], str(r)[:120])
    # reset
    open_aq(pg, 2); pg.locator('[data-ll-hatchery-btn]').click()
    pg.locator('[data-ll-reset]').click(); pg.wait_for_timeout(1500)
    check('reset restores the original fish', sorted(ids(pg)) == ['grade', 'type'], ids(pg))
    check('reset forgets the saved layout', sql("select count(*) from jll_lateralline_layouts") == '0')
    check('no page errors (team)', not errs, errs[:3])
    ctx.close()

    # ---- manager sees the Budget preset and it has numbers
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    login(pg, 'mgr1'); open_aq(pg, 2)
    pg.locator('[data-ll-hatchery-btn]').click()
    check('Manager sees Budget', 'Budget' in names(pg))
    pg.locator('[data-ll-add="h-budget"]').click(); pg.wait_for_timeout(1500)
    check('Budget drew for the Manager', pg.locator('[data-ll-id="h-budget"] svg').count() >= 1 and pg.locator('[data-ll-id="h-budget"] .ll-msg').count() == 0)
    pg.locator('[data-ll-add="h-schedule"]').click(); pg.wait_for_timeout(1200)
    check('Schedule table shows leases', pg.locator('[data-ll-id="h-schedule"] table tbody tr').count() >= 4)
    pg.locator('[data-ll-add="h-gaps"]').click(); pg.wait_for_timeout(1500)
    check('Coverage Gaps stacked chart drew', pg.locator('[data-ll-id="h-gaps"] svg').count() >= 1)
    pg.locator('[data-ll-add="h-hr"]').click(); pg.wait_for_timeout(1200)
    check('HR table has a total row', pg.locator('[data-ll-id="h-hr"] tfoot').count() == 1)
    pg.screenshot(path='/tmp/hatchery_open.png')
    if axe:
        for theme in ('light', 'dark'):
            pg.evaluate("t => localStorage.setItem('lateralline:theme', t)", theme)
            pg.reload(wait_until='networkidle'); pg.wait_for_timeout(1500)
            pg.locator('[data-ll-hatchery-btn]').click(); pg.wait_for_timeout(300)
            pg.add_script_tag(content=axe)
            res = pg.evaluate("axe.run('.ll-root', {runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice']})")
            check(f'axe clean with panel open ({theme})', not res['violations'], [(v['id'], [n['target'] for n in v['nodes'][:2]]) for v in res['violations']])
    pg.locator('[data-ll-reset]').click(); pg.wait_for_timeout(500)
    ctx.close()

    # ---- phone width
    ctx = b.new_context(viewport={'width': 390, 'height': 800}); pg = ctx.new_page()
    open_aq(pg, 1); pg.locator('[data-ll-hatchery-btn]').click()
    w = pg.evaluate("document.querySelector('[data-ll-hatchery]').getBoundingClientRect().width")
    check('panel fits a phone', 380 <= w <= 391, w)
    check('no sideways scroll on a phone', pg.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"))
    pg.locator('[data-ll-add="h-bar"]').click(); pg.wait_for_timeout(1000)
    ctx.close()
    b.close()

sql("delete from jll_lateralline_layouts")
print('ALL PASSED' if not fails else 'FAILED %d: %s' % (len(fails), fails))
sys.exit(1 if fails else 0)
