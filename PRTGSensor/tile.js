/* PRTG Sensor – Instanz-Kachel: Zustand und Bedienung des Sensors, Verlaufsgraphen ausgewählter Kanäle
   (Daten aus PRTG über die Aktion TileHistory) und die Kanäle mit ihrem aktuellen Wert.
   Aufbau nach kachel-design.md: ab „wide“ zwei Spalten (links Zustand und Bedienung, rechts Graphen und Kanäle),
   Zeitraum als Chips. Abweichung: Je Kanal ein eigener Graph, weil die Kanäle verschiedene Einheiten haben. */
(function () {
  'use strict';
  const PT = window.PT;
  if (!PT) return;
  const T = PT.T, esc = PT.esc;
  const RANGE_TEXT = { '2h': '2 hours', '2d': '2 days', '30d': '30 days', '365d': '365 days' };
  // Skala der Graphen (viewBox), die Linie behält ihre Breite (vector-effect)
  const W = 1000, H = 100, PAD = 4;

  // Auswahl je Instanz im Browser merken
  const key = name => 'prtg.' + PT.cfg.instance + '.' + name;
  const load = (name, def) => {
    try {
      const v = localStorage.getItem(key(name));
      return v === null ? def : JSON.parse(v);
    } catch (e) { return def; }
  };
  const save = (name, value) => {
    try { localStorage.setItem(key(name), JSON.stringify(value)); } catch (e) { /* ohne Speicher */ }
  };
  let range = load('range', '2h');
  let picked = load('channels', null); // null = Vorauswahl der Instanz
  const history = {};                  // Zeitraum -> letzte Verlaufsdaten
  let pending = { range: '', at: 0 };

  const chartable = data => (data.channels || []).filter(c => c.chart);
  // Gewählte Kanäle: Auswahl im Browser, sonst die der Instanz (Primärkanal), sonst der erste Kanal mit Zahlenwert
  const selected = data => {
    const list = chartable(data);
    if (picked) return list.filter(c => picked.indexOf(c.id) >= 0);
    const preset = list.filter(c => c.on);
    return preset.length ? preset : list.slice(0, 1);
  };
  const rangeInfo = data => (data.ranges || []).find(r => r.key === range) || { key: range, refresh: 60 };

  const duration = s => {
    s = Math.round(s);
    const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
    // Unter einem Tag wie die Darstellung „Dauer“ der Statusvariable (h:mm:ss)
    if (d > 0) return d + ' d ' + h + ' h';
    return h + ':' + String(m).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  };
  const format = (v, c) => {
    if (v === null || v === undefined) return '';
    if (c.kind === 'Duration') return duration(v);
    const a = Math.abs(v);
    const text = v.toLocaleString(undefined, { maximumFractionDigits: a < 10 ? 2 : a < 100 ? 1 : 0 });
    return c.suffix ? text + ' ' + c.suffix : text;
  };
  const clock = (ts, long) => {
    const d = new Date(ts * 1000);
    if (long) return d.toLocaleDateString(undefined, { day: '2-digit', month: '2-digit', year: '2-digit' });
    const time = d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
    return range === '2h' ? time : d.toLocaleDateString(undefined, { day: '2-digit', month: '2-digit' }) + ' ' + time;
  };
  const longRange = () => range === '30d' || range === '365d';

  // Verlaufsdaten anfordern, wenn die Kachel Graphen zeigt und ihr Stand älter ist als der Zwischenspeicher der Instanz
  function requestHistory() {
    if (PT.size === 'mini' || !selected(PT.data).length) return;
    const now = Date.now() / 1000;
    const have = history[range];
    if (have && (now - have.stamp) < rangeInfo(PT.data).refresh) return;
    if (pending.range === range && (now - pending.at) < 20) return;
    pending = { range: range, at: now };
    PT.act('TileHistory', range);
  }

  function chart(c, h) {
    const head = '<div class="chart" data-ch="' + c.id + '"><div class="clabel"><span class="cname">' + esc(c.name) + '</span>';
    if (!h) return head + '</div><div class="cnote">' + esc(T('Loading')) + '</div></div>';
    const values = (h.values || {})[c.id];
    const numbers = (values || []).filter(v => v !== null);
    if (!numbers.length) return head + '</div><div class="cnote">' + esc(T('No data')) + '</div></div>';
    let min = Math.min.apply(null, numbers), max = Math.max.apply(null, numbers);
    const hi = max, lo = min;
    // Die Skala umfasst mindestens 10 % des größten Betrags, sonst wirkt Messrauschen wie ein starker Ausschlag
    const least = Math.max(Math.abs(min), Math.abs(max)) * 0.1 || 1;
    if ((max - min) < least) {
      const mid = (min + max) / 2;
      min = mid - least / 2;
      max = mid + least / 2;
    }
    const span = Math.max(1, h.stamp - h.from);
    let path = '', open = false;
    values.forEach((v, i) => {
      if (v === null) { open = false; return; }
      const x = Math.max(0, Math.min(W, (h.time[i] - h.from) / span * W));
      const y = H - PAD - (v - min) / (max - min) * (H - 2 * PAD);
      path += (open ? 'L' : 'M') + x.toFixed(1) + ' ' + y.toFixed(1);
      open = true;
    });
    // Wertebereich des Zeitraums, beim Überfahren steht dort der Wert am Fadenkreuz
    const span2 = format(lo, c) === format(hi, c) ? format(hi, c) : format(lo, c).replace(c.suffix ? ' ' + c.suffix : '\u0000', '') + ' – ' + format(hi, c);
    return head + '<span class="cval" data-max="' + esc(span2) + '">' + esc(span2) + '</span></div>' +
      '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" aria-hidden="true"><path class="line" vector-effect="non-scaling-stroke" d="' + path + '"/></svg>' +
      '<i class="cross" hidden></i></div>';
  }

  function charts(data, limit) {
    let list = selected(data);
    if (!list.length) return '<div class="empty">' + esc(T(chartable(data).length ? 'No channel selected' : 'No data')) + '</div>';
    if (limit) list = list.slice(0, limit);
    const h = history[range];
    const axis = h ? '<div class="xaxis"><span>' + esc(clock(h.from, longRange())) + '</span><span class="now"></span><span>' + esc(clock(h.stamp, longRange())) + '</span></div>' : '';
    return '<div class="charts">' + list.map(c => chart(c, h)).join('') + '</div>' + axis;
  }

  const chips = data => '<div class="seg">' + (data.ranges || []).map(r =>
    '<button class="' + (r.key === range ? 'on' : '') + '" data-on="range" data-range="' + esc(r.key) + '">' + esc(T(RANGE_TEXT[r.key] || r.key)) + '</button>').join('') + '</div>';

  const stateBadge = data => PT.badge({ text: data.state.text, color: data.state.color, name: '', icon: '' });

  function kpi(data) {
    const main = (data.channels || []).find(c => c.primary) || selected(data)[0];
    const big = main ? main.text : data.state.text;
    return '<div class="kpi' + (data.state.alarm ? ' alert' : '') + '"><div class="big' + (main ? '' : ' text') + '">' + esc(T(String(big))) + '</div>' +
      '<div class="sub">' + (main ? stateBadge(data) : '') + '</div></div>';
  }

  function controls(data) {
    let html = '<div class="switches">';
    if (data.monitoring) html += PT.toggle(Object.assign({ text: '', color: -1, icon: '' }, data.monitoring), T('Monitoring'));
    html += '</div>';
    if (data.ack && data.ack.action && data.state.alarm) {
      html += '<button class="tool danger" data-act="' + esc(data.ack.ident) + '" data-value="0">' + esc(T('Acknowledge alarm')) + '</button>';
    }
    const time = data.updated ? new Date(data.updated * 1000).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : '–';
    return html + '<button class="tool" data-act="RequestState" data-value="0">↻ ' + esc(T('Updated')) + ' ' + esc(time) + '</button>';
  }

  function channelList(data) {
    const sel = selected(data).map(c => c.id);
    const rows = (data.channels || []).map(c => {
      const inner = '<span class="dot' + (sel.indexOf(c.id) >= 0 ? ' on' : '') + '"></span><span class="main"><span class="l1">' + esc(c.name) + '</span></span>' +
        '<span class="val">' + esc(T(String(c.text))) + '</span>';
      return c.chart
        ? '<li><button class="row" data-on="channel" data-ch="' + c.id + '" title="' + esc(T('Chart')) + '">' + inner + '</button></li>'
        : '<li><div class="row off">' + inner + '</div></li>';
    }).join('');
    return '<div class="group channels"><div class="ghead"><span>' + esc(T('Channels')) + '</span></div><ul class="list">' + rows + '</ul></div>';
  }

  PT.render = (data, size) => {
    if (!data || !data.state) return '<div class="empty">' + esc(T('No data')) + '</div>';
    if (size === 'mini') return kpi(data);
    if (size === 'compact') return kpi(data) + chips(data) + charts(data, 1);
    return '<div class="cols"><div class="col side">' + kpi(data) + controls(data) + '</div>' +
      '<div class="col main"><div class="group grow"><div class="ghead">' + chips(data) + '</div>' + charts(data, 0) + '</div>' +
      channelList(data) + '</div></div>';
  };
  PT.afterRender = () => requestHistory();
  PT.onMessage = msg => {
    if (msg.type !== 'history') return;
    history[msg.range] = msg;
    if (pending.range === msg.range) pending = { range: '', at: 0 };
    PT.draw();
  };
  PT.handlers.range = el => {
    range = el.dataset.range;
    save('range', range);
    PT.draw();
  };
  PT.handlers.channel = el => {
    const id = Number(el.dataset.ch);
    const now = selected(PT.data).map(c => c.id);
    const at = now.indexOf(id);
    if (at >= 0) now.splice(at, 1); else now.push(id);
    picked = now;
    save('channels', picked);
    PT.draw();
  };

  // Fadenkreuz: Beim Überfahren zeigen alle Graphen den Wert zum selben Zeitpunkt, die Achse die Zeit dazu
  const app = document.getElementById('app');
  function hover(e) {
    const box = e.target.closest && e.target.closest('.chart');
    const h = history[range];
    if (!box || !h || !h.time.length) { leave(); return; }
    const rect = box.getBoundingClientRect();
    const t = h.from + Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width)) * (h.stamp - h.from);
    let index = 0;
    h.time.forEach((ts, i) => { if (Math.abs(ts - t) < Math.abs(h.time[index] - t)) index = i; });
    const left = Math.max(0, Math.min(1, (h.time[index] - h.from) / Math.max(1, h.stamp - h.from))) * 100;
    app.querySelectorAll('.chart').forEach(el => {
      const c = (PT.data.channels || []).find(x => x.id === Number(el.dataset.ch));
      const cross = el.querySelector('.cross'), val = el.querySelector('.cval');
      if (!c || !cross || !val) return;
      const v = ((h.values || {})[c.id] || [])[index];
      cross.hidden = false;
      cross.style.left = left + '%';
      val.textContent = (v === null || v === undefined) ? T('No data') : format(v, c);
      val.classList.add('hover');
    });
    const now = app.querySelector('.xaxis .now');
    if (now) now.textContent = clock(h.time[index], longRange());
  }
  function leave() {
    app.querySelectorAll('.chart .cross').forEach(el => { el.hidden = true; });
    app.querySelectorAll('.chart .cval.hover').forEach(el => {
      el.textContent = el.dataset.max;
      el.classList.remove('hover');
    });
    const now = app.querySelector('.xaxis .now');
    if (now) now.textContent = '';
  }
  app.addEventListener('pointermove', hover);
  app.addEventListener('pointerdown', hover);
  app.addEventListener('pointerleave', leave);
})();
