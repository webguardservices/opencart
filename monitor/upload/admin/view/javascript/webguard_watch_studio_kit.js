// WebGuard kit: the parts every WebGuard extension shares. Each extension carries its own copy.
// Made by tools/kit.py from Report Studio. Copyright (C) 2026 WebGuard Services.
window.WebGuardKit = window.WebGuardKit || function (S, root, prefix) {
  var T = S.text;
  function $(id) { return document.getElementById(prefix + '-' + id); }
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
  return { $: $, el: el, add: add, fill: fill, icon: icon, word: word, button: button, mark: mark, say: say, could: could, href: href, when: atTime, clock: clock, twice: twice, wipe: wipe, to: to, inside: inside, empty: empty, options: options, ask: ask, short: short, timeChart: timeChart, barList: barList, spark: spark, picture: picture, state: state, bones: bones, syncMenus: syncMenus, help: helpMe, fixit: fixButton };
};
