import json, os, sys
from playwright.sync_api import sync_playwright

URL = os.environ.get("LL_URL", "http://127.0.0.1:8099/index.php")
import os
AXE = open(os.environ.get("LL_AXE", "node_modules/axe-core/axe.min.js")).read()  # npm install axe-core
OUT = os.environ.get("LL_SHOTS", "shots")
os.makedirs(OUT, exist_ok=True)
res = []


def ok(name, cond, extra=""):
    res.append(bool(cond))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else "  <- " + str(extra)))


def pos(page, id):
    return page.evaluate("id=>{const n=document.querySelector('[gs-id=\"'+id+'\"]').gridstackNode;return [n.x,n.y,n.w,n.h]}", id)


def axe(page, label):
    page.add_script_tag(content=AXE)
    r = page.evaluate("async()=>{const r=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','best-practice']}});return r.violations.map(v=>({id:v.id,impact:v.impact,n:v.nodes.length,t:v.nodes.slice(0,3).map(n=>n.target.join(' '))}))}")
    ok("axe: no violations (" + label + ")", not r, json.dumps(r))


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, color_scheme="light")
    page = ctx.new_page()
    errs = []
    page.on("console", lambda m: errs.append(m.text) if m.type in ("error", "warning") else None)
    page.on("pageerror", lambda e: errs.append(str(e)))
    page.on("requestfailed", lambda r: errs.append("FAILED " + r.url))
    page.goto(URL)
    page.wait_for_selector(".ll-chart svg", timeout=8000)
    page.wait_for_timeout(2200)

    ok("8 fish on the page", page.locator(".grid-stack-item").count() == 8)
    ok("two SVG charts drawn", page.locator(".ll-chart svg").count() == 2)
    ok("4 KPI values filled", page.locator(".ll-kpi-v").count() == 4 and all(t.strip() and t.strip() != "–" for t in page.locator(".ll-kpi-v").all_inner_texts()), page.locator(".ll-kpi-v").all_inner_texts())
    print("KPIs:", page.locator(".ll-kpi-v").all_inner_texts())
    ok("2 tables drawn", page.locator("table.ll-table").count() == 2)
    ok("offices table has 7 body rows", page.locator("[gs-id=offices] tbody tr").count() == 7)
    ok("no console errors or failed requests", not errs, errs)
    page.screenshot(path=OUT + "/light.png", full_page=True)
    axe(page, "light, view mode")

    # table view toggle
    page.click("[gs-id=by-region] [data-ll-table]")
    ok("table view swaps chart for table", page.locator("[gs-id=by-region] table").count() == 1 and page.locator("[gs-id=by-region] .ll-chart").count() == 0)
    ok("table view button is pressed", page.get_attribute("[gs-id=by-region] [data-ll-table]", "aria-pressed") == "true")
    rows = page.locator("[gs-id=by-region] tbody tr").all_inner_texts()
    ok("region table first row Northeast $102,612", "Northeast" in rows[0] and "102,612" in rows[0], rows)
    page.click("[gs-id=by-region] [data-ll-table]")
    ok("toggle back to chart", page.locator("[gs-id=by-region] .ll-chart svg").count() == 1)

    # static by default: edit controls hidden
    ok("move buttons hidden in view mode", page.locator("[data-ll-move]:visible").count() == 0)
    ok("grid is static in view mode", page.evaluate("LateralLine.grid.opts.staticGrid") is True or page.evaluate("document.querySelector('.grid-stack').classList.contains('grid-stack-static')"))

    # edit mode + keyboard
    page.click("[data-ll-edit]")
    ok("edit mode shows 8 move buttons", page.locator("[data-ll-move]:visible").count() == 8)
    ok("reset button appears", page.locator("[data-ll-reset]:visible").count() == 1)
    before = pos(page, "orders")
    btn = page.locator("[gs-id=orders] [data-ll-move]")
    btn.focus()
    page.keyboard.press("ArrowDown")
    ok("arrows do nothing until the button is pressed", pos(page, "orders") == before, pos(page, "orders"))
    page.keyboard.press("Enter")  # activates the button
    ok("Enter turns on move mode", btn.get_attribute("aria-pressed") == "true")
    page.keyboard.press("Shift+ArrowRight")
    after = pos(page, "orders")
    ok("Shift+Right widens by one column", after[2] == before[2] + 1, (before, after))
    page.keyboard.press("Shift+ArrowLeft")
    page.keyboard.press("Shift+ArrowLeft")
    page.keyboard.press("Shift+ArrowLeft")
    ok("cannot shrink below the minimum (2 wide)", pos(page, "orders")[2] == 2, pos(page, "orders"))
    page.keyboard.press("ArrowLeft")
    ok("arrow moves it left (or swaps place)", pos(page, "orders")[0] <= before[0])
    page.wait_for_timeout(150)
    announce = page.inner_text("[data-ll-live]")
    ok("move is announced to screen readers", "column" in announce and "wide" in announce, announce)
    page.keyboard.press("Escape")
    ok("Escape ends move mode", btn.get_attribute("aria-pressed") == "false")
    moved = pos(page, "orders")

    # bounds on the right edge
    page.locator("[gs-id=headcount] [data-ll-move]").focus()
    page.keyboard.press("Enter")
    for _ in range(4):
        page.keyboard.press("ArrowRight")
    hp = pos(page, "headcount")
    ok("cannot move off the right edge", hp[0] + hp[2] <= 12, hp)
    page.keyboard.press("Escape")

    # persistence
    saved = page.evaluate("localStorage.getItem('lateralline:layout:demo')")
    ok("layout saved to localStorage", saved and "orders" in saved)
    page.reload()
    page.wait_for_selector(".ll-chart svg", timeout=8000)
    page.wait_for_timeout(500)
    ok("saved layout restored after reload", pos(page, "orders") == moved, (pos(page, "orders"), moved))
    page.click("[data-ll-edit]")
    page.click("[data-ll-reset]")
    page.wait_for_timeout(400)
    ok("Reset layout restores the saved Aquarium file", pos(page, "orders") == [3, 0, 3, 2], pos(page, "orders"))
    ok("Reset clears storage", page.evaluate("localStorage.getItem('lateralline:layout:demo')") is None)

    # pointer resize on a chart (drag SE handle), chart follows
    h0 = page.locator("[gs-id=by-region] .ll-chart").bounding_box()
    page.hover("[gs-id=by-region] .ll-head")
    handle = page.locator("[gs-id=by-region] .ui-resizable-se")
    hb = handle.bounding_box()
    page.mouse.move(hb["x"] + hb["width"] / 2, hb["y"] + hb["height"] / 2)
    page.mouse.down()
    page.mouse.move(hb["x"] + 60, hb["y"] + 130, steps=8)
    page.mouse.up()
    page.wait_for_timeout(600)
    h1 = page.locator("[gs-id=by-region] .ll-chart").bounding_box()
    ok("dragging the corner handle makes the chart bigger", h1["height"] > h0["height"] + 40, (h0, h1))
    svg = page.locator("[gs-id=by-region] .ll-chart svg").bounding_box()
    ok("chart SVG resized with its box", abs(svg["height"] - h1["height"]) < 4, (svg, h1))
    page.click("[data-ll-reset]")
    page.click("[data-ll-edit]")

    # dark
    page.click("[data-ll-theme-btn]")  # auto -> light
    page.click("[data-ll-theme-btn]")  # light -> dark
    page.wait_for_timeout(2200)
    ok("theme button says Dark", "Dark" in page.inner_text("[data-ll-theme-btn]"))
    page.screenshot(path=OUT + "/dark.png", full_page=True)
    axe(page, "dark, forced")
    page.click("[data-ll-theme-btn]")  # back to auto
    ctx.close()

    # OS dark, auto
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, color_scheme="dark")
    page = ctx.new_page()
    page.goto(URL)
    page.wait_for_selector(".ll-chart svg", timeout=8000)
    bg = page.evaluate("getComputedStyle(document.querySelector('.ll-fish')).backgroundColor")
    ok("OS dark + auto theme paints the dark surface", bg == "rgb(25, 25, 25)", bg)
    ctx.close()

    # phone width
    ctx = b.new_context(viewport={"width": 390, "height": 800})
    page = ctx.new_page()
    page.goto(URL)
    page.wait_for_selector(".ll-chart svg", timeout=8000)
    page.wait_for_timeout(2200)
    xs = page.evaluate("[...document.querySelectorAll('.grid-stack-item')].map(e=>e.getBoundingClientRect().left)")
    ws = page.evaluate("[...document.querySelectorAll('.grid-stack-item')].map(e=>e.getBoundingClientRect().width)")
    ok("phone: one column, every fish full width", len(set(round(x) for x in xs)) == 1 and min(ws) > 330, (xs, ws))
    ok("phone: no sideways page scroll", page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), page.evaluate("document.documentElement.scrollWidth"))
    page.screenshot(path=OUT + "/phone.png", full_page=True)
    ctx.close()

    # reduced motion + forced colors do not crash
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, reduced_motion="reduce", forced_colors="active")
    page = ctx.new_page()
    e2 = []
    page.on("pageerror", lambda e: e2.append(str(e)))
    page.goto(URL)
    page.wait_for_selector(".ll-chart svg", timeout=8000)
    ok("reduced motion + forced colors: renders, no errors", not e2, e2)
    ctx.close()
    b.close()

print("\n%d passed, %d failed" % (sum(res), len(res) - sum(res)))
sys.exit(0 if all(res) else 1)
