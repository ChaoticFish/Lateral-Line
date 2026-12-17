# Lateral Line 0.4.0

Dashboards for Joomla from CSV and JSON files. By Chaotic Fish Design.

Joomla 5.4.x and 6.x, PHP 8.2 or newer, MySQL or MariaDB. (PostgreSQL is not supported yet.)

| Word | Meaning |
|---|---|
| Aquarium | one dashboard (a page of fish) |
| Fish | one chart, number tile or table |
| Stream | a data source: an uploaded CSV or JSON file, or two Streams linked together |
| Hatchery | the right-side popup where people add and remove fish |
| Currents | the future links between fish (Stage 3, not built) |

**All sample data is made up.** No real people, money or vendors.

## What 0.4.0 does

- Upload CSV or JSON files as Streams (up to 10 MB, first 100,000 rows read).
- Link two Streams on up to three key columns (for example Budget and Actual).
- Show Aquariums on the site: number tiles (with optional target bar), bar (grouped or stacked), line, pie/donut, and tables.
- Tables with thousands of rows are paged, sorted, searched and totalled **on the server**; the browser only gets one page.
- Filter drop-downs and a search box on top of the page, applied to every fish.
- Access control: Aquarium, fish and Stream each have a view level; the strictest wins.
- Small-group hiding: a group with fewer rows than the Stream's setting (default 5) is hidden from visitors.
- **Hatchery** (new in 0.2.0): a button on the Aquarium opens a panel on the right. Anyone who can see the Aquarium can add fish from the admin's list and remove fish. Signed-in people have their changes saved to their account; guests keep them only until they leave the page. "Back to the original layout" undoes everything.
- **Looks and checkbox filters** (new in 0.4.0): see the sections below.
- **Arrange** (0.3.0): move and resize fish; they snap to the 12-column page and never overlap (see below).
- **Campaign Summary**: a text fish that shows text from a JSON file (see below).
- Light, dark and automatic theme; keyboard and screen reader support; a table view for every chart.

Aquariums are laid out by writing JSON (an editor with examples is on the Aquarium screen). The drag-and-drop layout builder is not built yet.

## Install

1. System, Install, Extensions, upload `pkg_lateralline-0.1.0.zip`.
2. On a first install Lateral Line adds sample Streams and three sample Aquariums and creates the data folder `lateralline-data/` at the site root.
3. Components, Lateral Line, Streams, **Check folder**. Read every line it reports.
4. Make a menu item of type Lateral Line, Aquarium, or open `index.php?option=com_lateralline&view=aquarium&id=1`.

Uninstalling removes the component and its two database tables. It leaves the data folder in place so that nothing is lost by accident; delete it yourself if you want it gone.

## The Hatchery

The panel opens in the browser's top layer, so it sits above everything else on the page (template headers included) and has a Close button; Esc also closes it.

The admin decides what people can add by listing fish under `"hatchery"` in the Aquarium JSON (the examples panel has a starter). **No `"hatchery"` list means no Hatchery button.**

- Each Hatchery fish is a normal fish (`type`, `title`, `stream`, `query`, `grid`) plus an optional `label`, `group` (the heading it is listed under) and `description`. Its `grid` needs only `w` and `h`; the page places it in the first free spot.
- A person only sees Hatchery fish they may read: the fish's own `"access"` and the level of every Stream it reads still apply. A Team member never sees Management-only fish in the list, and the server will not hand over their data if asked for it by name.
- Removing a fish takes it off that person's page only; it is listed again under "Put back".
- Saved changes are kept per person, per Aquarium, in `#__lateralline_layouts`. They hold only ids, never queries. Deleting the Aquarium deletes them.
- Added fish go in the order they were added after the Aquarium's own fish. Moving and resizing is not built yet.
- The panel is not a blocking window: it slides over the right edge, Esc closes it, and focus goes back to the button. On a phone it takes the full width.

**Ready-made fish (made-up, all guesses):** the sample Hatchery lists Bar Chart, Pie Chart, Line Chart, Area Chart, Campaign Summary, HR, Coverage Gaps, Schedule and (for Management) Budget. Apart from Campaign Summary they are ordinary charts or tables on the sample data, named after the fields you listed. Their meaning is not known yet; they are labels to be redefined once the client's real fields are known.

### Campaign Summary (text from a file)

A `text` fish shows plain text from a Stream: a JSON file such as `{"rows":[{"heading":"...","body":"...","updated":"2026-12-01"}]}` (or a CSV with the same columns). Blank lines in `body` start a new paragraph. The text is shown as plain text; HTML in it is not run. To change what it says, open the Stream and upload a new file with the same columns (or replace the file on the server). The sample is `campaign_summary.json`.

## Looks

