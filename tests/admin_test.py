#!/usr/bin/env python3
"""Admin screens test. Usage: admin_test.py <base-url> [shots-dir]"""
import sys, os, tempfile
from playwright.sync_api import sync_playwright
base = sys.argv[1]
shots = sys.argv[2] if len(sys.argv) > 2 else '/tmp'
PW = 'LLtest-Passw0rd!2026'
fails = []

def check(name, ok, info=''):
    print(('PASS ' if ok else 'FAIL ') + name + ((' :: ' + str(info)[:300]) if info and not ok else ''))
    if not ok:
        fails.append(name)

A = base + '/administrator/index.php?option=com_lateralline'
with sync_playwright() as p:
    b = p.chromium.launch()
    pg = b.new_page(viewport={'width': 1300, 'height': 900})
    errs = []
    pg.on('pageerror', lambda e: errs.append(str(e)))
    pg.goto(base + '/administrator/index.php')
    pg.fill('#mod-login-username', 'admin'); pg.fill('#mod-login-password', PW)
    pg.click('button.btn-primary:has-text("Log in")'); pg.wait_for_selector('text=Home Dashboard'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(2500)

    def body(): return pg.inner_text('body')
    def notices(): return pg.inner_text('#system-message-container').replace('\n', ' ')

    pg.goto(A + '&view=aquariums'); check('aquariums list', 'Workforce overview (sample)' in body(), body()[:300])
    pg.screenshot(path=shots + '/a_aquariums.png')
    pg.goto(A + '&view=streams'); check('streams list', 'budget_vs_actual' in body() and 'Budget against actual' in body(), body()[:300])
    pg.screenshot(path=shots + '/a_streams.png')

    # check folder
    pg.click('button:has-text("Check folder")'); pg.wait_for_load_state('networkidle')
    n = notices(); print('CHECK:', n)
    check('check folder says writable', 'writable' in n, n)
    check('check folder flags web exposure on php -S (expected)', 'downloaded' in n or 'blocked' in n or 'could not run' in n, n)

    # stream edit (file)
    pg.click('a:has-text("People (HR sample)")'); pg.wait_for_load_state('networkidle')
    check('stream edit shows preview rows', '453 rows' in body() and 'employee_id' in body(), body()[:500])
    check('hidden column badge', 'hidden' in body())
    pg.screenshot(path=shots + '/a_stream_edit.png', full_page=True)
    pg.click('joomla-toolbar-button:has-text("Save & Close") button, #toolbar-save button'); pg.wait_for_load_state('networkidle')
    check('stream saves without a new upload', 'saved' in notices().lower(), notices())

    # upload new CSV
    d = tempfile.mkdtemp(); f = os.path.join(d, 'tiny.csv')
    open(f, 'w').write('region;amount\nNorth;$1,200.50\nSouth;(20)\nNorth;300\n')
    pg.goto(A + '&view=streams'); pg.click('button:has-text("Upload a file")'); pg.wait_for_load_state('networkidle')
    pg.fill('#jform_title', 'Tiny test'); pg.set_input_files('#jform_upload', f)
    pg.click('#toolbar-apply button'); pg.wait_for_load_state('networkidle')
    check('upload saved', 'saved' in notices().lower(), notices() + body()[:300])
    check('preview shows 3 rows', '3 rows' in body(), body()[:400])
    check('dollar/parentheses read as number', 'Number' in body(), body()[:600])
    # bad file
    bad = os.path.join(d, 'bad.exe'); open(bad, 'w').write('x')
    pg.goto(A + '&view=streams'); pg.click('button:has-text("Upload a file")'); pg.wait_for_load_state('networkidle')
    pg.fill('#jform_title', 'Bad'); pg.set_input_files('#jform_upload', bad)
    pg.click('#toolbar-apply button'); pg.wait_for_load_state('networkidle')
    check('bad extension refused', 'csv' in notices().lower() and 'json' in notices().lower(), notices())
    pg.goto(A + '&task=stream.cancel')

    # linked stream form
    pg.goto(A + '&view=streams'); pg.click('a:has-text("Link two Streams")'); pg.wait_for_load_state('networkidle')
    check('linked form shows key inputs', pg.locator('#ll-key-l-0').count() == 1, body()[:300])
    pg.screenshot(path=shots + '/a_link_new.png', full_page=True)
    pg.goto(A + '&task=stream.cancel')

    # existing linked stream
    pg.goto(A + '&view=streams'); pg.click('a:has-text("Budget against actual")'); pg.wait_for_load_state('networkidle')
    check('link report shown', 'Match report' in body() and 'matched' in body(), body()[:600])
    pg.screenshot(path=shots + '/a_link_edit.png', full_page=True)
    pg.goto(A + '&task=stream.cancel')

    # delete refused while in use
    pg.goto(A + '&view=streams')
    pg.locator('tr:has-text("Budget (sample)") input[type=checkbox]').first.check()
    pg.click('#toolbar-delete button')
    pg.get_by_role('button', name='Yes', exact=True).click()
    pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(500)
    check('in-use stream cannot be deleted', 'still used' in (notices() + body()), notices())

    # aquarium edit with bad json
    pg.goto(A + '&view=aquariums'); pg.click('a:has-text("Workforce overview (sample)")'); pg.wait_for_load_state('networkidle')
    check('aquarium edit shows streams help', 'hr_people' in body() and 'Access level numbers' in body())
    pg.screenshot(path=shots + '/a_aquarium_edit.png', full_page=True)
    # Close must go back to the list (Joomla once guessed "aquaria" for the list view)
    pg.click('#toolbar-cancel button'); pg.wait_for_load_state('networkidle')
    check('Close on an Aquarium returns to the list', 'view=aquariums' in pg.url and 'View not found' not in body() and 'Workforce overview (sample)' in body(), (pg.url, body()[:150]))
    pg.click('a:has-text("Workforce overview (sample)")'); pg.wait_for_load_state('networkidle')
    pg.click('#toolbar-save button'); pg.wait_for_load_state('networkidle')
    check('Save & Close on an Aquarium returns to the list', 'view=aquariums' in pg.url and 'View not found' not in body(), (pg.url, body()[:150]))
    pg.click('a:has-text("Workforce overview (sample)")'); pg.wait_for_load_state('networkidle')
    pg.fill('#jform_spec', '{"title":"x","fish":[{"id":"a","type":"bar","stream":"nope"}]}')
    pg.click('#toolbar-apply button'); pg.wait_for_load_state('networkidle')
    check('bad spec refused with reasons', 'layout has problems' in (notices() + body()).lower() or 'stream' in notices().lower(), notices())
    pg.goto(A + '&task=aquarium.cancel')
    check('cancel by address also lands on the list', 'View not found' not in body(), body()[:120])

    # duplicate
    pg.goto(A + '&view=aquariums')
    pg.locator('tr:has-text("Workforce overview (sample)") input[type=checkbox]').first.check()
    pg.click('button:has-text("Duplicate")'); pg.wait_for_load_state('networkidle')
    check('duplicate works', 'duplicated' in notices().lower(), notices())
    check('no page errors', not errs, errs[:3])
    b.close()
print('FAILED' if fails else 'ALL PASSED', len(fails))
