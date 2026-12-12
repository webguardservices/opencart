// Products Studio: the sheet. Copyright (C) 2026 WebGuard Services.
window.WebGuardSheet = function (K, box, S, on) {
  'use strict';
  var el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word;
  var lists = {},
    columns = [],
    lines = [],
    rows = [],
    draft = {},
    steps = [],
    chosen = new Set(),
    sort = 'name',
    down = false,
    loading = false;
  var at = { r: 0, c: 0 },
    from = { r: 0, c: 0 },
    cells = [],
    editing = null,
    dragging = null;
  var uid = 'wgps-c';

  var grid = el('div', undefined, 'ps-grid'),
    table = el('table'),
    head = el('thead'),
    body = el('tbody'),
    group = el('colgroup'),
    handle = el('i', undefined, 'ps-handle'),
    live = el('div', undefined, 'sr-only');
  grid.tabIndex = 0;
  grid.setAttribute('role', 'grid');
  grid.setAttribute('aria-label', word('tab_edit'));
  grid.setAttribute('aria-multiselectable', 'true');
  table.setAttribute('role', 'presentation');
  head.setAttribute('role', 'rowgroup');
  body.setAttribute('role', 'rowgroup');
  live.setAttribute('aria-live', 'polite');
  handle.hidden = true;
  handle.title = word('js_fill');
  var phone = window.matchMedia('(max-width:640px)'),
    bar = el('div', undefined, 'ps-phone');
  add(table, group, head, body);
  add(grid, table, handle);
  fill(box, [bar, grid, live]);

  // ---- dates as the store writes them ----
  var MONTH = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
  ];
  function day(iso) {
    var p = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
    if (!p) return iso || '';
    return String(S.date || 'Y-m-d').replace(/[djmnYyMF]/g, function (c) {
      return {
        d: p[3],
        j: +p[3],
        m: p[2],
        n: +p[2],
        Y: p[1],
        y: p[1].slice(2),
        M: MONTH[p[2] - 1].slice(0, 3),
        F: MONTH[p[2] - 1],
      }[c];
    });
  }
  // A date in the store's own way of writing, as 2026-11-29. Empty when it is not one.
  function undate(text) {
    var order = [],
      f = String(S.date || ''),
      m;
    if (!/^[djmnYy .\/-]+$/.test(f)) return '';
    m = new RegExp(
      '^' +
        f.replace(/[./-]/g, '\\$&').replace(/[djmnYy]/g, function (c) {
          order.push(c.toLowerCase().replace('j', 'd').replace('n', 'm'));
          return c === 'Y' ? '(\\d{4})' : c === 'y' ? '(\\d{2})' : '(\\d{1,2})';
        }) +
        '$'
    ).exec(text);
    if (!m) return '';
    var o = {};
    order.forEach(function (c, n) {
      o[c] = m[n + 1];
    });
    if (!o.d || !o.m || !o.y) return '';
    return (o.y.length === 2 ? '20' + o.y : o.y) + '-' + ('0' + o.m).slice(-2) + '-' + ('0' + o.d).slice(-2);
  }

  // ---- numbers, read the same way as on the server ----
  function number(text, places, digits) {
    text = String(text).replace(/^[\s  \p{Sc}]+|[\s  \p{Sc}]+$/gu, '');
    var m = /^([+-]?)\s*([0-9][0-9.,'   ’]*|[.,][0-9]+)$/.exec(text),
      n,
      mark,
      other;
    if (!m) return null;
    n = m[2].replace(/[  ]/g, ' ').replace(/’/g, "'");
    if (/[ ']/.test(n)) {
      if (!/^[0-9]{1,3}([ '])[0-9]{3}(\1[0-9]{3})*([.,][0-9]*)?$/.test(n)) return null;
      n = n.replace(/[ ']/g, '').replace(',', '.');
    } else if (n.indexOf(',') >= 0 && n.indexOf('.') >= 0) {
      mark = n.lastIndexOf(',') > n.lastIndexOf('.') ? ',' : '.';
      other = mark === ',' ? '.' : ',';
      if (!new RegExp('^[0-9]{1,3}(\\' + other + '[0-9]{3})+\\' + mark + '[0-9]*$').test(n)) return null;
      n = n.split(other).join('').replace(mark, '.');
    } else if (n.split(',').length > 2 || n.split('.').length > 2) {
      mark = n.indexOf(',') >= 0 ? ',' : '.';
      if (!new RegExp('^[0-9]{1,3}(\\' + mark + '[0-9]{3})+$').test(n)) return null;
      n = n.split(mark).join('');
    } else if (n.indexOf(',') >= 0) {
      if (/^[1-9][0-9]{0,2},[0-9]{3}$/.test(n)) return false;
      n = n.replace(',', '.');
    }
    var p = n.split('.'),
      whole = p[0].replace(/^0+/, ''),
      rest = (p[1] || '').replace(/0+$/, '');
    if (whole.length > digits || rest.length > places) return null;
    return (/[1-9]/.test(whole + rest) && m[1] === '-' ? '-' : '') + (whole || '0') + (rest ? '.' + rest : '');
  }
  function pad(n, least) {
    var p = n.split('.'),
      r = p[1] || '';
    while (r.length < least) r += '0';
    return p[0] + (r ? '.' + r : '');
  }

  // ---- what a cell is ----
  function info(line, col) {
    if (!line || !col) return null;
    var field = col.field,
      id = line.row.id;
    if (line.opt) {
      if ((field === 'price' && line.opt.price !== null) || field === 'quantity')
        return {
          id: id,
          field: 'option_' + field,
          lang: line.opt.o,
          key: 'option_' + field + '@' + line.opt.o,
          kind: field === 'price' ? 'signed' : 'int',
          base: line.opt[field],
        };
      return null;
    }
    if (field === 'lowest' || field === 'id') return null;
    var key = col.key,
      base = line.row.v[key];
    if (base === undefined) return null;
    return {
      id: id,
      field: field,
      lang: col.lang,
      key: key,
      part: col.part,
      kind: col.part ? 'date' : field === 'special' ? 'money' : S.fields[field].k,
      base: base,
    };
  }
  function dkey(i) {
    return i.id + '|' + i.key;
  }
  function whole(i) {
    var d = draft[dkey(i)];
    return d ? d.value : i.base;
  }
  function value(i) {
    var v = whole(i);
    return i.part === undefined ? v : v.split('|')[i.part] || '';
  }
  function named(field, id) {
    var l = lists[field] || [],
      k;
    for (k = 0; k < l.length; k++) if (l[k][0] === String(id)) return l[k][1];
    return '';
  }
  function shown(i, v) {
    if (i.kind === 'bool')
      return i.field === 'status' ? word(v === '1' ? 'js_on' : 'js_off') : word(v === '1' ? 'js_yes' : 'js_no');
    if (i.kind === 'ref') return v === '0' || v === '' ? '' : named(i.field, v) || '#' + v;
    if (i.kind === 'date') return day(v);
    if (i.kind === 'categories')
      return v === ''
        ? ''
        : v
            .split(',')
            .map(function (id) {
              return named('categories', id) || '#' + id;
            })
            .join(', ');
    return v;
  }
  // What was typed or pasted, as the sheet keeps it: {value} or {bad}.
  function understand(i, text) {
    var n,
      hit,
      low = String(text).trim().toLowerCase(),
      l;
    text = String(text);
    switch (i.kind) {
      case 'money':
      case 'weight':
      case 'signed':
        if (i.part === 0 && text.trim() === '') return { value: '' };
        n = number(
          i.kind === 'signed' ? text.trim().replace(/^[+-]/, '') : text,
          i.kind === 'weight' ? 8 : 4,
          i.kind === 'weight' ? 7 : 11
        );
        if (n === false) return { bad: 'e_unclear' };
        if (n === null) return { bad: 'e_number' };
        if (n[0] === '-') return { bad: 'e_negative' };
        return { value: (i.kind === 'signed' ? (text.trim()[0] === '-' ? '-' : '+') : '') + pad(n, 2) };
      case 'int':
        n = number(text.trim().replace(/^=/, ''), 0, 10);
        if (n === false || n === null) return { bad: n === null ? 'e_number' : 'e_unclear' };
        if (Math.abs(+n) > 2147483647) return { bad: 'e_range' };
        if (i.field === 'minimum' && +n < 1) return { bad: 'e_minimum' };
        return { value: n };
      case 'bool':
        if (
          ['1', 'yes', 'on', 'true', 'enabled', word('js_on').toLowerCase(), word('js_yes').toLowerCase()].indexOf(
            low
          ) >= 0
        )
          return { value: '1' };
        if (
          ['0', 'no', 'off', 'false', 'disabled', word('js_off').toLowerCase(), word('js_no').toLowerCase()].indexOf(
            low
          ) >= 0
        )
          return { value: '0' };
        return { bad: 'e_yesno' };
      case 'date':
        if (low === '') return { value: '' };
        hit = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(undate(low) || low);
        if (!hit) return { bad: 'e_date' };
        n = hit[1] + '-' + ('0' + hit[2]).slice(-2) + '-' + ('0' + hit[3]).slice(-2);
        l = new Date(n + 'T00:00:00Z');
        return isNaN(l) || l.toISOString().slice(0, 10) !== n ? { bad: 'e_date' } : { value: n };
      case 'ref':
        if (low === '')
          return i.field === 'manufacturer_id' || i.field === 'tax_class_id' ? { value: '0' } : { bad: 'e_unknown' };
        hit = (lists[i.field] || []).filter(function (o) {
          return o[1].toLowerCase() === low;
        });
        if (hit.length > 1) return { bad: 'e_twice' };
        return hit.length ? { value: hit[0][0] } : { bad: 'e_unknown' };
      case 'categories':
        l = [];
        hit = true;
        text
          .split(/\s*[|\n]\s*/)
          .filter(Boolean)
          .forEach(function (name) {
            var f = (lists.categories || []).filter(function (o) {
              return o[1].toLowerCase() === name.trim().toLowerCase();
            });
            if (f.length === 1) l.push(+f[0][0]);
            else hit = false;
          });
        return hit
          ? {
              value: l
                .filter(function (x, k) {
                  return l.indexOf(x) === k;
                })
                .sort(function (a, b) {
                  return a - b;
                })
                .join(','),
            }
          : { bad: 'e_unknown' };
      case 'long':
        return { value: text };
      default:
        n = text.replace(/[\x00-\x1f\x7f]+/g, ' ').trim();
        if (!n && (S.fields[i.field].min || 0) > 0) return { bad: 'e_empty' };
        if (n.length > (S.fields[i.field].max || 255)) return { bad: 'e_long' };
        return { value: n };
    }
  }
  // Puts a value into the draft. Returns what stood there before, for going back.
  function put(line, col, text, typed, ready) {
    var i = info(line, col);
    if (!i) return null;
    var k = dkey(i),
      before = { key: k, entry: draft[k] },
      u,
      delta = 0,
      m,
      v,
      p;
    if (
      typed &&
      i.kind === 'int' &&
      (i.field === 'quantity' || i.field === 'option_quantity') &&
      (m = /^([+-])\s*(\d{1,9})$/.exec(text.trim()))
    ) {
      delta = +(m[1] + m[2]);
      u = { value: String(+i.base + delta) };
    } else u = ready ? { value: text } : understand(i, text);
    v = u.value;
    if (i.part !== undefined) {
      p = (whole(i) === '' ? ['', '', ''] : whole(i).split('|')).slice(0, 3);
      p[i.part] = u.bad ? text.trim() : v;
      if (i.part === 0 && p[0] === '') p = ['', '', ''];
      v = p.join('|') === '||' ? '' : p.join('|');
      if (!u.bad && v !== '' && p[0] === '') u = { bad: 'e_special' };
      else if (!u.bad && p[1] && p[2] && p[2] <= p[1]) u = { bad: 'e_dates' };
    } else if (u.bad) v = text.trim();
    // Nothing typed where there is no text yet.
    if (u.bad === 'e_empty' && i.base === '') u = { value: '' };
    if (v === i.base && !u.bad) delete draft[k];
    else
      draft[k] = {
        id: i.id,
        field: i.field,
        lang: i.lang,
        key: i.key,
        old: i.base,
        value: v,
        bad: u.bad || '',
        delta: delta,
        name: line.row.name,
        label: line.opt ? line.opt.name : '',
      };
    return before;
  }
  function changed() {
    paintDraft();
    on.draft(count());
  }
  function step(list) {
    list = list.filter(Boolean);
    if (list.length) {
      steps.push(list);
      if (steps.length > 100) steps.shift();
    }
    changed();
  }
  function back() {
    var list = steps.pop();
    if (!list) return;
    list.reverse().forEach(function (b) {
      if (b.entry) draft[b.key] = b.entry;
      else delete draft[b.key];
    });
    changed();
    say(word('js_stepback'));
  }
  function count() {
    var ids = {},
      bad = 0,
      n = 0;
    Object.keys(draft).forEach(function (k) {
      ids[draft[k].id] = 1;
      n++;
      if (draft[k].bad) bad++;
    });
    return { n: n, products: Object.keys(ids).length, bad: bad };
  }
  function say(text) {
    live.textContent = text;
  }

  // ---- drawing ----
  function build() {
    fill(
      group,
      [null].concat(columns).map(function () {
        return el('col');
      })
    );
    sizes();
    var tr = el('tr');
    tr.setAttribute('role', 'row');
    var th = el('th', undefined, 'ps-check');
    th.setAttribute('role', 'columnheader');
    var all = el('input');
    all.type = 'checkbox';
    all.setAttribute('aria-label', word('js_allpage'));
    all.checked =
      rows.length > 0 &&
      rows.every(function (r) {
        return chosen.has(r.id);
      });
    all.addEventListener('change', function () {
      rows.forEach(function (r) {
        if (all.checked) chosen.add(r.id);
        else chosen.delete(r.id);
      });
      body.querySelectorAll('.ps-check input').forEach(function (x) {
        x.checked = all.checked;
      });
      on.choose();
    });
    th.append(all);
    tr.append(th);
    columns.forEach(function (c, n) {
      var h = el('th', undefined, (n ? '' : 'ps-name') + (numeric(c) ? ' num' : '')),
        b;
      h.setAttribute('role', 'columnheader');
      h.dataset.c = n;
      if (c.sort) {
        b = el('button', c.title);
        b.type = 'button';
        if (sort === c.sort) {
          h.setAttribute('aria-sort', down ? 'descending' : 'ascending');
          b.append(icon(down ? 'fa-long-arrow-down' : 'fa-long-arrow-up'));
        }
        b.addEventListener('click', function () {
          if (sort === c.sort) down = !down;
          else {
            sort = c.sort;
            down = false;
          }
          on.sort();
        });
        h.append(b);
      } else h.append(el('span', c.title, 'ps-th'));
      var grip = el('i', undefined, 'ps-grip');
      grip.setAttribute('aria-hidden', 'true');
      grip.addEventListener('pointerdown', function (e) {
        widen(e, c, n);
      });
      h.append(grip);
      tr.append(h);
    });
    fill(head, [tr]);
    cells = [];
    fill(
      body,
      lines.map(function (line, r) {
        var t = el('tr', undefined, line.opt ? 'ps-opt' : ''),
          td = el('td', undefined, 'ps-check'),
          c;
        t.setAttribute('role', 'row');
        t.setAttribute('aria-rowindex', r + 2);
        if (!line.opt) {
          c = el('input');
          c.type = 'checkbox';
          c.tabIndex = -1;
          c.checked = chosen.has(line.row.id);
          c.setAttribute('aria-label', line.row.name);
          c.addEventListener('change', function () {
            if (c.checked) chosen.add(line.row.id);
            else chosen.delete(line.row.id);
            on.choose();
          });
          td.append(c);
        }
        t.append(td);
        cells[r] = [];
        columns.forEach(function (col, n) {
          var d = el('td', undefined);
          d.setAttribute('role', 'gridcell');
          d.id = uid + r + '-' + n;
          d.dataset.r = r;
          d.dataset.c = n;
          d.dataset.label = col.title;
          cells[r][n] = d;
          paint(r, n);
          t.append(d);
        });
        return t;
      })
    );
    phoneBar(all);
    grid.setAttribute('aria-rowcount', lines.length + 1);
    grid.setAttribute('aria-colcount', columns.length);
    at = { r: Math.min(at.r, Math.max(0, lines.length - 1)), c: Math.min(at.c, columns.length - 1) };
    from = { r: at.r, c: at.c };
    mark();
  }
  // On a phone the lines are cards, so the choosing and the order stand above them.
  function phoneBar(all) {
    if (!phone.matches || !lines.length) {
      fill(bar, []);
      return;
    }
    var l = el('label', undefined, 'tick'),
      c = el('input'),
      o = el('select');
    c.type = 'checkbox';
    c.checked = all.checked;
    c.addEventListener('change', function () {
      all.checked = c.checked;
      all.dispatchEvent(new Event('change'));
    });
    o.setAttribute('aria-label', word('js_order'));
    columns.forEach(function (col) {
      if (!col.sort) return;
      ['', '-'].forEach(function (d) {
        var e = el('option', col.title + (d ? ' \u2193' : ' \u2191'));
        e.value = d + col.sort;
        o.append(e);
      });
    });
    o.value = (down ? '-' : '') + sort;
    o.addEventListener('change', function () {
      down = o.value[0] === '-';
      sort = o.value.replace('-', '');
      on.sort();
    });
    fill(bar, [add(l, c, el('span', word('js_allpage'))), o]);
  }
  phone.addEventListener('change', function () {
    if (lines.length) build();
  });
  // Widths as chosen. The last column takes what is left, and the name is short on a phone.
  function wide(n) {
    return n === 0 && grid.clientWidth && grid.clientWidth < 520 ? Math.min(columns[0].w, 150) : columns[n].w;
  }
  function sizes() {
    var all = 40,
      n,
      last = columns.length - 1;
    for (n = 0; n <= last; n++) all += wide(n);
    var room = Math.max(0, grid.clientWidth - all);
    group.children[0].style.width = '40px';
    for (n = 0; n <= last; n++) group.children[n + 1].style.width = wide(n) + (n === last ? room : 0) + 'px';
    table.style.width = all + room + 'px';
  }
  new ResizeObserver(function () {
    if (group.children.length) {
      sizes();
      mark();
    }
  }).observe(box);
  function numeric(c) {
    return (
      ['price', 'special', 'quantity', 'weight', 'minimum', 'sort_order', 'points', 'lowest', 'id'].indexOf(c.field) >=
        0 && !c.part
    );
  }
  function paint(r, n) {
    var line = lines[r],
      col = columns[n],
      td = cells[r][n],
      i = info(line, col),
      cls = (n ? '' : 'ps-name') + (numeric(col) ? ' num' : ''),
      d,
      v,
      text,
      kids = [];
    if (!i) {
      td.className = cls + ' ps-none';
      text = '';
      if (line.opt && col.field === 'price') {
        text = line.opt.fixed;
        td.title = word('e_option');
      } else if (line.opt && n === 0) {
        text = line.opt.name;
        cls = td.className = 'ps-name ps-none';
      } else if (!line.opt && col.field === 'id') text = String(line.row.id);
      else if (!line.opt && col.field === 'lowest') {
        var low = line.row.lowest;
        text = !low ? word('js_notlooked') : low.full ? low.price : word('js_low_since', { date: low.since });
        td.title =
          low && low.could ? word('js_could_badge') + '. ' + word('js_why_could') + ' ' + word('js_lowcould') : text;
        if (low && low.could) text += ' ?';
      } else if (line.opt) td.setAttribute('aria-label', '');
      else td.title = word('e_nolang');
      td.textContent = text;
      return;
    }
    d = draft[dkey(i)];
    v = value(i);
    text = shown(i, v);
    var clash = d && i.kind !== 'long' && !d.delta && d.old !== i.base;
    if (d) cls += d.bad ? ' ps-bad' : clash ? ' ps-clash' : ' ps-new';
    if (i.kind === 'bool' && i.field === 'status') kids = [el('span', text, 'ps-dot ' + (v === '1' ? 'on' : ''))];
    else kids = [n === 0 && text === '' ? el('span', line.row.name, 'quiet') : el('span', text)];
    if (n === 0) {
      kids.unshift(K.picture(line.row.image));
      kids.push(opener(line));
    }
    if (col.field === 'special' && col.part === 0 && !line.opt) {
      var m = line.row.more,
        other = m[0] + Math.max(0, m[1] - 1);
      if (other || m[2]) {
        var s = el('small', '+' + (other + m[2]));
        s.title = [
          other ? word('js_morespecials', { n: other }) : '',
          m[2] ? word('js_morediscounts', { n: m[2] }) : '',
        ]
          .filter(Boolean)
          .join(', ');
        kids.push(s);
      }
    }
    if (d && d.delta) kids.push(el('small', (d.delta > 0 ? '+' : '') + d.delta));
    td.className = cls;
    td.title =
      d && d.bad
        ? word(d.bad)
        : clash
          ? word('js_clashcell', {
              now: shown(i, i.part === undefined ? i.base : i.base.split('|')[i.part] || '') || word('js_none'),
            })
          : d
            ? word('js_wascell', {
                old: shown(i, i.part === undefined ? d.old : d.old.split('|')[i.part] || '') || word('js_none'),
              })
            : text.length > 24
              ? text
              : '';
    fill(td, kids);
    td.setAttribute('aria-readonly', S.canChange ? 'false' : 'true');
  }
  function opener(line) {
    var b = el('button', undefined, 'ps-open');
    b.type = 'button';
    b.tabIndex = -1;
    b.title = word('js_openproduct');
    b.setAttribute('aria-label', word('js_openproduct'));
    b.append(icon('fa-line-chart'));
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      on.open(line.row.id);
    });
    return b;
  }
  function paintDraft() {
    for (var r = 0; r < lines.length; r++)
      for (var n = 0; n < columns.length; n++) {
        if (cells[r] && cells[r][n]) paint(r, n);
      }
    mark();
  }
  function area() {
    return {
      r1: Math.min(at.r, from.r),
      r2: Math.max(at.r, from.r),
      c1: Math.min(at.c, from.c),
      c2: Math.max(at.c, from.c),
    };
  }
  var marked = [];
  function mark() {
    marked.forEach(function (d) {
      d.classList.remove('sel', 'act');
      d.removeAttribute('aria-selected');
    });
    marked = [];
    if (!lines.length) {
      handle.hidden = true;
      grid.removeAttribute('aria-activedescendant');
      on.area(null);
      return;
    }
    var a = area(),
      r,
      c,
      d,
      sum = 0,
      n = 0,
      all = 0,
      exact = true;
    for (r = a.r1; r <= a.r2; r++)
      for (c = a.c1; c <= a.c2; c++) {
        d = cells[r] && cells[r][c];
        if (!d) continue;
        d.classList.add('sel');
        d.setAttribute('aria-selected', 'true');
        marked.push(d);
        all++;
        var i = info(lines[r], columns[c]);
        if (i && ['money', 'int', 'weight', 'signed'].indexOf(i.kind) >= 0) {
          var v = value(i);
          if (/^[+-]?\d+(\.\d+)?$/.test(v)) {
            sum += Math.round(+v * 10000);
            n++;
          }
        }
      }
    d = cells[at.r] && cells[at.r][at.c];
    if (d) {
      d.classList.add('act');
      grid.setAttribute('aria-activedescendant', d.id);
    }
    d = cells[a.r2] && cells[a.r2][a.c2];
    handle.hidden = !d || !S.canChange || phone.matches;
    if (d) {
      handle.style.left = d.offsetLeft + d.offsetWidth - 5 + 'px';
      handle.style.top = d.offsetTop + d.offsetHeight - 5 + 'px';
    }
    on.area({
      cells: all,
      sum: n > 1 ? sum / 10000 : null,
      n: n,
      col: columns[at.c],
      line: lines[at.r],
      rows: a.r2 - a.r1 + 1,
    });
  }
  function show() {
    var d = cells[at.r] && cells[at.r][at.c];
    if (!d) return;
    if (phone.matches) {
      d.scrollIntoView({ block: 'nearest' });
      return;
    }
    var top = head.offsetHeight,
      side = at.c ? 40 + wide(0) : 0;
    if (d.offsetTop - top < grid.scrollTop) grid.scrollTop = d.offsetTop - top;
    if (d.offsetTop + d.offsetHeight > grid.scrollTop + grid.clientHeight)
      grid.scrollTop = d.offsetTop + d.offsetHeight - grid.clientHeight + 2;
    if (at.c) {
      if (d.offsetLeft - side < grid.scrollLeft) grid.scrollLeft = d.offsetLeft - side;
      if (d.offsetLeft + d.offsetWidth > grid.scrollLeft + grid.clientWidth)
        grid.scrollLeft = d.offsetLeft + d.offsetWidth - grid.clientWidth + 2;
    }
  }
  function go(r, c, keep) {
    at = { r: Math.max(0, Math.min(lines.length - 1, r)), c: Math.max(0, Math.min(columns.length - 1, c)) };
    if (!keep) from = { r: at.r, c: at.c };
    mark();
    show();
  }
  function widen(e, c, n) {
    e.preventDefault();
    e.stopPropagation();
    var x = e.clientX,
      w = c.w,
      grip = e.target;
    grip.setPointerCapture(e.pointerId);
    function move(ev) {
      c.w = Math.max(64, Math.min(700, w + ev.clientX - x));
      sizes();
    }
    function up() {
      grip.removeEventListener('pointermove', move);
      grip.removeEventListener('pointerup', up);
      mark();
      on.widths();
    }
    grip.addEventListener('pointermove', move);
    grip.addEventListener('pointerup', up);
  }

  // ---- changing a cell ----
  function edit(start) {
    if (editing || !S.canChange || loading) return;
    var line = lines[at.r],
      col = columns[at.c],
      i = info(line, col);
    if (!i) {
      if (line) say(word('js_fixed'));
      return;
    }
    if (i.kind === 'long' || i.kind === 'categories') {
      on.dialog(line, col, i, value(i), function (v) {
        step([put(line, col, v, false, true)]);
        grid.focus();
      });
      return;
    }
    var td = cells[at.r][at.c],
      wrap = el('div', undefined, 'ps-editor'),
      input = el('input'),
      list,
      pick = i.kind === 'bool' || i.kind === 'ref',
      v = value(i);
    input.setAttribute('aria-label', (line.opt ? line.opt.name : line.row.name) + ', ' + col.title);
    input.autocomplete = 'off';
    input.spellcheck = false;
    if (i.kind === 'date') input.type = 'date';
    if (numeric(col)) input.className = 'num';
    if (i.kind === 'money') input.inputMode = 'decimal';
    if (i.kind === 'text') input.maxLength = 255;
    input.value = start !== undefined && i.kind !== 'date' ? start : pick ? shown(i, v) : v;
    add(wrap, input);
    grid.append(wrap);
    wrap.style.left = td.offsetLeft + 'px';
    wrap.style.top = td.offsetTop + 'px';
    wrap.style.width =
      Math.max(td.offsetWidth, pick ? 170 : i.kind === 'text' && col.field !== 'name' ? 160 : 0) + 'px';
    wrap.style.height = td.offsetHeight + 'px';
    if (phone.matches) {
      wrap.style.left = td.offsetLeft + (at.c ? 4 : 44) + 'px';
      wrap.style.width = td.offsetWidth - (at.c ? 8 : 88) + 'px';
      wrap.style.top = td.offsetTop + (at.c ? 20 : 6) + 'px';
      wrap.style.height = (at.c ? 36 : td.offsetHeight - 12) + 'px';
      input.classList.remove('num');
    }
    editing = { wrap: wrap, r: at.r, c: at.c };
    var choice = [],
      on1 = -1;
    function options() {
      var low = input.value.trim().toLowerCase(),
        l =
          i.kind === 'bool'
            ? [
                ['1', shown(i, '1')],
                ['0', shown(i, '0')],
              ]
            : (i.field === 'manufacturer_id' || i.field === 'tax_class_id' ? [['0', word('js_none')]] : []).concat(
                lists[i.field] || []
              );
      if (input.dataset.typed)
        l = l.filter(function (o) {
          return o[1].toLowerCase().indexOf(low) >= 0;
        });
      choice = l.slice(0, 200);
      on1 =
        input.dataset.typed && low
          ? 0
          : choice.findIndex(function (o) {
              return o[0] === v;
            });
      fill(
        list,
        choice.map(function (o, k) {
          var e = el('div', o[1], 'rs-item');
          e.id = uid + 'o' + k;
          e.setAttribute('role', 'option');
          e.setAttribute('aria-selected', String(k === on1));
          e.addEventListener('pointerdown', function (ev) {
            ev.preventDefault();
            on1 = k;
            done(true, 0, 0);
          });
          return e;
        })
      );
      aim();
    }
    function aim() {
      Array.prototype.forEach.call(list.children, function (e, k) {
        e.setAttribute('aria-selected', String(k === on1));
        if (k === on1) {
          input.setAttribute('aria-activedescendant', e.id);
          if (e.scrollIntoView) list.scrollTop = Math.max(0, e.offsetTop - 80);
        }
      });
    }
    if (pick) {
      list = el('div', undefined, 'rs-pop ps-list');
      list.setAttribute('role', 'listbox');
      list.id = uid + 'list';
      input.setAttribute('role', 'combobox');
      input.setAttribute('aria-expanded', 'true');
      input.setAttribute('aria-controls', list.id);
      if (start !== undefined) input.dataset.typed = '1';
      wrap.append(list);
      options();
      input.addEventListener('input', function () {
        input.dataset.typed = '1';
        options();
      });
      if (
        wrap.offsetTop + wrap.offsetHeight + list.offsetHeight > grid.scrollTop + grid.clientHeight &&
        wrap.offsetTop - grid.scrollTop > list.offsetHeight + head.offsetHeight
      )
        list.classList.add('up');
    }
    function done(keep, dr, dc) {
      if (!editing) return;
      editing = null;
      var text = input.value,
        taken = keep;
      wrap.remove();
      grid.focus({ preventScroll: true });
      if (taken && pick) {
        if (on1 >= 0 && choice[on1]) step([put(line, col, choice[on1][0], false, true)]);
        else if (input.dataset.typed) step([put(line, col, text, true)]);
      } else if (taken && text !== (pick ? shown(i, v) : v)) step([put(line, col, text, true)]);
      var d = draft[dkey(i)];
      if (taken && d && d.bad) say(word(d.bad));
      if (dr || dc) go(at.r + dr, at.c + dc);
    }
    input.addEventListener('keydown', function (e) {
      e.stopPropagation();
      if (e.key === 'Enter') {
        e.preventDefault();
        done(true, e.shiftKey ? -1 : 1, 0);
      } else if (e.key === 'Tab') {
        e.preventDefault();
        done(true, 0, e.shiftKey ? -1 : 1);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        done(false, 0, 0);
      } else if (pick && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        e.preventDefault();
        if (choice.length) {
          on1 =
            (on1 + (e.key === 'ArrowDown' ? 1 : choice.length - 1) + (on1 < 0 && e.key === 'ArrowUp' ? 1 : 0)) %
            choice.length;
          aim();
        }
      } else if (start !== undefined && !pick && i.kind !== 'date' && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        e.preventDefault();
        done(true, e.key === 'ArrowDown' ? 1 : -1, 0);
      }
    });
    input.addEventListener('blur', function () {
      done(true, 0, 0);
    });
    input.focus();
    if (start === undefined && input.type === 'text') input.select();
  }

  // ---- blocks ----
  function tsv() {
    var a = area(),
      out = [],
      r,
      c;
    for (r = a.r1; r <= a.r2; r++) {
      var l = [];
      for (c = a.c1; c <= a.c2; c++) {
        var i = info(lines[r], columns[c]),
          t = i
            ? i.kind === 'categories'
              ? value(i)
                  .split(',')
                  .filter(Boolean)
                  .map(function (x) {
                    return named('categories', x);
                  })
                  .join(' | ')
              : i.kind === 'date'
                ? value(i)
                : shown(i, value(i))
            : cells[r][c].textContent || '';
        l.push(/[\t\r\n"]/.test(t) ? '"' + t.replace(/"/g, '""') + '"' : t);
      }
      out.push(l.join('\t'));
    }
    return out.join('\r\n');
  }
  function untsv(text) {
    var out = [],
      l = [],
      cell = '',
      q = false,
      k,
      ch;
    text = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
    for (k = 0; k < text.length; k++) {
      ch = text[k];
      if (q) {
        if (ch === '"' && text[k + 1] === '"') {
          cell += '"';
          k++;
        } else if (ch === '"') q = false;
        else cell += ch;
      } else if (ch === '"' && cell === '') q = true;
      else if (ch === '\t') {
        l.push(cell);
        cell = '';
      } else if (ch === '\n') {
        l.push(cell);
        out.push(l);
        l = [];
        cell = '';
      } else cell += ch;
    }
    l.push(cell);
    out.push(l);
    return out;
  }
  function paste(text) {
    if (!S.canChange || !lines.length) return;
    var block = untsv(text),
      a = area(),
      done = [],
      bad = 0,
      over = 0,
      r,
      c,
      one = block.length === 1 && block[0].length === 1;
    if (one) {
      for (r = a.r1; r <= a.r2; r++) for (c = a.c1; c <= a.c2; c++) done.push(take(r, c, block[0][0]));
    } else {
      block.forEach(function (l, y) {
        l.forEach(function (t, x) {
          if (a.r1 + y >= lines.length || a.c1 + x >= columns.length) {
            over++;
            return;
          }
          done.push(take(a.r1 + y, a.c1 + x, t));
        });
      });
      from = { r: a.r1, c: a.c1 };
      at = {
        r: Math.min(lines.length - 1, a.r1 + block.length - 1),
        c: Math.min(columns.length - 1, a.c1 + block[0].length - 1),
      };
    }
    function take(y, x, t) {
      var i = info(lines[y], columns[x]);
      if (!i || i.kind === 'long') return null;
      var b = put(lines[y], columns[x], t, false);
      if (draft[dkey(i)] && draft[dkey(i)].bad) bad++;
      return b;
    }
    step(done);
    say(
      word('js_pasted', { n: done.filter(Boolean).length }) +
        (bad ? ' ' + word('js_pastedbad', { n: bad }) : '') +
        (over ? ' ' + word('js_pastedover', { n: over }) : '')
    );
    on.note(over ? word('js_pastedover', { n: over }) : '');
  }
  function filldown() {
    if (!S.canChange) return;
    var a = area(),
      done = [],
      r,
      c;
    if (a.r1 === a.r2) {
      if (a.r1 === 0) return;
      a.r1--;
    }
    for (c = a.c1; c <= a.c2; c++) {
      var i = info(lines[a.r1], columns[c]);
      if (!i || i.kind === 'long') continue;
      var v = value(i);
      for (r = a.r1 + 1; r <= a.r2; r++) {
        var j = info(lines[r], columns[c]);
        if (j && j.kind === i.kind) done.push(put(lines[r], columns[c], v, false, true));
      }
    }
    step(done);
    say(word('js_filled', { n: done.filter(Boolean).length }));
  }
  function clear() {
    if (!S.canChange) return;
    var a = area(),
      done = [],
      r,
      c;
    for (r = a.r1; r <= a.r2; r++)
      for (c = a.c1; c <= a.c2; c++) {
        var i = info(lines[r], columns[c]);
        if (
          !i ||
          i.kind === 'long' ||
          i.kind === 'bool' ||
          i.kind === 'int' ||
          i.kind === 'weight' ||
          i.kind === 'signed' ||
          (i.kind === 'money' && i.part === undefined)
        )
          continue;
        done.push(put(lines[r], columns[c], '', false, i.kind === 'categories'));
      }
    step(done);
  }

  grid.addEventListener('keydown', function (e) {
    if (editing || !lines.length) return;
    var k = e.key,
      ctrl = e.ctrlKey || e.metaKey,
      a;
    if (e.target !== grid && e.target.closest && e.target.closest('th,.ps-open')) return;
    var moves = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
    if (e.altKey && k === 'Enter') {
      e.preventDefault();
      on.open(lines[at.r].row.id);
      return;
    }
    if (moves[k]) {
      e.preventDefault();
      if (ctrl)
        go(
          k === 'ArrowUp' ? 0 : k === 'ArrowDown' ? lines.length - 1 : at.r,
          k === 'ArrowLeft' ? 0 : k === 'ArrowRight' ? columns.length - 1 : at.c,
          e.shiftKey
        );
      else go(at.r + moves[k][0], at.c + moves[k][1], e.shiftKey);
    } else if (k === 'Home' || k === 'End') {
      e.preventDefault();
      go(ctrl ? (k === 'Home' ? 0 : lines.length - 1) : at.r, k === 'Home' ? 0 : columns.length - 1, e.shiftKey);
    } else if (k === 'PageUp' || k === 'PageDown') {
      e.preventDefault();
      go(at.r + (k === 'PageUp' ? -1 : 1) * Math.max(1, Math.floor(grid.clientHeight / 44) - 2), at.c, e.shiftKey);
    } else if (k === 'Tab' && !ctrl) {
      if ((e.shiftKey && at.c === 0) || (!e.shiftKey && at.c === columns.length - 1)) return;
      e.preventDefault();
      go(at.r, at.c + (e.shiftKey ? -1 : 1));
    } else if (k === 'Enter' || k === 'F2') {
      e.preventDefault();
      edit();
    } else if (k === 'Escape') {
      a = area();
      if (a.r1 !== a.r2 || a.c1 !== a.c2) {
        e.preventDefault();
        go(at.r, at.c);
      }
    } else if (ctrl && (k === 'd' || k === 'D')) {
      e.preventDefault();
      filldown();
    } else if (ctrl && (k === 'z' || k === 'Z')) {
      e.preventDefault();
      back();
    } else if (ctrl && (k === 'a' || k === 'A')) {
      e.preventDefault();
      from = { r: 0, c: 0 };
      go(lines.length - 1, columns.length - 1, true);
    } else if (k === 'Delete' || k === 'Backspace') {
      e.preventDefault();
      clear();
    } else if (k === ' ' && !ctrl) {
      e.preventDefault();
      a = lines[at.r].row;
      if (chosen.has(a.id)) chosen.delete(a.id);
      else chosen.add(a.id);
      var x = body.children[at.r].querySelector('.ps-check input');
      if (x) x.checked = chosen.has(a.id);
      on.choose();
    } else if (k.length === 1 && !ctrl && !e.altKey) {
      e.preventDefault();
      edit(k);
    }
  });
  grid.addEventListener('copy', function (e) {
    if (editing || !lines.length) return;
    e.preventDefault();
    e.clipboardData.setData('text/plain', tsv());
    var a = area();
    say(word('js_copied', { n: (a.r2 - a.r1 + 1) * (a.c2 - a.c1 + 1) }));
  });
  grid.addEventListener('paste', function (e) {
    if (editing) return;
    e.preventDefault();
    paste(e.clipboardData.getData('text/plain'));
  });
  function cellOf(e) {
    var d = e.target.closest ? e.target.closest('td[data-r]') : null;
    return d && body.contains(d) ? { r: +d.dataset.r, c: +d.dataset.c } : null;
  }
  grid.addEventListener('pointerdown', function (e) {
    var hit = cellOf(e);
    if (!hit || e.button || (e.target.closest && e.target.closest('.ps-open,.ps-editor'))) return;
    if (e.shiftKey) {
      go(hit.r, hit.c, true);
      e.preventDefault();
      grid.focus({ preventScroll: true });
      return;
    }
    var same = at.r === hit.r && at.c === hit.c && document.activeElement === grid;
    at = hit;
    from = { r: hit.r, c: hit.c };
    mark();
    grid.focus({ preventScroll: true });
    dragging = { fill: false, same: same, moved: false, type: e.pointerType };
    if (e.pointerType === 'mouse') e.preventDefault();
  });
  grid.addEventListener('pointermove', function (e) {
    if (!dragging || dragging.type !== 'mouse') return;
    var t = document.elementFromPoint(e.clientX, e.clientY),
      d = t && t.closest ? t.closest('td[data-r]') : null;
    if (!d || !body.contains(d)) return;
    var r = +d.dataset.r,
      c = +d.dataset.c;
    if (r === at.r && c === at.c) return;
    dragging.moved = true;
    if (dragging.fill) {
      at = { r: Math.max(dragging.r, r), c: Math.max(from.c, at.c) };
    } else at = { r: r, c: c };
    mark();
  });
  window.addEventListener('pointerup', function () {
    var d = dragging;
    dragging = null;
    if (!d) return;
    if (d.fill) {
      if (d.moved) {
        var keep = from;
        from = { r: d.top, c: from.c };
        if (d.rows > 1) pattern(d);
        else filldown();
        from = keep.r === d.top ? from : from;
        mark();
      }
      return;
    }
    if ((d.same || phone.matches) && !d.moved) edit();
  });
  window.addEventListener('pointercancel', function () {
    dragging = null;
  });
  // Dragging the corner of several rows repeats them.
  function pattern(d) {
    var a = area(),
      done = [],
      r,
      c;
    for (c = a.c1; c <= a.c2; c++)
      for (r = d.r + 1; r <= a.r2; r++) {
        var i = info(lines[d.top + ((r - d.top) % d.rows)], columns[c]),
          j = info(lines[r], columns[c]);
        if (i && j && i.kind === j.kind && i.kind !== 'long')
          done.push(put(lines[r], columns[c], value(i), false, true));
      }
    step(done);
    say(word('js_filled', { n: done.filter(Boolean).length }));
  }
  handle.addEventListener('pointerdown', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var a = area();
    from = { r: a.r1, c: a.c1 };
    at = { r: a.r2, c: a.c2 };
    dragging = { fill: true, r: a.r2, top: a.r1, rows: a.r2 - a.r1 + 1, moved: false, type: 'mouse' };
  });
  grid.addEventListener('dblclick', function (e) {
    if (cellOf(e) && !editing) edit();
  });

  return {
    grid: grid,
    lists: lists,
    draft: function () {
      return draft;
    },
    count: count,
    chosen: chosen,
    number: number,
    set: function (o) {
      Object.keys(o).forEach(function (k) {
        if (k === 'columns') columns = o.columns;
        else if (k === 'sort') sort = o.sort;
        else if (k === 'down') down = o.down;
      });
    },
    sort: function () {
      return { sort: sort, down: down };
    },
    columns: function () {
      return columns;
    },
    show: function (list, options) {
      rows = list;
      lines = [];
      rows.forEach(function (r) {
        r.name = r.v['name@' + S.sheetLang] || r.v['model@0'] || '#' + r.id;
        lines.push({ row: r });
        if (options)
          (r.options || []).forEach(function (o) {
            lines.push({ row: r, opt: o });
          });
      });
      if (editing) {
        editing.wrap.remove();
        editing = null;
      }
      build();
    },
    rows: function () {
      return rows;
    },
    repaint: changed,
    build: build,
    busy: function (b) {
      loading = b;
      grid.classList.toggle('rs-busy', b);
      grid.setAttribute('aria-busy', String(b));
    },
    load: function (d) {
      draft = d;
      steps = [];
      changed();
    },
    forget: function (key) {
      delete draft[key];
      steps = [];
    },
    clear: function () {
      draft = {};
      steps = [];
      changed();
    },
    back: back,
    filldown: filldown,
    canBack: function () {
      return steps.length > 0;
    },
    go: go,
    words: shown,
    understand: understand,
    day: day,
  };
};
