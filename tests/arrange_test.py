#!/usr/bin/env python3
"""Browser test of Arrange (move and resize, snapped to the grid). Usage: arrange_test.py <base-url> <db-name> [axe.min.js]
Needs the sample Aquariums with a Hatchery and the users from setup_access.py (admin is a Super User and so an editor)."""
import sys, subprocess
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

POS = """() => { const o = {}; document.querySelectorAll('.ll-fish').forEach(e => { const g = k => +e.style.getPropertyValue('--ll-' + k);
  o[e.getAttribute('data-ll-id')] = [g('x') - 1, g('y') - 1, g('w'), g('h')]; }); return o; }"""

def sane(pos):
    """No overlaps, everything inside 12 columns."""
    items = list(pos.items())
    for i, (a, r) in enumerate(items):
        if r[0] < 0 or r[1] < 0 or r[0] + r[2] > 12:
            return False, f'{a} outside {r}'
        for b, s in items[i + 1:]:
            if r[0] < s[0] + s[2] and s[0] < r[0] + r[2] and r[1] < s[1] + s[3] and s[1] < r[1] + r[3]:
                return False, f'{a} {r} overlaps {b} {s}'
    return True, ''

def cell(pg):
    return pg.evaluate("""() => { const g = document.querySelector('[data-ll-grid]'), cs = getComputedStyle(g), gap = parseFloat(cs.columnGap);
      return (g.getBoundingClientRect().width - 11 * gap) / 12 + gap; }""")

