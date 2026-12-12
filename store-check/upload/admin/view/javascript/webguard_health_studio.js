// Health Studio. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wghs-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wghs'),
    K = WebGuardKit(S, root, 'wghs');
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
  // Our order of the findings: the color and the sign.
  var EFFECT = {
      stop: ['bad', 'fa-times-circle'],
      cost: ['warn', 'fa-exclamation-triangle'],
      look: ['info', 'fa-info-circle'],
      could: ['could', 'fa-question-circle'],
    },
    EFFECTS = ['stop', 'cost', 'look'],
    TABS = ['findings', 'pictures', 'fix', 'since', 'settings'];
  // OpenCart's admin has a base address. A place on this page needs the whole one, or it leads to the dashboard.
  var place_ = K.href;
  var wiped = false;
  if (S.canChange) wiped = K.wipe($('wipe'));
  else $('wipebox').remove();
  function effect(code) {
    return S.checks[code] ? S.checks[code].effect : 'look';
  }
  function sold(n) {
    return many(last && last.soldpart ? 'js_sold_least' : 'js_sold', n);
  }
  function effectMark(e, text) {
    return add(el('span', undefined, 'rs-mark ' + EFFECT[e][0]), icon(EFFECT[e][1]), text);
  }
  var say = K.say,
    twice = K.twice;
  // What cannot be known for sure: one small badge, its reason on opening.
  function could(reason) {
    return add(
      el('details', undefined, 'wg-could'),
      add(el('summary'), el('span', word('js_could_badge'), 'rs-state')),
      el('p', word('js_why_could') + ' ' + reason, 'quiet')
    );
  }
  // A finding as a person would say it. Who: the product, when its name stands above.
  function sentence(code, n, who) {
    var t = S.text['js_f_' + code] ? word('js_f_' + code).split('|') : [part('js_c_' + code, 0)];
    return (n === 1 || t.length < 2 ? t[0] : t[1].replace('{n}', num(n))).replace(
      '{s}',
      who || many('js_n_product', 1)
    );
  }
  // The answer of the screen, and its one time, beside the button.
  function answer(state, text) {
    fill(
      $('answer'),
      text ? [state ? el('span', word('js_s_' + state), 'wg-state ' + state) : '', el('b', text)].filter(Boolean) : []
    );
  }
  function when(time) {
    $('when').textContent = time ? word('js_checked', { date: time.slice(0, 16) }) : '';
  }
  $('counted').addEventListener('click', function () {
    var run = last && last.run,
      list = word('js_counted_text').split('|');
    if (run) list.unshift(word('js_how_read', { products: num(run.products), pictures: num(run.pictures) }));
    list.push(word('js_how_long'));
    fill(
      $('howlist'),
      list.map(function (t) {
        return el('li', t);
      })
    );
    $('how').showModal();
    $('howname').focus();
    $('how').scrollTop = 0;
  });
  $('howclose').addEventListener('click', function () {
    $('how').close();
  });
  function nouns(code, n) {
    return many('js_n_' + S.checks[code].noun, n);
  }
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
  function keep(name, value) {
    try {
      if (value === undefined) return JSON.parse(sessionStorage.getItem('wghs-' + name));
      sessionStorage.setItem('wghs-' + name, JSON.stringify(value));
    } catch (e) {
      return null;
    }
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
  // A row: sign, words, something at the end.
  function line(kind, title, notes, end) {
    var w = add(el('div', undefined, 'w'), el('b', title));
    notes.forEach(function (n) {
      if (n) w.append(typeof n === 'string' ? el('div', n, 'quiet') : n);
    });
    return add(
      el('li', undefined, 'hs-line'),
      kind ? add(el('span', undefined, 'hs-mark'), EFFECT[kind] ? effectMark(kind, '') : mark(kind, '')) : '',
      w,
      end || ''
    );
  }

  // ---- pages ----
  function go() {
    var at = location.hash.slice(1).split('/'),
      tab = TABS.indexOf(at[0]) >= 0 ? at[0] : 'findings';
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== tab;
    });
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === tab) {
        a.setAttribute('aria-current', 'page');
        a.parentNode.scrollLeft = Math.max(0, a.offsetLeft - 60);
      } else a.removeAttribute('aria-current');
    });
    $('head').hidden = tab === 'fix' || tab === 'settings';
    $('look').hidden = false;
    answer('', '');
    when(last && last.run ? last.run.finished : '');
    if (tab === 'findings') {
      var code = at[1] && S.checks[at[1]] ? at[1] : '';
      $('head').hidden = !!code;
      $('all').hidden = !!code;
      $('list').hidden = !code;
      if (code) open(code, at[2] || 'now');
      else overview();
    }
    if (tab === 'since') since();
    if (tab === 'pictures') pictures();
    if (tab === 'fix') fix();
    if (tab === 'settings') settings();
  }
  var here = location.hash,
    stays = false;
  window.addEventListener('hashchange', function () {
    if (stays) {
      stays = false;
      return;
    }
    if (dirty && !leave()) {
      stays = location.hash !== here;
      location.hash = here;
      return;
    }
    dirty = false;
    here = location.hash;
    say('');
    go();
  });

  // ---- looking at the store ----
  var driving = false,
    stopped = false;
  function showRun(text, share) {
    $('run').hidden = !text;
    $('runtext').textContent = text || '';
    $('progress').firstChild.style.width = (share || 0) + '%';
    $('progress').setAttribute('aria-valuenow', share || 0);
  }
  $('stop').addEventListener('click', function () {
    stopped = true;
    if (making) {
      making = false;
      return;
    }
    ask('stop').then(function () {
      driving = false;
      $('look').disabled = false;
      showRun('');
      var whole = last && last.run;
      last = null;
      if (!dirty) go();
      say(word(whole ? 'js_stopped' : 'js_stopped_first'), 'info');
    });
  });
  function drive(run) {
    driving = true;
    stopped = false;
    $('look').disabled = true;
    var failures = 0;
    (function next() {
      ask('step', { run: run }).then(function (a) {
        if (stopped) return;
        if (a.busy) {
          setTimeout(next, 700);
          return;
        }
        if (a.error) {
          // A short break of the line is not the end of a look.
          if (a.error === word('js_failed') && ++failures < 4) {
            setTimeout(next, 2000);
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
          last = null;
          if (dirty) say(word('js_done_wait'));
          else {
            go();
            if (location.hash.slice(1, 4) !== 'fix') say(word('js_done'));
          }
          return;
        }
        showRun(
          word('js_reading_part', {
            part: word('js_part_' + a.part, { n: num(a.part === 'products' ? a.products : a.pictures) }),
            share: a.share,
          }),
          a.share
        );
        next();
      });
    })();
  }
  function begin() {
    if (driving) return;
    driving = true;
    say('');
    $('look').disabled = true;
    showRun(word('js_reading'), 0);
    ask('start').then(function (a) {
      if (a.error) {
        driving = false;
        $('look').disabled = false;
        showRun('');
        say(a.error, 'bad');
        return;
      }
      drive(a.run);
    });
  }
  $('look').addEventListener('click', begin);

  // ---- findings ----
  var area = lasting('area') || 'all',
    only = '',
    last = null,
    begun = false,
    place = 0,
    refocus = '';
  // A choice that is remembered in this browser.
  function lasting(name, value) {
    try {
      if (value === undefined) return localStorage.getItem('wghs-' + name);
      localStorage.setItem('wghs-' + name, value);
    } catch (e) {
      return null;
    }
  }
  function overview() {
    if (!last) {
      fill($('tiles'), K.bones(4, 'tall'));
      fill($('groups'), K.bones(6));
    }
    ask('overview').then(function (a) {
      if (a.error) {
        fill($('tiles'), []);
        fill($('groups'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      last = a;
      shots = {};
      // The first check begins by itself, as it only reads.
      if (!a.run && !a.work && !a.older && !driving && !begun && !wiped && S.canChange) {
        begun = true;
        begin();
      }
      if (a.work && !driving) {
        showRun(word('js_goes', { share: a.work.share }), a.work.share);
        $('stop').hidden = a.work.how !== 'hand';
        if (a.work.how === 'hand') drive(a.work.run);
      }
      draw();
      if (place) {
        window.scrollTo(0, place);
        place = 0;
      }
    });
  }
  function inArea(code) {
    return area === 'all' || (area === 'safe' ? S.checks[code].security : S.checks[code].area === area);
  }
  // Words of the search. The names of the three older tools find what they did.
  var OLD = { 'store check-up': 'shop', 'store checkup': 'shop', 'catalog check': 'product', 'image check': 'picture' };
  function hits(code) {
    var q = $('ffind').value.trim().toLowerCase();
    if (!q) return true;
    var old = Object.keys(OLD).filter(function (k) {
      return k.indexOf(q) === 0 || q.indexOf(k) === 0;
    })[0];
    if (old && q.length > 4)
      return S.checks[code].area === OLD[old] || (OLD[old] === 'product' && S.checks[code].area === 'category');
    return (
      (word('js_c_' + code) + ' ' + sentence(code, 2) + ' ' + word('js_area_' + S.checks[code].area))
        .toLowerCase()
        .indexOf(q) >= 0
    );
  }
  function draw() {
    var a = last,
      sum = { stop: [0, 0], cost: [0, 0], look: [0, 0] },
      fresh = 0;
    $('areas').parentNode.hidden = !a.run;
    if (!a.run) {
      $('tiles').hidden = true;
      $('looked').textContent = '';
      answer(driving || a.work ? '' : 'none', driving || a.work ? '' : word('js_a_none'));
      fill($('groups'), [add(el('section', undefined, 'rs-card'), never(true))]);
      return;
    }
    $('tiles').hidden = false;
    $('look').hidden = false;
    when(a.run.finished);
    a.findings.forEach(function (f) {
      var s = sum[effect(f.code)];
      s[0]++;
      s[1] += f.n;
      fresh += f.fresh;
    });
    function tile(title, value, note, kind, act) {
      var dd = el('dd');
      if (act && value) {
        var b = el('button', num(value), 'hs-num ' + kind);
        b.type = 'button';
        b.setAttribute('aria-label', title + ' ' + num(value));
        b.addEventListener('click', act);
        dd.append(b);
      } else dd.textContent = num(value);
      return add(
        el('div', undefined, 'rs-card rs-tile hs-tile'),
        el('dt', title),
        dd,
        el('div', note || ' ', 'rs-delta')
      );
    }
    function pick(e) {
      return function () {
        only = only === e ? '' : e;
        area = 'all';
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
      EFFECTS.map(function (e) {
        return tile(
          word('js_e_' + e),
          sum[e][0],
          sum[e][0] ? many('js_things', sum[e][1]) : word('js_none_now'),
          EFFECT[e][0],
          pick(e)
        );
      }).concat([
        tile(word('js_tile_new'), fresh, a.first ? word('js_tile_new_first') : '', '', function () {
          location.hash = '#since';
        }),
      ])
    );
    answerOf(a, sum);
    // Only what changes the answer stays in sight. The rest is behind the sign.
    $('looked').textContent = [
      a.part ? word('js_partial') : '',
      a.stores && a.stores.length ? word('js_other_stores', { names: a.stores.join(', ') }) : '',
    ]
      .filter(Boolean)
      .join(' ');
    seg(
      $('areas'),
      ['all', 'shop', 'product', 'category', 'picture', 'safe'].map(function (x) {
        var n = a.findings.filter(function (f) {
          return x === 'all' || (x === 'safe' ? S.checks[f.code].security : S.checks[f.code].area === x);
        }).length;
        return [x, word('js_area_' + x) + (n ? ' ' + n : '')];
      }),
      area,
      function (x) {
        area = x;
        only = '';
        lasting('area', x);
        drawGroups();
      }
    );
    drawGroups();
  }
  function answerOf(a, sum) {
    var all = sum.stop[0] + sum.cost[0] + sum.look[0],
      text = sum.stop[0]
        ? many('js_a_urgent', sum.stop[0])
        : all
          ? many('js_a_check', all)
          : word('js_a_good', { n: num(a.fine.length) });
    answer(
      sum.stop[0] ? 'urgent' : all ? 'check' : a.failed.length ? 'failed' : 'good',
      a.failed.length ? text + '. ' + many('js_a_some', a.failed.length) : text
    );
  }
  function drawGroups() {
    var a = last,
      q = $('ffind').value.trim(),
      mine = a.findings.filter(function (f) {
        return inArea(f.code) && hits(f.code) && (!only || effect(f.code) === only);
      }),
      out = [],
      rest = mine,
      filtered = only || q || area !== 'all';
    // What is chosen, in words, each to be taken off.
    var chips = [];
    if (only)
      chips.push([
        word('js_e_' + only),
        function () {
          only = '';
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
          [el('div', undefined, 'hs-chips hs-chosen')].concat(
            chips.map(function (c) {
              var b = button(
                c[0],
                function () {
                  c[1]();
                  draw();
                  $('ffind').focus();
                },
                'hs-chip'
              );
              b.append(icon('fa-times'));
              b.setAttribute('aria-label', word('js_clear_one', { name: c[0] }));
              return b;
            })
          )
        )
      );
    function ul(rows) {
      return add.apply(null, [el('ul', undefined, 'rs-saved')].concat(rows));
    }
    // The first five, under the words that say why they are here.
    if (!filtered && mine.length > 6) {
      var rows = [],
        was = '',
        some = new Set();
      mine.slice(0, 5).forEach(function (f) {
        var e = effect(f.code);
        if (e !== was) {
          was = e;
          rows.push(add(el('li', undefined, 'hs-sub'), effectMark(e, word('js_e_' + e))));
        }
        rows.push(row(f));
        some.add(f);
      });
      var top = add(
        el('section', undefined, 'rs-card hs-group'),
        add(el('header'), el('h2', word('js_top'))),
        add(el('div', undefined, 'hs-rows'), ul(rows))
      );
      top.id = 'wghs-top';
      out.push(top);
      rest = mine.filter(function (f) {
        return !some.has(f);
      });
    }
    EFFECTS.forEach(function (e) {
      var rows = rest.filter(function (f) {
          return effect(f.code) === e;
        }),
        all = mine.filter(function (f) {
          return effect(f.code) === e;
        }).length;
      if (!rows.length) return;
      if (filtered || rest === mine) {
        var h = el('h2');
        h.append(effectMark(e, word('js_e_' + e)));
        var g = add(
          el('section', undefined, 'rs-card hs-group'),
          add(el('header'), h, el('span', many('js_found', rows.length), 'quiet')),
          add(el('div', undefined, 'hs-rows'), ul(rows.map(row)))
        );
        g.id = 'wghs-g-' + e;
        out.push(g);
        return;
      }
      var d = add(
        el('details', undefined, 'rs-card hs-fold hs-more-fold'),
        add(
          el('summary'),
          effectMark(e, word('js_e_' + e)),
          el('span', many(all > rows.length ? 'js_more_of' : 'js_found', rows.length), 'quiet')
        ),
        add(el('div', undefined, 'hs-rows'), ul(rows.map(row)))
      );
      d.id = 'wghs-g-' + e;
      if (keep('open' + e)) d.open = true;
      d.addEventListener('toggle', function () {
        keep('open' + e, d.open);
        if (d.open) pictured(d);
      });
      out.push(d);
    });
    var fine = a.fine.filter(function (f) {
      return inArea(f.code) && hits(f.code);
    });
    if (!mine.length) {
      var none = empty(
        word(filtered ? (q || only ? 'js_no_hits' : 'js_area_fine') : 'js_all_fine'),
        q || only ? '' : word('js_all_fine_text', { n: num(fine.length), date: a.run.finished.slice(0, 16) }),
        q || only ? 'fa-search' : 'fa-check'
      );
      if (filtered)
        none.append(
          add(
            el('div', undefined, 'rs-acts hs-more'),
            button(word('js_clear'), function () {
              only = '';
              area = 'all';
              lasting('area', area);
              $('ffind').value = '';
              draw();
              $('ffind').focus();
            })
          )
        );
      out.push(add(el('section', undefined, 'rs-card'), none));
    }
    // What cannot be known for sure stands apart, after all that was counted.
    var maybe = only
      ? []
      : a.could.filter(function (f) {
          return inArea(f.code) && hits(f.code);
        });
    if (maybe.length) {
      var m = add(
        el('details', undefined, 'rs-card hs-fold hs-more-fold hs-maybe'),
        add(
          el('summary'),
          icon('fa-question-circle'),
          el('span', word('js_could_badge'), 'rs-state could'),
          el('span', many('js_could_line', maybe.length), 'quiet')
        ),
        add(el('div', undefined, 'hs-rows'), ul(maybe.map(row)))
      );
      m.id = 'wghs-maybe';
      var seen = keep('opencould');
      m.open = seen === null ? rest === mine : seen;
      m.addEventListener('toggle', function () {
        keep('opencould', m.open);
      });
      out.push(m);
    }
    var failed = a.failed.filter(function (f) {
        return inArea(f.code) && hits(f.code);
      }),
      hidden = a.hidden.filter(function (f) {
        return inArea(f.code);
      });
    out.push(
      fold(
        'failed',
        'fa-question-circle',
        many('js_failed_line', failed.length),
        failed.map(function (f) {
          return add(
            el('li'),
            el('span', part('js_c_' + f.code, 0) + (f.n ? ', ' + word('js_last_known', { n: num(f.n) }) : '') + ' '),
            ['shop', 'categories', 'doubles'].indexOf(S.checks[f.code].part) >= 0 ? again(f.code, '', 'bare') : ''
          );
        }),
        failed.length,
        true
      )
    );
    out.push(
      fold(
        'hidden',
        'fa-eye-slash',
        many('js_hidden_line', hidden.length),
        hidden.map(function (f) {
          return add(
            el('li'),
            el('span', part('js_c_' + f.code, 0) + ', ' + num(f.n) + '. ' + ignoreText(f) + ' '),
            S.canChange
              ? button(
                  word('js_bring'),
                  function () {
                    ask('hide', { code: f.code, show: 1 }).then(function (r) {
                      if (r.error) say(r.error, 'bad');
                      overview();
                    });
                  },
                  'bare'
                )
              : ''
          );
        }),
        hidden.length,
        true
      )
    );
    out.push(
      fold(
        'fine',
        'fa-check-circle',
        many('js_fine_line', fine.length),
        fine.map(function (f) {
          return add(
            el('li'),
            el('b', part('js_c_' + f.code, 0) + '.'),
            ' ' +
              [
                part('js_c_' + f.code, 2),
                // Its own time where it was checked again after the rest.
                f.checked.slice(0, 16) > a.run.finished.slice(0, 16)
                  ? word('js_fine_at', { date: f.checked.slice(0, 16) })
                  : '',
              ]
                .filter(Boolean)
                .join(' ')
          );
        }),
        fine.length
      )
    );
    if (a.left) out.push(el('p', word('js_could_left'), 'quiet hs-closed'));
    if (a.closed) out.push(el('p', many('js_closed_line', a.closed), 'quiet hs-closed'));
    fill($('groups'), out.filter(Boolean));
    pictured($('groups'));
    if (refocus && !$('all').hidden && root.querySelector('[data-page=findings]').offsetParent) {
      var back =
        $('groups').querySelector('li[data-code="' + refocus + '"] > .rs-acts :is(a, button)') ||
        $('groups').querySelector('h2');
      refocus = '';
      if (back) {
        if (back.tagName === 'H2') back.tabIndex = -1;
        back.focus({ preventScroll: true });
      }
    }
  }
  // Nothing was checked yet: what will be here, and one way on.
  function never(act) {
    $('look').hidden = !!act;
    var old = last && last.older,
      key = driving ? 'js_never_wait' : old ? 'js_never_old' : 'js_never',
      e = empty(word(key), word(key + '_text'), 'fa-heartbeat');
    if (act && !driving)
      e.append(
        add(
          el('div', undefined, 'rs-acts hs-more'),
          button(
            word('button_look'),
            function () {
              begin();
              draw();
            },
            'main',
            'fa-refresh'
          )
        )
      );
    return e;
  }
  // Up to three pictures beside a finding about products. They come after the words.
  var shots = {};
  function pictured(box) {
    var open = Array.prototype.filter.call(box.querySelectorAll('.hs-shots[data-code]'), function (x) {
      return !x.closest('details:not([open])');
    });
    open.forEach(function (x) {
      if (shots[x.dataset.code]) drawShots(x);
    });
    var codes = open
      .map(function (x) {
        return x.dataset.code;
      })
      .filter(function (c) {
        return !shots[c];
      });
    if (!codes.length) return;
    ask('thumbs', { codes: codes }).then(function (a) {
      if (a.error) return;
      var got = Object.keys(a.thumbs);
      got.forEach(function (c) {
        shots[c] = a.thumbs[c];
      });
      if (got.length) pictured(box);
    });
  }
  function drawShots(x) {
    var l = shots[x.dataset.code];
    delete x.dataset.code;
    fill(
      x,
      l.map(function (s) {
        var i = K.picture(s[1]);
        i.title = s[2];
        return i;
      })
    );
  }
  function ignoreText(f) {
    return [
      f.reason ? f.reason + '.' : '',
      f.until
        ? word('js_until', { date: f.until })
        : f.change || (f.seen && f.seen !== '')
          ? word('js_until_change')
          : '',
    ]
      .filter(Boolean)
      .join(' ');
  }
  var fwait;
  $('ffind').addEventListener('input', function () {
    clearTimeout(fwait);
    fwait = setTimeout(function () {
      if (last && last.run) drawGroups();
    }, 200);
  });
  function fold(id, pic, text, rows, n, one) {
    if (!n) return null;
    var d = add(
      el('details', undefined, 'rs-card hs-fold'),
      add(el('summary'), icon(pic), el('span', text)),
      add.apply(null, [el('ul', undefined, one ? 'one' : '')].concat(rows))
    );
    d.id = 'wghs-' + id;
    return d;
  }
  // Checks one thing, or one whole check, again and says how it came out.
  function again(code, mark, cls, done) {
    return button(
      word('js_again'),
      function (e) {
        var b = e.currentTarget,
          fixed = 0;
        b.disabled = true;
        refocus = code;
        b.lastChild.textContent = word('js_again_now');
        (function next(after) {
          ask('recheck', { code: code, mark: mark, after: after }).then(function (a) {
            if (a.busy) {
              setTimeout(function () {
                next(after);
              }, 700);
              return;
            }
            if (a.error) {
              b.disabled = false;
              b.lastChild.textContent = word('js_again');
              say(a.error, 'bad');
              return;
            }
            fixed += a.fixed || 0;
            if (!a.done) {
              next(a.after);
              return;
            }
            b.disabled = false;
            b.lastChild.textContent = word('js_again');
            var text =
              a.state === 'fixed' && !driving
                ? word('js_again_fixed')
                : a.state === 'unsure' && !fixed
                  ? word('js_again_unsure')
                  : mark
                    ? word('js_again_still')
                    : fixed
                      ? many('js_again_some', fixed)
                      : word('js_again_still');
            say(
              part('js_c_' + code, 0) + '. ' + text,
              a.state === 'fixed' || fixed ? 'good' : a.state === 'unsure' ? 'info' : 'warn'
            );
            last = null;
            if (done) done(a);
            else go();
          });
        })('');
      },
      cls || '',
      'fa-refresh'
    );
  }
  // Where one thing is changed, and what the button says.
  function opener(r, code) {
    var to = editOf(r, code),
      open = S.checks[code].open || '',
      own = r.kind !== 'setting' && r.kind !== 'extension';
    if (to && own && S.text['js_o_' + r.kind]) return [word('js_o_' + r.kind), to];
    if (!open && r.kind === 'extension') open = to;
    if (!open) return null;
    var place = [
      [/route=marketplace/, 'extension'],
      [/route=tool/, 'log'],
      [/route=sale/, 'orders'],
      [/route=setting/, 'setting'],
      [/./, 'text'],
    ].filter(function (x) {
      return x[0].test(open);
    })[0][1];
    return [word('js_o_' + place), open];
  }
  // What is behind the finding: how it was read, since when, and what can be done here.
  function details(f, single, setting, again_) {
    var c = S.checks[f.code],
      more = el('dl', undefined, 'hs-dl'),
      acts = add(el('div', undefined, 'rs-acts'), again_ ? '' : again(f.code, '', 'bare'));
    function told(name, text) {
      if (text) more.append(add(el('div'), el('dt', name), el('dd', text)));
    }
    if (c.could) told(word('js_could_badge'), word('js_why_could') + ' ' + part('js_c_' + f.code, 1));
    told(word('js_read'), single ? single.note : '');
    told(word('js_how'), part('js_c_' + f.code, 2));
    if (c.technical) told(word('js_place'), word('js_technical') + '.');
    if (f.since) told(word('js_first'), K.when(f.since.slice(0, 10)));
    if (single && !setting) acts.append(link(word('js_list_one'), '#findings/' + f.code, 'bare', 'fa-list'));
    if (S.canChange && setting)
      acts.append(
        button(
          word('js_aside'),
          function () {
            refocus = f.code;
            ignore(f.code, '', part('js_c_' + f.code, 0));
          },
          'bare',
          'fa-eye-slash'
        )
      );
    return add(el('details', undefined, 'wg-fold hs-detail'), el('summary', word('js_details')), more, acts);
  }
  function row(f) {
    var c = S.checks[f.code],
      end = el('div', undefined, 'rs-acts'),
      single = f.only && f.n === 1 ? f.only : null,
      setting = single && ['setting', 'extension'].indexOf(single.kind) >= 0,
      notes = [],
      to = single ? opener(single, f.code) : null,
      where = single
        ? single.name
        : f.names && f.names.length
          ? f.names.join(', ') + (f.n > f.names.length ? word('js_and_more', { n: num(f.n - f.names.length) }) : '')
          : '';
    // Where it is, what it means, and what was ordered lately.
    var seen = [where, S.maySold && f.sold ? sold(f.sold) : ''].filter(Boolean).map(function (t) {
      return el('span', t);
    });
    if (seen.length) notes.push(add.apply(null, [el('div', undefined, 'hs-only')].concat(seen)));
    var tail = el('div');
    if (!c.could && part('js_c_' + f.code, 1)) tail.append(el('span', part('js_c_' + f.code, 1), 'quiet hs-means'));
    tail.append(details(f, single, setting, setting && !to));
    notes.push(tail);
    var shot = '';
    if (c.area === 'product') {
      shot = el('span', undefined, 'hs-shots');
      shot.dataset.code = f.code;
      shot.setAttribute('aria-hidden', 'true');
      for (var i = 0; i < Math.min(3, f.n); i++) shot.append(K.picture(''));
    }
    // One button, and it says what happens.
    if (to) end.append(link(to[0], to[1], 'hs-open', 'fa-external-link', true));
    else if (setting) end.append(again(f.code, '', ''));
    else {
      to = link(
        single ? word('js_show_one') : word('js_show_n', { what: nouns(f.code, f.n) }),
        '#findings/' + f.code,
        'hs-count'
      );
      to.setAttribute('aria-label', to.textContent + ', ' + sentence(f.code, f.n));
      to.addEventListener('click', function () {
        place = window.scrollY;
        refocus = f.code;
      });
      end.append(to);
    }
    var fixed = add(el('span', undefined, 'wg-fixed'), K.fixit({ text: sentence(f.code, f.n), detail: where }));
    fixed.dataset.finding = f.code;
    end.append(fixed);
    var li = line('', sentence(f.code, f.n), notes, end);
    if (f.fresh && !c.could)
      li.querySelector('.w > b').after(' ', el('span', word('js_new_n', { n: num(f.fresh) }), 'rs-state info'));
    li.dataset.code = f.code;
    if (shot) li.insertBefore(shot, end);
    if (setting) li.classList.add('hs-set');
    return li;
  }
  // Ignoring takes a reason and an end.
  var ig = null;
  function ignore(code, mark, name, done) {
    ig = { code: code, mark: mark, done: done };
    $('iname').textContent = word('js_ignore_name', { name: name });
    $('ireason').value = '';
    $('iuntil').value = 'change';
    $('ierror').hidden = true;
    $('ignore').showModal();
  }
  K.options($('iuntil'), [
    ['change', word('js_ignore_change')],
    ['30', word('js_ignore_30')],
    ['90', word('js_ignore_90')],
    ['ever', word('js_ignore_ever')],
  ]);
  $('icancel').addEventListener('click', function () {
    $('ignore').close();
  });
  $('ignore')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      $('isave').disabled = true;
      ask('hide', { code: ig.code, mark: ig.mark, reason: $('ireason').value, until: $('iuntil').value }).then(
        function (r) {
          $('isave').disabled = false;
          if (r.error) {
            $('ierror').textContent = r.error;
            $('ierror').hidden = false;
            return;
          }
          $('ignore').close();
          last = null;
          if (ig.done) ig.done();
          else go();
        }
      );
    });

  // ---- the things behind a number ----
  var now = { code: '', what: 'now', page: 0, picked: {}, count: 0 };
  function open(code, what) {
    now = {
      code: code,
      what: ['new', 'gone', 'hidden'].indexOf(what) >= 0 ? what : 'now',
      page: 0,
      picked: {},
      count: 0,
    };
    fixButton = null;
    var f =
      last && last.findings
        ? last.findings.filter(function (x) {
            return x.code === code;
          })[0]
        : null;
    $('lname').textContent = part('js_c_' + code, 0);
    if (!last) fill($('lwhy'), []);
    $('lfind').value = '';
    $('loff').checked = false;
    if (!last)
      ask('overview').then(function (a) {
        if (!a.error) {
          last = a;
          if (now.code === code) tools();
        }
      });
    tools();
    rows();
    $('lname').focus({ preventScroll: true });
    window.scrollTo(0, 0);
    return f;
  }
  function tools() {
    var code = now.code,
      all = last ? last.findings.concat(last.could, last.fine, last.hidden, last.failed) : [],
      f = all.filter(function (x) {
        return x.code === code;
      })[0] || { n: 0, fresh: 0, gone: 0, off: 0, hidden: 0 },
      c = S.checks[code],
      acts = [],
      quiet = [];
    var whole =
      last &&
      last.hidden.some(function (x) {
        return x.code === code;
      });
    if (c.area === 'product' && S.mayFix && !c.could && now.what !== 'gone')
      acts.push((fixButton = button('', fixThese, 'main', FIELD[code] ? 'fa-wrench' : 'fa-list-ol')));
    if (c.area === 'product' && S.tools.products && now.what !== 'gone' && f.n)
      acts.push(button(word('js_in_products'), inProducts, '', 'fa-tags'));
    if (c.open && c.area === 'shop')
      acts.push(link(opener({ kind: 'setting' }, code)[0], c.open, '', 'fa-external-link', true));
    if (now.what !== 'gone')
      quiet.push(
        again(code, '', 'bare', function () {
          ask('overview').then(function (o) {
            if (!o.error) {
              last = o;
              tools();
              rows();
            }
          });
        })
      );
    if (S.canChange && !whole)
      quiet.push(
        button(
          word('js_aside_all'),
          function () {
            ignore(code, '', part('js_c_' + code, 0), function () {
              location.hash = '#findings';
            });
          },
          'bare',
          'fa-eye-slash'
        )
      );
    why(f, c);
    quiet.push(link(word('js_file'), S.urls.csv + '&code=' + code, 'bare', 'fa-download'));
    fill($('lacts'), acts.concat(quiet));
    fixText();
    var what = [['now', word('js_now') + ' ' + num(f.n)]];
    if (f.fresh || now.what === 'new') what.push(['new', word('js_new') + ' ' + num(f.fresh)]);
    if (f.gone || now.what === 'gone') what.push(['gone', word('js_gone') + ' ' + num(f.gone)]);
    if (f.hidden || now.what === 'hidden') what.push(['hidden', word('js_aside_list', { n: num(f.hidden) })]);
    $('lwhat').hidden = what.length < 2;
    seg($('lwhat'), what, now.what, function (x) {
      now.what = x;
      now.picked = {};
      rows();
    });
    $('loffbox').hidden = !f.off;
    $('lofftext').textContent = word('js_with_off', { n: num(f.off) });
  }
  // What the finding means, how bad it is and when it was read.
  function why(f, c) {
    var how = el('details', undefined, 'wg-fold');
    add(how, el('summary', word('js_details')), el('p', part('js_c_' + now.code, 2)));
    if (f.since) how.append(el('p', word('js_since', { date: f.since.slice(0, 10) }) + '.'));
    fill(
      $('lwhy'),
      [
        c.could ? could(part('js_c_' + now.code, 1)) : effectMark(c.effect, word('js_e_' + c.effect)),
        c.could || !part('js_c_' + now.code, 1) ? '' : el('p', part('js_c_' + now.code, 1)),
        el(
          'p',
          [
            last && last.failed.indexOf(f) >= 0 ? word('js_csv_failed') : '',
            f.checked ? word('js_checked', { date: f.checked.slice(0, 16) }) : '',
            S.maySold && f.sold ? sold(f.sold) : '',
          ]
            .filter(Boolean)
            .join('. '),
          ''
        ),
        how,
      ].filter(Boolean)
    );
  }
  var fixButton = null;
  // Which field of the Fix tab a finding is put right with. The others are put right on the product page.
  var FIELD = {
    p_price: 'price',
    p_out_sells: 'quantity',
    p_sold_out: 'quantity',
    p_backorder: 'quantity',
    p_min: 'minimum',
    p_category: 'categories',
    p_cat_off: 'categories',
    p_weight: 'weight',
    p_future: 'date_available',
    p_model: 'model',
    p_sku: 'sku',
  };
  function fixText() {
    if (!fixButton) return;
    var n = Object.keys(now.picked).length;
    var w = FIELD[now.code] ? 'js_fix_' : 'js_go_';
    fixButton.lastChild.textContent = n
      ? word(w + 'picked', { n: num(n) })
      : now.count === 1
        ? word(w + 'one')
        : word(w + (now.count > 500 ? 'first' : 'all'), { n: num(now.count) });
    fixButton.disabled = !n && !now.count;
  }
  function rows(more) {
    var mine = now;
    mine.page = more ? mine.page + 1 : 0;
    if (!more) fill($('lrows'), K.bones(5));
    ask('items', {
      code: mine.code,
      what: mine.what,
      off: $('loff').checked,
      find: $('lfind').value,
      page: mine.page,
    }).then(function (a) {
      if (mine !== now) return;
      if (a.error) {
        fill($('lrows'), [empty(a.error, '', 'fa-lock')]);
        return;
      }
      mine.count = a.count;
      fixText();
      var made = a.rows.map(thing),
        ul = more ? $('lrows').querySelector('ul') : null,
        old = $('lrows').querySelector('.hs-more'),
        told = $('lrows').querySelector('.hs-shown');
      if (old) old.remove();
      if (told) told.remove();
      if (ul) {
        add.apply(null, [ul].concat(made));
        if (made[0]) (made[0].querySelector('a,button,input') || made[0]).focus();
      } else {
        var none = empty(
          word($('lfind').value ? 'js_no_hits' : 'js_nothing_here'),
          '',
          $('lfind').value ? 'fa-search' : 'fa-check'
        );
        if ($('lfind').value)
          none.append(
            add(
              el('div', undefined, 'rs-acts hs-more'),
              button(word('js_clear'), function () {
                $('lfind').value = '';
                rows();
              })
            )
          );
        list($('lrows'), made, none);
      }
      small(mine.code, a.rows);
      if ((mine.page + 1) * 50 < a.count)
        $('lrows').append(
          el(
            'p',
            word('js_shown', { n: num(Math.min(a.count, (mine.page + 1) * 50)), all: num(a.count) }),
            'quiet hs-shown'
          ),
          add(
            el('div', undefined, 'rs-acts hs-more'),
            button(word('js_more'), function () {
              rows(true);
            })
          )
        );
    });
  }
  // The picture of each thing in a list.
  function small(code, rows) {
    if (['product', 'picture'].indexOf(S.checks[code].area) < 0) return;
    (function next(marks) {
      if (!marks.length || now.code !== code) return;
      ask('thumbs', { codes: [code], marks: marks }).then(function (a) {
        if (a.error || !a.thumbs[code]) return;
        var got = {};
        a.thumbs[code].forEach(function (x) {
          got[x[0]] = 1;
          var li = $('lrows').querySelector('li[data-mark="' + x[0] + '"] .rs-pic');
          if (li && x[1]) li.replaceWith(K.picture(x[1]));
        });
        if (Object.keys(got).length)
          next(
            marks.filter(function (m) {
              return !got[m];
            })
          );
      });
    })(
      rows.map(function (r) {
        return r.mark;
      })
    );
  }
  // A row that is dealt with goes, and the next one is where the keyboard goes on.
  function leaveRow(li) {
    var to = li.nextElementSibling || li.previousElementSibling;
    li.remove();
    now.count = Math.max(0, now.count - 1);
    fixText();
    if (to) {
      var f = to.querySelector('a,button,input');
      if (f) f.focus({ preventScroll: true });
    } else rows();
  }
  function editOf(r, code) {
    if (r.kind === 'extension') return S.edit[r.ref.split('/')[0]] || S.checks[code || now.code].open;
    if (r.kind === 'setting') return S.edit.setting;
    var key = {
      product: 'product_id',
      category: 'category_id',
      information: 'information_id',
      manufacturer: 'manufacturer_id',
      banner: 'banner_id',
      option: 'option_id',
      order: 'order_id',
      currency: 'currency_id',
      tax_class: 'tax_class_id',
      user: 'user_id',
      order_status: 'order_status_id',
      stock_status: 'stock_status_id',
    }[r.kind];
    return key && S.edit[r.kind] && Number(r.id) ? S.edit[r.kind] + '&' + key + '=' + r.id : '';
  }
  function brief(b, name) {
    b.title = word('js_again');
    b.setAttribute('aria-label', word('js_again') + ', ' + name);
    return b;
  }
  function thing(r) {
    var href = editOf(r),
      c = S.checks[now.code],
      w = el('div', undefined, 'w'),
      end = el('div', undefined, 'rs-acts'),
      li = el('li', undefined, 'hs-line'),
      name = r.name || part('js_c_' + now.code, 0);
    li.dataset.mark = r.mark;
    if (c.area === 'product' && S.mayFix && !c.could && now.what !== 'gone') {
      var t = el('input');
      t.type = 'checkbox';
      t.setAttribute('aria-label', name);
      t.checked = !!now.picked[r.id];
      t.addEventListener('change', function () {
        if (t.checked) now.picked[r.id] = 1;
        else delete now.picked[r.id];
        fixText();
      });
      li.append(add(el('label', undefined, 'hs-mark'), t));
    }
    if (c.area === 'product' || c.area === 'picture') li.append(K.picture(''));
    if (href) {
      var a = el('a', name, 'hs-name');
      a.href = href;
      a.target = '_blank';
      a.rel = 'noopener';
      w.append(a);
    } else w.append(el('b', name));
    var tags = el('span', undefined, 'hs-tags');
    if (r.state === 'new' && !c.could) tags.append(el('span', word('js_is_new'), 'rs-state info'));
    if (Number(r.off)) tags.append(el('span', word('js_off'), 'rs-state'));
    if (tags.children.length) w.append(tags);
    if (r.note) w.append(el('div', r.note, 'quiet'));
    if (now.what === 'hidden') w.append(el('div', ignoreText(r), 'quiet'));
    if (S.maySold && Number(r.sold)) w.append(el('div', sold(r.sold), 'hs-only'));
    if (now.what !== 'gone' && now.what !== 'hidden')
      end.append(
        brief(
          again(now.code, r.mark, 'bare hs-brief', function (x) {
            ask('overview').then(function (o) {
              if (!o.error) {
                last = o;
                tools();
              }
            });
            if (x.state === 'fixed') leaveRow(li);
          }),
          name
        )
      );
    if (r.kind === 'product' && S.mayFix && now.what !== 'gone' && FIELD[now.code])
      end.append(
        button(
          word('tab_fix'),
          function () {
            queue([Number(r.id)]);
          },
          '',
          'fa-wrench'
        )
      );
    else if (href) end.append(link(word('js_open'), href, '', 'fa-external-link', true));
    if (S.canChange && now.what !== 'gone')
      end.append(
        button(
          word(now.what === 'hidden' ? 'js_bring' : 'js_aside'),
          function () {
            var after = function () {
              ask('overview').then(function (o) {
                if (!o.error) {
                  last = o;
                  tools();
                }
              });
              leaveRow(li);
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
    return add(li, w, el('span', word('js_since', { date: r.since.slice(0, 10) }), 'quiet hs-since'), end);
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
  // The same products in the sheet of Products. At most the first 500, as in Fix.
  function inProducts() {
    var ids = Object.keys(now.picked).map(Number),
      name = word('text_name') + ', ' + part('js_c_' + now.code, 0);
    function hand(list) {
      try {
        localStorage.setItem('webguard-products', JSON.stringify({ at: Date.now(), ids: list, name: name }));
      } catch (e) {
        return;
      }
      location.href = S.tools.products + '#edit/from';
    }
    if (ids.length) {
      hand(ids);
      return;
    }
    ask('items', {
      code: now.code,
      what: now.what,
      off: $('loff').checked,
      find: $('lfind').value,
      page: 0,
      limit: 500,
    }).then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      hand(
        a.rows
          .map(function (r) {
            return Number(r.id);
          })
          .filter(Boolean)
      );
    });
  }
  function fixThese() {
    var ids = Object.keys(now.picked).map(Number),
      what = now.what,
      code = now.code,
      find = $('lfind').value,
      off = $('loff').checked;
    if (ids.length) {
      queue(ids);
      return;
    }
    ask('items', { code: code, what: what, off: off, find: find, page: 0, limit: 500 }).then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      queue(
        a.rows.map(function (r) {
          return Number(r.id);
        })
      );
    });
  }

  // ---- since last time ----
  function since() {
    ask('history').then(function (a) {
      if (a.error) {
        fill($('nrows'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      var run = a.runs[0];
      $('look').hidden = false;
      when(run ? run.finished : '');
      $('trend').closest('section').hidden = $('runs').closest('section').hidden = !run;
      if (!run) answer('none', word('js_a_none'));
      else if (a.runs.length < 2 || Number(run.run_id) <= a.rules || !a.rules) answer('', word('js_a_first'));
      else answer('', word('js_a_hist', { fresh: num(run.fresh), gone: num(run.gone) }));
      if (!run) fill($('nrows'), [never(false)]);
      else if (Number(run.run_id) <= a.rules || !a.rules)
        fill($('nrows'), [
          a.runs.length < 2
            ? empty(word('js_first_look'), word('js_first_look_text'), 'fa-history')
            : empty(word('js_rules'), word('js_rules_text'), 'fa-history'),
        ]);
      else if (a.runs.length < 2)
        fill($('nrows'), [empty(word('js_first_look'), word('js_first_look_text'), 'fa-history')]);
      else changesOf($('nrows'), a.counts, true);
      trend(
        a.runs.filter(function (r) {
          return a.rules && Number(r.run_id) >= a.rules;
        })
      );
      list(
        $('runs'),
        a.runs.slice(0, allRuns ? 60 : 10).map(function (r, i) {
          var box = el('div', undefined, 'hs-runbox'),
            b = add(
              el('div', undefined, 'w'),
              el('b', K.when(r.finished)),
              el(
                'div',
                word('js_run_text', { stops: num(r.stops), costs: num(r.costs), looks: num(r.looks) }),
                'quiet'
              ),
              box
            ),
            end = el('div', undefined, 'rs-acts');
          end.append(el('span', word(r.how === 'weekly' ? 'js_by_week' : 'js_by_hand'), 'rs-state'));
          var other = !a.rules || Number(r.run_id) < a.rules;
          if (other) end.append(el('span', word('js_rules_run'), 'quiet'));
          if (i < a.runs.length - 1 && Number(r.run_id) !== a.rules)
            end.append(
              el('span', word('js_run_text_note', { fresh: num(r.fresh), gone: num(r.gone) }), 'quiet hs-runnote')
            );
          if (i < a.runs.length - 1 && (Number(r.fresh) || Number(r.gone)))
            end.append(
              button(
                word('js_show'),
                function (e) {
                  var me = e.currentTarget;
                  if (box.children.length) {
                    fill(box, []);
                    me.setAttribute('aria-expanded', 'false');
                    return;
                  }
                  me.setAttribute('aria-expanded', 'true');
                  ask('counts', { run: Number(r.run_id) }).then(function (x) {
                    if (!x.error) changesOf(box, x.counts, i === 0);
                  });
                },
                ''
              )
            );
          return add(el('li'), b, end);
        }),
        empty(word('js_never'), '', 'fa-history')
      );
      if (!allRuns && a.runs.length > 10)
        $('runs').append(
          add(
            el('div', undefined, 'rs-acts hs-more'),
            button(word('js_runs_all', { n: num(a.runs.length) }), function () {
              allRuns = true;
              since();
            })
          )
        );
    });
  }
  var allRuns = false;
  function changesOf(box, counts, lead) {
    var rows = [];
    [
      ['fresh', 'new', 'js_new', 'bad'],
      ['gone', 'gone', 'js_gone', 'good'],
    ].forEach(function (x) {
      counts
        .filter(function (c) {
          return c[x[0]] && S.checks[c.code];
        })
        .sort(function (p, q) {
          return EFFECTS.indexOf(effect(p.code)) - EFFECTS.indexOf(effect(q.code)) || q[x[0]] - p[x[0]];
        })
        .forEach(function (c) {
          rows.push(
            line(
              x[0] === 'fresh' ? effect(c.code) : 'good',
              part('js_c_' + c.code, 0),
              [word('js_e_' + effect(c.code))],
              add(
                el('div', undefined, 'rs-acts'),
                el('span', word(x[2]), 'rs-state ' + (x[0] === 'gone' ? 'good' : 'info')),
                lead
                  ? link(nouns(c.code, c[x[0]]), '#findings/' + c.code + '/' + x[1], 'hs-count')
                  : el('b', nouns(c.code, c[x[0]]))
              )
            )
          );
        });
    });
    var still = counts.reduce(function (n, c) {
      return n + (c.n - c.fresh > 0 && lead ? 1 : 0);
    }, 0);
    if (lead && rows.length && still && box === $('nrows'))
      rows.push(
        add(
          el('li', undefined, 'hs-line'),
          el('span', undefined, 'hs-mark'),
          add(el('div', undefined, 'w'), el('b', word('js_still'))),
          link(many('js_checks', still), '#findings', 'bare')
        )
      );
    list(box, rows, empty(word('js_no_change'), word('js_no_change_text'), 'fa-check'));
  }
  function trend(runs) {
    if (runs.length < 2) {
      fill($('trend'), [empty(word('js_trend_wait'), '', 'fa-line-chart')]);
      return;
    }
    var list = runs.slice(0, 30).reverse(),
      oneDay = list[0].finished.slice(0, 10) === list[list.length - 1].finished.slice(0, 10);
    K.timeChart(
      $('trend'),
      list.map(function (r) {
        var v = Number(r.stops) + Number(r.costs);
        return {
          label: oneDay ? r.finished.slice(11, 16) : K.when(r.finished.slice(0, 10)),
          full: K.when(r.finished),
          value: v,
          text: num(v),
        };
      }),
      false,
      word('js_trend_name'),
      false,
      true
    );
  }
  // ---- settings ----
  function settings() {
    ask('history').then(function (a) {
      if (!a.error) weekly(a.weekly);
      else say(a.error, 'bad');
    });
    ask('support').then(function (a) {
      if (!a.error) $('kept').textContent = word('js_kept', { size: size(a.size.tables), copies: size(a.size.copies) });
    });
  }
  $('could').checked = S.shows;
  $('could').disabled = !S.canChange;
  $('could').addEventListener('change', function () {
    ask('could', { on: $('could').checked }).then(function (a) {
      if (a.error) {
        $('could').checked = S.shows;
        say(a.error, 'bad');
        return;
      }
      S.shows = a.shows;
      last = null;
      say(word('js_saved'));
    });
  });
  function weekly(w) {
    $('weekly').checked = w.on;
    $('digest').checked = w.digest;
    $('email').value = w.email;
    $('email').placeholder = w.store;
    var text = [];
    if (w.on && w.next) text.push(word('js_weekly_next', { date: w.next.slice(0, 16) }));
    if (w.mailed) text.push(word('js_weekly_mailed', { date: w.mailed.slice(0, 16) }));
    if (w.problem) text.push(word('js_weekly_problem', { text: w.problem }));
    $('wstate').textContent = text.join(' ');
    $('wsave').disabled = !S.canChange;
    $('weekly').disabled = $('digest').disabled = $('email').disabled = $('wsave').disabled;
  }
  $('digest').addEventListener('change', function () {
    if ($('digest').checked) $('weekly').checked = true;
  });
  $('weekly').addEventListener('change', function () {
    if (!$('weekly').checked) $('digest').checked = false;
  });
  $('wsave').addEventListener('click', function () {
    $('wsave').disabled = true;
    $('werror').hidden = true;
    ask('weekly', { on: $('weekly').checked, digest: $('digest').checked, email: $('email').value }).then(function (a) {
      $('wsave').disabled = false;
      if (a.error) {
        $('werror').textContent = a.error;
        $('werror').hidden = false;
        return;
      }
      weekly(a.weekly);
      say(word('js_saved'));
    });
  });

  // ---- the connection to a WebGuard account ----
  var waiting = null;
  function connected(c, note) {
    var text = [];
    if (c.connected) {
      text.push(word('js_connect_on', { date: c.since.slice(0, 16) }));
      if (c.sent) text.push(word('js_connect_sent', { date: c.sent.slice(0, 16) }));
    } else if (c.waiting) text.push(word('js_connect_waiting', { code: c.code }));
    else text.push(word('js_connect_off'));
    if (note) text = c.connected || c.waiting ? [note].concat(text) : [note];
    $('cstate').textContent = text.join(' ');
    $('cerror').hidden = !c.problem;
    $('cerror').textContent = c.problem || '';
    $('connect').hidden = c.connected;
    $('csend').hidden = $('cdrop').hidden = !c.connected;
    $('connect').disabled = $('cdrop').disabled = !S.canChange;
    if (c.waiting && !c.connected && !waiting) wait();
    if ((!c.waiting || c.connected) && waiting) { clearInterval(waiting); waiting = null; }
  }
  function wait() {
    waiting = setInterval(function () {
      ask('connectPoll').then(function (a) {
        if (a.error) return;
        if (a.status === 'connected') connected(a.connect, word('js_connect_done'));
        else if (a.status !== 'pending') connected(a.connect, word('js_connect_expired'));
      });
    }, 5000);
  }
  function failed(error) {
    $('cerror').textContent = error;
    $('cerror').hidden = false;
  }
  $('connect').addEventListener('click', function () {
    // The tab opens on the click itself, so the browser does not block it. The address follows.
    var tab = window.open('', '_blank');
    $('connect').disabled = true;
    ask('connect').then(function (a) {
      $('connect').disabled = false;
      if (a.error) {
        if (tab) tab.close();
        failed(a.error);
        return;
      }
      if (tab) {
        tab.opener = null;
        tab.location.href = a.approve;
      }
      connected(a.connect, tab ? '' : word('js_connect_tab', { url: a.approve }));
    });
  });
  $('csend').addEventListener('click', function () {
    $('csend').disabled = true;
    ask('connectSend').then(function (a) {
      $('csend').disabled = false;
      if (a.error) failed(a.error);
      if (a.connect) connected(a.connect, a.error ? '' : word('js_saved'));
    });
  });
  $('cdrop').addEventListener('click', function () {
    $('cdrop').disabled = true;
    ask('disconnect').then(function (a) {
      if (a.error) { $('cdrop').disabled = false; failed(a.error); return; }
      connected(a.connect, word(a.gone ? 'js_connect_gone' : 'js_connect_away'));
    });
  });
  if (S.connect) {
    connected(S.connect);
    // Once a day, when someone opens the tool.
    if (S.connect.connected) ask('connectSend', { auto: 1 }).then(function (a) { if (a.connect) connected(a.connect); });
  }
  // ---- pictures ----
  var ppage = 0;
  K.options($('psort'), [
    ['bytes', word('js_sort_weight')],
    ['size', word('js_sort_size')],
    ['name', word('js_sort_name')],
  ]);
  K.options(
    $('page'),
    Object.keys(S.pages).map(function (p) {
      return [p, word('js_page_' + p)];
    })
  );
  if (lasting('sort'))
    K.options(
      $('psort'),
      [
        ['bytes', word('js_sort_weight')],
        ['size', word('js_sort_size')],
        ['name', word('js_sort_name')],
      ],
      lasting('sort')
    );
  function pictures() {
    files();
    light();
    if (!$('pageout').children.length)
      fill($('pageout'), [empty(word('js_page_wait_text'), word('js_page_wait_more'), 'fa-picture-o')]);
    if (!last)
      ask('overview').then(function (a) {
        if (!a.error) {
          last = a;
          tiles();
        }
      });
  }
  var facts = null;
  var checkedAt = '';
  function tiles() {
    if (!facts) return;
    $('ptiles').hidden = !checkedAt;
    if (!checkedAt) return;
    var found =
      last && last.findings
        ? last.findings.filter(function (f) {
            return S.checks[f.code].area === 'picture';
          })
        : [];
    if (last && last.run && !root.querySelector('[data-page=pictures]').hidden) {
      var worst = EFFECTS.filter(function (e) {
          return found.some(function (f) {
            return effect(f.code) === e;
          });
        })[0],
        failed = last.failed.some(function (f) {
          return S.checks[f.code].area === 'picture';
        });
      answer(
        worst === 'stop' ? 'urgent' : worst ? 'check' : failed ? 'failed' : 'good',
        found.length ? many('js_a_pics', found.length) : word(failed ? 'js_a_pics_failed' : 'js_a_pics_good')
      );
    }
    function tile(t, v, n, to) {
      var dd = el('dd');
      if (to && v !== '0') {
        var a = el('a', v, 'hs-num');
        a.href = place_(to);
        a.addEventListener('click', function () {
          area = 'picture';
          lasting('area', area);
          only = '';
        });
        dd.append(a);
      } else dd.textContent = v;
      return add(el('div', undefined, 'rs-card rs-tile hs-tile'), el('dt', t), dd, el('div', n || ' ', 'rs-delta'));
    }
    fill($('ptiles'), [
      tile(word('js_fact_pictures'), num(facts.pictures || 0), word('js_fact_bytes', { size: size(facts.bytes || 0) })),
      tile(
        word('js_fact_heavy'),
        num(facts.heavy || 0),
        facts.huge ? word('js_fact_huge', { n: num(facts.huge) }) : word('js_fact_heavy_note'),
        facts.heavy > facts.huge ? '#findings/pic_heavy' : '#findings/pic_huge'
      ),
      tile(
        word('js_fact_found'),
        num(found.length),
        many(
          'js_things',
          found.reduce(function (n, f) {
            return n + f.n;
          }, 0)
        ),
        '#findings'
      ),
      tile(word('js_fact_cache'), num(facts.cache || 0), word('js_fact_bytes', { size: size(facts.cacheBytes || 0) })),
    ]);
  }
  function files(more) {
    ppage = more ? ppage + 1 : 0;
    if (!more && !facts) {
      fill($('ptiles'), K.bones(4, 'tall'));
      fill($('prows'), K.bones(5));
    }
    ask('pictures', { sort: $('psort').value, find: $('pfind').value, page: ppage }).then(function (a) {
      if (a.error) {
        fill($('ptiles'), []);
        fill($('prows'), [empty(a.error, '', 'fa-lock')]);
        return;
      }
      facts = a.facts;
      checkedAt = a.at;
      tiles();
      $('prows').closest('section').hidden = $('light').closest('section').hidden = !a.at;
      when(a.at);
      if (!a.at) answer('none', word('js_a_none'));
      $('pcount').textContent = a.facts.partial || a.facts.unread ? word('js_partial') : '';
      var made = a.rows.map(function (r) {
        var pic = K.picture(r.thumb),
          used = Object.keys(r.uses).map(function (k) {
            return many('js_use_' + k, r.uses[k], {});
          }),
          w = add(el('div', undefined, 'w'), el('b', r.path, 'hs-path'));
        if (Number(r.exact)) {
          var a2 = el('a', r.path, 'hs-name hs-path');
          a2.href = S.image + r.path.split('/').map(encodeURIComponent).join('/');
          a2.target = '_blank';
          a2.rel = 'noopener';
          w.replaceChildren(a2);
        }
        w.append(
          el(
            'div',
            Object.keys(r.uses).length
              ? Object.keys(r.uses)
                  .map(function (k, i) {
                    return num(r.uses[k]) + ' ' + used[i];
                  })
                  .join(', ')
              : word('js_not_used'),
            'quiet'
          )
        );
        var own = Number(r.w) ? r.w + ' x ' + r.h : '',
          soft = r.shown && Number(r.w) && Number(r.w) < r.shown[0] && Number(r.h) < r.shown[1];
        return add(
          el('li', undefined, 'hs-pic'),
          pic,
          w,
          fact(word('js_col_weight'), size(Number(r.bytes)), Number(r.bytes) >= 512000),
          fact(word('js_col_size'), own),
          fact(
            word('js_col_shown'),
            r.shown ? r.shown[0] + ' x ' + r.shown[1] : '-',
            false,
            soft ? word('js_small_file') : ''
          )
        );
      });
      var ul = more ? $('prows').querySelector('ul') : null,
        old = $('prows').querySelector('.hs-more');
      if (old) old.remove();
      if (ul) {
        add.apply(null, [ul].concat(made));
        var to = made[0] && made[0].querySelector('a');
        if (to) to.focus();
      } else {
        var none = empty(
          word($('pfind').value ? 'js_no_hits' : 'js_no_pictures'),
          $('pfind').value ? '' : word('js_no_pictures_text'),
          'fa-picture-o'
        );
        if ($('pfind').value)
          none.append(
            add(
              el('div', undefined, 'rs-acts hs-more'),
              button(word('js_clear'), function () {
                $('pfind').value = '';
                files();
              })
            )
          );
        list($('prows'), made, none);
      }
      if ((ppage + 1) * 20 < a.count)
        $('prows').append(
          add(
            el('div', undefined, 'rs-acts hs-more'),
            button(word('js_more'), function () {
              files(true);
            })
          )
        );
    });
  }
  function fact(title, text, strong, note) {
    return add(
      el('div', undefined, 'hs-fact' + (strong ? ' strong' : '')),
      el('span', title, 'quiet'),
      el('b', text || ' '),
      note ? el('span', note, 'hs-soft') : ''
    );
  }
  $('psort').addEventListener('change', function () {
    lasting('sort', $('psort').value);
    files();
  });
  var pwait;
  $('pfind').addEventListener('input', function () {
    clearTimeout(pwait);
    pwait = setTimeout(function () {
      files();
    }, 300);
  });

  // ---- pictures on a page, measured by this browser ----
  var frame = null;
  $('pagelook').addEventListener('click', function () {
    var base = new URL(S.base, location.href),
      width = Number($('width').value);
    if (base.origin !== location.origin) {
      fill($('pageout'), [empty(word('js_page_other'), '', 'fa-plug')]);
      return;
    }
    if (frame) frame.remove();
    $('pagelook').disabled = true;
    fill($('pageout'), [empty(word('js_page_wait'), '', 'fa-hourglass-half')]);
    var f = (frame = el('iframe')),
      over = false;
    // It may run the page's own scripts. It may not move this page or send a form.
    f.setAttribute('sandbox', 'allow-same-origin allow-scripts');
    f.setAttribute('aria-hidden', 'true');
    f.tabIndex = -1;
    f.title = word('text_page');
    f.style.cssText =
      'position:fixed;left:-20000px;top:0;border:0;width:' + width + 'px;height:' + (width < 500 ? 844 : 768) + 'px';
    function end(out) {
      if (over) return;
      over = true;
      clearTimeout(late);
      $('pagelook').disabled = false;
      f.remove();
      if (frame === f) frame = null;
      if (out) drawPage(out);
      else fill($('pageout'), [empty(word('js_page_failed'), '', 'fa-chain-broken')]);
    }
    var late = setTimeout(function () {
      end(null);
    }, 45000);
    f.addEventListener('load', function () {
      setTimeout(function () {
        var d, w;
        try {
          w = f.contentWindow;
          d = w.document;
          if (!d.body || !/^https?:/.test(w.location.protocol)) throw 0;
        } catch (e) {
          end(null);
          return;
        }
        var fold = w.innerHeight,
          before = {};
        Array.prototype.forEach.call(d.images, function (i, n) {
          before[n] = i.getBoundingClientRect().top;
        });
        // Down the page once, so that late pictures come as well.
        var y = 0,
          step = function () {
            y += fold;
            w.scrollTo(0, y);
            if (y < Math.min(d.documentElement.scrollHeight, 20000)) setTimeout(step, 60);
            else settle(0);
          };
        function settle(n) {
          var open = Array.prototype.some.call(d.images, function (i) {
            return !i.complete;
          });
          if (open && n < 50) {
            setTimeout(function () {
              settle(n + 1);
            }, 200);
            return;
          }
          try {
            end(measure(d, w, fold, before));
          } catch (e) {
            end(null);
          }
        }
        step();
      }, 900);
    });
    f.src = S.pages[$('page').value];
    document.body.append(f);
  });
  function measure(d, w, fold, before) {
    var loaded = {},
      out = { rows: [], total: 0, n: 0, unknown: 0, open: 0, w: w.innerWidth, h: fold };
    w.performance.getEntriesByType('resource').forEach(function (r) {
      loaded[r.name] = r.encodedBodySize || 0;
    });
    Array.prototype.forEach.call(d.images, function (i, n) {
      var src = i.currentSrc || i.src,
        box = i.getBoundingClientRect(),
        bad = [],
        weight = loaded[src] || 0;
      if (!src || /^data:/.test(src) || (box.width < 2 && i.naturalWidth < 2)) return;
      out.n++;
      out.total += weight;
      if (!weight) out.unknown++;
      if (!i.complete) out.open++;
      var shown = box.width > 1 && box.height > 1;
      if (i.complete && !i.naturalWidth && !/\.svg([?#]|$)/i.test(src)) bad.push(['js_p_lost', 'bad']);
      else if (shown) {
        // A sharp phone shows two pixels for one. Beyond that nothing is seen.
        if (i.naturalWidth > box.width * 2 + 8 && i.naturalHeight > box.height * 2 + 8 && weight > 15000)
          bad.push(['js_p_large', 'warn']);
        if (i.naturalWidth * 1.25 < box.width && i.naturalHeight * 1.25 < box.height) bad.push(['js_p_soft', 'warn']);
        if (
          !(i.hasAttribute('width') && i.hasAttribute('height')) &&
          w.getComputedStyle(i).aspectRatio === 'auto' &&
          !/px$/.test(i.style.height)
        )
          bad.push(['js_p_space', 'info']);
        if ((before[n] || 0) > fold * 1.5 && i.loading !== 'lazy' && weight > 15000) bad.push(['js_p_late', 'info']);
      }
      if (!i.hasAttribute('alt')) bad.push(['js_p_alt', 'warn']);
      if (bad.length)
        out.rows.push({
          src: src,
          nw: i.naturalWidth,
          nh: i.naturalHeight,
          w: Math.round(box.width),
          h: Math.round(box.height),
          weight: weight,
          bad: bad,
        });
    });
    out.rows.sort(function (a, b) {
      var o = function (r) {
        return r.bad.some(function (x) {
          return x[1] === 'bad';
        })
          ? 0
          : r.bad.some(function (x) {
                return x[1] === 'warn';
              })
            ? 1
            : 2;
      };
      return o(a) - o(b) || b.weight - a.weight;
    });
    return out;
  }
  function drawPage(o) {
    if (!o.n) {
      fill($('pageout'), [empty(word('js_page_none'), '', 'fa-picture-o')]);
      return;
    }
    var sum = {};
    o.rows.forEach(function (r) {
      r.bad.forEach(function (b) {
        sum[b[0]] = (sum[b[0]] || 0) + 1;
      });
    });
    var at = new Date(),
      two = function (x) {
        return (x < 10 ? '0' : '') + x;
      },
      head = add(
        el('div', undefined, 'hs-pagehead'),
        el('b', many('js_page_sum', o.n, { size: size(o.total) })),
        el(
          'div',
          [
            word('js_page_when', {
              date:
                at.getFullYear() +
                '-' +
                two(at.getMonth() + 1) +
                '-' +
                two(at.getDate()) +
                ' ' +
                two(at.getHours()) +
                ':' +
                two(at.getMinutes()),
              w: o.w,
              h: o.h,
            }),
            o.unknown ? word('js_page_unknown', { n: num(o.unknown) }) : '',
            o.open ? word('js_page_open', { n: num(o.open) }) : '',
          ]
            .filter(Boolean)
            .join(' '),
          'quiet'
        )
      );
    var tags = el('div', undefined, 'hs-tags');
    Object.keys(sum).forEach(function (k) {
      tags.append(el('span', word(k) + ' ' + sum[k], 'rs-state' + (k === 'js_p_lost' ? ' bad' : '')));
    });
    head.append(tags);
    var ul = o.rows.length
      ? add.apply(
          null,
          [el('ul', undefined, 'rs-saved hs-onpage')].concat(
            o.rows.slice(0, 100).map(function (r) {
              var name = decodeURIComponent(r.src.split('/').pop().split('?')[0] || r.src),
                pills = el('span', undefined, 'hs-tags');
              r.bad.forEach(function (b) {
                pills.append(
                  el('span', word(b[0]), 'rs-state' + (b[1] === 'bad' ? ' bad' : b[1] === 'warn' ? ' hs-warn' : ''))
                );
              });
              return add(
                el('li', undefined, 'hs-pic'),
                K.picture(r.nw ? r.src : ''),
                add(
                  el('div', undefined, 'w'),
                  el('b', name, 'hs-path'),
                  el('div', (r.weight ? size(r.weight) + ', ' : '') + word('js_p_sizes', r), 'quiet'),
                  pills
                )
              );
            })
          )
        )
      : mark('good', word('js_page_fine'));
    fill($('pageout'), [head, ul]);
  }

  // ---- lighter copies ----
  var shot = 0,
    making = false;
  function light() {
    ask('lighter').then(function (a) {
      if (a.error) {
        fill($('light'), [empty(a.error, '', 'fa-lock')]);
        return;
      }
      drawLight(a);
    });
  }
  function drawLight(a, note) {
    var may = S.canChange && S.mayFix,
      acts = el('div', undefined, 'rs-acts'),
      out = [
        el('p', word('js_light_text'), 'quiet'),
        add(
          el('details', undefined, 'wg-fold'),
          el('summary', word('js_details')),
          el('p', word('js_light_how'), 'quiet')
        ),
      ];
    fill(
      $('lstate'),
      a.copies
        ? [el('span', word(a.on ? 'js_light_on' : 'js_light_off_state'), 'rs-state ' + (a.on ? 'good' : ''))]
        : []
    );
    if (!a.can) {
      fill($('light'), [out[0], mark('warn', word('js_light_gd'))]);
      return;
    }
    if (!a.all && !a.copies) {
      fill($('light'), [empty(word('js_light_need'), word('js_light_need_text'), 'fa-compress')]);
      return;
    }
    if (a.copies)
      out.push(el('p', word('js_light_done', { n: num(a.pictures), was: size(a.was), is: size(a.is) }), 'hs-lightsum'));
    if (note) out.push(el('p', note, 'quiet'));
    var box = el('div', undefined, 'hs-pair');
    acts.append(
      button(
        word('js_light_see'),
        function () {
          preview(box);
        },
        '',
        'fa-adjust'
      )
    );
    if (may) {
      acts.append(
          button(
            word(a.copies ? 'js_light_again' : 'js_light_make'),
            function () {
              make('');
            },
            a.copies ? '' : 'main',
            'fa-compress'
          )
        );
      if (a.copies)
        acts.append(
          button(
            word(a.on ? 'js_light_turn_off' : 'js_light_turn_on'),
            function () {
              ask('lighterSwitch', { on: !a.on }).then(function (r) {
                if (r.error) {
                  say(r.error, 'bad');
                  return;
                }
                drawLight(r);
                say(word('js_saved'));
              });
            },
            a.on ? '' : 'main'
          )
        );
      if (a.copies)
        acts.append(twice(word('js_light_remove'), word('js_light_sure'), remove, 'bare danger', 'fa-trash-o'));
    }
    out.push(acts, box);
    fill($('light'), out);
  }
  function preview(box) {
    fill(box, K.bones(1, 'chart'));
    ask('lighterPreview', { number: shot }).then(function (a) {
      var p = a.preview;
      shot++;
      if (a.error || !p) {
        shot = 0;
        fill(box, [el('p', a.error || word('js_light_cannot'), 'quiet')]);
        return;
      }
      if (!p.before) {
        fill(box, [
          el('p', p.path, 'quiet hs-path'),
          el('p', word('js_light_cannot')),
          button(
            word('js_light_next'),
            function () {
              preview(box);
            },
            ''
          ),
        ]);
        return;
      }
      function side(x, key) {
        var i = el('img');
        i.src = x[1];
        i.alt = word(key, { size: size(x[0]) });
        i.width = p.w;
        i.height = p.h;
        return add(el('figure'), i, el('figcaption', word(key, { size: size(x[0]) })));
      }
      fill(box, [
        add(el('div', undefined, 'hs-two'), side(p.before, 'js_light_before'), side(p.after, 'js_light_after')),
        el('p', p.path, 'quiet hs-path'),
        button(
          word('js_light_next'),
          function () {
            preview(box);
          },
          'bare',
          'fa-arrow-right'
        ),
      ]);
    });
  }
  function make(after, done) {
    if (making && !after) return;
    if (after && !making) {
      showRun('');
      light();
      return;
    }
    making = true;
    done = done || 0;
    $('stop').hidden = false;
    ask('lighterStep', { after: after }).then(function (a) {
      if (a.error) {
        making = false;
        showRun('');
        say(a.error, 'bad');
        light();
        return;
      }
      done += a.done;
      if (a.last) {
        making = false;
        showRun('');
        drawLight(a.lighter, a.lighter.copies ? '' : word('js_light_none'));
        return;
      }
      showRun(
        word('js_light_making', { n: num(done), all: num(a.lighter.all) }),
        a.lighter.all ? Math.min(100, Math.round((done / a.lighter.all) * 100)) : 0
      );
      make(a.after, done);
    });
  }
  function remove() {
    ask('lighterRemove').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (a.left) {
        remove();
        return;
      }
      drawLight(a.lighter);
      say(word('js_light_removed'));
    });
  }

  // ---- fixing ----
  var dirty = false;
  var Q = keep('queue') || { ids: [], at: 0 },
    product = null,
    categories = null;
  function queue(ids) {
    dirty = false;
    moved = true;
    Q = {
      ids: ids.filter(function (x, i) {
        return ids.indexOf(x) === i;
      }),
      at: 0,
    };
    keep('queue', Q);
    if (location.hash === '#fix') fix();
    else location.hash = '#fix';
    window.scrollTo(0, 0);
  }
  function fix() {
    changes();
    $('fbulk').hidden = Q.ids.length < 2 || !S.mayFix;
    if (!Q.ids.length) {
      $('fhead').textContent = word('js_fix_empty');
      fill($('fnav'), []);
      pick();
      return;
    }
    if (!$('fbulk').hidden) bulk();
    show();
  }
  // Findings about products, to begin with.
  function pick() {
    function drawPick() {
      var f =
        last && last.findings
          ? last.findings.filter(function (x) {
              return S.checks[x.code].area === 'product';
            })
          : [];
      f = f.filter(function (x) {
        return FIELD[x.code];
      });
      fill($('fone'), [
        f.length
          ? el('p', word('js_fix_empty_text'), 'quiet')
          : empty(
              word(last && last.run ? 'js_fix_none' : 'js_never'),
              word(last && last.run ? 'js_fix_none_text' : 'js_never_text'),
              last && last.run ? 'fa-check' : 'fa-heartbeat'
            ),
      ]);
      if (f.length && S.mayFix)
        $('fone').append(
          add.apply(
            null,
            [el('ul', undefined, 'rs-saved hs-pick')].concat(
              f.slice(0, 8).map(function (x) {
                return line(
                  effect(x.code),
                  sentence(x.code, x.n),
                  [],
                  add(
                    el('div', undefined, 'rs-acts'),
                    button(
                      word(x.n === 1 ? 'js_fix_one' : 'js_fix_all', { n: num(x.n) }),
                      function () {
                        now.code = x.code;
                        now.what = 'now';
                        now.picked = {};
                        $('lfind').value = '';
                        $('loff').checked = false;
                        fixThese();
                      },
                      'hs-count'
                    )
                  )
                );
              })
            )
          )
        );
    }
    if (!S.maySee) {
      fill($('fone'), [empty(word('error_permission'), '', 'fa-lock')]);
      return;
    }
    if (last) drawPick();
    else
      ask('overview').then(function (a) {
        if (!a.error) last = a;
        drawPick();
      });
  }
  function show(note) {
    var id = Q.ids[Q.at];
    $('fhead').textContent = word('js_fix_at', { at: num(Q.at + 1), all: num(Q.ids.length) });
    var back = button(
        word('js_fix_prev'),
        function () {
          move(-1);
        },
        '',
        'fa-chevron-left'
      ),
      next = button(
        word('js_fix_next'),
        function () {
          move(1);
        },
        '',
        'fa-chevron-right'
      );
    back.disabled = Q.at === 0;
    next.disabled = Q.at >= Q.ids.length - 1;
    fill(
      $('fnav'),
      (Q.ids.length > 1 ? [back, next] : []).concat(
        button(
          word('js_fix_leave'),
          function () {
            if (!leave()) return;
            dirty = false;
            Q = { ids: [], at: 0 };
            keep('queue', Q);
            fix();
            $('fhead').tabIndex = -1;
            $('fhead').focus();
          },
          'bare'
        )
      )
    );
    fill($('fone'), K.bones(5));
    ask('one', { id: id }).then(function (a) {
      if (Q.ids[Q.at] !== id) return;
      if (a.error || !a.product) {
        fill($('fone'), [empty(a.error || word('js_fix_gone'), '', 'fa-cube')]);
        return;
      }
      drawOne(a.product, note);
    });
  }
  // Back from the product page: looked at again.
  var away = 0;
  window.addEventListener('focus', function () {
    if (!away || location.hash !== '#fix' || dirty || !product || product.id !== away || !product.findings.length)
      return;
    away = 0;
    ask('recheck', { code: product.findings[0].code, mark: product.findings[0].mark }).then(function () {
      last = null;
      if (!dirty) show();
    });
  });
  function leave() {
    return !dirty || window.confirm(word('js_fix_unsaved'));
  }
  window.addEventListener('beforeunload', function (e) {
    if (dirty) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
  var moved = false;
  function move(by) {
    if (!leave()) return;
    dirty = false;
    var to = Q.at + by;
    if (to < 0 || to >= Q.ids.length) return;
    Q.at = to;
    keep('queue', Q);
    moved = true;
    show();
  }
  function field(name, input) {
    var i = input || el('input');
    i.id = 'wghs-f-' + name;
    var l = el('label', word('entry_' + name));
    l.htmlFor = i.id;
    return add(el('div', undefined, 'field'), l, i);
  }
  function drawOne(p, note) {
    product = p;
    dirty = false;
    var head = add(
      el('div', undefined, 'hs-onehead'),
      K.picture(p.thumb),
      add(
        el('div', undefined, 'w'),
        el('h3', p.name),
        el('div', p.fields.model, 'quiet'),
        add(
          el('div', undefined, 'rs-tos'),
          K.to('reports', 'product/' + p.id, word('js_to_reports')),
          K.to('products', 'product/' + p.id, word('js_to_products'))
        )
      ),
      link(
        word('js_fix_open'),
        p.edit,
        p.findings.length &&
          !p.findings.some(function (f) {
            return FIELD[f.code];
          })
          ? 'main'
          : '',
        'fa-external-link',
        true
      )
    );
    head.lastChild.addEventListener('click', function () {
      away = p.findings.length ? p.id : 0;
    });
    var found = p.findings.length
      ? add.apply(
          null,
          [el('ul', undefined, 'hs-found')].concat(
            p.findings.map(function (f) {
              return add(
                el('li'),
                effectMark(effect(f.code), sentence(f.code, 1, word('js_fix_this'))),
                S.checks[f.code] && S.checks[f.code].could ? could(part('js_c_' + f.code, 1)) : '',
                f.note ? el('span', f.note, 'quiet') : '',
                FIELD[f.code] ? '' : el('span', word('js_fix_elsewhere'), 'quiet')
              );
            })
          )
        )
      : mark('good', word('js_fix_fine') + ' ' + word('js_fine_at', { date: p.checked.slice(0, 16) }));
    if (p.findings.length)
      found.append(
        add(
          el('li'),
          again(p.findings[0].code, p.findings[0].mark, 'bare', function () {
            last = null;
            if (!dirty) show();
          })
        )
      );
    var form = el('form', undefined, 'hs-form'),
      yes = el('select');
    form.noValidate = true;
    K.options(
      yes,
      [
        ['1', word('js_fix_yes')],
        ['0', word('js_fix_no')],
      ],
      p.fields.status
    );
    form.append(
      field('price'),
      field('quantity'),
      field('minimum'),
      field('status', yes),
      field('weight'),
      field('date_available'),
      field('model'),
      field('sku')
    );
    form.querySelector('#wghs-f-date_available').type = 'date';
    ['price', 'weight'].forEach(function (x) {
      form.querySelector('#wghs-f-' + x).inputMode = 'decimal';
    });
    ['quantity', 'minimum'].forEach(function (x) {
      form.querySelector('#wghs-f-' + x).inputMode = 'numeric';
    });
    ['model', 'sku'].forEach(function (x) {
      form.querySelector('#wghs-f-' + x).maxLength = 64;
    });
    ['price', 'quantity', 'minimum', 'weight', 'date_available', 'model', 'sku'].forEach(function (x) {
      form.querySelector('#wghs-f-' + x).value = p.fields[x] === '0000-00-00' ? '' : p.fields[x];
    });
    var chosen = p.fields.categories.slice(),
      chips = el('div', undefined, 'hs-chips'),
      cats = el('select');
    cats.disabled = true;
    function drawChips() {
      fill(
        chips,
        chosen.length
          ? chosen.map(function (id) {
              var c = (categories || []).filter(function (x) {
                  return x[0] === id;
                })[0],
                name = c ? c[1] : String(id),
                b = button(
                  name,
                  function () {
                    chosen = chosen.filter(function (x) {
                      return x !== id;
                    });
                    dirty = true;
                    drawChips();
                  },
                  'hs-chip'
                );
              b.append(icon('fa-times'));
              b.setAttribute('aria-label', word('js_fix_remove', { name: name }));
              return b;
            })
          : [el('span', word('js_fix_no_category'), 'quiet')]
      );
    }
    function drawCats() {
      K.options(
        cats,
        [['', word('js_fix_find_category')]].concat(
          categories.map(function (c) {
            return [String(c[0]), c[1] + (c[2] ? '' : ' (' + word('js_off') + ')')];
          })
        )
      );
      cats.disabled = !S.mayFix;
      drawChips();
    }
    cats.addEventListener('change', function () {
      var id = Number(cats.value);
      if (id && chosen.indexOf(id) < 0) {
        chosen.push(id);
        chosen.sort(function (a, b) {
          return a - b;
        });
        drawChips();
      }
      cats.value = '';
    });
    var box = field('categories', cats);
    box.classList.add('hs-wide');
    box.append(chips);
    form.append(box);
    drawChips();
    if (categories) drawCats();
    else
      ask('categories').then(function (a) {
        if (!a.error) {
          categories = a.categories;
          drawCats();
        }
      });
    var err = el('p', undefined, 'err hs-wide'),
      saved = el('p', note || '', 'quiet hs-wide'),
      lastOne = Q.at >= Q.ids.length - 1;
    err.hidden = true;
    err.setAttribute('role', 'alert');
    saved.setAttribute('role', 'status');
    var acts = el('div', undefined, 'rs-acts hs-wide'),
      main = el('button', undefined, 'btn2 main');
    main.type = 'submit';
    main.append(el('span', word(lastOne ? 'js_fix_save' : 'js_fix_save_next')));
    if (S.mayFix) {
      if (!lastOne)
        acts.append(
          button(
            word('js_fix_save'),
            function () {
              store(false);
            },
            ''
          )
        );
      acts.append(main);
    } else {
      form.querySelectorAll('input,select').forEach(function (x) {
        x.disabled = true;
      });
      acts.append(mark('info', word('js_read_only')));
    }
    form.append(err, acts, saved);
    function store(next) {
      var f = {};
      ['price', 'quantity', 'minimum', 'status', 'weight', 'date_available', 'model', 'sku'].forEach(function (x) {
        var v = form.querySelector('#wghs-f-' + x).value.trim();
        f[x] = x === 'date_available' && v === '' ? p.fields[x] : v;
      });
      f.categories = chosen;
      err.hidden = true;
      acts.querySelectorAll('button').forEach(function (b) {
        b.disabled = true;
      });
      ask('save', { id: p.id, was: p.fields, now: f }).then(function (a) {
        acts.querySelectorAll('button').forEach(function (b) {
          b.disabled = false;
        });
        if (a.error) {
          err.textContent = a.error;
          err.hidden = false;
          return;
        }
        last = null;
        dirty = false;
        changes();
        var text = word(a.changed ? 'js_fix_saved' : 'js_fix_same', { name: p.name });
        if (next && !lastOne) {
          Q.at++;
          keep('queue', Q);
          moved = true;
          show(text);
        } else drawOne(a.product, text + (next && lastOne ? ' ' + word('js_fix_end') : ''));
      });
    }
    form.addEventListener('input', function () {
      dirty = true;
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      store(true);
    });
    fill($('fone'), [head, found, form]);
    // The field the finding is about is the one to type into.
    p.findings.forEach(function (f) {
      var i = FIELD[f.code] && form.querySelector('#wghs-f-' + FIELD[f.code]);
      if (i) i.parentNode.classList.add('hs-asked');
    });
    var first = form.querySelector('.hs-asked input, .hs-asked select');
    if (first && S.mayFix && moved) {
      first.focus({ preventScroll: true });
      if (first.select) first.select();
    }
    moved = false;
  }
  function bulk() {
    var what = el('select'),
      value = el('div', undefined, 'hs-bulkvalue'),
      input;
    $('fbn').textContent = many('js_many', Q.ids.length);
    var field =
      FIELD[now.code] && ['quantity', 'minimum', 'date_available'].indexOf(FIELD[now.code]) >= 0
        ? FIELD[now.code]
        : ['p_category', 'p_cat_off'].indexOf(now.code) >= 0
          ? 'category'
          : 'status';
    K.options(
      what,
      [
        ['status', word('entry_status')],
        ['quantity', word('entry_quantity')],
        ['minimum', word('entry_minimum')],
        ['date_available', word('entry_date_available')],
        ['category', word('js_fix_category')],
      ],
      field
    );
    what.setAttribute('aria-label', word('text_bulk'));
    function drawValue() {
      input = el(what.value === 'status' || what.value === 'category' ? 'select' : 'input');
      input.setAttribute('aria-label', what.selectedOptions[0].text);
      if (what.value === 'status')
        K.options(input, [
          ['1', word('js_fix_yes')],
          ['0', word('js_fix_no')],
        ]);
      if (what.value === 'date_available') {
        input.type = 'date';
        input.value = new Date().toISOString().slice(0, 10);
      }
      if (what.value === 'quantity' || what.value === 'minimum') {
        input.inputMode = 'numeric';
        input.value = what.value === 'minimum' ? '1' : '';
      }
      if (what.value === 'category') {
        var put = function () {
          K.options(
            input,
            categories.map(function (c) {
              return [String(c[0]), c[1]];
            })
          );
        };
        if (categories) put();
        else
          ask('categories').then(function (a) {
            if (!a.error) {
              categories = a.categories;
              put();
            }
          });
      }
      fill(value, [input]);
    }
    what.addEventListener('change', function () {
      drawValue();
      drawDo();
    });
    var out = el('div', undefined, 'hs-bulkout'),
      doit = el('div', undefined, 'rs-acts'),
      busy = false;
    out.setAttribute('role', 'status');
    function drawDo() {
      fill(out, []);
      fill(doit, [button(word('js_fix_see'), see, '', 'fa-eye')]);
    }
    function drawn(v) {
      if (Array.isArray(v))
        return (
          v
            .map(function (id) {
              var x = (categories || []).filter(function (y) {
                return y[0] === id;
              })[0];
              return x ? x[1].split(' > ').pop() : id;
            })
            .join(', ') || word('js_empty')
        );
      return what.value === 'status' ? word(v === '1' ? 'js_fix_yes' : 'js_fix_no') : String(v);
    }
    // First what it would do: how many, which, before and after. Then the button that does it.
    function see() {
      var ids = Q.ids.slice(),
        at = 0,
        sum = { change: 0, same: 0, gone: 0, wrong: 0 },
        lines = [];
      (function next() {
        var some = ids.slice(at, at + 100);
        if (some.length) {
          ask('bulkPreview', { ids: some, field: what.value, value: input.value }).then(function (a) {
            if (a.error) {
              fill(out, [el('p', a.error, 'err')]);
              return;
            }
            Object.keys(sum).forEach(function (k) {
              sum[k] += a[k];
            });
            lines = lines.concat(a.rows);
            at += 100;
            next();
          });
          return;
        }
        if (sum.wrong) {
          fill(out, [el('p', word('error_wrong'), 'err')]);
          return;
        }
        fill(
          out,
          [el('p', word('js_fix_will', { change: num(sum.change), same: num(sum.same), gone: num(sum.gone) }))].concat(
            lines.slice(0, 8).map(function (l) {
              return add(
                el('div', undefined, 'hs-diff'),
                el('span', l[0], 'quiet'),
                el('del', drawn(l[1])),
                icon('fa-long-arrow-right'),
                el('ins', drawn(l[2]))
              );
            }),
            sum.change > 8 ? [el('p', word('js_fix_and', { n: num(sum.change - 8) }), 'quiet')] : []
          )
        );
        var acts = [];
        if (sum.change) acts.push(button(many('js_fix_do', sum.change), run, 'main', 'fa-check'));
        acts.push(button(word('button_cancel'), drawDo, 'bare'));
        fill(doit, acts);
      })();
    }
    function run() {
      if (busy) return;
      busy = true;
      doit.querySelectorAll('button').forEach(function (b) {
        b.disabled = true;
      });
      var ids = Q.ids.slice(),
        at = 0,
        sum = { changed: 0, same: 0, gone: 0 },
        batch = '';
      (function next() {
        var some = ids.slice(at, at + 100);
        if (!some.length) {
          busy = false;
          drawDo();
          done();
          return;
        }
        fill(out, [el('p', word('js_fix_changing', { n: num(at), all: num(ids.length) }), 'quiet')]);
        ask('bulk', { ids: some, field: what.value, value: input.value, batch: batch }).then(function (a) {
          if (a.error) {
            busy = false;
            drawDo();
            fill(out, [el('p', a.error + ' ' + many('js_fix_changed', sum.changed), 'err')]);
            last = null;
            changes();
            return;
          }
          ['changed', 'same', 'gone'].forEach(function (k) {
            sum[k] += a[k];
          });
          batch = a.batch;
          at += 100;
          next();
        });
      })();
      function done() {
        last = null;
        dirty = false;
        changes();
        show();
        out.append(
          el('p', word('js_fix_result', { changed: num(sum.changed), same: num(sum.same), gone: num(sum.gone) }))
        );
        if (sum.changed)
          out.append(
            button(
              word('js_undo'),
              function (e) {
                e.currentTarget.disabled = true;
                ask('undo', { batch: batch }).then(function (r) {
                  fill(out, [el('p', r.error || word('js_undone', r))]);
                  last = null;
                  changes();
                  show();
                });
              },
              '',
              'fa-undo'
            )
          );
      }
    }
    drawValue();
    drawDo();
    fill($('fbody'), [add(el('div', undefined, 'hs-bulk field'), what, value), doit, out]);
  }
  function changes() {
    if (!S.maySee) {
      $('fchanges-box').hidden = true;
      return;
    }
    ask('changes').then(function (a) {
      if (a.error) {
        fill($('fchanges'), [empty(a.error, '', 'fa-lock')]);
        return;
      }
      list(
        $('fchanges'),
        a.rows.map(function (c) {
          var all = Number(c.undone) >= Number(c.n),
            w = add(el('div', undefined, 'w'), el('b', Number(c.n) > 1 ? many('js_many', c.n) : c.name || '#' + c.id));
          Object.keys(c.after || {}).forEach(function (f) {
            var say2 = function (v) {
              if (Array.isArray(v))
                return v.length
                  ? v
                      .map(function (id) {
                        var x = (categories || []).filter(function (y) {
                          return y[0] === id;
                        })[0];
                        return x ? x[1].split(' > ').pop() : id;
                      })
                      .join(', ')
                  : word('js_empty');
              return f === 'status'
                ? word(v === '1' ? 'js_fix_yes' : 'js_fix_no')
                : v === ''
                  ? word('js_empty')
                  : String(v);
            };
            w.append(
              add(
                el('div', undefined, 'hs-diff'),
                el('span', word('entry_' + f), 'quiet'),
                el('del', say2(c.before[f])),
                icon('fa-long-arrow-right'),
                el('ins', say2(c.after[f]))
              )
            );
          });
          w.append(el('div', word('js_by', { date: c.made.slice(0, 16), name: c.username || '' }), 'quiet'));
          return add(
            el('li'),
            w,
            all
              ? el('span', word('js_was_undone'), 'rs-state')
              : S.mayFix
                ? twice(
                    word('js_undo'),
                    word('js_undo_sure'),
                    function () {
                      ask('undo', { batch: c.batch }).then(function (r) {
                        say(r.error || word('js_undone', r), r.error ? 'bad' : 'good');
                        last = null;
                        changes();
                        if (Q.ids.length && location.hash === '#fix') show();
                      });
                    },
                    'bare',
                    'fa-undo'
                  )
                : ''
          );
        }),
        empty(word('js_no_changes'), word('js_no_changes_text'), 'fa-history')
      );
    });
  }

  // ---- key ----
  $('support').addEventListener('click', function () {
    ask('support').then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      $('supporttext').parentNode.hidden = false;
      $('supporttext').value = a.text;
      $('supporttext').focus();
      $('supporttext').select();
      $('kept').textContent = word('js_kept', { size: size(a.size.tables), copies: size(a.size.copies) });
      if (navigator.clipboard)
        navigator.clipboard.writeText(a.text).then(
          function () {
            say(word('js_copied'));
          },
          function () {}
        );
    });
  });
  $('csv').href = S.urls.csv;
  if (!S.canChange) {
    say(word('js_read_only'), 'info');
  }
  go();
});
