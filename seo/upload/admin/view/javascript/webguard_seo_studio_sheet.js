// SEO Studio: the sheet of titles and texts, patterns, changes and addresses. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var G = window.WGSEO;
  if (!G) return;
  var S = G.S,
    K = G.K,
    $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    say = K.say,
    empty = K.empty,
    ask = K.ask,
    num = G.num,
    many = G.many,
    lasting = G.lasting;
  function hex(n) {
    var a = new Uint8Array(n);
    crypto.getRandomValues(a);
    return Array.prototype.map
      .call(a, function (b) {
        return ('0' + b.toString(16)).slice(-2);
      })
      .join('');
  }
  function fail(box, text) {
    box.textContent = text;
    box.hidden = !text;
  }
  // A message that carries the way back.
  function told(text, kind, batch, after) {
    say(text, kind);
    if (!batch || !S.canChange) return;
    $('message').firstElementChild.insertBefore(
      button(
        word('js_undo'),
        function (e) {
          e.currentTarget.disabled = true;
          undo(batch, after);
        },
        '',
        'fa-undo'
      ),
      $('message').firstElementChild.lastElementChild
    );
  }
  function undo(batch, after) {
    var back = 0,
      kept = 0,
      names = [];
    (function next(below) {
      ask('undo', { batch: batch, below: below }).then(function (r) {
        if (r.error) {
          say(r.error, 'bad');
          return;
        }
        back += r.back;
        kept += r.kept;
        names = names.concat(r.names).slice(0, 5);
        if (r.next) {
          say(word('js_undoing', { n: num(back) }), 'info');
          next(r.next);
          return;
        }
        say(
          word('js_undone_n', { back: num(back) }) +
            (kept ? ' ' + word('js_undone_kept', { kept: num(kept), names: names.join(', ') }) : ''),
          kept ? 'warn' : 'good'
        );
        G.last = null;
        if (after) after();
      });
    })(0);
  }
  function why(r, more) {
    return word(r === 'stale' && !more ? 'js_r_stale_empty' : 'js_r_' + r, { more: more || '' });
  }

  // ---- how wide a text is ----
  var pen = document.createElement('canvas').getContext('2d');
  function wide(text, px) {
    pen.fontKerning = 'none';
    pen.font = px + 'px Arial, "Liberation Sans", sans-serif';
    return Math.round(pen.measureText(text).width);
  }
  function cut(text, px, max) {
    if (wide(text, px) <= max) return text;
    var lo = 0,
      hi = text.length;
    while (lo < hi) {
      var m = (lo + hi + 1) >> 1;
      if (wide(text.slice(0, m) + ' …', px) <= max) lo = m;
      else hi = m - 1;
    }
    var c = text.slice(0, lo),
      s = c.lastIndexOf(' ');
    return (s > lo / 2 ? c.slice(0, s) : c).replace(/[\s,.;:|–-]+$/, '') + ' …';
  }
  var PX = { meta_title: 20, meta_description: 14 },
    MAX = { meta_title: S.wide.title, meta_description: S.wide.description };
  function meter(field, text) {
    var n = wide(text, PX[field]),
      m = el('span', undefined, 'se-meter' + (n > MAX[field] ? ' over' : '')),
      i = el('i');
    i.style.width = Math.min(100, (n / MAX[field]) * 100) + '%';
    m.append(i);
    m.title = word('js_px', { n: num(n), max: num(MAX[field]) });
    return m;
  }

  // ---- the sheet ----
  var FIELDS = ['name', 'meta_title', 'meta_description', 'address', 'body'],
    rows = [],
    page = 0,
    count = 0,
    size = 50,
    dirty = {},
    steps = [],
    at = { r: 0, c: 0 },
    sel = null,
    editing = null,
    table = null,
    loading = 0,
    loaded = false,
    chosenCode = '';
  var hiddenCols = (lasting('cols') || '').split(',').filter(function (f) {
    return FIELDS.indexOf(f) >= 0 && f !== 'name';
  });
  function shown() {
    return FIELDS.filter(function (f) {
      return hiddenCols.indexOf(f) < 0;
    });
  }
  function store() {
    return Number($('sstore').value) || 0;
  }
  function key(r, f) {
    return [
      r.type,
      r.id,
      f === 'name' && r.type === 'manufacturer' ? 0 : r.lang,
      f === 'address' ? store() : 0,
      f,
    ].join(':');
  }
  function has(r, f) {
    return f === 'address' || (!r.none && (f === 'name' || r.type !== 'manufacturer'));
  }
  function editable(r, f) {
    return f !== 'body' && has(r, f) && S.may[r.type] && !S.reading;
  }
  function value(r, f) {
    var d = dirty[key(r, f)];
    return d ? d.now : r[f];
  }
  function count_() {
    return Object.keys(dirty).length;
  }
  G.guard = function () {
    return count_() > 0;
  };

  var states = ['all', 'missing', 'same', 'long', 'short', 'text', 'noaddress', 'changed'];
  K.options(
    $('stype'),
    [['', word('js_types_all')]].concat(
      S.types
        .filter(function (t) {
          return S.see.indexOf(t) >= 0;
        })
        .map(function (t) {
          return [t, word('js_types_' + t)];
        })
    ),
    lasting('stype') || ''
  );
  K.options(
    $('slang'),
    [['0', word('js_langs_all')]].concat(
      Object.keys(S.languages).map(function (l) {
        return [l, S.languages[l].name];
      })
    ),
    lasting('slang') || '0'
  );
  K.options(
    $('sstore'),
    Object.keys(S.stores).map(function (s) {
      return [s, S.stores[s]];
    }),
    lasting('sstore') || '0'
  );
  $('slangbox').hidden = !G.manyLangs;
  $('sstorebox').hidden = !G.manyStores;
  function stateOptions() {
    K.options(
      $('sstate'),
      states
        .map(function (s) {
          return [s, word('js_state_' + s)];
        })
        .concat(chosenCode ? [[chosenCode, G.part('js_c_' + chosenCode, 0)]] : []),
      chosenCode || lasting('sstate') || 'all'
    );
    K.syncMenus();
  }
  ['stype', 'slang', 'sstore', 'sstate'].forEach(function (id) {
    $(id).addEventListener('change', function () {
      if (id === 'sstate') {
        if ($('sstate').value !== chosenCode) chosenCode = '';
        if (!chosenCode) lasting('sstate', $('sstate').value);
      } else lasting(id, $(id).value);
      load(0);
    });
  });
  var fwait;
  $('sfind').addEventListener('input', function () {
    clearTimeout(fwait);
    fwait = setTimeout(function () {
      load(0);
    }, 300);
  });
  function columnList() {
    fill(
      $('scollist'),
      FIELDS.map(function (f) {
        var c = el('input');
        c.type = 'checkbox';
        c.checked = hiddenCols.indexOf(f) < 0;
        c.disabled = f === 'name';
        c.addEventListener('change', function () {
          hiddenCols = c.checked
            ? hiddenCols.filter(function (x) {
                return x !== f;
              })
            : hiddenCols.concat(f);
          lasting('cols', hiddenCols.join(','));
          columnList();
          paint();
        });
        return add(el('label', undefined, 'tick'), c, el('span', word('js_col_' + f)));
      })
    );
    $('scolhidden').textContent = hiddenCols.length ? many('js_columns_hidden', hiddenCols.length) : '';
  }
  columnList();
  document.addEventListener('click', function (e) {
    if (!$('scolumns').contains(e.target)) $('scolumns').open = false;
  });
  $('scolumns').addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      $('scolumns').open = false;
      $('scolumns').firstElementChild.focus();
    }
  });
  function chips() {
    var out = [];
    function one(id, none, text) {
      if ($(id).value !== none)
        out.push(
          G.chip(text, function () {
            if (id === 'sstate') {
              chosenCode = '';
              lasting('sstate', 'all');
              stateOptions();
              $('sstate').value = 'all';
            } else {
              $(id).value = none;
              lasting(id, none);
            }
            K.syncMenus();
            load(0);
          })
        );
    }
    one('stype', '', $('stype').selectedOptions[0].text);
    if (G.manyLangs) one('slang', '0', $('slang').selectedOptions[0].text);
    one('sstate', 'all', $('sstate').selectedOptions[0].text);
    if ($('sfind').value)
      out.push(
        G.chip($('sfind').value, function () {
          $('sfind').value = '';
          load(0);
        })
      );
    fill($('schips'), out);
  }
  function load(p) {
    var mine = ++loading;
    page = p;
    chips();
    if (!table) fill($('sheet'), K.bones(6));
    else $('sheet').classList.add('rs-busy');
    ask('sheet', {
      types: $('stype').value ? [$('stype').value] : [],
      lang: Number($('slang').value),
      store: store(),
      state: $('sstate').value,
      find: $('sfind').value,
      page: p,
    }).then(function (a) {
      if (mine !== loading) return;
      $('sheet').classList.remove('rs-busy');
      if (a.error) {
        table = null;
        fill($('sheet'), [empty(a.error, '', 'fa-lock')]);
        return;
      }
      loaded = true;
      rows = a.rows;
      count = a.count;
      size = a.size;
      at = { r: 0, c: 0 };
      sel = null;
      // What was typed on a row goes on with what stood there when it was typed.
      rows.forEach(function (r) {
        FIELDS.forEach(function (f) {
          var d = dirty[key(r, f)];
          if (d) d.row = r;
        });
      });
      $('scount').textContent = count
        ? word('js_rows_of', { from: num(p * size + 1), to: num(p * size + rows.length), n: num(count) })
        : '';
      if (!a.looked) {
        fill($('sheet'), [G.never('fa-search')]);
        table = null;
        preview();
        return;
      }
      paint();
      pager();
      preview();
    });
  }
  function pager() {
    var last = Math.max(0, Math.ceil(count / size) - 1),
      b1 = button(
        word('js_earlier'),
        function () {
          load(page - 1);
        },
        '',
        'fa-angle-left'
      ),
      b2 = button(word('js_later'), function () {
        load(page + 1);
      });
    b2.append(icon('fa-angle-right'));
    b1.disabled = page < 1;
    b2.disabled = page >= last;
    fill($('spages'), last ? [b1, b2] : []);
    var acts = [];
    if (S.canChange && !S.reading && count)
      acts.push(
        button(
          word('js_pattern_title'),
          function () {
            pattern('meta_title');
          },
          'bare',
          'fa-magic'
        ),
        button(
          word('js_pattern_desc'),
          function () {
            pattern('meta_description');
          },
          'bare',
          'fa-magic'
        )
      );
    fill($('sacts'), acts);
  }
  function paint() {
    if (!loaded) return;
    if (!rows.length) {
      var f = $('sstate').value !== 'all' || $('sfind').value || $('stype').value || $('slang').value !== '0',
        e = empty(
          word(f ? 'js_no_hits' : 'js_nothing_here'),
          f ? '' : word('js_nothing_sheet'),
          f ? 'fa-search' : 'fa-file-text-o'
        );
      if (f)
        e.append(
          add(
            el('div', undefined, 'rs-acts se-more'),
            button(word('js_clear'), function () {
              chosenCode = '';
              ['stype', 'sfind'].forEach(function (x) {
                $(x).value = '';
              });
              $('slang').value = '0';
              lasting('stype', '');
              lasting('slang', '0');
              lasting('sstate', 'all');
              stateOptions();
              K.syncMenus();
              load(0);
            })
          )
        );
      table = null;
      fill($('sheet'), [e]);
      return;
    }
    var cols = shown(),
      head = add(el('tr'), el('th', word('js_col_page'))),
      body = el('tbody');
    table = el('table', undefined, 'se-table');
    table.setAttribute('role', 'grid');
    table.setAttribute('aria-label', word('tab_texts'));
    table.setAttribute('aria-rowcount', String(count));
    table.setAttribute('aria-multiselectable', 'true');
    cols.forEach(function (f) {
      var th = el('th', word('js_col_' + f), 'c-' + f);
      th.scope = 'col';
      head.append(th);
    });
    rows.forEach(function (r, i) {
      var th = el('th'),
        link = G.editOf(r);
      th.scope = 'row';
      var name = link ? el('a', r.label, 'se-name') : el('b', r.label);
      if (link) {
        name.href = link;
        name.target = '_blank';
        name.rel = 'noopener';
        name.tabIndex = -1;
      }
      th.append(name, el('span', G.about(r) + (r.off ? ', ' + word('js_off') : ''), 'quiet'));
      var tr = add(el('tr'), th);
      cols.forEach(function (f, c) {
        var td = el('td', undefined, 'c-' + f);
        td.setAttribute('role', 'gridcell');
        td.dataset.r = i;
        td.dataset.c = c;
        td.tabIndex = i === at.r && c === at.c ? 0 : -1;
        tr.append(td);
        cell(td, r, f);
      });
      body.append(tr);
    });
    add(table, add(el('thead'), head), body);
    fill($('sheet'), [table]);
    bar();
    mark();
  }
  function cell(td, r, f) {
    var d = dirty[key(r, f)],
      v = value(r, f);
    td.className = 'c-' + f + (d ? ' dirty' : '') + (d && d.err ? ' wrong' : '') + (editable(r, f) ? '' : ' fixed');
    td.setAttribute('aria-readonly', String(!editable(r, f)));
    if (f === 'body') {
      if (r.none || r.type === 'manufacturer') {
        fill(td, [el('span', '', 'quiet')]);
        return;
      }
      if (!r.heads && !r.pictures) {
        fill(td, [el('span', word('js_body_none'), 'quiet')]);
        return;
      }
      var b = button(
        [r.heads ? many('js_body_heads', r.heads) : '', r.pictures ? many('js_body_pictures', r.pictures) : '']
          .filter(Boolean)
          .join(', '),
        function () {
          parts(r);
        },
        'bare'
      );
      b.tabIndex = -1;
      fill(td, [b, r.bare ? el('span', word('js_body_bare', { n: num(r.bare) }), 'se-over') : '']);
      return;
    }
    if (!has(r, f)) {
      fill(td, [el('span', r.none && r.type !== 'manufacturer' ? word('js_no_text_lang') : '', 'quiet')]);
      return;
    }
    var out = [
      v === '' ? el('span', word('js_empty_cell'), 'se-empty') : el('span', f === 'address' ? '/' + v : v, 'se-text'),
    ];
    if (PX[f] && v !== '') out.push(meter(f, v));
    if (d && d.err) out.push(el('span', d.err, 'se-over'));
    else if (PX[f] && v !== '' && wide(v, PX[f]) > MAX[f])
      out.push(el('span', word('js_px', { n: num(wide(v, PX[f])), max: num(MAX[f]) }), 'se-over'));
    fill(td, out);
  }
  function td(r, c) {
    return table ? table.querySelector('td[data-r="' + r + '"][data-c="' + c + '"]') : null;
  }
  function repaint(k) {
    if (!table) return;
    var cols = shown();
    rows.forEach(function (r, i) {
      cols.forEach(function (f, c) {
        if (key(r, f) === k) {
          var t = td(i, c);
          if (t) cell(t, r, f);
        }
      });
    });
    mark();
  }
  function range() {
    var b = sel || at;
    return { r1: Math.min(at.r, b.r), r2: Math.max(at.r, b.r), c1: Math.min(at.c, b.c), c2: Math.max(at.c, b.c) };
  }
  function mark() {
    if (!table) return;
    var g = range(),
      one = g.r1 === g.r2 && g.c1 === g.c2;
    table.querySelectorAll('td').forEach(function (t) {
      var r = Number(t.dataset.r),
        c = Number(t.dataset.c),
        on = r >= g.r1 && r <= g.r2 && c >= g.c1 && c <= g.c2;
      t.classList.toggle('in', on && !one);
      t.classList.toggle('at', r === at.r && c === at.c);
      t.setAttribute('aria-selected', String(on));
      t.tabIndex = r === at.r && c === at.c ? 0 : -1;
    });
  }
  function move(r, c, extend, focus) {
    var cols = shown(),
      r2 = Math.max(0, Math.min(rows.length - 1, r)),
      c2 = Math.max(0, Math.min(cols.length - 1, c));
    if (extend) {
      sel = sel || { r: at.r, c: at.c };
    } else sel = null;
    at = { r: r2, c: c2 };
    mark();
    var t = td(r2, c2);
    if (t && focus !== false) {
      t.focus({ preventScroll: true });
      keepInView(t);
    }
    preview();
  }
  function keepInView(t) {
    var box = $('sheet'),
      a = t.getBoundingClientRect(),
      b = box.getBoundingClientRect(),
      left = box.querySelector('tbody th').getBoundingClientRect().width,
      top = box.querySelector('thead').getBoundingClientRect().height;
    if (a.top < b.top + top) box.scrollTop -= b.top + top - a.top;
    else if (a.bottom > b.bottom) box.scrollTop += a.bottom - b.bottom;
    if (a.left < b.left + left) box.scrollLeft -= b.left + left - a.left;
    else if (a.right > b.right) box.scrollLeft += a.right - b.right;
    if (b.top < 0 || b.bottom > innerHeight) t.scrollIntoView({ block: 'nearest' });
  }
  // Changes cells, as one step that can be taken back before saving.
  function setCells(list) {
    var step = [];
    list.forEach(function (x) {
      var r = x.row,
        f = x.field,
        k = key(r, f);
      if (!editable(r, f)) return;
      var v = String(x.value).replace(/\s+/g, ' ').trim();
      if (f === 'address') v = v.replace(/^\/+/, '');
      if (f === 'name' && v === '') return;
      if (value(r, f) === v) return;
      step.push({ k: k, old: dirty[k] ? Object.assign({}, dirty[k]) : null });
      if (r[f] === v) delete dirty[k];
      else
        dirty[k] = {
          row: r,
          field: f,
          store: f === 'address' ? store() : 0,
          was: dirty[k] ? dirty[k].was : r[f],
          now: v,
          err: '',
        };
    });
    if (step.length) {
      steps.push(step);
      if (steps.length > 100) steps.shift();
      step.forEach(function (s) {
        repaint(s.k);
      });
      bar();
      preview();
    }
  }
  function back() {
    var step = steps.pop();
    if (!step) return;
    step.forEach(function (s) {
      if (s.old) dirty[s.k] = s.old;
      else delete dirty[s.k];
      repaint(s.k);
    });
    bar();
    preview();
  }
  function edit(first) {
    var f = shown()[at.c],
      r = rows[at.r],
      t = td(at.r, at.c);
    if (!t || !r) return;
    if (f === 'body') {
      if (!r.none && (r.heads || r.pictures)) parts(r);
      return;
    }
    if (!editable(r, f)) return;
    var i = el('textarea'),
      done = false;
    i.rows = 2;
    i.value = first === undefined ? value(r, f) : first;
    i.maxLength = f === 'address' ? 120 : f === 'name' ? 255 : 200;
    i.setAttribute('aria-label', word('js_col_' + f) + ', ' + r.label);
    var info = el('small', undefined, 'quiet');
    function tell() {
      var v = i.value.trim();
      info.textContent = PX[f]
        ? word('js_px', { n: num(wide(v, PX[f])), max: num(MAX[f]) }) + ', ' + many('js_letters_n', v.length)
        : many('js_letters_n', v.length);
      info.className = PX[f] && wide(v, PX[f]) > MAX[f] ? 'se-over' : 'quiet';
      preview({ f: f, v: v });
    }
    function end(take, dr, dc) {
      if (done) return;
      done = true;
      editing = null;
      cell(t, r, f);
      if (take) setCells([{ row: r, field: f, value: i.value }]);
      if (dr !== undefined) move(at.r + dr, at.c + dc);
      else {
        mark();
        preview();
      }
    }
    editing = end;
    fill(t, [i, info]);
    t.classList.add('open');
    i.focus();
    i.setSelectionRange(i.value.length, i.value.length);
    tell();
    i.addEventListener('input', tell);
    i.addEventListener('keydown', function (e) {
      e.stopPropagation();
      if (e.key === 'Enter') {
        e.preventDefault();
        end(true, e.shiftKey ? -1 : 1, 0);
      } else if (e.key === 'Escape') {
        e.preventDefault();
        end(false, 0, 0);
      } else if (e.key === 'Tab') {
        e.preventDefault();
        end(true, 0, e.shiftKey ? -1 : 1);
      }
    });
    i.addEventListener('blur', function () {
      end(true);
    });
    i.addEventListener('paste', function (e) {
      var x = e.clipboardData.getData('text/plain');
      if (/\t|\r?\n[^\r\n]/.test(x)) {
        e.preventDefault();
        e.stopPropagation();
        end(false);
        paste(x);
      } else e.stopPropagation();
    });
  }
  // A block as a spreadsheet gives it, with its own quoting.
  function block(text) {
    var out = [],
      row = [],
      v = '',
      quoted = false,
      i,
      ch;
    text = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
    for (i = 0; i < text.length; i++) {
      ch = text[i];
      if (quoted) {
        if (ch === '"' && text[i + 1] === '"') {
          v += '"';
          i++;
        } else if (ch === '"') quoted = false;
        else v += ch;
      } else if (ch === '"' && v === '') quoted = true;
      else if (ch === '\t') {
        row.push(v);
        v = '';
      } else if (ch === '\n') {
        row.push(v);
        out.push(row);
        row = [];
        v = '';
      } else v += ch;
    }
    row.push(v);
    out.push(row);
    return out;
  }
  function paste(text) {
    var b = block(text),
      cols = shown(),
      list = [],
      g = range();
    if (b.length === 1 && b[0].length === 1)
      for (var r = g.r1; r <= g.r2; r++)
        for (var c = g.c1; c <= g.c2; c++) list.push({ row: rows[r], field: cols[c], value: b[0][0] });
    else
      b.forEach(function (line, i) {
        line.forEach(function (v, j) {
          if (rows[g.r1 + i] && cols[g.c1 + j]) list.push({ row: rows[g.r1 + i], field: cols[g.c1 + j], value: v });
        });
      });
    setCells(
      list.filter(function (x) {
        return x.field !== 'body';
      })
    );
  }
  $('sheet').addEventListener('mousedown', function (e) {
    var t = e.target.closest('td');
    if (!t || e.target.closest('textarea,button,a')) return;
    if (editing) editing(true);
    var same = Number(t.dataset.r) === at.r && Number(t.dataset.c) === at.c && document.activeElement === t;
    e.preventDefault();
    move(Number(t.dataset.r), Number(t.dataset.c), e.shiftKey);
    if (same && !e.shiftKey) edit();
  });
  $('sheet').addEventListener('dblclick', function (e) {
    var t = e.target.closest('td');
    if (t && !e.target.closest('textarea,button,a')) edit();
  });
  $('sheet').addEventListener('focusin', function (e) {
    var t = e.target.closest('td');
    if (t && e.target === t && (Number(t.dataset.r) !== at.r || Number(t.dataset.c) !== at.c))
      move(Number(t.dataset.r), Number(t.dataset.c), false, false);
  });
  $('sheet').addEventListener('keydown', function (e) {
    if (
      !e.target.closest ||
      !e.target.closest('td') ||
      e.target.tagName === 'TEXTAREA' ||
      e.target.tagName === 'BUTTON'
    )
      return;
    var k = e.key,
      ctrl = e.ctrlKey || e.metaKey,
      keys = {
        ArrowUp: [-1, 0],
        ArrowDown: [1, 0],
        ArrowLeft: [0, -1],
        ArrowRight: [0, 1],
        PageDown: [10, 0],
        PageUp: [-10, 0],
      };
    if (keys[k] && !e.altKey) {
      e.preventDefault();
      move(at.r + keys[k][0], at.c + keys[k][1], e.shiftKey);
    } else if (k === 'Home') {
      e.preventDefault();
      move(ctrl ? 0 : at.r, 0, e.shiftKey);
    } else if (k === 'End') {
      e.preventDefault();
      move(ctrl ? rows.length - 1 : at.r, shown().length - 1, e.shiftKey);
    } else if (k === 'Enter' || k === 'F2') {
      e.preventDefault();
      edit();
    } else if (k === 'Delete' || k === 'Backspace') {
      e.preventDefault();
      var g = range(),
        cols = shown(),
        list = [];
      for (var r = g.r1; r <= g.r2; r++)
        for (var c = g.c1; c <= g.c2; c++)
          if (cols[c] !== 'name' && cols[c] !== 'address' && cols[c] !== 'body')
            list.push({ row: rows[r], field: cols[c], value: '' });
      setCells(list);
    } else if (ctrl && k.toLowerCase() === 'z') {
      e.preventDefault();
      back();
    } else if (ctrl && k.toLowerCase() === 'a') {
      e.preventDefault();
      sel = { r: 0, c: 0 };
      at = { r: rows.length - 1, c: shown().length - 1 };
      mark();
    } else if (!ctrl && !e.altKey && k.length === 1 && k !== ' ') {
      e.preventDefault();
      edit(k);
    } else if (k === 'Escape') {
      sel = null;
      mark();
    }
  });
  function inSheet() {
    var a = document.activeElement;
    return a && a.tagName === 'TD' && $('sheet').contains(a);
  }
  document.addEventListener('copy', function (e) {
    if (!inSheet()) return;
    var g = range(),
      cols = shown(),
      out = [];
    for (var r = g.r1; r <= g.r2; r++) {
      var line = [];
      for (var c = g.c1; c <= g.c2; c++)
        line.push(
          cols[c] === 'body' || !has(rows[r], cols[c]) ? '' : String(value(rows[r], cols[c])).replace(/[\t\n]/g, ' ')
        );
      out.push(line.join('\t'));
    }
    e.clipboardData.setData('text/plain', out.join('\n'));
    e.preventDefault();
  });
  document.addEventListener('paste', function (e) {
    if (!inSheet()) return;
    e.preventDefault();
    paste(e.clipboardData.getData('text/plain'));
  });

  // ---- preview ----
  function preview(now) {
    var r = rows[at.r];
    $('side').hidden = !r || !table;
    if (!r || !table) {
      fill($('previews'), [el('p', word('text_side_none'), 'quiet')]);
      return;
    }
    var v = function (f) {
        return now && now.f === f ? now.v : value(r, f);
      },
      t = r.type === 'manufacturer' ? v('name') : v('meta_title'),
      d = r.type === 'manufacturer' ? '' : v('meta_description'),
      url = S.base.replace(/^https?:\/\//, '').replace(/\/$/, ''),
      address = v('address');
    function box(id, tpx, tmax, dmax) {
      return add(
        el('figure', undefined, 'se-google ' + id),
        el('figcaption', word('text_' + id)),
        add(el('div', undefined, 'u'), el('b', S.name || url), el('span', url + (address ? ' › ' + address : ''))),
        el('div', t ? cut(t, tpx, tmax) : word('js_p_notitle'), 't' + (t ? '' : ' none')),
        el('div', d ? cut(d, 14, dmax) : word('js_p_nodesc'), 'd' + (d ? '' : ' none'))
      );
    }
    fill($('previews'), [
      el('p', r.label, 'se-of'),
      add(
        el('div', undefined, 'se-pair'),
        box('computer', 20, MAX.meta_title, MAX.meta_description),
        box('phone', 18, 640, 680)
      ),
    ]);
  }

  // ---- saving ----
  function bar() {
    var n = count_();
    $('savebar').hidden = !n;
    $('savetext').textContent = n ? many('js_changed_n', n) : '';
  }
  var sure = false;
  $('discard').addEventListener('click', function () {
    if (!sure) {
      sure = Date.now();
      $('discard').textContent = word('js_discard_sure', { n: num(count_()) });
      return;
    }
    if (Date.now() - sure < 500) return;
    sure = false;
    $('discard').textContent = word('js_discard');
    dirty = {};
    steps = [];
    paint();
    bar();
    preview();
  });
  $('discard').addEventListener('blur', function () {
    sure = false;
    $('discard').textContent = word('js_discard');
  });
  function review() {
    var list = Object.keys(dirty).map(function (k) {
      return dirty[k];
    });
    fail($('rerror'), '');
    $('rredirbox').hidden = !list.some(function (d) {
      return d.field === 'address' && d.was !== '';
    });
    fill(
      $('rrows'),
      list.map(function (d, i) {
        var c = el('input'),
          w = el('div'),
          theirs = d.their !== undefined;
        c.type = 'checkbox';
        c.checked = !d.err || d.keep;
        c.disabled = !!d.err && !d.keep;
        c.dataset.i = i;
        c.setAttribute('aria-label', d.row.label + ', ' + word('js_col_' + d.field));
        c.addEventListener('change', label);
        add(
          w,
          el('b', d.row.label),
          el(
            'span',
            word('js_col_' + d.field) +
              ', ' +
              G.about({ type: d.row.type, lang: d.row.lang, store: d.store }, d.field === 'address'),
            'quiet'
          ),
          diff(d.was, d.now)
        );
        if (PX[d.field]) {
          var n = wide(d.now, PX[d.field]);
          if (n > MAX[d.field]) w.append(el('span', word('js_px', { n: num(n), max: num(MAX[d.field]) }), 'se-over'));
        }
        if (d.err) w.append(el('span', d.err, 'se-over'));
        if (theirs && !d.keep)
          w.append(
            add(
              el('div', undefined, 'rs-acts'),
              button(
                word('js_take_theirs'),
                function () {
                  d.row[d.field] = d.their;
                  drop(d);
                  review();
                },
                ''
              ),
              button(
                word('js_keep_mine'),
                function () {
                  d.was = d.their;
                  d.row[d.field] = d.their;
                  d.keep = true;
                  d.err = '';
                  delete d.their;
                  review();
                },
                ''
              )
            )
          );
        return add(el('label', undefined, 'se-prop'), c, w);
      })
    );
    label();
    if (!list.length) {
      $('rdialog').close();
      return;
    }
    if (!$('rdialog').open) $('rdialog').showModal();
    function label() {
      var n = $('rrows').querySelectorAll('input:checked').length;
      $('rsave').textContent = n ? many('js_review_save', n) : word('js_review_none');
      $('rsave').disabled = !n;
    }
  }
  function diff(a, b) {
    return add(
      el('div', undefined, 'se-diff'),
      el('del', a || word('js_empty_text')),
      icon('fa-long-arrow-right'),
      el('ins', b || word('js_empty_text'))
    );
  }
  function drop(d) {
    Object.keys(dirty).forEach(function (k) {
      if (dirty[k] === d) {
        delete dirty[k];
        repaint(k);
      }
    });
    bar();
  }
  $('review').addEventListener('click', function () {
    if (editing) editing(true);
    review();
  });
  var saving = false,
    halt = false;
  $('rcancel').addEventListener('click', function () {
    if (saving) {
      halt = true;
      return;
    }
    $('rdialog').close();
  });
  $('rdialog').addEventListener('cancel', function (e) {
    if (saving) {
      e.preventDefault();
      halt = true;
    }
  });
  $('rdialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      if (saving) return;
      var list = Object.keys(dirty).map(function (k) {
          return dirty[k];
        }),
        todo = Array.prototype.map.call($('rrows').querySelectorAll('input:checked'), function (c) {
          return list[Number(c.dataset.i)];
        }),
        batch = hex(8),
        all = todo.length,
        sum = { changed: 0, skipped: 0, failed: 0, redirects: 0 };
      if (!all) return;
      saving = true;
      halt = false;
      $('rsave').disabled = true;
      $('rcancel').textContent = word('button_stop');
      fail($('rerror'), '');
      (function next(from) {
        var some = todo.slice(from, from + 40);
        if (!some.length || halt) {
          end('');
          return;
        }
        $('rsave').textContent = word('js_saving', {
          done: num(from),
          all: num(all),
          share: Math.round((from / all) * 100),
        });
        ask('save', {
          batch: batch,
          redirect: $('rredir').checked,
          rows: some.map(function (d) {
            return {
              type: d.row.type,
              id: d.row.id,
              lang: d.row.lang,
              store: d.store,
              field: d.field,
              was: d.was,
              now: d.now,
            };
          }),
        }).then(function (a) {
          if (a.error) {
            end(a.error);
            return;
          }
          a.rows.forEach(function (x, i) {
            var d = some[i];
            if (x.r === 'changed' || x.r === 'same') {
              d.row[d.field] = d.now;
              drop(d);
            } else {
              d.err = why(x.r, x.more);
              d.keep = false;
              if (x.r === 'stale') d.their = x.more;
              Object.keys(dirty).forEach(function (k) {
                if (dirty[k] === d) repaint(k);
              });
            }
          });
          ['changed', 'skipped', 'failed', 'redirects'].forEach(function (n) {
            sum[n] += a[n];
          });
          next(from + 40);
        });
      })(0);
      function end(error) {
        var left = all - sum.changed - sum.skipped - sum.failed;
        saving = false;
        $('rcancel').textContent = word('button_cancel');
        steps = [];
        G.last = null;
        bar();
        if (error) {
          if (!sum.changed) {
            review();
            fail($('rerror'), error);
            return;
          }
        }
        $('rdialog').close();
        told(
          [
            many('js_saved_n', sum.changed),
            sum.skipped ? word('js_saved_skipped', { n: num(sum.skipped) }) : '',
            sum.failed ? word('js_saved_failed', { n: num(sum.failed) }) : '',
            sum.redirects ? many('js_saved_redirects', sum.redirects) : '',
            left ? word('js_saved_left', { n: num(left) }) : '',
            error,
          ]
            .filter(Boolean)
            .join(' '),
          sum.failed || left ? 'warn' : 'good',
          sum.changed ? batch : '',
          function () {
            load(page);
            changes();
          }
        );
        changes();
      }
    });

  // ---- headings and pictures of one description ----
  var bodyNow = null;
  function parts(r) {
    $('bname').textContent = word('js_body_title', { name: r.label });
    fail($('berror'), '');
    fill($('brows'), K.bones(3));
    $('bsave').disabled = true;
    $('bdialog').showModal();
    ask('body', { type: r.type, id: r.id, lang: r.lang }).then(function (a) {
      if (a.error) {
        fill($('brows'), []);
        fail($('berror'), a.error);
        return;
      }
      bodyNow = { r: r, mark: a.mark, rows: a.rows };
      var may = S.may[r.type] && !S.reading;
      $('bsave').disabled = !may || !a.rows.length;
      if (!a.readable) fail($('berror'), word('error_letters'));
      fill(
        $('brows'),
        a.rows.length
          ? a.rows.map(function (p, i) {
              var t = el('input'),
                w = el('div');
              t.value = p.text;
              t.maxLength = 300;
              t.dataset.i = i;
              t.disabled = !may || (p.kind === 'heading' && !p.simple);
              t.setAttribute('aria-label', p.kind === 'heading' ? word('js_body_heading') + ' ' + p.level : p.src);
              if (p.kind === 'heading') {
                var s = el('select');
                s.dataset.l = i;
                s.disabled = !may;
                s.setAttribute('aria-label', word('js_body_heading'));
                K.options(
                  s,
                  [1, 2, 3, 4, 5, 6].map(function (l) {
                    return [String(l), 'H' + l];
                  }),
                  String(p.level)
                );
                add(w, add(el('div', undefined, 'se-hrow'), s, t));
                if (!p.simple) w.append(el('small', word('js_body_complex'), 'quiet'));
                if (p.level === 1) w.append(el('span', G.part('js_c_h_many', 0), 'se-over'));
              } else {
                var m = el('img', undefined, 'rs-pic');
                m.alt = '';
                m.loading = 'lazy';
                m.src =
                  /^(https?:)?\/\//.test(p.src) || p.src.indexOf('data:image/') === 0
                    ? p.src
                    : S.base + p.src.replace(/^\/+/, '');
                add(w, add(el('div', undefined, 'se-hrow'), m, t), el('small', p.src.slice(0, 120), 'quiet'));
              }
              return add(el('div', undefined, 'se-prop'), w);
            })
          : [empty(word('js_body_empty'), '', 'fa-align-left')]
      );
    });
  }
  // Esc or Cancel with something typed asks once.
  function guarded(dialog, cancel, error, changed) {
    var sure = false;
    function ask_(e) {
      if (sure || !changed()) {
        sure = false;
        return false;
      }
      e.preventDefault();
      sure = true;
      fail($(error), word('js_leave_dialog'));
      setTimeout(function () {
        sure = false;
      }, 6000);
      return true;
    }
    $(cancel).addEventListener('click', function (e) {
      if (!ask_(e)) $(dialog).close();
    });
    $(dialog).addEventListener('cancel', ask_);
  }
  guarded('bdialog', 'bcancel', 'berror', function () {
    return (
      bodyNow &&
      Array.prototype.some.call($('brows').querySelectorAll('input,select'), function (x) {
        var p = bodyNow.rows[x.dataset.i === undefined ? x.dataset.l : x.dataset.i];
        return p && x.value !== String(x.dataset.i === undefined ? p.level : p.text);
      })
    );
  });
  $('bdialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      if ($('bsave').disabled) return;
      var c = {};
      bodyNow.rows.forEach(function (p, i) {
        var t = $('brows').querySelector('[data-i="' + i + '"]'),
          l = $('brows').querySelector('[data-l="' + i + '"]'),
          x = {};
        if (!t.disabled && t.value !== p.text) x.text = t.value;
        if (l && Number(l.value) !== p.level) x.level = Number(l.value);
        if (Object.keys(x).length) c[i] = x;
      });
      if (!Object.keys(c).length) {
        $('bdialog').close();
        return;
      }
      $('bsave').disabled = true;
      ask('bodySave', {
        type: bodyNow.r.type,
        id: bodyNow.r.id,
        lang: bodyNow.r.lang,
        mark: bodyNow.mark,
        changes: c,
      }).then(function (a) {
        $('bsave').disabled = false;
        if (a.error) {
          fail($('berror'), a.error);
          return;
        }
        $('bdialog').close();
        G.last = null;
        told(word('js_body_saved'), 'good', a.changed ? a.batch : '', function () {
          load(page);
          changes();
        });
        load(page);
        changes();
      });
    });

  // ---- texts and addresses for many pages ----
  var P = { field: '', rows: [], after: '', count: 0, busy: false, halt: false, batch: '', scope: {} },
    pwait;
  var TOKENS = ['name', 'category', 'brand', 'model', 'price', 'store', 'text'];
  function pattern(field, scope) {
    P = { field: field, rows: [], after: '', count: 0, busy: false, halt: false, batch: hex(8), scope: scope || {} };
    $('pname').textContent = word(
      { meta_title: 'js_pattern_title', meta_description: 'js_pattern_desc', address: 'js_pattern_address' }[field]
    );
    $('pfields').hidden = field === 'address';
    $('pletters').hidden = field !== 'address';
    $('ppattern').value =
      field === 'meta_title' ? lasting('ptitle') || '{name} | {store}' : lasting('pdesc') || '{text}';
    $('pagain').checked = false;
    fail($('perror'), '');
    $('prun').hidden = true;
    fill(
      $('ptokens'),
      TOKENS.filter(function (t) {
        return field === 'meta_description' || t !== 'text';
      }).map(function (t) {
        var b = button(
          '{' + t + '}',
          function () {
            var i = $('ppattern'),
              s = i.selectionStart || 0;
            i.setRangeText('{' + t + '}', s, i.selectionEnd || s, 'end');
            i.focus();
            propose();
          },
          'se-chip'
        );
        b.setAttribute('aria-label', word('js_token', { name: t }));
        return b;
      })
    );
    $('pdialog').showModal();
    propose();
  }
  G.pattern = pattern;
  function request(more) {
    return Object.assign(
      {
        field: P.field,
        pattern: $('ppattern').value,
        again: $('pagain').checked,
        keep: $('pkeep').value === '1',
        types: P.scope.types || ($('stype').value && P.field !== 'address' ? [$('stype').value] : []),
        lang: P.field === 'address' ? 0 : Number($('slang').value),
        store: P.scope.store === undefined ? -1 : P.scope.store,
      },
      more
    );
  }
  function propose() {
    var mine = P;
    fail($('perror'), '');
    $('phelp').textContent = word($('ppattern').value.indexOf('{price}') >= 0 ? 'help_price' : 'help_pattern');
    fill($('prows'), K.bones(4));
    $('psome').disabled = $('pall').disabled = true;
    $('psome').hidden = $('pall').hidden = true;
    $('pcount').textContent = '';
    ask('propose', request({ after: '' })).then(function (a) {
      if (mine !== P) return;
      if (a.error) {
        fill($('prows'), []);
        fail($('perror'), a.error);
        return;
      }
      P.rows = a.rows;
      P.count = a.count;
      $('pcount').textContent =
        many($('pagain').checked && P.field !== 'address' ? 'js_props_again' : 'js_props_n', a.count) +
        (!a.rows.length
          ? ''
          : a.done && a.count > a.rows.length
            ? '. ' + many('js_props_not', a.count - a.rows.length)
            : !a.done
              ? '. ' + word('js_props_first', { n: num(a.rows.length) })
              : '');
      P.done = a.done;
      fill(
        $('prows'),
        a.rows.length
          ? a.rows.map(function (r, i) {
              var c = el('input'),
                t = el('input'),
                w = el('div'),
                m = el('span', undefined, 'se-mslot');
              c.type = 'checkbox';
              c.checked = true;
              c.dataset.i = i;
              c.setAttribute('aria-label', r.name);
              t.value = r.text;
              t.dataset.t = i;
              t.maxLength = 200;
              t.setAttribute('aria-label', r.name);
              function tell() {
                if (PX[P.field]) fill(m, [meter(P.field, t.value)]);
              }
              t.addEventListener('input', tell);
              c.addEventListener('change', label);
              tell();
              add(
                w,
                add(
                  el('div', undefined, 'se-ph'),
                  el('b', r.name),
                  el('span', G.about(r, P.field === 'address'), 'quiet')
                ),
                t,
                m
              );
              if (r.old) w.append(el('small', word('js_a_old', { address: r.old }), 'quiet'));
              return add(el('div', undefined, 'se-prop'), c, w);
            })
          : [empty(word('js_props_none'), '', 'fa-check')]
      );
      label();
    });
    function label() {
      var n = $('prows').querySelectorAll('input[data-i]:checked').length,
        may = S.canChange && !S.reading;
      $('psome').hidden = !P.rows.length || !may;
      $('pall').hidden = P.done || !P.rows.length || !may;
      $('psome').textContent = many('js_props_take', n);
      $('psome').disabled = !n;
      $('pall').textContent = word('js_props_all', { n: num(P.count) });
      $('pall').disabled = false;
    }
  }
  ['ppattern', 'pagain', 'pkeep'].forEach(function (x) {
    $(x).addEventListener('input', function () {
      if (x === 'ppattern') lasting(P.field === 'meta_title' ? 'ptitle' : 'pdesc', $('ppattern').value);
      clearTimeout(pwait);
      pwait = setTimeout(propose, 400);
    });
  });
  $('pcancel').addEventListener('click', function () {
    if (P.busy) {
      P.halt = true;
      return;
    }
    $('pdialog').close();
  });
  $('pdialog').addEventListener('cancel', function (e) {
    if (P.busy) {
      e.preventDefault();
      P.halt = true;
    }
  });
  $('pstop').addEventListener('click', function () {
    P.halt = true;
  });
  function pending(on, done, all) {
    P.busy = on;
    ['psome', 'pall', 'ppattern', 'pagain', 'pkeep'].forEach(function (x) {
      $(x).disabled = on;
    });
    $('pcancel').hidden = on;
    $('prun').hidden = !on;
    if (on) {
      var share = Math.min(99, Math.round((done / Math.max(1, all)) * 100));
      $('pruntext').textContent = word('js_saving', { done: num(done), all: num(all), share: share });
      G.progress($('pbar'), share);
    }
  }
  function filled(sum, error) {
    pending(false);
    G.last = null;
    if (error && !sum.changed) {
      fail($('perror'), error);
      return;
    }
    $('pdialog').close();
    told(
      [
        word('js_props_saved', { n: num(sum.changed) }),
        sum.failed ? word('js_saved_failed', { n: num(sum.failed) }) : '',
        error,
      ]
        .filter(Boolean)
        .join(' '),
      error ? 'warn' : 'good',
      sum.changed ? P.batch : '',
      after
    );
    after();
    function after() {
      if (P.field === 'address') addresses(what);
      else {
        load(page);
        changes();
      }
    }
  }
  $('pdialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      if (P.busy) return;
      var todo = P.rows
        .map(function (r, i) {
          return {
            r: r,
            c: $('prows').querySelector('[data-i="' + i + '"]'),
            t: $('prows').querySelector('[data-t="' + i + '"]'),
          };
        })
        .filter(function (x) {
          return x.c.checked;
        })
        .map(function (x) {
          return {
            type: x.r.type,
            id: x.r.id,
            lang: x.r.lang,
            store: x.r.store,
            old: x.r.old,
            text: x.t.value,
            edited: x.t.value !== x.r.text,
          };
        });
      pending(true, 0, todo.length);
      ask('fillIn', { field: P.field, batch: P.batch, rows: todo }).then(function (a) {
        if (a.error) {
          filled({ changed: 0 }, a.error);
          return;
        }
        var bad = a.rows.filter(function (x) {
          return x.r !== 'changed' && x.r !== 'same';
        })[0];
        filled(a, bad ? why(bad.r, bad.more) : '');
      });
    });
  $('pall').addEventListener('click', function () {
    var sum = { changed: 0, failed: 0 },
      all = P.count;
    pending(true, 0, all);
    (function next(after, seen) {
      ask('propose', request({ after: after, take: 1, batch: P.batch })).then(function (a) {
        if (a.error) {
          filled(sum, a.error);
          return;
        }
        sum.changed += a.changed;
        sum.failed += a.failed;
        pending(true, sum.changed, all);
        if (a.done || P.halt || !a.after || seen > 5000) {
          filled(sum, P.halt && !a.done ? word('js_stopped_fill') : '');
          return;
        }
        next(a.after, seen + 1);
      });
    })('', 0);
  });

  // ---- what was changed ----
  var cpage = 0;
  function changes(more) {
    cpage = more ? cpage + 1 : 0;
    ask('changes', { page: cpage }).then(function (a) {
      if (a.error) {
        fill($('changes'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      var made = a.rows.map(function (c) {
          var all = Number(c.undone) >= Number(c.n),
            w = [
              word('js_field_' + c.field) +
                (Number(c.n) > 1 ? ', ' + word('js_change_n', { n: num(c.n), things: num(c.things) }) : '') +
                (c.how === 'pattern' ? ', ' + word('js_change_pattern') : ''),
              word('js_by', { date: c.made.slice(0, 16), name: c.username || '' }),
            ];
          if (c.field !== 'body') w.push(diff(c.before_text, c.after_text));
          return G.line(
            '',
            c.name || word('js_field_' + c.field),
            w,
            all
              ? el('span', word('js_was_undone'), 'rs-state info')
              : S.canChange
                ? button(
                    word('js_undo'),
                    function (e) {
                      e.currentTarget.disabled = true;
                      undo(c.batch, function () {
                        load(page);
                        changes();
                      });
                    },
                    '',
                    'fa-undo'
                  )
                : ''
          );
        }),
        old = $('changes').querySelector('.se-more'),
        ul = more ? $('changes').querySelector('ul') : null;
      if (old) old.remove();
      if (ul) add.apply(null, [ul].concat(made));
      else G.list($('changes'), made, empty(word('js_changes_none'), word('js_changes_none_text'), 'fa-history'));
      if ((cpage + 1) * 20 < a.count)
        $('changes').append(
          add(
            el('div', undefined, 'rs-acts se-more'),
            button(word('js_more'), function () {
              changes(true);
            })
          )
        );
    });
  }
  G.tabs.texts = function (code) {
    // One product, asked for by its name in another place.
    if (code.charAt(0) === '~') {
      var name = '';
      try {
        name = decodeURIComponent(code.slice(1));
      } catch (e) {
        /* not a name */
      }
      $('stype').value = 'product';
      $('slang').value = '0';
      chosenCode = '';
      lasting('sstate', 'all');
      stateOptions();
      $('sstate').value = 'all';
      K.syncMenus();
      $('sfind').value = name;
      load(0);
      changes();
      return;
    }
    if (code && (S.checks[code] || states.indexOf(code) >= 0)) {
      if (states.indexOf(code) >= 0) {
        chosenCode = '';
        lasting('sstate', code);
      } else chosenCode = code;
      $('sfind').value = '';
    }
    stateOptions();
    load(0);
    changes();
  };

  // ---- addresses ----
  var AREAS = ['all', 'x_none', 'x_same', 'x_bad', 'x_moved', 'x_gone', 'x_odd', 'redirects'],
    what = 'all',
    apage = 0;
  K.options(
    $('astore'),
    [['-1', word('js_stores_all')]].concat(
      Object.keys(S.stores).map(function (s) {
        return [s, S.stores[s]];
      })
    ),
    '-1'
  );
  $('astorebox').hidden = !G.manyStores;
  $('astore').addEventListener('change', function () {
    addresses(what);
  });
  var await_;
  $('afind').addEventListener('input', function () {
    clearTimeout(await_);
    await_ = setTimeout(function () {
      addresses(what);
    }, 300);
  });
  function addresses(w, more) {
    what = AREAS.indexOf(w) >= 0 ? w : 'all';
    apage = more ? apage + 1 : 0;
    $('astorebox').hidden = !G.manyStores || what !== 'all';
    fill(
      $('anotice'),
      S.friendly
        ? []
        : [
            add(
              el('div', undefined, 'rs-card se-notice'),
              K.mark('warn', word('js_a_friendly')),
              S.settings ? G.link(word('js_o_settings'), S.settings, '', 'fa-external-link', true) : ''
            ),
          ]
    );
    if (!more) fill($('arows'), K.bones(5));
    var mine = what,
      req =
        what === 'all'
          ? ['addresses', { store: Number($('astore').value), find: $('afind').value, page: apage }]
          : what === 'redirects'
            ? ['redirects', { find: $('afind').value, page: apage }]
            : ['items', { code: what, what: 'now', find: $('afind').value, page: apage }];
    (G.last ? Promise.resolve(G.last) : ask('overview')).then(function (o) {
      if (!o.error) G.last = o;
      heads();
    });
    ask(req[0], req[1]).then(function (a) {
      if (mine !== what) return;
      if (a.error) {
        fill($('arows'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      $('acount').textContent =
        what === 'redirects'
          ? many('js_a_hits', a.hits)
          : word('js_rows_of', {
              from: num(a.count ? apage * 50 + 1 : 0),
              to: num(apage * 50 + a.rows.length),
              n: num(a.count),
            });
      $('acount').hidden = !a.count;
      tools(a.count);
      var made = a.rows.map(what === 'redirects' ? redirect : addressRow),
        old = $('arows').querySelector('.se-more'),
        ul = more ? $('arows').querySelector('ul') : null;
      if (old) old.remove();
      if (ul) add.apply(null, [ul].concat(made));
      else
        G.list(
          $('arows'),
          made,
          $('afind').value
            ? noHits()
            : what === 'redirects'
              ? empty(word('js_a_none_redirects'), word('js_a_none_redirects_text'), 'fa-share')
              : empty(
                  word('js_nothing_here'),
                  what === 'all' ? word('js_nothing_addresses') : '',
                  what === 'all' ? 'fa-link' : 'fa-check'
                )
        );
      G.pictured($('arows'));
      if ((apage + 1) * 50 < a.count)
        $('arows').append(
          add(
            el('div', undefined, 'rs-acts se-more'),
            button(word('js_more'), function () {
              addresses(what, true);
            })
          )
        );
    });
  }
  function noHits() {
    var e = empty(word('js_no_hits'), '', 'fa-search');
    e.append(
      add(
        el('div', undefined, 'rs-acts se-more'),
        button(word('js_clear'), function () {
          $('afind').value = '';
          addresses(what);
        })
      )
    );
    return e;
  }
  function heads() {
    var by = {};
    if (G.last)
      G.last.findings.concat(G.last.fine, G.last.quiet).forEach(function (f) {
        by[f.code] = f.n;
      });
    G.seg(
      $('awhat'),
      AREAS.filter(function (x) {
        return x === 'all' || x === 'redirects' || by[x] || x === what || x === 'x_none';
      }).map(function (x) {
        return [x, word('js_a_' + x) + (by[x] ? ' ' + num(by[x]) : '')];
      }),
      what,
      function (x) {
        location.hash = '#addresses/' + x;
      }
    );
  }
  function tools(n) {
    var acts = [],
      may = S.canChange && !S.reading;
    if (may && n && what === 'x_none')
      acts.push(
        button(
          word('js_fill_addresses'),
          function () {
            pattern('address');
          },
          'main',
          'fa-magic'
        )
      );
    if (may && n && what === 'x_moved')
      acts.push(
        button(
          word('js_a_moved_all', { n: num(n) }),
          function (e) {
            e.currentTarget.disabled = true;
            bulk('moved', n, 0);
          },
          'main',
          'fa-share'
        )
      );
    if (may && n && what === 'x_gone')
      acts.push(
        G.twice(
          word('js_a_forget_all', { n: num(n) }),
          word('js_a_delete_sure'),
          function () {
            bulk('forget', n, 0, hex(8));
          },
          '',
          'fa-trash-o'
        )
      );
    fill($('aacts'), acts);
  }
  // In portions of a hundred, until a portion finds nothing more to do.
  function bulk(action, n, done, batch) {
    ask(action, { batch: batch }).then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      done += a.changed;
      if (a.changed && done < n) {
        say(word('js_saving', { done: num(done), all: num(n), share: Math.round((done / n) * 100) }), 'info');
        bulk(action, n, done, batch);
        return;
      }
      G.last = null;
      addresses(what);
      if (action === 'moved') say(many('js_a_moved_done', done));
      else
        told(word('js_a_deleted'), 'good', done ? batch : '', function () {
          addresses(what);
        });
    });
  }
  function addressRow(r) {
    var href = G.editOf(r),
      gone = what === 'x_gone',
      name = r.name || word('js_type_' + r.type) + ' ' + r.id,
      title = href && !gone ? el('a', name, 'se-name') : el('b', name),
      end = el('div', undefined, 'rs-acts'),
      may = S.may[r.type] && !S.reading,
      notes = [],
      k = what === 'all' ? r.keyword : r.note;
    if (href && !gone) {
      title.href = href;
      title.target = '_blank';
      title.rel = 'noopener';
    }
    if (k) notes.push(el('div', what === 'x_moved' ? word('js_a_old', { address: '/' + k }) : '/' + k, 'se-path'));
    notes.push(G.about(r, true) + (Number(r.off) ? ', ' + word('js_off') : ''));
    if (gone) {
      if (may)
        end.append(
          G.twice(
            word('js_a_delete'),
            word('js_a_delete_sure'),
            function () {
              var b = hex(8);
              ask('forget', { mark: r.mark, batch: b }).then(function (a) {
                if (a.error) {
                  say(a.error, 'bad');
                  return;
                }
                G.last = null;
                addresses(what);
                told(word('js_a_deleted'), 'good', a.changed ? b : '', function () {
                  addresses(what);
                });
              });
            },
            '',
            'fa-trash-o'
          )
        );
    } else if (r.type !== 'other') {
      if (what === 'x_moved' && may)
        end.append(
          button(
            word('js_redirect_one'),
            function (e) {
              e.currentTarget.disabled = true;
              ask('moved', { mark: r.mark }).then(function (a) {
                if (a.error) {
                  say(a.error, 'bad');
                  return;
                }
                G.last = null;
                addresses(what);
                say(many('js_a_moved_done', a.changed));
              });
            },
            '',
            'fa-share'
          )
        );
      else if (may) {
        if (what === 'all')
          end.append(
            button(
              word('js_a_add'),
              function () {
                oldAddress(r);
              },
              'bare',
              'fa-share'
            )
          );
        end.append(
          button(
            word(k ? 'js_a_change' : 'js_a_give'),
            function () {
              change(r, k || '');
            },
            '',
            'fa-pencil'
          )
        );
      }
    }
    var li = G.line(
      r.type === 'product' && !gone ? G.pic(r.id) : el('span', undefined, 'se-shot se-noshot'),
      title,
      notes,
      end
    );
    li.classList.add('se-two');
    return li;
  }
  function redirect(r) {
    var end = el('div', undefined, 'rs-acts'),
      ok = r.now !== '' && r.now !== null;
    if (S.may[r.type])
      end.append(
        G.twice(
          word('js_a_delete'),
          word('js_a_delete_sure'),
          function () {
            ask('redirectRemove', { id: r.rid }).then(function (a) {
              if (a.error) {
                say(a.error, 'bad');
                return;
              }
              say(word('js_a_deleted'));
              G.last = null;
              addresses(what);
            });
          },
          'bare',
          'fa-trash-o'
        )
      );
    return G.line(
      ok ? 'good' : 'warn',
      add(el('span', undefined, 'se-path'), el('b', '/' + r.path)),
      [
        (ok ? word('js_a_goes', { address: '/' + r.now }) : word('js_a_dead')) + (r.name ? ', ' + r.name : ''),
        [many('js_a_hits', r.n), r.last ? K.when(r.last) : '', G.manyStores ? S.stores[r.store] || '' : '']
          .filter(Boolean)
          .join(', '),
      ],
      end
    );
  }
  var changing = null;
  function change(r, now) {
    changing = { r: r, now: now };
    $('aname').textContent = word('js_a_title', { name: r.name || '' });
    $('anow').textContent =
      (now ? word('js_a_now', { address: '/' + now }) : word('js_a_now_none')) + '. ' + G.about(r, true);
    $('anew').value = now;
    fail($('aerror'), '');
    $('aredirbox').hidden = !now;
    $('aredir').checked = true;
    $('asave').disabled = false;
    $('adialog').showModal();
    $('anew').select();
  }
  guarded('adialog', 'acancel', 'aerror', function () {
    return changing && $('anew').value.trim() !== changing.now;
  });
  $('adialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      if ($('asave').disabled) return;
      var c = changing,
        batch = hex(8);
      $('asave').disabled = true;
      ask('save', {
        batch: batch,
        redirect: $('aredir').checked,
        rows: [
          {
            type: c.r.type,
            id: c.r.id,
            lang: c.r.lang,
            store: c.r.store,
            field: 'address',
            was: c.now,
            now: $('anew').value.trim().replace(/^\/+/, ''),
          },
        ],
      }).then(function (a) {
        $('asave').disabled = false;
        if (a.error) {
          fail($('aerror'), a.error);
          return;
        }
        var x = a.rows[0];
        if (x.r !== 'changed' && x.r !== 'same') {
          fail($('aerror'), why(x.r, x.more));
          $('anew').focus();
          return;
        }
        $('adialog').close();
        G.last = null;
        addresses(what);
        if (x.r === 'changed')
          told(
            word(
              {
                added: 'js_a_saved_redirect',
                live: 'js_a_saved_live',
                watch: 'js_a_saved_watch',
                log: 'js_a_saved_watch',
              }[x.more] || 'js_a_saved'
            ),
            'good',
            batch,
            function () {
              addresses(what);
            }
          );
      });
    });
  var leading = null;
  function oldAddress(r) {
    leading = r;
    $('oname').textContent = word('js_a_add_title', { name: r.name || '' });
    $('opath').value = '';
    fail($('oerror'), '');
    $('odialog').showModal();
  }
  guarded('odialog', 'ocancel', 'oerror', function () {
    return $('opath').value.trim() !== '';
  });
  $('odialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      if ($('osave').disabled) return;
      $('osave').disabled = true;
      ask('redirectAdd', {
        path: $('opath').value,
        type: leading.type,
        id: leading.id,
        lang: leading.lang,
        store: leading.store,
      }).then(function (a) {
        $('osave').disabled = false;
        if (a.error) {
          fail($('oerror'), a.error);
          return;
        }
        $('odialog').close();
        say(word('js_a_added'));
        G.last = null;
        addresses(what);
      });
    });
  G.tabs.addresses = function (code) {
    if (AREAS.indexOf(code) >= 0 && code !== what) $('afind').value = '';
    addresses(code || 'all');
  };
});
