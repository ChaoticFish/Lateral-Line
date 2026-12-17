/**
 * Lateral Line: the Aquarium front end (site view).
 * Draws the fish (ECharts as SVG for charts, plain HTML for number tiles and tables).
 * Every number comes from the data task on the server; nothing here reads a data file.
 *
 * @license GNU General Public License version 2 or later
 */
(function () {
  'use strict';

  var VERSION = '0.1.0';
  var root = document.querySelector('[data-ll-aquarium]');
  var specEl = document.querySelector('[data-ll-spec]');

  if (!root || !specEl || !window.echarts) {
    return;
  }

  var spec;

  try {
    spec = JSON.parse(specEl.textContent);
  } catch (e) {
    return;
  }

  var API = root.getAttribute('data-ll-api');
  var THEME_KEY = 'lateralline:theme';
  var live = root.querySelector('[data-ll-live]');
  var gridEl = root.querySelector('[data-ll-grid]');
  var ctlEl = root.querySelector('[data-ll-controls]');
  var themeBtn = root.querySelector('[data-ll-theme-btn]');
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var fish = {};
  var values = {};
  var seq = 0;

  /* ---------- small helpers ---------- */

  function T(key, a, b, c) {
    var s = (window.Joomla && window.Joomla.Text && window.Joomla.Text._(key)) || key;
    var args = [a, b, c];
    var i = 0;

    return s.replace(/%s/g, function () { var v = args[i++]; return v === undefined ? '' : v; });
  }

  function store(key, value) {
    try {
      if (value === undefined) { return window.localStorage.getItem(key); }

      if (value === null) { window.localStorage.removeItem(key); } else { window.localStorage.setItem(key, value); }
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

  function css(name) { return getComputedStyle(root).getPropertyValue(name).trim(); }

  function colors() {
    var s = [];

    for (var i = 1; i <= 8; i++) { s.push(css('--ll-s' + i)); }

    return {
      ink: css('--ll-ink'), ink2: css('--ll-ink2'), grid: css('--ll-grid'), base: css('--ll-base'),
      surface: css('--ll-surface'), other: css('--ll-other'), s: s
    };
  }

  var nf = {};

  function numFmt(key, opts) {
    if (!nf[key]) { nf[key] = new Intl.NumberFormat(document.documentElement.lang || 'en-US', opts); }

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

      return d.toLocaleDateString(document.documentElement.lang || 'en-US', o);
    }

    if (typeof v !== 'number') { return String(v); }

    var compact = mode === 'compact' && Math.abs(v) >= 10000;
    var base = compact ? { notation: 'compact', maximumFractionDigits: 1 }
      : { maximumFractionDigits: dec === null ? (f === 'currency' ? 0 : 2) : dec,
        minimumFractionDigits: dec === null ? 0 : dec };

    if (f === 'currency') {
      base.style = 'currency';
      base.currency = 'USD';
      base.currencyDisplay = 'narrowSymbol';
    } else if (f === 'percent') {
      base.style = 'percent';
      if (!compact) { base.maximumFractionDigits = dec === null ? 1 : dec; }
    }

    return numFmt(JSON.stringify(base), base).format(v);
  }

  function hiddenSet(data) {
    var set = {};
    var s = data && data.meta && data.meta.suppressed;

    if (s) { s.forEach(function (p) { set[p[0] + ':' + p[1]] = true; }); }

    return set;
  }

  function cellText(v, col, hid, r, c) {
    if (hid[r + ':' + c]) { return T('COM_LATERALLINE_JS_FEWER'); }

    return fmt(v, col, 'full');
  }

  /* ---------- network ---------- */

  function controlQuery() {
    var q = '';

    Object.keys(values).forEach(function (id) {
      if (values[id] !== '') { q += '&c%5B' + encodeURIComponent(id) + '%5D=' + encodeURIComponent(values[id]); }
    });

    return q;
  }

  function get(extra) {
    return fetch(API + controlQuery() + (extra || ''), {
      credentials: 'same-origin', headers: { Accept: 'application/json' }
    }).then(function (r) {
      if (!r.ok) { throw new Error('http ' + r.status); }

      return r.json();
    });
  }

  /* ---------- fish shells ---------- */

  var grid = spec.fish;

  function buildShell(def) {
    var g = def.grid || { x: 0, y: 0, w: 4, h: 4 };
    var el = document.createElement('section');
    var uid = 'll-f' + (++seq);

    el.className = 'll-fish ll-t-' + def.type;
    el.style.setProperty('--ll-x', String(g.x + 1));
    el.style.setProperty('--ll-y', String(g.y + 1));
    el.style.setProperty('--ll-w', String(g.w));
    el.style.setProperty('--ll-h', String(g.h));
    el.setAttribute('aria-labelledby', uid + '-t');
    el.innerHTML = '<header class="ll-head"><div><h2 class="ll-name" id="' + uid + '-t">' + esc(def.title) + '</h2>' +
      (def.subtitle ? '<p class="ll-cap">' + esc(def.subtitle) + '</p>' : '') + '</div>' +
      (def.type === 'bar' || def.type === 'line' || def.type === 'pie'
        ? '<button type="button" class="ll-btn ll-btn-s" aria-pressed="false" data-ll-table></button>' : '') +
      '</header><div class="ll-body"></div>';

    var f = {
      id: def.id, def: def, el: el, titleId: uid + '-t', body: el.querySelector('.ll-body'),
      data: null, chart: null, asTable: false, page: 1, sortBy: null, sortDir: 'asc', ticket: 0
    };

    fish[def.id] = f;
    gridEl.appendChild(el);

    var tbl = el.querySelector('[data-ll-table]');

    if (tbl) {
      tbl.textContent = T('COM_LATERALLINE_JS_TABLE_VIEW');
      tbl.addEventListener('click', function () {
        f.asTable = !f.asTable;
        tbl.setAttribute('aria-pressed', f.asTable ? 'true' : 'false');
        tbl.textContent = T(f.asTable ? 'COM_LATERALLINE_JS_CHART_VIEW' : 'COM_LATERALLINE_JS_TABLE_VIEW');
        draw(f);
      });
    }

    if (window.ResizeObserver) {
      var raf = 0;

      new window.ResizeObserver(function () {
        window.cancelAnimationFrame(raf);
        raf = window.requestAnimationFrame(function () { if (f.chart) { f.chart.resize(); } });
      }).observe(f.body);
    }

    return f;
  }

  function setMsg(f, text, retry) {
    disposeChart(f);
    f.body.classList.remove('ll-scroll');
    f.body.innerHTML = '<p class="ll-msg" role="status">' + esc(text) + '</p>';

    if (retry) {
      var b = document.createElement('button');

      b.type = 'button';
      b.className = 'll-btn';
      b.textContent = T('COM_LATERALLINE_JS_RETRY');
      b.addEventListener('click', function () { reloadAll(); });
      f.body.appendChild(b);
    }
  }

  function disposeChart(f) {
    if (f.chart) { f.chart.dispose(); f.chart = null; }
  }

  function draw(f) {
    var d = f.data;

    disposeChart(f);
    f.body.classList.remove('ll-scroll');
    f.body.innerHTML = '';
    ['role', 'aria-label', 'tabindex', 'aria-labelledby'].forEach(function (a) { f.body.removeAttribute(a); });

    if (!d) { return; }

    if (d.error) {
      setMsg(f, T('COM_LATERALLINE_JS_ERROR'), true);
      return;
    }

    if (!d.rows || !d.rows.length) {
      setMsg(f, T('COM_LATERALLINE_JS_NO_DATA'), false);
      return;
    }

    if (f.def.type === 'kpi') {
      drawKpi(f);
    } else if (f.def.type === 'table' || f.asTable) {
      drawTable(f);
    } else {
      drawChart(f);
    }
  }

  /* ---------- number tile ---------- */

  function colIndex(cols, key, fallback) {
    for (var i = 0; i < cols.length; i++) { if (cols[i].key === key) { return i; } }

    return fallback;
  }

  function drawKpi(f) {
    var d = f.data;
    var k = f.def.kpi || {};
    var vi = k.value ? colIndex(d.columns, k.value, 0) : 0;
    var ti = k.target ? colIndex(d.columns, k.target, -1) : -1;
    var col = d.columns[vi];
    var v = d.rows[0][vi];
    var hid = hiddenSet(d);
    var html = '<div class="ll-kpi"><p class="ll-kpi-v"></p><p class="ll-kpi-c"></p>';

    if (ti > -1 && d.rows[0][ti] && typeof v === 'number') {
      html += '<div class="ll-meter" aria-hidden="true"><span style="width:' +
        Math.max(0, Math.min(100, (v / d.rows[0][ti]) * 100)).toFixed(1) + '%"></span></div>';
    }

    f.body.innerHTML = html + '</div>';

    var vEl = f.body.querySelector('.ll-kpi-v');
    var cEl = f.body.querySelector('.ll-kpi-c');

    if (hid['0:' + vi]) {
      vEl.textContent = '–';
      cEl.textContent = T('COM_LATERALLINE_JS_FEWER');
      return;
    }

    vEl.textContent = fmt(v, col, 'compact');
    cEl.textContent = col.label + (ti > -1 && d.rows[0][ti] != null ? ' · ' + T('COM_LATERALLINE_JS_OF_TARGET', fmt(d.rows[0][ti], d.columns[ti], 'compact')) : '');

    if (fmt(v, col, 'compact') !== fmt(v, col, 'full')) { vEl.setAttribute('title', fmt(v, col, 'full')); }
  }

  /* ---------- table ---------- */

  function drawTable(f) {
    var d = f.data;
    var cols = d.columns;
    var hid = hiddenSet(d);
    var def = f.def;
    var h = '<table class="ll-table" aria-labelledby="' + esc(f.titleId) + '"><thead><tr>';

    cols.forEach(function (c, i) {
      var cls = c.type === 'number' ? ' class="ll-num"' : '';
      var sorted = f.sortBy === c.key ? (f.sortDir === 'desc' ? 'descending' : 'ascending') : 'none';

      if (def.sortable) {
        h += '<th scope="col"' + cls + ' aria-sort="' + sorted + '"><button type="button" class="ll-sort" data-ll-sort="' + esc(c.key) + '" title="' +
          esc(T('COM_LATERALLINE_JS_SORT_BY', c.label)) + '">' + esc(c.label) + '<span aria-hidden="true">' + (sorted === 'ascending' ? ' ▲' : sorted === 'descending' ? ' ▼' : '') + '</span></button></th>';
      } else {
        h += '<th scope="col"' + cls + '>' + esc(c.label) + '</th>';
      }
    });
    h += '</tr></thead><tbody>';
    d.rows.forEach(function (r, ri) {
      h += '<tr>';
      r.forEach(function (v, i) {
        var c = cols[i];
        var cell = esc(cellText(v, c, hid, ri, i));

        h += i === 0 ? '<th scope="row">' + cell + '</th>'
          : '<td' + (c.type === 'number' ? ' class="ll-num"' : '') + '>' + cell + '</td>';
      });
      h += '</tr>';
    });
    h += '</tbody>';

    if (d.totals) {
      h += '<tfoot><tr>';
      d.totals.forEach(function (v, i) {
        var c = cols[i];

        h += i === 0 ? '<th scope="row">' + esc(T(d.meta && d.meta.pages !== undefined ? 'COM_LATERALLINE_JS_TOTAL_ALL' : 'COM_LATERALLINE_JS_TOTAL')) + '</th>'
          : '<td' + (c.type === 'number' ? ' class="ll-num"' : '') + '>' + (v === null ? '' : esc(fmt(v, c, 'full'))) + '</td>';
      });
      h += '</tr></tfoot>';
    }

    h += '</table>';

    var foot = '';

    if (d.meta && d.meta.pages !== undefined) {
      var m = d.meta;
      var from = m.matched ? (m.page - 1) * m.pageSize + 1 : 0;
      var to = Math.min(m.matched, m.page * m.pageSize);

      foot = '<div class="ll-pager"><span>' + esc(T('COM_LATERALLINE_JS_ROWS_OF', numFmt('n', {}).format(from), numFmt('n', {}).format(to), numFmt('n', {}).format(m.matched))) + '</span>' +
        '<button type="button" class="ll-btn ll-btn-s" data-ll-prev' + (m.page <= 1 ? ' disabled' : '') + '>' + esc(T('COM_LATERALLINE_JS_PREV')) + '</button>' +
        '<button type="button" class="ll-btn ll-btn-s" data-ll-next' + (m.page >= m.pages ? ' disabled' : '') + '>' + esc(T('COM_LATERALLINE_JS_NEXT')) + '</button></div>';
    } else if (d.meta && d.meta.hiddenGroups) {
      foot = '<p class="ll-note">' + esc(T('COM_LATERALLINE_JS_HIDDEN_NOTE')) + '</p>';
    }

    var wrap = '<div class="ll-scroll" role="region" tabindex="0" aria-label="' + esc(T('COM_LATERALLINE_JS_TABLE_LABEL', f.def.title)) + '">' + h + '</div>' + foot;

    f.body.innerHTML = wrap;

    var prev = f.body.querySelector('[data-ll-prev]');
    var next = f.body.querySelector('[data-ll-next]');

    if (prev) { prev.addEventListener('click', function () { f.page = Math.max(1, f.page - 1); reloadOne(f, 'prev'); }); }

    if (next) { next.addEventListener('click', function () { f.page += 1; reloadOne(f, 'next'); }); }

    Array.prototype.forEach.call(f.body.querySelectorAll('[data-ll-sort]'), function (b) {
      b.addEventListener('click', function () {
        var k = b.getAttribute('data-ll-sort');

        f.sortDir = f.sortBy === k && f.sortDir === 'asc' ? 'desc' : 'asc';
        f.sortBy = k;
        f.page = 1;
        reloadOne(f, 'sort', k);
      });
    });
  }

  /* ---------- charts ---------- */

  function chartSummary(f) {
    var d = f.data;
    var cols = d.columns;
    var rows = d.rows;
    var hi = null;
    var tot = 0;

    rows.forEach(function (r) {
      for (var i = 1; i < r.length; i++) {
        if (typeof r[i] === 'number') {
          tot += r[i];

          if (!hi || r[i] > hi.v) { hi = { v: r[i], g: r[0], s: cols[i] }; }
        }
      }
    });

    var what = f.def.title + '. ' + (cols.length > 2 ? cols.slice(1).map(function (c) { return c.label; }).join(', ') : cols[1].label) +
      ' by ' + cols[0].label.toLowerCase() + ', ' + rows.length + ' values.';

    if (hi) {
      what += ' Highest: ' + fmt(hi.g, cols[0], 'full') + (cols.length > 2 ? ' (' + hi.s.label + ')' : '') + ', ' + fmt(hi.v, hi.s, 'full') + '.';
    }

    return what + ' ' + T('COM_LATERALLINE_JS_TABLE_VIEW') + '.';
  }

  function drawChart(f) {
    var c = colors();
    var d = f.data;
    var cols = d.columns;
    var rows = d.rows;
    var multi = cols.length > 2;
    var type = f.def.type;
    var wrap = document.createElement('div');
    var host = document.createElement('div');
    var hid = hiddenSet(d);

    wrap.className = 'll-chartwrap';
    host.className = 'll-chart';
    host.setAttribute('role', 'img');
    host.setAttribute('aria-label', chartSummary(f));
    f.body.appendChild(wrap);
    wrap.appendChild(host);

    if (d.meta && d.meta.hiddenGroups) {
      var n = document.createElement('p');

      n.className = 'll-note';
      n.textContent = T('COM_LATERALLINE_JS_HIDDEN_NOTE');
      f.body.appendChild(n);
    }

    var chart = window.echarts.init(host, null, { renderer: 'svg' });
    var gcol = cols[0];
    var cats = rows.map(function (r) { return fmt(r[0], gcol, 'full'); });
    var base = {
      animation: !reduced,
      textStyle: { color: c.ink2, fontFamily: 'inherit' },
      tooltip: { backgroundColor: c.surface, borderColor: c.base, borderWidth: 1, textStyle: { color: c.ink, fontSize: 12 }, confine: true }
    };

    function colorFor(i, name) { return name === 'Other' ? c.other : c.s[i % 8]; }

    if (type === 'pie') {
      var mcol = cols[1];
      var data = rows.map(function (r, i) {
        return { name: cats[i], value: hid[i + ':1'] ? null : r[1], itemStyle: { color: colorFor(i, r[0]), borderColor: c.surface, borderWidth: 2 } };
      }).filter(function (p) { return p.value !== null; });

      base.tooltip.trigger = 'item';
      base.tooltip.formatter = function (p) {
        return '<strong>' + esc(p.name) + '</strong><br>' + esc(mcol.label) + ': ' + esc(fmt(p.value, mcol, 'full')) + ' (' + p.percent.toFixed(1) + '%)';
      };
      base.series = [{
        type: 'pie', data: data, radius: f.def.donut ? ['52%', '78%'] : ['0%', '78%'], center: ['50%', '50%'],
        label: { show: false }, labelLine: { show: false }, emphasis: { scale: false }
      }];
      host.setAttribute('aria-label', f.def.title + '. ' + data.map(function (p) { return p.name + ' ' + fmt(p.value, mcol, 'full'); }).join(', ') + '.');
      chart.setOption(base);
      f.chart = chart;
      legend(wrap, data.map(function (p, i) { return { name: p.name, color: p.itemStyle.color }; }), host, chart);
      return;
    }

    var series = [];
    var stack = type === 'bar' && f.def.stack && multi;

    for (var s = 1; s < cols.length; s++) {
      (function (si) {
        var col = cols[si];
        var vals = rows.map(function (r, ri) { return hid[ri + ':' + si] ? null : r[si]; });
        var color = colorFor(si - 1, col.label);
        var o;

        if (type === 'bar') {
          o = {
            type: 'bar', name: col.label, data: vals, barMaxWidth: 24, stack: stack ? 'all' : undefined,
            itemStyle: { color: color, borderRadius: stack ? 0 : [4, 4, 0, 0], borderColor: c.surface, borderWidth: stack ? 1 : 0 },
            label: {
              show: !multi && rows.length <= 8, position: 'top', color: c.ink, fontSize: 12,
              formatter: function (p) { return fmt(p.value, col, 'compact'); }
            },
            emphasis: { focus: 'none', itemStyle: { opacity: 0.85 } }
          };
        } else {
          var last = vals.length - 1;

          o = {
            type: 'line', name: col.label, data: vals.map(function (v, i) {
              return !multi && i === last && v !== null ? { value: v, label: { show: true, position: 'right', color: c.ink, fontSize: 12, formatter: function (p) { return fmt(p.value, col, 'compact'); } } } : v;
            }),
            symbol: 'circle', symbolSize: function (v, p) { return p.dataIndex === last ? 8 : 0; },
            itemStyle: { color: color, borderColor: c.surface, borderWidth: 2 },
            lineStyle: { color: color, width: 2, cap: 'round', join: 'round' },
            areaStyle: f.def.area || !multi ? { color: color, opacity: 0.1 } : undefined,
            emphasis: { disabled: true }
          };
        }

        series.push(o);
      }(s));
    }

    var mc = cols[1];

    base.grid = { left: 8, right: type === 'line' && !multi ? 56 : 12, top: 20, bottom: 8, containLabel: true };
    base.tooltip.trigger = 'axis';
    base.tooltip.axisPointer = { type: type === 'line' ? 'line' : 'shadow', lineStyle: { color: c.base, width: 1 }, shadowStyle: { color: c.grid, opacity: 0.35 } };
    base.tooltip.formatter = function (ps) {
      var h = '<strong>' + esc(cats[ps[0].dataIndex]) + '</strong>';

      ps.forEach(function (p) {
        var col = cols[p.seriesIndex + 1];
        var txt = hid[p.dataIndex + ':' + (p.seriesIndex + 1)] ? T('COM_LATERALLINE_JS_FEWER') : fmt(p.value, col, 'full');

        h += '<br><span class="ll-dot" style="background:' + p.color + '"></span>' + (multi ? esc(col.label) + ': ' : esc(col.label) + ': ') + esc(txt);
      });

      return h;
    };
    base.xAxis = {
      type: 'category', data: cats, boundaryGap: type === 'bar',
      axisLine: { lineStyle: { color: c.base, width: 1 } }, axisTick: { show: false },
      axisLabel: rows.length <= 12
        ? { color: c.ink2, interval: 0, margin: 10, overflow: 'break', width: Math.max(40, Math.floor(host.clientWidth / rows.length) - 6) }
        : { color: c.ink2, hideOverlap: true, margin: 10 }
    };
    base.yAxis = {
      type: 'value', splitNumber: 4, axisLine: { show: false }, axisTick: { show: false },
      splitLine: { lineStyle: { color: c.grid, width: 1 } },
      axisLabel: { color: c.ink2, formatter: function (v) { return fmt(v, { format: mc.format, decimals: 0 }, Math.abs(v) >= 10000 ? 'compact' : 'full'); } }
    };
    base.series = series;
    chart.setOption(base);
    f.chart = chart;

    if (multi) {
      legend(wrap, cols.slice(1).map(function (col, i) { return { name: col.label, color: colorFor(i, col.label) }; }), host, chart);
    }
  }

  function legend(wrap, items, host, chart) {
    var ul = document.createElement('ul');

    ul.className = 'll-legend';
    items.forEach(function (it) {
      var li = document.createElement('li');

      li.innerHTML = '<span class="ll-dot" style="background:' + it.color + '"></span>' + esc(it.name);
      ul.appendChild(li);
    });
    wrap.appendChild(ul);
    window.requestAnimationFrame(function () { chart.resize(); });
  }

  /* ---------- loading ---------- */

  function redrawAll() {
    Object.keys(fish).forEach(function (id) { if (fish[id].data) { draw(fish[id]); } });
  }

  function applyControlValues(map) {
    if (!ctlEl) { return; }

    Object.keys(map || {}).forEach(function (id) {
      var sel = ctlEl.querySelector('select[data-id="' + id.replace(/["\\]/g, '') + '"]');

      if (!sel || sel.options.length > 1) { return; }

      (map[id].values || []).forEach(function (v) {
        var o = document.createElement('option');
        var val = v !== null && typeof v === 'object' ? v.v : v;

        o.value = val;
        o.textContent = val;
        sel.appendChild(o);
      });

      if (map[id].more) { sel.setAttribute('title', T('COM_LATERALLINE_JS_MORE_VALUES')); }
    });
  }

  function reloadAll() {
    var all = Object.keys(fish).map(function (id) { return fish[id]; });
    var mine = ++seq;

    all.forEach(function (f) {
      f.page = 1;
      f.body.setAttribute('aria-busy', 'true');
      setMsg(f, T('COM_LATERALLINE_JS_LOADING'), false);
    });

    get('').then(function (data) {
      if (mine !== seq) { return; }

      applyControlValues(data.controls);
      all.forEach(function (f) {
        f.body.removeAttribute('aria-busy');
        f.data = (data.fish || {})[f.id] || { error: 1 };
        draw(f);
      });
    }).catch(function () {
      all.forEach(function (f) {
        f.body.removeAttribute('aria-busy');
        f.data = { error: 1 };
        draw(f);
      });
    });
  }

  function reloadOne(f, why, key) {
    var t = ++f.ticket;
    var extra = '&f=' + encodeURIComponent(f.id) + '&page=' + f.page +
      (f.sortBy ? '&sort=' + encodeURIComponent(f.sortBy) + '&dir=' + f.sortDir : '');

    f.body.setAttribute('aria-busy', 'true');

    get(extra).then(function (data) {
      if (t !== f.ticket) { return; }

      f.body.removeAttribute('aria-busy');
      f.data = (data.fish || {})[f.id] || { error: 1 };
      draw(f);

      var m = f.data.meta;

      if (m && m.pages !== undefined) {
        f.page = m.page;
        say(T('COM_LATERALLINE_JS_ROWS_OF', m.matched ? (m.page - 1) * m.pageSize + 1 : 0, Math.min(m.matched, m.page * m.pageSize), m.matched));
      }

      // keep keyboard users where they were
      var again = why === 'sort' && key ? f.body.querySelector('[data-ll-sort="' + key.replace(/["\\]/g, '') + '"]')
        : why === 'prev' ? (f.body.querySelector('[data-ll-prev]:not([disabled])') || f.body.querySelector('[data-ll-next]'))
          : why === 'next' ? (f.body.querySelector('[data-ll-next]:not([disabled])') || f.body.querySelector('[data-ll-prev]')) : null;

      if (again) { again.focus(); }
    }).catch(function () {
      f.body.removeAttribute('aria-busy');
      f.data = { error: 1 };
      draw(f);
    });
  }

  /* ---------- controls ---------- */

  function buildControls() {
    if (!ctlEl) { return; }

    var timer = 0;

    spec.controls.forEach(function (c) {
      var wrap = document.createElement('div');
      var id = 'll-c-' + c.id;

      wrap.className = 'll-ctl';

      if (c.type === 'select') {
        wrap.innerHTML = '<label for="' + esc(id) + '">' + esc(c.label) + '</label><select id="' + esc(id) + '" data-id="' + esc(c.id) + '"><option value="">' + esc(T('COM_LATERALLINE_JS_ALL')) + '</option></select>';
        wrap.querySelector('select').addEventListener('change', function (e) {
          values[c.id] = e.target.value;
          say(T('COM_LATERALLINE_JS_FILTERS_APPLIED'));
          reloadAll();
        });
      } else {
        wrap.innerHTML = '<label for="' + esc(id) + '">' + esc(c.label) + '</label><input type="search" id="' + esc(id) + '" data-id="' + esc(c.id) + '" maxlength="100" autocomplete="off">';
        wrap.querySelector('input').addEventListener('input', function (e) {
          var v = e.target.value.trim();

          window.clearTimeout(timer);
          timer = window.setTimeout(function () {
            if ((values[c.id] || '') !== v) {
              values[c.id] = v;
              say(T('COM_LATERALLINE_JS_FILTERS_APPLIED'));
              reloadAll();
            }
          }, 350);
        });
      }

      ctlEl.appendChild(wrap);
    });

    var clear = document.createElement('button');

    clear.type = 'button';
    clear.className = 'll-btn ll-btn-s';
    clear.textContent = T('COM_LATERALLINE_JS_CLEAR');
    clear.addEventListener('click', function () {
      values = {};
      Array.prototype.forEach.call(ctlEl.querySelectorAll('select,input'), function (e) { e.value = ''; });
      say(T('COM_LATERALLINE_JS_FILTERS_CLEARED'));
      reloadAll();
    });
    ctlEl.appendChild(clear);
    ctlEl.addEventListener('submit', function (e) { e.preventDefault(); });
  }

  /* ---------- theme ---------- */

  var themes = ['auto', 'light', 'dark'];
  var themeName = { auto: 'COM_LATERALLINE_JS_THEME_AUTO', light: 'COM_LATERALLINE_JS_THEME_LIGHT', dark: 'COM_LATERALLINE_JS_THEME_DARK' };

  function setTheme(t, announce) {
    root.setAttribute('data-ll-theme', t);
    themeBtn.textContent = T('COM_LATERALLINE_JS_THEME', T(themeName[t]));
    store(THEME_KEY, t);
    redrawAll();

    if (announce) { say(themeBtn.textContent); }
  }

  themeBtn.addEventListener('click', function () {
    setTheme(themes[(themes.indexOf(root.getAttribute('data-ll-theme')) + 1) % themes.length], true);
  });

  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if (root.getAttribute('data-ll-theme') === 'auto') { redrawAll(); }
    });
  }

  var t0 = store(THEME_KEY);

  themeBtn.textContent = T('COM_LATERALLINE_JS_THEME', T(themeName.auto));

  if (t0 && themes.indexOf(t0) > -1) { setTheme(t0, false); }

  /* ---------- start ---------- */

  grid.forEach(buildShell);
  buildControls();
  reloadAll();

  window.LateralLine = { version: VERSION, fish: fish, reload: reloadAll };
}());
