/**
 * Lateral Line: the Aquarium front end (site view).
 * Draws the fish (ECharts as SVG for charts, plain HTML for number tiles and tables).
 * Every number comes from the data task on the server; nothing here reads a data file.
 *
 * @license GNU General Public License version 2 or later
 */
(function () {
  'use strict';

  var VERSION = '0.4.0';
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
      var v = values[id];

      if (Array.isArray(v)) {
        v.forEach(function (x) { q += '&c%5B' + encodeURIComponent(id) + '%5D%5B%5D=' + encodeURIComponent(x); });
      } else if (v !== '' && v !== undefined) {
        q += '&c%5B' + encodeURIComponent(id) + '%5D=' + encodeURIComponent(v);
      }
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

  /* every fish this visitor may read; "layout" says which are on the page */
  var defs = {};
  var order = {};
  var layout = {
    add: ((spec.layout && spec.layout.add) || []).slice(),
    remove: ((spec.layout && spec.layout.remove) || []).slice(),
    pos: (spec.layout && spec.layout.pos && !Array.isArray(spec.layout.pos)) ? JSON.parse(JSON.stringify(spec.layout.pos)) : {}
  };
  var COLS = 12;

  spec.fish.forEach(function (d, i) { defs[d.id] = d; order[d.id] = i; });

  /** Where a fish sits: a position the person chose, else the Aquarium's own; a fish added from the Hatchery with neither is auto-placed. */
  function gridOf(def) {
    return layout.pos[def.id] || (def.hatch ? null : (def.grid || { x: 0, y: 0, w: 4, h: 4 }));
  }

  function applyGrid(el, def) {
    var g = gridOf(def);

    if (!g) {
      var d = def.grid || { w: 4, h: 4 };

      el.classList.add('ll-auto');
      el.style.removeProperty('--ll-x');
      el.style.removeProperty('--ll-y');
      el.style.setProperty('--ll-w', String(d.w));
      el.style.setProperty('--ll-h', String(d.h));

      return;
    }

    el.classList.remove('ll-auto');
    el.style.setProperty('--ll-x', String(g.x + 1));
    el.style.setProperty('--ll-y', String(g.y + 1));
    el.style.setProperty('--ll-w', String(g.w));
    el.style.setProperty('--ll-h', String(g.h));
  }

  function onPage(id) {
    var d = defs[id];

    return !!d && (d.hatch ? layout.add.indexOf(id) > -1 : layout.remove.indexOf(id) === -1);
  }

  /** Keep the page's reading order the same as its look: the Aquarium's own fish first, then added fish in the order added. */
  function rank(id) {
    return defs[id].hatch ? 1000 + layout.add.indexOf(id) : order[id];
  }

  function place(el, def) {
    var mine = rank(def.id);
    var next = null;

    el.setAttribute('data-ll-rank', String(mine));

    Array.prototype.some.call(gridEl.children, function (c) {
      if (+c.getAttribute('data-ll-rank') > mine) { next = c; return true; }

      return false;
    });
    gridEl.insertBefore(el, next);
  }

  function buildShell(def) {
    var el = document.createElement('section');
    var uid = 'll-f' + (++seq);

    el.className = 'll-fish ll-t-' + def.type;
    el.setAttribute('data-ll-id', def.id);
    applyGrid(el, def);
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
    place(el, def);

    if (typeof arranging !== 'undefined' && arranging) { addHandles(f); }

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
    } else if (f.def.type === 'text') {
      drawText(f);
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

  /* ---------- text (Campaign Summary): plain text from a file, never HTML ---------- */

  function drawText(f) {
    var d = f.data;
    var hi = colIndex(d.columns, 'heading', -1);
    var bi = colIndex(d.columns, 'body', d.columns.length > 1 ? 1 : 0);
    var ui = colIndex(d.columns, 'updated', -1);
    var h = '';

    d.rows.forEach(function (r) {
      h += '<article class="ll-note-card">';

      if (hi > -1 && r[hi]) { h += '<h3 class="ll-note-h">' + esc(r[hi]) + '</h3>'; }

      String(r[bi] === null || r[bi] === undefined ? '' : r[bi]).split(/\n{2,}/).forEach(function (p) {
        if (p.trim() !== '') { h += '<p class="ll-note-p">' + esc(p.trim()).replace(/\n/g, '<br>') + '</p>'; }
      });

      if (ui > -1 && r[ui]) { h += '<p class="ll-note-u">' + esc(T('COM_LATERALLINE_JS_TEXT_UPDATED', fmt(r[ui], d.columns[ui], 'full'))) + '</p>'; }

      h += '</article>';
    });
    f.body.classList.add('ll-scroll');
    f.body.setAttribute('role', 'region');
    f.body.setAttribute('tabindex', '0');
    f.body.setAttribute('aria-labelledby', f.titleId);
    f.body.innerHTML = h;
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

  function longestWord(list) {
    var n = 0;

    list.forEach(function (l) { String(l).split(/\s+/).forEach(function (w) { n = Math.max(n, w.length); }); });

    return n;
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
        ? (longestWord(cats) * 7 > Math.floor(host.clientWidth / rows.length) - 6
          // a single word too long for its slot would be cut mid-word: slant the labels instead
          ? { color: c.ink2, interval: 0, margin: 8, rotate: 35 }
          : { color: c.ink2, interval: 0, margin: 10, overflow: 'break', width: Math.max(40, Math.floor(host.clientWidth / rows.length) - 6) })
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
      var box = ctlEl.querySelector('[data-ll-multi="' + id.replace(/["\\]/g, '') + '"]');

      if (!box || box.getAttribute('data-ll-filled')) { return; }

      var list = box.querySelector('.ll-mlist');

      box.setAttribute('data-ll-filled', '1');

      (map[id].values || []).forEach(function (v, i) {
        var val = v !== null && typeof v === 'object' ? v.v : v;
        var li = document.createElement('li');
        var cid = box.getAttribute('data-ll-uid') + '-' + (i + 1);

        li.innerHTML = '<input type="checkbox" id="' + esc(cid) + '" value="' + esc(val) + '"><label for="' + esc(cid) + '">' + esc(val) + '</label>';
        list.appendChild(li);
      });

      if (map[id].more) { box.querySelector('.ll-mbtn').setAttribute('title', T('COM_LATERALLINE_JS_MORE_VALUES')); }

      syncMulti(box, id);
    });
  }

  /** Show-all box ticked when nothing else is; the button says what is chosen. */
  function syncMulti(box, id) {
    var sel = values[id] || [];
    var all = box.querySelector('.ll-mall');

    all.checked = !sel.length;
    Array.prototype.forEach.call(box.querySelectorAll('.ll-mlist input'), function (c) { c.checked = sel.indexOf(c.value) > -1; });
    box.querySelector('.ll-mval').textContent = !sel.length ? T('COM_LATERALLINE_JS_ALL') : sel.length === 1 ? sel[0] : T('COM_LATERALLINE_JS_N_SELECTED', String(sel.length));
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
        var got = (data.fish || {})[f.id];

        f.body.removeAttribute('aria-busy');

        if (!got) {
          // put on the page in this visit and not saved yet: ask for it by name
          reloadOne(f, 'add');
          return;
        }

        f.data = got || { error: 1 };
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

  function closeMulti(box, refocus) {
    var p = box.querySelector('.ll-mpanel');
    var b = box.querySelector('.ll-mbtn');

    if (p.hidden) { return; }

    p.hidden = true;
    b.setAttribute('aria-expanded', 'false');

    if (refocus) { b.focus(); }
  }

  function buildMulti(box, c) {
    var btn = box.querySelector('.ll-mbtn');
    var panel = box.querySelector('.ll-mpanel');
    var timer = 0;

    function apply() {
      window.clearTimeout(timer);
      timer = window.setTimeout(function () {
        say(T('COM_LATERALLINE_JS_FILTERS_APPLIED'));
        reloadAll();
      }, 250);
    }

    btn.addEventListener('click', function () {
      var open = panel.hidden;

      Array.prototype.forEach.call(ctlEl.querySelectorAll('[data-ll-multi]'), function (o) { if (o !== box) { closeMulti(o, false); } });
      panel.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');

      if (open) { (panel.querySelector('input') || btn).focus(); }
    });
    panel.addEventListener('change', function (e) {
      var t = e.target;

      if (t.classList.contains('ll-mall')) {
        values[c.id] = [];
      } else {
        values[c.id] = Array.prototype.map.call(panel.querySelectorAll('.ll-mlist input:checked'), function (x) { return x.value; });
      }

      if (!values[c.id].length) { delete values[c.id]; }

      syncMulti(box, c.id);
      apply();
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !panel.hidden) { e.stopPropagation(); closeMulti(box, true); }
    });
    box.addEventListener('focusout', function (e) {
      if (!panel.hidden && e.relatedTarget && !box.contains(e.relatedTarget)) { closeMulti(box, false); }
    });
    document.addEventListener('pointerdown', function (e) {
      if (!box.contains(e.target)) { closeMulti(box, false); }
    });
  }

  function buildControls() {
    if (!ctlEl) { return; }

    var timer = 0;

    spec.controls.forEach(function (c) {
      var wrap = document.createElement('div');
      var id = 'll-c-' + c.id;

      wrap.className = 'll-ctl';

      if (c.type === 'select') {
        var uid = id + '-m';

        wrap.setAttribute('data-ll-multi', c.id);
        wrap.setAttribute('data-ll-uid', uid);
        wrap.className = 'll-ctl ll-multi';
        wrap.innerHTML = '<span class="ll-ctl-l" id="' + esc(uid) + '-l">' + esc(c.label) + '</span>' +
          '<button type="button" class="ll-mbtn" id="' + esc(id) + '" aria-expanded="false" aria-controls="' + esc(uid) + '-p" aria-labelledby="' + esc(uid) + '-l ' + esc(id) + '"><span class="ll-mval"></span><span class="ll-mcaret" aria-hidden="true"></span></button>' +
          '<div class="ll-mpanel" id="' + esc(uid) + '-p" role="group" aria-label="' + esc(T('COM_LATERALLINE_JS_PICK_FROM', c.label)) + '" hidden>' +
          '<div class="ll-mall-row"><input type="checkbox" class="ll-mall" id="' + esc(uid) + '-0" checked><label for="' + esc(uid) + '-0">' + esc(T('COM_LATERALLINE_JS_SHOW_ALL')) + '</label></div>' +
          '<ul class="ll-mlist"></ul></div>';
        wrap.querySelector('.ll-mval').textContent = T('COM_LATERALLINE_JS_ALL');
        buildMulti(wrap, c);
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
      Array.prototype.forEach.call(ctlEl.querySelectorAll('input[type=search]'), function (e) { e.value = ''; });
      Array.prototype.forEach.call(ctlEl.querySelectorAll('[data-ll-multi]'), function (b) { syncMulti(b, b.getAttribute('data-ll-multi')); });
      say(T('COM_LATERALLINE_JS_FILTERS_CLEARED'));
      reloadAll();
    });
    ctlEl.appendChild(clear);
    ctlEl.addEventListener('submit', function (e) { e.preventDefault(); });
  }

  /* ---------- Arrange: move and resize, snapped to the 12-column grid ---------- */

  var arrBtn = root.querySelector('[data-ll-arrange-btn]');
  var arrBar = root.querySelector('[data-ll-arrangebar]');
  var arrStatus = root.querySelector('[data-ll-arrange-status]');
  var arranging = false;
  var saveTimer = 0;

  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

  function metrics() {
    var r = gridEl.getBoundingClientRect();
    var cs = window.getComputedStyle(gridEl);
    var gap = parseFloat(cs.columnGap) || 8;

    return { gap: gap, row: parseFloat(cs.gridAutoRows) || 64, col: (r.width - gap * (COLS - 1)) / COLS, left: r.left, top: r.top };
  }

  /** A fish's rectangle in grid cells: its saved one, or (for an auto-placed fish) measured from the page. */
  function rectOf(f) {
    var g = gridOf(f.def);

    if (g) { return { x: g.x, y: g.y, w: g.w, h: g.h }; }

    var m = metrics();
    var b = f.el.getBoundingClientRect();

    return {
      x: clamp(Math.round((b.left - m.left) / (m.col + m.gap)), 0, COLS - 1),
      y: Math.max(0, Math.round((b.top - m.top) / (m.row + m.gap))),
      w: Math.max(1, Math.round((b.width + m.gap) / (m.col + m.gap))),
      h: Math.max(1, Math.round((b.height + m.gap) / (m.row + m.gap)))
    };
  }

  function hits(a, b) { return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h; }

  /**
   * Make room for the fish that was just moved or resized. It stays where it was put; any fish it overlaps is pushed
   * down, then every fish slides up into free space, so the page has no overlaps and no gaps above a fish.
   */
  function resolve(rects, movedId) {
    var out = {};
    var placed = [rects[movedId]];

    out[movedId] = rects[movedId];

    Object.keys(rects).filter(function (id) { return id !== movedId; })
      .sort(function (a, b) { return rects[a].y - rects[b].y || rects[a].x - rects[b].x; })
      .forEach(function (id) {
        var r = { x: rects[id].x, y: rects[id].y, w: rects[id].w, h: rects[id].h };
        var again = true;

        while (again) {
          again = placed.some(function (p) {
            if (hits(r, p)) { r.y = p.y + p.h; return true; }

            return false;
          });
        }

        while (r.y > 0 && !placed.some(function (p) { return hits({ x: r.x, y: r.y - 1, w: r.w, h: r.h }, p); })) { r.y -= 1; }

        out[id] = r;
        placed.push(r);
      });

    return out;
  }

  function commit(id, rect) {
    var all = {};

    if (arrStatus) { arrStatus.removeAttribute('data-sticky'); }

    Object.keys(fish).forEach(function (fid) { all[fid] = fid === id ? rect : rectOf(fish[fid]); });
    layout.pos = resolve(all, id);
    Object.keys(layout.pos).forEach(function (fid) { applyGrid(fish[fid].el, fish[fid].def); });
    window.requestAnimationFrame(snapGrid);
    window.clearTimeout(saveTimer);
    saveTimer = window.setTimeout(function () {
      persist(false).then(function () {
        if (arrStatus && !arrStatus.hasAttribute('data-sticky')) { arrStatus.textContent = saveStatus === 'failed' ? T('COM_LATERALLINE_JS_HATCHERY_NOT_SAVED') : saveStatus === 'saved' ? T('COM_LATERALLINE_JS_HATCHERY_SAVED') : ''; }
      });
    }, 500);
  }

  function addHandles(f) {
    if (f.el.querySelector('.ll-handle')) { return; }

    var mv = document.createElement('button');
    var rs = document.createElement('button');

    mv.type = rs.type = 'button';
    mv.className = 'll-handle ll-move';
    rs.className = 'll-handle ll-size';
    mv.setAttribute('aria-label', T('COM_LATERALLINE_JS_MOVE', f.def.title));
    rs.setAttribute('aria-label', T('COM_LATERALLINE_JS_RESIZE', f.def.title));
    mv.setAttribute('aria-describedby', 'll-arrange-help');
    rs.setAttribute('aria-describedby', 'll-arrange-help');
    mv.innerHTML = '<span aria-hidden="true">⠿</span> ' + esc(T('COM_LATERALLINE_JS_MOVE', '').trim());
    rs.innerHTML = '<span aria-hidden="true">◢</span>';
    f.el.appendChild(mv);
    f.el.appendChild(rs);

    [[mv, 'move'], [rs, 'size']].forEach(function (pair) {
      pair[0].addEventListener('pointerdown', function (e) { drag(f, pair[1], e); });
      pair[0].addEventListener('keydown', function (e) { nudge(f, pair[1], e); });
    });
  }

  function nudge(f, mode, e) {
    var d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];

    if (!d) { return; }

    e.preventDefault();

    var r = rectOf(f);
    var min = f.def.min || [1, 1];

    if (mode === 'move') {
      r.x = clamp(r.x + d[0], 0, COLS - r.w);
      r.y = Math.max(0, r.y + d[1]);
    } else {
      r.w = clamp(r.w + d[0], min[0], COLS - r.x);
      r.h = Math.max(min[1], r.h + d[1]);
    }

    commit(f.id, r);

    var now = layout.pos[f.id];

    say(mode === 'move' ? T('COM_LATERALLINE_JS_MOVED', now.x + 1, now.y + 1) : T('COM_LATERALLINE_JS_RESIZED', now.w, now.h));
  }

  function drag(f, mode, ev) {
    if (ev.button !== undefined && ev.button !== 0) { return; }

    ev.preventDefault();

    var handle = ev.currentTarget;
    var m = metrics();
    var base = rectOf(f);
    var min = f.def.min || [1, 1];
    var ghost = document.createElement('div');
    var target = base;
    var sx = ev.clientX;
    var sy = ev.clientY;

    ghost.className = 'll-ghost';
    ghost.setAttribute('aria-hidden', 'true');
    gridEl.appendChild(ghost);
    f.el.classList.add('ll-dragging');

    try { handle.setPointerCapture(ev.pointerId); } catch (x) { /* older browsers: the move events still reach the page */ }

    function show(r) {
      ghost.style.gridColumn = (r.x + 1) + ' / span ' + r.w;
      ghost.style.gridRow = (r.y + 1) + ' / span ' + r.h;
    }

    function onMove(e) {
      var dx = e.clientX - sx;
      var dy = e.clientY - sy;
      var dc = Math.round(dx / (m.col + m.gap));
      var dr = Math.round(dy / (m.row + m.gap));

      if (mode === 'move') {
        target = { x: clamp(base.x + dc, 0, COLS - base.w), y: Math.max(0, base.y + dr), w: base.w, h: base.h };
        f.el.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
      } else {
        target = { x: base.x, y: base.y, w: clamp(base.w + dc, min[0], COLS - base.x), h: Math.max(min[1], base.h + dr) };
      }

      show(target);
    }

    function finish(cancel) {
      handle.removeEventListener('pointermove', onMove);
      handle.removeEventListener('pointerup', onUp);
      handle.removeEventListener('pointercancel', onCancel);
      document.removeEventListener('keydown', onKey, true);
      ghost.parentNode.removeChild(ghost);
      f.el.style.transform = '';
      f.el.classList.remove('ll-dragging');

      if (!cancel && (target.x !== base.x || target.y !== base.y || target.w !== base.w || target.h !== base.h)) {
        commit(f.id, target);

        var now = layout.pos[f.id];

        say(mode === 'move' ? T('COM_LATERALLINE_JS_MOVED', now.x + 1, now.y + 1) : T('COM_LATERALLINE_JS_RESIZED', now.w, now.h));
      }
    }

    function onUp() { finish(false); }
    function onCancel() { finish(true); }
    function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); finish(true); } }

    handle.addEventListener('pointermove', onMove);
    handle.addEventListener('pointerup', onUp);
    handle.addEventListener('pointercancel', onCancel);
    document.addEventListener('keydown', onKey, true);
    show(base);
  }

  /** Faint 12-column guide over the page while arranging, so people see where things snap. */
  var snapEl = null;

  function snapGrid() {
    if (!arranging) {
      if (snapEl && snapEl.parentNode) { snapEl.parentNode.removeChild(snapEl); }

      snapEl = null;

      return;
    }

    if (!snapEl) {
      snapEl = document.createElement('div');
      snapEl.className = 'll-snap';
      snapEl.setAttribute('aria-hidden', 'true');
      gridEl.insertBefore(snapEl, gridEl.firstChild);
    }

    var m = metrics();
    var low = 0;

    Object.keys(fish).forEach(function (id) { var r = rectOf(fish[id]); low = Math.max(low, r.y + r.h); });

    var rows = Math.max(6, low + 3);

    if (snapEl.getAttribute('data-rows') === String(rows)) { return; }

    snapEl.setAttribute('data-rows', String(rows));
    snapEl.style.gridTemplateRows = 'repeat(' + rows + ', ' + m.row + 'px)';

    var h = '';

    for (var i = 0; i < rows * COLS; i++) { h += '<i></i>'; }

    snapEl.innerHTML = h;
  }

  function arrangeRefresh() {
    snapGrid();
    if (arranging) { Object.keys(fish).forEach(function (id) { addHandles(fish[id]); }); }
  }

  /** Reading order follows the picture once arranging is over. */
  function reorderDom() {
    Object.keys(fish).map(function (id) { return fish[id]; }).sort(function (a, b) {
      var ra = rectOf(a);
      var rb = rectOf(b);

      return ra.y - rb.y || ra.x - rb.x;
    }).forEach(function (f, i) {
      f.el.setAttribute('data-ll-rank', String(i));
      gridEl.appendChild(f.el);
    });
  }

  function setArranging(on) {
    if (on === arranging) { return; }

    if (on && window.matchMedia && window.matchMedia('(max-width: 700px)').matches) { return; }

    arranging = on;
    root.classList.toggle('ll-arranging', on);
    arrBar.hidden = !on;
    arrBtn.setAttribute('aria-pressed', on ? 'true' : 'false');

    if (on) {
      Object.keys(fish).forEach(function (id) { addHandles(fish[id]); });
      snapGrid();
      say(T('COM_LATERALLINE_JS_ARRANGE_ON'));

      var first = gridEl.querySelector('.ll-move');

      if (first) { first.focus(); }
    } else {
      Array.prototype.forEach.call(gridEl.querySelectorAll('.ll-handle'), function (h) { h.parentNode.removeChild(h); });
      snapGrid();
      reorderDom();
      say(T('COM_LATERALLINE_JS_ARRANGE_OFF'));
      arrBtn.focus();
    }
  }

  function buildArrange() {
    if (!arrBtn || !arrBar) { return; }

    arrBtn.addEventListener('click', function () { setArranging(!arranging); });
    arrBar.querySelector('[data-ll-arrange-done]').addEventListener('click', function () { setArranging(false); });

    var def = arrBar.querySelector('[data-ll-arrange-default]');

    if (def) {
      def.addEventListener('click', function () {
        var all = {};
        var body = new URLSearchParams();

        Object.keys(fish).forEach(function (id) { if (!fish[id].def.hatch) { all[id] = rectOf(fish[id]); } });
        body.append(root.getAttribute('data-ll-token'), '1');
        body.append('pos', JSON.stringify(all));

        fetch(root.getAttribute('data-ll-save').replace('aquarium.layout', 'aquarium.defaultlayout'), {
          method: 'POST', credentials: 'same-origin', body: body, headers: { Accept: 'application/json' }
        }).then(function (r) {
          if (!r.ok) { throw new Error('http ' + r.status); }

          arrStatus.textContent = T('COM_LATERALLINE_JS_ARRANGE_DEFAULT_SAVED');
          arrStatus.setAttribute('data-sticky', '1');
          say(arrStatus.textContent);
        }).catch(function () {
          arrStatus.textContent = T('COM_LATERALLINE_JS_ARRANGE_NOT_SAVED');
          say(arrStatus.textContent);
        });
      });
    }

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && arranging && !e.defaultPrevented && (!panel || panel.hidden)) { setArranging(false); }
    });
  }

  /* ---------- Hatchery: add and remove fish (a right-side panel) ---------- */

  var panel = root.querySelector('[data-ll-hatchery]');
  var hBtn = root.querySelector('[data-ll-hatchery-btn]');
  var member = root.getAttribute('data-ll-member') === '1';
  var saveStatus = '';

  function putOnPage(id) {
    var d = defs[id];

    if (!d || onPage(id)) { return; }

    if (d.hatch) { layout.add.push(id); } else { layout.remove.splice(layout.remove.indexOf(id), 1); }

    var f = buildShell(d);

    setMsg(f, T('COM_LATERALLINE_JS_LOADING'), false);
    reloadOne(f, 'add');
    f.el.scrollIntoView({ block: 'nearest', behavior: reduced ? 'auto' : 'smooth' });
  }

  function takeOff(id) {
    var f = fish[id];

    if (!f || !onPage(id)) { return; }

    disposeChart(f);
    f.ticket += 1;
    f.el.parentNode.removeChild(f.el);
    delete fish[id];

    delete layout.pos[id];

    if (defs[id].hatch) { layout.add.splice(layout.add.indexOf(id), 1); } else { layout.remove.push(id); }
  }

  function persist(reset) {
    if (!member) { saveStatus = 'guest'; return Promise.resolve(); }

    var body = new URLSearchParams();

    body.append(root.getAttribute('data-ll-token'), '1');

    if (reset) {
      body.append('reset', '1');
    } else {
      layout.add.forEach(function (i) { body.append('add[]', i); });
      layout.remove.forEach(function (i) { body.append('remove[]', i); });

      if (Object.keys(layout.pos).length) { body.append('pos', JSON.stringify(layout.pos)); }
    }

    return fetch(root.getAttribute('data-ll-save'), {
      method: 'POST', credentials: 'same-origin', body: body, headers: { Accept: 'application/json' }
    }).then(function (r) {
      if (!r.ok) { throw new Error('http ' + r.status); }

      saveStatus = 'saved';
    }).catch(function () {
      saveStatus = 'failed';
    });
  }

  function reportSave() {
    var el = panel.querySelector('[data-ll-h-status]');
    var msg = saveStatus === 'failed' ? T('COM_LATERALLINE_JS_HATCHERY_NOT_SAVED') : saveStatus === 'saved' ? T('COM_LATERALLINE_JS_HATCHERY_SAVED') : '';

    if (el) { el.textContent = msg; }

    if (saveStatus === 'failed') { say(msg); }
  }

  function changed() {
    return layout.add.length > 0 || layout.remove.length > 0 || Object.keys(layout.pos).length > 0;
  }

  function renderHatchery(focusSel) {
    var on = [];
    var avail = [];
    var groups = [];
    var byGroup = {};

    spec.fish.forEach(function (d) { (onPage(d.id) ? on : avail).push(d); });
    on.sort(function (a, b) { return rank(a.id) - rank(b.id); });

    avail.forEach(function (d) {
      var g = d.hatch ? (d.group || T('COM_LATERALLINE_JS_HATCHERY_GROUP_OTHER')) : T('COM_LATERALLINE_JS_HATCHERY_RESTORE');

      if (!byGroup[g]) { byGroup[g] = []; groups.push(g); }

      byGroup[g].push(d);
    });

    var h = '<div class="ll-h-head"><h2 class="ll-h-title" id="ll-hatchery-t" tabindex="-1">' + esc(T('COM_LATERALLINE_JS_HATCHERY')) + '</h2>' +
      '<button type="button" class="ll-btn ll-btn-s" data-ll-h-close>' + esc(T('COM_LATERALLINE_JS_HATCHERY_CLOSE')) + '</button></div>' +
      '<p class="ll-note">' + esc(T(member ? 'COM_LATERALLINE_JS_HATCHERY_MEMBER' : 'COM_LATERALLINE_JS_HATCHERY_GUEST')) + '</p>' +
      '<h3 class="ll-h-sub">' + esc(T('COM_LATERALLINE_JS_HATCHERY_ON')) + '</h3><ul class="ll-h-list">';

    on.forEach(function (d) {
      h += '<li><span class="ll-h-name">' + esc(d.label || d.title) + '</span><button type="button" class="ll-btn ll-btn-s" data-ll-remove="' + esc(d.id) +
        '" aria-label="' + esc(T('COM_LATERALLINE_JS_HATCHERY_REMOVE_ONE', d.label || d.title)) + '">' + esc(T('COM_LATERALLINE_JS_HATCHERY_REMOVE_ONE', '')).trim() + '</button></li>';
    });
    h += '</ul><h3 class="ll-h-sub">' + esc(T('COM_LATERALLINE_JS_HATCHERY_ADD')) + '</h3>';

    if (!avail.length) { h += '<p class="ll-note">' + esc(T('COM_LATERALLINE_JS_HATCHERY_NONE')) + '</p>'; }

    groups.forEach(function (g) {
      h += '<h4 class="ll-h-group">' + esc(g) + '</h4><ul class="ll-h-list">';
      byGroup[g].forEach(function (d) {
        h += '<li><span class="ll-h-name">' + esc(d.label || d.title) + (d.about ? '<small>' + esc(d.about) + '</small>' : '') + '</span>' +
          '<button type="button" class="ll-btn ll-btn-s" data-ll-add="' + esc(d.id) + '" aria-label="' + esc(T('COM_LATERALLINE_JS_HATCHERY_ADD_ONE', d.label || d.title)) + '">' +
          esc(d.hatch ? T('COM_LATERALLINE_JS_HATCHERY_ADD_ONE', '').trim() : T('COM_LATERALLINE_JS_HATCHERY_RESTORE')) + '</button></li>';
      });
      h += '</ul>';
    });

    h += '<p class="ll-h-foot"><button type="button" class="ll-btn ll-btn-s" data-ll-reset' + (changed() ? '' : ' disabled') + '>' +
      esc(T('COM_LATERALLINE_JS_HATCHERY_RESET')) + '</button></p>';

    h += '<p class="ll-note" data-ll-h-status></p>';

    panel.innerHTML = h;

    Array.prototype.forEach.call(panel.querySelectorAll('[data-ll-add]'), function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-ll-add');
        var d = defs[id];

        putOnPage(id);
        say(T('COM_LATERALLINE_JS_HATCHERY_ADDED', d.label || d.title));
        persist(false).then(reportSave);
        renderHatchery('[data-ll-remove="' + id + '"]');
      });
    });
    Array.prototype.forEach.call(panel.querySelectorAll('[data-ll-remove]'), function (b) {
      b.addEventListener('click', function () {
        var id = b.getAttribute('data-ll-remove');
        var d = defs[id];

        takeOff(id);
        say(T('COM_LATERALLINE_JS_HATCHERY_REMOVED', d.label || d.title));
        persist(false).then(reportSave);
        renderHatchery('[data-ll-add="' + id + '"]');
      });
    });
    panel.querySelector('[data-ll-reset]').addEventListener('click', function () {
      layout.add.slice().forEach(takeOff);
      layout.remove.slice().forEach(putOnPage);
      layout = { add: [], remove: [], pos: {} };
      Object.keys(fish).forEach(function (id) { applyGrid(fish[id].el, fish[id].def); });
      arrangeRefresh();
      say(T('COM_LATERALLINE_JS_HATCHERY_RESET_DONE'));
      persist(true).then(reportSave);
      renderHatchery('#ll-hatchery-t');
    });
    panel.querySelector('[data-ll-h-close]').addEventListener('click', function () { closeHatchery(true); });

    var target = focusSel ? panel.querySelector(focusSel) : null;

    if (target) { target.focus(); }
  }

  function openHatchery() {
    panel.hidden = false;

    // top layer: above every template layer, and the page behind stays usable
    try { if (panel.showPopover && !panel.matches(':popover-open')) { panel.showPopover(); } } catch (e) { /* the fixed-position style still works */ }

    hBtn.setAttribute('aria-expanded', 'true');
    renderHatchery('#ll-hatchery-t');
  }

  function closeHatchery(refocus) {
    try { if (panel.hidePopover && panel.matches(':popover-open')) { panel.hidePopover(); } } catch (e) { /* fine */ }

    panel.hidden = true;
    hBtn.setAttribute('aria-expanded', 'false');

    if (refocus) { hBtn.focus(); }
  }

  function buildHatchery() {
    if (!panel || !hBtn) { return; }

    hBtn.addEventListener('click', function () {
      if (panel.hidden) { openHatchery(); } else { closeHatchery(true); }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !panel.hidden) { closeHatchery(true); }
    });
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

  /* ---------- look ---------- */

  var LOOK_KEY = 'lateralline:look';
  var LOOKS = ['standard', 'cleanchaos', 'appropriatechaos'];
  var LOOK_ALIAS = { chaos: 'cleanchaos', chaotic: 'cleanchaos' };
  var lookName = { standard: 'COM_LATERALLINE_LOOK_STANDARD', cleanchaos: 'COM_LATERALLINE_LOOK_CLEAN', appropriatechaos: 'COM_LATERALLINE_LOOK_APPROPRIATE' };
  var lookSel = root.querySelector('[data-ll-look-select]');

  function cleanLook(v) { v = String(v || '').toLowerCase(); v = LOOK_ALIAS[v] || v; return LOOKS.indexOf(v) > -1 ? v : ''; }

  function setLook(l, announce) {
    root.setAttribute('data-ll-look', l);

    if (lookSel) { lookSel.value = l; }

    // Appropriate Chaos is always cream paper, so the light/dark button has nothing to do there
    themeBtn.hidden = l === 'appropriatechaos';
    window.requestAnimationFrame(redrawAll);

    if (announce) { say(T('COM_LATERALLINE_JS_LOOK_SET', T(lookName[l]))); }
  }

  if (lookSel) {
    lookSel.addEventListener('change', function () {
      var l = cleanLook(lookSel.value) || 'standard';

      store(LOOK_KEY, l);
      setLook(l, true);
    });
  }

  var l0 = lookSel ? cleanLook(store(LOOK_KEY)) : '';

  setLook(l0 || cleanLook(root.getAttribute('data-ll-look')) || 'standard', false);

  var t0 = store(THEME_KEY);

  themeBtn.textContent = T('COM_LATERALLINE_JS_THEME', T(themeName.auto));

  if (t0 && themes.indexOf(t0) > -1) { setTheme(t0, false); }

  /* ---------- start ---------- */

  spec.fish.filter(function (d) { return onPage(d.id) && !d.hatch; }).forEach(buildShell);
  layout.add.forEach(function (id) { if (onPage(id)) { buildShell(defs[id]); } });
  buildControls();
  reloadAll();
  buildHatchery();
  buildArrange();

  window.LateralLine = { version: VERSION, fish: fish, reload: reloadAll };
}());
