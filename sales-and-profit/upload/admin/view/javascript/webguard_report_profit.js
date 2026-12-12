// WebGuard Sales & Profit: profit, costs, stock, emails, settings, and the pages of a product and a customer. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var W = window.WGRS;
  if (!W) return;
  var S = W.S,
    $ = W.$,
    el = W.el,
    add = W.add,
    fill = W.fill,
    icon = W.icon,
    word = W.word,
    button = W.button,
    mark = W.mark,
    say = W.say,
    empty = W.empty,
    ask = W.ask,
    read = W.read,
    picture = W.picture,
    go = W.go,
    root = W.root;
  var lang = document.documentElement.lang || 'en';
  function lock(box, text) {
    fill(box, [empty(text || word('js_may_not'), '', 'fa-lock')]);
  }
  function table(heads, rows, cls) {
    var h = el('tr'),
      b = el('tbody');
    heads.forEach(function (x) {
      h.append(el('th', x[0], x[1] || ''));
    });
    rows.forEach(function (r) {
      b.append(r);
    });
    return W.edge(
      add(
        el('div', undefined, 'rs-scroll rs-stick rp-free' + (cls ? ' ' + cls + '-box' : '')),
        add(el('table', undefined, cls || ''), add(el('thead'), h), b)
      )
    );
  }
  function productCell(p, name) {
    return add(
      el('td'),
      add(el('span', undefined, 'first'), picture(p.picture), W.productLink(p.pid, name || word('js_unnamed')))
    );
  }
  function segment(box, list, value, act) {
    fill(
      box,
      list.map(function (x) {
        var b = el('button', x[1]);
        b.type = 'button';
        b.dataset.value = x[0];
        b.setAttribute('aria-pressed', String(x[0] === value));
        b.addEventListener('click', function () {
          box.childNodes.forEach(function (y) {
            y.setAttribute('aria-pressed', String(y === b));
          });
          act(x[0]);
        });
        return b;
      })
    );
  }
  function plural(key, n) {
    return word(n === 1 ? key + '1' : key, { n: n.toLocaleString() });
  }
  function field(label, input, help) {
    var id = input.id || (input.id = 'wgrs-f' + Math.random().toString(36).slice(2)),
      l = el('label', label),
      box = add(el('div', undefined, 'field'), l, input);
    l.htmlFor = id;
    if (help) box.append(el('small', help, 'quiet'));
    return box;
  }
  function close(dialog) {
    dialog.close();
  }
  // The focus begins on this button and not in the email, so that Escape closes the window.
  function shut(D) {
    var b = button(
      word('js_close'),
      function () {
        close(D.d);
      },
      'main'
    );
    b.autofocus = true;
    return b;
  }
  function dialog(title, wide) {
    var d = el('dialog', undefined, wide ? 'rp-wide' : ''),
      f = el('form'),
      h = el('h2', title);
    f.method = 'dialog';
    f.noValidate = true;
    h.id = 'wgrs-h' + Math.random().toString(36).slice(2);
    d.setAttribute('aria-labelledby', h.id);
    add(d, add(f, h));
    root.append(d);
    d.addEventListener('close', function () {
      d.remove();
    });
    return { d: d, f: f };
  }

  // Choices of a page that are there again next time.
  function remembered(name, list, none) {
    var v = null;
    try {
      v = JSON.parse(localStorage.getItem('wgrs-' + name) || 'null');
    } catch (e) {
      /* nothing kept */
    }
    return list.indexOf(v) >= 0 ? v : none;
  }
  function keep(name, value) {
    try {
      localStorage.setItem('wgrs-' + name, JSON.stringify(value));
    } catch (e) {
      /* not kept */
    }
  }
  function BYALL() {
    return ['product', 'category', 'brand', 'day', 'week', 'month', 'customer', 'coupon', 'country', 'payment'].concat(
      S.stores > 1 ? ['store'] : []
    );
  }

  // ---- profit ----
  var profitTurn = 0,
    profitBy = remembered('by', BYALL(), 'product'),
    profitSort = { id: 'net', down: true };
  var BY = BYALL();
  W.pages.profit = function () {
    var page = root.querySelector('[data-page=profit]');
    if (!S.may.cost) {
      lock(page);
      $('bar').hidden = true;
      return;
    }
    var mine = ++profitTurn;
    if (!$('ptiles').children.length) {
      fill($('ptiles'), W.bones(4, 'tall'));
      fill($('steps'), W.bones(8));
      fill($('loss'), W.bones(3));
      fill($('little'), W.bones(3));
    }
    read('profit', W.chosen()).then(function (a) {
      if (mine !== profitTurn) return;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      W.tell(a.range);
      drawTruth(a);
      fill(
        $('ptiles'),
        a.tiles
          .filter(function (t) {
            return (!a.none && !a.empty) || t.id === 'net' || t.id === 'profit';
          })
          .map(function (t) {
            var act = {
              net: function () {
                W.openReport(W.dayReport(['net', 'orders', 'total']));
              },
              profit: function () {
                W.openReport(W.orderReport(['profit', 'margin', 'known', 'net', 'date', 'name'], 'profit'));
              },
              cost: function () {
                go('costs');
              },
              margin: function () {
                W.openReport(
                  W.make(
                    word('ready_earn'),
                    Object.assign(
                      {
                        source: 'orders',
                        by: 'product',
                        columns: ['margin', 'profit', 'net', 'known'],
                        sort: 'margin',
                        down: true,
                      },
                      W.asPeriod()
                    )
                  )
                );
              },
            }[t.id];
            return W.tile(t, null, t.now ? act : null);
          })
      );
      $('ptiles').classList.toggle('rp-two', a.none || a.empty);
      $('byout').parentNode.hidden = a.empty;
      $('stepstitle').textContent = word(a.exact || a.none ? 'js_steps' : 'js_steps_part', { known: a.known });
      if (a.empty) fill($('steps'), [W.noSales(false)]);
      else drawSteps(a);
      $('weak').hidden = a.none || a.empty;
      $('weak').classList.toggle('rp-one', !a.weak.loss.length && !a.weak.little.length);
      drawWeak($('loss'), a.weak.loss, a.weak.lossCount, 'js_loss_none');
      drawWeak($('little'), a.weak.little, a.weak.littleCount, 'js_little_none');
      fill($('littlehelp'), a.none || !a.weak.half ? [] : [W.sign(word('js_little_help', { half: a.weak.half }))]);
      loadBy();
    });
  };
  // What is missing for an exact profit, each with the way to it.
  function drawTruth(a) {
    var rows = [],
      could = [];
    function row(text, label, act, kind) {
      var line = kind === 'maybe' ? el('span', text) : mark(kind || 'warn', text);
      if (kind === 'maybe')
        could.push(add(el('div', undefined, 'rp-why'), line, label ? button(label, act, 'bare') : ''));
      else rows.push(add(el('li'), line, label ? button(label, act, 'bare') : ''));
    }
    function toSettings(id) {
      return function () {
        go('settings');
        setTimeout(function () {
          $(id).scrollIntoView({ block: 'center' });
        }, 400);
      };
    }
    // Without any cost the figure and the steps say so already, with the way to it.
    if (a.missing && !a.none)
      row(
        word('js_truth_cost', { known: a.known }) + ' ' + plural('js_truth_products', a.missing),
        word('js_show_products'),
        function () {
          go('costs/period');
        }
      );
    if (a.feeless.length)
      row(
        word('js_truth_fee', { names: a.feeless.join(', ') }),
        word('js_enter_fees'),
        function () {
          go('settings');
          setTimeout(function () {
            $('feesbox').scrollIntoView({ block: 'start' });
          }, 300);
        },
        'info'
      );
    if (a.stray)
      row(
        plural('js_truth_stray', a.stray),
        word('js_show_orders'),
        function () {
          W.openReport(
            W.orderReport(['known', 'net', 'date', 'name'], 'net', {
              pick: { by: 'product', id: '0', name: word('js_no_product') },
            })
          );
        },
        'info'
      );
    if (a.partly) row(plural('js_truth_part', a.partly), word('js_enter_amounts'), partlyDialog, 'maybe');
    if (a.returned) row(plural('js_truth_return', a.returned), word('js_enter_amounts'), partlyDialog, 'maybe');
    a.maybe.forEach(function (m) {
      if (m.id === 'late')
        row(
          W.reasonOf(m),
          word('js_to_costs'),
          function () {
            go('costs');
          },
          'maybe'
        );
      else if (m.id !== 'part' && m.id !== 'return')
        row(
          W.reasonOf(m),
          word('js_to_settings'),
          toSettings({ ship: 'shipmode', fees: 'feesbox', auto: 'linesbox' }[m.id]),
          'maybe'
        );
    });
    if (could.length)
      rows.push(
        add(el('li', undefined, 'rp-coulds'), W.badge(could), el('span', plural('js_could_n', could.length), 'quiet'))
      );
    $('truth').hidden = !rows.length;
    fill($('truth'), rows);
  }
  // Each step is a bar that begins where the one before ended.
  function drawSteps(a) {
    var at = 0,
      low = 0,
      high = 0,
      lines = a.steps.map(function (s) {
        var from = s.kind === 'step' ? at : 0,
          to = s.kind === 'step' ? at + s.value : s.value;
        at = to;
        low = Math.min(low, from, to);
        high = Math.max(high, from, to);
        return { s: s, from: from, to: to };
      }),
      width = high - low || 1;
    var ol = el('ol', undefined, 'rp-steps');
    // A step with nothing in it, now and before, is left out.
    lines = lines.filter(function (l) {
      return l.s.kind !== 'step' || l.s.value || (a.range.cfrom && l.s.was && /[1-9]/.test(l.s.was));
    });
    lines.forEach(function (l) {
      var s = l.s,
        bar = el('i'),
        a0 = Math.min(l.from, l.to),
        b0 = Math.max(l.from, l.to),
        kind = s.kind === 'step' ? (s.value < 0 ? 'minus' : 'plus') : 'sum';
      bar.style.left = ((a0 - low) / width) * 100 + '%';
      bar.style.width = ((b0 - a0) / width) * 100 + '%';
      bar.className = kind;
      var act = stepAct(s.id),
        name = word('js_step_' + s.id),
        label = act ? el('button', name, 'rp-link n') : el('span', name, 'n');
      if (act) {
        label.type = 'button';
        label.addEventListener('click', act);
      }
      if (W.T['about_' + s.id]) label = withAbout(label, s.id, name);
      var v = add(el('span', undefined, 'v'), el('b', s.text));
      if (s.was && a.range.cfrom) v.append(el('small', word('js_before', { was: s.was })));
      var zero = el('span', undefined, 't');
      if (low < 0) {
        var z = el('u');
        z.style.left = (-low / width) * 100 + '%';
        zero.append(z);
      }
      if (s.value) zero.append(bar);
      var li = add(el('li', undefined, s.kind), label, zero, v);
      ol.append(li);
    });
    fill(
      $('steps'),
      [ol].concat(
        a.none
          ? [
              add(
                el('div', undefined, 'rp-stop'),
                el('p', word('js_steps_none'), 'quiet'),
                button(
                  word('js_enter_costs'),
                  function () {
                    go('costs/period');
                  },
                  'main'
                )
              ),
            ]
          : []
      )
    );
    $('stepsnote').textContent = '';
    if (!a.none && a.shipmode !== 'paid') fill($('stepsnote'), [W.sign(word('js_ship_' + a.shipmode))]);
  }
  // One line that says what a step is, shown when asked for.
  function withAbout(label, id, name) {
    var text = el('small', W.T['about_' + id], 'quiet'),
      b = add(el('button', undefined, 'rp-how'), icon('fa-info-circle')),
      box = el('span', undefined, 'n rp-about');
    text.hidden = true;
    text.id = 'wgrs-about-' + id;
    b.type = 'button';
    b.setAttribute('aria-expanded', 'false');
    b.setAttribute('aria-controls', text.id);
    b.setAttribute('aria-label', word('js_about', { name: name }));
    b.title = text.textContent;
    b.addEventListener('click', function () {
      text.hidden = !text.hidden;
      b.setAttribute('aria-expanded', String(!text.hidden));
    });
    label.classList.remove('n');
    return add(box, label, b, text);
  }
  // Each step opens the orders it is made of.
  function stepAct(id) {
    var of = W.S.roles,
      some = function (c, op) {
        return [{ column: c, op: op || 'ne', value: 0 }];
      },
      list = {
        before: [['total', 'discount', 'date', 'name', 'state'], (of.sale || []).concat(of.refund || [])],
        discount: [['discount', 'coupon', 'date', 'name', 'net'], 0, some('discount')],
        total: [['total', 'date', 'name', 'state'], (of.sale || []).concat(of.refund || [])],
        refunds: [['total', 'date', 'name', 'state'], of.refund],
        part: [['refunds', 'date', 'name', 'state', 'net'], 0, some('refunds')],
        tax: [['tax', 'date', 'name', 'total'], 0, some('tax')],
        shipping: [['shipping', 'date', 'name', 'total'], 0, some('shipping')],
        other: [['other', 'date', 'name', 'total'], 0, some('other')],
        sold: [['sold', 'date', 'name', 'total'], 0, some('sold')],
        paid: [['paid', 'date', 'name', 'total'], 0, some('paid')],
        rest: [['rest', 'date', 'name', 'total'], 0, some('rest')],
        net: [['net', 'date', 'name', 'total']],
        fees: [['fees', 'payment', 'date', 'total'], 0, some('fees')],
        profit: [['profit', 'margin', 'known', 'net', 'date', 'name']],
        cost: [['cost', 'known', 'net', 'date', 'name']],
      }[id];
    if (id === 'unknown')
      return function () {
        go('costs/period');
      };
    return list
      ? function () {
          W.openReport(
            W.orderReport(
              list[0],
              list[0][0],
              Object.assign(list[1] ? { statuses: list[1] } : {}, list[2] ? { conditions: list[2] } : {})
            )
          );
        }
      : null;
  }
  function drawWeak(box, rows, count, none) {
    if (!rows.length) {
      fill(box, [el('p', word(none), 'quiet rp-pad')]);
      return;
    }
    var shown = rows.slice(0, 7),
      all = el('div'),
      draw = function (list) {
        fill(
          all,
          list.map(function (r) {
            return add(
              el('div', undefined, 'rs-prod'),
              picture(r.picture),
              add(
                el('div', undefined, 'mid'),
                add(el('div', undefined, 'n'), W.productLink(r.pid, r.label)),
                el(
                  'span',
                  word('js_weak_line', { net: r.net, n: r.items }) +
                    (r.known ? ' ' + word('js_weak_known', { known: r.known }) : ''),
                  'quiet'
                )
              ),
              add(el('div', undefined, 'end'), el('b', r.profit, ''), el('span', r.margin))
            );
          })
        );
      };
    draw(shown);
    fill(box, [all, W.maybe([{ id: 'share', n: 2, text: '' }])]);
    if (rows.length > 7) {
      var more = button(
        word('js_show_all', { n: count }),
        function () {
          draw(rows);
          more.remove();
        },
        'bare'
      );
      box.append(more);
    }
  }
  W.options(
    $('by2'),
    BY.map(function (b) {
      return [b, word('by_' + b)];
    }),
    profitBy
  );
  $('by2').addEventListener('change', function () {
    profitBy = this.value;
    keep('by', profitBy);
    profitSort = /^(day|week|month)$/.test(profitBy) ? { id: 'label', down: true } : { id: 'net', down: true };
    loadBy();
  });
  var by2box = $('by2').closest('[data-menu]');
  if (by2box && by2box.sync) by2box.sync();
  var byTurn = 0;
  function byReport() {
    return W.make(
      word('js_profit_by', { by: word('by_' + profitBy).toLowerCase() }),
      Object.assign(
        {
          source: 'orders',
          by: profitBy,
          columns: ['net', 'cost', 'profit', 'margin', 'known', 'items'],
          sort: profitSort.id,
          down: profitSort.down,
        },
        W.asPeriod()
      )
    );
  }
  function loadBy() {
    var mine = ++byTurn,
      r = byReport();
    $('byout').classList.add('rs-busy');
    read('preview', r.definition).then(function (a) {
      if (mine !== byTurn) return;
      $('byout').classList.remove('rs-busy');
      if (a.error) {
        fill($('byout'), [empty(a.error, '', 'fa-exclamation-triangle')]);
        return;
      }
      if (!a.count) {
        fill($('byout'), [empty(word('js_empty'), word(profitBy === 'coupon' ? 'js_no_coupons' : 'js_no_sales_text'))]);
        return;
      }
      var ids = ['label'].concat(a.definition.columns),
        h = el('tr'),
        b = el('tbody'),
        shown = a.rows.slice(0, 50),
        cols = a.definition.columns,
        at = cols.indexOf('profit'),
        max =
          Math.max.apply(
            null,
            a.values.map(function (v) {
              return Math.abs(Number(v[at]) || 0);
            })
          ) || 1;
      ids.forEach(function (id) {
        var active = profitSort.id === id,
          th = el('th', undefined, id === 'label' ? '' : 'num'),
          s = el('button', id === 'label' ? word('by_' + profitBy) : word('column_' + id));
        s.type = 'button';
        s.id = 'wgrs-by-' + id;
        s.title = S.text['explain_' + id] || '';
        if (active) s.append(icon(profitSort.down ? 'fa-long-arrow-down' : 'fa-long-arrow-up'));
        th.setAttribute('aria-sort', active ? (profitSort.down ? 'descending' : 'ascending') : 'none');
        s.addEventListener('click', function () {
          profitSort = { id: id, down: active ? !profitSort.down : id !== 'label' };
          loadBy();
        });
        h.append(add(th, s));
      });
      shown.forEach(function (row, i) {
        var tr = el('tr'),
          id = a.ids[i],
          first = el('td'),
          name = row[0] || word('js_unnamed'),
          lead;
        if (profitBy === 'product') lead = W.productLink(Number(id), name);
        else if (profitBy === 'customer') lead = W.customerLink(id, name);
        else {
          lead = el('button', name, 'rp-link');
          lead.type = 'button';
          lead.addEventListener('click', function () {
            W.openReport(W.behind(a.definition, { by: profitBy, id: id, name: name }));
          });
        }
        add(
          tr,
          add(
            first,
            add.apply(
              null,
              [el('span', undefined, 'first')].concat(a.pictures.length ? [picture(a.pictures[i])] : [], [lead])
            )
          )
        );
        cols.forEach(function (c, k) {
          var v = Number(a.values[i][k]),
            td = el('td', undefined, 'num');
          td.append(
            el(
              'span',
              row[k + 1] === '' && /^(cost|profit|margin)$/.test(c) && Number(a.values[i][cols.indexOf('known')]) < 100
                ? word('js_notknown')
                : row[k + 1]
            )
          );
          if (row[k + 1] === '') td.classList.add('rp-mute');
          if (c === 'known' && a.values[i][k] !== null && v < 100) td.classList.add('rp-warn');
          if (c === 'profit' && row[k + 1] !== '') {
            var bar = el('i', undefined, 'cellbar' + (v < 0 ? ' lost' : ''));
            bar.style.width = (Math.abs(v) / max) * 100 + '%';
            td.classList.add('hasbar');
            td.append(bar);
          }
          tr.append(td);
        });
        b.append(tr);
      });
      var f = el('tr'),
        twice = profitBy === 'category';
      f.append(el('td', word(twice ? 'js_cat_twice' : 'js_all')));
      a.totals.forEach(function (v, i) {
        var no =
          v === '' && !twice && /^(cost|profit|margin)$/.test(cols[i]) && a.totals[cols.indexOf('known')] !== '100%';
        f.append(el('td', no ? word('js_notknown') : String(v), 'num'));
      });
      var had = document.activeElement && document.activeElement.id;
      $('bynote').textContent = a.count > shown.length ? word('js_first50', { n: a.count.toLocaleString() }) : '';
      fill($('byout'), [
        W.maybe(a.maybe, word('maybe_days')),
        W.edge(
          add(el('div', undefined, 'rs-scroll rs-stick'), add(el('table'), add(el('thead'), h), b, add(el('tfoot'), f)))
        ),
      ]);
      if (had && /^wgrs-by-/.test(had) && document.getElementById(had)) document.getElementById(had).focus();
    });
  }
  $('byopen').addEventListener('click', function () {
    W.openReport(byReport());
  });

  // ---- partly refunded orders ----
  function partlyDialog() {
    var D = dialog(word('js_part_title'), true),
      list = el('div'),
      foot = el('div', undefined, 'rs-acts');
    add(
      D.f,
      el('p', word('js_part_help'), 'quiet'),
      list,
      add(
        foot,
        button(
          word('js_close'),
          function () {
            close(D.d);
            W.pages.profit();
          },
          'main'
        )
      )
    );
    fill(list, W.bones(3));
    D.d.showModal();
    read('partly', W.chosen()).then(function (a) {
      if (a.error) {
        fill(list, [el('p', a.error, 'err')]);
        return;
      }
      fill(list, [
        table(
          [
            [word('by_order')],
            [word('column_total'), 'num'],
            [word('js_part_goods'), 'num'],
            [word('js_part_amount'), 'num'],
          ],
          a.rows.map(function (o) {
            var i = el('input', undefined, 'rp-cost'),
              l = el('a', '#' + o.id + ' ' + o.name, 'rp-link');
            l.href = o.href;
            l.target = '_blank';
            i.inputMode = 'decimal';
            i.maxLength = 20;
            i.value = o.amount === null ? '' : String(o.amount);
            i.setAttribute('aria-label', word('js_part_amount') + ' #' + o.id);
            var was = i.value;
            i.disabled = !S.may.changeOrder;
            i.addEventListener('change', function () {
              ask('refundSave', { id: o.id, amount: i.value }).then(function (b) {
                i.classList.toggle('bad', !!b.error);
                i.title = b.error || '';
                if (b.error) {
                  note.textContent = b.error;
                  note.hidden = false;
                  i.value = was;
                } else {
                  was = i.value;
                  note.hidden = true;
                  i.classList.add('done');
                }
              });
            });
            return add(
              el('tr'),
              add(el('td'), l, el('div', o.day + (o.part ? '' : ', ' + word('js_part_return')), 'quiet')),
              el('td', o.totalText, 'num'),
              el('td', o.goodsText, 'num'),
              add(el('td', undefined, 'num'), i)
            );
          })
        ),
      ]);
      var note = el('p', '', 'err');
      note.hidden = true;
      note.setAttribute('role', 'alert');
      list.append(note);
    });
  }

  // ---- costs ----
  var costOnly = 'missing',
    costCols = { model: true, price: true, margin: true, net: true, from: false },
    costPage = 0,
    costTurn = 0,
    costWait,
    last = null,
    firstCosts = true;
  W.options(
    $('since'),
    [
      ['auto', word('js_since_auto')],
      ['start', word('js_since_start')],
      ['day', word('js_since_day')],
    ],
    'auto'
  );
  var sinceBox = $('since').closest('[data-menu]');
  if (sinceBox && sinceBox.sync) sinceBox.sync();
  $('since').addEventListener('change', function () {
    $('sinceday').hidden = this.value !== 'day';
    if (this.value === 'day' && !$('sinceday').value) $('sinceday').value = S.today;
    fill($('sincehelp'), [W.sign(word('js_since_help_' + this.value))]);
  });
  fill($('sincehelp'), [W.sign(word('js_since_help_auto'))]);
  function since() {
    return $('since').value === 'day' ? $('sinceday').value : $('since').value;
  }
  $('costfind').addEventListener('input', function () {
    clearTimeout(costWait);
    costWait = setTimeout(function () {
      costPage = 0;
      loadCosts();
    }, 300);
  });
  // The filter and the columns are remembered.
  try {
    var keptCosts = JSON.parse(localStorage.getItem('wgrs-costs') || 'null');
    if (keptCosts) {
      if (['missing', 'sold', ''].indexOf(keptCosts.only) >= 0) costOnly = keptCosts.only;
      Object.keys(costCols).forEach(function (k) {
        if (keptCosts.cols && typeof keptCosts.cols[k] === 'boolean') costCols[k] = keptCosts.cols[k];
      });
    }
  } catch (e) {
    /* nothing kept */
  }
  function keepCosts() {
    try {
      localStorage.setItem(
        'wgrs-costs',
        JSON.stringify({ only: costOnly === 'period' ? 'missing' : costOnly, cols: costCols })
      );
    } catch (e) {
      /* not kept */
    }
  }
  fill(
    $('costcols'),
    Object.keys(costCols).map(function (k) {
      var i = el('input');
      i.type = 'checkbox';
      i.checked = costCols[k];
      i.addEventListener('change', function () {
        costCols[k] = i.checked;
        keepCosts();
        countCols();
        loadCosts();
      });
      return add(el('label', undefined, 'tick'), i, word('js_col_' + k));
    })
  );
  function countCols() {
    var n = Object.keys(costCols).filter(function (k) {
      return !costCols[k];
    }).length;
    $('costcolword').textContent = n ? word('js_hidden', { n: n }) : word('js_any');
  }
  countCols();
  W.pages.costs = function (id) {
    var page = root.querySelector('[data-page=costs]');
    if (!S.may.cost) {
      lock(page);
      return;
    }
    if (id === 'period') costOnly = 'period';
    else if (costOnly === 'period') costOnly = 'missing';
    segment(
      $('costonly'),
      (costOnly === 'period' ? [['period', word('js_only_period')]] : []).concat([
        ['missing', word('js_only_missing')],
        ['sold', word('js_only_sold')],
        ['', word('js_only_all')],
      ]),
      costOnly,
      function (v) {
        costOnly = v;
        keepCosts();
        costPage = 0;
        loadCosts();
      }
    );
    costPage = 0;
    loadCosts();
  };
  function loadCosts() {
    var mine = ++costTurn;
    if (firstCosts) {
      fill($('costout'), W.bones(8));
      firstCosts = false;
    } else $('costout').classList.add('rs-busy');
    read('costs', Object.assign({ find: $('costfind').value, only: costOnly, page: costPage }, W.chosen())).then(
      function (a) {
        if (mine !== costTurn) return;
        $('costout').classList.remove('rs-busy');
        if (a.error) {
          fill($('costout'), [empty(a.error, '', 'fa-exclamation-triangle')]);
          return;
        }
        if (a.page === 0) {
          drawLast(a.last);
          drawKnown(a);
          drawOthers(a.others);
        }
        $('costspan').textContent =
          costOnly === 'period'
            ? word('js_period_list', { n: a.count.toLocaleString(), days: W.spanText(a.range.from, a.range.to) })
            : '';
        if (!a.rows.length) {
          fill($('costout'), [
            (costOnly === 'missing' || costOnly === 'period') && !$('costfind').value
              ? empty(word('js_costs_done'), word('js_costs_done_text'), 'fa-check')
              : add(
                  empty(word('js_empty'), word('js_empty_text')),
                  $('costfind').value
                    ? button(word('js_clear'), function () {
                        $('costfind').value = '';
                        loadCosts();
                      })
                    : ''
                ),
          ]);
          fill($('costpager'), []);
          return;
        }
        fill($('costout'), [
          table(
            [[word('by_product')], [word('js_cost'), 'num']].concat(
              costCols.price ? [[word('column_price'), 'num']] : [],
              costCols.from ? [[word('js_col_from')]] : [],
              costCols.margin ? [[word('js_at_price'), 'num']] : [],
              costCols.net ? [[word(costOnly === 'period' ? 'column_net' : 'js_net90'), 'num']] : []
            ),
            a.rows.map(costRow),
            'rp-costs'
          ),
        ]);
        pager(a);
      }
    );
  }
  function drawKnown(a) {
    fill($('costknown'), [
      a.sold
        ? mark(a.exact ? 'good' : 'warn', a.exact ? word('js_cost_exact') : word('js_cost_known', { known: a.known }))
        : mark('info', word('js_cost_nosales')),
    ]);
  }
  // Costs that stand in the product table already can be taken over, after a look at the list.
  function drawOthers(n) {
    $('others').hidden = !n || !S.may.changeCost;
    fill(
      $('others'),
      n
        ? [
            mark('info', plural('js_others', n)),
            button(
              word('js_others_use'),
              function (e) {
                var b = e.currentTarget;
                b.disabled = true;
                read('costOthers').then(function (a) {
                  b.disabled = false;
                  if (a.error) {
                    say(a.error, 'bad');
                    return;
                  }
                  pasteDialog(a.text, 'id');
                });
              },
              'bare'
            ),
          ]
        : []
    );
  }
  function drawLast(l) {
    last = l;
    $('undo').hidden = !l || !S.may.changeCost;
    if (!l) return;
    $('undo').lastChild.textContent = word('js_undo', { what: l.n === 1 ? l.label : plural('js_products', l.n) });
    $('undo').title = l.at;
  }
  function pager(a) {
    var pages = Math.ceil(a.count / 50),
      out = [
        el(
          'span',
          word('js_of', {
            a: (a.page * 50 + 1).toLocaleString(),
            b: Math.min(a.count, a.page * 50 + 50).toLocaleString(),
            n: a.count.toLocaleString(),
          }),
          'quiet'
        ),
      ];
    if (pages > 1) {
      var back = button(word('js_prev'), function () {
          costPage--;
          loadCosts();
        }),
        next = button(word('js_next'), function () {
          costPage++;
          loadCosts();
        });
      back.disabled = !a.page;
      next.disabled = a.page >= pages - 1;
      out.push(add(el('span', undefined, 'rs-acts'), back, next));
    }
    fill($('costpager'), out);
  }
  function shortNumber(n) {
    return n === null ? '' : String(+Number(n).toFixed(4));
  }
  function costRow(p) {
    var tr = el('tr'),
      td = productCell(p, p.name),
      i = el('input', undefined, 'rp-cost'),
      was = shortNumber(p.cost),
      margin = el('td', p.marginText, 'num'),
      under = el('div', costCols.model ? [p.model, p.sku].filter(Boolean).join(', ') : '', 'quiet');
    if (!p.here) under.textContent = word('js_gone');
    var note = el('div', undefined, 'quiet');
    td.querySelector('.first').lastChild.after(under);
    var box = el('span', undefined, 'rp-name');
    var f = td.querySelector('.first');
    box.append(f.children[1], under);
    f.append(box);
    i.inputMode = 'decimal';
    i.maxLength = 20;
    i.value = was;
    i.autocomplete = 'off';
    i.disabled = !S.may.changeCost;
    i.setAttribute('aria-label', word('js_cost_of', { name: p.name }));
    function tellMissing() {
      note.textContent = p.missing && i.value !== '' ? plural('js_miss_before', p.missing) : '';
      note.hidden = !note.textContent;
    }
    tellMissing();
    function save() {
      var value = i.value.trim();
      if (value === was) return;
      i.classList.remove('bad', 'done');
      i.classList.add('busy');
      ask('costSave', { pid: p.pid, cost: value, from: since() }).then(function (a) {
        i.classList.remove('busy');
        if (a.error) {
          i.classList.add('bad');
          i.setAttribute('aria-invalid', 'true');
          note.textContent = a.error;
          note.className = 'err';
          note.hidden = false;
          note.setAttribute('role', 'alert');
          return;
        }
        i.removeAttribute('aria-invalid');
        note.className = 'quiet';
        note.removeAttribute('role');
        was = shortNumber(a.cost);
        i.value = was;
        i.classList.add('done');
        p.cost = a.cost;
        p.missing = a.history.some(function (h) {
          return h.from === '';
        })
          ? 0
          : p.missing;
        tellMissing();
        margin.textContent =
          a.cost !== null && p.price > 0
            ? (Math.round(((p.price - a.cost) / p.price) * 1000) / 10).toLocaleString('en') + '%'
            : '';
        margin.classList.toggle('zero', a.cost !== null && p.price > 0 && a.cost > p.price);
        drawLast(a.last);
        if (p.hist) p.hist = a.history;
      });
    }
    i.addEventListener('change', save);
    i.addEventListener('focus', function () {
      i.select();
    });
    i.addEventListener('keydown', function (e) {
      var all = Array.prototype.slice.call($('costout').querySelectorAll('input.rp-cost')),
        k = all.indexOf(i),
        to = e.key === 'ArrowDown' || e.key === 'Enter' ? all[k + 1] : e.key === 'ArrowUp' ? all[k - 1] : null;
      if (e.key === 'Escape') {
        i.value = was;
        i.classList.remove('bad');
        i.removeAttribute('aria-invalid');
        note.className = 'quiet';
        tellMissing();
      }
      if (e.key === 'Enter') e.preventDefault();
      if (to) {
        e.preventDefault();
        to.focus();
      } else if (e.key === 'Enter') {
        i.blur();
      }
    });
    // Two columns pasted into one cell are a list.
    i.addEventListener('paste', function (e) {
      var t = e.clipboardData.getData('text');
      if (/\n/.test(t.trim()) || /\t/.test(t.trim())) {
        e.preventDefault();
        pasteDialog(t);
      }
    });
    if (p.marginText && p.margin < 0) margin.classList.add('zero');
    var cells = [td, add(el('td', undefined, 'num'), i, note)].concat(
      costCols.price ? [el('td', p.priceText, 'num')] : [],
      costCols.from ? [el('td', p.cost === null ? '' : p.from ? W.longDay(p.from, true) : word('js_from_first'))] : [],
      costCols.margin ? [margin] : [],
      costCols.net ? [el('td', p.net ? p.netText : '', 'num')] : []
    );
    return add.apply(null, [tr].concat(cells));
  }
  $('undo').addEventListener('click', function () {
    if (!last) return;
    $('undo').disabled = true;
    ask('costUndo', { id: last.id }).then(function (a) {
      $('undo').disabled = false;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      say(word('js_undone') + (a.stays ? ' ' + plural('js_stays', a.stays) : ''), a.stays ? 'warn' : 'good');
      drawLast(a.last);
      loadCosts();
    });
  });
  var draft = '';
  $('paste').addEventListener('click', function () {
    pasteDialog(draft);
  });
  function pasteDialog(text, kind) {
    var D = dialog(word('js_paste'), true),
      area = el('textarea'),
      file = el('input'),
      pick = button(
        word('js_file'),
        function () {
          file.click();
        },
        '',
        'fa-upload'
      ),
      by = el('select'),
      codeCol = el('select'),
      costCol = el('select'),
      colBox = el('div', undefined, 'rp-row'),
      out = el('div', undefined, 'rp-preview'),
      foot = el('div', undefined, 'rs-acts'),
      err = el('p', '', 'err'),
      now = null,
      turn = 0;
    err.hidden = true;
    err.setAttribute('role', 'alert');
    area.rows = 7;
    area.value = text;
    area.placeholder = 'SKU-1\t12.50\nSKU-2\t8.90';
    area.spellcheck = false;
    file.type = 'file';
    file.accept = '.csv,.txt,.tsv,text/csv,text/plain';
    file.hidden = true;
    W.options(
      by,
      [
        ['', word('js_by_any')],
        ['sku', 'SKU'],
        ['model', word('column_model')],
        ['id', word('js_by_id')],
      ],
      kind || ''
    );
    D.d.addEventListener('close', function () {
      draft = kind || done ? '' : area.value;
    });
    var done = false,
      save = button(word('js_save_costs'), doSave, 'main');
    save.disabled = true;
    add(
      D.f,
      el('p', word('js_paste_help'), 'quiet'),
      field(word('js_list'), area),
      add(el('div', undefined, 'rp-row'), pick, file, field(word('js_codes'), by)),
      colBox,
      out,
      err,
      add(
        foot,
        button(word('js_cancel'), function () {
          close(D.d);
        }),
        save
      )
    );
    colBox.hidden = true;
    var wait;
    area.addEventListener('input', function () {
      clearTimeout(wait);
      wait = setTimeout(function () {
        codeCol.value = costCol.value = '';
        look(true);
      }, 350);
    });
    by.addEventListener('change', function () {
      look(false);
    });
    [codeCol, costCol].forEach(function (s) {
      s.addEventListener('change', function () {
        look(false);
      });
    });
    file.addEventListener('change', function () {
      var f = file.files[0];
      if (!f) return;
      if (f.size > 2000000) {
        problem(word('js_file_big'));
        return;
      }
      f.arrayBuffer().then(function (buffer) {
        var b = new Uint8Array(buffer),
          kind = b[0] === 255 && b[1] === 254 ? 'utf-16le' : b[0] === 254 && b[1] === 255 ? 'utf-16be' : 'utf-8',
          t = new TextDecoder(kind).decode(buffer);
        if (kind === 'utf-8' && t.indexOf('�') >= 0) t = new TextDecoder('windows-1252').decode(buffer);
        area.value = t;
        file.value = '';
        look(true);
      });
    });
    function problem(t) {
      err.textContent = t;
      err.hidden = !t;
    }
    function look(fresh) {
      problem('');
      if (!area.value.trim()) {
        fill(out, []);
        save.disabled = true;
        colBox.hidden = true;
        now = null;
        return;
      }
      var mine = ++turn,
        q = { text: area.value, by: by.value };
      if (!fresh && !colBox.hidden) {
        q.codeColumn = Number(codeCol.value);
        q.costColumn = Number(costCol.value);
      }
      out.classList.add('rs-busy');
      ask('costRead', q).then(function (a) {
        if (mine !== turn) return;
        out.classList.remove('rs-busy');
        if (a.error) {
          problem(a.error);
          now = null;
          save.disabled = true;
          fill(out, []);
          return;
        }
        now = a;
        colBox.hidden = !a.heads.length;
        if (a.heads.length) {
          var list = a.heads.map(function (h, k) {
            return [k, h || String(k + 1)];
          });
          W.options(codeCol, list, a.codeColumn);
          W.options(costCol, list, a.costColumn);
          fill(colBox, [field(word('js_code_col'), codeCol), field(word('js_cost_col'), costCol)]);
        }
        draw(a);
      });
    }
    function draw(a) {
      var parts = [
          ['good', a.good, 'fa-check-circle'],
          ['doubt', a.doubt, 'fa-question-circle'],
          ['bad', a.bad, 'fa-times-circle'],
        ],
        seg = el('div', undefined, 'rs-seg'),
        body = el('div', undefined, 'rp-list'),
        open = a.good.length ? 'good' : a.doubt.length ? 'doubt' : 'bad';
      a.doubt.forEach(function (r) {
        r.on = false;
      });
      segment(
        seg,
        parts.map(function (p) {
          return [p[0], word('js_p_' + p[0], { n: p[1].length.toLocaleString() })];
        }),
        open,
        list
      );
      function list(kind) {
        var rows = kind === 'good' ? a.good : kind === 'doubt' ? a.doubt : a.bad;
        if (!rows.length) {
          fill(body, [el('p', word('js_empty'), 'quiet rp-pad')]);
          return;
        }
        fill(body, [
          table(
            kind === 'bad'
              ? [[word('js_line_no')], [word('js_code')], [word('js_reason')]]
              : [
                  [word('by_product')],
                  [word('js_code')],
                  [word('js_now_cost'), 'num'],
                  [word('js_new_cost'), 'num'],
                ].concat(kind === 'doubt' ? [[word('js_reason')]] : []),
            rows.slice(0, 200).map(function (r) {
              if (kind === 'bad')
                return add(
                  el('tr'),
                  el('td', String(r.line)),
                  el('td', (r.code + ' ' + r.raw).trim()),
                  el('td', word('js_w_' + r.why))
                );
              var name = el('td');
              if (kind === 'doubt') {
                var c = el('input');
                c.type = 'checkbox';
                c.checked = r.on;
                c.setAttribute('aria-label', word('js_use', { name: r.name }));
                c.addEventListener('change', function () {
                  r.on = c.checked;
                  count();
                });
                add(name, add(el('label', undefined, 'tick rp-tick'), c, r.name));
              } else name.textContent = r.name;
              var tr = add(el('tr'), name, el('td', r.code), el('td', r.oldText || '', 'num'), el('td', r.text, 'num'));
              if (kind === 'doubt') tr.append(el('td', word('js_w_' + r.why)));
              return tr;
            })
          ),
        ]);
        if (rows.length > 200)
          body.append(el('p', word('js_first200', { n: rows.length.toLocaleString() }), 'quiet rp-pad'));
      }
      fill(
        out,
        [seg, body].concat(
          a.same ? [el('p', plural('js_same', a.same), 'quiet rp-pad')] : [],
          a.tooMany ? [el('p', word('js_too_many'), 'err')] : []
        )
      );
      list(open);
      count();
    }
    function rows() {
      return now.good.concat(
        now.doubt.filter(function (r) {
          return r.on;
        })
      );
    }
    function count() {
      var n = rows().length;
      save.disabled = !n || !S.may.changeCost;
      save.firstChild.textContent = n ? plural('js_save_n', n) : word('js_save_costs');
    }
    function doSave() {
      save.disabled = true;
      problem('');
      ask('costSaveMany', {
        from: since(),
        label: word('js_paste_label'),
        rows: rows().map(function (r) {
          return [r.pid, r.cost];
        }),
      }).then(function (a) {
        if (a.error) {
          problem(a.error);
          save.disabled = false;
          return;
        }
        done = true;
        close(D.d);
        var out = now.good.length + now.doubt.length + now.bad.length + now.same - a.saved;
        say(plural('js_saved_costs', a.saved) + (out > 0 ? ' ' + plural('js_not_saved', out) : ''));
        drawLast(a.last);
        costPage = 0;
        loadCosts();
      });
    }
    D.f.addEventListener('submit', function (e) {
      e.preventDefault();
    });
    D.d.showModal();
    area.focus();
    if (text) look(true);
  }

  // ---- stock ----
  var pace = remembered('pace', [30, 90], 30),
    stockOnly = 'soon',
    stockData = null,
    stockTurn = 0;
  W.pages.stock = function (id) {
    if (['soon', 'out', 'later'].indexOf(id) >= 0) {
      stockOnly = id;
      pace = 30;
    }
    var page = root.querySelector('[data-page=stock]');
    if (!S.may.cost) {
      lock(page);
      return;
    }
    segment(
      $('pace'),
      [
        [30, word('js_pace_30')],
        [90, word('js_pace_90')],
      ],
      pace,
      function (v) {
        pace = v;
        keep('pace', v);
        loadStock();
      }
    );
    loadStock();
  };
  function loadStock() {
    var mine = ++stockTurn;
    if (!stockData) fill($('stockout'), W.bones(6));
    else $('stockout').classList.add('rs-busy');
    read('stock', { pace: pace }).then(function (a) {
      if (mine !== stockTurn) return;
      $('stockout').classList.remove('rs-busy');
      if (a.error) {
        fill($('stockout'), [empty(a.error, '', 'fa-exclamation-triangle')]);
        return;
      }
      stockData = a;
      var c = a.count;
      fill(
        $('stockanswer'),
        [mark(c.soon ? 'warn' : 'good', plural2(c.soon ? 'js_stock_soon' : 'js_stock_fine', c.soon))].concat(
          c.out ? [mark('bad', plural2('js_stock_out', c.out))] : []
        )
      );
      segment(
        $('stockonly'),
        [
          ['soon', word('js_s_soon', { n: c.soon })],
          ['out', word('js_s_out', { n: c.out })],
          ['later', word('js_s_later', { n: c.all - c.soon - c.out })],
        ],
        stockOnly,
        function (v) {
          stockOnly = v;
          drawStock();
        }
      );
      drawStock();
    });
  }
  function plural2(key, n) {
    return word(n === 1 ? key + '1' : key, { n: n.toLocaleString(), days: pace });
  }
  // Two numbers that are read side by side. How long a stock lasts is not said, because nobody knows.
  function drawStock() {
    var rows = stockData.rows.filter(function (r) {
      return (r.stock <= 0 ? 'out' : r.stock < r.items ? 'soon' : 'later') === stockOnly;
    });
    // A list that is cut says so in sight.
    fill(
      $('stocknote'),
      [W.sign(word('js_stock_note_' + stockOnly, { days: pace }))].concat(
        stockData.count.all > stockData.rows.length
          ? [el('span', word('js_first300', { n: stockData.count.all.toLocaleString() }), 'quiet')]
          : []
      )
    );
    if (!rows.length) {
      fill($('stockout'), [empty(word('js_stock_none_' + stockOnly), '', 'fa-check')]);
      return;
    }
    fill($('stockout'), [
      table(
        [
          [word('by_product')],
          [word('column_stock'), 'num'],
          [word('js_sold_in', { days: pace }), 'num'],
          [word('column_orders'), 'num'],
          [word('js_last_order')],
        ],
        rows.map(function (r) {
          var td = el('td', r.stock.toLocaleString(), 'num');
          if (r.stock <= 0) td.classList.add('zero');
          return add(
            el('tr'),
            productCell(r, r.name),
            td,
            el('td', r.items.toLocaleString(), 'num'),
            el('td', r.orders.toLocaleString(), 'num'),
            el('td', W.longDay(r.last, true))
          );
        }),
        'rp-stock'
      ),
    ]);
  }

  // ---- one product ----
  var thingTurn = 0;
  function back(box, text) {
    var b = button(text, W.back, 'bare', 'fa-arrow-left');
    b.classList.add('rp-back');
    box.append(b);
  }
  W.pages.product = function (id) {
    var box = $('product'),
      mine = ++thingTurn;
    if (box.dataset.id !== id) {
      fill(box, W.bones(2, 'tall'));
      box.dataset.id = id;
    }
    read('product', Object.assign({ id: id }, W.chosen())).then(function (a) {
      if (mine !== thingTurn) return;
      if (a.error) {
        fill(box, [empty(a.error, '', 'fa-lock')]);
        back(box, word('js_back'));
        return;
      }
      W.tell(a.range);
      var p = a.product,
        head = el('div', undefined, 'rp-head'),
        names = el('div', undefined, 'w'),
        acts = el('div', undefined, 'rs-acts'),
        facts = [];
      if (p.model) facts.push(word('column_model') + ' ' + p.model);
      if (p.sku) facts.push('SKU ' + p.sku);
      if (p.price) facts.push(word('js_price', { price: p.price }));
      if (!p.here) facts.push(word('js_gone'));
      else if (!p.on) facts.push(word('js_off'));
      add(names, el('h2', p.name || word('js_unnamed')), el('p', facts.join(', '), 'quiet'));
      if (p.edit) {
        var e = el('a', word('js_edit_product'), 'btn2');
        e.href = p.edit;
        acts.append(e);
      }
      names.append(
        add(
          el('div', undefined, 'rs-tos'),
          W.to('products', 'product/' + id, word('js_to_products')),
          W.to('seo', p.name ? 'texts/~' + encodeURIComponent(p.name) : '', word('js_to_seo'))
        )
      );
      fill(head, []);
      back(head, word('js_back'));
      var pic = picture(p.picture);
      pic.classList.add('big');
      add(head, pic, names, acts);
      var series = W.seriesOf(a.days),
        tiles = el('dl', undefined, 'rs-tiles'),
        orders = function () {
          W.openReport(W.orderReport(['date', 'name', 'state', 'items', 'net', 'total'], 'date', { pick: a.pick }));
        };
      fill(
        tiles,
        a.tiles.map(function (t) {
          return W.tile(t, series[t.id], t.id === 'profit' ? null : orders, a.pick);
        })
      );
      var chart = el('div'),
        title = el('h2'),
        legend = el('div', undefined, 'rs-legend'),
        card = add(el('section', undefined, 'rs-card'), add(el('header'), title, legend), chart);
      var side = el('div', undefined, 'rp-side'),
        stock = add(
          el('section', undefined, 'rs-card'),
          add(el('header'), el('h2', word('js_stock_title'))),
          el('div')
        ),
        cost = add(el('section', undefined, 'rs-card'), add(el('header'), el('h2', word('js_cost'))), el('div'));
      drawOneStock(stock.lastChild, a);
      drawHistory(cost.lastChild, a);
      add(side, stock, cost);
      var lists = el('div', undefined, 'rp-lists'),
        buyers = el('div'),
        together = el('div'),
        bcard = add(
          el('section', undefined, 'rs-card'),
          add(el('header'), el('h2', word('js_who')), el('span', plural('js_people', a.buyerCount), 'quiet')),
          buyers
        ),
        tcard = add(el('section', undefined, 'rs-card'), add(el('header'), el('h2', word('js_together'))), together);
      if (!a.mayBuyers) fill(buyers, [el('p', word('js_may_not'), 'quiet')]);
      else if (!a.buyers.length) fill(buyers, [el('p', word('js_nobody'), 'quiet')]);
      else {
        fill(
          buyers,
          a.buyers.map(function (b) {
            return add(
              el('div', undefined, 'rp-line'),
              W.customerLink(b.id, b.name || word('js_unnamed')),
              el('span', b.n === 1 ? word('js_order') : word('js_orders', { n: b.n }), 'quiet'),
              el('span', b.last ? W.longDay(b.last, true) : '', 'quiet')
            );
          })
        );
        if (a.buyerCount > a.buyers.length)
          buyers.append(
            button(
              word('js_show_all', { n: a.buyerCount }),
              function () {
                W.openReport(
                  W.make(
                    p.name,
                    Object.assign(
                      {
                        source: 'orders',
                        by: 'customer',
                        columns: ['orders', 'net', 'last', 'email'],
                        sort: 'orders',
                        down: true,
                        pick: a.pick,
                      },
                      W.asPeriod()
                    )
                  )
                );
              },
              'bare'
            )
          );
      }
      fill(
        together,
        a.together.length
          ? a.together.map(function (t) {
              return add(
                el('div', undefined, 'rp-line'),
                picture(t.picture),
                W.productLink(t.pid, t.name || word('js_unnamed')),
                el('span', plural('js_in_orders', t.n), 'quiet')
              );
            })
          : [el('p', word('js_alone'), 'quiet')]
      );
      add(lists, bcard, tcard);
      fill(box, [head, tiles, W.maybe(a.maybe), add(el('div', undefined, 'rs-two'), card, side), lists]);
      W.salesChart(chart, title, legend, a, word('column_net'));
    });
  };
  function drawOneStock(box, a) {
    var p = a.product,
      f = a.forecast;
    if (!p.here) {
      fill(box, [el('p', word('js_gone'), 'quiet')]);
      return;
    }
    if (!p.counts) {
      fill(box, [el('p', word('js_not_counted'), 'quiet')]);
      return;
    }
    fill(box, [
      add(el('div', undefined, 'rp-big'), el('b', p.stock.toLocaleString()), el('span', word('js_left'))),
      el(
        'p',
        f ? plural('js_one_pace', f.items) + (p.stock < f.items ? ' ' + word('js_one_low') : '') : word('js_one_none'),
        'quiet'
      ),
    ]);
  }
  // Undo stands where the change was made.
  function undoLine(l, pid) {
    if (!l) return;
    say(word('js_saved'));
    var box = $('message').firstChild;
    if (!box) return;
    box.append(
      button(
        word('js_undo', { what: l.n === 1 ? l.label : plural('js_products', l.n) }),
        function (e) {
          e.currentTarget.disabled = true;
          ask('costUndo', { id: l.id }).then(function (a) {
            say(
              a.error || word('js_undone') + (a.stays ? ' ' + plural('js_stays', a.stays) : ''),
              a.error ? 'bad' : 'good'
            );
            if (location.hash === '#product/' + pid) W.pages.product(String(pid));
          });
        },
        'bare',
        'fa-undo'
      )
    );
  }
  function drawHistory(box, a) {
    var pid = a.product.id,
      list = el('div');
    function draw(h) {
      fill(
        list,
        h.length
          ? h.map(function (r) {
              var row = add(
                el('div', undefined, 'rp-line'),
                el('b', r.text),
                add(
                  el('span', undefined, 'w'),
                  el('span', r.from ? word('js_from_day', { day: W.longDay(r.from, true) }) : word('js_from_start')),
                  el('div', word('js_changed_by', { who: r.person || word('js_unnamed'), at: r.changed }), 'quiet')
                )
              );
              if (S.may.changeCost) {
                var b = button(
                  '',
                  function () {
                    ask('costRemove', { pid: pid, from: r.from }).then(function (x) {
                      if (x.error) {
                        say(x.error, 'bad');
                        return;
                      }
                      undoLine(x.last, pid);
                      W.pages.product(String(pid));
                    });
                  },
                  'bare danger',
                  'fa-trash-o'
                );
                b.setAttribute('aria-label', word('js_delete') + ' ' + r.text);
                row.append(b);
              }
              return row;
            })
          : [el('p', word('js_no_cost_yet'), 'quiet')]
      );
    }
    draw(a.history);
    var parts = [list];
    if (S.may.changeCost) {
      var form = el('form', undefined, 'rp-new'),
        n = el('input'),
        s = el('select'),
        d = el('input');
      n.inputMode = 'decimal';
      n.maxLength = 20;
      d.type = 'date';
      d.value = S.today;
      d.hidden = true;
      d.setAttribute('aria-label', word('js_since_day'));
      W.options(
        s,
        [
          ['auto', word('js_since_auto')],
          ['start', word('js_since_start')],
          ['day', word('js_since_day')],
        ],
        'auto'
      );
      s.addEventListener('change', function () {
        d.hidden = s.value !== 'day';
      });
      var ok = button(word('js_set_cost'), function () {}, 'main');
      ok.type = 'submit';
      var wrong = el('p', '', 'err');
      wrong.hidden = true;
      wrong.setAttribute('role', 'alert');
      add(form, field(word('js_new_cost'), n), field(word('js_counts_from'), s), d, wrong, ok);
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!n.value.trim()) {
          n.focus();
          return;
        }
        ok.disabled = true;
        ask('costSave', { pid: pid, cost: n.value, from: s.value === 'day' ? d.value : s.value }).then(function (x) {
          ok.disabled = false;
          if (x.error) {
            wrong.textContent = x.error;
            wrong.hidden = false;
            return;
          }
          undoLine(x.last, pid);
          W.pages.product(String(pid));
        });
      });
      parts.push(form);
    }
    fill(box, parts);
  }

  // ---- one customer ----
  W.pages.customer = function (id) {
    var box = $('customer'),
      mine = ++thingTurn;
    if (box.dataset.id !== id) {
      fill(box, W.bones(2, 'tall'));
      box.dataset.id = id;
    }
    read('customer', Object.assign({ id: id }, W.chosen())).then(function (a) {
      if (mine !== thingTurn) return;
      if (a.error) {
        fill(box, [empty(a.error, '', 'fa-lock')]);
        back(box, word('js_back'));
        return;
      }
      W.tell(a.range);
      var c = a.customer,
        head = el('div', undefined, 'rp-head'),
        names = el('div', undefined, 'w'),
        acts = el('div', undefined, 'rs-acts');
      add(
        names,
        el('h2', c.name || word('js_unnamed')),
        el('p', [c.email, c.country, c.account ? '' : word('js_guest')].filter(Boolean).join(', '), 'quiet')
      );
      if (c.edit) {
        var e = el('a', word('js_edit_customer'), 'btn2');
        e.href = c.edit;
        acts.append(e);
      }
      back(head, word('js_back'));
      add(head, names, acts);
      var strip = el('dl', undefined, 'rs-strip rp-strip'),
        one = function (t, v) {
          strip.append(add(el('div'), el('dt', t), el('dd', v)));
        };
      one(word('js_all_net'), a.all.net);
      if (a.all.profit)
        one(a.all.known ? word('js_all_profit_part', { known: a.all.known }) : word('js_all_profit'), a.all.profit);
      one(word('js_all_orders'), a.all.orders.toLocaleString());
      if (a.all.refunded) one(word('js_all_refunded'), a.all.refunded.toLocaleString());
      if (c.first) one(word('column_first'), W.longDay(c.first, true));
      if (c.last) one(word('column_last'), W.longDay(c.last, true));
      var series = W.seriesOf(a.days),
        tiles = el('dl', undefined, 'rs-tiles');
      fill(
        tiles,
        a.tiles.map(function (t) {
          return W.tile(
            t,
            t.id === 'profit' ? null : series[t.id],
            t.id === 'profit'
              ? null
              : function () {
                  W.openReport(W.orderReport(['date', 'state', 'items', 'net', 'total'], 'date', { pick: a.pick }));
                },
            a.pick
          );
        })
      );
      if (a.tiles.length < 4) tiles.classList.add('rp-three');
      var chart = el('div'),
        title = el('h2'),
        legend = el('div', undefined, 'rs-legend'),
        card = add(el('section', undefined, 'rs-card'), add(el('header'), title, legend), chart),
        orders = el('div'),
        usual = el('div');
      fill(
        orders,
        a.orders
          .map(function (o) {
            return W.orderLine(o, true);
          })
          .concat(
            a.all.orders + a.all.refunded > a.orders.length
              ? [
                  button(
                    word('js_all_orders_open'),
                    function () {
                      W.openReport(
                        W.make(c.name, {
                          source: 'orders',
                          by: 'order',
                          period: 'all',
                          columns: ['date', 'state', 'items', 'net', 'total'],
                          sort: 'date',
                          down: true,
                          pick: a.pick,
                        })
                      );
                    },
                    'bare'
                  ),
                ]
              : []
          )
      );
      fill(
        usual,
        a.usual.length
          ? a.usual.map(function (u) {
              return add(
                el('div', undefined, 'rp-line'),
                picture(u.picture),
                W.productLink(u.pid, u.name || word('js_unnamed')),
                el('span', word('js_usual', { n: u.items, o: u.orders }), 'quiet'),
                el('b', u.net)
              );
            })
          : [el('p', word('js_empty'), 'quiet')]
      );
      fill(box, [
        head,
        strip,
        tiles,
        W.maybe(a.maybe),
        add(
          el('div', undefined, 'rp-lists'),
          add(el('section', undefined, 'rs-card'), add(el('header'), el('h2', word('js_usual_title'))), usual),
          add(el('section', undefined, 'rs-card'), add(el('header'), el('h2', word('column_orders'))), orders)
        ),
        card,
      ]);
      card.classList.add('rs-gap');
      W.salesChart(chart, title, legend, a, word('column_net'));
    });
  };

  // ---- emails ----
  var calPage = 0;
  W.pages.emails = function () {
    if (!S.may.orders) {
      lock(root.querySelector('[data-page=emails]'));
      return;
    }
    loadDigests();
    loadCalendar();
  };
  function loadDigests() {
    read('digests').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      // Before the first one it says what it brings. What the hosting account has to do matters only then.
      var first = !a.digests.length;
      fill(
        $('cronline'),
        [
              a.cronAt ? mark('good', word('js_cron_at', { at: a.cronAt })) : mark('warn', word('js_cron_never')),
            ].concat(
              S.canChange
                ? [
                    button(
                      word('js_cron_show'),
                      function () {
                        go('settings');
                        $('moreset').open = true;
                        setTimeout(function () {
                          $('cronbox').scrollIntoView({ block: 'center' });
                        }, 300);
                      },
                      'bare'
                    ),
                  ]
                : []
            )
      );
      $('newdigest').hidden = !S.canChange;
      $('digesthead').hidden = first;
      if (first) {
        fill($('digests'), [
          add(empty(word('js_no_digests'), word('js_no_digests_text'), 'fa-envelope-o'), $('newdigest'), $('cronline')),
        ]);
        $('mailhead').hidden = true;
        return;
      }
      $('mailhead').hidden = false;
      $('mailhead').prepend($('cronline'));
      $('mailact').append($('newdigest'));
      fill($('digests'), [
        add.apply(
          null,
          [el('ul', undefined, 'rs-saved')].concat(
            a.digests.map(function (d) {
              var w = el('div', undefined, 'w'),
                name = el('button', d.name),
                acts = el('div', undefined, 'rs-acts'),
                status = el('div');
              name.type = 'button';
              name.addEventListener('click', function () {
                digestDialog(d);
              });
              add(
                w,
                name,
                el(
                  'div',
                  (d.name === d.email ? '' : d.email + ', ') +
                    d.parts
                      .map(function (p) {
                        return word('js_part_' + p).toLowerCase();
                      })
                      .join(', '),
                  'quiet'
                )
              );
              if (d.problem) w.append(add(el('div'), mark('bad', d.problem)));
              add(
                status,
                add(el('span', undefined, 'rs-pill'), icon('fa-envelope-o'), word('js_sch_' + d.schedule)),
                el(
                  'div',
                  (d.sent && d.sent > '1' ? word('js_last_sent', { date: d.sent.slice(0, 10) }) + ', ' : '') +
                    (d.next
                      ? word('js_next_day', { day: d.next === S.today ? word('js_today') : W.longDay(d.next) })
                      : ''),
                  'quiet'
                )
              );
              if (S.canChange) {
                acts.append(
                    button(
                      word('js_test'),
                      function (e) {
                        var b = e.currentTarget;
                        b.disabled = true;
                        read('digestSend', { id: d.id }).then(function (x) {
                          b.disabled = false;
                          loadDigests();
                          loadCalendar();
                          say(x.error || word('js_test_sent', { email: d.email }), x.error ? 'bad' : 'good');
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
                      ask('digestRemove', { id: d.id }).then(function (x) {
                        if (x.error) say(x.error, 'bad');
                        loadDigests();
                        loadCalendar();
                      });
                    },
                    'bare danger',
                    'fa-trash-o'
                  )
                );
              }
              acts.append(
                button(word('js_open'), function () {
                  digestDialog(d);
                })
              );
              return add(el('li'), w, status, acts);
            })
          )
        ),
      ]);
    });
  }
  $('newdigest').addEventListener('click', function () {
    digestDialog(null);
  });
  var newMail = null;
  function digestDialog(d) {
    var fresh = !d,
      kept = fresh ? newMail : null,
      saved = false;
    if (kept) d = kept;
    var D = dialog(word(fresh ? 'js_digest_new' : 'js_digest_edit')),
      name = el('input'),
      email = el('input'),
      schedule = el('select'),
      parts = el('div', undefined, 'rp-parts'),
      err = el('p', '', 'err'),
      foot = el('div', undefined, 'rs-acts');
    err.hidden = true;
    err.setAttribute('role', 'alert');
    name.maxLength = 100;
    name.value = d && d.name !== d.email ? d.name : '';
    email.type = 'email';
    email.maxLength = 96;
    email.value = d ? d.email : S.email;
    W.options(
      schedule,
      ['daily', 'weekly', 'monthly'].map(function (x) {
        return [x, word('js_sch_' + x)];
      }),
      d ? d.schedule : 'weekly'
    );
    S.parts.forEach(function (p) {
      var i = el('input');
      i.type = 'checkbox';
      i.value = p;
      i.checked = d
        ? d.parts.indexOf(p) >= 0
        : p !== 'refunds' && (S.may.cost || ['profit', 'best', 'stock'].indexOf(p) < 0);
      i.disabled = !S.may.cost && ['profit', 'best', 'stock'].indexOf(p) >= 0;
      parts.append(add(el('label', undefined, 'tick'), i, word('js_part_' + p)));
    });
    function on() {
      return Array.prototype.filter
        .call(parts.querySelectorAll('input'), function (i) {
          return i.checked;
        })
        .map(function (i) {
          return i.value;
        });
    }
    var save = button(word('js_save'), function () {}, 'main');
    save.type = 'submit';
    save.disabled = !S.canChange;
    // What was typed into a new one is there again after Escape.
    D.d.addEventListener('close', function () {
      if (fresh)
        newMail = saved ? null : { id: 0, name: name.value, email: email.value, schedule: schedule.value, parts: on() };
    });
    add(
      D.f,
      field(word('js_to'), email),
      field(word('js_digest_name'), name, word('js_digest_name_help')),
      field(word('js_when'), schedule),
      el('p', word('js_what'), 'rp-label'),
      parts,
      err,
      add(
        foot,
        button(
          word('js_look'),
          function () {
            view(schedule.value, on());
          },
          'bare',
          'fa-eye'
        ),
        button(word('js_cancel'), function () {
          close(D.d);
        }),
        save
      )
    );
    D.f.addEventListener('submit', function (e) {
      e.preventDefault();
      save.disabled = true;
      ask('digestSave', {
        id: d ? d.id : 0,
        name: name.value,
        email: email.value,
        schedule: schedule.value,
        parts: on(),
      }).then(function (a) {
        save.disabled = false;
        if (a.error) {
          err.textContent = a.error;
          err.hidden = false;
          return;
        }
        saved = true;
        close(D.d);
        say(word('js_digest_saved'));
        loadDigests();
        loadCalendar();
      });
    });
    D.d.showModal();
  }
  function view(schedule, parts) {
    var D = dialog(word('js_look_title'), true),
      subject = el('p', word('js_loading'), 'quiet'),
      frame = el('iframe', undefined, 'rp-mail');
    frame.setAttribute('sandbox', '');
    frame.title = word('js_look_title');
    add(D.f, subject, frame, add(el('div', undefined, 'rs-acts'), shut(D)));
    D.d.showModal();
    read('digestView', { schedule: schedule, parts: parts }).then(function (a) {
      if (a.error) {
        subject.textContent = a.error;
        frame.remove();
        return;
      }
      subject.textContent = a.subject;
      frame.srcdoc = a.html;
    });
  }
  // A sent email stays as it was. What would be different today stands above it.
  function viewSent(id) {
    var D = dialog(word('js_sent_title'), true),
      subject = el('p', word('js_loading'), 'quiet'),
      diff = el('div'),
      frame = el('iframe', undefined, 'rp-mail');
    frame.setAttribute('sandbox', '');
    frame.title = word('js_sent_title');
    add(D.f, subject, diff, frame, add(el('div', undefined, 'rs-acts'), shut(D)));
    D.d.showModal();
    read('sentView', { id: id }).then(function (a) {
      if (a.error) {
        subject.textContent = a.error;
        frame.remove();
        return;
      }
      subject.textContent = a.subject + ', ' + word('js_sent_on', { at: a.at, email: a.email });
      frame.srcdoc = a.html;
      if (a.changed.length)
        fill(diff, [
          el('p', word('js_changed_since'), 'rp-label'),
          add.apply(
            null,
            [el('dl', undefined, 'rp-sum')].concat(
              a.changed.map(function (c) {
                return add(
                  el('div'),
                  el('dt', c.name),
                  el('dd', word('js_then_now', { then: c.then, now: c.now || word('js_notknown') }))
                );
              })
            )
          ),
        ]);
      else fill(diff, [mark('good', word('js_same_now'))]);
    });
  }
  $('calback').addEventListener('click', function () {
    calPage--;
    loadCalendar();
  });
  $('calnext').addEventListener('click', function () {
    calPage++;
    loadCalendar();
  });
  function loadCalendar() {
    ask('calendar', { page: calPage }).then(function (a) {
      if (a.error) return;
      $('calback').disabled = calPage <= -3;
      $('calnext').disabled = calPage >= 12;
      $('caltitle').textContent = word('js_cal', { days: W.longDay(a.from) + ' – ' + W.longDay(a.to, true) });
      var days = [],
        grid = el('ol', undefined, 'rp-cal'),
        names = word('js_weekdays').split('|'),
        heads = el('div', undefined, 'rp-calhead');
      names.forEach(function (n) {
        heads.append(el('span', n));
      });
      for (var k = 0; k < 35; k++) {
        var t = new Date(a.from + 'T12:00:00Z');
        t.setUTCDate(t.getUTCDate() + k);
        days.push(t.toISOString().slice(0, 10));
      }
      days.forEach(function (day) {
        var list = a.entries.filter(function (e) {
            return e.day === day;
          }),
          li = el(
            'li',
            undefined,
            (day === a.today ? 'today' : '') + (day < a.today ? ' past' : '') + (list.length ? '' : ' none')
          ),
          date = new Date(day + 'T00:00:00');
        add(
          li,
          el('time', date.toLocaleDateString(lang, { weekday: 'short', month: 'short', day: 'numeric' }), 'long'),
          el(
            'time',
            day.slice(8) === '01' || day === a.from
              ? date.toLocaleDateString(lang, { month: 'short', day: 'numeric' })
              : String(Number(day.slice(8))),
            'short'
          )
        );
        function entry(e) {
          var b = el(e.sent ? 'button' : 'span', undefined, 'rp-ev ' + e.state);
          if (e.sent) {
            b.type = 'button';
            b.addEventListener('click', function () {
              viewSent(e.sent);
            });
          }
          b.title = e.name + ', ' + e.email + (e.note ? ', ' + e.note : '') + ', ' + word('js_ev_' + e.state);
          return add(
            b,
            icon(
              e.state === 'failed'
                ? 'fa-times-circle'
                : e.state === 'sent'
                  ? 'fa-check'
                  : e.kind === 'report'
                    ? 'fa-file-text-o'
                    : 'fa-envelope-o'
            ),
            el('span', e.name),
            el('span', word('js_ev_' + e.state), 'sr-only')
          );
        }
        list.sort(function (x, y) {
          return x.kind === y.kind ? 0 : x.kind === 'digest' ? -1 : 1;
        });
        list.slice(0, 4).forEach(function (e) {
          li.append(entry(e));
        });
        if (list.length > 4) {
          var more = el('button', word('js_ev_more', { n: list.length - 4 }), 'rp-link rp-evmore');
          more.type = 'button';
          more.addEventListener('click', function () {
            more.remove();
            list.slice(4).forEach(function (e) {
              li.append(entry(e));
            });
          });
          li.append(more);
        }
        grid.append(li);
      });
      fill(
        $('calendar'),
        a.entries.length
          ? [
              heads,
              grid,
              add(
                el('div', undefined, 'rs-legend rp-callegend'),
                add(el('span'), icon('fa-envelope-o'), word('js_leg_mail')),
                add(el('span'), icon('fa-file-text-o'), word('js_leg_report')),
                add(el('span'), icon('fa-check'), word('js_leg_sent')),
                add(el('span'), icon('fa-times-circle'), word('js_leg_failed'))
              ),
            ]
          : [el('p', word('js_cal_none') + '. ' + word('js_cal_none_text'), 'quiet')]
      );
    });
  }

  // ---- settings ----
  var set = null;
  W.pages.settings = function () {
    if (!S.may.orders) {
      root.querySelectorAll('[data-setting]').forEach(function (b) {
        b.hidden = true;
      });
      return;
    }
    read('settings').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      drawSettings(a);
    });
  };
  function saved(a) {
    if (a.error) {
      say(a.error, 'bad');
      window.scrollTo(0, 0);
      return;
    }
    say(word('js_saved'));
    drawSettings(a);
  }
  function listOf(role) {
    return set.statuses
      .filter(function (s) {
        return s.role === role;
      })
      .map(function (s) {
        return s.name;
      });
  }
  function drawSettings(a) {
    set = a;
    if (a.roles) S.roles = a.roles;
    var lines = ['sale', 'refund', 'part', 'out']
      .map(function (r) {
        var l = listOf(r);
        return l.length ? add(el('p'), el('b', word('js_role_' + r) + ': '), l.join(', ')) : null;
      })
      .filter(Boolean);
    var d = el('details', undefined, 'rp-more'),
      rows = el('div', undefined, 'rp-roles');
    a.statuses.forEach(function (s) {
      var sel = el('select');
      W.options(
        sel,
        ['sale', 'refund', 'part', 'out'].map(function (r) {
          return [r, word('js_role_' + r)];
        }),
        s.role
      );
      sel.disabled = !S.canChange;
      sel.setAttribute('aria-label', s.name);
      sel.addEventListener('change', function () {
        var m = {};
        set.statuses.forEach(function (x) {
          m[x.id] = x.id === s.id ? sel.value : x.role;
        });
        var was = s.role;
        ask('settingsSave', { statuses: m }).then(function (b) {
          if (b.error) sel.value = was;
          saved(b);
          if (!b.error) $('counts').querySelector('details').open = true;
        });
      });
      rows.append(add(el('div', undefined, 'rp-role'), el('span', s.name), sel));
    });
    add(d, el('summary', word('js_change')), rows);
    fill($('counts'), lines.concat(a.byname ? [W.maybe([{ id: 'byname', n: 2, text: '' }])] : [], [d]));
    drawFees($('fees'), 'pay', a.pay, word('js_no_pay'));
    fill(
      $('shipmode'),
      ['paid', 'order', 'method'].map(function (m) {
        var i = el('input');
        i.type = 'radio';
        i.name = 'wgrs-shipmode';
        i.value = m;
        i.checked = a.shipmode === m;
        i.disabled = !S.canChange;
        i.addEventListener('change', function () {
          ask('settingsSave', { shipmode: m }).then(saved);
        });
        return add(el('label', undefined, 'tick'), i, word('js_shipmode_' + m));
      })
    );
    fill($('shipfees'), []);
    if (a.shipmode === 'order')
      drawFees(
        $('shipfees'),
        'order',
        [{ code: '', name: word('js_each_order'), n: null, total: '', rules: a.order }],
        ''
      );
    else if (a.shipmode === 'method') drawFees($('shipfees'), 'ship', a.ship, word('js_no_ship'));
    $('kept').textContent = word('js_kept', { size: a.size });
    var own = a.lines.filter(function (l) {
      return !l.core;
    });
    $('linesbox').hidden = !own.length;
    fill(
      $('lines'),
      own.map(function (l) {
        var sel = el('select');
        W.options(
          sel,
          [
            ['auto', word('js_lr_auto')],
            ['discount', word('js_lr_discount')],
            ['other', word('js_lr_other')],
            ['shipping', word('js_lr_shipping')],
            ['tax', word('js_lr_tax')],
            ['paid', word('js_lr_paid')],
          ],
          l.role
        );
        sel.disabled = !S.canChange;
        sel.setAttribute('aria-label', l.title);
        sel.addEventListener('change', function () {
          var m = {};
          set.lines.forEach(function (x) {
            if (!x.core) {
              var r = x.code === l.code ? sel.value : x.role;
              if (r !== 'auto') m[x.code] = r;
            }
          });
          ask('settingsSave', { lines: m }).then(saved);
        });
        return add(
          el('div', undefined, 'rp-role'),
          add(
            el('span'),
            l.title + ' ',
            el('small', word('js_lr_used', { n: l.n.toLocaleString(), total: l.total }), 'quiet')
          ),
          sel
        );
      })
    );
  }
  // One line per method: the amount that counts now, and a way to change it.
  function drawFees(box, kind, list, none) {
    if (!list.length) {
      fill(box, [el('p', none, 'quiet')]);
      return;
    }
    fill(
      box,
      list.map(function (m) {
        var row = el('div', undefined, 'rp-fee'),
          now = m.rules.filter(function (r) {
            return r.from === '' || r.from <= S.today;
          })[0],
          what = add(
            el('div', undefined, 'w'),
            el('b', m.name || word('js_no_method')),
            el('div', m.n === null ? '' : word('js_fee_used', { n: m.n.toLocaleString(), total: m.total }), 'quiet')
          ),
          text = el(
            'span',
            now ? feeText(kind, now) : word(kind === 'pay' ? 'js_fee_none' : 'js_ship_none'),
            now ? '' : 'rp-warn'
          );
        add(row, what, text);
        if (S.canChange)
          row.append(
            button(
              word(now ? 'js_change' : 'js_enter'),
              function () {
                feeDialog(kind, m, now);
              },
              'bare'
            )
          );
        var rest = m.rules.filter(function (r) {
          return r !== now;
        });
        if (rest.length) {
          var h = el('details', undefined, 'rp-more wide');
          h.append(el('summary', word('js_fee_history')));
          m.rules.forEach(function (r) {
            var l = add(
              el('div', undefined, 'rp-line'),
              el('b', feeText(kind, r)),
              el('span', r.from ? word('js_from_day', { day: W.longDay(r.from, true) }) : word('js_from_start'), 'w')
            );
            if (S.canChange) {
              var x = button(
                '',
                function () {
                  ask('feeSave', { kind: kind, code: m.code, from: r.from || 'start', remove: true }).then(saved);
                },
                'bare danger',
                'fa-trash-o'
              );
              x.setAttribute('aria-label', word('js_delete') + ' ' + feeText(kind, r));
              l.append(x);
            }
            h.append(l);
          });
          row.append(h);
        }
        return row;
      })
    );
  }
  function cash(n) {
    return (
      S.symbol[0] +
      Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 4 }) +
      S.symbol[1]
    );
  }
  function feeText(kind, r) {
    return kind !== 'pay'
      ? cash(r.fixed)
      : r.percent && r.fixed
        ? word('js_fee_both', { percent: r.percent, fixed: cash(r.fixed) })
        : r.percent
          ? word('js_fee_percent', { percent: r.percent })
          : word('js_fee_fixed', { fixed: cash(r.fixed) });
  }
  function feeDialog(kind, m, now) {
    var D = dialog(m.name || word('js_no_method')),
      percent = el('input'),
      fixed = el('input'),
      from = el('select'),
      day = el('input'),
      err = el('p', '', 'err');
    err.hidden = true;
    err.setAttribute('role', 'alert');
    percent.inputMode = fixed.inputMode = 'decimal';
    percent.maxLength = fixed.maxLength = 12;
    percent.value = now ? now.percent : '';
    fixed.value = now ? now.fixed : '';
    day.type = 'date';
    day.value = S.today;
    W.options(
      from,
      [
        ['start', word('js_since_start')],
        ['day', word('js_since_day')],
      ],
      now ? 'day' : 'start'
    );
    var dayField = field(word('js_day'), day);
    dayField.hidden = from.value !== 'day';
    from.addEventListener('change', function () {
      dayField.hidden = from.value !== 'day';
    });
    var save = button(word('js_save'), function () {}, 'main');
    save.type = 'submit';
    if (kind === 'pay') D.f.append(field(word('js_percent'), percent, word('js_percent_help')));
    add(
      D.f,
      field(word(kind === 'pay' ? 'js_fixed' : 'js_ship_fixed'), fixed),
      field(word('js_counts_from'), from),
      dayField,
      err,
      add(
        el('div', undefined, 'rs-acts'),
        button(word('js_cancel'), function () {
          close(D.d);
        }),
        save
      )
    );
    D.f.addEventListener('submit', function (e) {
      e.preventDefault();
      save.disabled = true;
      ask('feeSave', {
        kind: kind,
        code: m.code,
        percent: percent.value,
        fixed: fixed.value,
        from: from.value === 'day' ? day.value : 'start',
      }).then(function (a) {
        save.disabled = false;
        if (a.error) {
          err.textContent = a.error;
          err.hidden = false;
          return;
        }
        close(D.d);
        saved(a);
      });
    });
    D.d.showModal();
  }
});
