// WebGuard Sales & Profit. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wgrs-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    T = S.text,
    current = null,
    columns = [],
    conditions = [],
    turn = 0,
    root = document.getElementById('wgrs');
  function $(id) {
    return document.getElementById('wgrs-' + id);
  }
  function el(tag, text, cls) {
    var e = document.createElement(tag);
    if (text !== undefined) e.textContent = text;
    if (cls) e.className = cls;
    return e;
  }
  function add(node) {
    node.append.apply(node, Array.prototype.slice.call(arguments, 1));
    return node;
  }
  function fill(node, list) {
    node.replaceChildren.apply(node, list);
  }
  function icon(name) {
    var i = el('i', undefined, 'fa ' + name);
    i.setAttribute('aria-hidden', 'true');
    return i;
  }
  function word(key, values) {
    return String(T[key] === undefined ? key : T[key]).replace(/\{(\w+)\}/g, function (all, name) {
      return values && values[name] !== undefined
        ? /^\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?$/.test(values[name])
          ? atTime(values[name])
          : values[name]
        : all;
    });
  }
  function button(text, action, cls, pic) {
    var b = el('button', undefined, 'btn2' + (cls ? ' ' + cls : ''));
    b.type = 'button';
    if (pic) b.append(icon(pic));
    b.append(el('span', text));
    b.addEventListener('click', action);
    return b;
  }
  var KIND = {
    good: 'fa-check-circle',
    warn: 'fa-exclamation-triangle',
    bad: 'fa-times-circle',
    info: 'fa-info-circle',
  };
  function mark(kind, text) {
    return add(el('span', undefined, 'rs-mark ' + kind), icon(KIND[kind]), text);
  }
  // A message stays in sight until it is closed or the page moves on.
  function say(text, kind) {
    var box = $('message'),
      x;
    if (!text) {
      fill(box, []);
      return;
    }
    x = el('button', undefined, 'rs-x');
    x.type = 'button';
    x.setAttribute('aria-label', T.js_close || 'Close');
    x.append(icon('fa-times'));
    x.addEventListener('click', function () {
      say('');
    });
    var line = add(el('div', undefined, 'rs-say'), mark(kind || 'good', text));
    fill(box, [line]);
    // After what else is put there, such as Undo.
    Promise.resolve().then(function () {
      line.append(x);
    });
  }
  // The one mark for what is not known for sure: the words, then the reason.
  function could(reason) {
    var box = add(el('div', undefined, 'rs-could'), el('span', word('js_could'), 'rs-state'));
    if (reason) box.append(el('span', reason, 'quiet'));
    return box;
  }
  // The admin has a base address, so an address that is only #something would lead to another page.
  function href(to) {
    return to.charAt(0) === '#' ? location.pathname + location.search + to : to;
  }
  // A time as the server keeps it, "2026-11-30 09:25:00", in one form: Nov 30, 09:25. Another year is named.
  function atTime(t) {
    var p = /^(\d{4})-(\d\d)-(\d\d)(?:[ T](\d\d:\d\d))?/.exec(String(t));
    if (!p) return String(t);
    var d = new Date(+p[1], p[2] - 1, +p[3]).toLocaleDateString(
      document.documentElement.lang || 'en',
      +p[1] === new Date().getFullYear()
        ? { month: 'short', day: 'numeric' }
        : { year: 'numeric', month: 'short', day: 'numeric' }
    );
    return d + (p[4] ? ', ' + p[4] : '');
  }
  function empty(title, text, pic) {
    return add(el('div', undefined, 'rs-empty'), icon(pic || 'fa-inbox'), el('h2', title), el('p', text || ''));
  }
  function options(select, list, value) {
    fill(
      select,
      list.map(function (o) {
        var e = el('option', o[1]);
        e.value = o[0];
        return e;
      })
    );
    if (value !== undefined) select.value = value;
    if (select.selectedIndex < 0) select.selectedIndex = 0;
  }
  function ask(action, data) {
    var controller = typeof AbortController === 'function' ? new AbortController() : null,
      timer = controller ? setTimeout(function () { controller.abort(); }, 30000) : null;
    return fetch(S.urls[action], {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data || {}),
      signal: controller ? controller.signal : undefined,
    })
      .then(function (r) {
        if (!r.ok) throw new Error();
        return r.json();
      })
      .catch(function () {
        return { error: word('js_failed') };
      })
      .finally(function () { if (timer) clearTimeout(timer); });
  }
  function short(n, money) {
    var a = Math.abs(n),
      t =
        a >= 999500
          ? +(a / 1e6).toFixed(1) + 'M'
          : a >= 1e4
            ? +(a / 1e3).toFixed(0) + 'K'
            : a >= 999.5
              ? +(a / 1e3).toFixed(1) + 'K'
              : String(+a.toFixed(a < 10 ? 2 : 0)),
      sign = n < 0 && t !== '0' ? '-' : '';
    return sign + (money ? S.symbol[0] + t + S.symbol[1] : t);
  }

  // ---- charts: one series, one color, the table is always there too ----
  function svg(tag, attrs, text) {
    var e = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs).forEach(function (k) {
      e.setAttribute(k, attrs[k]);
    });
    if (text !== undefined) e.textContent = text;
    return e;
  }
  function niceMax(v) {
    if (v <= 0) return 1;
    var p = Math.pow(10, Math.floor(Math.log10(v))),
      n = v / p;
    return (
      (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 3 ? 3 : n <= 4 ? 4 : n <= 5 ? 5 : n <= 6 ? 6 : n <= 8 ? 8 : 10) *
      p
    );
  }
  // Whole numbers are counted in whole steps.
  function wholeMax(v) {
    return v <= 1 ? 1 : v <= 2 ? 2 : Math.ceil(v);
  }
  function wholeSteps(max) {
    var k = max <= 6 ? max : max % 5 === 0 ? 5 : max % 4 === 0 ? 4 : max % 3 === 0 ? 3 : 2,
      out = [];
    for (var i = 0; i <= k; i++) out.push(i / k);
    return out;
  }
  // Where the lines behind a chart stand, so that they carry round numbers.
  function steps(max) {
    var n = +(max / Math.pow(10, Math.floor(Math.log10(max) + 1e-9))).toFixed(2),
      k = n === 3 || n === 6 ? 3 : n === 2.5 || n === 5 || n === 1 ? 5 : 4,
      out = [];
    for (var i = 0; i <= k; i++) out.push(i / k);
    return out;
  }
  // points: {label, value, text}. Columns up to 24 points, a line above that or when asked for. A value of null is a gap.
  function timeChart(box, points, money, name, compare, line) {
    var chart = el('div', undefined, 'rs-chart'),
      tip = el('div', undefined, 'rs-tip'),
      last = 0;
    tip.hidden = true;
    fill(box, [chart, asTable(points, name)]);
    function draw() {
      var W = chart.clientWidth;
      if (!W || W === last) return;
      last = W;
      var H = compare && W > 500 ? 310 : 230,
        L = 52,
        B = 26,
        t = 10,
        w = W - L - 4,
        h = H - B - t,
        whole =
          !money &&
          points.every(function (p) {
            return (p.value === null || p.value % 1 === 0) && (!compare || p.before === null || p.before % 1 === 0);
          }),
        max = niceMax(
          Math.max.apply(
            null,
            [0].concat(
              points.map(function (p) {
                return Math.max(p.value, compare ? p.before : 0);
              })
            )
          )
        ),
        n = points.length,
        asBars = !compare && !line && n <= 24,
        step = w / n;
      if (whole) max = wholeMax(max);
      var x = function (i) {
          return L + step * (i + 0.5);
        },
        y = function (v) {
          return t + h - (Math.max(0, v) / max) * h;
        },
        g = svg('svg', { viewBox: '0 0 ' + W + ' ' + H, height: H, role: 'img', 'aria-label': name });
      (whole ? wholeSteps(max) : steps(max)).forEach(function (f) {
        g.append(svg('line', { x1: L, x2: W - 4, y1: y(max * f), y2: y(max * f), class: f ? 'grid' : 'base' }));
        g.append(svg('text', { x: L - 8, y: y(max * f) + 4, 'text-anchor': 'end' }, short(max * f, money)));
      });
      var every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(w / 92))));
      points.forEach(function (p, i) {
        if (i % every === 0) g.append(svg('text', { x: x(i), y: H - 6, 'text-anchor': 'middle' }, p.label));
      });
      var bars = [],
        hair,
        dot;
      // A line is broken where nothing is known, and a point alone is a dot.
      function path(key) {
        var d = '',
          pen = false;
        points.forEach(function (p, i) {
          if (p[key] === null) {
            pen = false;
            return;
          }
          d += (pen ? 'L' : 'M') + x(i) + ' ' + y(p[key]);
          pen = true;
        });
        return d;
      }
      function area() {
        var d = '',
          from = -1;
        points.forEach(function (p, i) {
          if (p.value === null) return;
          if (from < 0) {
            from = i;
            d += 'M' + x(i) + ' ' + y(p.value);
          } else d += 'L' + x(i) + ' ' + y(p.value);
          if (i === n - 1 || points[i + 1].value === null) {
            d += 'L' + x(i) + ' ' + (t + h) + 'L' + x(from) + ' ' + (t + h) + 'Z';
            from = -1;
          }
        });
        return d;
      }
      if (asBars) {
        var bw = Math.min(24, Math.max(3, step - 6));
        points.forEach(function (p, i) {
          if (p.value === null) {
            bars.push(svg('path', {}));
            return;
          }
          var top = y(p.value),
            r = Math.min(4, bw / 2, t + h - top),
            a = x(i) - bw / 2,
            b = a + bw,
            base = t + h;
          var e = svg('path', {
            class: 'bar',
            d:
              'M' +
              a +
              ' ' +
              base +
              'V' +
              (top + r) +
              'Q' +
              a +
              ' ' +
              top +
              ' ' +
              (a + r) +
              ' ' +
              top +
              'H' +
              (b - r) +
              'Q' +
              b +
              ' ' +
              top +
              ' ' +
              b +
              ' ' +
              (top + r) +
              'V' +
              base +
              'Z',
          });
          bars.push(e);
          g.append(e);
        });
      } else {
        if (compare) g.append(svg('path', { class: 'line old', d: path('before') }));
        g.append(svg('path', { class: 'area', d: area() }), svg('path', { class: 'line', d: path('value') }));
        points.forEach(function (p, i) {
          if (
            p.value !== null &&
            ((n <= 31 && line) ||
              ((!i || points[i - 1].value === null) && (i === n - 1 || points[i + 1].value === null)))
          )
            g.append(svg('circle', { class: 'pt', cx: x(i), cy: y(p.value), r: 3.5 }));
        });
        hair = svg('line', { class: 'hair', y1: t, y2: t + h, visibility: 'hidden' });
        dot = svg('circle', { class: 'dot', r: 5, visibility: 'hidden' });
        g.append(hair, dot);
      }
      var hit = svg('rect', { x: L, y: 0, width: Math.max(1, w), height: H, fill: 'transparent' });
      g.append(hit);
      hit.addEventListener('pointermove', function (e) {
        var i = Math.max(0, Math.min(n - 1, Math.floor((e.clientX - hit.getBoundingClientRect().left) / step))),
          p = points[i];
        if (p.value === null && !p.text) {
          tip.hidden = true;
          return;
        }
        fill(
          tip,
          [el('b', p.text), el('span', p.full || p.label)].concat(
            compare ? [el('b', p.beforeText, 'then'), el('span', p.beforeFull)] : []
          )
        );
        tip.hidden = false;
        tip.style.left = Math.max(0, Math.min(W - tip.offsetWidth, x(i) - tip.offsetWidth / 2)) + 'px';
        tip.style.top = Math.max(0, y(p.value) - tip.offsetHeight - 10) + 'px';
        if (asBars)
          bars.forEach(function (b, k) {
            b.setAttribute('class', k === i ? 'bar on' : 'bar');
          });
        else {
          hair.setAttribute('x1', x(i));
          hair.setAttribute('x2', x(i));
          dot.setAttribute('cx', x(i));
          dot.setAttribute('cy', y(p.value));
          hair.setAttribute('visibility', 'visible');
          dot.setAttribute('visibility', 'visible');
        }
      });
      hit.addEventListener('pointerleave', function () {
        tip.hidden = true;
        bars.forEach(function (b) {
          b.setAttribute('class', 'bar');
        });
        if (hair) {
          hair.setAttribute('visibility', 'hidden');
          dot.setAttribute('visibility', 'hidden');
        }
      });
      tip.hidden = true;
      fill(chart, [g, tip]);
    }
    draw();
    new ResizeObserver(draw).observe(chart);
  }
  function asTable(points, name) {
    var d = el('details', undefined, 'asTable'),
      t = el('table'),
      b = el('tbody');
    points.forEach(function (p) {
      b.append(add(el('tr'), el('td', p.full || p.label), el('td', p.text, 'num')));
    });
    t.append(b);
    return add(d, el('summary', word('js_numbers')), add(el('div'), t));
  }
  function barList(box, points, wide) {
    var max =
      Math.max.apply(
        null,
        points.map(function (p) {
          return p.value;
        })
      ) || 1;
    fill(box, [
      add.apply(
        null,
        [el('ul', undefined, 'rs-bars' + (wide ? ' wide' : ''))].concat(
          points.map(function (p) {
            var i = el('i');
            i.style.width = Math.max(0, (p.value / max) * 100) + '%';
            var li = add(
              el('li'),
              el('span', p.label, 'n'),
              el('span', p.text, 'v'),
              add(el('span', undefined, 't'), i)
            );
            li.title = p.label + ': ' + p.text;
            return li;
          })
        )
      ),
    ]);
  }

  function spark(values) {
    var W = 120,
      H = 34,
      max = Math.max.apply(null, values) || 1,
      n = values.length,
      d = values
        .map(function (v, i) {
          return (
            (i ? 'L' : 'M') +
            (n > 1 ? (i / (n - 1)) * W : 0).toFixed(1) +
            ' ' +
            (H - 2 - (v / max) * (H - 4)).toFixed(1)
          );
        })
        .join('');
    // One value is a level line. None is an empty picture.
    if (n === 1) d += 'H' + W;
    var g = svg('svg', {
      viewBox: '0 0 ' + W + ' ' + H,
      preserveAspectRatio: 'none',
      class: 'spark',
      'aria-hidden': 'true',
    });
    if (!n) return g;
    g.append(
      svg('path', { class: 'area', d: d + 'V' + H + 'H0Z' }),
      svg('path', { class: 'line', d: d, 'vector-effect': 'non-scaling-stroke' })
    );
    return g;
  }
  function picture(src) {
    if (!src) return add(el('span', undefined, 'rs-pic'), icon('fa-cube'));
    var i = el('img', undefined, 'rs-pic');
    i.src = src;
    i.alt = '';
    i.loading = 'lazy';
    i.width = i.height = 34;
    return i;
  }
  function state(text) {
    var kind = /^(complete|completed|shipped|delivered)$/i.test(text)
      ? 'good'
      : /refund|cancel|denied|fail|revers|chargeback|void|expired/i.test(text)
        ? 'bad'
        : 'info';
    return el('span', text, 'rs-state ' + kind);
  }
  function bones(n, cls) {
    var out = [];
    for (var i = 0; i < n; i++) out.push(el('div', undefined, 'rs-bone ' + (cls || '')));
    return out;
  }
  // Our own menu over a <select>: the select keeps the value and stays in use on phones.
  root.querySelectorAll('[data-menu]').forEach(function (box) {
    var select = box.querySelector('select'),
      b = el('button', undefined, 'rs-menu'),
      list = el('div', undefined, 'rs-pop rs-menulist'),
      word1 = el('span', box.querySelector('label').textContent),
      word2 = el('b');
    b.type = 'button';
    b.setAttribute('aria-haspopup', 'listbox');
    b.setAttribute('aria-expanded', 'false');
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', word1.textContent);
    list.hidden = true;
    add(b, word1, word2);
    add(box, b, list);
    function sync() {
      word2.textContent = select.selectedOptions.length ? select.selectedOptions[0].text : '';
    }
    function close(back) {
      if (list.hidden) return;
      list.hidden = true;
      b.setAttribute('aria-expanded', 'false');
      if (back) b.focus();
    }
    b.addEventListener('click', function () {
      if (!list.hidden) {
        close();
        return;
      }
      fill(
        list,
        Array.prototype.map.call(select.options, function (o) {
          var item = add(el('div', undefined, 'rs-item'), el('span', o.text));
          if (o.selected) item.append(icon('fa-check'));
          item.tabIndex = -1;
          item.setAttribute('role', 'option');
          item.setAttribute('aria-selected', String(o.selected));
          item.addEventListener('click', function () {
            select.value = o.value;
            select.dispatchEvent(new Event('change'));
            sync();
            close(true);
          });
          return item;
        })
      );
      list.hidden = false;
      inside(list);
      b.setAttribute('aria-expanded', 'true');
      (list.querySelector('[aria-selected=true]') || list.firstChild).focus();
    });
    box.addEventListener('keydown', function (e) {
      var items = Array.prototype.slice.call(list.children),
        at = items.indexOf(document.activeElement);
      if (e.key === 'Escape') close(true);
      else if (!list.hidden && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        e.preventDefault();
        items[(at + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
      } else if (!list.hidden && at >= 0 && (e.key === 'Enter' || e.key === ' ')) {
        e.preventDefault();
        items[at].click();
      } else if (e.key === 'Tab') close();
    });
    document.addEventListener('click', function (e) {
      if (e.composedPath().indexOf(box) < 0) close();
    });
    select.addEventListener('change', sync);
    box.sync = sync;
  });
  // A small window never leaves the page at its sides.
  function inside(pop) {
    if (!pop) return;
    pop.style.marginLeft = '';
    var r = pop.getBoundingClientRect(),
      wide = document.documentElement.clientWidth - 10,
      off = r.right > wide ? wide - r.right : r.left < 10 ? 10 - r.left : 0;
    if (off && getComputedStyle(pop).position === 'absolute') pop.style.marginLeft = off + 'px';
  }
  root.addEventListener(
    'toggle',
    function (e) {
      if (e.target.open) inside(e.target.querySelector('.rs-pop'));
    },
    true
  );
  // Escape closes it, and / goes to the search of the page.
  document.addEventListener('keydown', function (e) {
    if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey) return;
    var at = document.activeElement,
      pop = e.key === 'Escape' && at && at.closest ? at.closest('details.rs-filter[open]') : null,
      find;
    if (pop && root.contains(pop)) {
      pop.open = false;
      pop.querySelector('summary').focus();
      return;
    }
    if (
      e.key !== '/' ||
      document.querySelector('dialog[open]') ||
      (at && (/^(INPUT|TEXTAREA|SELECT)$/.test(at.tagName) || at.isContentEditable || at.closest('[role=grid]')))
    )
      return;
    find = Array.prototype.filter.call(root.querySelectorAll('.rs-find input'), function (i) {
      return i.offsetParent;
    })[0];
    if (find) {
      e.preventDefault();
      find.focus();
      find.select();
    }
  });
  root.querySelectorAll('a[href^="#"]').forEach(function (a) {
    a.href = href(a.getAttribute('href'));
  });
  // The clock of the store, as of now.
  var began = S.now ? Date.parse(S.now.replace(' ', 'T') + 'Z') - performance.now() : 0;
  function clock() {
    return began ? new Date(began + performance.now()).toISOString().slice(11, 16) : '';
  }
  // Other WebGuard tools that are installed and may be opened. Home is behind the sign of each tool.
  function to(tool, hash, text, cls) {
    if (!S.tools || !S.tools[tool]) return '';
    var a = el('a', text, cls || 'rs-to');
    a.href = S.tools[tool] + (hash ? '#' + hash : '');
    return a;
  }
  (function () {
    var sign = root.querySelector('span.rs-brand');
    if (!sign || !S.tools || !S.tools.home) return;
    var a = el('a', undefined, 'rs-brand');
    a.href = S.tools.home;
    a.title = T.js_home || 'WebGuard Home';
    a.setAttribute('aria-label', a.title);
    a.append.apply(a, Array.prototype.slice.call(sign.childNodes));
    sign.replaceWith(a);
  })();
  // Asks on the button itself. The second press counts half a second after the first, so a double click is not a yes.
  function twice(text, sure, action, cls, pic) {
    var asked = 0,
      b = button(
        text,
        function () {
          if (asked) {
            if (Date.now() - asked < 500) return;
            back();
            action(b);
            return;
          }
          asked = Date.now();
          b.lastChild.textContent = sure;
        },
        cls,
        pic
      );
    function back() {
      asked = 0;
      b.lastChild.textContent = text;
    }
    b.addEventListener('blur', back);
    b.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && asked) {
        e.preventDefault();
        e.stopPropagation();
        back();
      }
    });
    b.setAttribute('aria-live', 'polite');
    return b;
  }
  // Deleting everything asks for the word DELETE, as nothing brings it back.
  function wipe(open) {
    var title = open.textContent,
      dlg = el('dialog'),
      form = el('form'),
      head = el('h2', title),
      label = el('label', word('js_wipe_word')),
      input = el('input'),
      err = el('p', undefined, 'err'),
      no = button(word('js_cancel'), function () {
        dlg.close();
      }),
      yes = button(title, function () {}, 'danger'),
      done = root.id + '-wiped';
    form.method = 'dialog';
    form.noValidate = true;
    head.id = root.id + '-wipehead';
    dlg.id = root.id + '-wipedialog';
    dlg.setAttribute('aria-labelledby', head.id);
    input.id = root.id + '-wipeword';
    input.maxLength = 10;
    input.autocomplete = 'off';
    label.htmlFor = input.id;
    err.hidden = true;
    err.setAttribute('role', 'alert');
    yes.type = 'submit';
    add(
      form,
      head,
      el('p', open.previousElementSibling.textContent),
      add(el('div', undefined, 'field rs-wipefield'), label, input),
      err,
      add(el('div', undefined, 'rs-acts'), no, yes)
    );
    dlg.append(form);
    root.append(dlg);
    open.addEventListener('click', function () {
      input.value = '';
      err.hidden = true;
      dlg.showModal();
      input.focus();
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (yes.disabled) return;
      yes.disabled = true;
      ask('wipe', { word: input.value.trim() }).then(function (a) {
        yes.disabled = false;
        if (a.error) {
          err.textContent = a.error;
          err.hidden = false;
          input.focus();
          return;
        }
        try {
          sessionStorage.setItem(done, '1');
          history.replaceState(null, '', href('#'));
        } catch (x) {
          /* it begins anew without a word */
        }
        location.reload();
      });
    });
    try {
      if (sessionStorage.getItem(done)) {
        sessionStorage.removeItem(done);
        setTimeout(function () {
          say(word('js_wiped'));
        }, 0);
        return true;
      }
    } catch (x) {
      /* no word then */
    }
    return false;
  }
  function syncMenus() {
    root.querySelectorAll('[data-menu]').forEach(function (b) {
      b.sync();
    });
  }

  // ---- help: one window in every tool, a person on the other side ----
  // Nothing leaves the store from here. The website reads the part after #, which the browser never sends to a server.
  var hp = typeof prefix === 'undefined' ? 'wgrs' : prefix,
    HELP = {
    help_button: 'Help',
    help_fix: 'Get this fixed',
    help_title: 'How can we help?',
    help_kind_fix: 'Fix this for me',
    help_kind_review: 'Free review by a person',
    help_kind_build: 'Build or change something',
    help_kind_upgrade: 'Upgrade PHP, OpenCart or a theme',
    help_kind_care: 'Monthly care or an audit',
    help_kind_other: 'Something else',
    help_goes: 'This goes along. You can change it.',
    help_private: 'No customers, orders, addresses or passwords. Nothing is sent until you press Send on our website.',
    help_continue: 'Continue on webguardservices.com',
    help_copy: 'Copy',
    help_copied: 'Copied',
    help_email: 'Email instead',
    help_pack: 'Download support pack',
    help_close: 'Close',
  };
  function hw(key) {
    return T[key] === undefined ? HELP[key] : T[key];
  }
  var helpBox = null;
  function helpText(about) {
    var h = S.help || {},
      lines = [[h.name, h.version].filter(Boolean).join(' ') + (h.opencart ? ', OpenCart ' + h.opencart : '') + (h.php ? ', PHP ' + h.php : '')];
    if (about && about.text) lines.push('', about.text);
    if (about && about.detail) lines.push(about.detail);
    return lines.join('\n').trim();
  }
  function helpLink(kind, note) {
    var h = S.help || {},
      q = new URLSearchParams({ help: '1', product: h.product || '', version: h.version || '', kind: kind, note: note.slice(0, 1500) });
    if (h.site) q.set('site', h.site);
    return 'https://webguardservices.com/#' + q.toString();
  }
  function helpMe(about) {
    if (!helpBox) {
      helpBox = el('dialog', undefined, 'rs-helpbox');
      helpBox.setAttribute('aria-labelledby', hp + '-helptitle');
      root.append(helpBox);
      helpBox.addEventListener('click', function (e) {
        if (e.target === helpBox) helpBox.close();
      });
    }
    var kinds = ['fix', 'review', 'build', 'upgrade', 'care', 'other'],
      chosen = about && about.kind ? about.kind : about && about.text ? 'fix' : 'review',
      list = el('div', undefined, 'rs-helpkinds'),
      note = el('textarea', undefined, 'form-control'),
      go = el('a', undefined, 'btn2 main'),
      mail = el('a', hw('help_email'), 'btn2'),
      head = el('h2', hw('help_title')),
      close = button('', function () { helpBox.close(); }, 'bare rs-helpclose', 'fa-times');
    head.id = hp + '-helptitle';
    close.setAttribute('aria-label', hw('help_close'));
    close.lastChild.remove();
    note.rows = 6;
    note.maxLength = 1500;
    note.value = helpText(about);
    note.setAttribute('aria-label', hw('help_goes'));
    function sync() {
      go.href = helpLink(chosen, note.value);
      mail.href = 'mailto:support@webguardservices.com?subject=' + encodeURIComponent(hw('help_kind_' + chosen)) + '&body=' + encodeURIComponent(note.value);
    }
    kinds.forEach(function (k) {
      var r = el('input'),
        l = add(el('label', undefined, 'rs-helpkind'), r, el('span', hw('help_kind_' + k)));
      r.type = 'radio';
      r.name = hp + '-helpkind';
      r.value = k;
      r.checked = k === chosen;
      r.addEventListener('change', function () {
        chosen = k;
        sync();
      });
      list.append(l);
    });
    note.addEventListener('input', sync);
    go.target = '_blank';
    go.rel = 'noopener noreferrer';
    add(go, el('span', hw('help_continue')), icon('fa-external-link'));
    var copy = button(hw('help_copy'), function () {
        if (navigator.clipboard) navigator.clipboard.writeText(note.value).then(function () { copy.lastChild.textContent = hw('help_copied'); });
      }, '', 'fa-clipboard'),
      acts = add(el('div', undefined, 'rs-acts'), go, copy, mail);
    if (S.urls && S.urls.supportPack) acts.append(button(hw('help_pack'), function () { helpPack(); }, '', 'fa-download'));
    sync();
    fill(helpBox, [
      add(el('header'), head, close),
      list,
      add(el('label', undefined, 'rs-helpgoes'), el('span', hw('help_goes')), note),
      el('p', hw('help_private'), 'quiet'),
      acts,
    ]);
    helpBox.showModal();
    (list.querySelector('input:checked') || go).focus();
  }
  // The support pack is made by the store and saved by the person. Nothing is sent.
  function helpPack() {
    var f = el('form');
    f.method = 'post';
    f.action = S.urls.supportPack;
    f.hidden = true;
    root.append(f);
    f.submit();
    f.remove();
  }
  // "Get this fixed" beside a finding.
  function fixButton(about) {
    var b = button(hw('help_fix'), function () { helpMe(about); }, 'rs-fixit', 'fa-life-ring');
    b.setAttribute('aria-label', hw('help_fix') + ': ' + (about.text || ''));
    return b;
  }
  root.querySelectorAll('[data-help]').forEach(function (place) {
    fill(place, [button(hw('help_button'), function () { helpMe(); }, 'rs-helpbutton', 'fa-life-ring')]);
  });
  // ---- tabs ----
  // Other parts add their pages here: name of the page => what to do when it is shown.
  var pages = {},
    TIMED = ['overview', 'profit', 'product', 'customer'],
    ALIAS = { notes: 'overview', key: 'settings' },
    toNotes = false;
  function show(tab, id) {
    toNotes = tab === 'notes';
    tab = ALIAS[tab] || tab;
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== tab;
    });
    var of = { builder: 'reports', product: 'overview', customer: 'overview', costs: 'profit' }[tab] || tab;
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === of) {
        a.setAttribute('aria-current', 'page');
        var box = a.parentNode;
        if (a.offsetLeft < box.scrollLeft || a.offsetLeft + a.offsetWidth > box.scrollLeft + box.clientWidth)
          box.scrollLeft = a.offsetLeft - 20;
      } else a.removeAttribute('aria-current');
    });
    $('bar').hidden = TIMED.indexOf(tab) < 0 || S.allowed.indexOf('orders') < 0;
    $('switch').hidden = of !== 'profit' || !S.may.cost;
    $('switch').childNodes.forEach(function (b) {
      if (b.dataset) b.setAttribute('aria-pressed', String(b.dataset.go === tab));
    });
    $('new').hidden = !S.allowed.length || ['overview', 'reports', 'builder'].indexOf(tab) < 0;
    if (tab === 'builder' && S.allowed.length) openAddress(id);
    if (tab === 'reports') {
      loadReports();
      loadPeeks();
    }
    if (tab === 'overview') loadOverview();
    if (pages[tab]) pages[tab](id);
  }
  // Every page has an address, so the back button of the browser leads back.
  function go(hash) {
    say('');
    if (location.hash === '#' + hash) route();
    else location.hash = hash;
    window.scrollTo(0, 0);
  }
  // Where somebody was on a page is kept, so that the way back leads to the same line.
  var places = {},
    forward = false;
  root.addEventListener(
    'click',
    function () {
      places[location.hash] = window.scrollY;
      forward = true;
      setTimeout(function () {
        forward = false;
      }, 600);
    },
    true
  );
  function moved() {
    var y = forward ? 0 : places[location.hash] || 0,
      tries = 0;
    forward = false;
    route();
    if (!y) {
      window.scrollTo(0, 0);
      return;
    }
    (function down() {
      if (document.documentElement.scrollHeight >= y + window.innerHeight || ++tries > 25) window.scrollTo(0, y);
      else setTimeout(down, 100);
    })();
  }
  function route() {
    var parts = location.hash.slice(1).split('/'),
      tab = parts[0],
      id = '';
    try {
      id = decodeURIComponent(parts.slice(1).join('/'));
    } catch (e) {
      id = '';
    }
    if (!tab || (!ALIAS[tab] && !root.querySelector('[data-page="' + CSS.escape(tab) + '"]'))) tab = 'overview';
    show(tab, id);
  }
  window.addEventListener('hashchange', moved);
  root.querySelectorAll('[data-tab]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
      e.preventDefault();
      go(a.dataset.tab);
    });
  });
  function openReport(report) {
    quiet = true;
    open(report);
    quiet = false;
    go('builder/' + packed());
  }
  fill(
    $('switch'),
    ['profit', 'costs'].map(function (t) {
      var b = el('button', word('js_to_' + t));
      b.type = 'button';
      b.dataset.go = t;
      b.addEventListener('click', function () {
        go(t);
      });
      return b;
    })
  );
  // Shows at the edge that a table has more columns.
  function edge(s) {
    function f() {
      s.toggleAttribute('data-more', s.scrollWidth - s.clientWidth - s.scrollLeft > 4);
      s.toggleAttribute('data-down', s.scrollHeight - s.clientHeight - s.scrollTop > 4);
    }
    s.addEventListener('scroll', f, { passive: true });
    new ResizeObserver(f).observe(s);
    return s;
  }

  // ---- reading, with a word about progress when there are very many orders to read first ----
  function read(action, data) {
    return ask(action, data).then(function (a) {
      if (!a.building) return a;
      return prepare(a.building).then(function (bad) {
        return bad || read(action, data);
      });
    });
  }
  var preparing = null;
  function prepare(first) {
    if (!preparing)
      preparing = new Promise(function (done) {
        var bar = el('i'),
          text = el('span'),
          all = first.left,
          box = add(el('div', undefined, 'rs-say rp-build'), text, add(el('span', undefined, 't'), bar));
        fill($('message'), [box]);
        function draw(left) {
          all = Math.max(all, left);
          text.textContent = word('js_building', { n: (all - left).toLocaleString(), all: all.toLocaleString() });
          bar.style.width = Math.round(((all - left) / all) * 100) + '%';
        }
        draw(first.left);
        (function next(failed) {
          ask('prepare').then(function (a) {
            if (a.building) {
              draw(a.building.left);
              next(0);
              return;
            }
            if (a.error && failed < 2) {
              setTimeout(function () {
                next(failed + 1);
              }, 1500);
              return;
            }
            say(a.error || '', 'bad');
            preparing = null;
            done(a.error ? a : null);
          });
        })(0);
      });
    return preparing;
  }

  // Compares the order lines in the background. Answers true when something had changed.
  function look(how) {
    return ask('prepare', { look: how }).then(function (a) {
      if (a.looking) return look('on');
      if (a.building)
        return prepare(a.building).then(function () {
          return look('on');
        });
      return a.changed
        ? ask('prepare').then(function (b) {
            return b.building
              ? prepare(b.building).then(function () {
                  return true;
                })
              : true;
          })
        : false;
    });
  }

  // ---- the chosen days: the same on every page, and remembered ----
  var when = { days: 30, period: '', from: '', to: '', compare: 'before', cfrom: '', cto: '' };
  try {
    var kept = JSON.parse(localStorage.getItem('wgrs-days') || 'null');
    if (kept && typeof kept === 'object')
      Object.keys(when).forEach(function (k) {
        if (typeof kept[k] === typeof when[k]) when[k] = kept[k];
      });
  } catch (e) {
    /* nothing kept */
  }
  function chosen() {
    return {
      days: when.days,
      period: when.period,
      from: when.from,
      to: when.to,
      compare: when.compare,
      cfrom: when.cfrom,
      cto: when.cto,
    };
  }
  // The same days for a report.
  function asPeriod() {
    if (when.period === 'custom') return { period: 'custom', from: when.from, to: when.to };
    if (when.period) return { period: when.period };
    return when.days === 365 ? { period: 'custom', from: range.from, to: range.to } : { period: when.days + 'd' };
  }
  var range = { from: '', to: '', cfrom: '', cto: '' };
  function setDays(change) {
    Object.keys(change).forEach(function (k) {
      when[k] = change[k];
    });
    try {
      localStorage.setItem('wgrs-days', JSON.stringify(when));
    } catch (e) {
      /* not kept */
    }
    drawDays();
    route();
  }
  fill(
    $('span'),
    [7, 30, 90, 365].map(function (n) {
      var b = el('button', word('js_days_' + n));
      b.type = 'button';
      b.dataset.days = n;
      b.addEventListener('click', function () {
        setDays({ days: n, period: '' });
      });
      return b;
    })
  );
  function drawDays() {
    $('span').childNodes.forEach(function (b) {
      b.setAttribute('aria-pressed', String(!when.period && Number(b.dataset.days) === when.days));
    });
    $('daysword').textContent = when.period ? word('period_' + when.period) : word('js_other');
    root.querySelectorAll('#wgrs-presets button').forEach(function (b) {
      b.setAttribute('aria-pressed', String(b.dataset.period === when.period));
    });
    $('dfrom').value = when.period === 'custom' ? when.from : range.from;
    $('dto').value = when.period === 'custom' ? when.to : range.to;
    root.querySelectorAll('#wgrs-compare input').forEach(function (i) {
      i.checked = i.value === when.compare;
    });
    $('cbox').hidden = when.compare !== 'custom';
    $('cfrom').value = when.cfrom || range.cfrom;
    $('cto').value = when.cto || range.cto;
  }
  fill(
    $('presets'),
    ['this_month', 'last_month', 'this_year', 'last_year', 'all'].map(function (p) {
      var b = el('button', word('period_' + p));
      b.type = 'button';
      b.dataset.period = p;
      b.addEventListener('click', function () {
        setDays({ period: p });
        $('days').open = false;
      });
      return b;
    })
  );
  $('usedays').addEventListener('click', function () {
    if (!$('dfrom').value || !$('dto').value) return;
    setDays({ period: 'custom', from: $('dfrom').value, to: $('dto').value });
    $('days').open = false;
  });
  fill(
    $('compare'),
    ['before', 'year', 'custom', 'none'].map(function (c) {
      var i = el('input');
      i.type = 'radio';
      i.name = 'wgrs-compare';
      i.value = c;
      i.addEventListener('change', function () {
        if (c === 'custom' && !$('cfrom').value) {
          when.compare = c;
          drawDays();
          return;
        }
        setDays({ compare: c, cfrom: $('cfrom').value, cto: $('cto').value });
      });
      return add(el('label', undefined, 'tick'), i, word('js_compare_' + c));
    })
  );
  $('usecompare').addEventListener('click', function () {
    if ($('cfrom').value && $('cto').value) {
      setDays({ compare: 'custom', cfrom: $('cfrom').value, cto: $('cto').value });
      $('days').open = false;
    }
  });
  function longDay(day, year) {
    return new Date(day + 'T00:00:00').toLocaleDateString(
      document.documentElement.lang || 'en',
      year ? { month: 'short', day: 'numeric', year: 'numeric' } : { month: 'short', day: 'numeric' }
    );
  }
  function spanText(a, b) {
    return a === b ? longDay(a, true) : longDay(a, a.slice(0, 4) !== b.slice(0, 4)) + ' – ' + longDay(b, true);
  }
  function tell(r) {
    range = r;
    $('rangeword').textContent =
      spanText(r.from, r.to) + (r.cfrom ? word('js_against', { days: spanText(r.cfrom, r.cto) }) : '');
    $('readat').textContent = word('js_read_at', { at: clock() });
    drawDays();
  }
  $('refresh').addEventListener('click', function () {
    $('refresh').disabled = true;
    look('now').then(function () {
      $('refresh').disabled = false;
      route();
    });
  });

  // ---- parts of pages ----
  // What is taken for granted and not measured says so beside the number, in one wording.
  function reasonOf(m) {
    return word(m.n === 1 && T['maybe_' + m.id + '1'] ? 'maybe_' + m.id + '1' : 'maybe_' + m.id, { n: m.text });
  }
  function maybeMark(text) {
    return el('span', word('js_could') + (text ? ' ' + text : ''), 'rs-state could');
  }
  // One small badge. The reason stands behind it.
  function badge(parts) {
    return add(
      el('details', undefined, 'rp-maybe'),
      add(el('summary'), maybeMark('')),
      add.apply(null, [el('div', undefined, 'quiet')].concat(parts))
    );
  }
  function maybe(list, lead) {
    return list && list.length
      ? badge(
          (lead ? [el('p', lead)] : []).concat(
            list.map(function (m) {
              return el('p', reasonOf(m));
            })
          )
        )
      : '';
  }
  // Small print behind a sign.
  function sign(text, name) {
    var s = add(el('summary'), icon('fa-info-circle'));
    s.setAttribute('aria-label', name || word('js_how'));
    s.title = name || word('js_how');
    return add(el('details', undefined, 'rp-sign'), s, el('p', text, 'quiet'));
  }
  root.addEventListener(
    'toggle',
    function (e) {
      if (!e.target.open || !e.target.matches('.rp-sign, .rp-maybe')) return;
      root.querySelectorAll('.rp-sign[open], .rp-maybe[open]').forEach(function (d) {
        if (d !== e.target) d.open = false;
      });
      inside(e.target.lastChild);
    },
    true
  );
  root.addEventListener('keydown', function (e) {
    var d = e.key === 'Escape' && e.target.closest('.rp-sign[open], .rp-maybe[open]');
    if (d) {
      d.open = false;
      d.querySelector('summary').focus();
    }
  });
  document.addEventListener('click', function (e) {
    var path = e.composedPath();
    root.querySelectorAll('.rp-sign[open], .rp-maybe[open]').forEach(function (d) {
      if (path.indexOf(d) < 0) d.open = false;
    });
  });
  function delta(t) {
    var d = el('div', undefined, 'rs-delta'),
      c = t.change;
    if (c !== null && c !== undefined)
      d.append(
        add(
          el('b', undefined, c > 0 ? 'up' : c < 0 ? 'down' : ''),
          icon(c > 0 ? 'fa-arrow-up' : c < 0 ? 'fa-arrow-down' : 'fa-minus'),
          ' ' + (c > 0 ? '+' : '') + c + '%'
        )
      );
    if (t.was) d.append(el('span', word('js_before', { was: t.was })));
    return d;
  }
  // A number as a card. A press on it opens the list behind it.
  function tile(t, series, act, pick) {
    var how = add(el('button', undefined, 'rp-how'), icon('fa-info-circle')),
      dt = el('dt', word('js_tile_' + t.id));
    how.type = 'button';
    how.title = word('js_how');
    how.setAttribute('aria-label', word('js_how_of', { name: word('js_tile_' + t.id) }));
    how.addEventListener('click', function () {
      explain(t.id, pick);
    });
    var box = add(el('div', undefined, 'rs-card rs-tile'), add(dt, how)),
      dd = el('dd'),
      below = delta(t),
      text = t.now || word('js_no'),
      press = t.now ? act : null;
    if (t.id === 'profit') {
      var list = linkTo(
        'costs/period',
        word(t.products === 1 ? 'js_none_products1' : 'js_none_products', { n: t.products })
      );
      if (t.none) {
        text = word('js_notknown');
        press = null;
        below = add(el('div', undefined, 'rs-delta'), list);
      } else if (!t.exact) {
        dt.firstChild.textContent = word('js_tile_profit_part');
        below = add(el('div', undefined, 'rs-delta'), el('span', word('js_known', { known: t.known })), list);
      } else if (t.margin) below.append(el('span', word('js_margin_of', { margin: t.margin })));
      if (!t.none && t.nofee) below.append(el('span', word('js_beforefees')));
    }
    if ((t.id === 'margin' || t.id === 'cost') && t.exact === false)
      dt.firstChild.textContent = word('js_tile_' + t.id + '_part');
    if (t.id === 'orders' && t.refunded)
      below.append(el('span', word(t.refunded === 1 ? 'js_refunded1' : 'js_refunded', { n: t.refunded })));
    if (press) {
      var b = el('button', text, 'rp-num');
      b.type = 'button';
      b.addEventListener('click', press);
      dd.append(b);
    } else dd.textContent = text;
    if (t.maybe && t.maybe.length && !t.none && t.now) how.before(maybe(t.maybe));
    add(box, dd, below);
    if (series && series.length > 1 && !t.none && series.some(Boolean))
      box.append(
        spark(
          series.map(function (v) {
            return Math.max(0, v);
          })
        )
      );
    else box.classList.add('rp-flat');
    return box;
  }
  // How a figure is counted, and why another total is different.
  function explain(figure, pick) {
    var d = el('dialog', undefined, 'rp-wide'),
      f = el('form'),
      h = el('h2', word('js_tile_' + figure)),
      body = el('div', undefined, 'rp-how-body'),
      done = button(
        word('js_close'),
        function () {
          d.close();
        },
        'main'
      );
    f.method = 'dialog';
    h.id = 'wgrs-howtitle';
    d.setAttribute('aria-labelledby', h.id);
    fill(body, bones(4));
    add(d, add(f, h, body, add(el('div', undefined, 'rs-acts'), done)));
    root.append(d);
    d.addEventListener('close', function () {
      d.remove();
    });
    d.showModal();
    function lines(list) {
      return add.apply(
        null,
        [el('dl', undefined, 'rp-sum')].concat(
          list.map(function (l) {
            return add(
              el('div', undefined, l.end ? 'end' : ''),
              add(
                el(
                  'dt',
                  word('js_c_' + l.id) +
                    (l.n === null || l.n === undefined
                      ? ''
                      : ', ' + (l.n === 1 ? word('js_order') : word('js_orders', { n: l.n.toLocaleString() })))
                ),
                T['about_' + l.id] && !l.end ? el('small', T['about_' + l.id], 'quiet') : ''
              ),
              el('dd', l.text)
            );
          })
        )
      );
    }
    read('counted', Object.assign({ figure: figure, pick: pick || null }, chosen())).then(function (a) {
      if (a.error) {
        fill(body, [el('p', a.error, 'err')]);
        return;
      }
      var out = [el('p', word('js_how') + ', ' + spanText(a.range.from, a.range.to), 'quiet')],
        rules = el('ul', undefined, 'rp-rules'),
        rule = function (t) {
          rules.append(el('li', t));
        };
      if (a.lines.length) out.push(lines(a.lines));
      if (a.numbers)
        out.push(
          lines(
            a.numbers.map(function (x, i) {
              return { id: x[0], text: x[1], end: i === a.numbers.length - 1 };
            })
          )
        );
      if (a.unknown) out.push(el('p', word('js_notknown'), 'rp-big'));
      if (a.known) rule(word('js_known', { known: a.known }) + ' ' + word('js_rule_part'));
      if (figure === 'margin' && a.margin) rule(word('js_rule_margin', { margin: a.margin, net: a.knet }));
      rule(word('js_rule_' + figure));
      rule(
        word('js_rule_sale', { names: (a.roles.sale || []).concat(a.roles.part || []).join(', ') || word('js_no') })
      );
      if (a.roles.refund) rule(word('js_rule_refund', { names: a.roles.refund.join(', ') }));
      if (a.roles.out) rule(word('js_rule_out', { names: a.roles.out.join(', ') }));
      rule(word('js_rule_date', { zone: a.zone }));
      if (a.stores > 1) rule(word('js_rule_stores', { n: a.stores }));
      rule(word('js_rule_money', { currency: S.currency }));
      if (figure === 'profit' || figure === 'margin') rule(word('js_ship_' + a.shipmode));
      rule(word('js_how_round'));
      out.push(el('h3', word('js_rules')), rules);
      if (a.bridge.length) out.push(el('h3', word('js_bridge')), lines(a.bridge));
      fill(body, out);
    });
  }
  function productLink(pid, text, cls) {
    return S.may.products && pid ? linkTo('product/' + pid, text, cls) : el('span', text, cls);
  }
  function customerLink(id, text, cls) {
    return S.may.customers && id ? linkTo('customer/' + encodeURIComponent(id), text, cls) : el('span', text, cls);
  }
  // The admin pages have a base address, so a link needs the whole one.
  function linkTo(hash, text, cls) {
    var a = el('a', text, 'rp-link' + (cls ? ' ' + cls : ''));
    a.href = location.href.split('#')[0] + '#' + hash;
    return a;
  }

  // ---- overview ----
  var spanTurn = 0;
  // Long times are put together, so a line has at most about fifty points.
  // How many days one point has. With less than one order a day single days say nothing, so weeks are shown, or parts of five days where 30 days make no whole weeks.
  function sizeOf(days) {
    var n = days.reduce(function (x, d) {
        return x + (d.orders || 0);
      }, 0),
      thin = days.length >= 14 && n > 0 && n < days.length;
    if (days.length > 750 || (days.length > 100 && n > 0 && n * 7 < days.length)) return 28;
    return days.length > 100 ? 7 : !thin ? 1 : days.length % 7 && days.length <= 35 && days.length % 5 === 0 ? 5 : 7;
  }
  function weeks(days, unit) {
    var monthly = unit === 'month',
      lang = document.documentElement.lang || 'en';
    if (monthly)
      return days.map(function (d) {
        var t = new Date(d.day + 'T00:00:00').toLocaleDateString(lang, { month: 'short', year: 'numeric' });
        return {
          label: t,
          full: t,
          value: d.value,
          text: d.text,
          before: d.before,
          beforeText: d.before_text,
          beforeFull: d.day_before,
        };
      });
    if (sizeOf(days) === 1)
      return days.map(function (d) {
        return {
          label: dayLabel(d.day),
          full: d.day,
          value: d.value,
          text: d.text,
          before: d.before,
          beforeText: d.before_text,
          beforeFull: d.day_before,
        };
      });
    var out = [],
      size = sizeOf(days),
      cash = new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    for (var i = 0; i < days.length; i = i ? i + size : days.length % size || size) {
      var part = days.slice(i, i ? i + size : days.length % size || size),
        end = part[part.length - 1],
        sum = function (k) {
          return part.reduce(function (n, d) {
            return n + d[k];
          }, 0);
        },
        show = function (n) {
          return S.symbol[0] + cash.format(n) + S.symbol[1];
        };
      var a = sum('value'),
        b = sum('before');
      out.push({
        label: dayLabel(part[0].day),
        full: part[0].day + ' – ' + end.day,
        value: a,
        text: show(a),
        before: b,
        beforeText: part[0].day_before ? show(b) : '',
        beforeFull: part[0].day_before ? part[0].day_before + ' – ' + end.day_before : '',
      });
    }
    return out;
  }
  function seriesOf(days) {
    var out = { net: [], orders: [], average: [], profit: [], items: [] },
      size = sizeOf(days);
    for (var i = 0; i < days.length; i = i ? i + size : days.length % size || size) {
      var part = days.slice(i, i ? i + size : days.length % size || size),
        n = function (k) {
          return part.reduce(function (x, d) {
            return x + (d[k] || 0);
          }, 0);
        },
        net = n('value'),
        orders = n('orders');
      out.net.push(net);
      out.orders.push(orders);
      out.average.push(orders ? net / orders : 0);
      out.profit.push(n('profit'));
      out.items.push(n('items'));
    }
    return out;
  }
  function salesChart(box, title, legend, a, name) {
    var size = sizeOf(a.days),
      key = a.unit === 'month' ? 'month' : size === 28 ? 'weeks4' : size === 7 ? 'week' : size === 5 ? 'days5' : 'day',
      notes = [];
    title.textContent = word('js_by_' + key, { what: name });
    var points = weeks(a.days, a.unit),
      compare = !!a.range.cfrom;
    fill(
      legend,
      compare
        ? [
            add(el('span'), el('i', undefined, 'now'), spanText(a.range.from, a.range.to)),
            add(el('span'), el('i', undefined, 'then'), spanText(a.range.cfrom, a.range.cto)),
          ]
        : []
    );
    if (
      !points.some(function (p) {
        return p.value || p.before;
      })
    ) {
      fill(legend, []);
      fill(box, [noSales(a.last && !a.last.length)]);
      return;
    }
    timeChart(box, points, true, title.textContent, compare);
    if ((key === 'week' || key === 'days5') && a.days.length <= 100)
      notes.push(word(key === 'week' ? 'js_thin' : 'js_thin5'));
    if (key === 'weeks4' && a.days.length <= 750) notes.push(word('js_thin4'));
    if ((key === 'week' || key === 'weeks4') && a.days.length % size)
      notes.push(word(a.days.length % size === 1 ? 'js_first_part1' : 'js_first_part', { n: a.days.length % size }));
    if (compare && key === 'day' && a.uneven)
      notes.push(word(a.uneven > 0 ? 'js_uneven_more' : 'js_uneven_less', { n: Math.abs(a.uneven) }));
    if (notes.length) legend.append(sign(notes.join(' ')));
  }
  // Before the first sale it says what comes and what can be done now, later it leads to days that have some.
  function noSales(first) {
    return add(
      empty(
        word(first ? 'js_first_title' : 'js_no_sales'),
        first ? word('js_first_text') : word('js_no_sales_text'),
        'fa-line-chart'
      ),
      first && S.may.changeCost
        ? button(
            word('js_enter_costs'),
            function () {
              go('costs');
            },
            'main'
          )
        : when.period !== 'all'
          ? button(word('js_see_all_time'), function () {
              setDays({ period: 'all' });
            })
          : ''
    );
  }
  function dayReport(columns) {
    return make(
      '',
      Object.assign({ source: 'orders', by: 'day', columns: columns, sort: 'label', down: true }, asPeriod())
    );
  }
  // Exactly the orders a figure is made of.
  function orderReport(columns, sort, more) {
    return make(
      word('ready_orders'),
      Object.assign(
        { source: 'orders', by: 'order', columns: columns, sort: sort, down: true, statuses: S.roles.sale || [] },
        asPeriod(),
        more || {}
      )
    );
  }
  function loadOverview() {
    if (S.allowed.indexOf('orders') < 0) {
      root.querySelector('[data-page=overview]').replaceChildren(empty(word('js_nothing_found'), '', 'fa-lock'));
      return;
    }
    var mine = ++spanTurn;
    if (!$('tiles').children.length) {
      fill($('tiles'), bones(4, 'tall'));
      fill($('daily'), bones(1, 'chart'));
      fill($('top'), bones(6));
      fill($('last'), bones(5));
      fill($('times'), bones(5));
      fill($('attention'), bones(3));
    }
    read('overview', chosen()).then(function (a) {
      if (mine !== spanTurn) return;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      tell(a.range);
      var series = seriesOf(a.days);
      var acts = {
        net: function () {
          openReport(dayReport(['net', 'orders', 'total']));
        },
        profit: function () {
          go('profit');
        },
        orders: function () {
          openReport(orderReport(['date', 'name', 'state', 'net', 'total'], 'date'));
        },
        average: function () {
          openReport(orderReport(['net', 'date', 'name', 'items'], 'net'));
        },
        items: function () {
          openReport(ready.best());
        },
      };
      fill(
        $('tiles'),
        a.tiles.map(function (t) {
          return tile(t, series[t.id], acts[t.id]);
        })
      );
      salesChart($('daily'), $('dailytitle'), $('legend'), a, word('column_net'));
      var max = Math.max.apply(
        null,
        a.top
          .map(function (p) {
            return p.value;
          })
          .concat([1])
      );
      fill(
        $('top'),
        a.top.length
          ? a.top
              .map(function (p) {
                var i = el('i');
                i.style.width = Math.max(0, (p.value / max) * 100) + '%';
                return add(
                  el('div', undefined, 'rs-prod'),
                  picture(p.picture),
                  add(
                    el('div', undefined, 'mid'),
                    add(el('div', undefined, 'n'), productLink(p.pid, p.label)),
                    add(el('div', undefined, 't'), i)
                  ),
                  add(el('div', undefined, 'end'), el('b', p.text), el('span', word('js_sold', { n: p.items })))
                );
              })
              .concat([maybe([{ id: 'share', n: 2, text: '' }])])
          : [empty(word('js_best_none'), word('js_best_none_text'), 'fa-bar-chart')]
      );
      fill(
        $('last'),
        a.last.length
          ? a.last.map(orderLine)
          : [empty(word('js_no_orders'), word('js_no_orders_text'), 'fa-shopping-cart')]
      );
      drawTimes(a.times);
      drawAttention();
    });
  }
  function orderLine(o, plain) {
    var l = add(
      el('a', undefined, 'rs-order'),
      add(
        el('span', undefined, 'mid'),
        el('b', plain === true ? '#' + o.id : o.name || word('js_unnamed')),
        el('span', plain === true ? atTime(o.date) : '#' + o.id + ', ' + atTime(o.date), 'quiet')
      ),
      state(o.state),
      el('b', o.total, 'sum')
    );
    l.href = o.href;
    return l;
  }
  function drawTimes(times) {
    var max = Math.max.apply(
        null,
        times.map(function (r) {
          return Math.max.apply(null, r);
        })
      ),
      days = word('js_weekdays').split('|'),
      t = el('table', undefined, 'rs-heat'),
      h = el('tr'),
      b = el('tbody');
    h.append(el('td'));
    for (var k = 0; k < 6; k++) h.append(el('th', (k * 4 < 10 ? '0' : '') + k * 4 + ':00'));
    times.forEach(function (row, i) {
      var tr = add(el('tr'), el('th', days[i]));
      row.forEach(function (n, k) {
        var step = n ? Math.max(1, Math.ceil((n / max) * 5)) : 0,
          c = el('td', undefined, 's' + step),
          name = days[i] + ' ' + k * 4 + ':00–' + (k * 4 + 4) + ':00',
          text = name + ', ' + (n === 1 ? word('js_order') : word('js_orders', { n: n }));
        c.title = text;
        if (n) {
          var press = el('button', String(n));
          press.type = 'button';
          press.setAttribute('aria-label', text);
          press.addEventListener('click', function () {
            openReport(
              orderReport(['date', 'name', 'state', 'items', 'net', 'total'], 'date', {
                pick: { by: 'time', id: i + '-' + k, name: name },
              })
            );
          });
          c.append(press);
        }
        tr.append(c);
      });
      b.append(tr);
    });
    var key = add(el('div', undefined, 'rs-heatkey'), el('span', word('js_less')));
    for (k = 1; k < 6; k++) key.append(el('i', undefined, 's' + k));
    key.append(el('span', word('js_more')));
    fill($('times'), [add(t, add(el('thead'), h), b), key]);
  }
  function drawAttention() {
    read('notes').then(function (a) {
      if (a.error) {
        fill($('attention'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      var rank = { bad: 0, warn: 1, info: 2, good: 3 },
        list = a.notes.sort(function (x, y) {
          return rank[x.kind] - rank[y.kind];
        });
      fill(
        $('attention'),
        list.length ? list.map(noteOf) : [empty(word('js_no_notes'), word('js_no_notes_text'), 'fa-check')]
      );
      if (toNotes) {
        toNotes = false;
        $('attention').parentNode.scrollIntoView({ block: 'center' });
      }
    });
  }
  // One thing worth a look. It opens to the products behind it.
  function noteOf(n) {
    var v = n.values,
      part = word('note_' + n.id)
        .split('|')
        .map(function (t) {
          return t.replace(/\{(\d)\}/g, function (all, k) {
            return v[k] === undefined ? all : v[k];
          });
        }),
      d = el('details', undefined, 'rp-worth'),
      body = el('div'),
      ul = el('ul', undefined, 'rp-mini');
    function line(p) {
      ul.append(
        add(
          el('li'),
          productLink(p.pid, p.name || word('js_unnamed')),
          el(
            'span',
            word(p.b === 1 && T['js_n_' + n.id + '1'] ? 'js_n_' + n.id + '1' : 'js_n_' + n.id, { a: p.a, b: p.b }),
            'quiet'
          )
        )
      );
    }
    add(
      d,
      add(
        el('summary', undefined, 'rs-alert'),
        add(el('span', undefined, 'rs-mark ' + n.kind), icon(KIND[n.kind])),
        el('span', part[0], 'n'),
        el('b', Number(v[0]).toLocaleString())
      ),
      body
    );
    body.append(el('p', part[1], 'quiet'));
    if (n.list) {
      n.list.slice(0, 5).forEach(line);
      body.append(ul);
      if (n.list.length > 5) {
        var more = button(
          word('js_show_all', { n: n.list.length }),
          function () {
            more.remove();
            n.list.slice(5).forEach(line);
          },
          'bare'
        );
        body.append(more);
      }
    }
    if (leads[n.id]) body.append(button(word('js_see'), leads[n.id], 'bare'));
    return d;
  }
  function dayLabel(day) {
    return new Date(day + 'T00:00:00').toLocaleDateString(document.documentElement.lang || 'en', {
      month: 'short',
      day: 'numeric',
    });
  }
  $('allbest').addEventListener('click', function () {
    openReport(
      make(
        word('ready_best'),
        Object.assign(
          {
            source: 'orders',
            by: 'product',
            columns: ['net', 'items', 'orders', 'model', 'last'],
            sort: 'net',
            down: true,
          },
          asPeriod()
        )
      )
    );
  });

  // ---- ready reports ----
  function statusLike(pattern) {
    return S.statuses
      .filter(function (s) {
        return pattern.test(s.name);
      })
      .map(function (s) {
        return s.id;
      });
  }
  function make(name, definition) {
    return { id: 0, name: name, definition: definition, schedule: '', email: '', format: 'xlsx' };
  }
  var pics = {
    best: 'fa-trophy',
    month: 'fa-calendar',
    slow: 'fa-hourglass-half',
    low: 'fa-battery-quarter',
    return: 'fa-users',
    country: 'fa-globe',
    refund: 'fa-undo',
    orders: 'fa-list',
    coupon: 'fa-ticket',
    earn: 'fa-money',
    loss: 'fa-arrow-circle-down',
    lost: 'fa-level-down',
  };
  var ready = {
    // What a new report starts with.
    fresh: function () {
      if (S.allowed.indexOf('orders') < 0)
        return make('', {
          source: S.allowed[0],
          by: Object.keys(S.columns[S.allowed[0]])[0],
          period: '30d',
          columns: [],
          down: true,
        });
      return make('', {
        source: 'orders',
        by: 'product',
        period: '30d',
        columns: S.may.cost ? ['net', 'profit', 'margin', 'known', 'items'] : ['net', 'items', 'orders', 'last'],
        sort: 'net',
        down: true,
      });
    },
    best: function () {
      return make(word('ready_best'), {
        source: 'orders',
        by: 'product',
        period: '90d',
        columns: ['net', 'items', 'orders', 'model', 'last'],
        sort: 'net',
        down: true,
      });
    },
    lost: function () {
      return make(word('ready_lost'), {
        source: 'orders',
        by: 'product',
        period: 'this_month',
        compare: 'before',
        columns: ['change', 'net', 'was', 'changed', 'items'],
        conditions: [{ column: 'change', op: 'lte', value: -0.01 }],
        sort: 'change',
        down: false,
      });
    },
    earn: function () {
      return make(word('ready_earn'), {
        source: 'orders',
        by: 'product',
        period: '90d',
        columns: ['profit', 'margin', 'net', 'known', 'items'],
        sort: 'profit',
        down: true,
      });
    },
    month: function () {
      return make(word('ready_month'), {
        source: 'orders',
        by: 'month',
        period: 'this_year',
        columns: ['net', 'orders', 'average', 'refunds', 'total'],
        sort: 'label',
        down: true,
      });
    },
    coupon: function () {
      return make(word('ready_coupon'), {
        source: 'orders',
        by: 'coupon',
        period: 'this_year',
        columns: ['net', 'orders', 'couponsum', 'newbuyers', 'average'].concat(S.may.cost ? ['profit', 'known'] : []),
        sort: 'net',
        down: true,
      });
    },
    slow: function () {
      return make(word('ready_slow'), {
        source: 'products',
        by: 'product',
        period: '90d',
        columns: ['value', 'stock', 'model'],
        conditions: [
          { column: 'items', op: 'lte', value: 0 },
          { column: 'stock', op: 'gte', value: 1 },
        ],
        sort: 'value',
        down: true,
      });
    },
    return: function () {
      return make(word('ready_return'), {
        source: 'orders',
        by: 'customer',
        period: 'all',
        columns: ['net', 'orders', 'email', 'last'],
        conditions: [{ column: 'orders', op: 'gte', value: 2 }],
        sort: 'net',
        down: true,
      });
    },
    low: function () {
      return make(word('ready_low'), {
        source: 'products',
        by: 'product',
        period: '30d',
        columns: ['stock', 'items', 'model', 'enabled'],
        conditions: [{ column: 'stock', op: 'lte', value: 5 }],
        sort: 'stock',
        down: false,
      });
    },
    country: function () {
      return make(word('ready_country'), {
        source: 'orders',
        by: 'country',
        period: '90d',
        columns: ['net', 'orders', 'average', 'buyers'],
        sort: 'net',
        down: true,
      });
    },
    loss: function () {
      return make(word('ready_loss'), {
        source: 'orders',
        by: 'product',
        period: '90d',
        columns: ['profit', 'net', 'margin', 'known', 'items'],
        conditions: [{ column: 'profit', op: 'lte', value: -0.01 }],
        sort: 'profit',
        down: false,
      });
    },
    refund: function () {
      return make(word('ready_refund'), {
        source: 'orders',
        by: 'order',
        period: 'this_year',
        columns: ['date', 'name', 'state', 'refunds', 'total'],
        statuses: statusLike(/refund|revers|chargeback/i),
        sort: 'date',
        down: true,
      });
    },
    orders: function () {
      return make(word('ready_orders'), {
        source: 'orders',
        by: 'order',
        period: '30d',
        columns: ['date', 'name', 'state', 'items', 'net', 'total'],
        sort: 'date',
        down: true,
      });
    },
  };
  var readyKeys = Object.keys(ready).filter(function (k) {
      var d = ready[k]().definition;
      return (
        k !== 'fresh' &&
        S.allowed.indexOf(d.source) >= 0 &&
        (k !== 'refund' || d.statuses.length) &&
        (S.may.cost || (k !== 'earn' && k !== 'loss'))
      );
    }),
    readyDone = false;
  fill(
    $('ready'),
    readyKeys.map(function (k) {
      var b = el('button', undefined, 'rs-pick');
      b.type = 'button';
      b.dataset.key = k;
      b.addEventListener('click', function () {
        openReport(ready[k]());
      });
      return add(
        b,
        add(el('span', undefined, 'peek'), el('span', undefined, 'rs-bone')),
        add(
          el('span', undefined, 'foot'),
          icon(pics[k]),
          add(el('span'), el('b', word('ready_' + k)), el('span', word('ready_text_' + k), 'quiet'))
        )
      );
    })
  );
  function loadPeeks() {
    if (readyDone) return;
    readyDone = true;
    var defs = readyKeys.map(function (k) {
      var d = ready[k]().definition;
      if (k === 'orders' || k === 'refund') d.columns = ['total'];
      return d;
    });
    var noCost = false;
    read('peek', { reports: defs }).then(function (a) {
      readyKeys.forEach(function (k, i) {
        var box = $('ready').querySelector('[data-key=' + k + '] .peek'),
          r = a.reports && a.reports[i];
        if (
          r &&
          (k === 'loss' && noCost ? !r.lines.length : r.lines.length) &&
          (k === 'earn' || k === 'loss') &&
          r.lines.every(function (l) {
            return l[1] === '';
          })
        ) {
          if (k === 'earn') noCost = true;
          fill(box, [el('span', word('js_peek_unknown'), 'none')]);
          return;
        }
        if (!r || !r.lines.length) {
          fill(box, [el('span', word('js_peek_none'), 'none')]);
          return;
        }
        if (k === 'month') {
          var up = r.lines.slice().reverse(),
            top =
              Math.max.apply(
                null,
                up.map(function (l) {
                  return l[2];
                })
              ) || 1;
          fill(box, [
            add.apply(
              null,
              [el('span', undefined, 'mini')].concat(
                up.map(function (l) {
                  var c = el('i');
                  c.style.height = Math.max(3, (l[2] / top) * 100) + '%';
                  return c;
                })
              )
            ),
          ]);
          return;
        }
        var max =
            Math.max.apply(
              null,
              r.lines.slice(0, 4).map(function (l) {
                return l[2] || 0;
              })
            ) || 1,
          bars = k === 'best' || k === 'country' || k === 'return' || k === 'slow' || k === 'coupon' || k === 'earn';
        fill(
          box,
          r.lines.slice(0, 4).map(function (l) {
            var row = add(
              el('span', undefined, 'l'),
              el('span', l[0] || word('js_unnamed'), 'n'),
              el('span', l[1], 'v')
            );
            if (bars) {
              var f = el('i');
              f.style.width = Math.max(1, ((l[2] || 0) / max) * 100) + '%';
              row.append(f);
            }
            return row;
          })
        );
      });
    });
  }

  // ---- saved reports ----
  function about(d) {
    return (
      word('source_' + d.source) +
      ', ' +
      (d.source === 'orders' ? word('by_' + d.by).toLowerCase() + ', ' : '') +
      word('period_' + d.period).toLowerCase()
    );
  }
  function loadReports() {
    return ask('reports').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (!a.reports.length) {
        $('savedhead').hidden = true;
        fill($('saved'), [
          add(
            empty(word('js_none'), word('js_none_text'), 'fa-bookmark-o'),
            S.allowed.length
              ? button(
                  word('js_new'),
                  function () {
                    $('new').click();
                  },
                  'main'
                )
              : ''
          ),
        ]);
        return;
      }
      $('savedhead').hidden = false;
      fill($('saved'), [
        add.apply(
          null,
          [el('ul', undefined, 'rs-saved')].concat(
            a.reports.map(function (r) {
              var w = el('div', undefined, 'w'),
                name = el('button', r.name),
                acts = el('div', undefined, 'rs-acts'),
                go = function () {
                  openReport(r);
                };
              name.type = 'button';
              name.addEventListener('click', go);
              add(w, name, el('div', about(r.definition), 'quiet'));
              if (r.problem) w.append(add(el('div'), mark('bad', r.problem)));
              var state = el('div');
              if (r.schedule)
                state.append(
                  add(
                    el('span', undefined, 'rs-pill'),
                    icon('fa-envelope-o'),
                    word(r.schedule === 'daily' ? 'js_daily_mail' : 'js_' + r.schedule)
                  )
                );
              if (r.sent) state.append(el('div', word('js_last_sent', { date: r.sent.slice(0, 16) }), 'quiet'));
              if (S.canChange) {
                if (r.email)
                  acts.append(
                    button(
                      word('js_send'),
                      function (e) {
                        e.currentTarget.disabled = true;
                        ask('sendNow', { id: r.id }).then(function (a) {
                          loadReports();
                          say(a.error || word('js_sent'), a.error ? 'bad' : 'good');
                        });
                      },
                      'bare',
                      'fa-paper-plane-o'
                    )
                  );
                var sure = false;
                acts.append(
                  button(
                    word('js_delete'),
                    function (e) {
                      var b = e.currentTarget;
                      if (!sure) {
                        sure = true;
                        b.lastChild.textContent = word('js_sure');
                        b.addEventListener(
                          'blur',
                          function () {
                            sure = false;
                            b.lastChild.textContent = word('js_delete');
                          },
                          { once: true }
                        );
                        return;
                      }
                      b.disabled = true;
                      ask('remove', { id: r.id }).then(function (a) {
                        if (a.error) say(a.error, 'bad');
                        if (current && current.id === r.id) current.id = 0;
                        loadReports();
                      });
                    },
                    'bare danger',
                    'fa-trash-o'
                  )
                );
              }
              acts.append(button(word('js_open'), go));
              return add(el('li'), w, state, acts);
            })
          )
        ),
      ]);
    });
  }

  // ---- builder ----
  function open(report) {
    var d = report.definition;
    current = {
      id: report.id,
      sort: d.sort || '',
      down: !!d.down,
      schedule: report.schedule,
      email: report.email,
      format: report.format,
      pick: d.pick && d.pick.by ? d.pick : null,
      compare: d.compare || '',
    };
    options(
      $('source'),
      S.allowed.map(function (s) {
        return [s, word('source_' + s)];
      }),
      d.source
    );
    drawBy(d.by);
    options(
      $('period'),
      S.periods.map(function (p) {
        return [p, word('period_' + p)];
      }),
      d.period || '30d'
    );
    $('from').value = d.from || '';
    $('to').value = d.to || '';
    $('find').value = d.find || '';
    $('name').value = report.name;
    fill(
      $('statuses'),
      S.statuses.map(function (s) {
        var b = el('input');
        b.type = 'checkbox';
        b.value = s.id;
        b.checked = (d.statuses || []).indexOf(s.id) >= 0;
        b.addEventListener('change', run);
        return add(el('label', undefined, 'tick'), b, s.name);
      })
    );
    options(
      $('with'),
      ['none', 'before', 'year'].map(function (c) {
        return [c === 'none' ? '' : c, word('js_compare_' + c)];
      }),
      current.compare
    );
    setColumns(d.columns);
    conditions = (d.conditions || []).map(function (c) {
      return { column: c.column, op: c.op, value: c.value };
    });
    drawConditions();
    syncMenus();
    run();
  }
  function drawBy(value) {
    var list = Object.keys(S.columns[$('source').value] || {});
    options(
      $('by'),
      list.map(function (b) {
        return [b, word('by_' + b)];
      }),
      value
    );
    $('bybox').hidden = list.length < 2;
    syncMenus();
  }
  function known() {
    return S.columns[$('source').value][$('by').value];
  }
  function numeric() {
    return Object.keys(known()).filter(function (c) {
      return known()[c] === 'number' || known()[c] === 'money' || known()[c] === 'percent';
    });
  }
  var THEN = ['was', 'change', 'changed'];
  function comparable() {
    return known().was && $('period').value !== 'all';
  }
  function setColumns(list) {
    var all = Object.keys(known()),
      on = (list || []).filter(function (c) {
        return all.indexOf(c) >= 0;
      });
    if (!on.length) on = all.slice(0, 5);
    columns = on
      .concat(
        all.filter(function (c) {
          return on.indexOf(c) < 0;
        })
      )
      .map(function (id) {
        return { id: id, on: on.indexOf(id) >= 0 };
      });
    drawColumns();
  }
  var dragged = -1;
  function drawColumns() {
    fill(
      $('cols'),
      columns.map(function (c, i) {
        var li = el('li'),
          b = el('input');
        b.type = 'checkbox';
        b.checked = c.on;
        li.draggable = true;
        li.dataset.column = c.id;
        b.addEventListener('change', function () {
          c.on = b.checked;
          if (
            !columns.some(function (x) {
              return x.on;
            })
          ) {
            c.on = b.checked = true;
            return;
          }
          run();
        });
        add(li, icon('fa-bars'), add(el('label', undefined, 'tick'), b, word('column_' + c.id)));
        li.addEventListener('dragstart', function (e) {
          dragged = i;
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', c.id);
        });
        li.addEventListener('dragover', function (e) {
          if (dragged >= 0) {
            e.preventDefault();
            li.className = 'over';
          }
        });
        li.addEventListener('dragleave', function () {
          li.className = '';
        });
        li.addEventListener('dragend', function () {
          dragged = -1;
        });
        li.addEventListener('drop', function (e) {
          e.preventDefault();
          if (dragged < 0 || dragged === i) return;
          var m = columns.splice(dragged, 1)[0];
          columns.splice(i, 0, m);
          dragged = -1;
          drawColumns();
          run();
        });
        [
          [-1, 'fa-angle-up', 'up'],
          [1, 'fa-angle-down', 'down'],
        ].forEach(function (m) {
          var move = add(el('button'), icon(m[1]));
          move.type = 'button';
          move.id = 'wgrs-move-' + c.id + '-' + m[2];
          move.disabled = !columns[i + m[0]];
          move.setAttribute('aria-label', word('js_' + m[2], { name: word('column_' + c.id) }));
          move.addEventListener('click', function () {
            var other = columns[i + m[0]];
            columns[i + m[0]] = c;
            columns[i] = other;
            drawColumns();
            run();
            var same = document.getElementById(move.id);
            (same.disabled
              ? document.getElementById('wgrs-move-' + c.id + '-' + (m[2] === 'up' ? 'down' : 'up'))
              : same
            ).focus();
          });
          li.append(move);
        });
        return li;
      })
    );
  }
  function drawConditions() {
    var list = numeric();
    conditions = conditions.filter(function (c) {
      return list.indexOf(c.column) >= 0;
    });
    fill(
      $('conditions'),
      conditions.map(function (c, i) {
        var col = el('select'),
          op = el('select'),
          val = el('input');
        options(
          col,
          list.map(function (x) {
            return [x, word('column_' + x)];
          }),
          c.column
        );
        options(
          op,
          [
            ['gte', word('js_gte')],
            ['lte', word('js_lte')],
            ['ne', word('js_ne')],
          ],
          c.op
        );
        val.type = 'number';
        val.step = 'any';
        val.value = c.value;
        [
          [col, 'js_c_column'],
          [op, 'js_c_op'],
          [val, 'js_c_value'],
        ].forEach(function (x) {
          x[0].setAttribute('aria-label', word(x[1]));
          x[0].addEventListener('change', function () {
            c.column = col.value;
            c.op = op.value;
            c.value = val.value;
            run();
          });
        });
        return add(
          el('div', undefined, 'rs-cond'),
          col,
          op,
          val,
          button(
            word('js_remove'),
            function () {
              conditions.splice(i, 1);
              drawConditions();
              run();
            },
            'bare danger',
            'fa-times'
          )
        );
      })
    );
    $('condition').disabled = conditions.length >= 5 || !list.length;
  }
  $('condition').addEventListener('click', function () {
    conditions.push({ column: numeric()[0], op: 'gte', value: 1 });
    drawConditions();
    run();
  });
  function definition() {
    return {
      source: $('source').value,
      by: $('by').value,
      period: $('period').value,
      from: $('from').value,
      to: $('to').value,
      find: $('find').value,
      statuses: Array.prototype.filter
        .call($('statuses').querySelectorAll('input'), function (b) {
          return b.checked;
        })
        .map(function (b) {
          return Number(b.value);
        }),
      columns: columns
        .filter(function (c) {
          return c.on;
        })
        .map(function (c) {
          return c.id;
        }),
      conditions: conditions.filter(function (c) {
        return c.value !== '';
      }),
      sort: current.sort,
      down: current.down,
      pick: current.pick || {},
      compare: comparable() ? $('with').value : '',
    };
  }
  function run() {
    if (
      $('with').value &&
      comparable() &&
      !columns.some(function (c) {
        return c.on && THEN.indexOf(c.id) >= 0;
      })
    ) {
      $('with').value = '';
      syncMenus();
    }
    var mine = ++turn,
      d = definition();
    keepAddress();
    root.querySelectorAll('[data-days]').forEach(function (b) {
      b.hidden = d.period !== 'custom';
    });
    $('statusword').textContent = statusWord(d.statuses);
    $('colword').textContent = word('js_some_of', { n: d.columns.length, all: columns.length });
    $('withbox').hidden = !comparable();
    $('turnbox').hidden = !d.compare;
    drawChips(d);
    $('condword').textContent = d.conditions.length || word('js_no');
    $('count').textContent = word('js_loading');
    $('out').classList.add('rs-busy');
    read('preview', d).then(function (a) {
      if (mine !== turn) return;
      $('out').classList.remove('rs-busy');
      $('csv').disabled = $('xlsx').disabled = !a.count;
      if (a.error) {
        $('count').textContent = '';
        $('chartbox').hidden = true;
        fill($('strip'), []);
        fill($('out'), [
          add(
            empty(word('js_problem'), a.error, 'fa-exclamation-triangle'),
            button(word('js_retry'), run, 'main')
          ),
        ]);
        return;
      }
      current.sort = a.definition.sort;
      current.down = a.definition.down;
      if ($('with').value !== a.definition.compare && comparable()) {
        $('with').value = a.definition.compare;
        $('turnbox').hidden = !a.definition.compare;
        syncMenus();
      }
      keepAddress();
      $('title').textContent =
        a.range && a.range.from
          ? spanText(a.range.from, a.range.to) +
            (a.range.cfrom ? word('js_against', { days: spanText(a.range.cfrom, a.range.cto) }) : '')
          : word('period_' + a.definition.period);
      drawTurn(a.definition);
      $('count').textContent =
        a.rows.length < a.count
          ? word('js_first', { shown: a.rows.length, n: a.count })
          : a.count === 1
            ? word('js_line')
            : word('js_lines', { n: a.count });
      drawStrip(a);
      drawChart(a);
      if (!a.count) {
        var narrow = d.conditions.length || d.statuses.length || d.find || current.pick;
        fill($('out'), [
          narrow
            ? add(empty(word('js_empty'), word('js_empty_text')), button(word('js_clear_filters'), clearFilters))
            : empty(
                word(d.source === 'orders' ? 'js_no_sales' : 'js_empty'),
                word(d.source === 'orders' ? 'js_no_sales_text' : '')
              ),
        ]);
        return;
      }
      var ids = ['label'].concat(a.definition.columns),
        types = known(),
        num = function (id) {
          return types[id] === 'number' || types[id] === 'money' || types[id] === 'percent' ? 'num' : '';
        };
      var h = el('tr'),
        b = el('tbody'),
        f = el('tr');
      ids.forEach(function (id) {
        var active = current.sort === id,
          cell = el('th', undefined, num(id)),
          s = el('button', id === 'label' ? word('by_' + a.definition.by) : word('column_' + id));
        s.type = 'button';
        s.id = 'wgrs-sort-' + id;
        if (T['explain_' + id]) s.title = T['explain_' + id];
        if (active) s.append(icon(current.down ? 'fa-long-arrow-down' : 'fa-long-arrow-up'));
        cell.setAttribute('aria-sort', active ? (current.down ? 'descending' : 'ascending') : 'none');
        s.addEventListener('click', function () {
          current.down = active ? !current.down : num(id) !== '';
          current.sort = id;
          run();
        });
        h.append(add(cell, s));
      });
      var main = largest(a);
      a.rows.forEach(function (row, r) {
        b.append(
          add.apply(
            null,
            [el('tr')].concat(
              row.map(function (v, i) {
                return cellOf(a, r, i, v, ids, types, num, main);
              })
            )
          )
        );
      });
      var allKnown = a.totals[a.definition.columns.indexOf('known')];
      f.append(el('td', word(a.definition.by === 'category' ? 'js_cat_twice' : 'js_all')));
      a.totals.forEach(function (v, i) {
        f.append(
          el(
            'td',
            v === '' && a.definition.by !== 'category' && isSecret(ids[i + 1]) && allKnown !== '100%'
              ? word('js_notknown')
              : signed(ids[i + 1], v, 0),
            num(ids[i + 1])
          )
        );
      });
      // Money of one part of the sales stands next to how large that part is.
      var had = document.activeElement && document.activeElement.id;
      fill(
        $('out'),
        [
          edge(
            add(
              el('div', undefined, 'rs-scroll rs-stick'),
              add(el('table'), add(el('thead'), h), b, add(el('tfoot'), f))
            )
          ),
        ].concat(a.maybe.length ? [maybe(a.maybe, word('maybe_days'))] : [], explained(a.definition.columns))
      );
      if (had && /^wgrs-sort-/.test(had) && document.getElementById(had)) document.getElementById(had).focus();
    });
  }
  // The column the bars in the table stand for, with its largest value.
  function largest(a) {
    var cols = a.definition.columns,
      types = known(),
      id =
        cols.indexOf(current.sort) >= 0 && numeric().indexOf(current.sort) >= 0
          ? current.sort
          : cols.filter(function (c) {
              return types[c] === 'money';
            })[0],
      at = cols.indexOf(id);
    return at < 0 || a.definition.by === 'order'
      ? { at: -1 }
      : {
          at: at,
          max:
            Math.max.apply(
              null,
              a.values.map(function (v) {
                return Math.abs(Number(v[at]) || 0);
              })
            ) || 1,
        };
  }
  // The name in a line leads to its own page, its order, or the orders behind it.
  function lead(a, r, text) {
    var id = a.ids[r],
      by = a.definition.by,
      source = a.definition.source;
    if (by === 'product') return productLink(Number(id), text);
    if (by === 'customer')
      return source === 'customers' && !a.values[r].some(Boolean) ? el('span', text) : customerLink(id, text);
    if (by === 'order') {
      if (!a.order) return el('span', text);
      var l = el('a', text, 'rp-link');
      l.href = a.order + encodeURIComponent(id);
      return l;
    }
    if (source !== 'orders') return el('span', text);
    var b = el('button', text, 'rp-link');
    b.type = 'button';
    b.addEventListener('click', function () {
      openReport(behind(a.definition, { by: by, id: id, name: text }));
    });
    return b;
  }
  function behind(d, pick) {
    var back = d.columns.indexOf('refunds') >= 0 || d.columns.indexOf('total') >= 0,
      own = pick.by === 'status' ? [] : (S.roles.sale || []).concat(back ? S.roles.refund || [] : []);
    return make(word('ready_orders'), {
      source: 'orders',
      by: 'order',
      period: d.period,
      from: d.from,
      to: d.to,
      statuses: d.statuses.length ? d.statuses : own,
      columns: ['date', 'name', 'state', 'items', 'net', 'total'],
      sort: 'date',
      down: true,
      pick: pick,
    });
  }
  function same(a, b) {
    return (
      a.length === b.length &&
      a.every(function (x) {
        return b.indexOf(x) >= 0;
      })
    );
  }
  // Statuses as one word where they are exactly those that count.
  function statusWord(list) {
    var sale = S.roles.sale || [],
      back = S.roles.refund || [],
      known = S.statuses.map(function (s) {
        return s.id;
      });
    sale = sale.filter(function (x) {
      return known.indexOf(x) >= 0;
    });
    back = back.filter(function (x) {
      return known.indexOf(x) >= 0;
    });
    if (!list.length) return word('js_any');
    if (same(list, sale)) return word('js_st_sale');
    if (same(list, back)) return word('js_st_refund');
    if (same(list, sale.concat(back))) return word('js_st_both');
    return list.length === 1
      ? S.statuses
          .filter(function (s) {
            return s.id === list[0];
          })
          .map(function (s) {
            return s.name;
          })[0]
      : word('js_some_of', { n: list.length, all: S.statuses.length });
  }
  // What narrows the report, in words, each to be taken off alone.
  function drawChips(d) {
    var p = current.pick,
      out = [];
    function chip(name, value, off) {
      var x = add(el('button'), icon('fa-times'));
      x.type = 'button';
      x.setAttribute('aria-label', word('js_take_off', { name: name + ' ' + value }));
      x.addEventListener('click', off);
      out.push(add(el('span', undefined, 'rp-chip'), el('span', name), el('b', value), x));
    }
    if (p)
      chip(word('by_' + p.by), p.name || p.id, function () {
        current.pick = null;
        run();
      });
    if (d.statuses.length)
      chip(word('column_state'), statusWord(d.statuses), function () {
        $('statuses')
          .querySelectorAll('input')
          .forEach(function (i) {
            i.checked = false;
          });
        run();
      });
    conditions.forEach(function (c, i) {
      if (c.value === '') return;
      var fell = c.column === 'change' && Number(c.value) === -0.01 && c.op === 'lte',
        rose = c.column === 'change' && Number(c.value) === 0.01 && c.op === 'gte';
      chip(
        word('column_' + c.column),
        fell
          ? word('js_turn_fell').toLowerCase()
          : rose
            ? word('js_turn_rose').toLowerCase()
            : word('js_' + c.op) + ' ' + Number(c.value).toLocaleString(),
        function () {
          conditions.splice(i, 1);
          drawConditions();
          run();
        }
      );
    });
    if (d.find)
      chip(word('js_found'), d.find, function () {
        $('find').value = '';
        run();
      });
    $('pick').hidden = !out.length;
    fill($('pick'), out);
  }
  function clearFilters() {
    current.pick = null;
    conditions = [];
    $('find').value = '';
    $('statuses')
      .querySelectorAll('input')
      .forEach(function (i) {
        i.checked = false;
      });
    drawConditions();
    run();
  }
  // Rose or fell, for a report that is compared.
  function drawTurn(d) {
    var c = d.conditions.filter(function (x) {
        return x.column === 'change';
      })[0],
      now = !c ? 'all' : c.op === 'lte' ? 'fell' : 'rose';
    fill(
      $('turn'),
      ['all', 'fell', 'rose'].map(function (k) {
        var b = el('button', word('js_turn_' + k));
        b.type = 'button';
        b.id = 'wgrs-turn-' + k;
        b.setAttribute('aria-pressed', String(k === now));
        b.addEventListener('click', function () {
          conditions = conditions.filter(function (x) {
            return x.column !== 'change';
          });
          if (k !== 'all') {
            conditions.push({ column: 'change', op: k === 'fell' ? 'lte' : 'gte', value: k === 'fell' ? -0.01 : 0.01 });
            current.sort = 'change';
            current.down = k === 'rose';
          }
          drawConditions();
          run();
          document.getElementById(b.id).focus();
        });
        return b;
      })
    );
  }
  function isSecret(id) {
    return id === 'cost' || id === 'profit' || id === 'margin';
  }
  function signed(id, text, value) {
    return (id === 'change' || id === 'changed') &&
      text !== '' &&
      String(text).charAt(0) !== '-' &&
      !/^[^\d]*0([.,]0+)?[^\d]*$/.test(text)
      ? '+' + text
      : String(text);
  }
  // A report has an address of its own, so it can be sent, kept, and found again with the back button.
  function packed() {
    var text = '';
    new TextEncoder()
      .encode(JSON.stringify({ n: $('name').value, i: current.id, d: definition() }))
      .forEach(function (x) {
        text += String.fromCharCode(x);
      });
    return btoa(text).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  var address = '',
    quiet = false;
  function keepAddress() {
    address = packed();
    if (!quiet && /^#builder/.test(location.hash))
      history.replaceState(null, '', location.href.split('#')[0] + '#builder/' + address);
  }
  function openAddress(id) {
    var a = null;
    if (id ? id === address && current : current) {
      if (!id) keepAddress();
      return;
    }
    try {
      a = JSON.parse(
        new TextDecoder().decode(
          Uint8Array.from(atob(id.replace(/-/g, '+').replace(/_/g, '/')), function (c) {
            return c.charCodeAt(0);
          })
        )
      );
    } catch (e) {
      a = null;
    }
    if (
      !a ||
      !a.d ||
      S.allowed.indexOf(a.d.source) < 0 ||
      !S.columns[a.d.source][a.d.by] ||
      !Array.isArray(a.d.columns) ||
      (a.d.conditions && !Array.isArray(a.d.conditions)) ||
      (a.d.statuses && !Array.isArray(a.d.statuses))
    ) {
      open(ready.fresh());
      return;
    }
    var r = make(String(a.n || '').slice(0, 100), a.d);
    if (!(Number(a.i) > 0)) {
      open(r);
      return;
    }
    // A saved one keeps its plan.
    ask('reports').then(function (b) {
      var kept = (b.reports || []).filter(function (x) {
        return x.id === Number(a.i);
      })[0];
      open(kept ? Object.assign({}, kept, { definition: a.d, name: r.name }) : r);
    });
  }
  $('name').addEventListener('change', keepAddress);
  function explained(columns) {
    var list = columns.filter(function (c) {
      return T['explain_' + c];
    });
    if (!list.length) return [];
    var dl = el('dl');
    list.forEach(function (c) {
      add(dl, el('dt', word('column_' + c)), el('dd', word('explain_' + c)));
    });
    return [add(el('details', undefined, 'rp-explain'), el('summary', word('js_explain')), dl)];
  }
  function cellOf(a, r, i, v, ids, types, num, main) {
    var td = el('td', undefined, num(ids[i]));
    if (!i) {
      td.title = v;
      add(
        td,
        add.apply(
          null,
          [el('span', undefined, 'first')].concat(a.pictures.length ? [picture(a.pictures[r])] : [], [
            lead(a, r, String(v || word('js_unnamed'))),
          ])
        )
      );
      return td;
    }
    if (ids[i] === 'state') return add(td, state(v));
    if (v === '' && isSecret(ids[i])) {
      var part = a.values[r][a.definition.columns.indexOf('known')];
      if (part !== null && part < 100) {
        td.classList.add('rp-mute');
        v = word('js_notknown');
      }
    }
    if (ids[i] === 'changed' && v === '' && Number(a.values[r][a.definition.columns.indexOf('net')]) > 0) {
      td.classList.add('rp-mute');
      v = word('js_new_now');
    }
    if (ids[i] === 'known' && a.values[r][i - 1] !== null && Number(a.values[r][i - 1]) < 100)
      td.classList.add('rp-warn');
    if (
      (ids[i] === 'change' || ids[i] === 'changed') &&
      a.maybeColumns.indexOf(ids[i]) < 0 &&
      Number(a.values[r][i - 1]) < 0
    )
      td.classList.add('zero');
    if (ids[i] === 'stock' && Number(a.values[r][i - 1]) <= 0) td.classList.add('zero');
    td.append(el('span', signed(ids[i], v)));
    if (i - 1 === main.at) {
      var value = Number(a.values[r][i - 1]),
        bar = el('i', undefined, 'cellbar' + (value < 0 ? ' lost' : ''));
      bar.style.width = (Math.abs(value) / main.max) * 100 + '%';
      td.classList.add('hasbar');
      td.append(bar);
    }
    return td;
  }
  function drawStrip(a) {
    var cols = a.definition.columns,
      out = [add(el('div'), el('dt', word('js_total_lines')), el('dd', a.count.toLocaleString()))];
    cols.forEach(function (c, i) {
      if (a.totals[i] !== '' && a.totals[i] !== null && out.length < 5)
        out.push(add(el('div'), el('dt', word('column_' + c)), el('dd', signed(c, a.totals[i]))));
      else if (
        a.totals[i] === '' &&
        isSecret(c) &&
        a.definition.by !== 'category' &&
        a.totals[cols.indexOf('known')] !== '100%' &&
        a.totals[cols.indexOf('known')] !== '' &&
        out.length < 5
      )
        out.push(add(el('div'), el('dt', word('column_' + c)), el('dd', word('js_notknown'))));
    });
    fill($('strip'), a.count ? out : []);
  }
  var hideChart = false;
  $('charttoggle').addEventListener('click', function () {
    hideChart = !hideChart;
    run();
  });
  // A chart only where it shows the whole truth: every day or month, or really the ten largest.
  function drawChart(a) {
    var types = known(),
      cols = a.definition.columns,
      by = a.definition.by,
      time = by === 'day' || by === 'week' || by === 'month';
    // A bar has a length, so one picture holds values above zero or values below it, never both.
    function sign(c) {
      var k = cols.indexOf(c),
        list = a.values.map(function (v) {
          return Number(v[k]) || 0;
        });
      return list.every(function (v) {
        return v >= 0;
      })
        ? 1
        : list.every(function (v) {
              return v <= 0;
            })
          ? -1
          : 0;
    }
    function fit(type) {
      return cols.filter(function (c) {
        return types[c] === type && (time ? sign(c) === 1 || sign(c) === 0 : sign(c));
      })[0];
    }
    var m =
        !time &&
        cols.indexOf(current.sort) >= 0 &&
        (types[current.sort] === 'money' || types[current.sort] === 'number') &&
        sign(current.sort)
          ? current.sort
          : fit('money') || fit('number'),
      way = m && !time ? sign(m) : 1;
    var all = a.rows.length === a.count,
      at = m ? cols.indexOf(m) : -1,
      fits = m && by !== 'order' && a.count > 1 && (all || (!time && current.sort === m && current.down === way > 0));
    $('charttoggle').hidden = !fits;
    $('charttoggle').textContent = word(hideChart ? 'js_chart_off' : 'js_chart_on');
    $('chartbox').hidden = !fits || hideChart;
    if (!fits || hideChart) return;
    var points = a.rows.map(function (r, i) {
      return { label: r[0] || word('js_unnamed'), value: Number(a.values[i][at]) || 0, text: r[at + 1] };
    });
    if (time) {
      points.sort(function (x, y) {
        return x.label < y.label ? -1 : 1;
      });
      var has = {},
        full = [],
        p = points[0].label.split('-').map(Number),
        end = points[points.length - 1].label;
      points.forEach(function (x) {
        has[x.label] = x;
      });
      for (var k = 0; k < 1200; k++) {
        var when =
            by === 'month'
              ? new Date(Date.UTC(p[0], p[1] - 1 + k, 1))
              : new Date(Date.UTC(p[0], p[1] - 1, p[2] + k * (by === 'week' ? 7 : 1))),
          key = when.toISOString().slice(0, by === 'month' ? 7 : 10);
        full.push(has[key] || { label: key, value: 0, text: '0' });
        if (key >= end) break;
      }
      full.forEach(function (x) {
        x.full = x.label;
        x.label =
          by !== 'month'
            ? dayLabel(x.label)
            : new Date(x.label + '-01T00:00:00').toLocaleDateString(document.documentElement.lang || 'en', {
                month: 'short',
                year: '2-digit',
              });
      });
      $('charttitle').textContent = word('js_over_time', { column: word('column_' + m) });
      timeChart($('chart'), full, types[m] === 'money', $('charttitle').textContent);
    } else {
      points = points
        .filter(function (p) {
          return p.text !== '';
        })
        .map(function (p) {
          p.value *= way;
          return p;
        })
        .sort(function (x, y) {
          return y.value - x.value;
        });
      $('charttitle').textContent = word(points.length > 10 ? 'js_top' : 'js_each', { column: word('column_' + m) });
      barList($('chart'), points.slice(0, 10), true);
      if (way < 0)
        $('chart')
          .querySelectorAll('.t i')
          .forEach(function (i) {
            i.className = 'lost';
          });
    }
  }
  $('source').addEventListener('change', function () {
    drawBy();
    setColumns();
    conditions = [];
    current.sort = '';
    drawConditions();
    run();
  });
  $('by').addEventListener('change', function () {
    setColumns(
      columns
        .filter(function (c) {
          return c.on;
        })
        .map(function (c) {
          return c.id;
        })
    );
    current.sort = '';
    current.down = true;
    drawConditions();
    run();
  });
  $('with').addEventListener('change', function () {
    var on = this.value !== '';
    columns = columns.filter(function (c) {
      return THEN.indexOf(c.id) < 0;
    });
    var at =
      columns
        .map(function (c) {
          return c.id;
        })
        .indexOf('net') + 1;
    columns.splice.apply(
      columns,
      [on ? at : columns.length, 0].concat(
        THEN.map(function (id) {
          return { id: id, on: on };
        })
      )
    );
    if (!on) {
      conditions = conditions.filter(function (c) {
        return THEN.indexOf(c.column) < 0;
      });
      if (THEN.indexOf(current.sort) >= 0) {
        current.sort = 'net';
        current.down = true;
      }
      drawConditions();
    }
    drawColumns();
    run();
  });
  ['period', 'from', 'to'].forEach(function (id) {
    $(id).addEventListener('change', run);
  });
  var wait;
  $('find').addEventListener('input', function () {
    clearTimeout(wait);
    wait = setTimeout(run, 350);
  });
  $('new').addEventListener('click', function () {
    openReport(ready.fresh());
    $('name').focus();
  });
  // Only one filter is open at a time, and a click elsewhere or Escape closes it.
  var pops = root.querySelectorAll('details.rs-filter');
  document.addEventListener('click', function (e) {
    var path = e.composedPath();
    pops.forEach(function (p) {
      if (p.open && path.indexOf(p) < 0) p.open = false;
    });
  });
  pops.forEach(function (p) {
    p.addEventListener('toggle', function () {
      var pop = p.querySelector('.rs-pop');
      pop.style.left = '0';
      pop.style.right = 'auto';
      if (p.open && pop.getBoundingClientRect().right > document.documentElement.clientWidth - 8) {
        pop.style.left = 'auto';
        pop.style.right = '0';
      }
    });
  });
  pops.forEach(function (p) {
    p.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        p.open = false;
        p.querySelector('summary').focus();
      }
    });
  });

  // ---- saving ----
  $('keep').addEventListener('click', function () {
    $('name2').value = $('name').value;
    $('schedule').value = current.schedule;
    $('email').value = current.email;
    $('format').value = current.format;
    $('saveerror').hidden = true;
    $('dialog').showModal();
  });
  $('cancel').addEventListener('click', function () {
    $('dialog').close();
  });
  $('dialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      $('save').disabled = true;
      ask('save', {
        id: current.id,
        name: $('name2').value,
        definition: definition(),
        schedule: $('schedule').value,
        email: $('email').value,
        format: $('format').value,
      }).then(function (a) {
        $('save').disabled = false;
        if (a.error) {
          $('saveerror').textContent = a.error;
          $('saveerror').hidden = false;
          return;
        }
        current.id = a.id;
        current.schedule = $('schedule').value;
        current.email = $('email').value;
        current.format = $('format').value;
        $('name').value = $('name2').value;
        keepAddress();
        $('dialog').close();
        say(word('js_saved'));
        window.scrollTo(0, 0);
      });
    });
  ['csv', 'xlsx'].forEach(function (format) {
    $(format).addEventListener('click', function () {
      var text = '';
      new TextEncoder().encode(JSON.stringify(definition())).forEach(function (x) {
        text += String.fromCharCode(x);
      });
      var form = el('form');
      form.method = 'post';
      form.action = S.urls.download;
      form.hidden = true;
      [
        ['definition', btoa(text).replace(/\+/g, '-').replace(/\//g, '_')],
        ['format', format],
        ['name', $('name').value],
      ].forEach(function (p) {
        var i = el('input');
        i.type = 'hidden';
        i.name = p[0];
        i.value = p[1];
        form.append(i);
      });
      document.body.append(form);
      form.submit();
      form.remove();
    });
  });

  // ---- what is worth a look ----
  var leads = {
    slow: function () {
      openReport(ready.slow());
    },
    away: function () {
      openReport(
        make(word('note_away').split('|')[0], {
          source: 'orders',
          by: 'customer',
          period: 'all',
          columns: ['last', 'orders', 'net', 'email'],
          conditions: [{ column: 'orders', op: 'gte', value: 3 }],
          sort: 'last',
          down: false,
        })
      );
    },
    soon: function () {
      go('stock');
    },
  };

  if (S.canChange && S.may.changeCost) wipe($('wipe'));
  else $('wipebox').remove();
  if (!S.canChange) {
    $('keep').hidden = $('cronbox').hidden = true;
    say(word('js_read_only'), 'info');
  }
  $('cron').textContent = S.cron;
  if (!S.allowed.length) {
    $('new').hidden = true;
  }
  if (S.broken) say(S.broken, 'bad');
  window.WGRS = {
    S: S,
    T: T,
    root: root,
    $: $,
    el: el,
    add: add,
    fill: fill,
    icon: icon,
    word: word,
    button: button,
    mark: mark,
    twice: twice,
    inside: inside,
    say: say,
    could: could,
    href: href,
    when: atTime,
    clock: clock,
    wipe: wipe,
    to: to,
    empty: empty,
    options: options,
    ask: ask,
    read: read,
    picture: picture,
    state: state,
    bones: bones,
    spark: spark,
    barList: barList,
    pages: pages,
    go: go,
    chosen: chosen,
    asPeriod: asPeriod,
    tell: tell,
    tile: tile,
    seriesOf: seriesOf,
    salesChart: salesChart,
    orderLine: orderLine,
    productLink: productLink,
    customerLink: customerLink,
    linkTo: linkTo,
    openReport: openReport,
    make: make,
    behind: behind,
    longDay: longDay,
    dayReport: dayReport,
    orderReport: orderReport,
    ready: ready,
    spanText: spanText,
    edge: edge,
    maybe: maybe,
    badge: badge,
    sign: sign,
    noSales: noSales,
    maybeMark: maybeMark,
    reasonOf: reasonOf,
    back: function () {
      forward = false;
      history.length > 1 ? history.back() : go('overview');
    },
  };
  // A link may name the page. The other parts of the program are there first.
  setTimeout(function () {
    route();
    if (S.allowed.indexOf('orders') >= 0)
      setTimeout(function () {
        look('on').then(function (changed) {
          if (changed && !$('bar').hidden) route();
        });
      }, 1500);
  }, 0);
});