Three looks, picked from a **Look** box in the page header (remembered in the visitor's browser):

- **Standard** - the plain default.
- **Clean Chaos** - CFD purple and orange, follows light/dark.
- **Appropriate Chaos** - Amy's style: cream paper with ink text and hard coloured shadows, always paper even on a dark page (so the Theme button hides). Small tilt that straightens on hover, focus and while arranging.

The first look comes from the menu item (**Display > Look**), else the Aquarium JSON (`"look": "cleanchaos"`), else Standard. The old names `chaos` and `chaotic` mean Clean Chaos. To hide the picker, set **Display > Show the look picker** to No on the menu item. Chart colours are the same validated set in every look (**guess**: only the frame changes). Fonts: the looks use the CFD kit's `--font-voice` and `--font-mono` and fall back to plain system fonts, so load Caveat and Space Mono in the template if you want them.

## Filters

Department-style filters are now a drop-down of **checkboxes** with **Show all** at the top. Tick more than one value and the fish show all of them. Show all (or unticking everything) clears the filter; Esc or a click outside closes the list. Search boxes work as before.

## Full-width pages

Make a menu item for the Aquarium, then on **Display** turn on **Full width**: the Aquarium drops its own side padding and rounded corners. Lateral Line cannot widen the template itself. On the menu item's **Page Display** tab, set a **Page Class** (for example `ll-fullpage`): it is added to the Aquarium's outer element, and also appears on the template's `<body>` in most templates, so your full-width template position can key off it.

## Arrange (move and resize)

The **Arrange** button sits next to the Hatchery button (same rule: it shows when the Aquarium JSON has a `"hatchery"` key; an empty list is enough). It is hidden on phone widths (under 700 px).

- Each fish gets a **Move** pill (top left) and a **resize** handle (bottom right). Drag with a mouse or finger, or focus a handle and use the arrow keys: one grid cell per press, announced to screen readers.
- Everything snaps to the 12-column grid. A faint guide of 12 columns appears over the page while arranging, and a dashed outline shows where the fish will land.
- Fish never overlap: the fish you moved stays put, fish in its way are pushed down, then everything slides up into free space.
- Fish can't be made smaller than their type allows (number tile 2 x 2, charts and tables 3 x 3, text 3 x 2).
- Signed-in people have their arrangement saved to their account per Aquarium. Guests keep it until they leave the page. "Back to the original layout" in the Hatchery undoes it.
- People who can edit Lateral Line (`core.edit`) also see **Save as the default for everyone**. It rewrites the sizes and places of the Aquarium's own fish in its JSON. It does not touch Hatchery fish or other people's saved arrangements, so people who arranged before keep their own.

## Team and Management access

Lateral Line does not create user groups. Use Joomla's own access control:

1. Users, Groups: create **Team** and **Management** (parent: Registered is fine).
2. Users, Access Levels: create **Team** with groups Team **and Management** (managers see everything the team sees), and **Management** with the Management group only.
3. Open each Aquarium and Stream and choose the level. In the Aquarium JSON, a fish's `"access"` is the **number** of a view level (the list is shown beside the editor).
4. The sample Aquariums use Joomla's standard levels (1 Public, 2 Registered, 3 Special). Change the `"access": 3` in the sample JSON to your Management level number.

A person who is not allowed in sees a sign-in page (guests) or a "not allowed" page. Fish a person may not read are removed on the server; their titles and queries are never sent.

## The data folder

Default `lateralline-data/` at the site root, changed in Options. Files get random names (`s<12 hex>.csv`).

- Apache: the folder gets a `.htaccess` that denies all web access.
- **Nginx, IIS and some hosts ignore `.htaccess`.** Either add a deny rule for the folder or set Options, Data folder to a path **outside** the web root (an absolute path). Check folder tries to download a test file over the web and tells you if it worked.
- Check folder also reports writability, PHP upload limits and `memory_limit` (128M or more is recommended for large files).

## Streams

- CSV: handles a byte-order mark, comma/semicolon/pipe/tab delimiters, quoted fields, blank lines. Values like `$1,234.50` and `(20)` are numbers. A value with a leading zero (a ZIP code) stays text. Dates are ISO (`2026-03-04`) or US `3/4/2026`; set "Dates are written as" for day-first files.
- JSON: a list of objects, or `{"rows":[...]}`.
- Each column's detected type can be forced (number, date, text) and a column can be **hidden**: it is removed before any dashboard can touch it (use this for names).
- **Linked Stream**: first Stream's rows are kept; the second Stream is added up per key by default (so budget lines are never duplicated), its columns get a prefix (`actual_`), and a `<prefix>rows` count is added. The match report shows unmatched rows. "All rows of both" keeps spending that has no budget line.

## Aquarium JSON (v1) in short

```json
{
  "title": "...", "subtitle": "...",
  "controls": [ {"id":"dept","type":"select","label":"Department","column":"department"},
                {"id":"find","type":"search","label":"Find"} ],
  "fish": [ {
    "id": "by-dept", "type": "bar", "title": "...", "stream": "hr_people",
    "access": 8,
    "grid": {"x":0,"y":0,"w":6,"h":5},
    "query": { "filters":[{"field":"status","op":"=","value":"Active"}],
               "groupBy":"department", "seriesBy":"grade", "top":5,
               "measures":[{"agg":"count","as":"n","label":"People"}] }
  } ]
}
```

- `type`: `kpi`, `bar`, `line`, `pie`, `table`, `text`. Options: `stack`, `area`, `donut`, `kpi{value,target}`, `pageSize` (default 25, max 100).
- Filters: `= != > >= < <= in contains`. Aggregates: `sum count avg min max`. Group buckets: `date:day|month|quarter|year|fy`.
- `seriesBy` needs one plain measure; at most 8 series, the rest fold into "Other". `top: N` folds the rest into "Other".
- Calculated measures: `{"calc":["div","actual","budget"],"as":"used","format":"percent"}` (add, sub, mul, div).
- Table fish use `select` (a list of columns, optionally `{"field","format","total":"sum"}`), `sort`, `pageSize`.
- The grid is 12 columns wide; `h` is in rows of 64 px. On phones fish stack in one column.

## Privacy notes (read before loading real HR data)

- Small-group hiding hides a group of fewer than N rows (Stream setting; default 5). A hidden group is blank in charts and tables and left out of totals.
- **Known limit:** if one fish shows a total and another shows the other groups, someone can subtract and work out a hidden group. Do not show both for sensitive splits, or raise the Stream's setting.
- A row listing (a table with `select`) on a Stream with small-group hiding on is refused unless that fish has its own `"access"` level, so listings are always a deliberate choice.
- Hidden columns are stripped at load time.
- The data task answers GET only, sends `no-store` and `nosniff`, and returns generic errors. Details appear only to people who may edit Lateral Line.
- Nothing is sent to any outside service. ECharts 6.1.0 is bundled locally (Apache-2.0; licence in `media/js/vendor/echarts`).

## Hand-test checklist

On a clean Joomla 5.4 and a clean Joomla 6:

- [ ] Install the package. Both sample data messages appear; Components menu shows Lateral Line.
- [ ] Streams: **Check folder** reports writable; note the web-access result for your server.
- [ ] Streams: open People; 453 rows and the `name` column is marked hidden.
- [ ] Upload a small CSV; preview and detected types look right. Upload a `.exe` or `.php`: refused.
- [ ] Open Budget against actual: match report shows unmatched counts; totals equal Budget's total.
- [ ] Try deleting Budget: refused while the linked Stream uses it.
- [ ] Open the three sample Aquariums as a guest, a Registered user, a Team user and a Management user; each sees only what they should.
- [ ] Workforce overview: Communications (3 people) is blank in the department chart with the privacy note.
- [ ] Management detail: Next/Previous, click a column heading to sort, type in Find, pick a Department; totals change; focus stays on the control you used.
- [ ] Table view button works on each chart; Theme button cycles automatic, light, dark.
- [ ] Phone width (about 390 px): one column, no sideways scroll.
- [ ] Hatchery: open it as a guest, add Bar Chart and Campaign Summary, remove a fish, press Esc (focus returns to the button), reload (changes gone, because guests are not saved).
- [ ] Hatchery as a Team user: Budget is not listed; add Line Chart, remove a fish, reload (kept); "Back to the original layout" restores it.
- [ ] Hatchery as a Manager: Budget is listed and draws with numbers.
- [ ] Campaign Summary: replace the sample file in Streams with one with different text; the fish shows the new text.
- [ ] Arrange: drag a fish and resize another with the mouse; they snap and nothing overlaps. Try the same with the keyboard (Tab to a Move pill, arrow keys).
- [ ] Arrange as a signed-in user: reload, the arrangement is kept; "Back to the original layout" restores it. As a guest it is not kept.
- [ ] Arrange as an editor: "Save as the default for everyone", then open the Aquarium as a guest: new layout.
- [ ] Filters: open Department, tick two values, the fish show both; Show all restores everything; Esc closes.
- [ ] Look picker: try all three; reload (kept); Appropriate Chaos stays cream on a dark device.
- [ ] Menu item with Look = Appropriate Chaos, Show the look picker = No, Full width = Yes: opens in that look with no picker and no side padding.
- [ ] Arrange: the 12-column guide shows while arranging and goes away on Done.
- [ ] Hatchery: opens above the template's own header/menu and the Close button works.
- [ ] Admin: open an Aquarium (or Stream), press Close and Save & Close: you return to the list with no 404.
- [ ] Update over 0.1.0: the sample Aquariums gain the Hatchery button; your own Aquariums do not.
- [ ] Keyboard only: reach every control; screen reader announces "Filters applied" and the page range.
- [ ] Uninstall: tables and menu entry gone; data folder left behind.

## Updating from 0.1.0

Install the new package over the old one. The new table is added, the sample text Stream is added if the 0.1.0 samples are there, and the three sample Aquariums get a Hatchery **only if they have none**. Aquariums you made or edited are not touched: add a `"hatchery"` list to them to turn the panel on.

## Not built yet

Drag-and-drop layout *building* in the admin, choosing your own Stream and fields for a new fish, Image, Scatter and Gauge fish, Currents (click one fish to filter others), saved filter sets, caching for very large files, XLSX, PostgreSQL, languages other than English, and the update server (done in its own chat).

## Guesses (please confirm)

- Licence GPL-2.0-or-later.
- Default small-group size 5.
- Donut/pie works best with at most about 5 slices plus Other (the wrap colours are not validated beyond 8 categorical slots).
- A linked Stream keeps the first Stream's rows by default.
- Sample levels 1/2/3 stand in for the client's Team and Management levels.
- The Hatchery panel is open to everyone who can see the Aquarium (your instruction), enabled per Aquarium by a `"hatchery"` list.
- Guests can use the panel but their changes are not kept.
- Budget, HR, Coverage Gaps and Schedule are labels for ordinary charts; what they should really show is unknown.
- Collision rule when you move a fish: yours stays, others are pushed down, then everything slides up. Easy to change if the client wants fish to stay where they are put.
- Looks: the three names, which parts each look changes, and keeping chart colours the same in every look.
- Appropriate Chaos hides the Theme button (it is always paper).
- Full width only removes the Aquarium's own padding; the template does the rest.
- Arrange is hidden under 700 px, and is on only for Aquariums with a `"hatchery"` key.
- "Save as the default" changes only the Aquarium's own fish, not other people's saved arrangements.
- A ninth series in a stacked chart folds into "Other" (the palette has eight validated colours).

## Tests that ship in the source zip

- `tests/unit_test.php`: the data layer against independent Python numbers (74 checks).
- `tests/looks_test.py`: checkbox filters (server and screen), the three looks (paper on a dark device, remembered choice), the snap guide, the Hatchery in the top layer above a max-z-index layer, axe in every look, light and dark.
- `tests/arrange_test.py`: keyboard and mouse move and resize, snapping, no overlaps, saving, reset, phone width, tampered positions, editor default, axe while arranging.
- `tests/hatchery_test.py`: guest, Team and Manager adds and removes, saving, tampering, phone width, axe with the panel open.
- `tests/browser_test.py`, `tests/admin_test.py`, `tests/axe_test.py`: Playwright and axe on a test site; `tests/setup_access.py` creates the Team and Management groups and test users.

## Changelog

### 0.4.0
- Arrange shows a 12-column snap guide.
- Filters are checkbox lists with Show all; several values can be ticked (the data task accepts a list).
- Hatchery opens in the browser's top layer (above all template layers); Close button kept; full width on phones.
- Looks: Standard, Clean Chaos, Appropriate Chaos; picker on the page; menu item options Look, Show the look picker, Full width; `"look"` key in the Aquarium JSON.
- No database change.

### 0.3.0
- Arrange: move and resize fish with mouse, touch or keyboard; snap to the grid; no overlaps; saved per signed-in person; editors can save it as the default for everyone.
- Fixed: Close and Save & Close on an Aquarium in the admin gave "404 View not found ... aquaria". Streams got the same protection.
- No database change.

### 0.2.0
- Hatchery: right-side panel to add and remove fish, open to everyone who can see an Aquarium; saved per signed-in person (`#__lateralline_layouts`), kept for the page visit for guests; "Back to the original layout".
- New `"hatchery"` list in the Aquarium JSON (checked when saved); fish type `text` (Campaign Summary) reading text from a Stream.
- Sample Hatchery with Bar, Pie, Line, Area, Campaign Summary, HR, Coverage Gaps, Schedule and Budget (all made-up designs); sample Campaign Summary file.
- Update from 0.1.0 adds the new table and sample text, and the sample Hatchery to untouched sample Aquariums.
- Fixed: a ninth series in a stacked chart reused the first colour; it now folds into "Other". Long one-word axis labels slant instead of breaking mid-word.

### 0.1.0
- First working component: Streams (CSV, JSON, linked), Aquariums (JSON layout), site view with number tiles, bar, line, pie/donut and server-paged tables, filters, access levels, small-group hiding, folder check, sample data.
