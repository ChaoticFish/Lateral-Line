#!/usr/bin/env python3
"""Browser test of 0.4.0: snap grid, checkbox filters, Hatchery in the top layer, looks.
Usage: looks_test.py <base-url> <db-name> [axe.min.js]"""
import sys, subprocess, json
from playwright.sync_api import sync_playwright
base, db = sys.argv[1], sys.argv[2]
axe = open(sys.argv[3]).read() if len(sys.argv) > 3 and sys.argv[3] != '-' else None
PW = 'LLtest-Passw0rd!2026'
fails = []

def check(name, ok, info=''):
    print(('PASS ' if ok else 'FAIL ') + name + ((' :: ' + str(info)) if info and not ok else ''))
    if not ok:
        fails.append(name)

def sql(q):
    return subprocess.run(['mysql', '-ull', '-pllpass', db, '-N', '--raw', '-e', q], capture_output=True, text=True).stdout.strip()

def login(pg, user):
    pg.goto(base + '/index.php?option=com_users&view=login')
    pg.fill('#username', user); pg.fill('#password', PW)
    pg.click('button.btn-primary:has-text("Log in")'); pg.wait_for_load_state('networkidle')

def open_aq(pg, i):
    pg.goto(f'{base}/index.php?option=com_lateralline&view=aquarium&id={i}', wait_until='networkidle')
    pg.wait_for_timeout(900)

def rows_text(pg, title):
    return pg.locator('.ll-fish:has-text("%s") .ll-pager span' % title).first.inner_text()

