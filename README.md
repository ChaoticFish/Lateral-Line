# Lateral Line (spike 0.0.1)

Dashboards for Joomla, built from **Fish** (widgets) on an **Aquarium** (the canvas), fed by **Streams** (data files). This is the first test spike: a plain PHP demo page, **not** a Joomla package yet. It proves the grid, the charts and the server-side totals before the real build starts.

Prefix `ll-` (CSS, `--ll-*`, `data-ll-*`, localStorage `lateralline:*`). **FLAG:** not yet searched against the site template's CSS (registry rule 7) and not yet confirmed free of clashes beyond the CFD registry.

## Run it

1. PHP 8.1 or newer, nothing else. From this folder: `php -S 127.0.0.1:8099`
2. Open `http://127.0.0.1:8099/index.php`

No internet is needed at any point: every library is in `media/vendor/`.

## What's in the spike

- **Four fish types:** `kpi` (one big number), `bar`, `line` (ECharts, drawn as SVG), `table`.
- **Aquarium page:** 12-column grid. Drag a fish by its title bar, drag a corner to resize (Edit layout button).
- **Keyboard:** in edit mode each fish has a *Move or resize* button. Press it, then arrow keys move, Shift+arrows resize, Enter or Escape finishes. Changes are announced to screen readers.
- **Table view** on every chart fish (same numbers, plain table).
- **Layout is remembered** in the browser (`localStorage`, per Aquarium); *Reset layout* goes back to the saved file.
- **Theme:** Auto (follows the device), Light, Dark. Colors are the validated default dataviz palette; **FLAG:** swapping in the CFD palette needs a re-run of the palette validator.
- **All totals are done on the server** (PHP). The browser only receives the numbers.

## Folders

| Path | What |
|---|---|
| `index.php` | demo page: reads an Aquarium file and writes the grid |
| `api.php` | data endpoint: `api.php?a=<aquarium>&f=<fish>` (GET only) |
| `aquariums/demo.json` | the saved dashboard: streams, fish, queries, grid positions |
| `data/` | `sales.csv` (720 made-up orders), `offices.json` (7 made-up offices) |
| `src/` | `Stream.php` (reads files), `Query.php` (filter, group, total, sort), `Aquarium.php` (loads and checks the spec) |
| `media/js/ll.js`, `media/css/ll.min.css` | front end; CSS is minified with properties sorted A-Z |
| `src-css/ll.css`, `build.py` | readable CSS and the script that builds the minified file (`python3 build.py`) |
| `media/vendor/` | ECharts 6.1.0 (common build, Apache-2.0, with LICENSE and NOTICE) and GridStack 14.1.1 (MIT, with LICENSE) |
| `tests/` | `server_test.php` (53 checks), `browser_test.py` (35 checks, needs Playwright and axe-core) |

## The Aquarium file (`aquariums/demo.json`)

```json
{ "title": "...", "subtitle": "...",
  "streams": { "sales": { "type": "csv", "file": "sales.csv" } },
  "fish": [ { "id": "by-region", "type": "bar", "title": "Revenue by region", "stream": "sales",
              "caption": "kpi only",
              "query": { "groupBy": "region", "groupLabel": "Region",
                         "measures": [ { "agg": "sum", "field": "revenue", "as": "revenue", "label": "Revenue", "format": "currency" } ],
                         "sort": { "by": "revenue", "dir": "desc" }, "limit": 10,
                         "filters": [ { "field": "date", "op": ">=", "value": "2026-01-01" } ] },
              "grid": { "x": 0, "y": 2, "w": 5, "h": 5 } } ] }
```

- **Query, totals:** `measures` (`agg`: sum, count, avg, min, max; `field` or `*` for count; `format`: currency, number, percent, month, date; `decimals`), optional `groupBy` (a column, or `date:day`, `date:month`, `date:year` for ISO dates).
- **Query, plain rows:** `select` (list of columns, each `field`, `label`, `format`) instead of `measures`.
- **Filters** ops: `=`, `!=`, `>`, `>=`, `<`, `<=`, `in` (list), `contains`.
- Numbers are worked out by column: a column is a number only if every filled cell is one.
- The grid is 12 columns wide; `grid.x + grid.w` must be 12 or less.

## Security notes

- The browser never sends a query. It asks for a fish **by id**; the file and query come from the saved Aquarium file. The only thing a visitor can add is filters, and those are checked against the real column names and a fixed list of operators.
- File names are checked (letters, digits, `.`, `_`, `-`, ending `.csv` or `.json`) and resolved inside `data/`. Aquarium ids are lowercase letters, digits, `_`, `-`.
- `data/`, `src/` and `aquariums/` each carry an `.htaccess` that denies web access (Apache) and an empty `index.html`. **PHP's built-in server ignores `.htaccess`**, so `data/sales.csv` can be fetched directly while testing with `php -S`. In the Joomla package the data folder should live outside the web root or be locked the same way as Pecking Order's.
- Caps: 10 MB per file, 100,000 rows read, 5,000 rows returned.
- **Not in the spike:** Joomla access levels per fish or per Stream. The Aquarium file has no access field yet.

## Test checklist (by hand)

1. Open the page: 4 number tiles, 2 charts, 2 tables, no errors in the browser console.
2. Tiles read **$337.6K**, **720**, **$468.95**, **186**.
3. *Table view* on each chart swaps it for a table and back. *Revenue by region* first row: Northeast, $102,612.
4. *Edit layout*: drag a fish by its title bar; drag a corner handle; the chart follows the box size.
5. Keyboard only: Tab to a *Move or resize* button, Enter, arrows, Shift+arrows, Escape. Nothing moves before Enter.
6. Reload: your layout is still there. *Reset layout* puts everything back.
7. *Theme* button cycles Auto, Light, Dark; charts redraw in the new colors.
8. Narrow the window to a phone width: one column, no sideways page scroll.
9. Offices table (JSON file) and Products table (CSV file, totalled by product) both fill.

## Not built yet

Links between fish (clicking one filters the others), the builder (palette, settings panel, save), Joomla component and module, Streams for the Joomla database or SquidForm, more fish types, export, texture fills for the accessibility setting, custom ECharts build.

## Changelog

### 0.0.1
- First spike: server-side Streams (CSV, JSON), totals/filters/sorts, four fish types, GridStack Aquarium with drag, resize, keyboard move/resize, table view, saved layout, light/dark/auto theme.

## Licences

ECharts: Apache-2.0 (LICENSE and NOTICE kept in `media/vendor/echarts/`). GridStack: MIT (`media/vendor/gridstack/LICENSE`). Lateral Line's own code: GPL-2.0-or-later (**GUESS:** matches the other CFD extensions).
