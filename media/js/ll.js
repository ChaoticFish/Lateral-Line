/**
 * Lateral Line spike: the Aquarium front end.
 * Draws the grid (GridStack) and the fish (ECharts as SVG, or plain HTML for KPI and table fish).
 * Every number comes from api.php; nothing here reads a data file.
 *
 * @license GNU General Public License version 2 or later
 */
(function () {
  'use strict';

  var VERSION = '0.0.1';
  var root = document.querySelector('[data-ll-aquarium]');

  if (!root || !window.GridStack || !window.echarts) {
    return;
  }

  var API = root.getAttribute('data-ll-api');
  var AQ = root.getAttribute('data-ll-id');
  var LAYOUT_KEY = 'lateralline:layout:' + AQ;
  var THEME_KEY = 'lateralline:theme';
  var live = root.querySelector('[data-ll-live]');
  var gridEl = root.querySelector('.grid-stack');
  var editBtn = root.querySelector('[data-ll-edit]');
  var resetBtn = root.querySelector('[data-ll-reset]');
  var themeBtn = root.querySelector('[data-ll-theme-btn]');
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var fish = {};
  var editing = false;

  /* ---------- small helpers ---------- */

  function store(key, value) {
    try {
      if (value === undefined) {
        return window.localStorage.getItem(key);
      }

      if (value === null) {
        window.localStorage.removeItem(key);
      } else {
        window.localStorage.setItem(key, value);
      }
    } catch (e) { /* storage can be blocked; the dashboard still works */ }

    return null;
  }

  function say(text) {
    live.textContent = '';
    window.setTimeout(function () { live.textContent = text; }, 30);
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function css(name) {
    return getComputedStyle(root).getPropertyValue(name).trim();
  }

  function colors() {
    return {
      ink: css('--ll-ink'), ink2: css('--ll-ink2'), grid: css('--ll-grid'), base: css('--ll-base'),
      surface: css('--ll-surface'), s1: css('--ll-s1')
    };
  }

  var nf = {};

  function numFmt(key, opts) {
    if (!nf[key]) { nf[key] = new Intl.NumberFormat('en-US', opts); }
    return nf[key];
  }

  /** Format one value by its column's format name. mode: 'full' | 'compact' */
  function fmt(v, col, mode) {
    if (v === null || v === undefined || v === '') { return '–'; }

    var f = col.format;
    var dec = col.decimals !== undefined ? parseInt(col.decimals, 10) : null;

    if (f === 'month' || f === 'date') {
      var m = /^(\d{4})-(\d{2})(?:-(\d{2}))?/.exec(String(v));

      if (!m) { return String(v); }

      var d = new Date(Date.UTC(+m[1], +m[2] - 1, +(m[3] || 1)));
      var o = f === 'month' ? { month: 'short', year: 'numeric', timeZone: 'UTC' }
        : { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' };

      return d.toLocaleDateString('en-US', o);
    }

    if (typeof v !== 'number') { return String(v); }

    var compact = mode === 'compact' && Math.abs(v) >= 10000;
    var base = compact ? { notation: 'compact', maximumFractionDigits: 1 }
      : { maximumFractionDigits: dec === null ? (f === 'currency' ? 0 : 2) : dec,
        minimumFractionDigits: dec === null ? 0 : dec };

    if (f === 'currency') {
      base.style = 'currency';
      base.currency = 'USD';
    } else if (f === 'percent') {
      base.style = 'percent';
    }

    return numFmt(JSON.stringify(base), base).format(v);
  }

  /* ---------- grid ---------- */

  var grid = window.GridStack.init({
    column: 12,
    cellHeight: parseInt(gridEl.getAttribute('data-ll-cell'), 10) || 64,
    margin: 8,
    float: false,
    staticGrid: true,
    animate: !reduced,
    columnOpts: { breakpoints: [{ w: 700, c: 1 }] },
    resizable: { handles: 'se,sw' },
    draggable: { handle: '.ll-head' }
  }, gridEl);

  var items = Array.prototype.slice.call(gridEl.querySelectorAll('.grid-stack-item'));
  var home = {};

  items.forEach(function (el) {
    var n = el.gridstackNode;
    home[el.getAttribute('gs-id')] = { x: n.x, y: n.y, w: n.w, h: n.h };
  });

  function applyLayout(map) {
    grid.batchUpdate();
    items.forEach(function (el) {
      var p = map[el.getAttribute('gs-id')];

      if (p && p.w >= 1 && p.h >= 1 && p.x >= 0 && p.y >= 0 && p.x + p.w <= 12) {
        grid.update(el, { x: p.x, y: p.y, w: p.w, h: p.h });
      }
    });
    grid.batchUpdate(false);
  }

  function saveLayout() {
    if (grid.getColumn() !== 12) { return; }

    var map = {};

    items.forEach(function (el) {
      var n = el.gridstackNode;
      map[el.getAttribute('gs-id')] = { x: n.x, y: n.y, w: n.w, h: n.h };
    });
    store(LAYOUT_KEY, JSON.stringify(map));
  }

  try {
    var saved = JSON.parse(store(LAYOUT_KEY) || 'null');

    if (saved && typeof saved === 'object') { applyLayout(saved); }
  } catch (e) { /* ignore a damaged saved layout */ }

  grid.on('change', function () { if (editing) { saveLayout(); } });

  /* ---------- fish ---------- */

  function bodyOf(el) { return el.querySelector('.ll-body'); }

  function setMsg(body, text, retry, id) {
    body.classList.remove('ll-scroll');
    body.innerHTML = '<p class="ll-msg" role="status">' + esc(text) + '</p>';

    if (retry) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'll-btn';
      b.textContent = 'Try again';
      b.addEventListener('click', function () { load(id); });
      body.appendChild(b);
    }
  }

  function load(id) {
    var f = fish[id];
    var body = bodyOf(f.el);

    body.setAttribute('aria-busy', 'true');
    setMsg(body, 'Loading…', false);

    fetch(API + '?a=' + encodeURIComponent(AQ) + '&f=' + encodeURIComponent(id), {
      credentials: 'same-origin', headers: { Accept: 'application/json' }
    }).then(function (r) {
      if (!r.ok) { throw new Error('http ' + r.status); }

      return r.json();
    }).then(function (data) {
      f.data = data;
      body.removeAttribute('aria-busy');
      draw(id);
    }).catch(function () {
      body.removeAttribute('aria-busy');
      setMsg(body, 'This fish could not load its data.', true, id);
    });
  }

  function disposeChart(f) {
    if (f.chart) { f.chart.dispose(); f.chart = null; }
  }

  function draw(id) {
    var f = fish[id];
    var body = bodyOf(f.el);

    disposeChart(f);
    body.classList.remove('ll-scroll');
    body.innerHTML = '';
    body.removeAttribute('role');
    body.removeAttribute('aria-label');
    body.removeAttribute('tabindex');

    if (!f.data || !f.data.rows || !f.data.rows.length) {
      setMsg(body, 'No data to show.', false, id);
      return;
    }

    if (f.type === 'kpi') {
      drawKpi(f, body);
    } else if (f.type === 'table' || f.asTable) {
      drawTable(f, body);
    } else {
      drawChart(f, body);
    }
  }

  function drawKpi(f, body) {
    var col = f.data.columns[0];
    var v = f.data.rows[0][0];

    body.innerHTML = '<div class="ll-kpi"><p class="ll-kpi-v"></p><p class="ll-kpi-c"></p></div>';
    body.querySelector('.ll-kpi-v').textContent = fmt(v, col, 'compact');
    body.querySelector('.ll-kpi-c').textContent = f.caption || '';

    if (fmt(v, col, 'compact') !== fmt(v, col, 'full')) {
      body.querySelector('.ll-kpi-v').setAttribute('title', fmt(v, col, 'full'));
    }
  }

  function drawTable(f, body) {
    var cols = f.data.columns;
    var h = '<table class="ll-table" aria-labelledby="' + esc(f.titleId) + '"><thead><tr>';

    cols.forEach(function (c) {
      h += '<th scope="col"' + (c.type === 'number' ? ' class="ll-num"' : '') + '>' + esc(c.label) + '</th>';
    });
    h += '</tr></thead><tbody>';
    f.data.rows.forEach(function (r) {
      h += '<tr>';
      r.forEach(function (v, i) {
        var c = cols[i];
        var cell = esc(fmt(v, c, 'full'));

        h += i === 0 ? '<th scope="row">' + cell + '</th>'
          : '<td' + (c.type === 'number' ? ' class="ll-num"' : '') + '>' + cell + '</td>';
      });
      h += '</tr>';
    });
    h += '</tbody></table>';

    body.classList.add('ll-scroll');
    body.setAttribute('role', 'region');
    body.setAttribute('tabindex', '0');
    body.setAttribute('aria-labelledby', f.titleId);
    body.innerHTML = h;
  }

  function summary(f) {
    var cols = f.data.columns;
    var rows = f.data.rows;
    var hi = rows[0];
    var lo = rows[0];

    rows.forEach(function (r) {
      if (r[1] > hi[1]) { hi = r; }

      if (r[1] < lo[1]) { lo = r; }
    });

    return f.title + '. Chart of ' + cols[1].label.toLowerCase() + ' by ' + cols[0].label.toLowerCase() + ', ' +
      rows.length + ' values. Highest: ' + fmt(hi[0], cols[0], 'full') + ', ' + fmt(hi[1], cols[1], 'full') +
      '. Lowest: ' + fmt(lo[0], cols[0], 'full') + ', ' + fmt(lo[1], cols[1], 'full') +
      '. Use the Table view button for every value.';
  }

  function drawChart(f, body) {
    var c = colors();
    var cols = f.data.columns;
    var rows = f.data.rows;
    var gcol = cols[0];
    var mcol = cols[1];
    var n = rows.length;
    var last = n - 1;
    var host = document.createElement('div');

    host.className = 'll-chart';
    host.setAttribute('role', 'img');
    host.setAttribute('aria-label', summary(f));
    body.appendChild(host);

    var chart = window.echarts.init(host, null, { renderer: 'svg' });
    var cats = rows.map(function (r) { return fmt(r[0], gcol, 'full'); });
    var vals = rows.map(function (r) { return r[1]; });

    var tip = {
      backgroundColor: c.surface, borderColor: c.base, borderWidth: 1,
      textStyle: { color: c.ink, fontSize: 12 }, confine: true,
      formatter: function (p) {
        p = Array.isArray(p) ? p[0] : p;

        return '<strong>' + esc(cats[p.dataIndex]) + '</strong><br>' + esc(mcol.label) + ': ' +
          esc(fmt(vals[p.dataIndex], mcol, 'full'));
      }
    };

    var opt = {
      animation: !reduced,
      textStyle: { color: c.ink2, fontFamily: 'system-ui, -apple-system, "Segoe UI", sans-serif' },
      grid: { left: 8, right: f.type === 'line' ? 56 : 12, top: 28, bottom: 8, containLabel: true },
      tooltip: tip,
      xAxis: {
        type: 'category', data: cats, boundaryGap: f.type === 'bar',
        axisLine: { lineStyle: { color: c.base, width: 1 } }, axisTick: { show: false },
        axisLabel: { color: c.ink2, hideOverlap: true, margin: 10 }
      },
      yAxis: {
        type: 'value', splitNumber: 4,
        axisLine: { show: false }, axisTick: { show: false },
        splitLine: { lineStyle: { color: c.grid, width: 1, type: 'solid' } },
        axisLabel: { color: c.ink2, formatter: function (v) { return fmt(v, { format: mcol.format, decimals: 0 }, v >= 10000 ? 'compact' : 'full'); } }
      }
    };

    if (f.type === 'bar') {
      tip.trigger = 'item';
      opt.series = [{
        type: 'bar', data: vals, barMaxWidth: 24,
        itemStyle: { color: c.s1, borderRadius: [4, 4, 0, 0] },
        label: {
          show: n <= 8, position: 'top', color: c.ink, fontSize: 12,
          formatter: function (p) { return fmt(p.value, mcol, 'compact'); }
        },
        emphasis: { itemStyle: { color: c.s1, opacity: 0.85 } }
      }];
    } else {
      tip.trigger = 'axis';
      tip.axisPointer = { type: 'line', lineStyle: { color: c.base, width: 1 } };
      opt.series = [{
        type: 'line', data: vals.map(function (v, i) {
          return i === last ? { value: v, label: { show: true, position: 'right', color: c.ink, fontSize: 12,
            formatter: function (p) { return fmt(p.value, mcol, 'compact'); } } } : v;
        }),
        symbol: 'circle',
        symbolSize: function (v, p) { return p.dataIndex === last ? 10 : 0; },
        itemStyle: { color: c.s1, borderColor: c.surface, borderWidth: 2 },
        lineStyle: { color: c.s1, width: 2, cap: 'round', join: 'round' },
        areaStyle: { color: c.s1, opacity: 0.1 },
        emphasis: { disabled: true }
      }];
    }

    chart.setOption(opt);
    f.chart = chart;
  }

  /* ---------- build the fish list ---------- */

  items.forEach(function (el) {
    var id = el.getAttribute('gs-id');
    var content = el.querySelector('.ll-fish');
    var f = {
      id: id, el: el, type: content.getAttribute('data-ll-type'),
      title: content.getAttribute('data-ll-title'),
      caption: content.getAttribute('data-ll-caption') || '',
      titleId: el.querySelector('.ll-name').id, data: null, chart: null, asTable: false
    };

    fish[id] = f;

    var tbl = el.querySelector('[data-ll-table]');

    if (tbl) {
      tbl.addEventListener('click', function () {
        f.asTable = !f.asTable;
        tbl.setAttribute('aria-pressed', f.asTable ? 'true' : 'false');
        draw(id);
      });
    }

    wireMove(f);

    if (window.ResizeObserver) {
      var raf = 0;

      new window.ResizeObserver(function () {
        window.cancelAnimationFrame(raf);
        raf = window.requestAnimationFrame(function () { if (f.chart) { f.chart.resize(); } });
      }).observe(bodyOf(el));
    }

    load(id);
  });

  /* ---------- keyboard move and resize ---------- */

  function wireMove(f) {
    var btn = f.el.querySelector('[data-ll-move]');
    var on = false;

    function stop() {
      on = false;
      btn.setAttribute('aria-pressed', 'false');
    }

    function where(n) {
      return f.title + ': column ' + (n.x + 1) + ', row ' + (n.y + 1) + ', ' + n.w + ' wide, ' + n.h + ' tall.';
    }

    btn.addEventListener('click', function () {
      on = !on;
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      say(on ? 'Moving ' + f.title + '. Arrow keys move, Shift and arrow keys resize, Enter or Escape to finish.'
        : 'Done. ' + where(f.el.gridstackNode));
    });
    btn.addEventListener('blur', stop);
    btn.addEventListener('keydown', function (e) {
      if (!on) { return; }

      if (e.key === 'Escape' || e.key === 'Enter') {
        e.preventDefault();
        e.stopPropagation();
        stop();
        say('Done. ' + where(f.el.gridstackNode));
        return;
      }

      var d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];

      if (!d) { return; }

      e.preventDefault();

      var n = f.el.gridstackNode;
      var cols = grid.getColumn();
      var next = { x: n.x, y: n.y, w: n.w, h: n.h };

      if (e.shiftKey) {
        next.w = Math.max(n.minW || 1, Math.min(cols - n.x, n.w + d[0]));
        next.h = Math.max(n.minH || 1, n.h + d[1]);
      } else {
        next.x = Math.max(0, Math.min(cols - n.w, n.x + d[0]));
        next.y = Math.max(0, n.y + d[1]);
      }

      grid.update(f.el, next);
      say(where(f.el.gridstackNode));
    });
  }

  /* ---------- toolbar ---------- */

  function setEditing(on) {
    editing = on;
    grid.setStatic(!on);
    root.classList.toggle('ll-editing', on);
    editBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
    resetBtn.hidden = !on;
    Array.prototype.forEach.call(root.querySelectorAll('[data-ll-move]'), function (b) { b.hidden = !on; });
    say(on ? 'Layout editing is on. Drag a fish by its title bar, or use its Move or resize button.'
      : 'Layout editing is off.');
  }

  editBtn.addEventListener('click', function () { setEditing(!editing); });

  resetBtn.addEventListener('click', function () {
    applyLayout(home);
    store(LAYOUT_KEY, null);
    say('Layout reset to the saved Aquarium file.');
  });

  var themes = ['auto', 'light', 'dark'];

  function setTheme(t, announce) {
    root.setAttribute('data-ll-theme', t);
    themeBtn.textContent = 'Theme: ' + t.charAt(0).toUpperCase() + t.slice(1);
    store(THEME_KEY, t);
    Object.keys(fish).forEach(function (id) { if (fish[id].data) { draw(id); } });

    if (announce) { say('Theme set to ' + t + '.'); }
  }

  themeBtn.addEventListener('click', function () {
    setTheme(themes[(themes.indexOf(root.getAttribute('data-ll-theme')) + 1) % themes.length], true);
  });

  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if (root.getAttribute('data-ll-theme') === 'auto') { setTheme('auto', false); }
    });
  }

  var t0 = store(THEME_KEY);

  if (t0 && themes.indexOf(t0) > -1 && t0 !== 'auto') { setTheme(t0, false); }

  window.LateralLine = { version: VERSION, grid: grid, fish: fish };
}());
