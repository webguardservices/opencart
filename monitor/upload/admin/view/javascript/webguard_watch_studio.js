// WebGuard Monitor. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wgws-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wgws'),
    K = WebGuardKit(S, root, 'wgws');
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
  var TABS = ['now', 'visitors', 'errors', 'security', 'settings'],
    tab = 'now',
    turn = {},
    span = 7,
    lang = document.documentElement.lang || 'en';
  try {
    span =
      [1, 7, 30].indexOf(Number(localStorage.getItem('wgws-days'))) >= 0
        ? Number(localStorage.getItem('wgws-days'))
        : 7;
  } catch (e) {
    span = 7;
  }

  // Views inside a tab have an address of their own. The old addresses of lost pages and alerts lead there too.
  var VIEWS = {
      errors: ['errors', 'errors'],
      lost: ['errors', 'lost'],
      settings: ['settings', 'mails'],
      alerts: ['settings', 'mails'],
      mails: ['settings', 'mails'],
      watching: ['settings', 'watching'],
      key: ['settings', 'key'],
    },
    view = { errors: 'errors', settings: 'mails' };
  // The admin has a <base>, so an address that is only "#..." leads to the dashboard.
  function place_(href) {
    return href.charAt(0) === '#' ? location.pathname + location.search + href : href;
  }
  root.querySelectorAll('a[href^="#"]').forEach(function (a) {
    a.href = place_(a.getAttribute('href'));
  });

  // ---- small things ----
  function n(v) {
    return Number(v).toLocaleString();
  }
  function time(ms) {
    return ms >= 3600000
      ? word('js_h', { n: (ms / 3600000).toFixed(1) })
      : ms >= 60000
        ? word('js_min', { n: (ms / 60000).toFixed(ms >= 600000 ? 0 : 1) })
        : ms >= 1000
          ? word('js_sec', { n: (ms / 1000).toFixed(1) })
          : word('js_sec', { n: (ms / 1000).toFixed(2) });
  }
  function size(b) {
    return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' B';
  }
  function utc(t) {
    return Date.parse(String(t).replace(' ', 'T') + (String(t).length > 10 ? 'Z' : 'T00:00:00Z'));
  }
  function day(ms) {
    return new Date(ms).toLocaleDateString(lang, { month: 'short', day: 'numeric', timeZone: 'UTC' });
  }
  function clock(ms) {
    return new Date(ms).toISOString().slice(11, 16);
  }
  function when(t) {
    t = String(t);
    return t.length < 11 ? t : K.when(t);
  }
  function times(v) {
    return Number(v) === 1 ? word('js_once') : word('js_times', { n: n(v) });
  }
  function requests(v) {
    return Number(v) === 1 ? word('js_n_request') : word('js_n_requests', { n: n(v) });
  }
  function list(box, rows, none) {
    fill(box, [rows.length ? add.apply(null, [el('ul', undefined, 'rs-saved')].concat(rows)) : none]);
  }
  function info(text, cls) {
    return el('div', text, cls || 'quiet');
  }
  function twice(text, sure, action, pic) {
    var asked = false,
      b = button(
        text,
        function () {
          if (asked) {
            action();
            return;
          }
          asked = true;
          b.lastChild.textContent = sure;
          b.classList.add('ws-sure');
        },
        'bare danger',
        pic
      );
    b.addEventListener('blur', function () {
      if (asked) {
        asked = false;
        b.lastChild.textContent = text;
        b.classList.remove('ws-sure');
      }
    });
    return b;
  }
  function seg(box, options, value, choose) {
    fill(
      box,
      options.map(function (o) {
        var b = el('button', o[1]);
        b.type = 'button';
        b.setAttribute('aria-pressed', String(o[0] === value));
        b.addEventListener('click', function () {
          box.childNodes.forEach(function (x) {
            x.setAttribute('aria-pressed', String(x === b));
          });
          choose(o[0]);
        });
        return b;
      })
    );
  }
  function tile(label, value, note, action, pressed, bad) {
    var b = el(
      action ? 'button' : 'div',
      undefined,
      'rs-card ws-num' + (bad ? ' ' + (bad === 'warn' ? 'warn' : 'bad') : '')
    );
    if (action) {
      b.type = 'button';
      b.addEventListener('click', action);
    }
    if (pressed !== undefined) b.setAttribute('aria-pressed', String(pressed));
    return add(b, el('span', label, 't'), el('b', value), el('span', note || ' ', 'q'));
  }
  // Asks, and drops an answer that a newer question has made old.
  function get(action, data, done, name) {
    var key = name || action,
      mine = (turn[key] = (turn[key] || 0) + 1);
    return ask(action, data).then(function (a) {
      if (mine !== turn[key]) return;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (a.at) $('asof').textContent = word('js_at', { time: a.at });
      done(a);
    });
  }
  function undoable(text, undo) {
    say(text);
    var box = $('message').firstChild;
    if (box)
      box.append(
        button(
          word('js_undo'),
          function () {
            undo();
          },
          'bare',
          'fa-undo'
        )
      );
  }
  // The one mark for what is not known for sure. The reason comes on opening.
  function could(reason) {
    return add(
      el('details', undefined, 'ws-could'),
      add(el('summary'), el('span', word('js_could'), 'rs-state could')),
      el('p', word('js_could_needs') + ' ' + (reason || ''), 'quiet')
    );
  }
  // Paths, addresses and numbers stay behind one word.
  function more(parts) {
    parts = parts.filter(Boolean);
    return parts.length
      ? add.apply(
          null,
          [el('details', undefined, 'ws-more'), el('summary', word('js_details'))].concat(
            parts.map(function (x) {
              return typeof x === 'string' ? el('p', x) : x;
            })
          )
        )
      : '';
  }
  // The quiet line under a sentence, with the rest beside it.
  function under(text, rest) {
    return add(el('div', undefined, 'ws-line2'), text ? info(text) : '', rest || '');
  }
  function grade(g) {
    return g ? el('span', word('js_gr_' + g), 'rs-state ws-gr ' + g) : '';
  }
  // A text for one has a form of its own.
  function many(key, v, values) {
    return word(Number(v) === 1 && S.text[key + '_1'] !== undefined ? key + '_1' : key, values || { n: n(v) });
  }
  var busy = {};
  // A second press while the first is on its way does nothing.
  function change(action, data, done) {
    if (busy[action]) return Promise.resolve(true);
    busy[action] = true;
    return ask(action, data).then(function (a) {
      busy[action] = false;
      if (a.error) {
        say(a.error, 'bad');
        return false;
      }
      if (done) done(a);
      return true;
    });
  }
  function bars(values, name) {
    var W = 108,
      H = 26,
      max = Math.max.apply(null, values.concat([1])),
      w = W / values.length,
      s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    s.setAttribute('class', 'ws-bars');
    s.setAttribute('role', 'img');
    s.setAttribute('aria-label', name);
    values.forEach(function (v, i) {
      var r = document.createElementNS('http://www.w3.org/2000/svg', 'rect'),
        h = v ? Math.max(2, (v / max) * (H - 2)) : 1;
      r.setAttribute('x', i * w + 0.5);
      r.setAttribute('y', H - h);
      r.setAttribute('width', Math.max(1, w - 1.2));
      r.setAttribute('height', h);
      if (!v) r.setAttribute('class', 'zero');
      s.append(r);
    });
    return s;
  }
  function table(heads, rows) {
    var h = el('tr'),
      b = el('tbody');
    heads.forEach(function (x) {
      var th = el('th', word(x[0]), x[1] ? 'num' : '');
      th.scope = 'col';
      h.append(th);
    });
    rows.forEach(function (r) {
      var tr = el('tr');
      r.forEach(function (v, i) {
        var td = el('td', typeof v === 'string' ? v : undefined, heads[i][1] ? 'num' : '');
        if (typeof v === 'string') td.title = v;
        else td.append(v);
        tr.append(td);
      });
      b.append(tr);
    });
    var box = add(el('div', undefined, 'rs-scroll rs-stick'), add(el('table'), add(el('thead'), h), b));
    box.tabIndex = 0;
    return box;
  }

  // ---- tabs ----
  var opened = {};
  function show(next, filter, keep) {
    var v = VIEWS[next];
    if (v) {
      tab = v[0];
      view[tab] = v[1];
    } else tab = TABS.indexOf(next) < 0 ? 'now' : next;
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== tab;
    });
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === tab) {
        a.setAttribute('aria-current', 'page');
        a.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      } else a.removeAttribute('aria-current');
    });
    $('bar').hidden = tab === 'settings';
    $('span').hidden = tab === 'security' || (tab === 'errors' && !S.may.errors && view.errors === 'errors');
    var here = v ? (next === 'alerts' || next === 'mails' ? 'settings' : next) : tab;
    if (!keep && location.hash !== '#' + here) {
      try {
        history.pushState(null, '', location.pathname + location.search + '#' + here);
      } catch (e) {
        /* the address stays */
      }
    }
    if (tab === 'errors') {
      $('verrors').hidden = view.errors !== 'errors';
      $('vlost').hidden = view.errors !== 'lost';
      $('wherebox').hidden = view.errors !== 'errors' || !S.may.errors;
      pick($('view'), view.errors);
    }
    if (tab === 'settings') {
      ['mails', 'watching', 'key'].forEach(function (x) {
        $('v' + x).hidden = x !== view.settings;
      });
      pick($('sview'), view.settings);
    }
    ({
      now: now,
      visitors: function () {
        visitors(filter);
      },
      errors: function () {
        if (view.errors === 'lost') lost(filter);
        else errors(filter);
      },
      security: function () {
        security(filter);
      },
      settings: function () {
        if (view.settings === 'mails') alerts();
        if (view.settings === 'key') kept();
        if (filter === 'address') {
          $('addressfold').open = true;
          $('s-address').scrollIntoView({ block: 'center' });
          $('s-address').focus();
        }
      },
    })[tab]();
    opened[tab] = true;
  }
  function pick(box, value) {
    box.childNodes.forEach(function (b) {
      b.setAttribute('aria-pressed', String(b.dataset.v === value));
    });
  }
  function views(box, options) {
    fill(
      box,
      options.map(function (o) {
        var b = el('button', word(o[1]));
        b.type = 'button';
        b.dataset.v = o[0];
        b.addEventListener('click', function () {
          say('');
          show(o[2]);
        });
        return b;
      })
    );
  }
  views($('view'), [
    ['errors', 'js_view_errors', 'errors'],
    ['lost', 'js_view_lost', 'lost'],
  ]);
  views($('sview'), [
    ['mails', 'js_view_mails', 'mails'],
    ['watching', 'js_view_watching', 'watching'],
    ['key', 'js_view_key', 'key'],
  ]);
  function go(next, filter) {
    if (next === 'orders' || next === 'setting') {
      if (S.places[next]) location.href = S.places[next];
      return;
    }
    say('');
    show(next, filter);
    if (!filter || filter === 'look' || filter === 'often') window.scrollTo(0, 0);
  }
  root.querySelectorAll('[data-tab]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      say('');
      show(a.dataset.tab);
    });
  });
  var fresh2 = button(
    word('js_refresh'),
    function () {
      say('');
      show(view[tab] || tab, undefined, true);
    },
    'bare',
    'fa-refresh'
  );
  $('asof').after(fresh2);
  // A number of 24 hours opens the list of 24 hours.
  function setSpan(d) {
    span = d;
    $('span').childNodes.forEach(function (x, i) {
      x.setAttribute('aria-pressed', String([1, 7, 30][i] === d));
    });
  }
  function lastDay(next) {
    setSpan(1);
    go(next);
  }
  seg(
    $('span'),
    [1, 7, 30].map(function (d) {
      return [d, word('js_days_' + d)];
    }),
    span,
    function (d) {
      span = d;
      try {
        localStorage.setItem('wgws-days', String(d));
      } catch (e) {
        /* not remembered */
      }
      show(view[tab] || tab, undefined, true);
    }
  );

  // ---- now ----
  var pics = {
    broken: 'fa-chain-broken',
    slow: 'fa-hourglass-half',
    lost: 'fa-map-signs',
    open: 'fa-map-signs',
    orders: 'fa-shopping-cart',
    flood: 'fa-android',
    disk: 'fa-hdd-o',
    errors: 'fa-bug',
    fatal: 'fa-bug',
    display: 'fa-eye',
    nolog: 'fa-bug',
    mail: 'fa-envelope-o',
    proxy: 'fa-random',
    session: 'fa-user-secret',
    signin: 'fa-key',
    admins: 'fa-users',
    picture: 'fa-picture-o',
    files: 'fa-file-code-o',
    database: 'fa-database',
    code: 'fa-puzzle-piece',
    requests: 'fa-crosshairs',
    settings: 'fa-sliders',
  };
  function now() {
    if (!opened.now) {
      fill($('hero'), K.bones(2));
      fill($('tiles'), K.bones(4, 'tall'));
      fill($('line'), K.bones(1, 'chart'));
    }
    get('now', {}, function (a) {
      hero(a);
      others(a.others);
      if (a.learning && S.may.people) learn();
    });
    get('line', { days: span }, line);
  }
  function hero(a) {
    var GRADES = ['urgent', 'important', 'minor', ''],
      sorted = a.items.slice().sort(function (x, y) {
        return GRADES.indexOf(x.grade) - GRADES.indexOf(y.grade) || a.items.indexOf(x) - a.items.indexOf(y);
      }),
      bad = a.items.filter(function (x) {
        return x.grade === 'urgent';
      }).length,
      warn = a.items.filter(function (x) {
        return x.grade === 'important' || x.grade === 'minor';
      }).length,
      state,
      kind,
      title,
      text;
    if (!a.on) {
      kind = 'warn';
      state = 'later';
      title = word('js_off');
      text = word('js_off_text');
    } else if (bad) {
      kind = state = 'bad';
      title = bad === 1 ? word('js_wrong_1') : word('js_wrong', { n: bad });
    } else if (warn) {
      kind = 'warn';
      state = 'check';
      title = warn === 1 ? word('js_better_1') : word('js_better', { n: warn });
    } else if (a.fresh) {
      kind = 'info';
      state = 'later';
      title = word('js_fresh');
      text = word('js_fresh_text');
    } else {
      kind = state = 'good';
      title = word('js_fine');
    }
    var head = add(
      el('div', undefined, 'ws-answer ' + kind),
      icon({ bad: 'fa-exclamation', warn: 'fa-info', info: 'fa-clock-o', good: 'fa-check' }[kind]),
      add(
        el('div', undefined, 'ws-says2'),
        add(
          el('div', undefined, 'ws-headline'),
          el('h2', title),
          el(
            'span',
            word('js_st_' + (state === 'bad' ? 'urgent' : state)),
            'rs-state ws-st ' + (state === 'bad' ? 'urgent' : state)
          )
        ),
        el(
          'p',
          [bad && warn ? word(warn === 1 ? 'js_and_better_1' : 'js_and_better', { n: warn }) : '', text]
            .filter(Boolean)
            .join(' '),
          'quiet'
        ),
        basis(a)
      )
    );
    var rows = sorted.map(heroItem);
    fill(
      $('hero'),
      [head].concat(
        rows.length ? itemList(rows) : [],
        a.learning ? [add(el('p', undefined, 'ws-learn'), mark('info', word('js_learning', { n: n(a.seen) })))] : []
      )
    );
    if (a.quiet)
      $('hero').append(
        add(el('p', undefined, 'ws-learn'), mark('info', word('js_quiet_until', { date: when(a.quiet) })))
      );
    if (a.muted.length)
      $('hero').append(
        add.apply(
          null,
          [el('details', undefined, 'ws-mutes'), el('summary', word('js_muted_n', { n: a.muted.length }))].concat(
            a.muted.map(function (m) {
              return add(
                el('div', undefined, 'ws-muted'),
                icon('fa-bell-slash-o'),
                el(
                  'span',
                  word('js_i_' + m.id) +
                    ', ' +
                    (m.until
                      ? word('js_until', { date: when(m.until) })
                      : word(m.grow ? 'js_until_grow' : 'js_until_never')) +
                    '.'
                ),
                S.canChange
                  ? button(
                      word('js_unmute'),
                      function () {
                        change('mute', { topic: m.id, how: 'off' }, now);
                      },
                      'bare'
                    )
                  : ''
              );
            })
          )
        )
      );
    drawBasis(a);
    var tiles = [
      tile(
        word('js_tile_requests'),
        n(a.requests),
        a.requests ? word('js_tile_requests_note', { people: n(a.people), avg: time(a.avg) }) : word('js_nothing'),
        function () {
          who = 'person';
          lastDay('visitors');
        }
      ),
    ];
    if (a.errors !== null)
      tiles.push(
        tile(
          word('js_tile_faults'),
          n(a.errors),
          word('js_tile_faults_note', { n: n(a.fatal) }),
          function () {
            level = '';
            fresh = false;
            where = '';
            lastDay('errors');
          },
          undefined,
          a.fatal ? 'warn' : ''
        )
      );
    tiles.push(
      tile(word('js_tile_lost'), n(a.lost), word('js_tile_lost_note'), function () {
        often = false;
        lastDay('lost');
      })
    );
    if (a.signs !== null)
      tiles.push(
        tile(
          word('js_tile_signs'),
          n(a.signs),
          word('js_tile_signs_note'),
          function () {
            go('security', 'look');
          },
          undefined,
          a.signs
        )
      );
    fill($('tiles'), tiles);
  }
  // One thing: what it is, how bad, one button. The rest on opening.
  function heroItem(x, i) {
    var sign = x.id.indexOf('sign_') === 0,
      values = {},
      first = Number(x.numbers[0]),
      title = many('js_h_' + x.id, first, values),
      sub = '',
      goText;
    x.numbers.forEach(function (v, k) {
      values[k] = typeof v === 'number' ? n(v) : x.id === 'fatal' || (x.id === 'proxy' && k) ? when(v) : v;
    });
    title = many('js_h_' + x.id, first, values);
    if (sign) {
      sub =
        first > 1
          ? word('js_noticed_n', { n: n(first), date: when(x.when) })
          : word('js_noticed', { date: when(x.when) });
      goText = word('js_g_sign');
      if (x.files) {
        if (x.files.total) title = many('js_h_' + x.files.kind, x.files.total);
        goText = x.files.total ? many('js_g_files', x.files.total) : word('js_g_files_0');
      }
    } else {
      sub = [
        many('js_s_' + x.id, first, values),
        x.since ? word(x.back ? 'js_since_back' : 'js_since', { date: when(x.since) }) : '',
      ]
        .filter(Boolean)
        .join(' ');
      goText = many('js_g_' + x.id, first, values);
    }
    var what = x.what || '',
      told =
        what.indexOf('page:') === 0
          ? word('js_most_on', { page: pageWord(what.slice(5)) })
          : what.indexOf('path:') === 0
            ? what.length > 5
              ? word('js_most_asked', { path: what.slice(5) })
              : ''
            : what,
      extra = S.text['js_d_' + x.id] && !sign ? word('js_d_' + x.id, values) : '',
      go1 =
        (x.tab === 'orders' || x.tab === 'setting') && !S.places[x.tab]
          ? ''
          : button(
              goText,
              function () {
                if (x.filter === 'often') setSpan(Math.max(7, span));
                go(x.tab === 'settings' ? (x.filter === 'address' ? 'watching' : 'mails') : x.tab, x.filter);
              },
              i === 0 && x.grade === 'urgent' ? 'main' : ''
            ),
      acts = add(
        el('div', undefined, 'rs-acts'),
        go1,
        x.level === 'could' ? '' : K.fixit({ text: title, detail: sub }),
        x.mute && S.canChange ? mute(x) : ''
      );
    acts.dataset.fix = x.id;
    return add(
      el('li', undefined, x.level === 'could' ? 'could' : x.grade),
      icon(pics[sign ? x.id.slice(5) : x.id] || 'fa-info'),
      add(
        el('div', undefined, 'w'),
        add(
          el('div', undefined, 'ws-title'),
          el('b', title),
          grade(x.grade),
          x.level === 'could' ? could([extra, word('js_could_' + x.id)].filter(Boolean).join(' ')) : ''
        ),
        under(sub, more([told, x.level === 'could' ? '' : extra, x.before ? before(x.before) : '']))
      ),
      acts
    );
  }
  function before(b) {
    return add(
      el('div', undefined, 'ws-before'),
      el('p', word('js_just_before', { date: when(b.split('|')[0]), text: b.slice(17) })),
      could(word('js_could_before'))
    );
  }
  // What the answer rests on, in a few words. The list is behind the sign.
  function basis(a) {
    var c = a.checks,
      text = [
        many('js_basis', c.done.length),
        c.could.length ? word('js_basis_could', { n: c.could.length }) : '',
        c.later.length ? word('js_basis_later', { n: c.later.length }) : '',
      ]
        .filter(Boolean)
        .join(', ');
    if (!a.on || !c.done.length) return '';
    var b = el('button', text, 'ws-basis');
    b.type = 'button';
    b.addEventListener('click', function () {
      $('count-now').open = true;
      $('count-now').scrollIntoView({ block: 'start' });
      $('count-now').querySelector('summary').focus({ preventScroll: true });
    });
    return b;
  }
  function drawBasis(a) {
    var names = function (list) {
        return list
          .map(function (x) {
            return x === 'files' && a.checks.files
              ? word('js_ck_files_at', { date: when(a.checks.files) })
              : x === 'orders' && a.checks.could.indexOf('orders') >= 0
                ? word('js_ck_orders_few')
                : word('js_ck_' + x);
          })
          .join(', ');
      },
      row = function (key, text) {
        return text ? add(el('li'), el('b', word(key) + ' '), text) : null;
      };
    fill(
      $('basis'),
      [
        a.on ? row('js_count_done', names(a.checks.done)) : null,
        a.on ? row('js_count_could', names(a.checks.could)) : null,
        a.on ? row('js_count_later', names(a.checks.later)) : null,
        a.checked ? row('js_count_last', when(a.checked)) : null,
      ].filter(Boolean)
    );
  }
  var allItems = false;
  // A store with many things at once shows the first ones, the rest with a press.
  function itemList(rows) {
    var ul = add.apply(null, [el('ul', undefined, 'rs-saved')].concat(allItems ? rows : rows.slice(0, 5)));
    if (allItems || rows.length <= 5) return [ul];
    var box = add(
      el('div', undefined, 'ws-moreitems'),
      button(word('js_more_items', { n: rows.length - 5 }), function () {
        allItems = true;
        var first = rows[5];
        ul.append.apply(ul, rows.slice(5));
        box.remove();
        var b = first.querySelector('button');
        if (b) b.focus();
      })
    );
    return [ul, box];
  }
  function mute(x) {
    var d = el('details', undefined, 'ws-mute'),
      s = add(el('summary', undefined, 'btn2 bare'), el('span', word('js_mute'))),
      box = el('div', undefined, 'rs-pop');
    [['week', 'js_mute_week']]
      .concat(typeof x.numbers[0] === 'number' ? [['grow', 'js_mute_grow']] : [], [['always', 'js_mute_always']])
      .forEach(function (o) {
        box.append(
          button(
            word(o[1]),
            function () {
              change(
                'mute',
                { topic: x.id, how: o[0], number: typeof x.numbers[0] === 'number' ? x.numbers[0] : 0 },
                now
              );
            },
            'bare'
          )
        );
      });
    d.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        d.open = false;
        s.focus();
      }
    });
    document.addEventListener('click', function (e) {
      if (!d.contains(e.target)) d.open = false;
    });
    s.setAttribute('aria-label', word('js_mute') + ', ' + word('js_i_' + x.id));
    return add(d, s, box);
  }
  var learning = false;
  function learn() {
    if (learning) return;
    learning = true;
    (function next() {
      ask('step').then(function (a) {
        var p = root.querySelector('.ws-learn .rs-mark');
        if (a.error) {
          learning = false;
          return;
        }
        if (p) p.lastChild.textContent = word('js_learning', { n: n(a.seen) });
        if (a.learned) {
          learning = false;
          if (tab === 'now') get('now', {}, hero);
          return;
        }
        if (document.hidden) {
          learning = false;
          return;
        }
        next();
      });
    })();
  }
  function goneList(rows) {
    return rows
      .filter(function (x) {
        return !x.active;
      })
      .map(function (x) {
        return x.name;
      });
  }
  function goneNames(rows) {
    var g = goneList(rows);
    return g.length < 2 ? g.join('') : g.slice(0, -1).join(', ') + ' ' + word('js_and') + ' ' + g[g.length - 1];
  }
  function partText(rows) {
    return word(goneList(rows).length === 1 ? 'js_part_of' : 'js_parts_of', { names: goneNames(rows) });
  }
  function others(rows) {
    var gone = goneNames(rows),
      out = [],
      hidden = false;
    try {
      hidden = localStorage.getItem('wgws-parts') === gone;
    } catch (e) {
      hidden = false;
    }
    rows
      .filter(function (x) {
        return x.active;
      })
      .forEach(function (x) {
        var acts = el('div', undefined, 'rs-acts');
        if (S.canChange)
          acts.append(
            button(
              word('js_takeover'),
              function () {
                change('takeover', {}, function () {
                  say(word('js_saved'));
                  now();
                });
              },
              ''
            )
          );
        out.push(
          add(
            el('section', undefined, 'rs-card ws-other'),
            icon('fa-exchange'),
            el('p', word('js_active', { name: x.name })),
            acts
          )
        );
      });
    if (gone && !hidden)
      out.push(
        add(
          el('div', undefined, 'ws-parts'),
          el('span', partText(rows), 'quiet'),
          button(
            word('js_hide'),
            function () {
              try {
                localStorage.setItem('wgws-parts', gone);
              } catch (e) {
                /* not remembered */
              }
              others(rows);
            },
            'bare'
          )
        )
      );
    fill($('others'), out);
  }

  // ---- the event line ----
  var LANES = ['errors', 'slow', 'signins', 'extensions', 'files', 'alerts'],
    off = {},
    data = null,
    chosen = null,
    most = 8;
  try {
    JSON.parse(localStorage.getItem('wgws-lanes') || '[]').forEach(function (l) {
      if (LANES.indexOf(l) >= 0) off[l] = true;
    });
  } catch (e) {
    off = {};
  }
  var lanepic = {
    errors: 'fa-bug',
    slow: 'fa-hourglass-half',
    signins: 'fa-sign-in',
    extensions: 'fa-puzzle-piece',
    files: 'fa-file-code-o',
    alerts: 'fa-bell',
  };
  function lanes() {
    return LANES.filter(function (l) {
      return S.may.people || l === 'slow' || l === 'alerts' || (l === 'errors' && S.may.errors);
    }).filter(function (l) {
      return S.may.errors || l !== 'errors';
    });
  }
  function line(a) {
    data = a;
    chosen = null;
    most = 8;
    var step = span === 1 ? 3600000 : span === 7 ? 21600000 : 86400000,
      count = span === 1 ? 24 : span === 7 ? 28 : 30,
      from = utc(a.from);
    data.step = step;
    data.count = count;
    data.start = from;
    a.items.forEach(function (x) {
      x.bin = Math.max(0, Math.min(count - 1, Math.floor((utc(x.t) - from) / step)));
    });
    fill($('linenote'), [
      add(el('span', undefined, 'ws-key'), el('i', undefined, 'bad'), word('js_line_bad')),
      a.more ? ' ' + word('js_line_more') : '',
    ]);
    draw();
    happened();
  }
  function bintext(i) {
    var s = data.start + i * data.step;
    return span === 30 ? day(s) : day(s) + ', ' + word('js_to', { from: clock(s), to: clock(s + data.step) });
  }
  function draw() {
    var box = el('div', undefined, 'ws-line'),
      tip = el('div', undefined, 'rs-tip'),
      dots = [];
    tip.hidden = true;
    var marks = [];
    if (span === 1) for (var h = 0; h < 24; h += 4) marks.push([h / 24, clock(data.start + h * 3600000)]);
    else if (span === 7) for (var d = 0; d < 7; d++) marks.push([d / 7, day(data.start + d * 86400000)]);
    else for (var e = 0; e < 30; e += 5) marks.push([e / 30, day(data.start + e * 86400000)]);
    lanes().forEach(function (l) {
      var items = data.items.filter(function (x) {
          return x.lane === l;
        }),
        total = items.reduce(function (s, x) {
          return s + x.n;
        }, 0),
        b = el('button', undefined, 'ws-lane'),
        track = el('div', undefined, 'ws-track');
      b.type = 'button';
      b.setAttribute('aria-pressed', String(!off[l]));
      b.title = word('js_lane_' + l);
      add(
        b,
        icon(lanepic[l]),
        el('span', word(S.text['js_lane_' + l + '_short'] === undefined ? 'js_lane_' + l : 'js_lane_' + l + '_short')),
        el('b', n(total))
      );
      b.addEventListener('click', function () {
        if (off[l]) delete off[l];
        else off[l] = true;
        try {
          localStorage.setItem('wgws-lanes', JSON.stringify(Object.keys(off)));
        } catch (x) {
          /* not remembered */
        }
        if (chosen && chosen.lane === l) chosen = null;
        draw();
        happened();
      });
      marks.forEach(function (m) {
        var i = el('i');
        i.style.left = m[0] * 100 + '%';
        track.append(i);
      });
      if (!off[l]) {
        var bins = {},
          max = 1;
        items.forEach(function (x) {
          var y = (bins[x.bin] = bins[x.bin] || { n: 0, bad: false, items: [] });
          y.n += x.n;
          y.bad = y.bad || x.bad;
          y.items.push(x);
          max = Math.max(max, y.n);
        });
        Object.keys(bins)
          .map(Number)
          .sort(function (x, y) {
            return x - y;
          })
          .forEach(function (i) {
            var y = bins[i],
              dot = el('button', undefined, 'ws-dot' + (y.bad ? ' bad' : '')),
              r = 9 + Math.round(Math.sqrt(y.n / max) * 9);
            dot.type = 'button';
            dot.tabIndex = -1;
            dot.style.left = ((i + 0.5) / data.count) * 100 + '%';
            dot.style.width = dot.style.height = r + 'px';
            dot.dataset.bin = i;
            dot.dataset.lane = l;
            dot.setAttribute(
              'aria-label',
              word('js_lane_' + l) + ', ' + bintext(i) + ', ' + n(y.n) + '. ' + short(y.items[0])
            );
            dot.setAttribute('aria-pressed', String(!!chosen && chosen.lane === l && chosen.bin === i));
            var open = function () {
              fill(tip, [
                el('b', word('js_lane_' + l) + ', ' + n(y.n)),
                el('span', bintext(i)),
                el('span', short(y.items[0])),
              ]);
              tip.hidden = false;
              var bx = box.getBoundingClientRect(),
                dx = dot.getBoundingClientRect();
              tip.style.left =
                Math.max(
                  0,
                  Math.min(bx.width - tip.offsetWidth, dx.left - bx.left + dx.width / 2 - tip.offsetWidth / 2)
                ) + 'px';
              tip.style.top = dx.top - bx.top - tip.offsetHeight - 8 + 'px';
            };
            dot.addEventListener('pointerenter', open);
            dot.addEventListener('focus', open);
            dot.addEventListener('pointerleave', function () {
              tip.hidden = true;
            });
            dot.addEventListener('blur', function () {
              tip.hidden = true;
            });
            dot.addEventListener('click', function () {
              chosen = chosen && chosen.lane === l && chosen.bin === i ? null : { lane: l, bin: i };
              most = 8;
              box.querySelectorAll('.ws-dot').forEach(function (o) {
                o.setAttribute('aria-pressed', String(!!chosen && o === dot));
              });
              happened();
            });
            dots.push(dot);
            track.append(dot);
          });
      }
      add(box, add(el('div', undefined, 'ws-row'), b, track));
    });
    var axis = el('div', undefined, 'ws-axis');
    marks.forEach(function (m) {
      var s = el('span', m[1]);
      s.style.left = m[0] * 100 + '%';
      axis.append(s);
    });
    add(box, axis, tip);
    if (dots.length) dots[0].tabIndex = 0;
    box.addEventListener('keydown', function (e) {
      var at = dots.indexOf(document.activeElement);
      if (at < 0 || ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].indexOf(e.key) < 0) return;
      e.preventDefault();
      var d = dots[at],
        next = null;
      if (e.key === 'Home') next = dots[0];
      else if (e.key === 'End') next = dots[dots.length - 1];
      else if (e.key === 'ArrowLeft') next = dots[at - 1];
      else if (e.key === 'ArrowRight') next = dots[at + 1];
      else {
        var order = lanes(),
          l = order.indexOf(d.dataset.lane),
          s = e.key === 'ArrowUp' ? -1 : 1;
        for (var k = l + s; k >= 0 && k < order.length && !next; k += s) {
          var in2 = dots.filter(function (x) {
            return x.dataset.lane === order[k];
          });
          if (in2.length)
            next = in2.reduce(function (p, x) {
              return Math.abs(x.dataset.bin - d.dataset.bin) < Math.abs(p.dataset.bin - d.dataset.bin) ? x : p;
            });
        }
      }
      if (next) {
        dots.forEach(function (x) {
          x.tabIndex = x === next ? 0 : -1;
        });
        next.focus();
      }
    });
    fill($('line'), [box, el('p', dots.length ? word('js_line_help') : '', 'sr-only')]);
  }
  // Each line opens the list it belongs to.
  var LEADS = {
    errors: ['errors', undefined],
    slow: ['visitors', 'pages'],
    signins: ['security', 'all:sessions'],
    extensions: ['security', 'all:actions'],
    files: ['security', 'all:files'],
  };
  function short(x) {
    var t = x.brief || x.text;
    return t.length > 120 ? t.slice(0, 120) + '…' : t;
  }
  function what(x, text) {
    var to = LEADS[x.lane];
    if (!to) return el('span', text, 'what');
    var b = el('button', text, 'what ws-lead');
    b.type = 'button';
    b.addEventListener('click', function () {
      if (x.lane === 'errors') {
        level = '';
        fresh = false;
        where = '';
      }
      go(to[0], to[1]);
    });
    return b;
  }
  // The same thing on the same day is one line.
  function sameDay(items) {
    var have = {},
      out = [];
    items.forEach(function (x) {
      var key = x.t.slice(0, 10) + x.lane + (x.lane === 'errors' || x.lane === 'slow' ? '' : x.brief);
      if (!have[key]) out.push((have[key] = []));
      have[key].push(x);
    });
    return out;
  }
  function eventText(g) {
    var x = g[0],
      sum = g.reduce(function (m, y) {
        return m + y.n;
      }, 0),
      fatal = 0;
    if (x.lane === 'errors') {
      g.forEach(function (y) {
        fatal += Number((/, ([\d,]+) important$/.exec(y.brief) || [0, '0'])[1].replace(/,/g, ''));
      });
      return many('js_e_errors', sum) + (fatal ? ', ' + word('js_e_errors_bad', { n: n(fatal) }) : '');
    }
    if (x.lane === 'slow' && g.length > 1) return word('js_e_slow_n', { n: g.length });
    return sum > 1 ? word('js_and_times', { what: short(x), n: n(sum) }) : short(x);
  }
  function eventLine(g) {
    var full = g.map(function (y) {
      return y.text;
    });
    return add(
      el(
        'li',
        undefined,
        g.some(function (y) {
          return y.bad;
        })
          ? 'bad'
          : ''
      ),
      icon(lanepic[g[0].lane]),
      el('span', g.length > 1 ? K.when(g[0].t.slice(0, 10)) : when(g[0].t), 'when'),
      add(
        el('div', undefined, 'ws-event'),
        what(g[0], eventText(g)),
        g.length > 1 || full[0].replace(/\.$/, '') !== short(g[0])
          ? more([
              add.apply(
                null,
                [el('ul')].concat(
                  g.slice(0, 50).map(function (y) {
                    return add(el('li'), el('span', when(y.t), 'when'), ' ', el('span', y.text));
                  })
                )
              ),
            ])
          : ''
      )
    );
  }
  function happened() {
    var rows = data.items.filter(function (x) {
        return (
          !off[x.lane] && lanes().indexOf(x.lane) >= 0 && (!chosen || (x.lane === chosen.lane && x.bin === chosen.bin))
        );
      }),
      head = add(
        el('div', undefined, 'ws-happened'),
        el('h3', chosen ? word('js_lane_' + chosen.lane) + ', ' + bintext(chosen.bin) : word('js_line_latest'))
      );
    if (chosen)
      head.append(
        button(
          word('js_line_all'),
          function () {
            chosen = null;
            most = 8;
            draw();
            happened();
          },
          'bare'
        )
      );
    if (!rows.length) {
      fill($('happened'), [empty(word('js_line_none'), word('js_line_none_text'), 'fa-clock-o')]);
      return;
    }
    var groups = sameDay(rows),
      ul = add.apply(null, [el('ul', undefined, 'ws-events')].concat(groups.slice(0, most).map(eventLine)));
    fill(
      $('happened'),
      [head, ul].concat(
        groups.length > most
          ? [
              add(
                el('div', undefined, 'rs-acts ls-more'),
                button(word('js_more'), function () {
                  most += 30;
                  happened();
                })
              ),
            ]
          : []
      )
    );
  }

  // ---- visitors and bots ----
  var who = 'person',
    botkind = '',
    V = null,
    R = null;
  function visitors(filter) {
    if (!V) {
      fill($('who'), K.bones(4, 'tall'));
      fill($('chart'), K.bones(1, 'chart'));
      fill($('areas'), K.bones(4));
    }
    if (filter === 'bot') {
      botkind = '';
      who = 'bot';
    }
    get('visitors', { days: span }, function (a) {
      V = a;
      drawVisitors();
      if (R) advice();
      if (filter) (filter === 'pages' ? $('pagecard') : $('bots').parentNode).scrollIntoView({ block: 'start' });
    });
    get('robots', {}, function (a) {
      R = a;
      robots();
    });
  }
  // How many people, how many bots, and which bot costs the most.
  function whoHero() {
    var bots = ['search', 'ai', 'bot'].reduce(function (s, k) {
        return s + V.now[k].n;
      }, 0),
      people = V.now.person.n,
      most = V.bots.slice().sort(function (a, b) {
        return b.ms - a.ms;
      })[0],
      days = word('js_days_' + span),
      some = people + bots > 0,
      cost = most && most.ms > 0;
    fill($('whohero'), [
      add(
        el('div', undefined, 'ws-answer ' + (some ? 'good' : 'info')),
        icon(some ? 'fa-users' : 'fa-clock-o'),
        add(
          el('div', undefined, 'ws-says2'),
          el('h2', some ? word('js_v_answer', { people: n(people), bots: n(bots) }) : word('js_nothing')),
          el(
            'p',
            some
              ? cost
                ? word('js_v_cost', { name: most.name, time: time(most.ms), days: days })
                : word('js_v_nocost', { days: days })
              : word('js_nothing_text'),
            'quiet'
          )
        ),
        cost
          ? add(
              el('div', undefined, 'rs-acts'),
              button(word('js_v_bots'), function () {
                botkind = '';
                drawVisitors();
                $('bots').parentNode.scrollIntoView({ block: 'start' });
              })
            )
          : ''
      ),
    ]);
  }
  function drawVisitors() {
    $('sincenote').hidden = !V.since;
    $('sincenote').textContent = V.since ? word('js_day_since', { date: day(utc(V.since)) }) + '.' : '';
    whoHero();
    var kinds = ['person', 'search', 'ai', 'bot'];
    fill(
      $('who'),
      kinds.map(function (k) {
        return tile(
          word('js_kind_' + k),
          n(V.now[k].n),
          word('js_before', { was: n(V.was[k].n), days: word('js_days_' + span) }),
          function () {
            who = k;
            if (k !== 'person') botkind = k;
            drawVisitors();
            var t = $('who').children[kinds.indexOf(k)];
            if (t) t.focus();
          },
          who === k
        );
      })
    );
    $('charttitle').textContent = word('js_requests_by', {
      who: word('js_kind_' + who)
        .toLowerCase()
        .replace(/^ai /, 'AI '),
    });
    var total = V.points.reduce(function (s, p) {
      return s + p.person + p.search + p.ai + p.bot;
    }, 0);
    if (!total || !V.now[who].n)
      fill($('chart'), [empty(word('js_nothing'), word('js_nothing_text'), 'fa-line-chart')]);
    else
      K.timeChart(
        $('chart'),
        V.points.map(function (p) {
          return { label: p.t.length > 10 ? p.t.slice(11) : day(utc(p.t)), full: p.t, value: p[who], text: n(p[who]) };
        }),
        false,
        $('charttitle').textContent
      );
    var side = who === 'person' ? 'person' : 'bot',
      areas = V.areas
        .filter(function (x) {
          return x[side];
        })
        .sort(function (x, y) {
          return y[side + 'ms'] - x[side + 'ms'];
        })
        .slice(0, 9);
    if (areas.length)
      K.barList(
        $('areas'),
        areas.map(function (x) {
          return {
            label: word('js_area_' + x.area),
            value: x[side + 'ms'],
            text: time(x[side + 'ms']) + ', ' + requests(x[side]),
          };
        })
      );
    else fill($('areas'), [empty(word('js_nothing'), '', 'fa-bar-chart')]);
    seg(
      $('botkinds'),
      [
        ['', word('js_all_bots')],
        ['search', word('js_kind_search')],
        ['ai', word('js_kind_ai')],
        ['bot', word('js_kind_bot')],
      ],
      botkind,
      function (k) {
        botkind = k;
        bots();
      }
    );
    bots();
    fill($('pages'), [
      V.pages.length
        ? table(
            [
              ['js_column_page'],
              ['js_column_n', 1],
              ['js_column_ms', 1],
              ['js_column_top', 1],
              ['js_column_broken', 1],
            ],
            V.pages.map(function (p) {
              return [
                pageName(p.page),
                n(p.n),
                el('span', time(p.ms), p.ms >= S.slow ? 'ws-slow' : ''),
                time(p.top),
                el('span', n(p.broken), Number(p.broken) ? 'ws-slow' : ''),
              ];
            })
          )
        : empty(word('js_nothing'), '', 'fa-file-o'),
    ]);
  }
  // Pages by a name people know, with the route behind it.
  var PAGES = {
    'common/home': 'js_area_home',
    'product/product': 'js_area_product',
    'product/category': 'js_area_category',
    'product/search': 'js_area_search',
    'checkout/cart': 'js_page_cart',
    'checkout/checkout': 'js_page_checkout',
    'error/not_found': 'js_area_lost',
    'information/information': 'js_area_info',
    'information/contact': 'js_page_contact',
    'account/login': 'js_page_login',
    'account/register': 'js_page_register',
  };
  function pageWord(route) {
    return PAGES[route] ? word(PAGES[route]) : route === 'other' ? word('js_route_other') : route;
  }
  function pageName(route) {
    if (route === 'other') return word('js_route_other');
    if (!PAGES[route]) return route;
    var s = el('span', word(PAGES[route]));
    s.title = route;
    return s;
  }
  function named(b) {
    return (
      /^[A-Za-z][A-Za-z0-9_-]{1,39}$/.test(b.name) &&
      !/^(curl|wget|python-requests|python-urllib|aiohttp|go-http-client|java|okhttp|libwww-perl|node-fetch|axios|scrapy|headlesschrome|sqlmap|nikto|masscan|zgrab)$/i.test(
        b.name
      )
    );
  }
  function chosenAway(b) {
    return Object.keys(V.choices).some(function (x) {
      return x.toLowerCase() === b.name.toLowerCase();
    });
  }
  var botmore = 8;
  function bots() {
    var have = {};
    V.bots.forEach(function (b) {
      have[b.name.toLowerCase()] = true;
    });
    var rows = V.bots
      .concat(
        Object.keys(V.choices)
          .filter(function (x) {
            return !have[x.toLowerCase()];
          })
          .map(function (x) {
            return { name: x, kind: V.choiceKinds[x] || 'bot', n: 0, ms: 0, lost: 0, areas: [] };
          })
      )
      .filter(function (b) {
        return !botkind || b.kind === botkind;
      });
    list(
      $('bots'),
      rows.slice(0, botmore).map(function (b) {
        var d = el(b.areas.length > 1 ? 'details' : 'div', undefined, 'w'),
          first = add(
            el(b.areas.length > 1 ? 'summary' : 'div'),
            el('b', b.name),
            ' ',
            el(
              'span',
              word('js_one_' + b.kind),
              'rs-state ' + (b.kind === 'search' ? 'good' : b.kind === 'ai' ? '' : 'quietly')
            ),
            info(
              (b.areas.length
                ? word('js_costs', { area: word('js_area_' + b.areas[0].area), time: time(b.areas[0].ms) })
                : '') +
                (V.asked && chosenAway(b)
                  ? (b.areas.length ? '. ' : '') +
                    word(b.since ? 'js_still' : 'js_kept_away', { date: day(utc(V.asked)), n: n(b.since || 0) })
                  : '')
            )
          );
        d.append(first);
        if (b.areas.length > 1) {
          var in2 = el('div', undefined, 'ws-in');
          K.barList(
            in2,
            b.areas.map(function (x) {
              return { label: word('js_area_' + x.area), value: x.ms, text: time(x.ms) + ', ' + requests(x.n) };
            })
          );
          d.append(in2);
        }
        var acts = el('div', undefined, 'ws-choice');
        if (!named(b)) acts.append(el('span', word('js_not_named'), 'quiet'));
        else {
          var s = el('div', undefined, 'rs-seg'),
            away = chosenAway(b);
          s.setAttribute('role', 'group');
          s.setAttribute('aria-label', b.name);
          seg(
            s,
            [
              ['allow', word('js_allow')],
              ['away', word('js_away')],
            ],
            away ? 'away' : 'allow',
            function (c) {
              choose(b, c);
            }
          );
          if (!S.canChange)
            s.childNodes.forEach(function (x) {
              x.disabled = true;
            });
          acts.append(s);
        }
        return add(
          el('li', undefined, 'ws-bot'),
          d,
          add(
            el('div', undefined, 'ws-nums'),
            el('b', requests(b.n)),
            info(
              word('js_time_used', { time: time(b.ms) }) + (b.lost ? ', ' + word('js_n_lost', { n: n(b.lost) }) : '')
            )
          ),
          acts
        );
      }),
      empty(word('js_no_bots'), '', 'fa-android')
    );
    if (rows.length > botmore)
      $('bots').append(
        add(
          el('div', undefined, 'rs-acts ls-more'),
          button(word('js_more'), function () {
            botmore += 30;
            bots();
          })
        )
      );
  }
  var pending = null;
  function send(b, c, sure) {
    change('choose', { name: b.name, choice: c, sure: sure }, function (a) {
      V.choices = a.choices;
      R = a.text !== undefined ? Object.assign(R || {}, a) : R;
      robots();
      if (R && R.written) return;
      say(word(c === 'away' ? 'js_away_noted' : 'js_allow_noted'));
      $('message').firstChild.append(
        button(
          word('js_away_show'),
          function () {
            $('robotfold').open = true;
            $('robotcard').scrollIntoView({ block: 'start' });
          },
          'bare'
        )
      );
    }).then(function (ok) {
      if (!ok) bots();
    });
  }
  function choose(b, c) {
    if (c === 'away' && b.kind === 'search') {
      pending = b;
      $('stitle').textContent = word('js_search_title', { name: b.name });
      $('stext').textContent = word('js_search_text', { name: b.name });
      $('syes').textContent = word('js_search_yes');
      $('sdialog').showModal();
      $('scancel').focus();
      return;
    }
    send(b, c, false);
  }
  $('scancel').addEventListener('click', function () {
    $('sdialog').close();
  });
  $('sdialog').addEventListener('close', function () {
    if (pending && this.returnValue !== 'yes') bots();
    pending = null;
    this.returnValue = '';
  });
  $('sdialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      var b = pending;
      $('sdialog').returnValue = 'yes';
      $('sdialog').close('yes');
      if (b) send(b, 'away', true);
    });
  function advice() {
    fill(
      $('advice'),
      ['filter', 'sort', 'search', 'cart'].map(function (id) {
        var b = el('input'),
          areas = id === 'cart' ? ['cart', 'account'] : [id],
          hits = 0,
          ms = 0;
        b.type = 'checkbox';
        b.value = id;
        b.checked = R.addresses.indexOf(id) >= 0;
        b.disabled = !S.canChange;
        (V ? V.areas : []).forEach(function (x) {
          if (areas.indexOf(x.area) >= 0) {
            hits += x.bot;
            ms += x.botms;
          }
        });
        b.addEventListener('change', function () {
          change(
            'advise',
            {
              on: Array.prototype.filter
                .call($('advice').querySelectorAll('input'), function (x) {
                  return x.checked;
                })
                .map(function (x) {
                  return x.value;
                }),
            },
            function (a) {
              R = Object.assign(R, a);
              R.addresses = Array.prototype.filter
                .call($('advice').querySelectorAll('input'), function (x) {
                  return x.checked;
                })
                .map(function (x) {
                  return x.value;
                });
              robots(true);
            }
          );
        });
        return add(
          el('label', undefined, 'tick ws-tick2'),
          b,
          add(
            el('span'),
            el('b', word('js_area_' + id)),
            el('span', hits ? word('js_advice_cost', { n: n(hits), time: time(ms) }) : word('js_advice_none'), 'quiet')
          )
        );
      })
    );
  }
  function robots(keep) {
    if (!R) return;
    if (!keep) advice();
    if (R.text && !R.written && !$('robotfold').dataset.met) {
      $('robotfold').open = true;
      $('robotfold').dataset.met = '1';
    }
    $('robots').textContent = R.text;
    var note = R.written ? word('js_r_same') : R.why ? word('js_r_' + R.why) : word(R.there ? 'js_r_own' : 'js_r_new');
    if (R.stores > 1 && !R.why) note += ' ' + word('js_r_stores', { n: R.stores });
    $('robotnote').textContent = note;
    var acts = [button(word('button_copy'), copy, R.why || R.written ? 'main' : '', 'fa-clipboard')];
    if (S.canChange && !R.why && !R.written)
      acts.push(
        button(
          word('button_write'),
          function () {
            change('writeRobots', { mark: R.mark }, function (a) {
              R = Object.assign(R, a);
              robots(true);
              say(word('js_r_written'));
            }).then(function (ok) {
              if (!ok)
                get('robots', {}, function (a) {
                  R = a;
                  robots();
                });
            });
          },
          'main',
          'fa-pencil'
        )
      );
    if (S.canChange && R.undo)
      acts.push(
        button(
          word('button_undo') + ' (' + when(R.undo) + ')',
          function () {
            change('undoRobots', {}, function (a) {
              R = Object.assign(R, a);
              robots(true);
              say(word('js_r_undone'));
            });
          },
          'bare',
          'fa-undo'
        )
      );
    fill($('robotacts'), acts);
    $('robotfile').hidden = !R.there || !R.file;
    $('robotfile').children[0].textContent = word('js_r_file');
    $('robotfile').children[1].textContent = R.file;
  }
  function copy() {
    copyText($('robots'));
  }

  // ---- errors ----
  var level = '',
    fresh = false,
    shown = 20,
    E = null,
    where = '',
    other = null,
    kindfilter = '';
  var LEVELS = ['fatal', 'minor'];
  function minorOf(l) {
    return l === 'fatal' ? 'fatal' : 'minor';
  }
  function errors(filter) {
    if (!S.may.errors) {
      ['wherebox', 'echarts', 'filecards', 'levels', 'hiddennote'].forEach(function (x) {
        $(x).hidden = true;
      });
      fill($('groups'), [empty(word('js_no_right'), '', 'fa-lock')]);
      return;
    }
    if (!E) {
      fill($('etiles'), K.bones(4, 'tall'));
      fill($('edays'), K.bones(1, 'chart'));
    }
    if (filter !== undefined && filter !== 'all') {
      level = filter === 'fatal' ? 'fatal' : '';
      fresh = false;
      where = '';
      kindfilter = '';
      shown = 20;
    }
    get('errors', { days: span }, function (a) {
      E = a;
      wheres();
      drawErrors();
      files();
      if (a.left) reading(a.left);
      if (filter === 'files') {
        $('filefold').open = true;
        $('filecards').scrollIntoView({ block: 'start' });
      }
    });
  }
  function reading(left) {
    fill($('reading'), [
      add(
        el('div', undefined, 'rs-say'),
        mark('info', word('js_taking', { mb: Math.max(1, Math.round(left / 1048576)) }))
      ),
    ]);
    ask('collect').then(function (a) {
      if (a.error || a.busy || !a.left || tab !== 'errors' || view.errors !== 'errors') {
        fill($('reading'), []);
        if (tab === 'errors' && view.errors === 'errors') errors();
        return;
      }
      reading(a.left);
    });
  }
  function wheres() {
    var opts = [['', word('js_store_log') + ' (' + E.main + ')']].concat(
      E.files
        .filter(function (f) {
          return f.name !== E.main;
        })
        .map(function (f) {
          return ['log:' + f.name, f.name];
        }),
      [['browser', word('js_in_browsers')]]
    );
    K.options($('where'), opts, where);
    where = $('where').value;
    K.syncMenus();
  }
  $('where').addEventListener('change', function () {
    where = this.value;
    level = '';
    fresh = false;
    kindfilter = '';
    shown = 20;
    drawErrors();
  });
  function drawErrors() {
    $('echarts').hidden = $('etiles').hidden = where === 'browser';
    $('span').hidden = where !== '';
    fill($('eacts'), []);
    $('levels').hidden = where === 'browser';
    if (where === 'browser') {
      browserErrors();
      return;
    }
    if (where) {
      other = null;
      fill($('groups'), K.bones(4));
      get('log', { name: where.slice(4) }, function (a) {
        other = a.log;
        var sum = function (l) {
          return other.groups
            .filter(function (g) {
              return !l || g.level === l;
            })
            .reduce(function (s, g) {
              return s + g.n;
            }, 0);
        };
        draw2({
          groups: other.groups,
          sum: { n: sum(''), fatal: sum('fatal'), kinds: other.kinds, fresh: null, was: null },
          slots: Object.keys(other.days).slice(-30),
          points: Object.keys(other.days)
            .slice(-30)
            .map(function (k) {
              return other.days[k];
            }),
          part: other.part,
        });
      });
      return;
    }
    draw2(E.log);
  }
  function draw2(L) {
    var pick = function (l, f) {
      return function () {
        level = l;
        fresh = f;
        kindfilter = '';
        shown = 20;
        draw2(L);
        $('groups').parentNode.scrollIntoView({ block: 'nearest' });
      };
    };
    var inDays = where ? '' : word('js_days_note', { days: word('js_days_' + span) });
    var t = [
      tile(
        word('js_e_all'),
        n(L.sum.n),
        L.sum.was === null
          ? ''
          : inDays + ', ' + word('js_before', { was: n(L.sum.was), days: word('js_days_' + span) }),
        pick('', false),
        !level && !fresh
      ),
      tile(
        word('js_e_fatal'),
        n(L.sum.fatal),
        inDays,
        pick('fatal', false),
        level === 'fatal',
        L.sum.fatal ? 'warn' : ''
      ),
      tile(word('js_e_kinds'), n(L.sum.kinds), inDays, pick('', false)),
    ];
    if (L.sum.fresh !== null)
      t.push(
        tile(
          word('js_e_fresh'),
          L.before ? n(L.sum.fresh) : '–',
          L.before ? word('js_e_since', { date: when(L.before) }) : word('js_e_first'),
          pick('', true),
          fresh
        )
      );
    fill($('etiles'), t);
    fill(
      $('reading'),
      [].concat(
        E.reading || where ? [] : [add(el('div', undefined, 'rs-say'), mark('warn', word('js_not_logging')))],
        L.part ? [add(el('div', undefined, 'rs-say'), mark('info', word(where ? 'js_part_read' : 'js_part_log')))] : []
      )
    );
    if (L.sum.n)
      K.timeChart(
        $('edays'),
        L.slots.map(function (s, i) {
          return {
            label: s.length > 10 ? s.slice(11) + ':00' : day(utc(s)),
            full: s.length > 10 ? s + ':00' : s,
            value: L.points[i],
            text: n(L.points[i]),
          };
        }),
        false,
        word('js_e_all')
      );
    else fill($('edays'), [empty(word(where ? 'js_log_empty' : 'js_empty'), '', 'fa-check')]);
    var kinds = {};
    L.groups.forEach(function (g) {
      kinds[g.kind] = (kinds[g.kind] || 0) + g.n;
    });
    if (L.sum.n)
      K.barList(
        $('ekinds'),
        Object.keys(kinds)
          .sort(function (a, b) {
            return kinds[b] - kinds[a];
          })
          .map(function (k) {
            return { label: word('js_k_' + k), value: kinds[k], text: n(kinds[k]) };
          })
      );
    else fill($('ekinds'), [empty(word('js_no_match'), '', 'fa-check')]);
    $('ekinds')
      .querySelectorAll('li')
      .forEach(function (li, i) {
        var k = Object.keys(kinds).sort(function (a, b) {
            return kinds[b] - kinds[a];
          })[i],
          b = el('button', undefined, 'ws-cover');
        b.type = 'button';
        b.setAttribute('aria-label', word('js_k_' + k) + ', ' + n(kinds[k]));
        b.setAttribute('aria-pressed', String(kindfilter === k));
        b.addEventListener('click', function () {
          kindfilter = kindfilter === k ? '' : k;
          level = '';
          fresh = false;
          shown = 20;
          draw2(L);
        });
        li.append(b);
      });
    seg(
      $('levels'),
      [['', word('js_l_all')]].concat(
        LEVELS.map(function (l) {
          return [l, word('js_l_2_' + l)];
        })
      ),
      level,
      function (l) {
        level = l;
        fresh = false;
        shown = 20;
        draw2(L);
      }
    );
    if (!where && L.sum.n) {
      var a = el('a', undefined, 'btn2 bare');
      a.href = S.csv + '&days=' + span;
      fill($('eacts'), [add(a, icon('fa-download'), el('span', word('button_csv')))]);
    } else fill($('eacts'), []);
    var rows = L.groups.filter(function (g) {
      return (!level || minorOf(g.level) === level) && (!fresh || g.fresh) && (!kindfilter || g.kind === kindfilter);
    });
    list(
      $('groups'),
      rows.slice(0, shown).map(function (g) {
        return fault(g, L);
      }),
      L.sum.n
        ? add(empty(word('js_no_match'), '', 'fa-filter'), button(word('js_clear'), pick('', false)))
        : empty(word(where ? 'js_log_empty' : 'js_empty'), where ? '' : word('js_empty_text'), 'fa-check')
    );
    if (rows.length > shown)
      $('groups').append(
        add(
          el('div', undefined, 'rs-acts ls-more'),
          button(word('js_more'), function () {
            shown += 50;
            draw2(L);
          })
        )
      );
  }
  // Its kind and its place stand beside it, so they are left out of the line.
  function firstLine(g) {
    var t = g.text.split('\n')[0].replace(/<br ?\/?>/g, ' '),
      s = t.replace(/^PHP [A-Za-z ]+:\s+/, '');
    if (g.file) s = s.replace(/ in \S.*? on line \d+\s*$/, '');
    return (s || t).slice(0, 220);
  }
  // An error in the words of an owner. What PHP wrote comes on opening.
  var NAMED = {
    'common/home': 'home',
    'product/product': 'product',
    'product/category': 'category',
    'product/search': 'search',
    'checkout/cart': 'cart',
    'checkout/checkout': 'checkout',
  };
  function sentence(g) {
    var f = g.file || '',
      m = /^(admin|catalog)\/(?:controller|view)\/(.*)$/.exec(f),
      route = m && m[1] === 'catalog' ? m[2].replace(/\.\w+$/, '') : '',
      whose = /^admin\//.test(f) ? 'admin' : 'store',
      who2 = NAMED[route]
        ? NAMED[route]
        : /^account\//.test(route)
          ? 'account'
          : m
            ? 'page_' + whose
            : /^([a-z]:)?[\\/]/i.test(f)
              ? 'out'
              : f
                ? 'part_' + whose
                : 'none',
      t = g.text,
      did = 'other';
    if (g.level === 'fatal')
      did = /Allowed memory/i.test(t)
        ? 'memory'
        : /Maximum execution time/i.test(t)
          ? 'time'
          : /Error No: ?\d|SQLSTATE/i.test(t)
            ? 'db'
            : 'broke';
    else if (g.level === 'warning' || g.level === 'notice') did = g.level;
    else if (g.kind === 'mail' || g.kind === 'payment') did = g.kind + '_note';
    var whole = did === 'db' || did === 'other' || /_note$/.test(did);
    return whole
      ? word('js_d_' + did, { times: times(g.n) })
      : word('js_where', { what: word('js_w_' + who2), did: word('js_d_' + did, { times: times(g.n) }) });
  }
  function fault(g, L) {
    var d = el('details', undefined, 'w'),
      o = g.owner && g.owner[0],
      span2 = g.first === g.last ? when(g.last) : word('js_between', { first: when(g.first), last: when(g.last) });
    var s = add(
      el('summary'),
      g.fresh ? el('span', word('js_new'), 'rs-pill') : '',
      el('span', sentence(g) + '.', 'ls-first'),
      el('span', word('js_last', { date: when(g.last) }), 'quiet ls-path2')
    );
    if (o)
      s.append(
        el(
          'span',
          g.owner[0] === 'modification'
            ? g.owner[1]
              ? word('js_o_modification_name', { name: g.owner[1] })
              : word('js_o_modification')
            : word('js_o_' + g.owner[0], { name: g.owner[1] }),
          'ws-owner'
        )
      );
    add(
      d,
      s,
      el('p', firstLine(g), 'ls-tech'),
      el(
        'p',
        [
          g.file ? word(g.line ? 'js_in_line' : 'js_in', { file: g.file, line: g.line }) : '',
          word('js_technical', { level: word('js_l_' + g.level), kind: word('js_k_' + g.kind) }),
          span2,
        ]
          .filter(Boolean)
          .join(', '),
        'quiet'
      ),
      el('div', g.text, 'ls-text')
    );
    var li = add(
      el('li', undefined, 'ws-fault'),
      grade(g.level === 'fatal' ? 'important' : 'minor'),
      d,
      g.trend && g.trend.length ? bars(g.trend, word('js_e_all') + ' ' + g.trend.join(', ')) : ''
    );
    li.dataset.fix = g.mark || '';
    return li;
  }
  function browserErrors() {
    fill($('reading'), []);
    if (E.browser.length && S.canChange)
      fill($('eacts'), [
        twice(
          word('js_delete_all'),
          word('js_sure'),
          function () {
            change('forgetBrowser', {}, function () {
              errors();
            });
          },
          'fa-trash-o'
        ),
      ]);
    list(
      $('groups'),
      E.browser.map(function (x) {
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            el('b', word('js_d_browser', { times: times(x.n) })),
            info(word('js_last', { date: when(x.last) })),
            more([
              x.text,
              [
                x.file,
                Number(x.line) ? word('js_line_n', { n: x.line }) : '',
                x.page ? word('js_on_page', { page: x.page }) : '',
              ]
                .filter(Boolean)
                .join(', '),
            ])
          )
        );
      }),
      S.settings.browser === '1'
        ? empty(word('js_none_browser'), '', 'fa-check')
        : empty(word('js_browser_off'), word('js_browser_off_text'), 'fa-power-off')
    );
  }
  function files() {
    list(
      $('files'),
      E.files.map(function (f) {
        var acts = el('div', undefined, 'rs-acts');
        if (S.canChange && f.own && f.size)
          acts.append(
            twice(
              word('js_pack'),
              word('js_pack_sure'),
              function () {
                change('pack', { name: f.name }, function () {
                  say(word('js_packed'));
                }).then(function () {
                  errors();
                });
              },
              'fa-archive'
            )
          );
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            el('b', f.name),
            info(when(f.time + ':00') + (f.own ? '' : ', ' + word('js_server')))
          ),
          el('b', size(f.size), 'ls-n'),
          acts
        );
      }),
      empty(word('js_log_empty'), '', 'fa-file-o')
    );
    list(
      $('packed'),
      E.packed.map(function (f) {
        var acts = el('div', undefined, 'rs-acts');
        if (S.canChange) {
          var d = el('a', undefined, 'btn2 bare');
          d.href = S.download + '&name=' + encodeURIComponent(f.name);
          add(d, icon('fa-download'), word('js_download'));
          add(
            acts,
            d,
            twice(
              word('js_delete'),
              word('js_sure'),
              function () {
                change('removePacked', { name: f.name }).then(function () {
                  errors();
                });
              },
              'fa-trash-o'
            )
          );
        }
        return add(
          el('li'),
          add(el('div', undefined, 'w'), el('b', f.name, 'ls-path'), info(when(f.time + ':00') + ', ' + size(f.size))),
          acts
        );
      }),
      empty(word('js_none_packed'), word('js_none_packed_text'), 'fa-archive')
    );
  }

  // ---- lost pages ----
  var path = '';
  var often = false;
  function lost(filter) {
    if (filter === 'often') often = true;
    if (!opened.lost) {
      fill($('lost'), K.bones(4));
      fill($('redirects'), K.bones(3));
      opened.lost = true;
    }
    get('lost', { days: span, often: often }, function (a) {
      seg(
        $('often'),
        [
          [false, word('js_lost_all') + ' (' + n(a.all[0]) + ')'],
          [true, word('js_lost_often') + ' (' + n(a.often[0]) + ')'],
        ],
        often,
        function (o) {
          often = o;
          lost();
        }
      );
      $('often').hidden = !a.all[0];
      $('lostsum').textContent = a.open[0]
        ? word(Number(a.open[0]) === 1 ? 'js_lost_sum_1' : 'js_lost_sum', { n: n(a.open[0]), times: n(a.open[1]) }) +
          (a.open[0] > a.lost.length ? '. ' + word('js_lost_top') : '')
        : '';
      $('redirectsum').textContent = a.sent[0]
        ? word(Number(a.sent[0]) === 1 ? 'js_redirect_sum_1' : 'js_redirect_sum', {
            n: n(a.sent[0]),
            times: n(a.sent[1]),
          })
        : '';
      list(
        $('lost'),
        a.lost.map(function (x, i) {
          var acts = el('div', undefined, 'rs-acts');
          if (S.canChange)
            add(
              acts,
              button(
                word('js_redirect'),
                function () {
                  target(x.path);
                },
                i === 0 ? 'main' : '',
                'fa-share'
              ),
              twice(word('js_delete'), word('js_sure'), function () {
                change('forget', { id: x.id }).then(function () {
                  lost();
                });
              })
            );
          return add(
            el('li'),
            add(
              el('div', undefined, 'w'),
              el('b', x.path, 'ls-path'),
              info(
                (x.host === 'own'
                  ? word('js_from_own') + ', '
                  : x.host
                    ? word('js_from', { host: x.host }) + ', '
                    : '') + when(x.last)
              )
            ),
            el('b', times(x.n), 'ls-n'),
            acts
          );
        }),
        a.all[0]
          ? add(
              empty(word('js_no_match'), '', 'fa-filter'),
              button(word('js_clear'), function () {
                often = false;
                lost();
              })
            )
          : empty(word('js_none_lost'), word('js_none_lost_text'), 'fa-map-signs')
      );
      list(
        $('redirects'),
        a.redirects.map(function (x) {
          var acts = el('div', undefined, 'rs-acts');
          if (S.canChange)
            acts.append(
              twice(
                word('js_delete'),
                word('js_sure'),
                function () {
                  change('removeRedirect', { id: x.id }).then(function (ok) {
                    lost();
                    if (ok)
                      undoable(word('js_redirect_gone'), function () {
                        change('redirect', { path: x.path, target: x.target }, function () {
                          say(word('js_redirect_back'));
                          lost();
                        });
                      });
                  });
                },
                'fa-trash-o'
              )
            );
          return add(
            el('li'),
            add(
              el('div', undefined, 'w'),
              el('b', x.path, 'ls-path'),
              add(el('div', undefined, 'ls-path'), icon('fa-long-arrow-right'), ' ' + x.target),
              info(
                Number(x.n) === 0
                  ? word('js_used_0')
                  : Number(x.n) === 1
                    ? word('js_used_1')
                    : word('js_used', { n: n(x.n) })
              )
            ),
            acts
          );
        }),
        empty(word('js_none_redirects'), word('js_none_redirects_text'), 'fa-share')
      );
    });
  }
  function target(p) {
    path = p;
    $('dtitle').textContent = word('js_redirect_title');
    $('dpath').textContent = p;
    $('dtarget').value = '';
    $('derror').hidden = true;
    fill($('dlike'), K.bones(1));
    $('dialog').showModal();
    $('dtarget').focus();
    ask('like', { path: p }).then(function (a) {
      if (path !== p) return;
      var l = a.like || [];
      fill(
        $('dlike'),
        [l.length ? could(word('js_like')) : info(word('js_no_like'))].concat(
          l.map(function (x) {
            return button(x, function () {
              $('dtarget').value = x;
            });
          })
        )
      );
    });
  }
  // The same, with the answer shown in the dialog. A second press while the first is on its way does nothing.
  function change2(box, action, data, done) {
    if (box.dataset.busy) return;
    box.dataset.busy = '1';
    ask(action, data).then(function (a) {
      delete box.dataset.busy;
      done(a);
    });
  }
  $('dcancel').addEventListener('click', function () {
    $('dialog').close();
  });
  $('dialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      change2($('dialog'), 'redirect', { path: path, target: $('dtarget').value }, function (a) {
        if (a.error) {
          $('derror').textContent = a.error;
          $('derror').hidden = false;
          return;
        }
        $('dialog').close();
        say(word('js_saved'));
        lost();
      });
    });

  // ---- security ----
  var group = '',
    page = 1,
    lookpage = 1;
  function security(filter) {
    var all = String(filter || '').indexOf('all:') === 0 ? filter.slice(4) : '';
    if (filter) {
      group = all;
      page = 1;
      lookpage = 1;
    }
    if (!S.may.people) {
      $('signcard').hidden = true;
      ['setuplist', 'people'].forEach(function (x) {
        $(x).parentNode.hidden = true;
      });
      fill($('look'), [empty(word('js_no_right'), '', 'fa-lock')]);
      return;
    }
    if (!opened.security) {
      fill($('look'), K.bones(4));
      fill($('setuplist'), K.bones(6));
      fill($('people'), K.bones(2));
    }
    get('security', {}, function (a) {
      fill(
        $('guardnote'),
        a.active ? [add(el('div', undefined, 'rs-say'), mark('info', word('js_active', { name: 'Store Guard' })))] : []
      );
      var names = {
        users: 'users',
        sessions: 'sessions',
        files: 'files_chip',
        actions: 'actions',
        requests: 'requests',
        errors: 'dberrors',
      };
      fill(
        $('signgroups'),
        [['', null]]
          .concat(
            Object.keys(a.counts).map(function (k) {
              return [k, a.counts[k]];
            })
          )
          .map(function (x) {
            var b = el('button', undefined, 'ws-chip');
            b.type = 'button';
            b.setAttribute('aria-pressed', String(group === x[0]));
            add(b, el('b', word('js_g_' + (x[0] ? names[x[0]] : 'all'))));
            if (x[1]) b.append(el('span', word('js_g_week', { n: n(x[1].week) })));
            b.addEventListener('click', function () {
              group = x[0];
              page = 1;
              $('signgroups').childNodes.forEach(function (y) {
                y.setAttribute('aria-pressed', String(y === b));
              });
              signs();
            });
            return b;
          })
      );
      setupList(a);
      people(a.people);
      var ex = el('a', undefined, 'btn2 bare');
      ex.href = S.export;
      fill($('export'), [add(ex, icon('fa-download'), el('span', word('button_export')))]);
      fill($('refused'), [
        a.refused.length
          ? table(
              [
                ['js_column_where'],
                ['js_column_page'],
                ['js_column_name'],
                ['js_column_n', 1],
                ['js_column_senders', 1],
                ['js_column_last', 1],
              ],
              a.refused.map(function (r) {
                return [word('js_side_' + r.side), r.route, r.name, n(r.hits), n(r.senders), when(r.last)];
              })
            )
          : empty(word('js_refused_none'), '', 'fa-check'),
      ]);
      $('refusedbox').hidden = !a.refused.length;
      if (!a.learned && !a.active) learn();
    });
    look(all ? '' : filter);
    signs(all);
  }
  function seen(data) {
    change('seen', data, function (a) {
      look();
      signs();
      undoable(a.ids.length === 1 ? word('js_seen_done') : word('js_seen_done_n', { n: n(a.ids.length) }), function () {
        change('seen', { undo: a.ids }, function () {
          say('');
          look();
          signs();
        });
      });
    });
  }
  function look(topic) {
    Promise.all(
      Array.apply(null, Array(lookpage)).map(function (x, i) {
        return new Promise(function (ok) {
          get('signs', { show: 'look', page: i + 1 }, ok, 'look' + i);
        });
      })
    ).then(function (parts) {
      var total = parts[0].total,
        rows = parts.reduce(function (m, p) {
          return m.concat(p.rows);
        }, []);
      fill(
        $('allseen'),
        total > 1 && S.canChange
          ? [
              button(
                word('button_allseen') + ' (' + n(total) + ')',
                function () {
                  seen({ all: true });
                },
                'bare',
                'fa-check'
              ),
            ]
          : []
      );
      list(
        $('look'),
        rows.map(function (x) {
          var acts = el('div', undefined, 'rs-acts'),
            li = el('li', undefined, 'bad' + (topic && x.topic === topic ? ' ws-on' : ''));
          if (S.canChange)
            acts.append(
              button(
                word('js_seen'),
                function () {
                  seen({ id: x.id });
                },
                '',
                'fa-check'
              )
            );
          return add(
            li,
            icon(pics[x.topic] || 'fa-shield'),
            add(
              el('div', undefined, 'w'),
              el('div', x.brief, 'ws-what ws-strong'),
              under(when(x.when) + (x.told ? ', ' + word('js_mailed').toLowerCase() : ''), open1(x, topic))
            ),
            acts
          );
        }),
        empty(word('js_look_none'), word('js_look_none_text'), 'fa-shield')
      );
      if (rows.length < total)
        $('look').append(
          add(
            el('div', undefined, 'rs-acts ls-more'),
            button(word('js_more'), function () {
              lookpage++;
              look(topic);
            })
          )
        );
      var on = topic && $('look').querySelector('.ws-on');
      if (on) on.scrollIntoView({ block: 'nearest' });
    });
  }
  // The whole sentence, where it says more. Asked for from Now, it is open.
  function open1(x, topic) {
    if (x.text.replace(/\.$/, '') === x.brief) return '';
    var d = more([x.text]);
    d.open = !!topic && x.topic === topic;
    return d;
  }
  // The same thing several times is one line, where nobody has to look at it.
  function together(rows) {
    var have = {},
      out = [];
    rows.forEach(function (x) {
      var key = x.alert ? 'id' + x.id : x.kind + x.brief;
      if (!have[key]) out.push((have[key] = []));
      have[key].push(x);
    });
    return out;
  }
  function signLine(g) {
    var x = g[0],
      hits = g.reduce(function (s, y) {
        return s + Math.max(1, y.hits);
      }, 0),
      counted = hits > 1 && !new RegExp('\\b' + hits + '\\b').test(x.brief),
      from = g[g.length - 1].when;
    return add(
      el('li', undefined, x.alert && !x.seen ? 'bad' : ''),
      add(
        el('div', undefined, 'w'),
        el('div', x.brief, 'ws-what'),
        under(
          g.length > 1 ? word('js_between', { first: K.when(from.slice(0, 10)), last: when(x.when) }) : when(x.when),
          g.length > 1
            ? more([
                add.apply(
                  null,
                  [el('ul')].concat(
                    g.map(function (y) {
                      return add(el('li'), el('span', when(y.when), 'when'), ' ', el('span', y.text));
                    })
                  )
                ),
              ])
            : open1(x)
        )
      ),
      g.some(function (y) {
        return y.told;
      })
        ? el('span', word('js_mailed'), 'rs-state good')
        : '',
      counted ? el('b', times(hits), 'ls-n') : ''
    );
  }
  function signs(jump) {
    get('signs', { show: group, page: page }, function (a) {
      list($('signs'), together(a.rows).map(signLine), empty(word('js_signs_none'), '', 'fa-shield'));
      if (a.total > a.size) {
        var acts = el('div', undefined, 'rs-acts ls-more');
        if (page > 1)
          acts.append(
            button(word('js_newer'), function () {
              page--;
              signs(true);
            })
          );
        acts.append(
          el(
            'span',
            word('js_of', {
              from: n((page - 1) * a.size + 1),
              to: n(Math.min(a.total, page * a.size)),
              total: n(a.total),
            }),
            'quiet ws-of'
          )
        );
        if (page * a.size < a.total)
          acts.append(
            button(word('js_older'), function () {
              page++;
              signs(true);
            })
          );
        $('signs').append(acts);
      }
      if (jump) $('signcard').scrollIntoView({ block: 'start' });
    });
  }
  var SETUP = { badinstall: 'urgent', baddisplay: 'important', badlife: 'important' };
  function setupList(a) {
    var rows = a.setup.map(function (x) {
      return [
        x[1],
        word('js_f_' + x[0] + '_' + x[1] + (x[0] === 'code' && Number(x[2]) === 1 ? '_1' : ''), { n: x[2] }),
        x[0],
      ];
    });
    if (a.proxy) rows.push(['could', word('js_f_proxy', { n: a.proxy }), 'proxy']);
    var order = { bad: 0, warn: 1, info: 2, could: 3, good: 4 };
    rows.sort(function (x, y) {
      return order[x[0]] - order[y[0]];
    });
    var fine = rows.filter(function (r) {
      return r[0] === 'good';
    });
    list(
      $('setuplist'),
      rows
        .filter(function (r) {
          return r[0] !== 'good';
        })
        .map(function (r) {
          var b = '';
          if (r[2] === 'display' && r[0] === 'bad' && S.places.setting) {
            b = el('a', word('js_open'), 'btn2 bare');
            b.href = S.places.setting;
          } else if (r[2] === 'proxy')
            b = button(
              word('js_choose'),
              function () {
                go('watching', 'address');
              },
              'bare'
            );
          else if (r[2] === 'code' && S.places.users) {
            b = el('a', word('js_open'), 'btn2 bare');
            b.href = S.places.users;
          }
          return add(
            el('li', undefined, 'ws-fact'),
            r[0] === 'could'
              ? add(el('span', undefined, 'w'), el('div', r[1]), could(word('js_could_' + r[2])))
              : el('span', r[1], 'w'),
            grade(SETUP[r[0] + r[2]] || (r[0] === 'warn' ? 'minor' : '')),
            b
          );
        }),
      el('span')
    );
    if (fine.length)
      $('setuplist').append(
        add(
          el('details', undefined, 'ws-fold'),
          el('summary', word('js_fine_n', { n: fine.length })),
          add.apply(
            null,
            [el('ul', undefined, 'rs-saved')].concat(
              fine.map(function (r) {
                return add(el('li', undefined, 'ws-fact'), add(el('span', undefined, 'w'), mark('info', r[1])));
              })
            )
          )
        )
      );
  }
  function people(rows) {
    list(
      $('people'),
      rows.map(function (p) {
        var name = S.places.users ? el('a', p.name) : el('span', p.name);
        if (S.places.users) name.href = S.places.users + '&filter_username=' + encodeURIComponent(p.name);
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            add(el('b'), name),
            info(
              [
                p.group,
                p.last ? word('js_p_last', { date: when(p.last) }) : word('js_p_never'),
                p.places > 1 ? word('js_p_places', { n: n(p.places) }) : p.places ? word('js_p_places_1') : '',
              ]
                .filter(Boolean)
                .join(', ')
            )
          ),
          p.code ? el('span', word('js_p_code'), 'rs-state') : '',
          p.on ? '' : el('span', word('js_p_off'), 'rs-state quietly')
        );
      }),
      empty('', '')
    );
  }

  // ---- alerts ----
  var modes = Object.assign({}, S.modes);
  function topics() {
    var rows = [];
    ['store', 'guard'].forEach(function (side) {
      rows.push(el('li', word('text_topics_' + side), 'ws-head'));
      Object.keys(S.topics)
        .filter(function (t) {
          return S.topics[t][0] === side;
        })
        .forEach(function (t) {
          var s = el('div', undefined, 'rs-seg');
          s.setAttribute('role', 'group');
          s.setAttribute('aria-label', word('js_t_' + t));
          seg(
            s,
            ['now', 'digest', 'page'].map(function (m) {
              return [m, word('js_m_' + m)];
            }),
            modes[t],
            function (m) {
              modes[t] = m;
              presets();
            }
          );
          s.childNodes.forEach(function (b) {
            b.disabled = !S.canChange;
          });
          rows.push(add(el('li', undefined, 'ws-topic'), icon(pics[t]), el('span', word('js_t_' + t), 'w'), s));
        });
    });
    list($('topics'), rows);
  }
  // Three ready levels, and what was chosen one by one before.
  var PRESETS = ['urgent', 'important', 'daily'];
  function presetOf(name) {
    var m = {},
      on = { urgent: ['urgent'], important: ['urgent', 'important'], daily: ['urgent'] }[name];
    Object.keys(S.topics).forEach(function (t) {
      m[t] = on.indexOf(S.grades[t]) >= 0 ? 'now' : 'digest';
    });
    return { modes: m, digest: name === 'daily' ? 'daily' : '' };
  }
  // What a choice does: in the summary is no email while there is no summary.
  function does(m, digest) {
    return m === 'now' ? 'now' : m === 'digest' && digest ? 'digest' : 'page';
  }
  function chosenPreset() {
    var d = $('digest').value;
    return (
      PRESETS.filter(function (p) {
        var x = presetOf(p);
        return (
          d === x.digest &&
          Object.keys(S.topics).every(function (t) {
            return does(modes[t], d) === does(x.modes[t], x.digest);
          })
        );
      })[0] || 'own'
    );
  }
  var own = null;
  function presets() {
    var now2 = chosenPreset(),
      sum = { now: 0, digest: 0, page: 0 };
    if (now2 === 'own') own = { modes: Object.assign({}, modes), digest: $('digest').value };
    if (own)
      Object.keys(S.topics).forEach(function (t) {
        sum[does(own.modes[t], own.digest)]++;
      });
    fill(
      $('presets'),
      PRESETS.concat(own ? ['own'] : []).map(function (p) {
        var b = el('button', undefined, 'ws-preset');
        b.type = 'button';
        b.dataset.preset = p;
        b.setAttribute('role', 'radio');
        b.setAttribute('aria-checked', String(p === now2));
        b.disabled = !S.canChange;
        add(b, el('b', word('js_pre_' + p)), el('span', word('js_pre_' + p + '_text', sum), 'quiet'));
        b.addEventListener('click', function () {
          var x = p === 'own' ? own : presetOf(p);
          modes = Object.assign({}, x.modes);
          $('digest').value = x.digest;
          dirty.alerts = true;
          digestFields();
          topics();
          presets();
          $('presets')
            .querySelector('[data-preset=' + p + ']')
            .focus();
        });
        return b;
      })
    );
  }
  function alerts() {
    if (!opened.alerts) {
      presets();

      topics();
      fill($('past'), K.bones(3));
      opened.alerts = true;
    }
    get('alerts', {}, function (a) {
      fill(
        $('quietbox'),
        S.canChange
          ? [
              add(
                el('div'),
                button(
                  word(a.quiet ? 'js_quiet_end' : 'js_quiet'),
                  function () {
                    change('quiet', { on: !a.quiet }, alerts);
                  },
                  '',
                  'fa-clock-o'
                ),
                info(a.quiet ? word('js_quiet_until', { date: when(a.quiet) }) : word('js_quiet_help'))
              ),
            ]
          : []
      );
      fill(
        $('mailstate'),
        [].concat(a.problem ? [mark('bad', word('js_mail_problem', { text: a.problem }))] : [], [
          info(
            [
              word('js_sent_today', { n: a.sent, cap: a.cap }),
              a.last ? word('js_last_mail', { date: when(a.last + ':00') }) : '',
              a.next ? word('js_next_digest', { date: when(a.next + ':00') }) : '',
            ]
              .filter(Boolean)
              .join('. ') + '.'
          ),
        ])
      );
      list(
        $('past'),
        a.rows.map(function (x) {
          return add(
            el('li'),
            icon(pics[x.topic] || 'fa-bell'),
            add(
              el('div', undefined, 'w'),
              el('div', x.text, 'ws-what'),
              info(
                when(x.when) +
                  (x.ended ? ', ' + word('js_over', { date: when(x.ended) }) : x.open ? ', ' + word('js_not_over') : '')
              )
            ),
            x.mailed ? el('span', word('js_mailed'), 'rs-state good') : ''
          );
        }),
        empty(word('js_none'), word('js_none_text'), 'fa-bell-o')
      );
    });
  }
  var c = S.settings;
  $('email').value = c.email;
  $('email').placeholder = S.own;
  $('cap').value = c.cap;
  K.options(
    $('digest'),
    [
      ['', word('js_d_off')],
      ['daily', word('js_d_daily')],
      ['weekly', word('js_d_weekly')],
    ],
    c.digest
  );
  K.options(
    $('weekday'),
    [1, 2, 3, 4, 5, 6, 7].map(function (d) {
      return [d, word('js_wd_' + d)];
    }),
    c.weekday
  );
  K.options(
    $('hour'),
    Array.apply(null, Array(24)).map(function (x, i) {
      return [i, ('0' + i).slice(-2) + ':00'];
    }),
    c.hour
  );
  function digestFields() {
    $('when').hidden = !$('digest').value;
    $('digestnote').hidden = !!$('digest').value;
    $('weekdaybox').hidden = $('digest').value !== 'weekly';
  }
  $('digest').addEventListener('change', function () {
    digestFields();
    presets();
  });
  digestFields();
  $('savealerts').addEventListener('click', function () {
    $('emailerror').hidden = true;
    if ($('email').value && !$('email').checkValidity()) {
      $('emailerror').textContent = word('error_email');
      $('emailerror').hidden = false;
      $('email').focus();
      return;
    }
    change(
      'saveAlerts',
      {
        email: $('email').value,
        modes: modes,
        digest: $('digest').value,
        hour: $('hour').value,
        weekday: $('weekday').value,
        cap: $('cap').value,
      },
      function () {
        dirty.alerts = false;
        c.digest = $('digest').value;
        c.email = $('email').value;
        say(word('js_saved'));
        own = null;
        digestFields();
        presets();
        alerts();
      }
    );
  });
  $('test').addEventListener('click', function () {
    change('test', {}, function (a) {
      say(
        a.failed ? word('js_test_failed', { text: a.failed }) : word('js_test_sent', { to: a.to }),
        a.failed ? 'bad' : 'good'
      );
    });
  });

  // ---- settings ----
  var ticks = [
      'status',
      'count',
      'lost',
      'browser',
      'numbers',
      'sessions',
      'actions',
      'files',
      'users',
      'errors',
      'could',
      'tidy',
    ],
    fields = ['address', 'keep', 'size', 'keeplogs'];
  K.options(
    $('s-address'),
    ['auto', 'remote', 'cloudflare', 'fastly', 'forwarded', 'real'].map(function (x) {
      return [x, word('source_' + x)];
    }),
    c.address
  );
  ticks.forEach(function (k) {
    $('s-' + k).checked = c[k] === '1';
  });
  fields.forEach(function (k) {
    $('s-' + k).value = c[k];
  });
  $('here').textContent = S.here;
  $('save').addEventListener('click', function () {
    var d = {};
    ticks.forEach(function (k) {
      d[k] = $('s-' + k).checked;
    });
    fields.forEach(function (k) {
      d[k] = $('s-' + k).value;
    });
    change('save', d, function () {
      dirty.settings = false;
      ticks.forEach(function (k) {
        c[k] = d[k] ? '1' : '0';
      });
      say(word('js_saved'));
      window.scrollTo(0, 0);
    });
  });
  function kept() {
    get('kept', {}, function (a) {
      var rows = [
        ['hour page bot use', 'visitors', 400],
        ['fault', 'errors', 400],
        ['fault_hour', 'errorhours', 92],
        ['lost redirect', 'lost', 400],
        ['browser', 'browser', 180],
        ['event address', 'signs', c.keep],
        ['alert', 'alerts', 400],
        ['file state', 'files', 0],
      ].map(function (x) {
        var s = x[0].split(' ').reduce(
          function (m, t) {
            var y = a.sizes[t] || [0, 0];
            return [m[0] + y[0], m[1] + y[1]];
          },
          [0, 0]
        );
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            el('b', word('js_kept_' + x[1])),
            info(x[2] ? word('js_kept_days', { n: x[2] }) : word('js_kept_now'))
          ),
          el('span', size(s[1]), 'quiet')
        );
      });
      list($('kept'), rows);
      fill(
        $('keptparts'),
        goneList(a.others).length
          ? [info(partText(a.others))].concat(
              S.places.extensions
                ? [
                    (function () {
                      var l = el('a', word('js_extensions'), 'btn2');
                      l.href = S.places.extensions;
                      return l;
                    })(),
                  ]
                : []
            )
          : []
      );
    });
  }
  // Leaving with something not saved asks.
  var dirty = {};
  [
    ['mails', 'alerts'],
    ['watching', 'settings'],
  ].forEach(function (t) {
    $('v' + t[0]).addEventListener('input', function () {
      dirty[t[1]] = true;
    });
  });
  $('topics').addEventListener('click', function (e) {
    if (e.target.closest('button')) dirty.alerts = true;
  });
  window.addEventListener('beforeunload', function (e) {
    if (dirty.alerts || dirty.settings) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
  $('cron').textContent = S.cron;
  function copyText(node) {
    var done = function () {
        say(word('js_copied'));
      },
      pickIt = function () {
        var r = document.createRange(),
          s = getSelection();
        r.selectNodeContents(node);
        s.removeAllRanges();
        s.addRange(r);
        try {
          if (document.execCommand('copy')) done();
        } catch (e) {
          /* it stays selected */
        }
      };
    if (navigator.clipboard && window.isSecureContext)
      navigator.clipboard.writeText(node.textContent).then(done, pickIt);
    else pickIt();
  }
  fill($('cronacts'), [
    button(
      word('button_copy'),
      function () {
        copyText($('cron'));
      },
      '',
      'fa-clipboard'
    ),
    twice(
      word('button_new'),
      word('js_cron_sure'),
      function () {
        change('newCron', {}, function (a) {
          $('cron').textContent = S.cron = a.cron;
          say(word('js_cron_new'));
          window.scrollTo(0, 0);
        });
      },
      'fa-refresh'
    ),
  ]);
  $('wipe').addEventListener('click', function () {
    $('word').value = '';
    $('werror').hidden = true;
    $('wdialog').showModal();
    $('word').focus();
  });
  $('wcancel').addEventListener('click', function () {
    $('wdialog').close();
  });
  $('wdialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      change2($('wdialog'), 'wipe', { word: $('word').value.trim() }, function (a) {
        if (a.error) {
          $('werror').textContent = a.error;
          $('werror').hidden = false;
          $('word').focus();
          return;
        }
        $('wdialog').close();
        E = V = R = null;
        opened = {};
        kept();
        say(word('js_wiped'));
        window.scrollTo(0, 0);
      });
    });
  if (!S.canChange) {
    root
      .querySelectorAll(
        '[data-page=settings] input, [data-page=settings] select, [data-page=settings] textarea, [data-page=settings] button, #wgws-mails input, #wgws-mails select, #wgws-mails button'
      )
      .forEach(function (x) {
        if (!x.dataset.v) x.disabled = true;
      });
    $('cronbox').hidden = $('wipebox').hidden = true;
    say(word('js_read_only'), 'info');
  }
  window.addEventListener('hashchange', function () {
    var t = location.hash.slice(1) || 'now';
    if (VIEWS[t] || TABS.indexOf(t) >= 0) {
      say('');
      show(t, undefined, true);
    }
  });
  show(location.hash.slice(1) || 'now', undefined, true);
});
