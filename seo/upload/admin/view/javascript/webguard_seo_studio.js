// SEO Studio. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wgse-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wgse'),
    K = WebGuardKit(S, root, 'wgse');
  var $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    mark = K.mark,
    empty = K.empty,
    ask = K.ask;
  var LEVEL = { 0: '', 1: 'bad', 2: 'warn', 3: 'info' },
    TABS = ['findings', 'texts', 'addresses', 'pages', 'feeds', 'settings'];
  // Places of older versions, and where they are now.
  var MOVED = { key: 'settings', sitemap: 'pages/sitemap', feed: 'feeds/products', ai: 'feeds/ai' };
  var say = K.say;
  function num(n) {
    return Number(n).toLocaleString();
  }
  function part(key, i) {
    return word(key).split('|')[i] || '';
  }
  function many(key, n, v) {
    var t = word(key, Object.assign({ n: num(n) }, v)).split('|');
    return Number(n) === 1 || t.length < 2 ? t[0] : t[1];
  }
  function size(b) {
    return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : b >= 1024 ? Math.round(b / 1024) + ' KB' : b + ' bytes';
  }
  // OpenCart's admin has a base address. A place on this page needs the whole one, or it leads to the dashboard.
  var place_ = K.href;
  var wiped = false;
  if (S.canChange) wiped = K.wipe($('wipe'));
  else $('wipebox').remove();
  function link(text, href, cls, pic, away) {
    var a = el('a', undefined, 'btn2' + (cls ? ' ' + cls : ''));
    a.href = place_(href);
    if (away) {
      a.target = '_blank';
      a.rel = 'noopener';
    }
    if (pic) a.append(icon(pic));
    a.append(el('span', text));
    return a;
  }
  function list(box, rows, none) {
    fill(box, [rows.length ? add.apply(null, [el('ul', undefined, 'rs-saved')].concat(rows)) : none]);
  }
  // Asks on the button itself. The second press counts half a second after the first, so that a double click is not a yes.
  function twice(text, sure, action, cls, pic) {
    var asked = 0,
      b = button(
        text,
        function () {
          if (asked) {
            if (Date.now() - asked > 500) {
              asked = 0;
              b.disabled = true;
              action();
              setTimeout(function () {
                b.disabled = false;
                b.lastChild.textContent = text;
              }, 4000);
            }
            return;
          }
          asked = Date.now();
          b.lastChild.textContent = sure;
          b.addEventListener(
            'blur',
            function () {
              asked = 0;
              b.lastChild.textContent = text;
            },
            { once: true }
          );
        },
        cls,
        pic
      );
    return b;
  }
  function lasting(name, value) {
    try {
      if (value === undefined) return localStorage.getItem('wgse-' + name);
      localStorage.setItem('wgse-' + name, value);
    } catch (e) {
      return null;
    }
    return null;
  }
  function seg(box, options, value, change) {
    fill(
      box,
      options.map(function (o) {
        var b = el('button', o[1]);
        b.type = 'button';
        b.setAttribute('aria-pressed', String(o[0] === value));
        b.addEventListener('click', function () {
          box.querySelectorAll('button').forEach(function (x) {
            x.setAttribute('aria-pressed', String(x === b));
          });
          change(o[0]);
        });
        return b;
      })
    );
  }
  function progress(bar, share) {
    bar.firstElementChild.style.width = share + '%';
    bar.setAttribute('aria-valuenow', share);
  }
  // A row: sign, words, something at the end.
  function line(kind, title, notes, end) {
    var w = add(el('div', undefined, 'w'), typeof title === 'string' ? el('b', title) : title);
    (notes || []).forEach(function (n) {
      if (n) w.append(typeof n === 'string' ? el('div', n, 'quiet') : n);
    });
    return add(
      el('li', undefined, 'se-line'),
      kind instanceof Node ? kind : kind ? add(el('span', undefined, 'se-mark'), mark(kind, '')) : '',
      w,
      end || ''
    );
  }
  // Small pictures of products. They come after the words.
  var thumbs = {};
  function pic(id) {
    var x = el('span', undefined, 'se-shot');
    x.setAttribute('aria-hidden', 'true');
    x.append(K.picture(thumbs[id] || ''));
    if (thumbs[id] === undefined) x.dataset.pic = id;
    return x;
  }
  function pictured(box) {
    var open = Array.prototype.filter.call(box.querySelectorAll('[data-pic]'), function (x) {
        return !x.closest('details:not([open])');
      }),
      ids = open
        .map(function (x) {
          return Number(x.dataset.pic);
        })
        .filter(function (n, i, l) {
          return thumbs[n] === undefined && l.indexOf(n) === i;
        });
    open.forEach(function (x) {
      var n = x.dataset.pic;
      if (thumbs[n] !== undefined) {
        delete x.dataset.pic;
        fill(x, [K.picture(thumbs[n])]);
      }
    });
    if (!ids.length) return;
    ask('thumbs', { ids: ids.slice(0, 60) }).then(function (a) {
      if (a.error) return;
      ids.slice(0, 60).forEach(function (n) {
        thumbs[n] = a.thumbs[n] || '';
      });
      pictured(box);
    });
  }
  function nouns(code, n) {
    return many('js_n_' + S.checks[code].noun, n);
  }
  // A row that goes away hands the keyboard to the next one.
  function leave(li, back) {
    var next = li.nextElementSibling || li.previousElementSibling,
      had = li.contains(document.activeElement) || document.activeElement === document.body;
    li.remove();
    if (!had) return;
    var to = (next && next.querySelector('a,button')) || back;
    if (to) to.focus({ preventScroll: true });
  }
  function langName(id) {
    return S.languages[id] ? S.languages[id].name : '';
  }
  var manyLangs = Object.keys(S.languages).length > 1,
    manyStores = Object.keys(S.stores).length > 1;
  // Which page a row is about, in words.
  function about(r, withStore) {
    return [
      word('js_type_' + r.type),
      manyLangs && Number(r.lang) ? langName(r.lang) : '',
      withStore && manyStores ? S.stores[r.store] || '' : '',
    ]
      .filter(Boolean)
      .join(', ');
  }
  function editOf(r) {
    return S.edit[r.type] && Number(r.id) ? S.edit[r.type] + '&' + r.type + '_id=' + r.id : '';
  }
  function visitOf(r) {
    var q = {
      product: 'product/product&product_id=',
      category: 'product/category&path=',
      information: 'information/information&information_id=',
      manufacturer: 'product/manufacturer/info&manufacturer_id=',
    }[r.type];
    return r.type === 'home' ? S.base : q ? S.base + 'index.php?route=' + q + r.id : '';
  }
  var G = (window.WGSEO = {
    S: S,
    root: root,
    K: K,
    num: num,
    part: part,
    many: many,
    size: size,
    link: link,
    place: place_,
    list: list,
    twice: twice,
    lasting: lasting,
    seg: seg,
    progress: progress,
    line: line,
    langName: langName,
    manyLangs: manyLangs,
    manyStores: manyStores,
    about: about,
    editOf: editOf,
    visitOf: visitOf,
    LEVEL: LEVEL,
    tabs: {},
    last: null,
    guard: null,
    pic: pic,
    pictured: pictured,
    nouns: nouns,
    leave: leave,
  });

  // What cannot be known for sure: one small badge, its reason on opening.
  function could(reason) {
    return add(
      el('details', undefined, 'wg-could'),
      add(el('summary'), el('span', word('js_could_badge'), 'rs-state')),
      el('p', word('js_why_could') + ' ' + reason, 'quiet')
    );
  }
  G.could = could;
  // A finding as a person would say it.
  function sentence(code, n) {
    return S.text['js_f_' + code] ? many('js_f_' + code, n) : part('js_c_' + code, 0);
  }
  G.sentence = sentence;
  // The answer of the screen, and its one time, beside the button.
  function tell(state, text, time) {
    fill($('answer'), text ? [el('span', word('js_s_' + state), 'wg-state ' + state), el('b', text)] : []);
    $('when').textContent = time ? word('js_checked', { date: time.slice(0, 16) }) : '';
  }
  $('counted').addEventListener('click', function () {
    var t = G.last && G.last.looked ? G.last.types : null,
      list = word('js_counted_text').split('|');
    if (t)
      list.unshift(
        word('js_how_read', {
          product: num(t.product || 0),
          category: num(t.category || 0),
          information: num(t.information || 0),
          manufacturer: num(t.manufacturer || 0),
        })
      );
    fill(
      $('howlist'),
      list.concat(word('js_how_feed')).map(function (x) {
        return el('li', x);
      })
    );
    $('how').showModal();
    $('howname').focus();
    $('how').scrollTop = 0;
  });
  $('howclose').addEventListener('click', function () {
    $('how').close();
  });

  // ---- pages ----
  function go() {
    var at = location.hash.slice(1).split('/');
    if (MOVED[at[0]]) at = MOVED[at[0]].split('/');
    var tab = TABS.indexOf(at[0]) >= 0 ? at[0] : 'findings';
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== tab;
    });
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === tab) {
        a.setAttribute('aria-current', 'page');
        a.parentNode.scrollLeft = Math.max(0, a.offsetLeft - 60);
      } else a.removeAttribute('aria-current');
    });
    if (!S.ready) {
      say(word('js_not_ready'), 'bad');
    }
    $('head').hidden = true;
    $('look').hidden = false;
    if (tab === 'findings') {
      var code = at[1] && S.checks[at[1]] ? at[1] : '';
      $('head').hidden = !!code;
      tell('', '');
      $('all').hidden = !!code;
      $('list').hidden = !code;
      if (code) open(code, at[2] || 'now');
      else overview();
    } else if (tab === 'feeds') {
      var ai = at[1] === 'ai';
      sub('feeds', ai ? 'ai' : 'products', ['products', 'ai']);
      $('head').hidden = ai;
      tell('', '');
      if (ai) G.tabs.ai();
      else overview();
    } else if (tab === 'settings') keyTab();
    else if (G.tabs[tab]) G.tabs[tab](at[1] || '', at[2] || '');
  }
  G.go = go;
  // The parts of one tab.
  function sub(tab, now, names) {
    seg(
      $(tab + '-sub'),
      names.map(function (n) {
        return [n, word('sub_' + n)];
      }),
      now,
      function (n) {
        location.hash = '#' + tab + '/' + n;
      }
    );
    names.forEach(function (n) {
      $('sub-' + n).hidden = n !== now;
    });
  }
  G.sub = sub;
  window.addEventListener('hashchange', function () {
    say('');
    go();
  });
  window.addEventListener('beforeunload', function (e) {
    if (G.guard && G.guard()) {
      e.preventDefault();
      e.returnValue = word('js_leave');
    }
  });

  // ---- looking through the store ----
  var driving = false,
    stopped = false;
  function showRun(text, share) {
    $('run').hidden = !text;
    $('runtext').textContent = text || '';
    progress($('progress'), share || 0);
  }
  $('stop').addEventListener('click', function () {
    stopped = true;
    driving = false;
    $('look').disabled = false;
    showRun('');
    say(word('js_stopped'), 'info');
  });
  function drive(d) {
    driving = true;
    stopped = false;
    $('look').disabled = true;
    var failures = 0;
    (function next(d) {
      ask('step', d).then(function (a) {
        if (stopped) return;
        if (a.error) {
          // A short break of the line is not the end of a look.
          if (a.error === word('js_failed') && ++failures < 4) {
            setTimeout(function () {
              next(d);
            }, 2000);
            return;
          }
          driving = false;
          $('look').disabled = false;
          showRun('');
          say(a.error, 'bad');
          return;
        }
        failures = 0;
        if (a.done) {
          driving = false;
          $('look').disabled = false;
          showRun('');
          G.last = null;
          if (G.guard && G.guard() && location.hash.slice(1, 6) === 'texts') {
            say(word('js_done'));
            return;
          }
          go();
          say(word('js_done'));
          return;
        }
        showRun(
          ['compare', 'address', 'close'].indexOf(a.type) >= 0
            ? word('js_reading_compare')
            : word('js_reading_n', { n: num(a.seen), share: a.share }),
          a.share
        );
        next({ type: a.type, after: a.after, run: a.run });
      });
    })(d);
  }
  G.look = function () {
    if (driving) return;
    say('');
    showRun(word('js_reading'), 0);
    drive({});
  };
  $('look').addEventListener('click', G.look);

  // ---- findings ----
  var area = lasting('area') || 'all',
    level = 0,
    place = 0,
    refocus = '';
  if (['all', 'text', 'address', 'page', 'store'].indexOf(area) < 0) area = 'all';
  function overview(then) {
    if (!G.last) {
      fill($('tiles'), K.bones(4, 'tall'));
      fill($('groups'), K.bones(6));
      fill($('feed'), K.bones(6));
    }
    ask('overview').then(function (a) {
      if (a.error) {
        fill($('tiles'), []);
        fill($('groups'), [empty(a.error, '', 'fa-plug')]);
        fill($('feed'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      G.last = a;
      S.reading = a.reading;
      // The first look begins by itself. One that was broken off goes on.
      var first = !driving && !stopped && !a.again && !a.work && !a.looked && !wiped;
      if (first) G.look();
      draw();
      feed();
      if (!first && !driving && !stopped) {
        if (a.again && !a.work) {
          say(word('js_rules'), 'info');
          showRun(word('js_reading'), 0);
          drive({});
        } else if (a.work) {
          showRun(word('js_reading'), 0);
          drive({ type: a.work.type, after: a.work.after, run: a.work.run });
        }
      }
      if (place) {
        window.scrollTo(0, place);
        place = 0;
      }
      if (then) then();
    });
  }
  G.refresh = overview;
  // Addresses that are not in use are not told as findings.
  function mine(a) {
    return a.findings.filter(function (f) {
      return (
        S.checks[f.code].area !== 'feed' &&
        S.checks[f.code].level < 4 &&
        (a.friendly || S.checks[f.code].area !== 'address')
      );
    });
  }
  function inArea(code) {
    return S.checks[code].area !== 'feed' && (area === 'all' || S.checks[code].area === area);
  }
  // The names of the six lists of SEO Gaps find what took their place.
  var OLD = {
    'same address on more than one page': 'x_same',
    'no search-friendly address': 'x_none',
    'address with spaces, capitals or signs': 'x_bad',
    'address of a page that no longer exists': 'x_gone',
    'no title for search results': 't_none',
    'no description for search results': 'd_none',
    'search-friendly addresses are switched off': 's_friendly',
  };
  function hits(code) {
    var q = $('ffind').value.trim().toLowerCase();
    if (!q) return true;
    if (q.length > 3 && 'seo gaps'.indexOf(q) >= 0)
      return Object.keys(OLD).some(function (k) {
        return OLD[k] === code;
      });
    if (
      q.length > 3 &&
      Object.keys(OLD).some(function (k) {
        return OLD[k] === code && k.indexOf(q) >= 0;
      })
    )
      return true;
    return (
      (word('js_c_' + code) + ' ' + sentence(code, 2) + ' ' + word('js_area_' + S.checks[code].area))
        .toLowerCase()
        .indexOf(q) >= 0
    );
  }
  function notice(a) {
    var box = [];
    if (a.reading)
      box.push(
        add(
          el('div', undefined, 'rs-card se-notice'),
          mark('info', word('js_reading_on')),
          S.canChange
            ? button(word('js_set_writing'), function () {
                setReading(false);
              })
            : ''
        )
      );
    else {
      var double = a.findings.some(function (f) {
        return f.code === 'l_twice';
      });
      if ((a.others.length || double) && lasting('others') !== a.others.join('|') + double)
        box.push(
          add(
            el('div', undefined, 'rs-card se-notice'),
            add(
              el('div', undefined, 'w'),
              double ? mark('warn', word('js_others_found')) : '',
              a.others.length ? G.others(a.others) : '',
              el('p', word('js_others_text'), 'quiet')
            ),
            S.canChange
              ? add(
                  el('div', undefined, 'rs-acts'),
                  button(
                    word('js_keep_writing'),
                    function () {
                      lasting('others', a.others.join('|') + double);
                      notice(a);
                    },
                    'bare'
                  ),
                  button(word('js_set_reading'), function () {
                    setReading(true);
                  })
                )
              : ''
          )
        );
    }
    fill($('notice'), box);
  }
  // The name of another extension says so, and nothing more is known.
  G.others = function (names) {
    return add(el('div'), el('b', word('js_others', { names: names.join(', ') })), ' ', could(word('js_others_why')));
  };
  function setReading(on) {
    $('reading').disabled = true;
    ask('reading', { on: on }).then(function (r) {
      if (r.error) {
        say(r.error, 'bad');
        drawReading();
        return;
      }
      S.reading = r.reading;
      if (G.last) G.last.reading = r.reading;
      go();
      drawReading();
    });
  }
  function drawReading() {
    $('reading').textContent = word(S.reading ? 'js_set_writing' : 'js_set_reading');
    $('reading').disabled = !S.canChange;
  }
  $('reading').addEventListener('click', function () {
    setReading(!S.reading);
  });
  // The one sentence of the page. Home tells the same.
  function answer(a) {
    var b = a.brief;
    tell(
      { bad: 'urgent', look: 'check', fine: 'good', unsure: 'failed' }[b.state] || 'none',
      b.state === 'fine'
        ? word(b.opened ? 'js_answer_fine' : 'js_answer_fine_unopened')
        : b.state === 'none'
          ? word('js_answer_none')
          : b.state === 'unsure'
            ? word('js_answer_unsure')
            : b.pages
              ? many('js_answer', b.of, { n: num(b.pages), of: num(b.of) })
              : word('js_answer_store'),
      a.looked
    );
  }
  function draw() {
    var a = G.last,
      sum = { 1: [0, 0], 2: [0, 0], 3: [0, 0] },
      fresh = 0,
      rows = mine(a);
    notice(a);
    $('areas').parentNode.hidden = !a.looked;
    if (!a.looked) {
      $('tiles').hidden = true;
      $('look').hidden = true;
      $('head').hidden = true;
      tell('', '');
      fill($('groups'), [add(el('section', undefined, 'rs-card'), never('fa-search'))]);
      return;
    }
    $('tiles').hidden = false;
    $('look').hidden = false;
    if (root.querySelector('[data-page=feeds]').hidden) answer(a);
    rows.forEach(function (f) {
      var s = sum[S.checks[f.code].level];
      s[0]++;
      s[1] += f.n;
      fresh += f.fresh;
    });
    function tile(title, value, note, kind, act) {
      var dd = el('dd');
      if (act && value) {
        var b = el('button', num(value), 'se-num ' + kind);
        b.type = 'button';
        b.setAttribute('aria-label', title + ' ' + num(value));
        b.addEventListener('click', act);
        dd.append(b);
      } else dd.textContent = num(value);
      return add(
        el('div', undefined, 'rs-card rs-tile se-tile'),
        el('dt', title),
        dd,
        el('div', note || ' ', 'rs-delta')
      );
    }
    function only(l) {
      return function () {
        level = level === l ? 0 : l;
        area = 'all';
        lasting('area', area);
        $('ffind').value = '';
        draw();
        var h = $('groups').querySelector('h2');
        if (h) {
          h.tabIndex = -1;
          h.focus();
        }
      };
    }
    fill(
      $('tiles'),
      [1, 2, 3]
        .map(function (l) {
          return tile(
            word('js_level_' + l),
            sum[l][0],
            sum[l][0] ? many('js_places', sum[l][1]) : word('js_none_now'),
            LEVEL[l],
            only(l)
          );
        })
        .concat([tile(word('js_tile_new'), fresh, word(a.first ? 'js_first_time' : 'js_since_last'), '', only(-1))])
    );
    seg(
      $('areas'),
      ['all', 'text', 'address', 'page', 'store'].map(function (x) {
        var n = rows.filter(function (f) {
          return x === 'all' || S.checks[f.code].area === x;
        }).length;
        return [x, word('js_area_' + x) + (n ? ' ' + n : '')];
      }),
      area,
      function (x) {
        area = x;
        level = 0;
        lasting('area', x);
        draw();
      }
    );
    groups();
  }
  // Nothing was checked yet: what will be here, and one way on.
  function never(sign) {
    var e = empty(
      word(driving ? 'js_never_wait' : 'js_never'),
      word(driving ? 'js_never_wait_text' : 'js_never_text'),
      sign
    );
    if (!driving)
      e.append(
        add(
          el('div', undefined, 'rs-acts se-more'),
          button(
            word('button_look'),
            function () {
              G.look();
              draw();
            },
            'main',
            'fa-refresh'
          )
        )
      );
    return e;
  }
  G.never = never;
  function liveState(a) {
    var same;
    try {
      same = new URL(S.base, location.href).origin === location.origin;
    } catch (e) {
      same = false;
    }
    if (!same) return [word('js_live_other')];
    if (!a.live.n)
      return [
        word('js_live_never', {
          n: num(
            Object.keys(S.checks).filter(function (c) {
              return S.checks[c].how === 'live';
            }).length
          ),
        }),
        link(word('js_live_open'), '#pages/open', ''),
      ];
    return a.live.failed ? [many('js_live_failed', a.live.failed), link(word('js_show'), '#pages', 'bare')] : null;
  }
  function groups() {
    var a = G.last,
      q = $('ffind').value.trim(),
      all = mine(a),
      filtered = level || q || area !== 'all',
      out = [],
      rows = all.filter(function (f) {
        return (
          inArea(f.code) && hits(f.code) && (!level || (level === -1 ? f.fresh > 0 : S.checks[f.code].level === level))
        );
      }),
      rest = rows;
    rows.sort(function (x, y) {
      return S.checks[x.code].level - S.checks[y.code].level || y.n - x.n;
    });
    var chips = [];
    if (level)
      chips.push([
        word(level === -1 ? 'js_tile_new' : 'js_level_' + level),
        function () {
          level = 0;
        },
      ]);
    if (q)
      chips.push([
        q,
        function () {
          $('ffind').value = '';
        },
      ]);
    if (chips.length)
      out.push(
        add.apply(
          null,
          [el('div', undefined, 'se-chips se-chosen')].concat(
            chips.map(function (c) {
              return chip(c[0], function () {
                c[1]();
                draw();
                $('ffind').focus();
              });
            })
          )
        )
      );
    function ul(list) {
      return add.apply(null, [el('ul', undefined, 'rs-saved')].concat(list));
    }
    // The first five, under the words that say why they are here.
    if (!filtered && rows.length > 6) {
      var first = [],
        was = 0;
      rows.slice(0, 5).forEach(function (f) {
        var l = S.checks[f.code].level;
        if (l !== was) {
          was = l;
          first.push(add(el('li', undefined, 'se-sub'), mark(LEVEL[l], word('js_level_' + l))));
        }
        first.push(row(f));
      });
      var top = add(
        el('section', undefined, 'rs-card se-group'),
        add(el('header'), el('h2', word('js_top'))),
        add(el('div', undefined, 'se-rows'), ul(first))
      );
      top.id = 'wgse-top';
      out.push(top);
      rest = rows.slice(5);
    }
    [1, 2, 3].forEach(function (l) {
      var some = rest.filter(function (f) {
          return S.checks[f.code].level === l;
        }),
        total = rows.filter(function (f) {
          return S.checks[f.code].level === l;
        }).length;
      if (!some.length) return;
      if (filtered || rest === rows) {
        var h = el('h2');
        h.append(mark(LEVEL[l], word('js_level_' + l)));
        var g = add(
          el('section', undefined, 'rs-card se-group'),
          add(el('header'), h, el('span', many('js_found', some.length), 'quiet')),
          add(el('div', undefined, 'se-rows'), ul(some.map(row)))
        );
        g.id = 'wgse-g' + l;
        out.push(g);
        return;
      }
      var d = add(
        el('details', undefined, 'rs-card se-fold se-more-fold'),
        add(
          el('summary'),
          mark(LEVEL[l], word('js_level_' + l)),
          el('span', many(total > some.length ? 'js_more_of' : 'js_found', some.length), 'quiet')
        ),
        add(el('div', undefined, 'se-rows'), ul(some.map(row)))
      );
      d.id = 'wgse-g' + l;
      if (lasting('open' + l) === '1') d.open = true;
      d.addEventListener('toggle', function () {
        lasting('open' + l, d.open ? '1' : '0');
        if (d.open) pictured(d);
      });
      out.push(d);
    });
    if (!rows.length && !(q && maybe_())) {
      var bare = !filtered && a.brief.state === 'none',
        e = bare
          ? empty(word('js_answer_none'), '', 'fa-search')
          : empty(
              word(filtered ? (q || level ? 'js_no_hits' : 'js_area_fine') : 'js_all_fine'),
              filtered ? '' : word('js_all_fine_text'),
              q || level ? 'fa-search' : 'fa-check'
            );
      if (filtered)
        e.append(
          add(
            el('div', undefined, 'rs-acts se-more'),
            button(word('js_clear'), function () {
              level = 0;
              area = 'all';
              lasting('area', area);
              $('ffind').value = '';
              draw();
              $('ffind').focus();
            })
          )
        );
      out.push(add(el('section', undefined, 'rs-card'), e));
    }
    // Useful, and not known for sure. In no sum, never red.
    var maybe = a.findings.filter(function (f) {
      return S.checks[f.code].level === 4 && inArea(f.code) && hits(f.code) && (!level || (level === -1 && f.fresh));
    });
    if (maybe.length) {
      var m = add(
        el('details', undefined, 'rs-card se-fold se-more-fold'),
        add(
          el('summary'),
          icon('fa-question-circle'),
          el('span', word('js_could_badge'), 'rs-state could'),
          el('span', many('js_could_line', maybe.length), 'quiet')
        ),
        add(el('div', undefined, 'se-rows'), ul(maybe.map(row)))
      );
      m.id = 'wgse-maybe';
      m.addEventListener('toggle', function () {
        if (m.open) pictured(m);
      });
      if (filtered && q) m.open = true;
      out.push(m);
    }
    function notice_(text, href) {
      out.push(
        add(el('div', undefined, 'rs-card se-notice se-flush'), mark('info', text), link(word('js_show'), href, ''))
      );
    }
    var f = a.findings.filter(function (x) {
        return S.checks[x.code].area === 'feed';
      }),
      idle = a.friendly
        ? []
        : a.findings.filter(function (x) {
            return S.checks[x.code].area === 'address';
          });
    if (!filtered && idle.length)
      notice_(word('js_idle', { n: many('js_found', idle.length) }), '#addresses/' + idle[0].code);
    if (!filtered && f.length) notice_(many('js_feed_line', f.length), '#feeds/products');
    var missed = a.missed.map(function (m) {
        return add(
          el('li'),
          el('span', (S.checks[m] ? part('js_c_' + m, 0) : word('js_missed_' + m)) + '. ' + word('js_missed_known'))
        );
      }),
      live = area === 'all' || area === 'page' || area === 'store' ? liveState(a) : null;
    if (live && !a.live.n) {
      out.push(add(el('div', undefined, 'rs-card se-notice se-flush'), mark('info', live[0]), live[1] || ''));
      live = null;
    }
    if (live)
      missed.push(
        add.apply(null, [el('li', undefined, 'se-flexli'), el('span', live[0])].concat(live[1] ? [live[1]] : []))
      );
    out.push(fold('failed', 'fa-question-circle', many('js_failed_line', missed.length), missed, missed.length, true));
    out.push(
      fold(
        'hidden',
        'fa-eye-slash',
        many('js_hidden_line', a.hidden.length),
        a.hidden.map(function (x) {
          return add(
            el('li', undefined, 'se-flexli'),
            el('span', part('js_c_' + x.code, 0) + ', ' + nouns(x.code, x.n) + '. ' + reasonOf(x)),
            S.canChange
              ? button(
                  word('js_bring'),
                  function () {
                    ask('hide', { code: x.code, show: 1 }).then(function (r) {
                      if (r.error) say(r.error, 'bad');
                      overview();
                    });
                  },
                  'bare'
                )
              : ''
          );
        }),
        a.hidden.length,
        true
      )
    );
    var fine = a.fine.filter(function (x) {
      return inArea(x.code) && hits(x.code);
    });
    out.push(
      fold(
        'fine',
        'fa-check-circle',
        many('js_fine_line', fine.length),
        fine.map(function (x) {
          return add(el('li'), el('span', part('js_c_' + x.code, 0)));
        }),
        fine.length
      )
    );
    var runs = el('ul', undefined, 'one'),
      rd = add(
        el('details', undefined, 'rs-card se-fold'),
        add(el('summary'), icon('fa-history'), el('span', word('text_runs'))),
        runs
      );
    rd.addEventListener('toggle', function () {
      if (rd.open)
        ask('runs').then(function (r) {
          if (!r.error)
            fill(
              runs,
              r.rows.map(function (x) {
                return el(
                  'li',
                  K.when(x.finished) +
                    '. ' +
                    word('js_runs_line', {
                      pages: num(x.pages),
                      found: num(x.found),
                      fresh: num(x.fresh),
                      gone: num(x.gone),
                    })
                );
              })
            );
        });
    });
    out.push(rd);
    fill($('groups'), out.filter(Boolean));
    pictured($('groups'));
    if (refocus && !$('all').hidden && $('all').offsetParent) {
      var back = $('groups').querySelector('li[data-code="' + refocus + '"] > .rs-acts a');
      refocus = '';
      if (back) back.focus({ preventScroll: true });
    }
  }
  function maybe_() {
    return G.last.findings.some(function (f) {
      return S.checks[f.code].level === 4 && inArea(f.code) && hits(f.code);
    });
  }
  function chip(text, off) {
    var b = button(text, off, 'se-chip');
    b.append(icon('fa-times'));
    b.setAttribute('aria-label', word('js_clear_one', { name: text }));
    return b;
  }
  G.chip = chip;
  function reasonOf(f) {
    return [f.reason ? f.reason + '.' : '', f.until ? word('js_until', { date: f.until }) : '']
      .filter(Boolean)
      .join(' ');
  }
  var fwait;
  $('ffind').addEventListener('input', function () {
    clearTimeout(fwait);
    fwait = setTimeout(function () {
      if (G.last && G.last.looked) groups();
    }, 200);
  });
  function fold(id, pic, text, rows, n, one) {
    if (!n) return null;
    var d = add(
      el('details', undefined, 'rs-card se-fold'),
      add(el('summary'), icon(pic), el('span', text)),
      add.apply(null, [el('ul', undefined, one ? 'one' : '')].concat(rows))
    );
    d.id = 'wgse-' + id;
    return d;
  }
  // Where a finding is put right.
  function placeOf(code) {
    var c = S.checks[code];
    if (code === 's_friendly') return S.settings ? [word('js_o_settings'), S.settings, true] : null;
    if (code === 's_sitemap') return [word('js_to_map'), '#pages/sitemap'];
    if (code === 's_blocked') return null;
    if (['l_product', 'l_share', 'l_data', 'l_main'].indexOf(code) >= 0) return [word('js_to_pages'), '#pages/written'];
    if (code === 'l_desc' || code === 'l_title') return [word('js_sheet'), '#texts/missing'];
    if (c.area === 'address')
      return [word('js_to_addresses'), '#addresses/' + (code === 'r_dead' ? 'redirects' : code)];
    if (c.area === 'text' && code !== 'p_none') return [word('js_sheet'), '#texts/' + code];
    return null;
  }
  function row(f) {
    var c = S.checks[f.code],
      notes = [],
      end = el('div', undefined, 'rs-acts'),
      facts = [],
      shot = '';
    if (f.names && f.names.length)
      facts.push(
        f.names
          .map(function (n) {
            return (
              n[0] ||
              (f.code === 's_friendly' ? S.stores[n[2]] : n[1]) ||
              (c.area === 'store' ? '' : word('js_type_home'))
            );
          })
          .filter(Boolean)
          .filter(function (n, i, l) {
            return l.indexOf(n) === i;
          })
          .join(', ') + (f.n > f.names.length ? word('js_and_more', { n: num(f.n - f.names.length) }) : '')
      );
    // Opened pages are a part of the store. How many they were stands beside what was found on them.
    if (c.area === 'page' && G.last) facts.push(many('js_of_opened', G.last.live.n - G.last.live.failed));
    var how = add(el('details', undefined, 'wg-fold se-detail'), el('summary', word('js_details')));
    if (c.level === 4) how.append(el('p', word('js_why_could') + ' ' + part('js_c_' + f.code, 1)));
    else how.append(el('p', part('js_c_' + f.code, 1)));
    if (f.n === 1 && f.names && f.names[0] && f.names[0][1]) how.append(el('p', word('js_read') + ' ' + f.names[0][1]));
    notes.push(
      add.apply(
        null,
        [el('div', undefined, 'se-only')].concat(
          facts.filter(Boolean).map(function (t) {
            return el('span', t);
          })
        )
      )
    );
    notes.push(how);
    var ids = (f.names || [])
      .filter(function (n) {
        return n[3] === 'product';
      })
      .map(function (n) {
        return n[4];
      })
      .filter(function (n, i, l) {
        return n && l.indexOf(n) === i;
      });
    if (ids.length) shot = add.apply(null, [el('span', undefined, 'se-shots')].concat(ids.map(pic)));
    var n = level === -1 ? f.fresh : f.n,
      href = '#findings/' + f.code + (level === -1 ? '/new' : ''),
      one = n === 1 && f.names && f.names[0] ? { type: f.names[0][3], id: f.names[0][4] } : null,
      to = null;
    function listed(a) {
      a.addEventListener('click', function () {
        place = window.scrollY;
        refocus = f.code;
      });
      return a;
    }
    // One button, and it says what happens.
    if (f.code === 's_friendly' && n === 1 && S.settings) to = [word('js_o_settings'), S.settings];
    else if (one && c.how !== 'live' && c.area === 'text' && editOf(one)) to = [word('js_o_' + one.type), editOf(one)];
    if (to) {
      end.append(link(to[0], to[1], 'se-open', 'fa-external-link', true));
      how.append(listed(link(word('js_list_one'), href, 'bare', 'fa-list')));
    } else {
      var a = link(n === 1 ? word('js_show_one') : word('js_show_n', { what: nouns(f.code, n) }), href, 'se-count');
      a.setAttribute('aria-label', a.textContent + ', ' + sentence(f.code, n));
      end.append(listed(a));
    }
    var fixed = add(el('span', undefined, 'wg-fixed'), K.fixit({ text: sentence(f.code, n), detail: '' }));
    fixed.dataset.finding = f.code;
    end.append(fixed);
    var li = line('', sentence(f.code, n), notes, end);
    if (f.fresh)
      li.querySelector('.w > b').after(' ', el('span', word('js_new_n', { n: num(f.fresh) }), 'rs-state info'));
    li.dataset.code = f.code;
    if (shot) li.insertBefore(shot, end);
    return li;
  }

  // ---- ignoring takes a reason and an end ----
  var ig = null;
  function ignore(code, mark, name, done) {
    ig = { code: code, mark: mark, done: done };
    $('iname').textContent = word('js_ignore_name', { name: name });
    $('ireason').value = '';
    $('iuntil').value = '90';
    $('ierror').hidden = true;
    $('ignore').showModal();
  }
  K.options(
    $('iuntil'),
    [
      ['30', word('js_ignore_30')],
      ['90', word('js_ignore_90')],
      ['ever', word('js_ignore_ever')],
    ],
    '90'
  );
  $('icancel').addEventListener('click', function () {
    $('ignore').close();
  });
  $('ignore')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      ask('hide', { code: ig.code, mark: ig.mark, reason: $('ireason').value, until: $('iuntil').value }).then(
        function (r) {
          if (r.error) {
            $('ierror').textContent = r.error;
            $('ierror').hidden = false;
            return;
          }
          $('ignore').close();
          G.last = null;
          if (ig.done) ig.done();
          else go();
        }
      );
    });

  // ---- the things behind a number ----
  var now = { code: '', what: 'now', page: 0, count: 0 };
  function open(code, what) {
    now = { code: code, what: ['new', 'gone', 'left', 'hidden'].indexOf(what) >= 0 ? what : 'now', page: 0, count: 0 };
    $('lname').textContent = part('js_c_' + code, 0);
    var l = S.checks[code].level;
    fill(
      $('lwhy'),
      l === 4
        ? [could(part('js_c_' + code, 1))]
        : [l ? mark(LEVEL[l], word('js_level_' + l)) : '', el('p', part('js_c_' + code, 1))].filter(Boolean)
    );
    $('lfind').value = '';
    $('loff').checked = false;
    read_();
    $('lback').href = place_(S.checks[code].area === 'feed' ? '#feeds/products' : '#findings');
    $('lback').lastElementChild.textContent = word(S.checks[code].area === 'feed' ? 'sub_products' : 'js_back');
    if (!G.last)
      ask('overview').then(function (a) {
        if (!a.error) {
          G.last = a;
          if (now.code === code) {
            tools();
            read_();
          }
        }
      });
    tools();
    rows();
    $('lname').focus({ preventScroll: true });
    window.scrollTo(0, 0);
  }
  // When it was read, and from where.
  function read_() {
    var a = G.last,
      live = S.checks[now.code].how === 'live',
      at = a ? (live ? (S.checks[now.code].area === 'store' ? a.files : a.live.seen) : a.looked) : '';
    $('lread').textContent = at ? word(live ? 'js_read_pages' : 'js_read_store', { date: at.slice(0, 16) }) : '';
  }
  function tools() {
    var code = now.code,
      all = G.last ? G.last.findings.concat(G.last.fine, G.last.hidden, G.last.quiet) : [],
      f = all.filter(function (x) {
        return x.code === code;
      })[0] || { n: 0, fresh: 0, gone: 0, left: 0, off: 0, hidden: 0 },
      acts = [],
      at = placeOf(code);
    if (at) acts.push(link(at[0], at[1], 'main', at[2] ? 'fa-external-link' : 'fa-arrow-right', at[2]));
    if (
      S.canChange &&
      S.checks[code].level &&
      f.n &&
      !(
        G.last &&
        G.last.hidden.some(function (x) {
          return x.code === code;
        })
      )
    )
      acts.push(
        button(
          word('js_ignore_all'),
          function () {
            ignore(code, '', part('js_c_' + code, 0), function () {
              location.hash = '#findings';
            });
          },
          'bare',
          'fa-eye-slash'
        )
      );
    acts.push(link(word('js_file'), S.urls.csv + '&code=' + code, 'bare', 'fa-download'));
    fill($('lacts'), acts);
    var what = [['now', word('js_now') + ' ' + num(f.n)]];
    [
      ['new', 'fresh'],
      ['gone', 'gone'],
      ['left', 'left'],
      ['hidden', 'hidden'],
    ].forEach(function (x) {
      if (f[x[1]] || now.what === x[0]) what.push([x[0], word('js_' + x[0]) + ' ' + num(f[x[1]])]);
    });
    $('lwhat').hidden = what.length < 2;
    seg($('lwhat'), what, now.what, function (x) {
      now.what = x;
      rows();
    });
    $('loffbox').hidden = !f.off;
    $('lofftext').textContent = word('js_with_off', { n: num(f.off) });
  }
  function rows(more) {
    var me = now;
    me.page = more ? me.page + 1 : 0;
    if (!more) fill($('lrows'), K.bones(5));
    ask('items', { code: me.code, what: me.what, off: $('loff').checked, find: $('lfind').value, page: me.page }).then(
      function (a) {
        if (me !== now) return;
        if (a.error) {
          fill($('lrows'), [empty(a.error, '', 'fa-lock')]);
          return;
        }
        me.count = a.count;
        var made = a.rows.map(thing),
          ul = more ? $('lrows').querySelector('ul') : null,
          old = $('lrows').querySelector('.se-more');
        if (old) old.remove();
        if (ul) {
          add.apply(null, [ul].concat(made));
          if (made[0]) (made[0].querySelector('a,button') || made[0]).focus();
        } else {
          var none = empty(
            word($('lfind').value ? 'js_no_hits' : 'js_nothing_here'),
            '',
            $('lfind').value ? 'fa-search' : 'fa-check'
          );
          if ($('lfind').value)
            none.append(
              add(
                el('div', undefined, 'rs-acts se-more'),
                button(word('js_clear'), function () {
                  $('lfind').value = '';
                  rows();
                })
              )
            );
          list($('lrows'), made, none);
        }
        pictured($('lrows'));
        if ((me.page + 1) * 50 < a.count)
          $('lrows').append(
            add(
              el('div', undefined, 'rs-acts se-more'),
              button(word('js_more'), function () {
                rows(true);
              })
            )
          );
      }
    );
  }
  function thing(r) {
    var c = S.checks[now.code],
      href = editOf(r),
      w,
      end = el('div', undefined, 'rs-acts'),
      li,
      notes = [],
      facts = [],
      name =
        r.name ||
        (r.type === 'store' && now.code === 's_friendly'
          ? S.stores[r.store]
          : r.type === 'home' || r.type === 'store'
            ? word('js_type_' + r.type)
            : r.note || r.ref || '');
    if (href) {
      w = el('a', name, 'se-name');
      w.href = href;
      w.target = '_blank';
      w.rel = 'noopener';
    } else w = el('b', name);
    if (r.type !== 'home' && r.type !== 'store') facts.push(about(r, c.area === 'address'));
    if (r.keyword) facts.push('/' + r.keyword);
    if (Number(r.views)) facts.push(many('js_opened_n', r.views));
    if (r.since) facts.push(word('js_since', { date: r.since.slice(0, 10) }));
    if (r.note && r.note !== name) notes.push(el('div', r.note, 'se-proof'));
    notes.push(
      add.apply(
        null,
        [el('div', undefined, 'se-only quiet')].concat(
          facts.map(function (t) {
            return el('span', t);
          })
        )
      )
    );
    if (now.what === 'hidden') notes.push(reasonOf(r));
    var tags = el('div', undefined, 'se-tags');
    if (Number(r.fresh) && now.what !== 'hidden') tags.append(el('span', word('js_is_new'), 'rs-state info'));
    if (Number(r.off)) tags.append(el('span', word('js_off'), 'rs-state'));
    if (tags.children.length) notes.push(tags);
    if (now.what === 'now' || now.what === 'new')
      end.append(
        again(r, function (state) {
          ask('overview').then(function (o) {
            if (!o.error) {
              G.last = o;
              tools();
            }
          });
          if (state === 'fixed') leave(li, $('lname'));
        })
      );
    if (c.area === 'address' && now.code !== 'x_gone' && now.what !== 'gone')
      end.append(
        link(word('js_to_addresses'), '#addresses/' + (now.code === 'r_dead' ? 'redirects' : now.code), 'bare')
      );
    else if (c.area === 'text' && r.type === 'product' && r.name)
      end.append(link(word('tab_texts'), '#texts/~' + encodeURIComponent(r.name), '', 'fa-pencil'));
    else if (c.area === 'page' && visitOf(r))
      end.append(link(word('js_visit'), visitOf(r), 'bare', 'fa-external-link', true));
    else if (href)
      end.append(
        link(word(S.text['js_o_' + r.type] ? 'js_o_' + r.type : 'js_open'), href, '', 'fa-external-link', true)
      );
    if (S.canChange && c.level && ['now', 'new', 'hidden'].indexOf(now.what) >= 0)
      end.append(
        button(
          word(now.what === 'hidden' ? 'js_bring' : 'js_ignore'),
          function () {
            var after = function () {
              ask('overview').then(function (o) {
                if (!o.error) {
                  G.last = o;
                  tools();
                }
              });
              leave(li, $('lname'));
            };
            if (now.what !== 'hidden') {
              ignore(now.code, r.mark, name, after);
              return;
            }
            ask('hide', { code: now.code, mark: r.mark, show: 1 }).then(function (x) {
              if (x.error) {
                say(x.error, 'bad');
                return;
              }
              after();
            });
          },
          'bare'
        )
      );
    li = line(r.type === 'product' && Number(r.id) ? pic(r.id) : '', w, notes, end);
    return li;
  }
  function again(r, done) {
    return button(
      word('js_again'),
      function (e) {
        var b = e.currentTarget,
          code = now.code;
        b.disabled = true;
        b.lastChild.textContent = word('js_again_now');
        (S.checks[code].how === 'live'
          ? G.recheckLive(code, r)
          : ask('recheck', { code: code, type: r.type, id: r.id, lang: r.lang, mark: r.mark })
        ).then(function (a) {
          b.disabled = false;
          b.lastChild.textContent = word('js_again');
          if (a.error) {
            say(a.error, 'bad');
            return;
          }
          say(
            (r.name ? r.name + '. ' : '') + word('js_again_' + a.state),
            a.state === 'fixed' ? 'good' : a.state === 'still' ? 'warn' : 'info'
          );
          done(a.state);
        });
      },
      'bare',
      'fa-refresh'
    );
  }
  var wait;
  $('lfind').addEventListener('input', function () {
    clearTimeout(wait);
    wait = setTimeout(function () {
      rows();
    }, 300);
  });
  $('loff').addEventListener('change', function () {
    rows();
  });
  $('csv').href = S.urls.csv;

  // ---- product feed ----
  function feed() {
    var a = G.last,
      codes = Object.keys(S.checks).filter(function (c) {
        return S.checks[c].area === 'feed';
      }),
      all = a.types.product || 0;
    if (!a.looked) {
      fill($('ffolds'), []);
      fill($('feed'), [never('fa-shopping-bag')]);
      return;
    }
    if (!all) {
      fill($('ffolds'), []);
      fill($('feed'), [empty(word('js_f_none'), word('js_f_none_text'), 'fa-shopping-bag')]);
      return;
    }
    var by = {};
    a.findings.forEach(function (f) {
      by[f.code] = f;
    });
    var hidden = a.hidden.map(function (f) {
        return f.code;
      }),
      bad = codes.filter(function (c) {
        return by[c];
      }),
      rows = [],
      was = 0;
    bad.sort(function (x, y) {
      return S.checks[x].level - S.checks[y].level || by[y].n - by[x].n;
    });
    bad.forEach(function (c) {
      var f = by[c],
        l = S.checks[c].level,
        go = link(
          f.n === 1 ? word('js_show_one') : word('js_show_n', { what: nouns(c, f.n) }),
          '#findings/' + c,
          'se-count'
        ),
        ids = (f.names || [])
          .map(function (n) {
            return n[4];
          })
          .filter(Boolean);
      go.setAttribute('aria-label', go.textContent + ', ' + sentence(c, f.n));
      go.addEventListener('click', function () {
        place = window.scrollY;
      });
      if (l !== was) {
        was = l;
        rows.push(
          add(
            el('li', undefined, 'se-sub'),
            mark(LEVEL[l], word('js_flevel_' + l)),
            l === 1 ? el('span', word('js_flevel_note'), 'quiet') : ''
          )
        );
      }
      var li = line('', sentence(c, f.n), [part('js_c_' + c, 1)], add(el('div', undefined, 'rs-acts'), go));
      if (ids.length)
        li.insertBefore(add.apply(null, [el('span', undefined, 'se-shots')].concat(ids.map(pic))), li.lastChild);
      rows.push(li);
    });
    if (!root.querySelector('[data-page=feeds]').hidden)
      tell(
        !bad.length ? 'good' : S.checks[bad[0]].level === 1 ? 'urgent' : 'check',
        bad.length ? many('js_feed_line', bad.length) : word('js_f_all_fine'),
        a.looked
      );
    list($('feed'), rows, empty(word('js_f_all_fine'), '', 'fa-check'));
    pictured($('feed'));
    var fine = codes.filter(function (c) {
        return !by[c] && hidden.indexOf(c) < 0;
      }),
      away = codes.filter(function (c) {
        return hidden.indexOf(c) >= 0;
      });
    fill(
      $('ffolds'),
      [
        fold(
          'ffine',
          'fa-check-circle',
          many('js_fine_line', fine.length),
          fine.map(function (c) {
            return el('li', part('js_c_' + c, 0));
          }),
          fine.length
        ),
        fold(
          'fhidden',
          'fa-eye-slash',
          many('js_hidden_line', away.length),
          away.map(function (c) {
            return add(
              el('li', undefined, 'se-flexli'),
              el('span', part('js_c_' + c, 0)),
              S.canChange
                ? button(
                    word('js_bring'),
                    function () {
                      ask('hide', { code: c, show: 1 }).then(function (r) {
                        if (r.error) say(r.error, 'bad');
                        overview();
                      });
                    },
                    'bare'
                  )
                : ''
            );
          }),
          away.length,
          true
        ),
      ].filter(Boolean)
    );
  }

  // ---- settings ----
  function keyTab() {
    drawReading();
    ask('support').then(function (a) {
      if (a.error) return;
      $('kept').textContent = word('js_kept', { size: size(a.size) });
      G.supportText = a.text;
    });
  }
  $('support').addEventListener('click', function () {
    ask('support').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      $('supporttext').value = a.text;
      $('supporttext').parentNode.hidden = false;
      $('supporttext').select();
      try {
        navigator.clipboard.writeText(a.text).then(
          function () {
            say(word('js_copied'));
          },
          function () {
            return 0;
          }
        );
      } catch (e) {
        return;
      }
    });
  });
  drawReading();
  if (!S.canChange) {
    say(word('js_read_only'), 'info');
  }
  // The other parts of the page are there when every script has run.
  setTimeout(go, 0);
});
