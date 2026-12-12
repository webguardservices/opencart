// Products Studio. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  var setup = document.getElementById('wgps-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wgps'),
    K = WebGuardKit(S, root, 'wgps');
  if (!S.reading) return;
  var $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    mark = K.mark,
    say = K.say,
    empty = K.empty,
    ask = K.ask;
  var V = { filter: {}, limit: 50, lang: S.lang, group: S.group, options: false, cols: null },
    total = null,
    page = 0,
    views = [],
    viewId = 0,
    lists = {},
    tab = 'edit',
    asked = 0,
    STORE = 'wgps_draft_' + S.who;
  S.sheetLang = V.lang;
  function num(n) {
    return Number(n).toLocaleString('en-US');
  }
  function many(n, key) {
    return word(key + (n === 1 ? '_1' : '_n'), { n: num(n) });
  }
  function field(label, control, help, id) {
    var f = el('div', undefined, 'field'),
      l = el('label', label);
    control.id = control.id || id;
    l.htmlFor = control.id;
    add(f, l, control);
    if (help) f.append(el('small', help, 'quiet'));
    return f;
  }
  function select(list, value) {
    var s = el('select');
    K.options(s, list, value);
    return s;
  }
  function input(type, value) {
    var i = el('input');
    i.type = type || 'text';
    if (value !== undefined) i.value = value;
    i.autocomplete = 'off';
    return i;
  }
  function later(fn, ms) {
    var t;
    return function () {
      clearTimeout(t);
      t = setTimeout(fn, ms);
    };
  }
  function tick(label, on, fn) {
    var l = el('label', undefined, 'tick'),
      c = input('checkbox');
    c.checked = on;
    c.addEventListener('change', function () {
      fn(c.checked);
    });
    return add(l, c, el('span', label));
  }
  function part(name) {
    return word('field_' + name);
  }
  // What cannot be known for sure: one small badge, its reason on opening.
  function could(reason) {
    return add(
      el('details', undefined, 'wg-could'),
      add(el('summary'), el('span', word('js_could_badge'), 'rs-state')),
      el('p', word('js_why_could') + ' ' + reason, 'quiet')
    );
  }
  // How something was counted, on opening.
  function counted(text) {
    return add(el('details', undefined, 'wg-fold'), el('summary', word('text_counted')), el('p', text));
  }
  $('counted').addEventListener('click', function () {
    $('how').showModal();
    $('howname').focus();
    $('how').scrollTop = 0;
  });
  $('howclose').addEventListener('click', function () {
    $('how').close();
  });
  // One small hint on the first day. It goes with the first edit, or when it is closed, and does not come back here.
  var FIRST_DAY = 'wgps_begun_' + S.who;
  function firstHint(over) {
    var begun = '';
    try {
      if (over) localStorage.setItem(FIRST_DAY, '1');
      begun = localStorage.getItem(FIRST_DAY);
    } catch (e) {
      begun = over ? '1' : $('first').hidden ? '1' : '';
    }
    $('first').hidden = !!begun || !S.canChange || !total;
  }
  $('firstx').addEventListener('click', function () {
    firstHint(true);
    sheet.grid.focus();
  });
  // The page has a base address, so an address that is only #something would lead to another page.
  var place = K.href;
  // Asks again while somebody else is saving.
  function insist(action, data, tries) {
    return ask(action, data).then(function (a) {
      if (a.code !== 'error_busy' || tries === 0) return a;
      return new Promise(function (go) {
        setTimeout(go, 1500);
      }).then(function () {
        return insist(action, data, (tries || 5) - 1);
      });
    });
  }

  // ---- columns ----
  var ORDER = [
    'name',
    'id',
    'model',
    'sku',
    'price',
    'special',
    'special_start',
    'special_end',
    'quantity',
    'status',
    'categories',
    'manufacturer_id',
    'weight',
    'weight_class_id',
    'tax_class_id',
    'stock_status_id',
    'minimum',
    'sort_order',
    'date_available',
    'points',
    'subtract',
    'shipping',
    'ean',
    'upc',
    'mpn',
    'location',
    'meta_title',
    'meta_description',
    'meta_keyword',
    'tag',
    'description',
    'lowest',
  ];
  var WIDTH = {
    name: 262,
    id: 70,
    model: 120,
    sku: 120,
    price: 90,
    special: 108,
    special_start: 122,
    special_end: 122,
    quantity: 78,
    status: 84,
    categories: 152,
    manufacturer_id: 112,
    description: 240,
    meta_title: 220,
    meta_description: 220,
    lowest: 170,
    date_available: 122,
  };
  var FIRST = ['name', 'model', 'price', 'special', 'quantity', 'status', 'categories', 'manufacturer_id'];
  function every() {
    var out = ORDER.slice();
    (lists.language || []).forEach(function (l) {
      if (+l[0] === V.lang) return;
      ['name', 'meta_title', 'meta_description', 'meta_keyword', 'tag', 'description'].forEach(function (f) {
        out.push(f + '@' + l[0]);
      });
    });
    return out;
  }
  function title(id) {
    var p = id.split('@'),
      t = part(p[0]);
    if (p[1]) {
      var l = lists.language.filter(function (x) {
        return x[0] === p[1];
      })[0];
      t += ' (' + (l ? l[1] : p[1]) + ')';
    }
    return t;
  }
  function column(c) {
    var p = c.k.split('@'),
      f = p[0],
      at = { special: 0, special_start: 1, special_end: 2 }[f],
      real = at === undefined ? f : 'special',
      kind = S.fields[real],
      lang = !kind ? 0 : kind.t === 'd' ? +(p[1] || V.lang) : kind.t === 's' ? V.group : 0;
    return {
      id: c.k,
      field: real,
      part: at,
      lang: lang,
      key: real + '@' + lang,
      title: title(c.k),
      w: c.w || WIDTH[f] || 110,
      sort: p[1] || at !== undefined || f === 'lowest' || (kind && kind.t !== 'p' && f !== 'name') ? '' : f,
    };
  }
  function columns() {
    return V.cols.map(column);
  }

  var sheet = WebGuardSheet(K, $('sheet'), S, {
    draft: draftBar,
    choose: chosenBar,
    open: product,
    sort: function () {
      page = 0;
      load();
      keep();
    },
    widths: function () {
      sheet.columns().forEach(function (c, n) {
        V.cols[n].w = c.w;
      });
      keep();
    },
    area: function (a) {
      areaBar(a);
    },
    note: function (t) {
      say(t, 'warn');
    },
    dialog: longEdit,
  });
  lists = sheet.lists;

  // ---- loading ----
  function asking() {
    var need = [];
    columns().forEach(function (c) {
      if (c.field === 'lowest') need.push('lowest');
      else if (c.field !== 'id' && need.indexOf(c.key) < 0) need.push(c.key);
    });
    return need;
  }
  function filter() {
    var f = {};
    Object.keys(V.filter).forEach(function (k) {
      f[k] = V.filter[k];
    });
    if (f.special) f.group = V.group;
    return f;
  }
  function load(stay) {
    var mine = ++asked,
      s = sheet.sort();
    sheet.busy(true);
    if (!stay) total = null;
    ask('rows', {
      filter: filter(),
      sort: s.sort,
      down: s.down,
      offset: page * V.limit,
      limit: V.limit,
      lang: V.lang,
      group: V.group,
      columns: asking(),
      options: V.options,
      count: total === null,
    }).then(function (a) {
      if (mine !== asked) return;
      sheet.busy(false);
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (a.count !== undefined) total = a.count;
      if (page && !a.rows.length && total) {
        page = Math.max(0, Math.ceil(total / V.limit) - 1);
        load(true);
        return;
      }
      S.sheetLang = V.lang;
      sheet.set({ columns: columns() });
      sheet.show(a.rows, V.options);
      $('sheet')
        .querySelectorAll('.rs-empty')
        .forEach(function (x) {
          x.remove();
        });
      if (!a.rows.length) {
        var e = Object.keys(V.filter).length
          ? empty(word('js_nothing'), word('js_nothing_text'), 'fa-search')
          : empty(word('js_noproducts'), word('js_noproducts_text'), 'fa-cube');
        if (Object.keys(V.filter).length) e.append(button(word('js_clearfilters'), clearFilters));
        else if (S.add) {
          var ad = el('a', word('js_addproduct'), 'btn2 main');
          ad.href = S.add;
          e.append(ad);
        }
        $('sheet').append(e);
      }
      sheet.grid.hidden = !a.rows.length;
      $('filters').hidden = !total && !Object.keys(V.filter).length;
      pages();
      chips();
      firstHint(false);
      draftBar(sheet.count());
    });
  }
  function pages() {
    var last = Math.max(0, Math.ceil(total / V.limit) - 1),
      a = total ? page * V.limit + 1 : 0,
      b = Math.min(total, (page + 1) * V.limit),
      size = select(
        [
          ['50', '50'],
          ['100', '100'],
          ['200', '200'],
        ],
        String(V.limit)
      );
    size.setAttribute('aria-label', word('js_perpage'));
    size.addEventListener('change', function () {
      V.limit = +size.value;
      page = 0;
      load(true);
      keep();
    });
    var prev = button(
        '',
        function () {
          page--;
          load(true);
          sheet.grid.scrollTop = 0;
        },
        'bare',
        'fa-angle-left'
      ),
      next = button(
        '',
        function () {
          page++;
          load(true);
          sheet.grid.scrollTop = 0;
        },
        'bare',
        'fa-angle-right'
      );
    prev.setAttribute('aria-label', word('js_prev'));
    next.setAttribute('aria-label', word('js_next'));
    prev.disabled = page === 0;
    next.disabled = page >= last;
    $('keys').hidden = !total;
    $('pages').parentNode.hidden = !total && !sheet.count().n;
    fill(
      $('pages'),
      !total
        ? []
        : [
            prev,
            el('span', word('js_range', { a: num(a), b: num(b), n: num(total) })),
            next,
            size,
            el('span', word('js_prices', { currency: S.currency }), 'quiet ps-cur'),
          ]
    );
  }
  var keepNow = later(function () {
    var s = sheet.sort();
    ask('saveView', {
      name: '',
      definition: {
        cols: V.cols,
        filter: V.filter,
        sort: s.sort,
        down: s.down,
        limit: V.limit,
        lang: V.lang,
        group: V.group,
        options: V.options,
      },
    });
  }, 900);
  function keep() {
    keepNow();
  }
  function use(d) {
    d = d || {};
    var known = every();
    V.filter = d.filter && typeof d.filter === 'object' && !Array.isArray(d.filter) ? d.filter : {};
    V.limit = [50, 100, 200].indexOf(+d.limit) >= 0 ? +d.limit : 50;
    if (
      (lists.language || []).some(function (l) {
        return +l[0] === +d.lang;
      })
    )
      V.lang = +d.lang;
    if (
      (lists.group || []).some(function (l) {
        return +l[0] === +d.group;
      })
    )
      V.group = +d.group;
    V.options = !!d.options;
    known = every();
    V.cols = (Array.isArray(d.cols) ? d.cols : [])
      .filter(function (c) {
        return c && known.indexOf(c.k) >= 0;
      })
      .map(function (c) {
        return { k: c.k, w: +c.w > 60 ? Math.min(700, +c.w) : undefined };
      });
    if (!V.cols.length)
      V.cols = FIRST.map(function (k) {
        return { k: k };
      });
    V.cols = V.cols.filter(function (c) {
      return c.k !== 'name';
    });
    V.cols.unshift({
      k: 'name',
      w: (d.cols || [])
        .filter(function (c) {
          return c && c.k === 'name';
        })
        .map(function (c) {
          return +c.w || undefined;
        })[0],
    });
    sheet.set({ sort: d.sort || 'name', down: !!d.down });
    filters();
  }

  // ---- filters ----
  var STOCK = [
      ['', 'js_any'],
      ['in', 'js_st_in'],
      ['out', 'js_st_out'],
      ['under', 'js_st_under'],
      ['negative', 'js_st_negative'],
    ],
    SPECIAL = [
      ['', 'js_any'],
      ['on', 'js_sp_on'],
      ['ended', 'js_sp_ended'],
      ['above', 'js_sp_above'],
      ['none', 'js_sp_none'],
    ];
  function worded(list) {
    return list.map(function (o) {
      return [o[0], word(o[1])];
    });
  }
  function setFilter(k, v) {
    if (v === '' || v === undefined || (Array.isArray(v) && !v.length)) delete V.filter[k];
    else V.filter[k] = v;
    page = 0;
    load();
    keep();
  }
  function filters() {
    K.options(
      $('category'),
      [
        ['', word('js_all')],
        ['none', word('js_nocategory')],
      ].concat(lists.categories || []),
      V.filter.category || ''
    );
    K.options(
      $('status'),
      [
        ['', word('js_any')],
        ['1', word('js_on')],
        ['0', word('js_off')],
      ],
      V.filter.status || ''
    );
    K.options($('stock'), worded(STOCK), V.filter.stock || '');
    $('find').value = V.filter.find || '';
    K.syncMenus();
    var box = [],
      make = function (k, label, control) {
        control.value = V.filter[k] || '';
        control.addEventListener('change', function () {
          setFilter(k, control.value.trim());
        });
        box.push(field(label, control, '', 'wgps-x' + k));
      };
    make(
      'manufacturer',
      part('manufacturer_id'),
      select(
        [
          ['', word('js_all')],
          ['0', word('js_none')],
        ].concat(lists.manufacturer_id || [])
      )
    );
    make('special', part('special'), select(worded(SPECIAL)));
    make(
      'tax',
      part('tax_class_id'),
      select(
        [
          ['', word('js_all')],
          ['0', word('js_none')],
        ].concat(lists.tax_class_id || [])
      )
    );
    make('stock_status', part('stock_status_id'), select([['', word('js_all')]].concat(lists.stock_status_id || [])));
    if ((lists.store || []).length > 1)
      make('store', word('js_store'), select([['', word('js_all')]].concat(lists.store)));
    make('price_from', word('js_pricefrom'), input());
    make('price_to', word('js_priceto'), input());
    make('quantity_from', word('js_stockfrom'), input());
    make('quantity_to', word('js_stockto'), input());
    var t = el('textarea');
    t.rows = 3;
    t.value = (V.filter.models || []).join('\n');
    t.addEventListener('change', function () {
      setFilter(
        'models',
        t.value
          .split(/[\n\t]+/)
          .map(function (x) {
            return x.trim();
          })
          .filter(Boolean)
          .slice(0, 5000)
      );
    });
    box.push(field(word('js_models'), t, word('js_models_help'), 'wgps-xmodels'));
    fill($('morebox'), box);
  }
  function says(k, v) {
    var from = {
        category: 'categories',
        manufacturer: 'manufacturer_id',
        tax: 'tax_class_id',
        stock_status: 'stock_status_id',
        store: 'store',
      }[k],
      hit;
    if (k === 'ids') return handed ? word('js_onlyfrom', { tool: handed.name }) : word('js_onlychanged');
    if (k === 'models') return many(v.length, 'js_nmodels');
    if (k === 'category' && v === 'none') return word('js_nocategory');
    if (from) {
      hit = (lists[from] || []).filter(function (o) {
        return o[0] === v;
      })[0];
      return part(from) + ': ' + (hit ? hit[1] : word('js_none'));
    }
    if (k === 'status') return word(v === '1' ? 'js_on' : 'js_off');
    if (k === 'stock' || k === 'special') {
      hit = (k === 'stock' ? STOCK : SPECIAL).filter(function (o) {
        return o[0] === v;
      })[0];
      return hit ? word(hit[1]) : v;
    }
    return (
      {
        find: word('js_search') + ': ',
        price_from: word('js_pricefrom') + ' ',
        price_to: word('js_priceto') + ' ',
        quantity_from: word('js_stockfrom') + ' ',
        quantity_to: word('js_stockto') + ' ',
      }[k] + v
    );
  }
  // A list of products from another tool, opened with #edit/from.
  var handed = null;
  function handOver() {
    if (location.hash !== '#edit/from') return null;
    try {
      var h = JSON.parse(localStorage.getItem('webguard-products') || 'null');
      return h && Array.isArray(h.ids) && h.ids.length && Date.now() - h.at < 600000
        ? {
            ids: h.ids.map(Number).filter(function (x) {
              return x > 0;
            }),
            name: String(h.name || ''),
          }
        : null;
    } catch (e) {
      return null;
    }
  }
  function chipList(clear) {
    return Object.keys(V.filter).map(function (k) {
      if (!clear) return el('span', says(k, V.filter[k]), 'rs-pill');
      var b = el('button', undefined, 'ps-chip');
      b.type = 'button';
      b.setAttribute('aria-label', word('js_dropfilter', { name: says(k, V.filter[k]) }));
      add(b, el('span', says(k, V.filter[k])), icon('fa-times'));
      b.addEventListener('click', function () {
        delete V.filter[k];
        filters();
        page = 0;
        load();
        keep();
        sheet.grid.focus();
      });
      return b;
    });
  }
  function chips() {
    var l = chipList(true);
    if (l.length > 1) l.push(button(word('js_clearfilters'), clearFilters, 'bare'));
    $('chips').hidden = !l.length;
    fill($('chips'), l);
  }
  function clearFilters() {
    V.filter = {};
    filters();
    page = 0;
    load();
    keep();
  }
  $('find').addEventListener(
    'input',
    later(function () {
      setFilter('find', $('find').value.trim());
    }, 250)
  );
  ['category', 'status', 'stock'].forEach(function (k) {
    $(k).addEventListener('change', function () {
      setFilter(k, $(k).value);
    });
  });
  root.querySelectorAll('details.rs-filter').forEach(function (d) {
    document.addEventListener('click', function (e) {
      if (d.open && e.composedPath().indexOf(d) < 0) d.open = false;
    });
    d.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && d.open) {
        d.open = false;
        d.querySelector('summary').focus();
      }
    });
    d.addEventListener('toggle', function () {
      var pop = d.querySelector('.rs-pop'),
        r;
      if (!d.open) return;
      pop.style.left = '0';
      pop.style.right = 'auto';
      r = pop.getBoundingClientRect();
      if (getComputedStyle(pop).position === 'absolute')
        pop.style.left = Math.min(0, root.getBoundingClientRect().right - 28 - r.right) + 'px';
    });
    d.addEventListener('toggle', function () {
      if (d.open)
        root.querySelectorAll('details.rs-filter').forEach(function (o) {
          if (o !== d) o.open = false;
        });
    });
  });

  // ---- numbers above the sheet ----
  function facts(c, open) {
    var list = [
        ['noprice', { price_to: '0' }],
        ['soldout', { stock: 'out', status: '1' }],
        ['negative', { stock: 'negative' }],
        ['ended', { special: 'ended' }],
        ['above', { special: 'above' }],
      ],
      go = function (f) {
        return function () {
          V.filter = f;
          filters();
          page = 0;
          load();
          keep();
        };
      };
    var found = list.filter(function (x) {
      return c[x[0]];
    });
    fill(
      $('facts'),
      []
        .concat(
          found.map(function (x) {
            var b = button('', go(x[1]), 'ps-fact warn');
            fill(b, [el('b', num(c[x[0]])), el('span', word('js_fact_' + x[0]))]);
            return b;
          })
        )
        .concat(
          found.length || !c.all
            ? []
            : [
                add(
                  el('span', undefined, 'ps-fine'),
                  el('span', word('js_s_good'), 'wg-state good'),
                  el('span', word('js_fact_good'))
                ),
              ]
        )
    );
    (open || []).forEach(function (o) {
      var b = button(
        '',
        function () {
          review(o.id, 'history');
        },
        'ps-fact warn'
      );
      fill(b, [icon('fa-pause'), el('span', word('js_openbatch', { name: o.title }))]);
      $('facts').append(b);
    });
    $('asof').textContent = word('js_asof', { time: c.at.replace(/^.*, /, '') });
    $('countfine').textContent = word('js_fact_at', { at: c.at, group: c.group }) + ' ' + word('js_fact_fine');
    $('countgroup').textContent = word('js_count_group', { group: c.group });
    S.round = c.round;
    S.groupName = c.group;
    $('facts').hidden = !$('facts').children.length;
  }
  function countAgain() {
    ask('counts').then(function (a) {
      if (!a.error) facts(a.counts, a.open);
    });
  }

  $('asof').after(
    button(
      word('js_refresh'),
      function () {
        say('');
        load(true);
        countAgain();
      },
      'bare',
      'fa-refresh'
    )
  );

  // ---- the foot of the sheet ----
  function areaBar(a) {
    if (!a) {
      $('sum').textContent = '';
      $('hint').textContent = '';
      return;
    }
    $('sum').textContent =
      a.cells > 1
        ? word('js_cells', { n: num(a.cells) }) +
          (a.sum === null
            ? ''
            : ', ' +
              word('js_sum', {
                n: a.sum.toLocaleString('en-US', {
                  minimumFractionDigits: a.sum % 1 ? 2 : 0,
                  maximumFractionDigits: 2,
                }),
              }))
        : '';
    var f = a.col && a.col.field;
    $('hint').textContent = !S.canChange
      ? ''
      : f === 'quantity'
        ? word('js_hint_stock')
        : f === 'special'
          ? word('js_hint_special')
          : f === 'lowest'
            ? word('js_hint_lowest', { group: S.groupName || '', round: S.round || word('js_notyet') })
            : '';
  }
  fill($('keybox'), [
    add.apply(
      null,
      [el('dl', undefined, 'ps-keylist')].concat(
        ['type', 'enter', 'esc', 'block', 'copy', 'fill', 'back', 'space', 'open'].map(function (k) {
          return add(el('div'), el('dt', word('js_key_' + k)), el('dd', word('js_kdo_' + k)));
        })
      )
    ),
  ]);
  // Kept in this browser until it is saved. All tabs of one person share it, so nothing is saved twice.
  var had = false;
  function persist() {
    var d = sheet.draft(),
      any = Object.keys(d).length;
    try {
      if (any) {
        localStorage.setItem(STORE, JSON.stringify(d));
        had = true;
      } else if (had) {
        localStorage.removeItem(STORE);
        had = false;
      }
    } catch (e) {
      /* kept in the page only */
    }
  }
  function stored() {
    try {
      var d = JSON.parse(localStorage.getItem(STORE) || '{}');
      return d && typeof d === 'object' && !Array.isArray(d) ? d : {};
    } catch (e) {
      return {};
    }
  }
  window.addEventListener('storage', function (e) {
    if (e.key !== STORE || !S.canChange) return;
    var d = stored();
    had = Object.keys(d).length > 0;
    sheet.load(d);
  });
  function draftBar(c) {
    var b = $('review'),
      d = $('draft');
    b.disabled = !c.n || !S.canChange;
    if (c.n) firstHint(true);
    b.lastChild.textContent = c.n ? many(c.n, 'js_reviewn') : word('js_review');
    d.hidden = !c.n;
    root.classList.toggle('ps-drafted', !!c.n && tab === 'edit');
    if (!c.n) fill(d, []);
    else {
      var list = [
        add(
          el('span', undefined, 'ps-drafttext'),
          el('b', many(c.n, 'js_changes')),
          ' ' + many(c.products, 'js_inproducts')
        ),
      ];
      if (c.bad) list.push(mark('bad', many(c.bad, 'js_badcells')));
      list.push(
        button(
          word('js_discard'),
          function () {
            confirm2(word('js_discard_ask', { n: num(c.n) }), many(c.n, 'js_discardn'), function () {
              sheet.clear();
            });
          },
          'bare'
        )
      );
      if (c.products)
        list.push(
          button(
            word('js_onlychanged'),
            function () {
              var ids = {};
              Object.keys(sheet.draft()).forEach(function (k) {
                ids[sheet.draft()[k].id] = 1;
              });
              V.filter = {};
              filters();
              page = 0;
              V.filter.ids = Object.keys(ids);
              load();
            },
            'bare'
          )
        );
      var go = button(
        many(c.n, 'js_reviewn'),
        function () {
          b.click();
        },
        'lime ps-phoneonly'
      );
      go.disabled = b.disabled;
      list.push(go);
      fill(d, list);
    }
    persist();
  }
  var running = false;
  window.addEventListener('beforeunload', function (e) {
    if (sheet.count().n || running) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
  function chosenBar() {
    var n = sheet.chosen.size,
      box = $('chosen');
    box.hidden = !n;
    if (!n) return;
    fill(
      box,
      [
        el('b', many(n, 'js_chosen')),
        button(
          word('js_many_these'),
          function () {
            show('many');
            which('chosen');
          },
          '',
          'fa-magic'
        ),
        total && n < total
          ? button(
              word('js_many_all', { n: num(total) }),
              function () {
                show('many');
                which('found');
              },
              'bare'
            )
          : '',
        button(
          word('js_unchoose'),
          function () {
            sheet.chosen.clear();
            sheet.build();
            chosenBar();
            sheet.grid.focus();
          },
          'bare'
        ),
      ].filter(Boolean)
    );
  }

  // ---- dialogs ----
  var dlg = $('dialog'),
    dsave = null;
  function dialog(name, nodes, label, save) {
    $('dname').textContent = name;
    fill($('dbody'), nodes);
    $('derror').hidden = true;
    $('dsave').textContent = label;
    $('dsave').disabled = false;
    dsave = save;
    dlg.showModal();
  }
  function dfail(text) {
    $('derror').textContent = text;
    $('derror').hidden = false;
    $('dsave').disabled = false;
  }
  dlg.querySelector('form').addEventListener('submit', function (e) {
    e.preventDefault();
    if (dsave) dsave();
  });
  $('dcancel').addEventListener('click', function () {
    dlg.close();
  });
  function confirm2(text, label, yes) {
    dialog(text, [], label, function () {
      dlg.close();
      yes();
    });
  }
  function longEdit(line, col, i, v, done) {
    if (i.kind === 'categories') {
      var got = v === '' ? [] : v.split(','),
        pick = picker(got);
      dialog(col.title + ', ' + line.row.name, [pick.box], word('js_take'), function () {
        dlg.close();
        done(
          got
            .map(Number)
            .sort(function (a, b) {
              return a - b;
            })
            .join(',')
        );
      });
      pick.find.focus();
      return;
    }
    var t = el('textarea');
    t.rows = 14;
    t.disabled = true;
    t.value = word('js_loading');
    t.setAttribute('aria-label', col.title);
    var d = sheet.draft()[i.id + '|' + i.key],
      was = d ? d.full : undefined;
    dialog(
      col.title + ', ' + line.row.name,
      [add(el('div', undefined, 'field'), t, el('small', word('js_html'), 'quiet'))],
      word('js_take'),
      function () {
        dlg.close();
        line.row.full = line.row.full || {};
        line.row.v[i.key] = was;
        i.base = was;
        done(t.value);
        var n = sheet.draft()[i.id + '|' + i.key];
        if (n) n.full = was;
      }
    );
    $('dsave').disabled = true;
    ask('longText', { id: i.id, field: i.field, lang: i.lang }).then(function (a) {
      if (a.error) {
        dfail(a.error);
        $('dsave').disabled = true;
        return;
      }
      was = a.text;
      t.value = d ? d.value : a.text;
      t.disabled = false;
      $('dsave').disabled = false;
      t.focus();
    });
  }
  function picker(got) {
    var box = el('div'),
      find = input('text'),
      list = el('div', undefined, 'ps-ticks');
    find.placeholder = word('js_findcategory');
    find.setAttribute('aria-label', word('js_findcategory'));
    function draw() {
      var low = find.value.trim().toLowerCase(),
        l = (lists.categories || []).filter(function (o) {
          return !low || o[1].toLowerCase().indexOf(low) >= 0;
        });
      l = l
        .filter(function (o) {
          return got.indexOf(o[0]) >= 0;
        })
        .concat(
          l.filter(function (o) {
            return got.indexOf(o[0]) < 0;
          })
        )
        .slice(0, 200);
      fill(
        list,
        l.length
          ? l.map(function (o) {
              return tick(o[1], got.indexOf(o[0]) >= 0, function (c) {
                var k = got.indexOf(o[0]);
                if (c && k < 0) got.push(o[0]);
                if (!c && k >= 0) got.splice(k, 1);
              });
            })
          : [el('p', word('js_nothing'), 'quiet')]
      );
    }
    find.addEventListener('input', draw);
    draw();
    add(box, add(el('div', undefined, 'field'), find), list);
    return { box: box, find: find };
  }

  // ---- columns and views ----
  function columnBox() {
    var list = every(),
      on = V.cols.map(function (c) {
        return c.k;
      }),
      rest = list.filter(function (k) {
        return on.indexOf(k) < 0;
      });
    $('coln').textContent = word('js_hidden', { n: rest.length });
    function changed() {
      columnBox();
      load(true);
      keep();
    }
    var nodes = [];
    if ((lists.language || []).length > 1) {
      var l = select(lists.language, String(V.lang));
      l.addEventListener('change', function () {
        V.lang = +l.value;
        use2();
      });
      nodes.push(field(word('js_language'), l, '', 'wgps-lang'));
    }
    if ((lists.group || []).length > 1) {
      var g = select(lists.group, String(V.group));
      g.addEventListener('change', function () {
        V.group = +g.value;
        use2();
      });
      nodes.push(field(word('js_group'), g, word('js_group_help'), 'wgps-group'));
    }
    nodes.push(
      tick(word('js_options'), V.options, function (c) {
        V.options = c;
        changed();
      })
    );
    function use2() {
      V.cols = V.cols.filter(function (c) {
        return c.k.indexOf('@') < 0 || +c.k.split('@')[1] !== V.lang;
      });
      page = 0;
      changed();
    }
    var ul = el('ul', undefined, 'rs-cols');
    V.cols.forEach(function (c, n) {
      var li = el('li'),
        b = function (pic, label, fn, off) {
          var x = el('button');
          x.type = 'button';
          x.setAttribute('aria-label', label + ', ' + title(c.k));
          x.title = label;
          x.append(icon(pic));
          x.disabled = off;
          x.addEventListener('click', function () {
            fn();
            changed();
          });
          return x;
        };
      add(
        li,
        n
          ? tick(title(c.k), true, function () {
              V.cols.splice(n, 1);
              changed();
            })
          : el('span', title(c.k), 'tick')
      );
      if (n)
        add(
          li,
          b(
            'fa-arrow-up',
            word('js_up'),
            function () {
              V.cols.splice(n - 1, 0, V.cols.splice(n, 1)[0]);
            },
            n === 1
          ),
          b(
            'fa-arrow-down',
            word('js_down'),
            function () {
              V.cols.splice(n + 1, 0, V.cols.splice(n, 1)[0]);
            },
            n === V.cols.length - 1
          )
        );
      add(
        li,
        b('fa-minus', word('js_narrow'), function () {
          c.w = Math.max(64, column(c).w - 30);
        }),
        b('fa-plus', word('js_wide'), function () {
          c.w = Math.min(700, column(c).w + 30);
        })
      );
      ul.append(li);
    });
    nodes.push(ul, el('span', word('js_morecolumns'), 'quiet ps-sub'));
    rest.forEach(function (k) {
      nodes.push(
        tick(title(k), false, function () {
          V.cols.push({ k: k });
          changed();
        })
      );
    });
    nodes.push(
      button(
        word('js_resetcols'),
        function () {
          V.cols = FIRST.map(function (k) {
            return { k: k };
          });
          changed();
        },
        'bare'
      )
    );
    var called = function (x) {
        return x.getAttribute('aria-label') || (x.closest('label') || x).textContent || x.id;
      },
      was = $('colbox').contains(document.activeElement) ? called(document.activeElement) : '';
    fill($('colbox'), nodes);
    // The place in the list is kept.
    if (was)
      (
        Array.prototype.filter.call($('colbox').querySelectorAll('input,button,select'), function (x) {
          return called(x) === was && !x.disabled;
        })[0] || $('cols').querySelector('summary')
      ).focus();
  }
  function viewBox() {
    $('viewn').textContent =
      views
        .filter(function (v) {
          return v.id === viewId;
        })
        .map(function (v) {
          return v.name;
        })[0] || '';
    var name = input('text'),
      nodes = [];
    name.maxLength = 60;
    name.setAttribute('aria-label', word('js_viewname'));
    name.placeholder = word('js_viewname');
    if (!views.length) nodes.push(el('span', word('js_noviews'), 'quiet'));
    views.forEach(function (v) {
      var li = el('div', undefined, 'ps-view'),
        b = button(
          v.name,
          function () {
            viewId = v.id;
            try {
              history.replaceState(null, '', place('#edit/' + v.id));
            } catch (e) {
              /* the address stays */
            }
            use(v.definition);
            columnBox();
            page = 0;
            load();
            viewBox();
            keep();
            $('views').open = false;
          },
          'bare'
        ),
        x = button(
          '',
          function () {
            ask('dropView', { id: v.id }).then(function () {
              views = views.filter(function (o) {
                return o !== v;
              });
              viewBox();
            });
          },
          'bare danger',
          'fa-trash-o'
        );
      x.setAttribute('aria-label', word('js_delete') + ' ' + v.name);
      nodes.push(add(li, b, x));
    });
    var go = function () {
      var n = name.value.trim(),
        s = sheet.sort(),
        d = {
          cols: V.cols.map(function (c) {
            return { k: c.k, w: c.w };
          }),
          filter: Object.assign({}, V.filter),
          sort: s.sort,
          down: s.down,
          limit: V.limit,
          lang: V.lang,
          group: V.group,
          options: V.options,
        };
      if (!n) {
        name.focus();
        return;
      }
      ask('saveView', { name: n, definition: d }).then(function (a) {
        if (a.error) {
          say(a.error, 'bad');
          return;
        }
        views = views
          .filter(function (o) {
            return o.id !== a.id;
          })
          .concat([{ id: a.id, name: n, definition: d }]);
        viewId = a.id;
        viewBox();
      });
    };
    name.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        go();
      }
    });
    nodes.push(add(el('div', undefined, 'ps-newview field'), name, button(word('js_saveview'), go)));
    fill($('viewbox'), nodes);
  }

  // ---- one set of changes: put together, looked at, saved ----
  var R = null;
  function bar(text, stop) {
    var b = el('div', undefined, 'ps-progress'),
      t = el('span', text),
      i = el('i'),
      w = el('div', undefined, 'ps-bar1');
    b.setAttribute('role', 'status');
    w.append(i);
    add(b, t, w);
    if (stop) b.append(button(word('js_stop'), stop, '', 'fa-stop'));
    return {
      box: b,
      set: function (s, share) {
        t.textContent = s;
        i.style.width = Math.round(share * 100) + '%';
      },
    };
  }
  function failed(e) {
    fill($('rhead'), [
      add(el('div', undefined, 'rs-say'), mark('bad', e)),
      button(word('js_back_' + R.back), goBack, '', 'fa-arrow-left'),
    ]);
    $('rcard').hidden = true;
  }
  // Puts a set together in portions and opens it.
  function gather(kind, extra, feed, back) {
    var stopped = false,
      b = bar(word('js_gather'), function () {
        stopped = true;
      });
    var mine = (R = { back: back });
    show('review');
    fill($('rhead'), [b.box]);
    $('rcard').hidden = true;
    var halt = function () {
      return stopped || R !== mine;
    };
    return ask('begin', Object.assign({ kind: kind }, extra))
      .then(function (a) {
        if (a.error) return { error: a.error };
        var id = a.batch;
        return (feed ? feed(id, b, halt) : Promise.resolve({}))
          .then(function (f) {
            if (f && (f.error || f.stopped)) return f;
            return ready(id, b, halt);
          })
          .then(function (x) {
            if (x.stopped || x.error || R !== mine) {
              ask('drop', { batch: id });
            }
            return Object.assign({ batch: id }, x);
          });
      })
      .then(function (x) {
        if (R !== mine) x.gone = true;
        return x;
      });
  }
  function ready(id, b, stopped) {
    return ask('prepare', { batch: id }).then(function (p) {
      if (p.error) return p;
      if (p.state !== 'new') return p;
      if (stopped && stopped()) return { stopped: true };
      b.set(word('js_gathered', { n: num(p.found + p.same) }), total ? Math.min(1, (p.found + p.same) / total) : 0.5);
      return ready(id, b, stopped);
    });
  }
  var KIND = {
    falls: 'warn',
    zero: 'bad',
    above: 'warn',
    under: 'warn',
    negative: 'bad',
    rises: 'warn',
    floor: 'warn',
    changed: 'warn',
    others: 'info',
    planned: 'info',
  };
  function review(id, back, note) {
    R = { id: id, back: back || (R && R.back) || 'edit', only: '', page: 0, note: note || '' };
    var old = root.querySelector('.ps-refused');
    if (old) old.remove();
    show('review');
    fill($('rhead'), K.bones(1, 'tall'));
    $('rcard').hidden = false;
    fill($('rchips'), []);
    fill($('rlist'), K.bones(6));
    drawReview(true);
  }
  function drawReview(around) {
    var mine = R;
    return ask('review', { batch: R.id, only: R.only, page: R.page, around: !!around }).then(function (a) {
      if (mine !== R) return null;
      if (a.error) {
        failed(a.error);
        return a;
      }
      if (a.around) R.around = a.around;
      R.data = a;
      head(a);
      rchips(a);
      rlist(a);
      return a;
    });
  }
  function goBack() {
    var b = R.back;
    if (R.id && !running && R.data && (R.data.state === 'ready' || R.data.state === 'new'))
      ask('drop', { batch: R.id });
    R = null;
    show(b);
  }
  function head(a) {
    var s = a.sum,
      before = a.state === 'ready',
      undo = a.kind === 'undo',
      nodes = [],
      acts = [],
      lines = [];
    var left = el('div', undefined, 'ps-rtitle');
    add(
      left,
      button(word('js_back_' + R.back), goBack, 'bare', 'fa-arrow-left'),
      el('h2', a.title),
      el('p', undefined, 'ps-say'),
      el('p', before ? word('js_nothingyet') : word('js_by', { user: a.user, date: a.made }), 'quiet')
    );
    // What will happen, or happened, in one sentence. Its number opens the list.
    function told(key, n, only, products) {
      var t = word(key + (n === 1 ? '_1' : '_n')).split('{n}'),
        b = el('button', num(n), 'ps-link');
      b.type = 'button';
      b.addEventListener('click', function () {
        R.only = only;
        R.page = 0;
        drawReview();
      });
      add(
        left.querySelector('.ps-say'),
        t[0],
        n ? b : num(n),
        t[1] + (products ? ' ' + many(products, 'js_inproducts') : '') + '.'
      );
    }
    var big = el('dl', undefined, 'rs-strip ps-strip'),
      put = function (t, v, only, kind) {
        if (!v) return;
        var dd = el('dd');
        if (only !== undefined && v) {
          var b = el('button', num(v));
          b.type = 'button';
          b.className = kind || '';
          b.addEventListener('click', function () {
            R.only = only;
            R.page = 0;
            drawReview();
          });
          dd.append(b);
        } else dd.textContent = num(v);
        add(big, add(el('div'), el('dt', t), dd));
      };
    if (before) {
      told(undo ? 'js_will_undo' : 'js_will', s.waits, 'waits', s.waiting);
      put(word('js_rs_same'), a.same);
      put(word('js_rs_out'), s.out, 'left');
      put(word('js_rs_problem'), s.problem, 'problem', 'bad');
    } else {
      told(undo ? 'js_did_undo' : 'js_did', s.saved + s.undone, 'saved');
      put(word('js_rs_kept'), s.kept, 'kept', 'warn');
      put(word('js_rs_out'), s.out, 'left');
      put(word('js_rs_problem'), s.problem, 'problem', 'bad');
      put(word('js_rs_same'), a.same);
      if (s.waits) put(word('js_rs_waits'), s.waits, 'waits', 'warn');
      if (s.undone) put(word('js_rs_undone'), s.undone);
    }
    if (before) {
      if (s.warn) lines.push(mark('warn', many(s.warn, 'js_warnn')));
      if (s.changed) lines.push(mark('warn', word(undo ? 'js_undochanged' : 'js_changedn', { n: num(s.changed) })));
      var A = R.around || { specials: [], discounts: [], stores: [] },
        name = function (l) {
          return l
            .map(function (x) {
              return x[0] + ', ' + many(x[1], 'js_products');
            })
            .join(' / ');
        };
      if (s.prices && A.specials.length)
        lines.push(mark('info', word('js_aroundspecials', { list: name(A.specials) })));
      if (s.prices && A.discounts.length)
        lines.push(mark('info', word('js_arounddiscounts', { list: name(A.discounts) })));
      if (A.stores.length) lines.push(mark('info', word('js_aroundstores', { list: name(A.stores) })));
      var seen = null,
        save = button(
          undo ? many(s.waits, 'js_backn') : many(s.waits, 'js_saven'),
          function () {
            run(save, seen);
          },
          'main',
          undo ? 'fa-undo' : 'fa-check'
        );
      save.disabled = !s.waits || !S.canChange;
      if (s.warn && s.waits) {
        seen = input('checkbox');
        seen.id = 'wgps-seen';
        var l = el('label', undefined, 'tick ps-seen');
        add(l, seen, el('span', word('js_seen')));
        acts.push(l);
      }
      if (!undo && s.waits && s.prices === s.n) {
        var plan = button(
          word('js_planinstead'),
          function () {
            if (seen && !seen.checked) {
              need(seen);
              return;
            }
            planDialog(a);
          },
          '',
          'fa-calendar'
        );
        plan.disabled = !S.canChange;
        acts.push(plan);
      }
      acts.push(save);
    } else {
      if (a.state === 'stopped' || a.state === 'running') {
        lines.push(mark('warn', word('js_isstopped', { n: num(s.waits) })));
        if (a.kind !== 'plan' && s.waits && S.canChange)
          acts.push(
            button(
              word('js_leaverest'),
              function () {
                insist('finish', { batch: a.id }).then(function (x) {
                  if (x.error) R.note = [x.error, 'bad'];
                  else countAgain();
                  drawReview();
                });
              },
              'bare'
            ),
            button(
              word('js_goon'),
              function () {
                run(null, null, true);
              },
              'main',
              'fa-play'
            )
          );
      }
      if (s.kept) lines.push(mark('warn', many(s.kept, 'js_keptn')));
      if (s.there) lines.push(could(many(s.there, 'js_theren')));
      acts.push(
        button(
          word('js_csv'),
          function () {
            file(a);
          },
          '',
          'fa-download'
        )
      );
      if (s.saved && S.canChange)
        acts.push(
          button(
            many(s.saved, undo ? 'js_redon' : 'js_undon'),
            function () {
              undoNow({ batch: a.id });
            },
            '',
            undo ? 'fa-repeat' : 'fa-undo'
          )
        );
    }
    nodes.push(
      add(
        el('section', undefined, 'rs-card ps-rhead'),
        add(el('div', undefined, 'ps-rtop'), left, add.apply(null, [el('div', undefined, 'rs-acts')].concat(acts))),
        big.children.length ? big : '',
        lines.length ? add.apply(null, [el('div', undefined, 'ps-lines')].concat(lines)) : ''
      )
    );
    if (R.note) nodes.unshift(add(el('div', undefined, 'rs-say'), mark(R.note[1] || 'good', R.note[0])));
    fill($('rhead'), nodes);
  }
  function rchips(a) {
    var s = a.sum,
      l = [['', word('js_everything')]],
      b = a.state === 'ready';
    ['zero', 'falls', 'above', 'floor', 'negative', 'under', 'rises', 'changed', 'planned', 'others'].forEach(
      function (f) {
        if (s[f] && (b || f !== 'others')) l.push([f, word('js_fl_' + f), s[f]]);
      }
    );
    if (s.problem) l.push(['problem', word('js_s_problem'), s.problem]);
    if (s.kept) l.push(['kept', word('js_s_kept'), s.kept]);
    if (s.out && s.out !== s.changed) l.push(['left', word('js_s_out'), s.out]);
    fill(
      $('rchips'),
      l.length > 1
        ? l.map(function (x) {
            var c = el('button', undefined, 'ps-chip ' + (R.only === x[0] ? 'on' : ''));
            c.type = 'button';
            c.setAttribute('aria-pressed', String(R.only === x[0]));
            add(c, el('span', x[1]));
            if (x[2]) c.append(el('b', num(x[2])));
            c.addEventListener('click', function () {
              R.only = x[0];
              R.page = 0;
              drawReview();
            });
            return c;
          })
        : []
    );
    $('rchips').hidden = l.length < 2;
  }
  function diff(r) {
    var d = el('div', undefined, 'ps-diff');
    var none = function (t) {
      return t === '' ? word('js_w_nothing') : t;
    };
    add(
      d,
      el('span', word('js_w_from'), 'quiet'),
      el('del', none(r.old)),
      el('span', word('js_w_to'), 'quiet'),
      el('ins', none(r.new))
    );
    d.setAttribute('aria-label', word('js_fromto', { old: none(r.old), now: none(r.new) }));
    if (r.delta) d.append(el('small', (r.delta > 0 ? '+' : '') + num(r.delta), 'quiet'));
    return d;
  }
  function rlist(a) {
    var rows = a.list.rows,
      before = a.state === 'ready',
      done = [],
      by = {};
    rows.forEach(function (r) {
      by[r.id] = (by[r.id] || 0) + 1;
    });
    if (!rows.length) {
      fill($('rlist'), [
        empty(word(before ? 'js_rempty' : 'js_nothing'), word(before ? 'js_rempty_text' : ''), 'fa-check'),
      ]);
      return;
    }
    var t = el('table', undefined, 'ps-rtable'),
      tb = el('tbody'),
      h = el('tr');
    ['js_product', 'js_change', 'js_look', ''].forEach(function (k) {
      var th = el('th', k ? word(k) : '');
      th.scope = 'col';
      h.append(th);
    });
    rows = rows
      .map(function (r, n) {
        return [
          rows.findIndex(function (x) {
            return x.id === r.id;
          }),
          n,
          r,
        ];
      })
      .sort(function (x, y) {
        return x[0] - y[0] || x[1] - y[1];
      })
      .map(function (x) {
        return x[2];
      });
    rows.forEach(function (r) {
      var firstOf = !done[r.id],
        tr = el('tr', undefined, (r.state === 7 || r.state === 3 ? 'ps-faint' : '') + (firstOf ? ' ps-first' : '')),
        name = el('td'),
        look = el('td'),
        act = el('td', undefined, 'ps-ract');
      if (firstOf) {
        var b = el('button', r.name, 'ps-link');
        b.type = 'button';
        b.addEventListener('click', function () {
          product(r.id);
        });
        add(name, b, el('div', r.model, 'quiet'));
        done[r.id] = 1;
        if (
          !before &&
          by[r.id] > 1 &&
          S.canChange &&
          rows.some(function (x) {
            return x.id === r.id && x.state === 1;
          })
        )
          name.append(
            button(
              word('js_undoproduct'),
              function () {
                undoNow({ batch: a.id, product: r.id });
              },
              'bare ps-small'
            )
          );
      }
      r.flags.forEach(function (f) {
        if (before || (f !== 'others' && f !== 'planned'))
          look.append(
            mark(
              KIND[f],
              f === 'changed' ? word('js_nowis', { now: r.now === '' ? word('js_none') : r.now }) : word('js_fl_' + f)
            )
          );
      });
      if (r.note)
        look.append(
          r.note === 'e_there'
            ? could(word(r.note))
            : mark(r.note === 'e_unsure' || r.note === 'e_check' ? 'info' : 'bad', word(r.note))
        );
      if (r.state === 2) look.append(mark('warn', word('js_keptnow', { now: r.now === '' ? word('js_none') : r.now })));
      if (r.state === 3) look.append(mark('info', word('js_s_undone')));
      if (r.state === 7 && r.flags.indexOf('changed') < 0) look.append(mark('info', word('js_s_out')));
      if (before && S.canChange) {
        if (r.state === 0)
          act.append(
            button(
              word('js_leaveout'),
              function () {
                leave(r, 'out');
              },
              'bare ps-small'
            )
          );
        else if (r.state === 7 && r.flags.indexOf('changed') >= 0) {
          if (a.kind !== 'undo')
            act.append(
              button(
                word('js_over'),
                function () {
                  leave(r, 'over');
                },
                'ps-small'
              )
            );
        } else if (r.state === 7)
          act.append(
            button(
              word('js_takein'),
              function () {
                leave(r, 'in');
              },
              'bare ps-small'
            )
          );
      } else if (r.state === 1 && S.canChange)
        act.append(
          button(
            word('js_undoone'),
            function () {
              undoNow({ batch: a.id, item: r.item });
            },
            'bare ps-small',
            'fa-undo'
          )
        );
      tb.append(
        add(
          tr,
          name,
          add(el('td', undefined, 'ps-rdiff'), el('b', part(r.field) + (r.lang ? ', ' + r.lang : '')), diff(r)),
          look,
          act
        )
      );
    });
    add(t, add(el('thead'), h), tb);
    var nodes = [add(el('div', undefined, 'ps-rscroll'), t)];
    if (a.list.count > 100)
      nodes.push(
        pager(a.list.page, Math.ceil(a.list.count / 100), function (p) {
          R.page = p;
          drawReview();
        })
      );
    fill($('rlist'), nodes);
  }
  function pager(p, n, go) {
    var a = button(
        '',
        function () {
          go(p - 1);
        },
        'bare',
        'fa-angle-left'
      ),
      b = button(
        '',
        function () {
          go(p + 1);
        },
        'bare',
        'fa-angle-right'
      );
    a.disabled = p === 0;
    b.disabled = p >= n - 1;
    a.setAttribute('aria-label', word('js_prev'));
    b.setAttribute('aria-label', word('js_next'));
    return add(el('div', undefined, 'ps-pager'), a, el('span', word('js_page', { a: num(p + 1), b: num(n) })), b);
  }
  function leave(r, what) {
    ask('leave', { batch: R.id, item: r.item, what: what }).then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      drawReview(true);
    });
  }
  function need(seen) {
    seen.focus();
    seen.closest('label').classList.add('ps-need');
  }
  function run(save, seen, again) {
    if (seen && !seen.checked) {
      need(seen);
      return;
    }
    if (save) save.disabled = true;
    var mine = R,
      here = function () {
        return R === mine;
      },
      stop = false,
      id = R.id,
      all = R.data.sum.waits,
      undo = R.data.kind === 'undo',
      kind = R.data.kind,
      b = bar(word('js_saving', { a: 0, b: num(all) }), function () {
        stop = true;
        b.set(word('js_stopping'), 0);
      });
    fill($('rhead'), [add(el('section', undefined, 'rs-card ps-rhead'), b.box)]);
    $('rcard').classList.add('rs-busy');
    var first = true;
    running = true;
    // The page may show something else by now. The saving goes on and says so there.
    function over(text, kind) {
      running = false;
      stale = true;
      $('rcard').classList.remove('rs-busy');
      if (here()) {
        R.note = [text, kind];
        R.only = '';
        R.page = 0;
        return drawReview();
      }
      if (tab === 'edit') {
        stale = false;
        load(true);
      }
      say(text, kind);
      countAgain();
      return Promise.resolve();
    }
    (function next() {
      insist('run', { batch: id, seen: again ? true : !!(seen && seen.checked), again: !!again && first }).then(
        function (a) {
          first = false;
          if (a.error && a.code === 'error_stopped') {
            over(word('js_stopped'), 'warn');
            return;
          }
          if (a.error) {
            over(a.error, 'bad').then(function () {
              if (kind === 'edit') settle([id]);
            });
            return;
          }
          var left = a.sum.waits;
          b.set(word('js_saving', { a: num(all - left), b: num(all) }), all ? (all - left) / all : 1);
          if (a.state === 'done') {
            over(
              undo ? many(a.sum.saved, 'js_undone') : many(a.sum.saved, 'js_saved'),
              a.sum.kept || a.sum.problem ? 'warn' : 'good'
            ).then(function () {
              if (here()) {
                $('rhead').scrollIntoView({ block: 'nearest' });
                var f = $('rhead').querySelector('button');
                if (f) f.focus();
              }
            });
            countAgain();
            if (kind === 'edit') settle([id]);
            return;
          }
          if (stop) {
            ask('stop', { batch: id }).then(function () {
              over(word('js_stopped'), 'warn');
              if (kind === 'edit') settle([id]);
            });
            return;
          }
          next();
        }
      );
    })();
  }
  var stale = false;
  // Takes what was saved, or waits in a set that has begun, out of the draft. What was left alone stays there.
  function settle(ids) {
    var one = function (id, p) {
      return ask('review', { batch: id, page: p }).then(function (a) {
        if (a.error || a.state === 'new' || a.state === 'ready') return null;
        var gone = {};
        a.list.rows.forEach(function (r) {
          if ([0, 1, 3, 4].indexOf(r.state) >= 0) gone[r.id + '|' + r.field + '|' + r.langid] = 1;
        });
        Object.keys(sheet.draft()).forEach(function (k) {
          var d = sheet.draft()[k];
          if (d.batch === id && gone[d.id + '|' + d.field + '|' + +d.lang]) sheet.forget(k);
        });
        return (p + 1) * 100 < a.list.count ? one(id, p + 1) : null;
      });
    };
    return Promise.all(
      ids.map(function (id) {
        return one(id, 0);
      })
    ).then(function () {
      sheet.repaint();
    });
  }
  function begun() {
    var ids = {};
    Object.keys(sheet.draft()).forEach(function (k) {
      var b = sheet.draft()[k].batch;
      if (b) ids[b] = 1;
    });
    return Object.keys(ids).map(Number);
  }
  var looking = false;
  $('review').addEventListener('click', function () {
    if (looking) return;
    looking = true;
    // Another tab, or this one before it was closed, may have saved some of it already.
    settle(begun()).then(function () {
      looking = false;
      reviewDraft();
    });
  });
  function reviewDraft() {
    var d = sheet.draft(),
      keys = Object.keys(d),
      list = keys.map(function (k) {
        return {
          id: d[k].id,
          field: d[k].field,
          lang: d[k].lang,
          old: d[k].full !== undefined ? d[k].full : d[k].old,
          value: d[k].value,
          delta: d[k].delta || 0,
          key: k,
        };
      });
    if (!list.length) return;
    // Long texts go in smaller parcels.
    function parcel(n) {
      var size = 0,
        k = n;
      while (k < list.length && k - n < 200 && (k === n || size + list[k].value.length + list[k].old.length < 400000)) {
        size += list[k].value.length + list[k].old.length;
        k++;
      }
      return k;
    }
    gather(
      'edit',
      {},
      function (id, b, stopped) {
        keys.forEach(function (k) {
          d[k].batch = id;
        });
        persist();
        var n = 0;
        return (function next() {
          if (n >= list.length || stopped()) return Promise.resolve(stopped() ? { stopped: true } : {});
          var to = parcel(n);
          return ask('add', { batch: id, changes: list.slice(n, to) }).then(function (a) {
            if (a.error) return a;
            n = to;
            b.set(word('js_gathered', { n: num(Math.min(n, list.length)) }), Math.min(1, n / list.length));
            return next();
          });
        })();
      },
      'edit'
    ).then(function (x) {
      if (x.gone) return;
      if (x.error) {
        show('edit');
        say(x.error, 'bad');
      } else if (x.stopped) show('edit');
      else review(x.batch, 'edit');
    });
  }
  var undoing = false;
  function undoNow(what) {
    if (undoing) return;
    undoing = true;
    var back = R ? R.back : tab === 'review' ? 'history' : tab;
    ask('undo', what).then(function (a) {
      undoing = false;
      if (a.error) {
        say(a.error, 'bad');
        if (R) {
          R.note = [a.error, 'bad'];
          drawReview();
        }
        return;
      }
      if ($('side').open) $('side').close();
      var b = bar(word('js_gather'));
      R = { id: a.batch, back: back === 'review' ? 'history' : back, only: '', page: 0 };
      show('review');
      var mine = R;
      fill($('rhead'), [b.box]);
      $('rcard').hidden = true;
      ready(a.batch, b, function () {
        return R !== mine;
      }).then(function (p) {
        if (R !== mine) return;
        if (p.error) {
          failed(p.error);
          return;
        }
        review(a.batch, R.back);
      });
    });
  }
  function saveFile(name, parts) {
    var l = el('a');
    l.href = URL.createObjectURL(new Blob(parts, { type: 'text/csv;charset=utf-8' }));
    l.download = name;
    document.body.append(l);
    l.click();
    l.remove();
    setTimeout(function () {
      URL.revokeObjectURL(l.href);
    }, 1000);
  }
  function file(a) {
    var parts = [],
      p = 0;
    (function next() {
      ask('batchFile', { batch: a.id, page: p }).then(function (x) {
        if (x.error) {
          say(x.error, 'bad');
          return;
        }
        parts.push(x.text);
        if (x.more) {
          p++;
          next();
        } else saveFile('changes-' + a.id + '.csv', parts);
      });
    })();
  }

  // ---- change many ----
  var M = { which: 'found', op: 'price' };
  function which(w) {
    M.which = w;
    drawMany();
  }
  function reach() {
    return M.which === 'chosen' ? sheet.chosen.size : M.which === 'all' ? M.all : total;
  }
  function drawMany() {
    if (M.which === 'chosen' && !sheet.chosen.size) M.which = 'found';
    var list = [
      [
        'found',
        total === null
          ? word('js_loading')
          : many(total, Object.keys(V.filter).length ? 'js_m_found' : 'js_m_allsheet'),
      ],
    ];
    if (sheet.chosen.size) list.unshift(['chosen', many(sheet.chosen.size, 'js_m_chosen')]);
    var box = el('div', undefined, 'ps-radios');
    box.setAttribute('role', 'radiogroup');
    box.setAttribute('aria-label', word('js_m_which'));
    list.forEach(function (o) {
      var l = el('label', undefined, 'ps-radio'),
        r = input('radio');
      r.name = 'wgps-which';
      r.checked = M.which === o[0];
      r.addEventListener('change', function () {
        M.which = o[0];
        drawMany();
      });
      add(l, r, el('span', o[1]));
      box.append(l);
    });
    var nodes = [list.length > 1 ? box : el('p', list[0][1], 'ps-only')],
      c = chipList(false);
    if (M.which === 'found' && c.length) nodes.push(add.apply(null, [el('div', undefined, 'ps-chips flat')].concat(c)));
    nodes.push(
      button(
        word('js_m_other'),
        function () {
          show('edit');
          $('find').focus();
        },
        'bare',
        'fa-filter'
      )
    );
    $('mgo').disabled = !S.canChange || total === 0;
    fill($('mwhich'), nodes);
    if (!$('mwhat').children.length) drawWhat();
    example();
  }
  var ENDS = [
    ['cent', 'js_e_cent'],
    ['99', 'js_e_99'],
    ['95', 'js_e_95'],
    ['whole', 'js_e_whole'],
    ['exact', 'js_e_exact'],
  ];
  function drawWhat() {
    var ops = [
      ['price', word('js_o_price')],
      ['special', word('js_o_special')],
      ['special_dates', word('js_o_special_dates')],
      ['special_off', word('js_o_special_off')],
      ['quantity', word('js_o_quantity')],
      ['category', word('js_o_category')],
      ['text', word('js_o_text')],
    ].concat(
      [
        'status',
        'manufacturer_id',
        'stock_status_id',
        'tax_class_id',
        'weight',
        'weight_class_id',
        'minimum',
        'sort_order',
        'date_available',
        'points',
        'subtract',
        'shipping',
      ].map(function (f) {
        return ['f:' + f, part(f)];
      })
    );
    var op = select(ops, M.op),
      nodes = [field(word('js_m_field'), op, '', 'wgps-op')],
      row = el('div', undefined, 'ps-mrow'),
      C = (M.controls = {});
    op.addEventListener('change', function () {
      M.op = op.value;
      drawWhat();
      example();
    });
    function put(k, label, control, help) {
      C[k] = control;
      control.addEventListener('input', later(example, 120));
      control.addEventListener('change', example);
      row.append(field(label, control, help, 'wgps-m' + k));
    }
    function hows(l, v) {
      return select(
        l.map(function (h) {
          return [h, word('js_w_' + M.op.replace(/:.*/, '') + '_' + h)];
        }),
        v
      );
    }
    var f = M.op.indexOf('f:') === 0 ? M.op.slice(2) : '';
    if (M.op === 'price') {
      put('how', word('js_m_how'), hows(['up', 'down', 'plus', 'minus', 'set'], 'up'));
      put('value', word('js_m_value'), input('text'));
      put('end', word('js_m_end'), select(worded(ENDS)));
    }
    if (M.op === 'special') {
      put('how', word('js_m_how'), hows(['down', 'minus', 'set'], 'down'));
      put('value', word('js_m_value'), input('text'));
      put('end', word('js_m_end'), select(worded(ENDS)));
      put('from', word('js_m_from'), input('date'));
      put('to', word('js_m_to'), input('date'), word('js_m_to_help'));
    }
    if (M.op === 'special_dates') {
      put('from', word('js_m_from'), input('date'));
      put('to', word('js_m_to'), input('date'), word('js_m_to_help'));
    }
    if (M.op.indexOf('special') === 0 && (lists.group || []).length > 1)
      put('group', word('js_group'), select(lists.group, String(V.group)));
    if (M.op === 'quantity') {
      put('how', word('js_m_how'), hows(['plus', 'minus', 'set'], 'plus'));
      put('value', word('js_m_value'), input('text'));
    }
    if (M.op === 'category') {
      put('how', word('js_m_how'), hows(['add', 'remove', 'set'], 'add'));
      M.cats = M.cats || [];
      nodes.push(row, picker(M.cats).box);
      nodes[2].addEventListener('change', example);
    }
    if (M.op === 'text') {
      put(
        'field',
        word('js_m_text'),
        select(
          ['name', 'meta_title', 'meta_description', 'meta_keyword', 'tag'].map(function (k) {
            return [k, part(k)];
          })
        )
      );
      if ((lists.language || []).length > 1) put('lang', word('js_language'), select(lists.language, String(V.lang)));
      put('how', word('js_m_how'), hows(['replace', 'before', 'after'], M.texthow || 'replace'));
      C.how.addEventListener('change', function () {
        M.texthow = C.how.value;
        drawWhat();
      });
      if ((M.texthow || 'replace') === 'replace') {
        put('find', word('js_m_find'), input('text'), word('js_m_find_help'));
        put('with', word('js_m_with'), input('text'));
      } else put('with', word('js_m_words'), input('text'));
    }
    if (f) {
      var k = S.fields[f].k;
      put(
        'value',
        part(f),
        k === 'bool'
          ? select([
              ['1', word(f === 'status' ? 'js_on' : 'js_yes')],
              ['0', word(f === 'status' ? 'js_off' : 'js_no')],
            ])
          : k === 'ref'
            ? select(
                (f === 'manufacturer_id' || f === 'tax_class_id' ? [['0', word('js_none')]] : []).concat(lists[f] || [])
              )
            : input(k === 'date' ? 'date' : 'text')
      );
    }
    if (nodes.indexOf(row) < 0) nodes.push(row);
    fill($('mwhat'), nodes);
  }
  function rules() {
    var C = M.controls,
      r = { op: M.op.indexOf('f:') === 0 ? 'field' : M.op };
    Object.keys(C).forEach(function (k) {
      r[k] = C[k].value;
    });
    if (r.op === 'field') r.field = M.op.slice(2);
    if (r.op === 'category') r.value = M.cats.join(',');
    if (r.op === 'text' && !r.lang) r.lang = V.lang;
    if (r.op.indexOf('special') === 0 && !r.group) r.group = V.group;
    return r;
  }
  function manyFilter() {
    return M.which === 'chosen' ? { ids: Array.from(sheet.chosen) } : filter();
  }
  // Three real products, worked out on the server.
  var exampleAsk = 0,
    example = later(function () {
      var mine = ++exampleAsk,
        n = reach();
      ask('example', { rules: rules(), filter: manyFilter(), lang: V.lang }).then(function (a) {
        if (mine !== exampleAsk || tab !== 'many') return;
        $('merror').hidden = true;
        if (a.error) {
          fill($('mexample'), [
            el(
              'p',
              a.code === 'e_number' || a.code === 'e_empty' || a.code === 'e_unknown' ? word('js_m_wait') : a.error,
              'quiet'
            ),
          ]);
          return;
        }
        fill(
          $('mexample'),
          [el('p', a.title, 'ps-mtitle')]
            .concat(
              a.rows.length
                ? a.rows.map(function (r) {
                    return add(el('div', undefined, 'ps-ex'), el('span', r.name, 'n'), diff(r));
                  })
                : [el('p', word('js_m_none'), 'quiet')]
            )
            .concat([el('p', n ? many(n, 'js_m_note') : '', 'quiet')])
        );
      });
    }, 200);
  $('mgo').addEventListener('click', function () {
    gather('many', { rules: rules(), filter: manyFilter(), lang: V.lang }, null, 'many').then(function (x) {
      if (x.gone) return;
      if (x.error) {
        show('many');
        $('merror').textContent = x.error;
        $('merror').hidden = false;
      } else if (x.stopped) show('many');
      else review(x.batch, 'many');
    });
  });

  // ---- files ----
  function drawOut() {
    var mark2 = select([
        [';', word('js_x_semi')],
        [',', word('js_x_comma')],
      ]),
      go = button(
        word('js_x_go'),
        function () {
          go.disabled = true;
          var parts = [],
            n = 0,
            cols = [];
          V.cols.forEach(function (c) {
            var k = column(c);
            if (S.fields[k.field] && cols.indexOf(k.key) < 0) cols.push(k.key);
          });
          (function next(after) {
            ask('export', { filter: filter(), lang: V.lang, columns: cols, mark: mark2.value, after: after }).then(
              function (a) {
                if (a.error) {
                  say(a.error, 'bad');
                  go.disabled = false;
                  return;
                }
                parts.push(a.text);
                n += a.n;
                go.lastChild.textContent = many(n, 'js_products');
                if (a.after) next(a.after);
                else {
                  go.disabled = false;
                  go.lastChild.textContent = word('js_x_go');
                  saveFile('products.csv', parts);
                }
              }
            );
          })(0);
        },
        '',
        'fa-download'
      ),
      c = chipList(false);
    go.disabled = total === 0;
    fill(
      $('out'),
      [
        el('p', total === null ? '' : many(total, 'js_x_which').replace('{cols}', V.cols.length)),
        c.length ? add.apply(null, [el('div', undefined, 'ps-chips flat')].concat(c)) : '',
        field(word('js_x_mark'), mark2, '', 'wgps-mark'),
        el('p', word('js_x_safe'), 'quiet'),
        go,
      ].filter(Boolean)
    );
  }
  // Reads a CSV file. Quotes, line breaks inside them, both marks, with or without a byte order mark.
  function readCsv(buffer) {
    var b = new Uint8Array(buffer),
      text;
    if (b[0] === 255 && b[1] === 254) text = new TextDecoder('utf-16le').decode(buffer);
    else if (b[0] === 254 && b[1] === 255) text = new TextDecoder('utf-16be').decode(buffer);
    else {
      try {
        text = new TextDecoder('utf-8', { fatal: true }).decode(buffer);
      } catch (e) {
        text = new TextDecoder('windows-1252').decode(buffer);
      }
    }
    text = text.replace(/^﻿/, '');
    var first = /^sep=([;,\t|])\r?\n/i.exec(text),
      mark1 = '';
    if (first) {
      mark1 = first[1];
      text = text.slice(first[0].length);
    }
    if (text.indexOf('\0') >= 0) return { error: 'js_c_binary' };
    if (!mark1) {
      var counts = { ';': 0, ',': 0, '\t': 0 },
        q0 = false;
      for (var j = 0; j < text.length; j++) {
        var h = text[j];
        if (h === '"') q0 = !q0;
        else if (!q0 && (h === '\n' || h === '\r')) break;
        else if (!q0 && counts[h] !== undefined) counts[h]++;
      }
      mark1 =
        counts[';'] >= counts[','] && counts[';'] >= counts['\t'] && counts[';']
          ? ';'
          : counts['\t'] > counts[',']
            ? '\t'
            : ',';
    }
    var rows = [],
      row = [],
      cell = '',
      q = false,
      was = false,
      line = 1,
      start = 1,
      k,
      ch;
    for (k = 0; k < text.length; k++) {
      ch = text[k];
      if (q) {
        if (ch === '"') {
          if (text[k + 1] === '"') {
            cell += '"';
            k++;
          } else q = false;
        } else {
          if (ch === '\n') line++;
          cell += ch;
        }
      } else if (ch === '"' && cell === '') {
        q = true;
        was = true;
      } else if (ch === mark1) {
        row.push(cell);
        cell = '';
        was = false;
      } else if (ch === '\n' || ch === '\r') {
        if (ch === '\r' && text[k + 1] === '\n') k++;
        row.push(cell);
        if (row.length > 1 || row[0] !== '' || was) rows.push([start, row]);
        row = [];
        cell = '';
        was = false;
        line++;
        start = line;
      } else cell += ch;
    }
    if (q) return { error: 'js_c_quote', line: start };
    row.push(cell);
    if (row.length > 1 || row[0] !== '') rows.push([start, row]);
    return { rows: rows, mark: mark1 };
  }
  function unharm(t) {
    return /^'[\s']*[=+\-@＝＋－＠]|^'[\t\r\n]/.test(t) ? t.slice(1) : t;
  }
  var F = null;
  function drawLoad() {
    var f = input('file'),
      drop = el('label', undefined, 'ps-drop');
    f.accept = '.csv,.txt,text/csv';
    f.id = 'wgps-file';
    f.className = 'sr-only';
    add(drop, icon('fa-file-text-o'), el('b', word('js_c_choose')), el('span', word('js_c_help'), 'quiet'), f);
    f.addEventListener('change', function () {
      if (f.files[0]) take(f.files[0]);
    });
    ['dragover', 'dragleave', 'drop'].forEach(function (n) {
      drop.addEventListener(n, function (e) {
        e.preventDefault();
        drop.classList.toggle('over', n === 'dragover');
        if (n === 'drop' && e.dataTransfer.files[0]) take(e.dataTransfer.files[0]);
      });
    });
    fill($('load'), [drop]);
    if (F) mapping();
  }
  function take(f) {
    if (f.size > 10485760) {
      fail(word('js_c_big'));
      return;
    }
    f.arrayBuffer().then(function (b) {
      var r = readCsv(b);
      if (r.error) {
        fail(word(r.error, { line: r.line }));
        return;
      }
      if (r.rows.length < 2) {
        fail(word('js_c_empty'));
        return;
      }
      if (r.rows.length > 20001) {
        fail(word('js_c_many'));
        return;
      }
      F = {
        name: f.name,
        head: r.rows[0][1].map(function (h) {
          return h.trim();
        }),
        rows: r.rows.slice(1),
        map: [],
      };
      var known = {};
      every()
        .concat(['id'])
        .forEach(function (k) {
          if (k !== 'lowest') {
            known[title(k).toLowerCase()] = k;
            known[k.toLowerCase()] = k;
          }
        });
      (lists.language || []).forEach(function (l) {
        if (+l[0] === V.lang)
          ['name', 'meta_title', 'meta_description', 'meta_keyword', 'tag', 'description'].forEach(function (x) {
            known[(part(x) + ' (' + l[1] + ')').toLowerCase()] = x;
          });
      });
      (lists.group || []).forEach(function (g) {
        if (+g[0] === V.group)
          ['special', 'special_start', 'special_end'].forEach(function (x) {
            known[(part(x) + ' (' + g[1] + ')').toLowerCase()] = x;
          });
      });
      var used = {};
      F.map = F.head.map(function (h) {
        var k = known[unharm(h).toLowerCase()] || '';
        if (k && used[k]) return '';
        used[k] = 1;
        return k;
      });
      F.by = used.id ? 'id' : used.model ? 'model' : used.sku ? 'sku' : 'model';
      mapping();
    });
  }
  function fail(t) {
    F = null;
    drawLoad();
    $('load').append(el('p', t, 'err'));
  }
  function mapping() {
    var box = $('load');
    box.querySelectorAll('.ps-map,.err').forEach(function (x) {
      x.remove();
    });
    var names = [['', word('js_c_skip')]].concat(
        every()
          .concat([])
          .filter(function (k) {
            return k !== 'lowest';
          })
          .map(function (k) {
            return [k, title(k)];
          })
      ),
      m = el('div', undefined, 'ps-map'),
      t = el('table'),
      tb = el('tbody'),
      h = el('tr');
    ['js_c_column', 'js_c_is', 'js_c_example'].forEach(function (k) {
      h.append(el('th', word(k)));
    });
    F.head.forEach(function (name, n) {
      var s = select(names, F.map[n]);
      s.setAttribute('aria-label', word('js_c_is') + ', ' + name);
      s.addEventListener('change', function () {
        F.map[n] = s.value;
        check();
      });
      var ex = F.rows
        .slice(0, 2)
        .map(function (r) {
          return r[1][n] || '';
        })
        .filter(Boolean)
        .join(', ');
      tb.append(
        add(
          el('tr'),
          el('td', name || word('js_c_noname', { n: n + 1 })),
          add(el('td', undefined, 'field'), s),
          el('td', ex.slice(0, 60), 'quiet')
        )
      );
    });
    var by = select(
        [
          ['id', 'ID'],
          ['model', part('model')],
          ['sku', part('sku')],
        ],
        F.by
      ),
      go = button(word('js_c_go'), importNow, 'main', 'fa-search'),
      note = el('p', undefined, 'err');
    note.hidden = true;
    note.setAttribute('role', 'alert');
    by.addEventListener('change', function () {
      F.by = by.value;
      check();
    });
    function check() {
      var twice = F.map.filter(Boolean).some(function (k, n, l) {
          return l.indexOf(k) !== n;
        }),
        key = F.map.indexOf(F.by) < 0,
        nothing =
          F.map.filter(function (k) {
            return k && k !== 'id' && k !== F.by;
          }).length === 0;
      note.textContent = twice
        ? word('js_c_twice')
        : key
          ? word('js_c_nokey', { name: F.by === 'id' ? 'ID' : part(F.by) })
          : nothing
            ? word('js_c_nothing')
            : '';
      note.hidden = !note.textContent;
      go.disabled = !note.hidden || !S.canChange;
    }
    add(
      m,
      el('h3', many(F.rows.length, 'js_c_file').replace('{name}', F.name)),
      add(el('div', undefined, 'ps-rscroll'), add(t, add(el('thead'), h), tb)),
      field(word('js_c_by'), by, word('js_c_by_help'), 'wgps-by'),
      note,
      add(el('div', undefined, 'rs-acts ps-acts'), go)
    );
    box.append(m);
    check();
  }
  function importNow() {
    var key = F.map.indexOf(F.by),
      seen = {},
      refused = [],
      rows = [],
      cols = [],
      spec = ['special', 'special_start', 'special_end'].map(function (k) {
        return F.map.indexOf(k);
      }),
      hasSpec = spec.some(function (n) {
        return n >= 0;
      }),
      norm = [];
    F.map.forEach(function (k, n) {
      if (!k || k === 'id' || k === F.by || /^special/.test(k)) return;
      cols.push(column({ k: k }).key);
      norm.push(n);
    });
    if (hasSpec) cols.push('special@' + V.group);
    F.rows.forEach(function (r) {
      var v = unharm(r[1][key] || '').trim();
      seen[v] = (seen[v] || 0) + 1;
    });
    F.rows.forEach(function (r) {
      var c = r[1].map(unharm),
        v = (c[key] || '').trim();
      if (c.length > F.head.length && c.slice(F.head.length).some(Boolean)) {
        refused.push([r[0], 'r_cells', v]);
        return;
      }
      if (!v) {
        refused.push([r[0], 'r_empty', '']);
        return;
      }
      if (seen[v] > 1) {
        refused.push([r[0], 'r_double', v]);
        return;
      }
      var out = [r[0], v].concat(
        norm.map(function (n) {
          return c[n] === undefined ? null : c[n];
        })
      );
      if (hasSpec)
        out.push(
          spec
            .map(function (n) {
              return n < 0 || c[n] === undefined ? '*' : c[n].trim();
            })
            .join('|')
        );
      rows.push(out);
    });
    gather(
      'import',
      { file: F.name },
      function (id, b, stopped) {
        var n = 0;
        return (function next() {
          if (n >= rows.length || stopped()) return Promise.resolve(stopped() ? { stopped: true } : {});
          return ask('add', { batch: id, by: F.by, columns: cols, rows: rows.slice(n, n + 200) }).then(function (a) {
            if (a.error) return a;
            refused = refused.concat(a.refused);
            n += 200;
            b.set(
              word('js_c_read', { a: num(Math.min(n, rows.length)), b: num(rows.length) }),
              Math.min(1, n / rows.length)
            );
            return next();
          });
        })();
      },
      'files'
    ).then(function (x) {
      if (x.gone) return;
      if (x.error) {
        show('files');
        say(x.error, 'bad');
        return;
      }
      if (x.stopped) {
        show('files');
        return;
      }
      review(x.batch, 'files');
      if (refused.length) {
        refused.sort(function (a, b) {
          return a[0] - b[0];
        });
        var d = el('details', undefined, 'rs-card ps-refused'),
          ul = el('ul');
        refused.slice(0, 500).forEach(function (r) {
          ul.append(el('li', word('js_c_line', { n: r[0] }) + ' ' + word(r[1], { key: r[2] })));
        });
        if (refused.length > 500) ul.append(el('li', word('js_c_moreref', { n: num(refused.length - 500) })));
        add(d, add(el('summary'), mark('warn', many(refused.length, 'js_c_refused'))), ul);
        var old = root.querySelector('.ps-refused');
        if (old) old.remove();
        $('rcard').parentNode.insertBefore(d, $('rcard'));
        R.refused = d;
      }
    });
  }

  // ---- plans ----
  var month = null,
    plans = [];
  function local(d) {
    return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
  }
  function drawPlans() {
    if (!$('plans').children.length) {
      fill($('calendar'), K.bones(1, 'chart'));
      fill($('plans'), K.bones(3));
    }
    ask('plans').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      plans = a.plans;
      S.zone = a.zone;
      S.now = a.now;
      S.clock = a.clock;
      if (!month) month = a.now.slice(0, 7);
      $('zone').textContent = word('js_zone', { zone: a.zone, now: a.clock });
      calendar();
      planList();
    });
  }
  var PSTATE = { waits: 'info', starts: 'info', on: 'good', ends: 'info', done: 'quietstate', missed: 'bad' };
  function calendar() {
    var y = +month.slice(0, 4),
      m = +month.slice(5) - 1,
      first = new Date(y, m, 1),
      start = new Date(y, m, 1 - ((first.getDay() + 6) % 7)),
      days = new Date(y, m + 1, 0).getDate(),
      weeks = Math.ceil((((first.getDay() + 6) % 7) + days) / 7),
      t = el('table', undefined, 'ps-cal'),
      h = el('tr'),
      b = el('tbody'),
      d,
      w;
    $('month').textContent = first.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
    t.setAttribute('aria-labelledby', 'wgps-month');
    for (d = 0; d < 7; d++) {
      var th = el('th', new Date(2024, 0, 1 + d).toLocaleDateString('en-GB', { weekday: 'short' }));
      th.scope = 'col';
      h.append(th);
    }
    for (w = 0; w < weeks; w++) {
      var tr = el('tr');
      for (d = 0; d < 7; d++) {
        var day = new Date(start.getFullYear(), start.getMonth(), start.getDate() + w * 7 + d),
          key = local(day),
          td = el('td', undefined, (day.getMonth() !== m ? 'out ' : '') + (key === S.now.slice(0, 10) ? 'today' : '')),
          here = plans.filter(function (p) {
            return p.start.slice(0, 10) <= key && (p.end ? p.end.slice(0, 10) >= key : p.start.slice(0, 10) === key);
          });
        td.append(el('span', String(day.getDate()), 'd'));
        here.slice(0, 3).forEach(function (p) {
          var c = el(
            'button',
            undefined,
            'ps-plan ' +
              p.state +
              (p.clash.length ? ' clash' : '') +
              (p.start.slice(0, 10) === key ? ' first' : '') +
              (p.end.slice(0, 10) === key ? ' last' : '')
          );
          c.type = 'button';
          c.setAttribute('aria-label', p.name + ', ' + word('js_ps_' + p.state) + ', ' + key);
          add(c, p.start.slice(0, 10) === key || d === 0 ? p.name : ' ');
          c.title = p.name + ', ' + p.starts + (p.end ? ' - ' + p.ends : '');
          c.addEventListener('click', function () {
            planSide(p);
          });
          td.append(c);
        });
        if (here.length > 3) td.append(el('small', word('js_moreplans', { n: here.length - 3 }), 'quiet'));
        tr.append(td);
      }
      b.append(tr);
    }
    fill($('calendar'), [add(el('div', undefined, 'ps-calbox'), add(t, add(el('thead'), h), b))]);
  }
  function planLines(p) {
    var l = [];
    if (p.note) l.push(mark('bad', word('js_pn_' + p.note)));
    if (p.state === 'missed') l.push(mark('warn', word('js_pmissed')));
    p.clash.forEach(function (c) {
      l.push(mark('warn', many(c.n, 'js_clash').replace('{name}', c.name)));
    });
    if (p.set && p.set[1]) l.push(mark('warn', word('js_pset', { n: num(p.set[1]) })));
    if (p.back && p.back[1]) l.push(mark('warn', word('js_pback', { n: num(p.back[1]) })));
    return l;
  }
  function planList() {
    if (!plans.length) {
      var none = empty(word('js_noplans'), word('js_noplans_text'), 'fa-calendar');
      if (S.canChange)
        none.append(
          button(
            word('js_newplan'),
            function () {
              $('newplan').click();
            },
            'main'
          )
        );
      fill($('plans'), [none]);
      return;
    }
    fill($('plans'), [
      add.apply(
        null,
        [el('ul', undefined, 'rs-saved')].concat(
          plans.map(function (p) {
            var w = el('div', undefined, 'w'),
              b = el('button', p.name);
            b.type = 'button';
            b.addEventListener('click', function () {
              planSide(p);
            });
            add(
              w,
              b,
              el(
                'div',
                p.starts +
                  (p.end ? ' ' + word('js_to') + ' ' + p.ends : ', ' + word('js_forgood')) +
                  ', ' +
                  many(p.products, 'js_products'),
                'quiet'
              )
            );
            var l = planLines(p);
            if (l.length) w.append(add.apply(null, [el('div', undefined, 'ps-lines')].concat(l)));
            return add(el('li'), w, el('span', word('js_ps_' + p.state), 'rs-state ' + PSTATE[p.state]));
          })
        )
      ),
    ]);
  }
  function planSide(p) {
    var acts = [],
      box = el('div');
    if (S.canChange && p.state === 'waits')
      acts.push(
        button(
          word('js_edit'),
          function () {
            $('side').close();
            planDialog(null, p);
          },
          '',
          'fa-pencil'
        )
      );
    if (S.canChange && p.state === 'on')
      acts.push(
        button(
          word('js_endnow'),
          function () {
            confirm2(word('js_endnow_ask', { name: p.name }), word('js_endnow'), function () {
              ask('endPlan', { plan: p.id }).then(function again(a) {
                if (a.error) say(a.error, 'bad');
                $('side').close();
                drawPlans();
                stale = true;
                if (a.more) ask('tick').then(again);
              });
            });
          },
          '',
          'fa-stop'
        )
      );
    if (p.start_batch)
      acts.push(
        button(
          word('js_pstartset'),
          function () {
            $('side').close();
            review(p.start_batch, 'plan');
          },
          '',
          'fa-list'
        )
      );
    if (p.end_batch)
      acts.push(
        button(
          word('js_pendset'),
          function () {
            $('side').close();
            review(p.end_batch, 'plan');
          },
          '',
          'fa-list'
        )
      );
    if (S.canChange && ['waits', 'done', 'missed'].indexOf(p.state) >= 0)
      acts.push(
        button(
          word('js_delete'),
          function () {
            confirm2(word('js_delplan_ask', { name: p.name }), word('js_delplan'), function () {
              ask('dropPlan', { plan: p.id }).then(function (a) {
                if (a.error) say(a.error, 'bad');
                $('side').close();
                drawPlans();
              });
            });
          },
          'bare danger',
          'fa-trash-o'
        )
      );
    var l = planLines(p);
    fill(
      box,
      [
        el('span', word('js_ps_' + p.state), 'rs-state ' + PSTATE[p.state]),
        el('p', p.starts + (p.end ? ' ' + word('js_to') + ' ' + p.ends : ', ' + word('js_forgood'))),
        el('p', many(p.products, 'js_products') + ', ' + p.user, 'quiet'),
      ]
        .concat(l.length ? [add.apply(null, [el('div', undefined, 'ps-lines')].concat(l))] : [])
        .concat([add.apply(null, [el('div', undefined, 'rs-acts ps-acts')].concat(acts))])
    );
    var list = el('div', undefined, 'ps-sidelist');
    box.append(list);
    side(p.name, [box]);
    fill(list, K.bones(4));
    var page1 = 0,
      rows = [];
    (function more() {
      ask('planItems', { plan: p.id, page: page1 }).then(function (a) {
        if (a.error) {
          fill(list, [el('p', a.error, 'err')]);
          return;
        }
        rows = rows.concat(a.rows);
        var t = el('table', undefined, 'ps-mini'),
          h = el('tr'),
          b = el('tbody');
        ['js_product', 'js_pold', 'js_pnew', 'js_pnow'].forEach(function (k, n) {
          h.append(el('th', word(k), n ? 'num' : ''));
        });
        rows.forEach(function (r) {
          b.append(
            add(
              el('tr'),
              el('td', r.name),
              el('td', r.old, 'num'),
              el('td', r.new, 'num'),
              el('td', r.now, 'num' + (p.state === 'waits' && r.now !== r.old ? ' warn' : ''))
            )
          );
        });
        fill(list, [add(t, add(el('thead'), h), b)]);
        if (rows.length < p.products)
          list.append(
            button(
              word('js_showmore'),
              function () {
                page1++;
                more();
              },
              'bare'
            )
          );
      });
    })();
  }
  function planDialog(a, p) {
    var name = input('text', p ? p.name : ''),
      start = input('datetime-local', p ? p.start.replace(' ', 'T') : ''),
      end = input('datetime-local', p && p.end ? p.end.replace(' ', 'T') : ''),
      clash = el('div', undefined, 'ps-lines');
    name.maxLength = 60;
    name.placeholder = a ? a.title : '';
    var look = function () {
      if (!a || !start.value) return;
      ask('clashes', { batch: a.id, start: start.value, end: end.value }).then(function (x) {
        fill(
          clash,
          x.error
            ? []
            : x.rows.map(function (c) {
                return mark('warn', many(c.n, 'js_clash').replace('{name}', c.name));
              })
        );
      });
    };
    start.addEventListener('change', look);
    end.addEventListener('change', look);
    dialog(
      word(p ? 'js_editplan' : 'js_newplan1'),
      [
        a ? el('p', many(a.sum.waiting, 'js_products') + ', ' + a.title, 'quiet') : '',
        field(word('js_planname'), name, '', 'wgps-pname'),
        add(
          el('div', undefined, 'ps-mrow'),
          field(word('js_start'), start, '', 'wgps-pstart'),
          field(word('js_end'), end, word('js_end_help'), 'wgps-pend')
        ),
        el('p', word('js_zone', { zone: S.zone, now: S.clock || '' }).replace(/,? *$/, ''), 'quiet'),
        clash,
      ].filter(Boolean),
      word(p ? 'js_save' : 'js_plansave'),
      function () {
        $('dsave').disabled = true;
        ask(
          p ? 'movePlan' : 'savePlan',
          p
            ? { plan: p.id, name: name.value, start: start.value, end: end.value }
            : { batch: a.id, name: name.value, start: start.value, end: end.value, seen: true }
        ).then(function (x) {
          if (x.error) {
            dfail(x.error);
            return;
          }
          dlg.close();
          R = null;
          show('plan');
          say(word(p ? 'js_planmoved' : 'js_planned'));
        });
      }
    );
    if (!S.now)
      ask('plans').then(function (x) {
        if (!x.error) {
          S.now = x.now;
          S.clock = x.clock;
          S.zone = x.zone;
        }
      });
  }
  $('prev').addEventListener('click', function () {
    shift(-1);
  });
  $('next').addEventListener('click', function () {
    shift(1);
  });
  $('today').addEventListener('click', function () {
    month = S.now.slice(0, 7);
    calendar();
  });
  function shift(n) {
    var d = new Date(+month.slice(0, 4), +month.slice(5) - 1 + n, 1);
    month = local(d).slice(0, 7);
    calendar();
  }
  $('newplan').addEventListener('click', function () {
    M.op = 'price';
    drawWhat();
    show('many');
    say(word('js_planhow'), 'info');
  });

  // ---- history ----
  var H = { seg: 'here', page: 0, log: [] };
  root.querySelectorAll('[data-seg]').forEach(function (b) {
    b.addEventListener('click', function () {
      H.seg = b.dataset.seg;
      H.page = 0;
      H.log = [];
      kinds();
      drawHistory();
    });
  });
  function kinds() {
    root.querySelectorAll('[data-seg]').forEach(function (b) {
      b.setAttribute('aria-pressed', String(b.dataset.seg === H.seg));
    });
    K.options(
      $('hkind'),
      [['', word('js_all')]].concat(
        H.seg === 'here'
          ? ['edit', 'many', 'import', 'plan', 'undo'].map(function (k) {
              return [k, word('js_k_' + k)];
            })
          : ['here', 'plan', 'form', 'order', 'outside'].map(function (k) {
              return [k, word('js_src_' + k)];
            })
      )
    );
    $('hfind').closest('.rs-filter').hidden = H.seg !== 'here';
  }
  $('hfind').addEventListener(
    'input',
    later(function () {
      H.page = 0;
      drawHistory();
    }, 300)
  );
  $('hkind').addEventListener('change', function () {
    H.page = 0;
    H.log = [];
    drawHistory();
  });
  function drawHistory() {
    var mine = (H.ask = (H.ask || 0) + 1);
    if (!$('history').children.length) fill($('history'), K.bones(6));
    if (H.seg === 'log') {
      ask('feed', { source: $('hkind').value, before: H.log.length ? H.log[H.log.length - 1].log : 0 }).then(
        function (a) {
          if (mine !== H.ask) return;
          if (a.error) {
            say(a.error, 'bad');
            return;
          }
          H.log = H.log.concat(a.rows);
          fill($('began'), [counted(word('js_began', { date: a.began, round: a.round || word('js_notyet') }))]);
          if (!H.log.length) {
            fill($('history'), [empty(word('js_nolog'), word('js_nolog_text'), 'fa-line-chart')]);
            return;
          }
          fill(
            $('history'),
            [add.apply(null, [el('ul', undefined, 'rs-saved')].concat(H.log.map(logLine)))].concat(
              a.rows.length === 50
                ? [add(el('div', undefined, 'ps-pager'), button(word('js_showmore'), drawHistory, 'bare'))]
                : []
            )
          );
        }
      );
      return;
    }
    fill($('began'), []);
    ask('history', { find: $('hfind').value, kind: $('hkind').value, page: H.page }).then(function (a) {
      if (mine !== H.ask) return;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (!a.rows.length) {
        var f = $('hfind').value || $('hkind').value;
        fill($('history'), [
          empty(
            word(f ? 'js_nothing' : 'js_nohistory'),
            word(f ? 'js_nothing_text' : 'js_nohistory_text'),
            'fa-history'
          ),
        ]);
        return;
      }
      fill(
        $('history'),
        [
          add.apply(
            null,
            [el('ul', undefined, 'rs-saved')].concat(
              a.rows.map(function (h) {
                var w = el('div', undefined, 'w'),
                  b = el(
                    'button',
                    h.title + (h.products > 1 ? ' ' + many(h.products, 'js_inproducts') : h.name ? ', ' + h.name : '')
                  ),
                  l = [];
                b.type = 'button';
                b.addEventListener('click', function () {
                  review(h.id, 'history');
                });
                l.push(many(h.saved + h.undone, 'js_hvalues'));
                if (h.kept) l.push(word('js_hkept', { n: num(h.kept) }));
                if (h.undone) l.push(h.saved ? word('js_hundone', { n: num(h.undone) }) : word('js_hallundone'));
                if (h.waits) l.push(word('js_hwaits', { n: num(h.waits) }));
                add(
                  w,
                  b,
                  el(
                    'div',
                    word('js_hby', { user: h.user || word('js_unknown'), date: h.made }) + ' ' + l.join(', ') + '.',
                    'quiet'
                  )
                );
                return add(
                  el('li'),
                  el('span', undefined, 'ps-hicon').appendChild(
                    icon(
                      {
                        edit: 'fa-pencil',
                        many: 'fa-magic',
                        import: 'fa-file-text-o',
                        plan: 'fa-calendar',
                        undo: 'fa-undo',
                      }[h.kind]
                    )
                  ).parentNode,
                  w,
                  h.waits && h.kind !== 'plan'
                    ? button(word('js_goon'), function () {
                        review(h.id, 'history');
                      })
                    : h.saved && S.canChange
                      ? button(
                          word(h.kind === 'undo' ? 'js_redo' : 'js_undo'),
                          function () {
                            undoNow({ batch: h.id });
                          },
                          '',
                          h.kind === 'undo' ? 'fa-repeat' : 'fa-undo'
                        )
                      : el('span', word('js_s_undone'), 'rs-state')
                );
              })
            )
          ),
        ].concat(
          a.count > 30
            ? [
                pager(a.page, Math.ceil(a.count / 30), function (p) {
                  H.page = p;
                  drawHistory();
                }),
              ]
            : []
        )
      );
    });
  }
  function logLine(r) {
    var w = el('div', undefined, 'w'),
      l = [],
      b;
    if (tab === 'history') {
      b = el('button', r.name);
      b.type = 'button';
      b.addEventListener('click', function () {
        product(r.id);
      });
    }
    if (!r.was) l.push(el('span', word('js_firstseen', { price: r.price, n: num(r.quantity) })));
    else
      [
        ['price', r.was.price, r.price],
        ['special', r.was.special, r.special],
        ['quantity', num(r.was.quantity), num(r.quantity)],
      ].forEach(function (x) {
        if (x[1] !== x[2])
          l.push(
            add(
              el('span', undefined, 'ps-logd'),
              el('span', part(x[0]), 'quiet'),
              diff({ old: String(x[1]), new: String(x[2]) })
            )
          );
      });
    add(
      w,
      b || '',
      add.apply(null, [el('div', undefined, 'ps-logs')].concat(l)),
      el(
        'div',
        r.source === 'outside'
          ? word(r.prev ? 'js_two' : 'js_one', { a: r.prev, b: r.made })
          : r.made + ', ' + word('js_src_' + r.source) + (r.user ? ', ' + r.user : ''),
        'quiet'
      )
    );
    return add(el('li'), w);
  }

  // ---- one product ----
  var sideDlg = $('side');
  $('sclose').addEventListener('click', function () {
    sideDlg.close();
  });
  sideDlg.addEventListener('click', function (e) {
    if (e.target === sideDlg) sideDlg.close();
  });
  sideDlg.addEventListener('close', function () {
    if (tab === 'edit') sheet.grid.focus({ preventScroll: true });
  });
  function side(name, nodes) {
    $('sname').textContent = name;
    fill($('sbody'), nodes);
    if (!sideDlg.open) sideDlg.showModal();
  }
  var productDays = 90;
  function product(id) {
    side(word('js_loading'), K.bones(1, 'chart'));
    ask('product', { id: id, days: productDays }).then(function (a) {
      if (a.error) {
        side(word('js_product'), [el('p', a.error, 'err')]);
        return;
      }
      var nodes = [],
        link = el('a', word('js_openform'), 'btn2');
      link.href = S.edit + '&product_id=' + id;
      link.target = '_blank';
      link.rel = 'noopener';
      nodes.push(
        add(
          el('div', undefined, 'ps-acts0'),
          el('span', a.model, 'quiet'),
          K.to('reports', 'product/' + id, word('js_to_reports')),
          K.to('seo', 'texts/~' + encodeURIComponent(a.name), word('js_to_seo')),
          link
        )
      );
      if (a.lowest)
        nodes.push(
          add(
            el('div', undefined, 'ps-lowest'),
            el('span', word('js_low30'), 'quiet'),
            el('b', a.lowest.full ? a.lowest.price + ' ' + S.currency : word('js_low_since', { date: a.lowest.since })),
            el(
              'span',
              a.lowest.full ? word('js_lowon', { date: a.lowest.when }) : word('js_lowpart', { n: a.lowest.days }),
              'quiet'
            ),
            a.lowest.could ? could(word('js_lowcould')) : '',
            counted(word('js_lownote', { group: a.group, round: a.round || word('js_notyet') }))
          )
        );
      var seg = el('div', undefined, 'rs-seg');
      [30, 90, 365].forEach(function (d) {
        var b = el('button', word('js_days', { n: d }));
        b.type = 'button';
        b.setAttribute('aria-pressed', String(d === productDays));
        b.addEventListener('click', function () {
          productDays = d;
          product(id);
        });
        seg.append(b);
      });
      var one = el('div', undefined, 'ps-chart'),
        two = el('div', undefined, 'ps-chart');
      nodes.push(
        seg,
        el('h3', word('js_chartprice', { group: a.group, currency: S.currency })),
        one,
        el('h3', word('js_chartstock')),
        two
      );
      nodes.push(el('h3', word('js_madehere')));
      nodes.push(
        a.changes.length
          ? add.apply(
              null,
              [el('ul', undefined, 'ps-hist')].concat(
                a.changes.map(function (r) {
                  return add(
                    el('li'),
                    add(
                      el('div', undefined, 'w'),
                      add(el('div'), el('b', part(r.field) + (r.lang ? ', ' + r.lang : '')), diff(r)),
                      el(
                        'div',
                        r.made +
                          ', ' +
                          (r.user || word('js_unknown')) +
                          ', ' +
                          word('js_k_' + r.kind) +
                          (r.state === 3 ? ', ' + word('js_s_undone') : ''),
                        'quiet'
                      )
                    ),
                    r.state === 1 && S.canChange
                      ? button(
                          word('js_undoone'),
                          function () {
                            undoNow({ batch: r.batch, item: r.item });
                          },
                          'bare ps-small',
                          'fa-undo'
                        )
                      : ''
                  );
                })
              )
            )
          : el('p', word('js_nonehere'), 'quiet')
      );
      nodes.push(
        el('h3', word('js_h_log')),
        add.apply(null, [el('ul', undefined, 'ps-hist')].concat(a.feed.map(logLine)))
      );
      side(a.name, nodes);
      [
        [one, 1, true, word('js_chartprice', { group: a.group, currency: S.currency })],
        [two, 2, false, word('js_chartstock')],
      ].forEach(function (c) {
        if (a.series.length)
          K.timeChart(
            c[0],
            a.series.map(function (p) {
              return {
                label: p[0],
                full: p[3],
                value: Number(p[c[1]]),
                text: c[1] === 1 ? p[1] + ' ' + S.currency : num(p[2]),
              };
            }),
            c[2],
            c[3]
          );
        else fill(c[0], [el('p', word('js_nolog_text'), 'quiet')]);
      });
    });
  }

  // ---- settings ----
  function bytes(n) {
    return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB';
  }
  function drawSettings() {
    if (!S.canSet) {
      fill($('settings'), [mark('info', word('js_setno'))]);
      fill($('kept'), [el('p', word('js_uninstall'), 'quiet')]);
      return;
    }
    ask('settings').then(function (a) {
      if (a.error) {
        fill($('settings'), [el('p', a.error, 'err')]);
        return;
      }
      var days = select(
          [
            ['90', word('js_days', { n: 90 })],
            ['180', word('js_days', { n: 180 })],
            ['365', word('js_days', { n: 365 })],
            ['730', word('js_days', { n: 730 })],
          ],
          String(a.days)
        ),
        fall = input('number', a.fall),
        floor = input('text', a.floor ? sheet.number(a.floor, 4, 11) : ''),
        tell = tick(word('js_tell'), a.tell, function () {}),
        err = el('p', undefined, 'err');
      fall.min = 1;
      fall.max = 99;
      err.hidden = true;
      err.setAttribute('role', 'alert');
      fill($('settings'), [
        field(word('js_set_fall'), fall, '', 'wgps-fall'),
        field(word('js_set_floor', { currency: S.currency }), floor, word('js_set_floor_help'), 'wgps-floor'),
        add(
          el('details', undefined, 'wg-fold ps-setmore'),
          el('summary', word('js_setmore')),
          field(word('js_set_days'), days, '', 'wgps-days'),
          add(
            el('div', undefined, 'field'),
            tell,
            el('small', word('js_tell_help'), 'quiet'),
            could(word('js_tell_could'))
          )
        ),
        err,
        button(
          word('js_save'),
          function () {
            err.hidden = true;
            ask('saveSettings', {
              days: +days.value,
              fall: +fall.value,
              floor: floor.value,
              tell: tell.querySelector('input').checked,
            }).then(function (x) {
              if (x.error) {
                err.textContent = x.error;
                err.hidden = false;
                return;
              }
              say(word('js_setsaved'));
            });
          },
          'main'
        ),
      ]);
      $('cron').textContent = a.cron;
      $('cronbox').hidden = false;
      var dl = el('dl', undefined, 'ps-size');
      [
        ['js_kz_values', a.size.item],
        ['js_kz_log', a.size.log],
        ['js_kz_plans', a.size.plan],
      ].forEach(function (x) {
        add(dl, el('dt', word(x[0])), el('dd', num(x[1])));
      });
      add(dl, el('dt', word('js_kz_bytes')), el('dd', bytes(a.bytes)));
      fill($('kept'), [dl, el('p', word('js_uninstall'), 'quiet')]);
    });
  }

  if (S.canSet && S.canChange) K.wipe($('wipe'));
  else $('wipebox').remove();

  // ---- tabs ----
  function show(name, stays) {
    if (tab === 'review' && name !== 'review') {
      if (R && R.refused) R.refused.remove();
      var old = root.querySelector('.ps-refused');
      if (old) old.remove();
    }
    tab = name;
    say(running ? word('js_goeson') : '', 'info');
    root.classList.toggle('ps-drafted', name === 'edit' && sheet.count().n > 0);
    $('review').hidden = name === 'review' || (name !== 'edit' && !sheet.count().n);
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== name;
    });
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === name || (name === 'review' && R && a.dataset.tab === R.back)) {
        a.setAttribute('aria-current', 'page');
        a.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      } else a.removeAttribute('aria-current');
    });
    if (name === 'edit') {
      if (stale) {
        stale = false;
        load(true);
        countAgain();
      } else sheet.build();
    }
    if (name === 'many') drawMany();
    if (name === 'files') {
      drawOut();
      drawLoad();
    }
    if (name === 'plan') drawPlans();
    if (name === 'history') {
      if (!$('hkind').options.length) kinds();
      H.log = [];
      drawHistory();
    }
    if (name === 'settings') drawSettings();
    if (name !== 'review') {
      var here = '#' + name + (name === 'edit' && viewId ? '/' + viewId : '');
      try {
        if (stays || here === (location.hash || '#edit')) history.replaceState(null, '', place(here));
        else history.pushState(null, '', place(here));
      } catch (e) {
        /* the address stays */
      }
      window.scrollTo(0, 0);
    }
  }
  root.querySelectorAll('[data-tab]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
      e.preventDefault();
      if (R && !running && R.data && R.data.state === 'ready') ask('drop', { batch: R.id });
      R = null;
      show(a.dataset.tab);
    });
  });

  // The back button of the browser leads to the page before.
  window.addEventListener('popstate', function () {
    var at = location.hash.slice(1).split('/'),
      name = at[0] || 'edit';
    if (tab === 'review') {
      if (running) {
        history.pushState(null, '', place('#review'));
        return;
      }
      if (R && R.data && R.data.state === 'ready') ask('drop', { batch: R.id });
      R = null;
    }
    if (sideDlg.open) sideDlg.close();
    if (name === 'product' && at[1]) {
      show('edit', true);
      product(+at[1]);
      return;
    }
    if (name !== 'review' && root.querySelector('[data-page="' + CSS.escape(name) + '"]')) show(name, true);
  });

  // ---- begin ----
  sheet.busy(true);
  ask('start').then(function (a) {
    if (a.error) {
      say(a.error, 'bad');
      return;
    }
    Object.keys(a.lists).forEach(function (k) {
      lists[k] = a.lists[k];
    });
    views = a.views.filter(function (v) {
      return v.name !== '';
    });
    var last = a.views.filter(function (v) {
        return v.name === '';
      })[0],
      want = /^#(\w+)(?:\/(\d+))?$/.exec(location.hash),
      named =
        want && want[1] === 'edit' && want[2]
          ? views.filter(function (v) {
              return v.id === +want[2];
            })[0]
          : null;
    if (named) viewId = named.id;
    use(named ? named.definition : last ? last.definition : null);
    delete V.filter.ids;
    handed = handOver();
    if (handed) {
      V.filter = { ids: handed.ids };
      viewId = 0;
      filters();
    }
    facts(a.counts, a.open);
    columnBox();
    viewBox();
    var d = stored();
    if (Object.keys(d).length && S.canChange) {
      had = true;
      sheet.load(d);
      settle(begun()).then(function () {
        var n = sheet.count().n;
        if (n && tab === 'edit') say(many(n, 'js_restored'), 'info');
      });
    }
    load();
    if (want && root.querySelector('[data-page="' + want[1] + '"]') && want[1] !== 'edit' && want[1] !== 'review')
      show(want[1], true);
    if (want && want[1] === 'product' && want[2]) product(+want[2]);
    if (!S.canChange) say(word('js_readonly'), 'info');
    // Plans and the comparison also go on while this page is open.
    (function look() {
      if (!document.hidden) ask('tick');
      setTimeout(look, 60000);
    })();
  });
});