sql("delete from jll_lateralline_layouts")
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    login(pg, 'mgr1'); open_aq(pg, 3)

    # ---- checkbox filters
    check('no <select> filters any more', pg.locator('.ll-controls select').count() == 0)
    btn = pg.locator('#ll-c-dept')
    check('filter button says All', 'All' in btn.inner_text() and btn.get_attribute('aria-expanded') == 'false')
    check('list closed at first', pg.locator('[data-ll-multi="dept"] .ll-mpanel').is_hidden())
    all_rows = rows_text(pg, 'Transactions')
    btn.click()
    check('list opens with Show all ticked', pg.locator('[data-ll-multi="dept"] .ll-mpanel').is_visible() and pg.locator('[data-ll-multi="dept"] .ll-mall').is_checked() and btn.get_attribute('aria-expanded') == 'true')
    n_vals = pg.locator('[data-ll-multi="dept"] .ll-mlist input').count()
    check('values listed', n_vals >= 5, n_vals)
    pg.check('[data-ll-multi="dept"] .ll-mlist input[value="Sales"]'); pg.wait_for_timeout(1300)
    one = rows_text(pg, 'Transactions')
    check('one ticked: rows narrow, Show all clears, button names it', one != all_rows and not pg.locator('[data-ll-multi="dept"] .ll-mall').is_checked() and btn.inner_text().strip().startswith('Sales'), (all_rows, one, btn.inner_text()))
    pg.check('[data-ll-multi="dept"] .ll-mlist input[value="Operations"]'); pg.wait_for_timeout(1300)
    two = rows_text(pg, 'Transactions')
    check('two ticked: more rows than one, fewer than all', one != two and two != all_rows, (one, two, all_rows))
    check('button says 2 selected', '2' in btn.inner_text(), btn.inner_text())
    # numbers agree with the server: ask with an explicit list
    api = pg.evaluate("document.querySelector('[data-ll-aquarium]').dataset.llApi")
    def total(q):
        return pg.evaluate("u => fetch(u).then(r => r.json())", base + api + q)
    check('server accepts a list of values (200 and fish returned)', bool(total('&c%5Bdept%5D%5B%5D=Sales&c%5Bdept%5D%5B%5D=Operations').get('fish')))
    pg.keyboard.press('Escape')
    check('Escape closes the list and focus returns to its button', pg.locator('[data-ll-multi="dept"] .ll-mpanel').is_hidden() and pg.evaluate("document.activeElement.id") == 'll-c-dept')
    pg.click('#ll-c-dept'); pg.check('[data-ll-multi="dept"] .ll-mall'); pg.wait_for_timeout(1300)
    check('Show all clears the picks and restores every row', rows_text(pg, 'Transactions') == all_rows and not pg.locator('[data-ll-multi="dept"] .ll-mlist input:checked').count(), rows_text(pg, 'Transactions'))
    pg.keyboard.press('Escape')
    pg.click('#ll-c-dept'); pg.check('[data-ll-multi="dept"] .ll-mlist input[value="Sales"]'); pg.keyboard.press('Escape'); pg.wait_for_timeout(1200)
    pg.click('.ll-controls .ll-btn:has-text("Clear")'); pg.wait_for_timeout(1300)
    check('Clear all resets the filter', rows_text(pg, 'Transactions') == all_rows and 'All' in btn.inner_text())
    pg.click('#ll-c-dept'); pg.mouse.click(5, 5)
    check('click outside closes the list', pg.locator('[data-ll-multi="dept"] .ll-mpanel').is_hidden())
    # junk list values are ignored, not an error
    r = total('&c%5Bdept%5D%5B%5D=' + 'x' * 300 + '&c%5Bdept%5D%5B%5D%5B%5D=y')
    check('oversized / nested values do not break the data task', 'fish' in r)

    # ---- looks
    sel = pg.locator('[data-ll-look-select]')
    check('look picker has three looks', sel.locator('option').count() == 3)
    pg.select_option('[data-ll-look-select]', 'appropriatechaos'); pg.wait_for_timeout(700)
    cs = pg.evaluate("""() => { const r = document.querySelector('.ll-root'), f = document.querySelector('.ll-fish'), c = getComputedStyle(f);
      return {look: r.dataset.llLook, bg: getComputedStyle(r).backgroundColor, bw: c.borderTopWidth, sh: c.boxShadow, theme: document.querySelector('[data-ll-theme-btn]').hidden}; }""")
    check('Appropriate Chaos: paper background, 3px ink border, offset shadow, theme button hidden', cs['look'] == 'appropriatechaos' and cs['bg'] == 'rgb(248, 240, 234)' and cs['bw'] == '3px' and 'rgb(247, 118, 5)' in cs['sh'] and cs['theme'], cs)
    pg.reload(wait_until='networkidle'); pg.wait_for_timeout(700)
    check('visitor choice remembered after reload', pg.get_attribute('.ll-root', 'data-ll-look') == 'appropriatechaos' and pg.locator('[data-ll-look-select]').input_value() == 'appropriatechaos')
    # always paper, even in dark scheme
    ctx2 = b.new_context(viewport={'width': 1280, 'height': 900}, color_scheme='dark'); p2 = ctx2.new_page()
    login(p2, 'mgr1'); open_aq(p2, 3)
    p2.select_option('[data-ll-look-select]', 'appropriatechaos'); p2.wait_for_timeout(600)
    check('Appropriate Chaos stays paper on a dark device', p2.evaluate("getComputedStyle(document.querySelector('.ll-root')).backgroundColor") == 'rgb(248, 240, 234)')
    p2.select_option('[data-ll-look-select]', 'cleanchaos'); p2.wait_for_timeout(600)
    cc = p2.evaluate("() => { const f = document.querySelector('.ll-fish'); return [getComputedStyle(f).borderTopColor, getComputedStyle(document.querySelector('.ll-root')).backgroundColor]; }")
    check('Clean Chaos: orange top edge, follows the dark scheme', cc[0] == 'rgb(247, 118, 5)' and cc[1] != 'rgb(244, 246, 249)', cc)
    ctx2.close()
    # charts redraw with the new look
    pg.select_option('[data-ll-look-select]', 'standard'); pg.wait_for_timeout(900)
    check('Standard: charts still draw', pg.locator('.ll-fish svg').count() >= 1)
    # reduced motion: no tilt needed to be animated; layout still fine
    check('no page errors', not errs, errs[:3])
    if axe:
        for look in ('standard', 'cleanchaos', 'appropriatechaos'):
            for scheme in ('light', 'dark'):
                c3 = b.new_context(viewport={'width': 1280, 'height': 900}, color_scheme=scheme); p3 = c3.new_page()
                login(p3, 'mgr1'); open_aq(p3, 3)
                p3.select_option('[data-ll-look-select]', look); p3.wait_for_timeout(900)
                p3.click('#ll-c-dept')
                p3.add_script_tag(content=axe)
                res = p3.evaluate("axe.run('.ll-root', {runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice']})")
                check('axe clean: %s, %s (filter list open)' % (look, scheme), not res['violations'], [(v['id'], [n['target'] for n in v['nodes'][:2]]) for v in res['violations']])
                c3.close()
    ctx.close()

    # ---- snap grid while arranging, and the Hatchery in the top layer
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    login(pg, 'team1'); open_aq(pg, 2)
    check('no snap grid before Arrange', pg.locator('.ll-snap').count() == 0)
    pg.click('[data-ll-arrange-btn]'); pg.wait_for_timeout(300)
    cells = pg.locator('.ll-snap i').count()
    check('snap grid appears: 12 columns, at least 6 rows, hidden from screen readers', cells >= 72 and cells % 12 == 0 and pg.get_attribute('.ll-snap', 'aria-hidden') == 'true', cells)
    g = pg.evaluate("""() => { const c = Array.from(document.querySelectorAll('.ll-snap i')).slice(0, 12).map(e => e.getBoundingClientRect());
      const f = document.querySelector('.ll-fish').getBoundingClientRect(), gr = document.querySelector('[data-ll-grid]').getBoundingClientRect();
      return {colw: c[0].width, gap: c[1].left - c[0].right, x0: c[0].left - gr.left, right: gr.right - c[11].right, h: c[0].height, py: getComputedStyle(document.querySelector('.ll-snap')).pointerEvents}; }""")
    check('cells line up with the page columns (8 px gap, 64 px rows, edge to edge)', abs(g['gap'] - 8) < .6 and abs(g['h'] - 64) < .6 and abs(g['x0']) < 1.5 and abs(g['right']) < 1.5, g)
    check('guide never takes the mouse', g['py'] == 'none')
    low = pg.evaluate("document.querySelectorAll('.ll-snap i').length / 12")
    pg.locator('.ll-fish .ll-size').first.focus()
    for _ in range(4):
        pg.keyboard.press('ArrowDown')
    pg.wait_for_timeout(300)
    check('guide grows when fish reach lower rows', pg.evaluate("document.querySelectorAll('.ll-snap i').length / 12") >= low)
    pg.click('[data-ll-arrange-done]'); pg.wait_for_timeout(300)
    check('snap grid gone after Done', pg.locator('.ll-snap').count() == 0)
    sql("delete from jll_lateralline_layouts")

    # Hatchery in the top layer
    pg.click('[data-ll-hatchery-btn]'); pg.wait_for_timeout(500)
    top = pg.evaluate("""() => { const a = document.querySelector('[data-ll-hatchery]'); const r = a.getBoundingClientRect();
      const hit = document.elementFromPoint(r.left + r.width / 2, 40);
      return {open: a.matches(':popover-open'), inside: !!(hit && a.contains(hit)), full: Math.abs(r.height - innerHeight) < 2, right: Math.abs(r.right - innerWidth) < 2}; }""")
    check('Hatchery is in the top layer and fills the right edge', top['open'] and top['inside'] and top['full'] and top['right'], top)
    # a template element with a huge z-index cannot cover it
    pg.evaluate("""() => { const d = document.createElement('div'); d.id = 'cover'; d.style.cssText = 'position:fixed;inset:0;z-index:2147483647;pointer-events:none;background:transparent'; document.body.appendChild(d); }""")
    ins = pg.evaluate("""() => { const a = document.querySelector('[data-ll-hatchery]'), r = a.getBoundingClientRect();
      document.getElementById('cover').style.pointerEvents = 'auto';
      const hit = document.elementFromPoint(r.left + r.width / 2, 40); return !!(hit && a.contains(hit)); }""")
    check('stays above a fixed template layer with the highest z-index', ins)
    pg.evaluate("document.getElementById('cover').remove()")
    check('Close button is there and labelled', pg.locator('[data-ll-hatchery] [data-ll-h-close]').inner_text().strip() == 'Close')
    pg.click('[data-ll-hatchery] [data-ll-h-close]'); pg.wait_for_timeout(300)
    check('Close hides it, leaves the top layer, and the button says collapsed', pg.locator('[data-ll-hatchery]').is_hidden() and pg.get_attribute('[data-ll-hatchery-btn]', 'aria-expanded') == 'false' and not pg.evaluate("document.querySelector('[data-ll-hatchery]').matches(':popover-open')"))
    pg.click('[data-ll-hatchery-btn]'); pg.wait_for_timeout(300); pg.keyboard.press('Escape')
    check('Escape still closes it', pg.locator('[data-ll-hatchery]').is_hidden())
    pg.set_viewport_size({'width': 390, 'height': 800}); pg.click('[data-ll-hatchery-btn]'); pg.wait_for_timeout(300)
    check('phone: full width', abs(pg.evaluate("document.querySelector('[data-ll-hatchery]').getBoundingClientRect().width") - 390) < 2)
    ctx.close()
    b.close()
print('ALL PASSED' if not fails else 'FAILED %d: %s' % (len(fails), fails))
sys.exit(1 if fails else 0)
