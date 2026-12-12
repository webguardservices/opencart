// WebGuard Home. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wgho-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wgho'),
    K = WebGuardKit(S, root, 'wgho');
  var $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    empty = K.empty,
    ask = K.ask;
  var ICON = {
    store: 'fa-shopping-basket',
    reports: 'fa-bar-chart',
    mail: 'fa-envelope',
    seo: 'fa-search',
    watch: 'fa-eye',
    health: 'fa-heartbeat',
    products: 'fa-tags',
  };
  var NAME = { store: word('home_store') },
    HREF = {};
  S.tools.forEach(function (t) {
    NAME[t.tool] = t.name;
    HREF[t.tool] = t.href;
  });
  var lang = document.documentElement.lang || 'en';
  function link(text, href, cls, pic) {
    var a = el('a', undefined, cls || 'btn2');
    a.href = href;
    if (pic) a.append(icon(pic));
    a.append(el('span', text));
    return a;
  }
  // Text with two forms, "one|many", by the first number.
  function count(key, list) {
    var t = word(key).split('|');
    return (Number(list[0]) === 1 ? t[0] : t[1] || t[0]).replace(/\{(\d)\}/g, function (all, i) {
      return list[i] === undefined ? all : typeof list[i] === 'number' ? list[i].toLocaleString(lang) : list[i];
    });
  }
  function orders(n) {
    return count('home_orders', [n]);
  }
  function at(day) {
    var p = day.split('-');
    return new Date(+p[0], p[1] - 1, +p[2]);
  }
  function shortDay(day) {
    return at(day).toLocaleDateString(lang, { month: 'short', day: 'numeric' });
  }
  function longDay(day) {
    return at(day).toLocaleDateString(lang, { weekday: 'long', month: 'long', day: 'numeric' });
  }
  function keep(key, value) {
    try {
      if (value === undefined) return localStorage.getItem('webguard_home_' + key);
      localStorage.setItem('webguard_home_' + key, value);
    } catch (e) {
      return null;
    }
  }
  // Kept in this browser, apart for each person who signs in.
  // A tool opens with the days the number is about, as a press on the same number there would choose them.
  function withDays(a, tool, days) {
    if (days)
      a.addEventListener('click', function () {
        try {
          if (tool === 'reports')
            localStorage.setItem(
              'wgrs-days',
              JSON.stringify(
                Object.assign(JSON.parse(localStorage.getItem('wgrs-days') || '{}') || {}, { days: days, period: '' })
              )
            );
          else if (tool === 'watch' || tool === 'mail')
            localStorage.setItem(tool === 'watch' ? 'wgws-days' : 'wgms-days', String(days));
        } catch (e) {
          /* the tool opens with the days it had */
        }
      });
    return a;
  }
  // The one mark for what is not known for sure, as in Reports.
  function reasonOf(m) {
    return word(m.n === 1 && S.text['maybe_' + m.id + '1'] ? 'maybe_' + m.id + '1' : 'maybe_' + m.id, { n: m.text });
  }
  // One small badge, or only a sign. What stands behind it comes on opening.
  function behind(could, name, lines) {
    var s = add(el('summary'), could ? el('span', word('js_could'), 'rs-state could') : icon('fa-info-circle'));
    s.setAttribute('aria-label', (could ? word('js_could') + ', ' : '') + word('js_how') + ', ' + name);
    s.title = word('js_how');
    return add(
      el('details', undefined, could ? 'rp-maybe' : 'rp-sign'),
      s,
      add.apply(
        null,
        [el('div', undefined, 'quiet')].concat(
          lines.map(function (x) {
            return el('p', x);
          })
        )
      )
    );
  }
  root.addEventListener(
    'toggle',
    function (e) {
      if (!e.target.open || !e.target.matches('.rp-sign, .rp-maybe')) return;
      root.querySelectorAll('.rp-sign[open], .rp-maybe[open]').forEach(function (d) {
        if (d !== e.target) d.open = false;
      });
      K.inside(e.target.lastChild);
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
  function own(key, value) {
    return keep(key + '_' + S.user, value);
  }

  // ---- the parts come as they are ready ----
  var asked = 0,
    turn = 0,
    lost = false,
    got_ = 0;
  function fresh(quiet) {
    var mine = ++turn;
    asked = Date.now();
    lost = false;
    $('refresh').disabled = true;
    if (!quiet) {
      fill($('sales'), K.bones(1, 'chart'));
      fill($('needs'), K.bones(4));
      fill($('areas'), K.bones(6, 'tall'));
      fill($('story'), K.bones(1, 'chart'));
    }
    function got(a, draw) {
      if (mine !== turn) return false;
      if (a.error) {
        lost = true;
        answer();
        return false;
      }
      got_ = Date.now();
      draw(a);
      return true;
    }
    var one = look(),
      two = sales();
    // On a large store what takes longer comes after the first answer and corrects it.
    function look() {
      return ask('home', { part: 'look', quick: !quiet }).then(function (a) {
        if (got(a, drawLook) && a.left.length)
          return ask('home', { part: 'look' }).then(function (b) {
            got(b, drawLook);
          });
      });
    }
    function sales() {
      if (!S.sales) {
        got({ sales: null }, drawSales);
        return story();
      }
      return ask('home', { part: 'sales', quick: !quiet }).then(function (a) {
        if (mine !== turn) return;
        if (a.building)
          return build(a.building, function () {
            return mine === turn;
          }).then(function (ok) {
            if (ok)
              return sales().then(function () {
                return mine === turn ? look() : null;
              });
          });
        got(a, drawSales);
        return story().then(function () {
          return a.whole || mine !== turn || a.error
            ? null
            : ask('home', { part: 'sales' }).then(function (b) {
                if (b.building) return sales();
                if (b.error || mine !== turn) return;
                if (!drawSales.compared) {
                  drawSales.compared = true;
                  compare();
                }
                if (JSON.stringify(b.sales) === JSON.stringify(a.sales)) return;
                drawSales(b);
                return story();
              });
        });
      });
    }
    function story() {
      return loadStory(mine);
    }
    return Promise.all([one, two]).then(function () {
      if (mine === turn) $('refresh').disabled = false;
    });
  }
  // Very many orders are read in portions first.
  function build(first, still) {
    var all = first.left,
      bar = el('i'),
      text = el('span'),
      failed = 0;
    fill($('sales'), [add(el('div', undefined, 'ho-build'), text, add(el('span', undefined, 't'), bar))]);
    function draw(left) {
      all = Math.max(all, left);
      text.textContent = word('js_building', { n: (all - left).toLocaleString(lang), all: all.toLocaleString(lang) });
      bar.style.width = Math.round(((all - left) / all) * 100) + '%';
    }
    draw(first.left);
    return new Promise(function (done) {
      (function next() {
        if (!still()) {
          done(false);
          return;
        }
        ask('prepare').then(function (a) {
          if (a.building) {
            failed = 0;
            draw(a.building.left);
            next();
            return;
          }
          if (a.error && ++failed < 3) {
            setTimeout(next, 1500);
            return;
          }
          if (a.error) {
            fill($('sales'), [empty(a.error, '', 'fa-exclamation-triangle')]);
            done(false);
            return;
          }
          done(true);
        });
      })();
    });
  }
  // Order lines changed by another program, compared now and then as in Reports.
  function compare() {
    ask('prepare', { look: 'on' }).then(function (a) {
      if (a.looking) compare();
      else if (a.changed || a.building) fresh(true);
    });
  }
  $('refresh').addEventListener('click', function () {
    fresh(true);
  });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && Date.now() - asked > 300000) fresh(true);
  });
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) fresh(true);
  });

  // ---- the answer ----
  var state = null;
  function drawLook(a) {
    state = a;
    drawNeeds();
    drawAreas(a.areas);
    drawStart(a.start);
    answer();
  }
  function names(list) {
    return list
      .map(function (x) {
        return word('home_c_' + x);
      })
      .join(', ');
  }
  function answer() {
    var now = state ? shown() : [],
      bad = now.filter(function (x) {
        return x.kind === 'bad';
      }).length,
      wait = now.filter(function (x) {
        return x.kind === 'warn';
      }).length,
      lines = [];
    if (lost)
      lines.push(
        add(
          el('div', undefined, 'ho-bad'),
          icon('fa-exclamation-triangle'),
          el('span', state ? word('home_a_lost_at', { time: state.at }) : word('home_a_lost'))
        )
      );
    if (state) {
      var fresh_ = !bad && !wait && state.start.length && own('start') !== 'off' && isNew(),
        calm = !state.checked.length
          ? 'home_a_nothing'
          : fresh_
            ? 'home_a_welcome'
            : state.left.length
              ? 'home_a_so_far'
              : !whole_()
                ? 'home_a_none_part'
                : wait
                  ? 'home_a_calm'
                  : 'home_a_none',
        head = el(bad ? 'button' : 'span', bad ? count('home_a_bad', [bad]) : word(calm));
      if (bad) {
        head.type = 'button';
        head.addEventListener('click', function () {
          $('needsbox').scrollIntoView({ block: 'start' });
          $('needsbox').focus({ preventScroll: true });
        });
      }
      fill(
        $('answer'),
        [head].concat(wait ? [el('small', count(bad ? 'home_a_later' : 'home_a_later_only', [wait]))] : [])
      );
      $('lamp').className = 'ho-lamp ' + (bad ? 'bad' : whole_() && !lost ? 'good' : 'wait');
      if (fresh_) lines.push(el('div', word('home_a_begin')));
      if (state.missed.length)
        lines.push(
          add(
            el('div', undefined, 'ho-bad'),
            icon('fa-exclamation-triangle'),
            el('span', word('home_a_missed') + ' ' + names(state.missed))
          )
        );
      if (state.failed)
        lines.push(
          add(
            el('div', undefined, 'ho-bad'),
            icon('fa-exclamation-triangle'),
            el('span', count('home_a_failed', [state.failed]))
          )
        );
      // What was checked is one line. Its names are behind it.
      if (state.checked.length || state.none.length) {
        var of = el('div'),
          sum = el(
            'summary',
            count('home_a_parts', [state.checked.length]) +
              (state.none.length ? ', ' + count('home_a_parts_not', [state.none.length]) : '')
          );
        if (state.checked.length)
          of.append(add(el('div'), el('b', word('home_a_checked')), ' ' + names(state.checked)));
        if (state.left.length) of.append(add(el('div'), el('b', word('home_a_still')), ' ' + names(state.left)));
        if (state.none.length) of.append(add(el('div'), el('b', word('home_a_notyet')), ' ' + names(state.none)));
        var seen = add(el('details', undefined, 'ho-seen'), sum, of),
          was = $('checked').querySelector('.ho-seen');
        seen.open = !!was && was.open;
        lines.push(seen);
      }
    }
    fill($('checked'), lines);
    age();
  }
  // Nothing was left out, could not be read, or was never looked at.
  function whole_() {
    return !state.missed.length && !state.failed && !state.none.length && !state.left.length;
  }
  // None of the first steps is done.
  function isNew() {
    return !state.start.some(function (s) {
      return s.done;
    });
  }
  // The one time of this page, and how old it is while the page stays open.
  function age() {
    if (!state) return;
    var m = Math.floor((Date.now() - got_) / 60000);
    $('when').textContent =
      word('home_asof', { time: state.at }) +
      (m < 2
        ? ''
        : ', ' +
          count(m < 60 ? 'home_a_old' : 'home_a_old_h', [0]).replace(
            '{n}',
            (m < 60 ? m : Math.floor(m / 60)).toLocaleString(lang)
          ));
  }
  setInterval(age, 20000);

  var supportAsk = $('wgho-support-ask');
  if (supportAsk) supportAsk.addEventListener('click', function () { K.help(); });
  var supportPack = $('wgho-support-pack');
  if (supportPack) {
    supportPack.addEventListener('click', function () {
      if (!S.urls.supportPack) return;
      supportPack.disabled = true;
      fetch(S.urls.supportPack, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
      })
        .then(function (r) {
          if (!r.ok) throw new Error();
          var name = (r.headers.get('Content-Disposition') || '').match(/filename="([^"]+)"/);
          return r.blob().then(function (blob) {
            var url = URL.createObjectURL(blob),
              a = el('a');
            a.href = url;
            a.download = name ? name[1] : 'webguard-sales-profit-support.json';
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
          });
        })
        .catch(function () {
          fill($('wgho-message'), [el('p', word('js_failed'))]);
        })
        .finally(function () {
          supportPack.disabled = false;
        });
    });
  }

  // ---- sales ----
  var PERIODS = ['today', 'week', 'month'],
    period = keep('period');
  if (PERIODS.indexOf(period) < 0) period = 'month';
  var bought = null;
  function drawSales(a) {
    bought = a.sales;
    if (!bought) {
      fill($('sales'), [empty(word('home_no_sales'), '', 'fa-lock')]);
      return;
    }
    var picks = add.apply(
      null,
      [el('div', undefined, 'ho-picks')].concat(
        PERIODS.map(function (p) {
          var b = el('button');
          b.type = 'button';
          b.dataset.period = p;
          add(b, el('span', word('home_' + p)), el('b', bought[p].text), el('small', orders(bought[p].orders)));
          b.addEventListener('click', function () {
            period = p;
            keep('period', p);
            drawPeriod();
          });
          return b;
        })
      )
    );
    picks.setAttribute('role', 'group');
    picks.setAttribute('aria-label', word('home_sales'));
    var how = add(el('button', undefined, 'ho-how'), icon('fa-info-circle'));
    how.type = 'button';
    how.title = word('js_how');
    how.setAttribute('aria-label', word('js_how') + ', ' + word('home_sales'));
    how.addEventListener('click', explain);
    fill($('sales'), [
      add(el('div', undefined, 'ho-saleshead'), el('h2', word('home_sales')), el('span', undefined, 'ho-could'), how),
      picks,
      el('div', undefined, 'ho-period'),
    ]);
    drawPeriod();
    if (a.whole && !drawSales.compared) {
      drawSales.compared = true;
      compare();
    }
  }
  function toReports(hash, text, cls) {
    var a = link(text, HREF.reports + '#' + hash, cls || 'rp-link ho-go');
    // The same days are chosen in Reports.
    a.addEventListener('click', function () {
      try {
        var w = JSON.parse(localStorage.getItem('wgrs-days') || '{}') || {},
          d = bought[period];
        Object.assign(
          w,
          period === 'week'
            ? { days: 7, period: '' }
            : period === 'month'
              ? { period: 'this_month' }
              : { period: 'custom', from: d.from, to: d.to },
          { compare: 'before' }
        );
        localStorage.setItem('wgrs-days', JSON.stringify(w));
      } catch (e) {
        /* Reports opens with the days it had */
      }
    });
    return a;
  }
  function drawPeriod() {
    var d = bought[period],
      box = $('sales').querySelector('.ho-period'),
      facts = el('div', undefined, 'ho-facts');
    $('sales')
      .querySelectorAll('.ho-picks button')
      .forEach(function (b) {
        b.setAttribute('aria-pressed', String(b.dataset.period === period));
      });
    if (d.profit) {
      if (d.profit.value === null)
        facts.append(add(el('p'), el('span', word('home_profit_no')), toReports('costs', word('home_profit_enter'))));
      else {
        var notes = (d.profit.exact ? [] : [word('home_profit_known', { known: d.profit.known })]).concat(
          d.profit.nofee ? [word('home_profit_fees')] : []
        );
        facts.append(
          add(
            el('p'),
            el('span', word(d.profit.exact ? 'home_profit' : 'js_tile_profit_part') + ' '),
            el('b', d.profit.text),
            el('span', notes.length ? ', ' + notes.join(', ') : '')
          )
        );
      }
    }
    facts.append(
      el(
        'p',
        (d.refunded ? count('home_refunded', [d.refunded]) + '. ' : '') +
          word('home_was_' + period + (period === 'month' && bought.names.whole ? '_all' : ''), {
            total: d.was.text,
            orders: orders(d.was.orders),
            month: bought.names.last,
          })
      )
    );
    var could = d.profit && d.profit.maybe.length ? d.profit.maybe : d.maybe;
    fill(
      $('sales').querySelector('.ho-could'),
      could.length ? [behind(true, word('home_sales'), could.map(reasonOf))] : []
    );
    facts.append(toReports('overview', word('home_in_reports')));
    var first = !d.line.some(function (p) {
        return p.before || p.now;
      }),
      chart = el('div');
    if (first && period === 'month') {
      fill(box, [
        facts,
        add(el('div', undefined, 'ho-first'), icon('fa-line-chart'), el('p', word('home_first_sale'))),
      ]);
      return;
    }
    var now = word(period === 'month' ? 'home_month' : 'home_now_' + period),
      was = period === 'month' ? bought.names.last : word('home_before_' + period);
    fill(box, [
      facts,
      add(
        el('div', undefined, 'ho-chart'),
        add(
          el('div', undefined, 'rs-legend'),
          add(el('span'), el('i', undefined, 'now'), now),
          add(el('span'), el('i', undefined, 'then'), was)
        ),
        chart
      ),
    ]);
    grow(chart, d.line, now, was);
  }
  function svg(tag, attrs, text) {
    var e = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.keys(attrs).forEach(function (k) {
      e.setAttribute(k, attrs[k]);
    });
    if (text !== undefined) e.textContent = text;
    return e;
  }
  function nice(v) {
    if (v <= 0) return 1;
    var p = Math.pow(10, Math.floor(Math.log10(v))),
      n = v / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 4 ? 4 : n <= 6 ? 6 : n <= 8 ? 8 : 10) * p;
  }
  function tipAt(tip, x, W, parts) {
    fill(tip, parts);
    tip.hidden = false;
    tip.style.left = Math.max(0, Math.min(W - tip.offsetWidth, x - tip.offsetWidth / 2)) + 'px';
    tip.style.top = '0px';
  }
  // It is as high as the list beside it leaves room for. Two lines that grow through the time. The line of now ends now.
  function grow(box, line, now, was) {
    var tip = el('div', undefined, 'rs-tip'),
      last = 0,
      n = line.length;
    tip.hidden = true;
    box.className = 'rs-chart';
    function draw() {
      var W = box.clientWidth,
        H = Math.max(180, Math.min(440, box.clientHeight));
      if (!W || W + 'x' + H === last) return;
      last = W + 'x' + H;
      var L = 54,
        R = 14,
        B = 24,
        T = 10,
        h = H - B - T,
        max = nice(
          Math.max.apply(
            null,
            line.map(function (p) {
              return Math.max(p.now || 0, p.before);
            })
          )
        );
      var x = function (i) {
          return L + (n > 1 ? i / (n - 1) : 0) * (W - L - R);
        },
        y = function (v) {
          return T + h - (Math.max(0, v) / max) * h;
        },
        g = svg('svg', {
          viewBox: '0 0 ' + W + ' ' + H,
          height: H,
          role: 'img',
          'aria-label': word('home_chart') + ', ' + now + ', ' + was,
        });
      [0, 0.5, 1].forEach(function (f) {
        g.append(
          svg('line', { x1: L, x2: W - R, y1: y(max * f), y2: y(max * f), class: f ? 'grid' : 'base' }),
          svg('text', { x: L - 10, y: y(max * f) + 4, 'text-anchor': 'end' }, K.short(max * f, true))
        );
      });
      line.forEach(function (p, i) {
        if (period === 'week' || (period === 'today' ? i % 6 === 0 : i % 7 === 0))
          g.append(svg('text', { x: x(i), y: H - 5, 'text-anchor': 'middle' }, p.label));
      });
      var path = function (key) {
          return line
            .filter(function (p) {
              return p[key] !== null;
            })
            .map(function (p, i) {
              return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(p[key]).toFixed(1);
            })
            .join('');
        },
        done =
          line.filter(function (p) {
            return p.now !== null;
          }).length - 1;
      g.append(svg('path', { class: 'line old', d: path('before') }));
      if (done > 0)
        g.append(
          svg('path', {
            class: 'area',
            d: path('now') + 'L' + x(done) + ' ' + (T + h) + 'L' + x(0) + ' ' + (T + h) + 'Z',
          }),
          svg('path', { class: 'line', d: path('now') })
        );
      if (done >= 0) g.append(svg('circle', { class: 'dot', r: 5, cx: x(done), cy: y(line[done].now) }));
      var hair = svg('line', { class: 'hair', y1: T, y2: T + h, visibility: 'hidden' }),
        hit = svg('rect', { x: L, y: 0, width: Math.max(1, W - L), height: H, fill: 'transparent' });
      g.append(hair, hit);
      hit.addEventListener('pointermove', function (e) {
        var i = Math.max(
            0,
            Math.min(
              n - 1,
              Math.round(((e.clientX - hit.getBoundingClientRect().left) / Math.max(1, W - L - R)) * (n - 1))
            )
          ),
          p = line[i],
          name = p.day ? shortDay(p.day) : p.label;
        tipAt(
          tip,
          x(i),
          W,
          (p.now === null ? [] : [el('b', p.nowText), el('span', now + ', ' + name)]).concat([
            el('b', p.beforeText, 'then'),
            el('span', was),
          ])
        );
        hair.setAttribute('x1', x(i));
        hair.setAttribute('x2', x(i));
        hair.setAttribute('visibility', 'visible');
      });
      hit.addEventListener('pointerleave', function () {
        tip.hidden = true;
        hair.setAttribute('visibility', 'hidden');
      });
      fill(box, [g, tip]);
    }
    draw();
    new ResizeObserver(draw).observe(box);
    box.after(
      table(
        [
          [word('home_at'), 0],
          [now, 1],
          [was, 1],
        ],
        line.map(function (p) {
          return [p.label, p.nowText, p.beforeText];
        })
      )
    );
  }
  function table(heads, rows) {
    var t = el('table'),
      h = el('tr'),
      b = el('tbody');
    heads.forEach(function (x) {
      var th = el('th', x[0], x[1] ? 'num' : '');
      th.scope = 'col';
      h.append(th);
    });
    rows.forEach(function (r) {
      var tr = el('tr');
      r.forEach(function (v, i) {
        tr.append(el('td', v, heads[i][1] ? 'num' : ''));
      });
      b.append(tr);
    });
    add(t, add(el('thead'), h), b);
    return add(el('details', undefined, 'asTable'), el('summary', word('js_numbers')), add(el('div'), t));
  }
  // How the figure is counted, from the same place as in Reports.
  function explain() {
    var d = el('dialog', undefined, 'rp-wide'),
      f = el('form'),
      h = el('h2', word('home_sales') + ', ' + word('home_' + period)),
      body = el('div', undefined, 'rp-how-body'),
      p = bought[period];
    f.method = 'dialog';
    h.id = 'wgho-howtitle';
    d.setAttribute('aria-labelledby', h.id);
    fill(body, K.bones(4));
    add(
      d,
      add(
        f,
        h,
        body,
        add(
          el('div', undefined, 'rs-acts'),
          button(
            word('js_close'),
            function () {
              d.close();
            },
            'main'
          )
        )
      )
    );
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
              el('dt', word('js_c_' + l.id) + (l.n === null || l.n === undefined ? '' : ', ' + orders(l.n))),
              el('dd', l.text)
            );
          })
        )
      );
    }
    ask('counted', { figure: 'net', period: 'custom', from: p.from, to: p.to, compare: 'none' }).then(function (a) {
      if (a.error) {
        fill(body, [el('p', a.error, 'err')]);
        return;
      }
      if (a.building) {
        fill(body, [el('p', word('js_building', { n: 0, all: a.building.left }), 'quiet')]);
        return;
      }
      var rules = el('ul', undefined, 'rp-rules'),
        rule = function (t) {
          rules.append(el('li', t));
        };
      rule(word('js_rule_net'));
      rule(
        word('js_rule_sale', { names: (a.roles.sale || []).concat(a.roles.part || []).join(', ') || word('js_no') })
      );
      if (a.roles.refund) rule(word('js_rule_refund', { names: a.roles.refund.join(', ') }));
      if (a.roles.out) rule(word('js_rule_out', { names: a.roles.out.join(', ') }));
      rule(word('js_rule_date', { zone: a.zone }));
      fill(
        body,
        (a.lines.length ? [lines(a.lines)] : [])
          .concat([el('h3', word('js_rules')), rules])
          .concat(a.bridge.length ? [el('h3', word('js_bridge')), lines(a.bridge)] : [])
      );
    });
  }

  // ---- what needs a person ----
  var open = false,
    listOpen = false;
  // Put off for a week, and until it is twice as much.
  function later() {
    var d;
    try {
      d = JSON.parse(own('later')) || {};
    } catch (e) {
      d = {};
    }
    Object.keys(d).forEach(function (k) {
      if (!d[k] || typeof d[k] !== 'object' || !(d[k].until > Date.now())) delete d[k];
    });
    return d;
  }
  function put(d) {
    own('later', JSON.stringify(d));
    drawNeeds();
    answer();
  }
  function away(x, off) {
    return off[x.id] && (x.kind === 'could' || !(x.n >= 2 && x.n >= off[x.id].n * 2));
  }
  function shown() {
    var off = later();
    return state.needs.filter(function (x) {
      return !away(x, off);
    });
  }
  var opened = {};
  // One thing: what it is, how urgent, and the way to it. The empty place is for help.
  function needRow(x, i) {
    var wait = button(
        word('home_wait_short'),
        function () {
          var d = later();
          d[x.id] = { until: Date.now() + 7 * 86400000, n: x.n };
          put(d);
          var next =
            $('needs').querySelectorAll('.ho-wait')[i] || $('needs').querySelector('.ho-wait') || $('needsbox');
          next.focus();
        },
        'bare ho-wait',
        'fa-clock-o'
      ),
      go = withDays(link(x.button, x.href, 'btn2'), x.tool, x.days),
      help = K.fixit({ text: (NAME[x.tool] || x.tool) + ': ' + x.text, detail: x.detail || '' });
    var fix = el('span', undefined, 'ho-fix');
    fix.dataset.fix = x.id;
    wait.title = word('home_wait');
    wait.setAttribute('aria-label', word('home_wait') + ', ' + x.text);
    go.setAttribute('aria-label', x.button + ', ' + x.text);
    return add(
      el('li', undefined, 'one ' + x.kind + (x.sub ? ' sub' : '')),
      markOf(x.kind),
      add(
        el('div', undefined, 'w'),
        el('b', x.text),
        add(
          el('div', undefined, 'quiet'),
          levelOf(x.kind),
          el(
            'span',
            [x.tool]
              .concat(x.also)
              .map(function (t) {
                return NAME[t] || t;
              })
              .join(', '),
            'ho-tag'
          ),
          x.detail ? el('span', x.detail) : '',
          fix
        )
      ),
      add(el('div', undefined, 'ho-do'), go, help, wait)
    );
  }
  function markOf(kind) {
    return add(
      el('span', undefined, 'ho-mark ' + kind),
      icon({ bad: 'fa-exclamation-circle', warn: 'fa-circle-o', could: 'fa-question-circle' }[kind])
    );
  }
  function levelOf(kind) {
    return kind === 'could'
      ? el('span', word('js_could'), 'rs-state could')
      : el('span', word('home_' + kind), 'ho-level ' + kind);
  }
  // Similar ones are one row that opens.
  function groupRow(id, list) {
    var kind = list[0].kind,
      b = button(
        opened[id] ? word('home_gr_hide') : count('home_gr_show', [list.length]),
        function () {
          opened[id] = !opened[id];
          drawNeeds();
          $('needs')
            .querySelector('[data-group="' + id + '"] button')
            .focus();
        },
        ''
      ),
      li = el('li', undefined, 'group ' + kind),
      levels = ['bad', 'warn', 'could'].map(function (k) {
        return list.filter(function (x) {
          return x.kind === k;
        }).length;
      }),
      words = el('div', undefined, 'quiet'),
      more = list.length - 1;
    var help = K.fixit({
      text: count('home_gr_' + id, [list.length]),
      detail: list
        .map(function (x) {
          return x.text;
        })
        .join('\n'),
    });
    li.dataset.group = id;
    b.setAttribute('aria-expanded', String(!!opened[id]));
    b.setAttribute('aria-label', b.textContent + ', ' + count('home_gr_' + id, [list.length]));
    if (levels[0]) words.append(el('span', levels[0] + ' ' + word('home_bad').toLowerCase(), 'ho-level bad'));
    if (levels[1]) words.append(el('span', levels[1] + ' ' + word('home_warn').toLowerCase(), 'ho-level warn'));
    if (levels[2]) words.append(levelOf('could'));
    words.append(el('span', list[0].text + ' ' + count('home_gr_more', [more])));
    return add(
      li,
      markOf(kind),
      add(el('div', undefined, 'w'), el('b', count('home_gr_' + id, [list.length])), words),
      add(el('div', undefined, 'ho-do'), b, help)
    );
  }
  // Sales and customers first, what is technical last.
  function rowsOf(now) {
    var groups = {},
      out = [],
      rank = { bad: 0, warn: 1, could: 2 },
      tier = { email: 1, search: 2, technical: 3 };
    now.forEach(function (x) {
      if (x.group) (groups[x.group] = groups[x.group] || []).push(x);
    });
    function together(x) {
      return x.group && groups[x.group].length > (x.group === 'technical' ? 1 : 2);
    }
    now.forEach(function (x) {
      if (!together(x)) out.push({ x: x, group: '', list: [x] });
      else if (groups[x.group][0] === x) out.push({ x: x, group: x.group, list: groups[x.group] });
    });
    return out
      .map(function (o, i) {
        return [o.x.group === 'technical' ? 1 : 0, rank[o.x.kind], (tier[o.x.group] || 0) * 1000 + i, o];
      })
      .sort(function (a, b) {
        return a[0] - b[0] || a[1] - b[1] || a[2] - b[2];
      })
      .map(function (o) {
        return o[3];
      });
  }
  function drawNeeds() {
    var off = later(),
      now = shown(),
      hidden = state.needs.filter(function (x) {
        return away(x, off);
      }),
      all = rowsOf(now),
      last = all[all.length - 1],
      // What is technical is never behind "Show all".
      rows =
        open || all.length <= 5
          ? all
          : all.slice(0, 4).concat(last && last.x.group === 'technical' ? [last] : [all[4]]),
      real = now.filter(function (x) {
        return x.kind !== 'could';
      }).length,
      list = [],
      i = 0;
    rows.forEach(function (o) {
      if (o.group) list.push(groupRow(o.group, o.list));
      if (!o.group || opened[o.group])
        o.list.forEach(function (x) {
          x.sub = !!o.group;
          list.push(needRow(x, i++));
        });
    });
    root.querySelector('.ho-main').classList.toggle(
      'open',
      open ||
        rows.some(function (o) {
          return o.group && opened[o.group];
        })
    );
    fill(
      $('needs'),
      rows.length
        ? [add.apply(null, [el('ul', undefined, 'ho-list')].concat(list))]
        : [empty(word('home_clear'), word('home_clear_text'), 'fa-check-circle-o')]
    );
    if (real && all.length < 4)
      $('needs').append(add(el('div', undefined, 'ho-rest'), icon('fa-check-circle-o'), el('span', word('home_rest'))));
    if (!real && rows.length)
      $('needs').append(add(el('div', undefined, 'ho-rest'), icon('fa-check-circle-o'), el('span', word('home_rest'))));
    if (all.length > 5)
      $('needs').append(
        add(
          el('div', undefined, 'ho-center'),
          button(
            open ? word('home_show_less') : word('home_show_all', { n: all.length }),
            function () {
              open = !open;
              drawNeeds();
            },
            'bare'
          )
        )
      );
    fill(
      $('later'),
      hidden.length
        ? [
            (function () {
              var b = button(
                count('home_put_off', [hidden.length]),
                function () {
                  listOpen = !listOpen;
                  drawNeeds();
                },
                'bare'
              );
              b.setAttribute('aria-expanded', String(listOpen));
              b.setAttribute('aria-controls', 'wgho-putoff');
              return b;
            })(),
          ]
        : []
    );
    $('putoff').hidden = !hidden.length || !listOpen;
    fill(
      $('putoff'),
      hidden.length
        ? [
            el('h3', word('home_put_list')),
            add.apply(
              null,
              [el('ul', undefined, 'ho-off')].concat(
                hidden.map(function (x) {
                  return add(
                    el('li'),
                    add(
                      el('div', undefined, 'w'),
                      el('span', x.text),
                      el(
                        'div',
                        word(x.kind === 'could' ? 'home_until_day' : 'home_until', {
                          day: new Date(off[x.id].until).toLocaleDateString(lang, { month: 'long', day: 'numeric' }),
                        }),
                        'quiet'
                      )
                    ),
                    button(
                      word('home_back'),
                      function () {
                        var d = later();
                        delete d[x.id];
                        put(d);
                      },
                      'bare'
                    )
                  );
                })
              )
            ),
          ]
        : []
    );
  }

  // ---- the six ----
  // What a state rests on, behind the sign of its card.
  function about(a) {
    var lines = [],
      could = a.maybe.map(function (id) {
        return word('maybe_s_' + id);
      });
    if (['wait', 'none'].indexOf(a.state) >= 0) return '';
    if (a.basis.length)
      lines.push((a.since ? a.since : word('home_seen_at', { time: a.when })) + ': ' + a.basis.join(', ') + '.');
    if (a.unread.length) lines.push(word('home_unread', { list: a.unread.join(', ') }) + '.');
    if (a.later.length) lines.push(word('home_later', { list: a.later.join(', ') }) + '.');
    if (a.sparkText && a.spark.length) lines.push(word('home_spark_is', { text: a.sparkText }) + '.');
    if (could.length) lines.push(word('js_could') + ': ' + could.join(', ') + '.');
    if (a.could) lines.push(word('js_could') + ': ' + count('home_could_n', [a.could]) + '.');
    return lines.length ? behind(!!could.length || a.could > 0, a.name, lines) : '';
  }
  function drawAreas(list) {
    fill(
      $('areas'),
      list
        .filter(function (a) {
          return a.state !== 'away';
        })
        .map(function (a) {
          var card = el('section', undefined, 'rs-card ho-area ' + a.state),
            name = el('h3'),
            idle = a.state === 'none' && a.tool === 'mail';
          name.append(a.href ? link(a.name, a.href, 'ho-name') : el('span', a.name));
          add(
            card,
            add(
              el('div', undefined, 'top'),
              add(el('span', undefined, 'pic'), icon(ICON[a.tool])),
              name,
              // Nothing written and nobody subscribed is not a state. The card says what it is for.
              idle
                ? ''
                : add(el('span', undefined, 'ho-state ' + a.state), el('i'), el('span', word('home_st_' + a.state)))
            )
          );
          if (a.state === 'missed') card.append(el('p', word('home_missed_text'), 'quiet'));
          else if (a.state === 'closed') card.append(el('p', a.text || word('home_closed_text'), 'quiet'));
          else if (a.figure === '') {
            card.append(el('p', a.text, 'quiet'));
          } else {
            var f = el('div', undefined, 'ho-fig');
            add(f, withDays(link(a.figure, a.href, 'n'), a.tool, a.days), el('span', a.text));
            f.firstChild.setAttribute('aria-label', a.figure + ' ' + a.text);
            card.append(f);
            var more = [a.more, a.old].filter(Boolean).join('. ');
            // What could not be read changes the answer, so it stays in sight.
            if (a.unread.length && a.state === 'unsure') more = word('home_unread', { list: a.unread.join(', ') });
            card.append(add(el('div', undefined, 'ho-foot2'), el('span', more, 'quiet'), about(a)));
            if (
              a.spark.length > 1 &&
              a.spark.some(function (v) {
                return v > 0;
              })
            )
              card.append(add(el('div', undefined, 'ho-spark'), K.spark(a.spark)));
          }
          if (a.button) card.append(add(el('div', undefined, 'ho-begin'), link(a.button, a.href, 'btn2')));
          return card;
        })
    );
  }
  if (S.kept.length) {
    $('kept').hidden = false;
    fill(
      $('kept'),
      [el('span', word('home_kept') + ': ')].concat(
        [].concat.apply(
          [],
          S.kept.map(function (t, i) {
            return (i ? [', '] : []).concat([link(t.name, t.href, 'rp-link')]);
          })
        )
      )
    );
  }
  // Where one thing is begun.
  [
    ['reports', 'home_q_report', 'fa-plus', '#builder'],
    ['mail', 'home_q_mail', 'fa-envelope-o', '#emails'],
  ].forEach(function (q) {
    if (HREF[q[0]]) {
      var b = link(word(q[1]), HREF[q[0]] + q[3], 'btn2 ho-ghost', q[2]);
      b.setAttribute('aria-label', word(q[1]));
      b.title = word(q[1]);
      $('quick').append(b);
    }
  });

  // ---- the first minutes ----
  var STEP = { health: 'fa-heartbeat', seo: 'fa-search', costs: 'fa-money', alerts: 'fa-bell-o' };
  function drawStart(list) {
    var box = $('startbox');
    box.hidden = !list.length || own('start') === 'off';
    if (box.hidden) return;
    $('startof').textContent = word('home_start_of', {
      done: list.filter(function (s) {
        return s.done;
      }).length,
      all: list.length,
    });
    var next = list.filter(function (s) {
      return !s.done;
    })[0];
    // First on the page while most is open, beside the sales later.
    var main = root.querySelector('.ho-main'),
      most =
        list.filter(function (s) {
          return s.done;
        }).length *
          2 >=
        list.length;
    box.classList.toggle('most', most);
    if (most) $('col').append(box);
    else main.before(box);
    if (most)
      list = list.filter(function (s) {
        return !s.done;
      });
    fill(
      $('start'),
      list.map(function (s) {
        var t = word('home_start_' + s.id).split('|'),
          li = el('li', undefined, s.done ? 'done' : ''),
          tick = add(el('span', undefined, 'tick2'), icon(s.done ? 'fa-check' : STEP[s.id] || 'fa-circle-o'));
        return add(
          li,
          tick,
          add(el('div', undefined, 'w'), el('b', t[0]), el('div', s.done ? word('home_start_done') : t[1], 'quiet')),
          s.done ? '' : link(t[2], s.href, 'btn2' + (s === next ? ' main' : ''))
        );
      })
    );
    $('start')
      .querySelectorAll('a')
      .forEach(function (a) {
        a.setAttribute('aria-label', a.parentNode.querySelector('b').textContent);
      });
  }
  $('starthide').addEventListener('click', function () {
    own('start', 'off');
    $('startbox').hidden = true;
    $('needsbox').focus();
  });

  // ---- what changed and what happened ----
  var span = keep('span') === '7' ? 7 : 30,
    pick = null,
    whole = false,
    told = null;
  fill(
    $('span'),
    [7, 30].map(function (n) {
      var b = el('button', word('home_days_' + n));
      b.type = 'button';
      b.setAttribute('aria-pressed', String(n === span));
      b.addEventListener('click', function () {
        span = n;
        keep('span', String(n));
        pick = null;
        whole = false;
        $('span')
          .querySelectorAll('button')
          .forEach(function (x) {
            x.setAttribute('aria-pressed', String(x === b));
          });
        loadStory(turn);
      });
      return b;
    })
  );
  function loadStory(mine) {
    return ask('home', { part: 'story', days: span }).then(function (a) {
      if (mine !== turn) return;
      if (a.error) {
        if (!told) fill($('story'), [empty(a.error, '', 'fa-exclamation-triangle')]);
        return;
      }
      if (a.days.length !== span) return;
      told = a;
      drawStory();
    });
  }
  var LANES = ['products', 'watch', 'mail', 'seo', 'health', 'reports'];
  function drawStory() {
    var a = told,
      n = a.days.length,
      box = el('div', undefined, 'ho-time'),
      by = {};
    a.events.forEach(function (e) {
      var key = e.tool + ' ' + e.t.slice(0, 10);
      (by[key] = by[key] || []).push(e);
    });
    var lanes = LANES.filter(function (t) {
        return a.events.some(function (e) {
          return e.tool === t;
        });
      }),
      sold =
        a.sales &&
        a.sales.some(function (p) {
          return p.value;
        }),
      parts = [];
    if (pick && !by[pick]) pick = null;
    if (!sold && !lanes.length) parts.push(empty(word('home_story_none'), word('home_story_none_text'), 'fa-history'));
    else {
      var inner = el('div', undefined, 'ho-grid d' + n),
        chart = el('div', undefined, 'ho-line');
      inner.style.setProperty('--n', n);
      if (a.sales) {
        add(inner, el('div', word('home_story_sales'), 'ho-lane sales'), chart);
      }
      lanes.forEach(function (t) {
        add(inner, add(el('div', undefined, 'ho-lane'), icon(ICON[t]), el('span', NAME[t])));
        var row = el('div', undefined, 'ho-row');
        row.setAttribute('role', 'group');
        row.setAttribute('aria-label', NAME[t]);
        a.days.forEach(function (day) {
          var key = t + ' ' + day,
            list = by[key],
            cell = el('span', undefined, 'cell');
          if (list) {
            var many = list.length,
              b = el(
                'button',
                undefined,
                'ho-dot' +
                  (list.some(function (e) {
                    return e.bad;
                  })
                    ? ' bad'
                    : '') +
                  (many > 9 ? ' l' : many > 2 ? ' m' : '')
              );
            b.type = 'button';
            b.dataset.key = key;
            b.append(el('i'));
            b.setAttribute(
              'aria-label',
              word('home_story_point', { tool: NAME[t], day: longDay(day), n: count('home_things', [many]) })
            );
            b.title = b.getAttribute('aria-label');
            b.setAttribute('aria-pressed', String(pick === key));
            b.setAttribute('aria-controls', 'wgho-told');
            b.addEventListener('click', function () {
              pick = pick === key ? null : key;
              whole = false;
              mark();
              tell();
            });
            cell.append(b);
          }
          row.append(cell);
        });
        inner.append(row);
      });
      var foot = el('div', undefined, 'ho-days');
      a.days.forEach(function (d, i) {
        foot.append(el('span', n === 7 || (n - 1 - i) % 5 === 0 ? shortDay(d) : ''));
      });
      add(inner, el('div', undefined, 'ho-lane'), foot);
      inner.addEventListener('keydown', function (e) {
        var b = e.target.closest('.ho-dot'),
          dir = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -1, ArrowDown: 1 }[e.key];
        if (!b || !dir) return;
        e.preventDefault();
        var dots = Array.prototype.slice.call(inner.querySelectorAll('.ho-dot')),
          to;
        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
          var same = dots.filter(function (x) {
            return x.parentNode.parentNode === b.parentNode.parentNode;
          });
          to = same[same.indexOf(b) + dir];
        } else {
          var rows = Array.prototype.slice.call(inner.querySelectorAll('.ho-row')),
            r = rows[rows.indexOf(b.parentNode.parentNode) + dir],
            x0 = b.getBoundingClientRect().left;
          if (r)
            to = Array.prototype.slice.call(r.querySelectorAll('.ho-dot')).sort(function (p, q) {
              return Math.abs(p.getBoundingClientRect().left - x0) - Math.abs(q.getBoundingClientRect().left - x0);
            })[0];
        }
        if (to) to.focus();
      });
      box.append(inner);
      parts.push(box);
      var side = el('p', word('home_side'), 'ho-side quiet');
      side.hidden = true;
      parts.push(side);
      new ResizeObserver(function () {
        side.hidden = box.scrollWidth <= box.clientWidth + 4;
        box.tabIndex = side.hidden ? -1 : 0;
      }).observe(box);
      if (a.sales)
        parts.push(
          table(
            [
              [word('home_at'), 0],
              [word('home_story_sales'), 1],
            ],
            a.sales.map(function (p) {
              return [p.day, p.text];
            })
          )
        );
    }
    if (sold && !a.events.length)
      parts.push(el('p', word('home_story_none') + '. ' + word('home_story_none_text'), 'ho-quietnote quiet'));
    if (a.missed.length)
      parts.push(
        add(
          el('p', undefined, 'ho-missed'),
          icon('fa-exclamation-triangle'),
          el('span', word('home_story_missed') + ' ' + names(a.missed))
        )
      );
    var list = el('div');
    list.id = 'wgho-told';
    list.setAttribute('aria-live', 'polite');
    if (a.events.length) parts.push(list);
    fill($('story'), parts);
    if (a.sales && chart && chart.isConnected) soldLine(chart, a.sales);
    box.scrollLeft = box.scrollWidth;
    tell();
    function mark() {
      box.querySelectorAll('.ho-dot').forEach(function (b) {
        b.setAttribute('aria-pressed', String(b.dataset.key === pick));
      });
    }
  }
  function soldLine(box, points) {
    var last = 0,
      tip = el('div', undefined, 'rs-tip'),
      n = points.length;
    tip.hidden = true;
    box.classList.add('rs-chart');
    function draw() {
      var W = box.clientWidth;
      if (!W || W === last) return;
      last = W;
      var H = 132,
        T = 14,
        B = 8,
        h = H - T - B,
        max = nice(
          Math.max.apply(
            null,
            points.map(function (p) {
              return p.value;
            })
          )
        ),
        x = function (i) {
          return ((i + 0.5) * W) / n;
        },
        y = function (v) {
          return T + h - (Math.max(0, v) / max) * h;
        };
      var g = svg('svg', {
          viewBox: '0 0 ' + W + ' ' + H,
          height: H,
          role: 'img',
          'aria-label': word('home_story_sales'),
        }),
        d = points
          .map(function (p, i) {
            return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(p.value).toFixed(1);
          })
          .join('');
      [0, 0.5, 1].forEach(function (f) {
        g.append(svg('line', { x1: 0, x2: W, y1: y(max * f), y2: y(max * f), class: f ? 'grid' : 'base' }));
      });
      g.append(
        svg('path', { class: 'area', d: d + 'L' + x(n - 1) + ' ' + y(0) + 'L' + x(0) + ' ' + y(0) + 'Z' }),
        svg('path', { class: 'line', d: d })
      );
      g.append(svg('text', { x: 0, y: T - 4 }, K.short(max, true)));
      points.forEach(function (p, i) {
        if (n === 7) g.append(svg('circle', { class: 'dot', r: 4, cx: x(i), cy: y(p.value) }));
      });
      var hair = svg('line', { class: 'hair', y1: 0, y2: H, visibility: 'hidden' }),
        dot = svg('circle', { class: 'dot', r: 5, visibility: 'hidden' }),
        hit = svg('rect', { x: 0, y: 0, width: W, height: H, fill: 'transparent' });
      g.append(hair, dot, hit);
      hit.addEventListener('pointermove', function (e) {
        var i = Math.max(0, Math.min(n - 1, Math.floor((e.clientX - hit.getBoundingClientRect().left) / (W / n)))),
          p = points[i];
        tipAt(tip, x(i), W, [el('b', p.text), el('span', longDay(p.day) + ', ' + orders(p.orders))]);
        hair.setAttribute('x1', x(i));
        hair.setAttribute('x2', x(i));
        dot.setAttribute('cx', x(i));
        dot.setAttribute('cy', y(p.value));
        hair.setAttribute('visibility', 'visible');
        dot.setAttribute('visibility', 'visible');
      });
      hit.addEventListener('pointerleave', function () {
        tip.hidden = true;
        hair.setAttribute('visibility', 'hidden');
        dot.setAttribute('visibility', 'hidden');
      });
      fill(box, [g, tip]);
    }
    draw();
    new ResizeObserver(draw).observe(box);
  }
  // The same as a list, of everything or of one point.
  function tell() {
    var box = $('told');
    if (!box) return;
    var list = pick
        ? told.events.filter(function (e) {
            return pick === e.tool + ' ' + e.t.slice(0, 10);
          })
        : told.events,
      few = whole ? list : list.slice(0, pick ? 20 : 6),
      day = '',
      out = [],
      ul,
      heads = [];
    heads.push(
      el(
        'h3',
        pick
          ? word('home_story_day', { tool: NAME[pick.split(' ')[0]], day: longDay(pick.split(' ')[1]) })
          : word('home_story_all')
      )
    );
    if (pick) {
      var s =
        told.sales &&
        told.sales.filter(function (p) {
          return p.day === pick.split(' ')[1];
        })[0];
      if (s) heads.push(el('span', word('home_story_sold', { total: s.text, orders: orders(s.orders) }), 'quiet'));
      heads.push(
        button(
          word('home_story_all'),
          function () {
            pick = null;
            $('story')
              .querySelectorAll('.ho-dot')
              .forEach(function (b) {
                b.setAttribute('aria-pressed', 'false');
              });
            tell();
          },
          'bare'
        )
      );
    }
    out.push(add.apply(null, [el('div', undefined, 'ho-toldhead')].concat(heads)));
    few.forEach(function (e) {
      var d = e.t.slice(0, 10);
      if (d !== day) {
        day = d;
        if (!pick) out.push(el('h4', longDay(d)));
        ul = el('ul', undefined, 'ho-told');
        out.push(ul);
      }
      ul.append(
        add(
          el('li', undefined, e.bad ? 'bad' : ''),
          el('time', e.clock ? e.t.slice(11, 16) : ''),
          add(el('span', undefined, 'pic'), icon(ICON[e.tool])),
          add(
            el('div', undefined, 'w'),
            el('span', NAME[e.tool], 'ho-tag'),
            el('span', e.text),
            e.times > 1 ? el('span', word('home_times', { n: e.times.toLocaleString(lang) }), 'quiet') : ''
          ),
          (function () {
            var old = told.days.length - 1 - told.days.indexOf(e.t.slice(0, 10)),
              a = withDays(
                link(word('home_go'), e.href, 'ho-open'),
                e.tool,
                e.tool === 'watch' ? (old < 6 ? 7 : 30) : 0
              );
            a.setAttribute('aria-label', word('home_go') + ', ' + NAME[e.tool] + ', ' + e.text);
            return a;
          })()
        )
      );
    });
    if (list.length > few.length || (whole && list.length > 6 && !pick))
      out.push(
        add(
          el('div', undefined, 'ho-center'),
          button(
            whole ? word('home_show_less') : word('home_show_all', { n: list.length }),
            function () {
              whole = !whole;
              tell();
            },
            'bare'
          )
        )
      );
    fill(box, out);
  }

  // ---- tools that are not in the store: small, last on the page, gone when hidden ----
  (function () {
    var none = S.tools.filter(function (t) {
      return !t.installed;
    });
    if (!none.length || keep('more') === 'off') return;
    $('morebox').hidden = false;
    fill(
      $('more'),
      none.map(function (t) {
        return add(el('div'), el('dt', t.name), el('dd', word('home_t_' + t.tool), 'quiet'));
      })
    );
    $('hide').addEventListener('click', function () {
      keep('more', 'off');
      $('morebox').hidden = true;
    });
  })();

  // ---- one search for orders, products, customers, tools and their screens, also by the names they had before ----
  (function () {
    var input = $('find'),
      hits = $('hits'),
      wait,
      mine = 0,
      now = -1,
      static_ = [],
      found = [],
      busy = false,
      part = '',
      failed = '';
    function tools() {
      return S.tools
        .filter(function (t) {
          return t.may;
        })
        .map(function (t) {
          return { tool: t.tool, name: t.name, href: t.href, kind: word('home_k_tool'), pic: ICON[t.tool] };
        });
    }
    function screens(q) {
      var out = [];
      tools().forEach(function (t) {
        var i = t.name.toLowerCase().indexOf(q),
          was = word('home_names_' + t.tool)
            .split(',')
            .filter(function (w) {
              return w.toLowerCase().indexOf(q) === 0;
            })[0];
        if (i >= 0) out.push([i ? 3 : 0, t]);
        else if (was) out.push([0, Object.assign({}, t, { note: word('home_is_now', { old: was }) })]);
      });
      S.kept.forEach(function (t) {
        if (t.name.toLowerCase().indexOf(q) >= 0)
          out.push([0, { name: t.name, href: t.href, kind: word('home_k_tool'), pic: 'fa-wrench' }]);
      });
      S.places.forEach(function (p) {
        var name = p.name.toLowerCase(),
          old = '',
          rank = name.indexOf(q) === 0 ? 1 : name.indexOf(q) > 0 ? 3 : NAME[p.tool].toLowerCase() === q ? 4 : 9;
        p.words.forEach(function (w) {
          var was = w.charAt(0) === '*',
            t = (was ? w.slice(1) : w).toLowerCase(),
            i = t.indexOf(q);
          if (i < 0) return;
          if (was && !old) {
            old = w.slice(1);
            rank = Math.min(rank, i ? 2 : 1);
          } else rank = Math.min(rank, i ? 5 : 2);
        });
        if (rank < 9)
          out.push([
            rank,
            {
              name: p.name,
              note: old ? word('home_is_now', { old: old }) : '',
              href: HREF[p.tool] + '#' + p.hash,
              kind: NAME[p.tool],
              pic: ICON[p.tool],
            },
          ]);
      });
      return out
        .sort(function (a, b) {
          return a[0] - b[0];
        })
        .slice(0, 6)
        .map(function (x) {
          return x[1];
        });
    }
    function close() {
      hits.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      now = -1;
    }
    function draw() {
      var rows = static_.concat(found),
        list = el('div');
      list.setAttribute('role', 'listbox');
      list.setAttribute('aria-label', word('home_find'));
      rows.forEach(function (r, i) {
        var a = el('a', undefined, 'ho-hit');
        a.href = r.href;
        a.id = 'wgho-hit' + i;
        a.tabIndex = -1;
        a.setAttribute('role', 'option');
        a.setAttribute('aria-selected', 'false');
        add(
          a,
          icon(r.pic),
          add(el('span', undefined, 'w'), el('span', r.name), r.note ? el('small', r.note) : ''),
          el('span', r.kind, 'quiet')
        );
        list.append(a);
      });
      fill(hits, rows.length ? [list] : []);
      if (busy || failed || !rows.length)
        hits.append(el('div', busy ? word('home_searching') : failed || word('home_no_hits'), 'ho-none quiet'));
      if (!busy && part) hits.append(el('div', part, 'ho-none quiet'));
      hits.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      input.removeAttribute('aria-activedescendant');
      now = -1;
    }
    function go() {
      clearTimeout(wait);
      var q = input.value.trim(),
        turn = ++mine;
      found = [];
      part = failed = '';
      if (!q) {
        busy = false;
        static_ = tools();
        draw();
        return;
      }
      static_ = screens(q.toLowerCase());
      busy = true;
      draw();
      wait = setTimeout(function () {
        ask('find', { text: q }).then(function (a) {
          if (turn !== mine) return;
          busy = false;
          part = a.error
            ? ''
            : [a.more ? word('home_hits_more') : '', a.newest ? word('home_hits_newest') : '']
                .filter(Boolean)
                .join(' ');
          failed = a.error || '';
          found = a.error
            ? []
            : a.hits.map(function (h) {
                return {
                  name: h.name,
                  href: h.href,
                  kind: word('home_k_' + h.kind),
                  pic: { order: 'fa-shopping-cart', product: 'fa-cube', customer: 'fa-user' }[h.kind],
                };
              });
          if (document.activeElement === input) draw();
        });
      }, 160);
    }
    input.addEventListener('input', go);
    input.addEventListener('focus', go);
    input.addEventListener('keydown', function (e) {
      var rows = hits.querySelectorAll('.ho-hit');
      if (e.key === 'Escape') {
        if (!hits.hidden && input.value) {
          input.value = '';
          mine++;
          clearTimeout(wait);
        }
        close();
        e.preventDefault();
      } else if (e.key === 'Tab') close();
      else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && rows.length && !hits.hidden) {
        e.preventDefault();
        now = (now + (e.key === 'ArrowDown' ? 1 : rows.length - 1 + (now < 0 ? 1 : 0))) % rows.length;
        rows.forEach(function (r, i) {
          r.classList.toggle('on', i === now);
          r.setAttribute('aria-selected', String(i === now));
        });
        rows[now].scrollIntoView({ block: 'nearest' });
        input.setAttribute('aria-activedescendant', rows[now].id);
      } else if (e.key === 'Enter' && input.value.trim()) {
        e.preventDefault();
        // Enter waits for the answer when nothing is known yet.
        if (rows.length) rows[Math.max(0, now)].click();
      }
    });
    document.addEventListener('click', function (e) {
      if (e.composedPath().indexOf(input.parentNode) < 0) close();
    });
    document.addEventListener('keydown', function (e) {
      var k = e.key.toLowerCase(),
        in_ = /^(input|textarea|select)$/i.test(e.target.tagName) || e.target.isContentEditable;
      if (
        ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && k === 'k') ||
        (k === '/' && !in_ && !e.ctrlKey && !e.metaKey && !e.altKey)
      ) {
        if (document.querySelector('dialog[open]')) return;
        e.preventDefault();
        input.focus();
        input.select();
      }
    });
    if (window.matchMedia('(min-width:641px) and (max-width:900px)').matches)
      input.placeholder = word('home_find_short');
  })();

  fresh(false);
});