sql("delete from jll_lateralline_layouts")
orig = {a: sql(f"select spec from jll_lateralline_aquariums where id={a}") for a in (1,)}
import tempfile, os
with sync_playwright() as p:
    b = p.chromium.launch()

    # ---- a signed-in, non-editor person on the public Aquarium
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    errs = []; pg.on('pageerror', lambda e: errs.append(str(e)))
    login(pg, 'team1'); open_aq(pg, 1)
    start = pg.evaluate(POS)
    check('start positions are the saved ones', start['headcount'] == [0, 0, 3, 2] and start['bydept'] == [0, 2, 6, 5], start)
    btn = pg.locator('[data-ll-arrange-btn]')
    check('Arrange button there, not pressed', btn.count() == 1 and btn.get_attribute('aria-pressed') == 'false')
    check('no Save-as-default button for a non-editor', pg.locator('[data-ll-arrange-default]').count() == 0)
    check('no handles before Arrange', pg.locator('.ll-handle').count() == 0)
    btn.click()
    check('bar shows and handles appear (2 per fish)', pg.locator('[data-ll-arrangebar]').is_visible() and pg.locator('.ll-handle').count() == 14, pg.locator('.ll-handle').count())
    check('focus on the first Move handle', pg.evaluate("document.activeElement.classList.contains('ll-move')"))

    # keyboard move: headcount one column right; it now overlaps hires25, which must be pushed
    pg.locator('[data-ll-id="headcount"] .ll-move').focus()
    pg.keyboard.press('ArrowRight')
    pos = pg.evaluate(POS)
    ok, why = sane(pos)
    check('keyboard move snaps one column and nothing overlaps', pos['headcount'][:2] == [1, 0] and ok, (pos['headcount'], why))
    check('focus kept on the handle', pg.evaluate("document.activeElement.classList.contains('ll-move')"))
    # move far right: clamps to the edge
    for _ in range(15):
        pg.keyboard.press('ArrowRight')
    pos = pg.evaluate(POS)
    check('stops at the right edge', pos['headcount'][0] + pos['headcount'][2] == 12, pos['headcount'])
    check('still no overlaps', sane(pos)[0], sane(pos)[1])
    # keyboard resize: kpi cannot go below its minimum (2 x 2)
    pg.locator('[data-ll-id="headcount"] .ll-size').focus()
    for _ in range(4):
        pg.keyboard.press('ArrowLeft')
    pos = pg.evaluate(POS)
    check('resize stops at the type minimum', pos['headcount'][2] == 2, pos['headcount'])
    pg.keyboard.press('ArrowDown'); pg.keyboard.press('ArrowDown')
    check('resize taller', pg.evaluate(POS)['headcount'][3] == 4, pg.evaluate(POS)['headcount'])
    check('no overlaps after resizing', sane(pg.evaluate(POS))[0], sane(pg.evaluate(POS))[1])

    # pointer drag: bydept two columns right is not possible (w6 at x0 -> fine), try one row down + 3 columns
    c = cell(pg)
    box = pg.locator('[data-ll-id="byloc"] .ll-move').bounding_box()
    before = pg.evaluate(POS)['byloc']
    pg.mouse.move(box['x'] + box['width'] / 2, box['y'] + box['height'] / 2)
    pg.mouse.down()
    pg.mouse.move(box['x'] + 40, box['y'] + 30, steps=5)
    check('ghost shows while dragging', pg.locator('.ll-ghost').count() == 1)
    pg.mouse.move(box['x'] + box['width'] / 2 - 2 * c + 3, box['y'] + box['height'] / 2 + 2, steps=8)
    pg.mouse.up()
    after = pg.evaluate(POS)
    check('pointer move snapped to whole columns', after['byloc'][0] == before[0] - 2 and after['byloc'][2:] == before[2:], (before, after['byloc']))
    check('ghost gone after drop', pg.locator('.ll-ghost').count() == 0)
    check('no overlaps after the drag', sane(after)[0], sane(after)[1])
    # pointer resize
    pg.locator('[data-ll-id="hires"] .ll-size').scroll_into_view_if_needed(); pg.wait_for_timeout(200)
    box = pg.locator('[data-ll-id="hires"] .ll-size').bounding_box()
    before = after['hires']
    pg.mouse.move(box['x'] + 10, box['y'] + 10); pg.mouse.down()
    pg.mouse.move(box['x'] + 10, box['y'] + 10 + 2 * 72 + 4, steps=8); pg.mouse.up()
    after = pg.evaluate(POS)
    check('pointer resize snapped to whole rows', after['hires'][3] == before[3] + 2 and after['hires'][:3] == before[:3], (before, after['hires']))
    check('no overlaps after the resize', sane(after)[0], sane(after)[1])
    # charts followed their new size
    pg.wait_for_timeout(800)
    w = pg.evaluate("document.querySelector('[data-ll-id=\"bydept\"] svg').getBoundingClientRect().width")
    f = pg.evaluate("document.querySelector('[data-ll-id=\"bydept\"]').getBoundingClientRect().width")
    check('chart fits its card', 0 < w <= f, (w, f))

    # saved to the account
    pg.wait_for_timeout(900)
    row = sql("select layout from jll_lateralline_layouts l join jll_users u on u.id=l.user_id where u.username='team1'")
    check('positions saved for team1', '"pos"' in row and '"headcount"' in row, row[:120])
    mine = pg.evaluate(POS)
    pg.locator('[data-ll-arrange-done]').click()
    check('Done hides the bar and handles', pg.locator('[data-ll-arrangebar]').is_hidden() and pg.locator('.ll-handle').count() == 0)
    check('focus back on Arrange', pg.evaluate("document.activeElement.hasAttribute('data-ll-arrange-btn')"))
    order = pg.evaluate("Array.from(document.querySelectorAll('.ll-fish')).map(e => e.getAttribute('data-ll-id'))")
    ys = [(mine[i][1], mine[i][0]) for i in order]
    check('reading order follows the picture', ys == sorted(ys), ys)
    open_aq(pg, 1)
    check('arrangement kept after reload', pg.evaluate(POS) == mine, (pg.evaluate(POS), mine))
    check('save-as-default is refused for a non-editor', pg.evaluate("""() => { const r = document.querySelector('[data-ll-aquarium]'), b = new URLSearchParams();
      b.append(r.dataset.llToken, '1'); b.append('pos', JSON.stringify({headcount: {x: 0, y: 0, w: 3, h: 2}}));
      return fetch(r.dataset.llSave.replace('aquarium.layout', 'aquarium.defaultlayout'), {method: 'POST', body: b}).then(r => r.status) }""") == 403)
    # junk positions are dropped on the server
    r = pg.evaluate("""() => { const r = document.querySelector('[data-ll-aquarium]'), b = new URLSearchParams();
      b.append(r.dataset.llToken, '1'); b.append('pos', JSON.stringify({headcount: {x: 11, y: 0, w: 5, h: 2}, bydept: {x: 0, y: 0, w: 6, h: 5}, nope: {x: 0, y: 0, w: 1, h: 1}, hires: {x: 0, y: 0, w: 1, h: 1}}));
      return fetch(r.dataset.llSave, {method: 'POST', body: b}).then(r => r.json()) }""")
    check('server drops positions off the grid, unknown fish and too-small fish', list(r['layout']['pos'].keys()) == ['bydept'], r)
    # reset restores the sample positions
    open_aq(pg, 1); pg.locator('[data-ll-hatchery-btn]').click(); pg.locator('[data-ll-reset]').click(); pg.wait_for_timeout(800)
    check('reset restores the Aquarium positions', pg.evaluate(POS) == start, pg.evaluate(POS))
    check('no saved row after reset', sql("select count(*) from jll_lateralline_layouts") == '0')
    check('no page errors (member)', not errs, errs[:3])
    ctx.close()

    # ---- phone: Arrange is not offered
    ctx = b.new_context(viewport={'width': 390, 'height': 800}); pg = ctx.new_page()
    open_aq(pg, 1)
    check('no Arrange on a phone', pg.locator('[data-ll-arrange-btn]').is_hidden())
    ctx.close()

    # ---- an editor can save the arrangement as the default for everyone
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    login(pg, 'admin'); open_aq(pg, 1)
    pg.locator('[data-ll-arrange-btn]').click()
    check('editor sees Save-as-default', pg.locator('[data-ll-arrange-default]').count() == 1)
    if axe:
        pg.add_script_tag(content=axe)
        res = pg.evaluate("axe.run('.ll-root', {runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice']})")
        check('axe clean while arranging', not res['violations'], [(v['id'], [n['target'] for n in v['nodes'][:2]]) for v in res['violations']])
    pg.locator('[data-ll-id="ft"] .ll-move').focus(); pg.keyboard.press('ArrowDown'); pg.keyboard.press('ArrowDown')
    want = pg.evaluate(POS)
    pg.locator('[data-ll-arrange-default]').click(); pg.wait_for_timeout(1200)
    check('saved-as-default message', 'default' in pg.locator('[data-ll-arrange-status]').inner_text().lower(), pg.locator('[data-ll-arrange-status]').inner_text())
    pg.locator('[data-ll-arrange-done]').click()
    ctx.close()
    ctx = b.new_context(viewport={'width': 1280, 'height': 900}); pg = ctx.new_page()
    open_aq(pg, 1)
    got = pg.evaluate(POS)
    check('a guest now sees the new default', got == want, (got, want))
    ctx.close()
    b.close()

# put the sample Aquarium back exactly as it was
subprocess.run(['mysql', '-ull', '-pllpass', db, '-e', 'update jll_lateralline_aquariums set spec=0x%s where id=1' % orig[1].encode().hex()], capture_output=True, text=True)
sql("delete from jll_lateralline_layouts")
print('ALL PASSED' if not fails else 'FAILED %d: %s' % (len(fails), fails))
sys.exit(1 if fails else 0)
