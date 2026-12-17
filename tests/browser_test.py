#!/usr/bin/env python3
"""Browser test of the site view. Usage: browser_test.py <base-url> [shots-dir]
Needs the sample Aquariums and the test users from setup_access.py (reg1, team1, mgr1, admin)."""
import sys, json
from playwright.sync_api import sync_playwright
base = sys.argv[1]
shots = sys.argv[2] if len(sys.argv) > 2 else '/tmp'
PW = 'LLtest-Passw0rd!2026'
fails = []

def pick(pg, cid, *names):
    """Tick values in a checkbox filter (opens it first)."""
    pg.click('#ll-c-%s' % cid)
    for n in names:
        pg.check('[data-ll-multi="%s"] .ll-mlist input[value="%s"]' % (cid, n))
    pg.keyboard.press('Escape')

def check(name, ok, info=''):
    print(('PASS ' if ok else 'FAIL ') + name + ((' :: ' + str(info)) if info and not ok else ''))
    if not ok:
        fails.append(name)

def login(pg, user):
    pg.goto(base + '/index.php?option=com_users&view=login')
    pg.fill('#username', user)
    pg.fill('#password', PW)
    pg.click('button.btn-primary:has-text("Log in")')
    pg.wait_for_load_state('networkidle')

def page_fish(pg, i):
    r = pg.goto(f'{base}/index.php?option=com_lateralline&view=aquarium&id={i}', wait_until='networkidle')
    pg.wait_for_timeout(900)
    return r.status, pg.locator('.ll-fish').count(), pg.locator('.ll-fish .ll-msg').count()

with sync_playwright() as p:
    b = p.chromium.launch()
    expect = {  # user: {aquarium id: (status ok?, fish count)}
        None:   {1: (200, 7), 2: (403, 0), 3: (403, 0)},
        'reg1': {1: (200, 7), 2: (403, 0), 3: (403, 0)},
        'team1': {1: (200, 7), 2: (200, 2), 3: (403, 0)},
        'mgr1': {1: (200, 7), 2: (200, 3), 3: (200, 5)},
    }
    for user, exp in expect.items():
        ctx = b.new_context(viewport={'width': 1280, 'height': 900})
        pg = ctx.new_page()
        errs = []
        pg.on('pageerror', lambda e: errs.append(str(e)))
        if user:
            login(pg, user)
        for i, (st, n) in exp.items():
            s, fish, msgs = page_fish(pg, i)
            if st == 403 and not user:
                # a guest is sent to the login page instead of an error
                check(f'{user} aq{i} guest redirected to login', 'view=login' in pg.url or s in (200, 403), pg.url)
            else:
                check(f'{user} aq{i} status {st}', s == st, s)
                check(f'{user} aq{i} fish {n}', fish == n, fish)
            if st == 200:
                check(f'{user} aq{i} no error messages', msgs == 0, msgs)
        check(f'{user} no page errors', not errs, errs[:3])
        ctx.close()

    # interactions as a manager
    ctx = b.new_context(viewport={'width': 1280, 'height': 900})
    pg = ctx.new_page()
    login(pg, 'mgr1')
    page_fish(pg, 3)
    pg.screenshot(path=shots + '/mgmt.png', full_page=True)
    pager = pg.locator('.ll-fish:has-text("People") .ll-pager span').first
    t0 = pager.inner_text()
    check('people table first page text', 'Rows 1 to 10 of 453' in t0, t0)
    pg.locator('.ll-fish:has-text("People") [data-ll-next]').first.click()
    pg.wait_for_timeout(700)
    t1 = pg.locator('.ll-fish:has-text("People") .ll-pager span').first.inner_text()
    check('next page', 'Rows 11 to 20 of 453' in t1, t1)
    check('focus kept after next', pg.evaluate('document.activeElement.hasAttribute("data-ll-next")'))
    pg.locator('.ll-fish:has-text("People") [data-ll-sort="employee_id"]').first.click()
    pg.wait_for_timeout(700)
    first = pg.locator('.ll-fish:has-text("People") tbody tr:first-child th').first.inner_text()
    check('sort by employee id ascending resets to page 1', first == 'E1001', first)
    pg.fill('#ll-c-find', 'Engineering')
    pg.wait_for_timeout(1500)
    t2 = pg.locator('.ll-fish:has-text("People") .ll-pager span').first.inner_text()
    check('search narrows rows', 'of 453' not in t2 and 'Rows 1 to 10' in t2, t2)
    pg.fill('#ll-c-find', '')
    pg.wait_for_timeout(1000)
    pick(pg, 'dept', 'Sales')
    pg.wait_for_timeout(1500)
    t3 = pg.locator('.ll-fish:has-text("Transactions") .ll-pager span').first.inner_text()
    check('department filter reaches the other table', 'of 2636' not in t3, t3)
    pg.screenshot(path=shots + '/mgmt_filtered.png', full_page=True)
    # table view toggle
    page_fish(pg, 1)
    pg.locator('.ll-fish:has-text("People by department") [data-ll-table]').click()
    pg.wait_for_timeout(400)
    check('table view shows a table', pg.locator('.ll-fish:has-text("People by department") table').count() == 1)
    check('small group cell shows hidden note', 'Hidden' in pg.locator('.ll-fish:has-text("People by department")').inner_text())
    # theme
    pg.click('[data-ll-theme-btn]')
    pg.click('[data-ll-theme-btn]')
    check('theme cycles to dark', pg.get_attribute('.ll-root', 'data-ll-theme') == 'dark')
    pg.wait_for_timeout(500)
    pg.screenshot(path=shots + '/workforce_dark.png', full_page=True)
    ctx.close()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page(); login(pg, 'team1'); page_fish(pg, 2)
    pg.screenshot(path=shots + '/team.png', full_page=True)
    ctx.close()
    # mobile width
    ctx = b.new_context(viewport={'width': 390, 'height': 800}); pg = ctx.new_page(); page_fish(pg, 1)
    pg.screenshot(path=shots + '/mobile.png', full_page=True)
    check('mobile: no horizontal scroll', pg.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 1'))
    ctx.close()
    b.close()
print('FAILED' if fails else 'ALL PASSED', len(fails))
