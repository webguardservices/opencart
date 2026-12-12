// WebGuard Email. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var setup = document.getElementById('wgms-setup');
  if (!setup) return;
  var S = JSON.parse(setup.textContent),
    root = document.getElementById('wgms'),
    K = WebGuardKit(S, root, 'wgms');
  var $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    mark = K.mark,
    empty = K.empty;
  var TABS = ['now', 'emails', 'automatic', 'people', 'delivery', 'settings'],
    ALIAS = { campaigns: 'emails', overview: 'now', block: 'settings', key: 'settings', flows: 'automatic' },
    tab = 'now',
    span = 30,
    turn = {},
    lang = document.documentElement.lang || 'en';
  span = [7, 30, 90].indexOf(Number(lasting('days'))) >= 0 ? Number(lasting('days')) : 30;

  // ---- small things ----
  // A choice that is remembered in this browser.
  function lasting(name, value) {
    try {
      if (value === undefined) return localStorage.getItem('wgms-' + name);
      localStorage.setItem('wgms-' + name, value);
    } catch (e) {
      return null;
    }
  }
  function n(v) {
    return Number(v).toLocaleString();
  }
  // "one|many" by the number n.
  function many(key, v, values) {
    var t = word(key, Object.assign({ n: n(v) }, values)).split('|');
    return Number(v) === 1 || t.length < 2 ? t[0] : t[1];
  }
  function period() {
    return word('js_days_' + span);
  }
  function pad(v) {
    return (v < 10 ? '0' : '') + v;
  }
  // Times are those of the clock of the store, as in the other tools.
  function zone(t) {
    var z = 0;
    S.zones.forEach(function (x) {
      if (x[0] <= t) z = x[1];
    });
    return z;
  }
  function local(t) {
    return new Date((Number(t) + zone(t)) * 1000);
  }
  function day(t) {
    var o = { month: 'short', day: 'numeric', timeZone: 'UTC' };
    if (local(t).getUTCFullYear() !== local(Date.now() / 1000).getUTCFullYear()) o.year = 'numeric';
    return local(t).toLocaleDateString(lang, o);
  }
  function when(t) {
    var d = local(t),
      same = function (x) {
        return d.toISOString().slice(0, 10) === local(x).toISOString().slice(0, 10);
      },
      c = pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()),
      now = Date.now() / 1000;
    return same(now)
      ? word('js_today', { time: c })
      : same(now + 86400)
        ? word('js_tomorrow', { time: c })
        : day(t) + ', ' + c;
  }
  // A time typed in a field, as seconds.
  function typed(value) {
    var t = Date.parse(value + ':00Z') / 1000;
    return Math.round(t - zone(t - zone(t)));
  }
  function ago(t) {
    var s = Math.max(0, Date.now() / 1000 - t);
    return s < 90
      ? word('js_ago_now')
      : s < 5400
        ? many('js_ago_min', Math.round(s / 60))
        : s < 129600
          ? many('js_ago_h', Math.round(s / 3600))
          : day(t);
  }
  function stamp(text) {
    return String(text).slice(0, 10);
  }
  function wait(min) {
    return min >= 1440 && min % 1440 === 0
      ? many('js_w_day', min / 1440)
      : min >= 60 && min % 60 === 0
        ? many('js_w_hour', min / 60)
        : min
          ? many('js_w_min', min)
          : word('js_w_none');
  }
  function info(text, cls) {
    return el('div', text, cls || 'quiet');
  }
  function list(box, rows, none) {
    fill(box, [rows.length ? add.apply(null, [el('ul', undefined, 'rs-saved')].concat(rows)) : none]);
  }
  function bones(box, k) {
    if (!box.children.length) fill(box, K.bones(k || 3));
  }
  // OpenCart's admin has a base address. A place on this page needs the whole one, or it leads to the dashboard.
  function place(href) {
    return K.href(href);
  }
  function link(text, href, cls, pic) {
    var a = el('a', undefined, 'btn2' + (cls ? ' ' + cls : ''));
    a.href = place(href);
    if (pic) a.append(icon(pic));
    a.append(el('span', text));
    return a;
  }
  function numberButton(text, action, cls) {
    var b = el('button', text, 'ms-n' + (cls ? ' ' + cls : ''));
    b.type = 'button';
    b.addEventListener('click', action);
    return b;
  }
  var say = K.say;
  // Asks on the button itself. A double click is one click.
  function twice(text, sure, action, pic, cls) {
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
          b.classList.add('ms-sure');
        },
        cls || 'bare danger',
        pic
      );
    function back() {
      asked = 0;
      b.lastChild.textContent = text;
      b.classList.remove('ms-sure');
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
  // What is only perhaps so: a small mark, and the reason on opening.
  function could(reason) {
    return add(
      el('details', undefined, 'ms-could'),
      add(el('summary'), el('span', word('js_could'), 'rs-state could')),
      el('p', word('js_could_needs') + ' ' + (reason || ''), 'quiet')
    );
  }
  // What a busy person does not need at first.
  function more(nodes, name) {
    return add.apply(
      null,
      [el('details', undefined, 'ms-detail'), el('summary', name || word('js_details'))].concat(
        nodes.map(function (x) {
          return typeof x === 'string' ? el('p', x) : x;
        })
      )
    );
  }
  // How bad it is, in the three words all tools use.
  function grade(level) {
    var g = level === 'bad' ? 'urgent' : 'important';
    return el('span', word('js_gr_' + g), 'rs-state ms-gr ' + g);
  }
  function press(box, at) {
    box.querySelectorAll('button').forEach(function (x, i) {
      x.setAttribute('aria-pressed', String(i === at));
    });
  }
  function seg(box, options, value, choose) {
    fill(
      box,
      options.map(function (o, i) {
        var b = el('button', o[1]);
        b.type = 'button';
        b.setAttribute('aria-pressed', String(o[0] === value));
        b.addEventListener('click', function () {
          press(box, i);
          choose(o[0], b);
        });
        return b;
      })
    );
  }
  function field(label, input, help) {
    var f = el('div', undefined, 'field'),
      l = el('label', label);
    input.id = input.id || 'wgms-x' + Math.random().toString(36).slice(2);
    l.htmlFor = input.id;
    add(f, l, input);
    if (help) {
      var s = el('small', help, 'quiet');
      s.id = input.id + 'h';
      input.setAttribute('aria-describedby', s.id);
      f.append(s);
    }
    return f;
  }
  function tick(text, on, change) {
    var c = el('input');
    c.type = 'checkbox';
    c.checked = on;
    c.addEventListener('change', function () {
      change(c.checked, c);
    });
    return add(el('label', undefined, 'tick ms-tick'), c, text);
  }
  function tile(label, value, note, action, bad) {
    var b = el(action ? 'button' : 'div', undefined, 'rs-card ms-num' + (bad ? ' bad' : ''));
    if (action) {
      b.type = 'button';
      b.addEventListener('click', action);
    }
    return add(
      b,
      el('span', label, 't'),
      el('b', value),
      typeof note === 'string' ? el('span', note || ' ', 'q') : note
    );
  }
  // The same with more than one number that opens a list.
  function tiles2(label, value, action, notes, bad) {
    var v = el(action ? 'button' : 'b', value, 'v'),
      q = el('span', undefined, 'q');
    if (action) {
      v.type = 'button';
      v.setAttribute('aria-label', label + ', ' + value);
      v.addEventListener('click', action);
    }
    add.apply(null, [q].concat(notes));
    return add(el('div', undefined, 'rs-card ms-num' + (bad ? ' bad' : '')), el('span', label, 't'), v, q);
  }

  // ---- asking the store ----
  // A large store is read in portions before numbers about orders and customers can be said.
  var readings = 0;
  function ask(action, data) {
    return K.ask(action, data).then(function (a) {
      if (!a || a.reading === undefined) {
        if (readings) {
          readings = 0;
          $('reading').hidden = true;
        }
        if (a && !a.error) $('asof').textContent = word('js_asof', { time: K.clock() });
        return a;
      }
      readings++;
      $('reading').textContent = word('js_reading', { n: n(a.reading) });
      $('reading').hidden = false;
      if (readings > 400) {
        readings = 0;
        $('reading').hidden = true;
        return { error: word('js_failed') };
      }
      return new Promise(function (go) {
        setTimeout(go, 250);
      }).then(function () {
        return ask(action, data);
      });
    });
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
      done(a);
    });
  }
  var busy = {};
  function change(action, data, done) {
    if (busy[action]) return;
    busy[action] = true;
    ask(action, data).then(function (a) {
      busy[action] = false;
      if (a.error) {
        say(a.error, 'bad');
        return;
      }
      if (done) done(a);
    });
  }
  function answerWord(kind) {
    return S.text['js_a_' + kind] !== undefined ? word('js_a_' + kind) : word('js_a_other');
  }
  function why(w) {
    return S.text['js_why_' + w] !== undefined ? word('js_why_' + w) : w;
  }
  function reason(r) {
    return S.text['js_reason_' + r] !== undefined ? word('js_reason_' + r) : r;
  }

  // ---- dialog and drawer ----
  var act = null,
    after = null;
  function dialog(title, nodes, go, action, done, cls) {
    $('dtitle').textContent = title;
    fill($('dbody'), nodes);
    $('derror').hidden = true;
    act = action;
    after = done;
    $('dialog').className = cls || '';
    var cancel = button(
        word(go ? 'button_cancel' : 'button_close'),
        function () {
          $('dialog').close();
        },
        go ? '' : 'main'
      ),
      yes = null;
    if (go) {
      yes = el('button', go, 'btn2 main');
      yes.type = 'submit';
      yes.id = 'wgms-dgo';
    }
    fill($('dacts'), [cancel].concat(yes ? [yes] : []));
    if (!$('dialog').open) $('dialog').showModal();
    return yes;
  }
  function problem(text) {
    $('derror').textContent = text;
    $('derror').hidden = !text;
    if (text) $('derror').scrollIntoView({ block: 'nearest' });
  }
  $('dialog')
    .querySelector('form')
    .addEventListener('submit', function (e) {
      e.preventDefault();
      var b = $('dgo');
      if (!act || !b || b.disabled) return;
      b.disabled = true;
      problem('');
      act().then(function (a) {
        b.disabled = false;
        if (!a || a.error) {
          if (a && a.error) problem(a.error);
          return;
        }
        $('dialog').close();
        if (after) after(a);
      });
    });
  // A list at the side. load(page) answers {rows, count}; draw(row) makes a line.
  function drawer(title, sub, load, draw, none) {
    $('rtitle').textContent = title;
    fill($('rsub'), [sub || '']);
    fill($('rmessage'), []);
    fill($('rbody'), K.bones(5));
    if (!$('drawer').open) $('drawer').showModal();
    $('drawer').scrollTop = 0;
    $('rtitle').focus();
    var ul = el('ul', undefined, 'rs-saved'),
      page = 0,
      mine = (turn.drawer = (turn.drawer || 0) + 1);
    (function next() {
      load(page).then(function (a) {
        if (mine !== turn.drawer) return;
        if (a.error) {
          fill($('rbody'), [add(el('div', undefined, 'ms-pad'), mark('bad', a.error))]);
          return;
        }
        if (a.sub) fill($('rsub'), [].concat(a.sub));
        if (!a.count) {
          fill($('rbody'), [empty(none || word('js_none_here'), '')]);
          return;
        }
        var first = ul.children.length;
        a.rows.forEach(function (r) {
          ul.append(draw(r));
        });
        page++;
        fill(
          $('rbody'),
          [ul].concat(
            ul.children.length < a.count
              ? [
                  add(
                    el('div', undefined, 'rs-acts ms-more'),
                    button(word('js_more'), next),
                    el('span', word('js_shown', { n: n(ul.children.length), all: n(a.count) }), 'quiet')
                  ),
                ]
              : [add(el('p', many('js_all_shown', a.count), 'quiet ms-more'))]
          )
        );
        // The keyboard goes on where the new lines begin.
        if (first && ul.children[first]) {
          var f = ul.children[first].querySelector('button,a');
          if (f) f.focus();
        }
      });
    })();
  }
  $('rclose').addEventListener('click', function () {
    $('drawer').close();
  });
  $('drawer').addEventListener('click', function (e) {
    if (e.target === $('drawer')) $('drawer').close();
  });
  var afterDrawer = null;
  $('drawer').addEventListener('close', function () {
    turn.drawer = (turn.drawer || 0) + 1;
    if (afterDrawer) {
      var f = afterDrawer;
      afterDrawer = null;
      f();
    }
  });

  // ---- lists behind numbers ----
  function stateOf(m) {
    var kind = m.status === 'sent' ? 'good' : m.status === 'failed' ? 'bad' : 'info';
    return el('span', word('js_m_' + m.status), 'rs-state ' + kind);
  }
  function mailName(m) {
    return m.flow
      ? word('js_flow_' + m.flow) + (m.step ? ', ' + word('js_email_n', { n: m.step + 1 }) : '')
      : m.name || word('js_removed');
  }
  function mailLine(m, inPerson) {
    var w = el('div', undefined, 'w'),
      facts = el('div', undefined, 'quiet'),
      said = '';
    if (inPerson || !S.may.people || !m.person) w.append(el('b', m.subject || m.email));
    else
      w.append(
        numberButton(
          m.email || word('js_removed'),
          function () {
            person(m.person);
          },
          'name'
        )
      );
    facts.textContent =
      (inPerson ? '' : m.subject ? m.subject + ' · ' : '') +
      mailName(m) +
      (m.coupon ? ' · ' + word('js_coupon', { code: m.coupon }) : '');
    w.append(facts);
    if (m.status === 'failed' || m.status === 'unsure' || (m.status === 'waiting' && m.tries)) {
      said = answerWord(m.answer || 'other');
      w.append(
        info(said + (m.status === 'waiting' ? ' ' + word('js_next_try', { time: when(m.next) }) : ''), 'ms-said')
      );
      if (m.problem) w.append(more([word('js_said', { text: m.problem })]));
    }
    if (m.status === 'left') w.append(info(why(m.answer), 'ms-said'));
    var li = add(
      el('li', undefined, 'ms-line'),
      w,
      add(el('div', undefined, 'ms-end'), stateOf(m), m.at ? info(when(m.at)) : '')
    );
    if (m.status === 'failed' && S.canChange)
      li.append(
        add(
          el('div', undefined, 'rs-acts'),
          button(word('js_again'), function (e) {
            var b = e.currentTarget;
            b.disabled = true;
            ask('resend', { id: m.id }).then(function (a) {
              if (a.error) {
                b.disabled = false;
                if ($('drawer').open) fill($('rmessage'), [add(el('div', undefined, 'rs-say'), mark('bad', a.error))]);
                else say(a.error, 'bad');
                return;
              }
              b.lastChild.textContent = word('js_again_done');
            });
          })
        )
      );
    return li;
  }
  function mails(what, title, more) {
    drawer(
      title,
      more && more.all ? '' : period(),
      function (p) {
        return ask('mails', Object.assign({ what: what, days: span, page: p }, more));
      },
      function (m) {
        return mailLine(m);
      },
      word('js_no_mails')
    );
  }
  function orders(title) {
    drawer(
      title,
      '',
      function (p) {
        return ask('orders', { days: span, page: p }).then(function (a) {
          if (!a.error)
            a.sub = [
              el(
                'span',
                word('js_money_sub', {
                  sum: a.sum,
                  orders: many('js_orders', a.count),
                  within: many('js_w_day', a.within),
                })
              ),
              could(word('js_could_orders')),
            ];
          return a;
        });
      },
      function (o) {
        var a = el('a', word('js_order', { id: o.id }), 'ms-n name');
        a.href = S.order + '&order_id=' + o.id;
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            a,
            info(o.name + ', ' + o.email),
            info(word('js_after_mail', { subject: o.subject, time: when(o.sent) }))
          ),
          add(el('div', undefined, 'ms-end'), el('b', o.text), info(when(o.when)))
        );
      },
      word('js_no_orders')
    );
  }
  function dueText(x) {
    return S.hold ? word('js_held') : x.due * 1000 <= Date.now() ? word('js_due_now') : when(x.due);
  }
  function nextLine(x, gone) {
    if (x.kind === 'campaign')
      return add(
        el('li'),
        icon('fa-paper-plane-o'),
        add(
          el('div', undefined, 'w'),
          el('b', x.name),
          info(word(x.status === 'sending' ? 'js_sending_left' : 'js_one_time', { n: n(x.people) }))
        ),
        add(el('div', undefined, 'ms-end'), info(dueText(x), 'ms-due'))
      );
    var acts =
      S.canChange && gone
        ? add(
            el('div', undefined, 'rs-acts'),
            button(
              word('js_skip'),
              function (e) {
                var b = e.currentTarget,
                  li = b.closest('li');
                b.disabled = true;
                ask('skip', { id: x.id }).then(function (a) {
                  if (a.error) {
                    b.disabled = false;
                    fill($('rmessage'), [add(el('div', undefined, 'rs-say'), mark('bad', a.error))]);
                    return;
                  }
                  var f = (li.nextElementSibling || li.previousElementSibling || $('drawer')).querySelector('button');
                  li.remove();
                  if (f) f.focus();
                });
              },
              'bare'
            )
          )
        : '';
    return add(
      el('li'),
      icon(FLOW[x.kind]),
      add(
        el('div', undefined, 'w'),
        numberButton(
          x.email,
          function () {
            person(x.person);
          },
          'name'
        ),
        info(
          word('js_flow_' + x.kind) + ', ' + word('js_email_n', { n: x.step }) + (x.test ? ' · ' + word('js_test') : '')
        )
      ),
      add(el('div', undefined, 'ms-end'), info(dueText(x), 'ms-due')),
      acts
    );
  }
  function waiting(flow) {
    drawer(
      word('js_waiting'),
      word('js_waiting_sub'),
      function (p) {
        return ask('next', { page: p, flow: flow || '' }).then(function (a) {
          if (!a.error) {
            a.rows = a.rows.filter(function (x) {
              return x.kind !== 'campaign';
            });
          }
          return a;
        });
      },
      function (x) {
        return nextLine(x, true);
      },
      word('js_nobody_waits')
    );
    if (flow)
      afterDrawer = function () {
        automatic(true);
      };
  }

  // One person.
  function person(id) {
    $('rtitle').textContent = word('js_person');
    fill($('rsub'), []);
    fill($('rmessage'), []);
    fill($('rbody'), K.bones(4));
    if (!$('drawer').open) $('drawer').showModal();
    $('drawer').scrollTop = 0;
    var mine = (turn.drawer = (turn.drawer || 0) + 1);
    ask('person', { id: id }).then(function (p) {
      if (mine !== turn.drawer) return;
      if (p.error) {
        fill($('rbody'), [add(el('div', undefined, 'ms-pad'), mark('bad', p.error))]);
        return;
      }
      $('rtitle').textContent = p.email;
      $('rsub').textContent = p.name;
      $('rtitle').focus();
      var facts = [
        [word('js_f_state'), word('js_p_' + p.status) + (p.status === 'out' && p.gone ? ', ' + stamp(p.gone) : '')],
        [word('js_f_from'), word('js_source_' + p.source) + ', ' + stamp(p.added)],
      ];
      if (p.reason) facts.push([word('js_f_reason'), reason(p.reason)]);
      if (p.note) facts.push([word('js_f_note'), p.note]);
      if (p.bad)
        facts.push([
          word('js_f_bad'),
          word('js_bad_text') + (p.badtext ? ' ' + word('js_said', { text: p.badtext }) : ''),
        ]);
      var dl = el('dl', undefined, 'ms-facts');
      facts.forEach(function (f) {
        add(dl, el('dt', f[0]), el('dd', f[1]));
      });
      var acts = el('div', undefined, 'rs-acts'),
        act = function (what, b) {
          b.disabled = true;
          ask('setSubscriber', { id: p.id, do: what }).then(function (a) {
            b.disabled = false;
            if (a.error) {
              fill($('rmessage'), [add(el('div', undefined, 'rs-say'), mark('bad', a.error))]);
              return;
            }
            if (what === 'delete') {
              $('drawer').close();
              say(word('js_deleted'));
            } else person(id);
            if (tab === 'people') people();
          });
        };
      if (S.canChange) {
        if (p.bad)
          acts.append(
            button(word('js_try_again'), function (e) {
              act('good', e.currentTarget);
            })
          );
        if (p.status !== 'out')
          acts.append(
            twice(
              word('js_unsubscribe'),
              word('js_unsubscribe_sure'),
              function (b) {
                act('out', b);
              },
              '',
              ' '
            )
          );
      }
      if (S.customer && p.customers.length)
        acts.append(link(word('js_customer'), S.customer + '&customer_id=' + p.customers[0], 'bare', 'fa-user'));
      if (S.canChange)
        acts.append(
          twice(
            word('js_delete_person'),
            word('js_delete_person_sure'),
            function (b) {
              act('delete', b);
            },
            'fa-trash-o'
          )
        );
      var parts = [
        add(
          el('div', undefined, 'ms-pad'),
          dl,
          acts,
          S.canChange ? el('p', word('js_delete_person_help'), 'quiet ms-under') : ''
        ),
      ];
      if (p.runs.length)
        parts.push(
          el('h3', word('js_flows_of'), 'ms-h3'),
          add.apply(
            null,
            [el('ul', undefined, 'rs-saved')].concat(
              p.runs.map(function (r) {
                return add(
                  el('li'),
                  icon(FLOW[r.kind]),
                  add(
                    el('div', undefined, 'w'),
                    el('b', word('js_flow_' + r.kind)),
                    info(
                      r.status === 'wait'
                        ? word('js_run_wait', { n: r.step + 1, time: when(r.due) })
                        : r.status === 'done'
                          ? word('js_run_done')
                          : why(r.reason)
                    )
                  ),
                  add(el('div', undefined, 'ms-end'), info(when(r.changed)))
                );
              })
            )
          )
        );
      parts.push(
        el('h3', word('js_mails_of', { n: n(p.mails.count) }), 'ms-h3'),
        p.mails.count
          ? add.apply(
              null,
              [el('ul', undefined, 'rs-saved')].concat(
                p.mails.rows.map(function (m) {
                  return mailLine(m, true);
                })
              )
            )
          : add(el('p', word('js_no_mails'), 'quiet ms-pad'))
      );
      if (p.mails.count > p.mails.rows.length)
        parts.push(el('p', word('js_shown', { n: n(p.mails.rows.length), all: n(p.mails.count) }), 'quiet ms-more'));
      fill($('rbody'), parts);
    });
  }

  // ---- tabs ----
  var FLOW = {
      cart: 'fa-shopping-cart',
      welcome: 'fa-hand-peace-o',
      after: 'fa-cube',
      back: 'fa-heart-o',
      review: 'fa-star-o',
    },
    STATES = ['active', 'pending', 'out', 'bad'],
    editor;
  root.querySelectorAll('a[href^="#"]').forEach(function (a) {
    var to = a.getAttribute('href').slice(1);
    a.dataset.go = to;
    a.href = place('#' + to);
  });
  function page(id, current) {
    root.querySelectorAll('[data-page]').forEach(function (p) {
      p.hidden = p.dataset.page !== id;
    });
    root.querySelectorAll('[data-tab]').forEach(function (a) {
      if (a.dataset.tab === current) {
        a.setAttribute('aria-current', 'page');
        a.parentNode.scrollLeft = Math.max(0, a.offsetLeft - 60);
      } else a.removeAttribute('aria-current');
    });
    $('bar').hidden = ['now', 'automatic', 'delivery'].indexOf(id) < 0;
  }
  var here = location.hash;
  function address(hash, fresh) {
    try {
      if (fresh && '#' + hash !== here) history.pushState(null, '', place('#' + hash));
      else history.replaceState(null, '', place('#' + hash));
      here = '#' + hash;
    } catch (e) {
      /* the address stays */
    }
  }
  // Settings and lists that were typed and not saved.
  var typed = {};
  ['sendset', 'blockbox', 'wordbox', 'limits', 'statebox', 'bringbox'].forEach(function (x) {
    ['input', 'change'].forEach(function (e) {
      $(x).addEventListener(e, function (ev) {
        if (!ev.target.closest('.rs-seg')) typed[x] = true;
      });
    });
  });
  function leave() {
    if (editor && !editor.leave()) return false;
    if (Object.keys(typed).length && !window.confirm(word('js_unsaved'))) return false;
    typed = {};
    return true;
  }
  window.addEventListener('beforeunload', function (e) {
    if (Object.keys(typed).length) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
  function go(next, part, quiet) {
    tab = TABS.indexOf(next) < 0 ? 'now' : next;
    chosen = tab === 'automatic' && FLOW[part] ? part : '';
    typed = {};
    if (tab === 'people' && part !== undefined) pstatus = STATES.indexOf(part) >= 0 ? part : '';
    page(tab, tab);
    if (!quiet) address(tab + (chosen ? '/' + chosen : tab === 'people' && pstatus ? '/' + pstatus : ''), true);
    ({ now: now, emails: emails, automatic: automatic, people: people, delivery: delivery, settings: settings })[tab]();
    window.scrollTo(0, 0);
  }
  function fromAddress() {
    here = location.hash;
    var at = here.slice(1).split('/');
    go(ALIAS[at[0]] || at[0], at[1], true);
    if (at[0] === 'campaigns') $('starts').scrollIntoView({ block: 'center' });
    if (at[0] === 'emails' && Number(at[1])) openEmail(Number(at[1]));
  }
  function openEmail(id) {
    ask('campaign', { id: id }).then(function (m) {
      if (m.error) say(m.error, 'bad');
      else editor.campaign(m);
    });
  }
  root.querySelectorAll('[data-go]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      if (!leave()) return;
      editor.close();
      say('');
      go(a.dataset.go, '');
    });
  });
  window.addEventListener('popstate', function () {
    if (location.hash === here) return;
    if (!leave()) {
      try {
        history.pushState(null, '', place(here));
      } catch (e) {
        /* stays */
      }
      return;
    }
    editor.close();
    say('');
    $('drawer').close();
    $('dialog').close();
    fromAddress();
  });
  $('asof').after(
    button(
      word('js_refresh'),
      function () {
        if (!leave()) return;
        say('');
        fits = {};
        lookedAt = 0;
        go(tab, chosen || undefined);
      },
      'bare',
      'fa-refresh'
    )
  );
  seg(
    $('span'),
    [7, 30, 90].map(function (d) {
      return [d, word('js_days_' + d)];
    }),
    span,
    function (d) {
      if (!leave()) {
        press($('span'), [7, 30, 90].indexOf(span));
        return;
      }
      span = d;
      lasting('days', String(d));
      go(tab, chosen || undefined);
    }
  );
  $('new').addEventListener('click', function () {
    if (!leave()) return;
    editor.close();
    say('');
    go('emails');
    $('starts').scrollIntoView({ block: 'center' });
    $('starts').querySelector('button').focus();
  });

  // ---- nothing goes out until the owner has answered ----
  function hold(h) {
    S.hold = h;
    if (!h) {
      fill($('hold'), []);
      return;
    }
    var acts = el('div', undefined, 'rs-acts'),
      text = [];
    var tell = function (what, b) {
      b.disabled = true;
      ask('hold', { what: what }).then(function (a) {
        b.disabled = false;
        if (a.error) {
          say(a.error, 'bad');
          return;
        }
        hold(null);
        say(word('js_h_done_' + what));
        go(tab, chosen || undefined);
      });
    };
    if (h.why === 'place')
      h.changed.forEach(function (c) {
        text.push(word('js_h_changed_' + c.what, c));
      });
    else if (h.why !== 'copy')
      text.push(word('js_h_' + h.why + '_text', { time: h.last ? when(h.last) : word('js_never') }));
    if (h.why === 'place' && !text.length) text.push(word('js_h_place_text'));
    if (h.why !== 'copy') text.push(h.waits ? many('js_h_waits', h.waits) : word('js_h_waits_none'));
    if (h.again) text.push(many('js_h_again', h.again));
    if (S.canChange && S.may.people) {
      if (h.why === 'place' || h.why === 'copy') {
        acts.append(
          twice(
            word('js_h_here'),
            word('js_h_here_sure'),
            function (b) {
              tell('here', b);
            },
            '',
            h.why === 'place' ? 'main' : ' '
          )
        );
        if (h.why === 'place')
          acts.append(
            button(word('js_h_is_copy'), function (e) {
              tell('copy', e.currentTarget);
            })
          );
      } else {
        acts.append(
          button(
            word('js_h_drop'),
            function (e) {
              tell('drop', e.currentTarget);
            },
            'main'
          )
        );
        if (h.why === 'late')
          acts.append(
            twice(
              word('js_h_send'),
              word('js_h_send_sure'),
              function (b) {
                tell('send', b);
              },
              '',
              ' '
            )
          );
      }
    }
    fill($('hold'), [
      add(
        el('section', undefined, 'rs-card ms-hold ' + (h.why === 'copy' ? 'copy' : '')),
        icon(h.why === 'copy' ? 'fa-clone' : 'fa-pause'),
        add(el('div', undefined, 'w'), el('h2', word('js_h_' + h.why)), el('p', text.join(' '), 'quiet')),
        acts
      ),
    ]);
  }

  // ---- now ----
  function hero(kind, title, text) {
    var state = { bad: 'urgent', warn: 'check', good: 'good', could: 'check', info: 'later' }[kind];
    return add(
      el('div', undefined, 'ms-answer ' + (kind || 'start')),
      icon(
        {
          bad: 'fa-exclamation',
          warn: 'fa-info',
          could: 'fa-question',
          info: 'fa-clock-o',
          good: 'fa-check',
        }[kind] || 'fa-paper-plane-o'
      ),
      add(
        el('div', undefined, 'ms-says'),
        add(
          el('div', undefined, 'ms-headline'),
          el('h2', title),
          state
            ? el('span', word(state === 'later' ? 'js_level_unknown' : 'js_st_' + state), 'rs-state ms-st ' + state)
            : ''
        ),
        text ? el('p', text, 'quiet') : ''
      )
    );
  }
  function wrong(x) {
    var said = '';
    var text = word('js_x_' + x.id + '_text', {
      n: n(x.n || 0),
      text: x.text || '',
      time: x.at ? when(x.at) : word('js_never'),
    });
    if (x.id === 'server') {
      text = answerWord(x.answer);
      said = x.text ? word('js_said', { text: x.text }) : '';
    }
    if (x.id === 'delivery')
      text = word('js_d_' + x.finding + '_title') + (x.n > 1 ? ' ' + many('js_and_more', x.n - 1) : '');
    var li = el('li', undefined, x.level);
    li.dataset.fix = x.id;
    return add(
      li,
      icon(x.level === 'bad' ? 'fa-exclamation-circle' : 'fa-info-circle'),
      add(
        el('div', undefined, 'w'),
        add(el('div', undefined, 'ms-title'), el('b', many('js_x_' + x.id, x.n || 1)), grade(x.level)),
        info(text),
        said ? more([said]) : ''
      ),
      x.id === 'hold'
        ? ''
        : add(
            el('div', undefined, 'rs-acts'),
            button(
              word('js_x_' + x.id + '_go'),
              function () {
                if (x.tab === 'unsure') mails('unsure', word('js_m_unsure'));
                else go(x.tab);
              },
              x.level === 'bad' ? 'main' : ''
            ),
            K.fixit({ text: many('js_x_' + x.id, x.n || 1), detail: text })
          )
    );
  }
  function maybe(x) {
    return add(
      el('li', undefined, 'could'),
      icon('fa-question-circle'),
      add(
        el('div', undefined, 'w'),
        add(
          el('div', undefined, 'ms-title'),
          el('b', word(x.id === 'others' ? 'js_x_others' : 'js_d_' + x.finding + '_title')),
          could(word(x.id === 'others' ? 'js_could_others' : 'js_could_' + x.finding))
        )
      ),
      add(
        el('div', undefined, 'rs-acts'),
        button(word(x.id === 'others' ? 'js_x_others_go' : 'js_x_delivery_go'), function () {
          go(x.tab, x.id === 'others' ? 'cart' : undefined);
        })
      )
    );
  }
  function now() {
    bones($('hero'), 2);
    if (!$('tiles').children.length) fill($('tiles'), K.bones(4, 'tall'));
    get('now', { days: span }, function (a) {
      var all = a.counts.sent + a.counts.failed + a.counts.unsure,
        bad = a.problems.filter(function (x) {
          return x.level === 'bad';
        }).length,
        kind,
        title,
        text,
        took = many(a.engine === 'mail' ? 'js_took_mail' : 'js_took', all, {
          sent: n(a.counts.sent),
          all: n(all),
          days: period(),
        }),
        none = word(a.first ? 'js_first_text' : 'js_nothing_text'),
        others = a.problems.length - bad;
      hold(a.hold);
      if (a.problems.length) {
        kind = bad ? 'bad' : 'warn';
        title = bad ? many('js_urgent', bad) : many('js_check', others);
        text = [bad && others ? many('js_and_check', others) : '', all ? took : none].filter(Boolean).join(' ');
      } else if (!all) {
        kind = '';
        title = word(a.first ? 'js_first' : 'js_nothing', { days: period() });
        text = none;
      } else {
        kind = 'good';
        title = word('js_fine');
        text = took;
      }
      fill(
        $('hero'),
        [hero(kind, title, text)].concat(
          a.problems.length || a.could.length
            ? [add.apply(null, [el('ul', undefined, 'rs-saved')].concat(a.problems.map(wrong), a.could.map(maybe)))]
            : []
        )
      );
      if (a.on.length)
        $('hero').append(
          el(
            'p',
            word('js_on_now', {
              list: a.on
                .map(function (f) {
                  return word('js_flow_' + f.kind) + (f.status === 'test' ? ' (' + word('js_test') + ')' : '');
                })
                .join(', '),
            }),
            'quiet ms-foot2'
          )
        );
      var open = S.may.people,
        tiles = [],
        to = function (s, d) {
          return function () {
            psince = d;
            preason = '';
            $('pfind').value = '';
            fill($('people'), []);
            fill($('pchips'), []);
            go('people', s);
          };
        },
        notes = [many('js_tile_fresh', a.people.fresh), many('js_tile_left', a.people.left)];
      if (all)
        tiles.push(
          tile(
            word('js_tile_sent'),
            n(a.counts.sent),
            period(),
            open
              ? function () {
                  mails('sent', word('js_tile_sent'));
                }
              : null
          ),
          tiles2(
            word('js_tile_failed'),
            n(a.counts.failed),
            open
              ? function () {
                  mails('failed', word('js_tile_failed'));
                }
              : null,
            a.counts.unsure && open
              ? [
                  numberButton(many('js_tile_unsure', a.counts.unsure), function () {
                    mails('unsure', word('js_m_unsure'));
                  }),
                ]
              : [period()],
            a.counts.failed
          )
        );
      tiles.push(
        tiles2(word('js_tile_people'), n(a.people.active), open ? to('active', 0) : null, [
          open ? numberButton(notes[0], to('active', span)) : notes[0],
          ', ',
          open ? numberButton(notes[1], to('out', span)) : notes[1],
          ' ' + word('js_in', { days: period() }),
        ])
      );
      if (a.money && all)
        tiles.push(
          tiles2(
            word('js_tile_money'),
            many('js_orders', a.money.orders),
            open
              ? function () {
                  orders(word('js_tile_money'));
                }
              : null,
            [word('js_tile_within', { days: many('js_w_day', a.within) }), could(word('js_could_orders'))]
          )
        );
      fill($('tiles'), tiles);
      $('tiles').hidden = a.first && !a.people.active && !a.people.left;
      $('tiles').classList.toggle('few', tiles.length === 1);
      $('chartcard').hidden = !a.counts.sent;
      $('readycard').hidden = !a.first;
      if (a.counts.sent)
        K.timeChart(
          $('chart'),
          a.days.map(function (d) {
            return {
              label: new Date(d.day + 'T12:00:00').toLocaleDateString(lang, { month: 'short', day: 'numeric' }),
              full: d.day,
              value: d.value,
              text: n(d.value),
            };
          }),
          false,
          word('text_chart')
        );
      $('nextcard').hidden = a.first && a.next !== null && !a.next.rows.length;
      $('nowtwo').hidden = !a.counts.sent && $('nextcard').hidden;
      $('nowtwo').classList.toggle('one', !a.counts.sent);
      if (a.next === null) {
        fill($('next'), [empty(word('js_no_right'), '', 'fa-lock')]);
        fill($('nextall'), []);
      } else {
        list(
          $('next'),
          a.next.rows.slice(0, 5).map(function (x) {
            return nextLine(x);
          }),
          empty(word('js_no_next'), word('js_no_next_text'), 'fa-calendar-o')
        );
        fill(
          $('nextall'),
          a.next.count
            ? [
                numberButton(many('js_people_wait', a.next.count), function () {
                  waiting();
                }),
              ]
            : []
        );
      }
      if (a.first) ready();
      $('counted').textContent = word('js_counted', { days: period() });
      $('countedorders').hidden = !a.within;
      $('countedorders').textContent = a.within
        ? word('js_counted_orders', { within: many('js_w_day', a.within) }) + ' ' + word('js_could_orders')
        : '';
    });
  }
  // Before the first email: three ways to begin, and what can go out by itself.
  function goCard(pic, key, action) {
    var b = el('button', undefined, 'ms-go');
    b.type = 'button';
    b.addEventListener('click', action);
    return add(
      b,
      icon(pic),
      el('b', word('js_go_' + key)),
      el('span', word('js_go_' + key + '_text'), 'quiet'),
      el('span', word('js_go_' + key + '_do'), 'ms-do')
    );
  }
  function ready() {
    fill($('ready'), [
      goCard('fa-pencil', 'mail', function () {
        $('new').click();
      }),
      goCard('fa-shopping-cart', 'cart', function () {
        go('automatic', 'cart');
      }),
      goCard('fa-user-plus', 'people', function () {
        go('settings');
        $('blockbox').querySelector('details').open = true;
        $('block').focus();
      }),
    ]);
    $('ready').firstChild.hidden = !S.canChange;
    if (!$('readyflows').children.length) fill($('readyflows'), K.bones(3));
    get(
      'flows',
      { days: span },
      function (a) {
        flows = a;
        fill(
          $('readyflows'),
          a.flows
            .filter(function (f) {
              return f.kind !== 'cart';
            })
            .map(flowCard)
        );
      },
      'ready'
    );
  }

  // ---- one-time emails ----
  var clock = null;
  function emails() {
    bones($('list'), 4);
    clearInterval(clock);
    get('campaigns', {}, function (a) {
      list(
        $('list'),
        a.campaigns.map(function (c) {
          var w = el('div', undefined, 'w'),
            facts = el('div', undefined, 'ms-facts2'),
            acts = el('div', undefined, 'rs-acts'),
            open = function () {
              openEmail(c.id);
            };
          var name = el('button', c.name);
          name.type = 'button';
          name.addEventListener('click', open);
          add(w, name, info(c.subject + (c.group ? ' · ' + c.group : '')));
          if (['many', 'empty', 'grew', 'hold'].indexOf(c.why) >= 0) w.append(info(word('js_c_' + c.why), 'ms-said'));
          if (c.status !== 'draft')
            ['sent', 'failed', 'unsure', 'left', 'waiting'].forEach(function (k) {
              if (c[k] || k === 'sent')
                facts.append(
                  S.may.people
                    ? numberButton(
                        many('js_n_' + k, c[k]),
                        function () {
                          mails(k, c.name, { campaign: c.id, all: true });
                        },
                        k === 'failed' ? 'bad' : ''
                      )
                    : el('span', many('js_n_' + k, c[k]))
                );
            });
          if (c.status === 'waiting') {
            var left = el('span', '', 'ms-left');
            left.dataset.end = String(Date.now() + c.seconds * 1000);
            facts.replaceChildren(left, info(many('js_to_people', c.people)));
          }
          if (S.canChange) {
            if (c.status === 'waiting')
              acts.append(
                button(
                  word('js_stop'),
                  function () {
                    change('stop', { id: c.id }, function (x) {
                      say(x.sent ? many('js_stopped_after', x.sent) : word('js_stopped'));
                      emails();
                    });
                  },
                  'main',
                  'fa-hand-paper-o'
                )
              );
            if (c.status === 'sending')
              acts.append(
                button(
                  word('js_pause'),
                  function () {
                    change('stop', { id: c.id }, emails);
                  },
                  '',
                  'fa-pause'
                )
              );
            if (c.status === 'paused')
              acts.append(
                c.why === 'hold' || c.why === 'many'
                  ? twice(
                      word('js_go_on'),
                      word('js_go_on_sure'),
                      function () {
                        change('start', { id: c.id }, emails);
                      },
                      'fa-play',
                      ' '
                    )
                  : button(
                      word('js_go_on'),
                      function () {
                        change('start', { id: c.id }, emails);
                      },
                      '',
                      'fa-play'
                    )
              );
            acts.append(
              button(
                word('js_copy'),
                function () {
                  change('copyCampaign', { id: c.id }, function (x) {
                    openEmail(x.id);
                  });
                },
                'bare',
                'fa-clone'
              )
            );
            if (c.status !== 'waiting' && c.status !== 'sending')
              acts.append(
                twice(
                  word('js_delete'),
                  word('js_delete_sure'),
                  function () {
                    change('removeCampaign', { id: c.id }, function () {
                      emails();
                      $('list').tabIndex = -1;
                      $('list').focus();
                    });
                  },
                  'fa-trash-o'
                )
              );
          }
          acts.append(button(word(c.status === 'draft' && S.canChange ? 'js_edit' : 'js_view'), open));
          return add(
            el('li', undefined, 'ms-mail'),
            w,
            facts,
            el(
              'span',
              word('js_status_' + c.status),
              'rs-state ' + (c.status === 'done' ? 'good' : c.status === 'paused' ? 'bad' : 'info')
            ),
            acts
          );
        }),
        empty(word('js_none'), word('js_none_text'), 'fa-envelope-o')
      );
      var tell = function () {
        var any = false;
        $('list')
          .querySelectorAll('.ms-left')
          .forEach(function (x) {
            var s = Math.round((Number(x.dataset.end) - Date.now()) / 1000);
            any = true;
            x.textContent = S.hold
              ? word('js_held')
              : s > 0
                ? s > 3600
                  ? word('js_goes', { time: when(Number(x.dataset.end) / 1000) })
                  : word('js_goes_in', { time: Math.floor(s / 60) + ':' + pad(s % 60) })
                : word('js_goes_now');
          });
        if (!any) clearInterval(clock);
      };
      tell();
      clock = setInterval(tell, 1000);
    });
  }
  // Everything there is to know before an email goes out.
  function review(id, name, subject, group) {
    var box = el('div', undefined, 'ms-review'),
      at = el('input'),
      people = 0;
    at.type = 'datetime-local';
    fill(box, K.bones(3));
    var yes = dialog(
      word('js_review_title'),
      [box],
      word('js_send_to', { n: '…' }).split('|')[1],
      function () {
        return ask('start', { id: id, at: at.value ? typed(at.value) : 0, people: people }).then(function (a) {
          if (a.people) load();
          return a;
        });
      },
      function (a) {
        editor.close();
        go('emails');
        say(word('js_planned', { time: when(a.due) }));
      },
      'ms-wide'
    );
    yes.disabled = true;
    function load() {
      ask('audience', { id: id, group: group }).then(function (a) {
        if (a.error) {
          fill(box, []);
          problem(a.error);
          return;
        }
        people = a.go;
        yes.disabled = !a.go;
        yes.textContent = many('js_send_to', a.go);
        var left = Object.keys(a.left).filter(function (k) {
            return a.left[k];
          }),
          ul = el('ul', undefined, 'ms-leftlist'),
          tongues = a.languages.length > 1 || (a.languages[0] && !a.languages[0].own);
        left.forEach(function (k) {
          ul.append(
            add(
              el('li'),
              numberButton(many('js_people_n', a.left[k]), function () {
                drawer(
                  why(k),
                  '',
                  function (p) {
                    return ask('left', { group: group, why: k, page: p });
                  },
                  personLine
                );
              }),
              el('span', why(k))
            )
          );
        });
        fill(box, [
          big(many('js_people_n', a.go), many('js_get_it', a.go), function () {
            drawer(
              many('js_people_go', a.go),
              '',
              function (p) {
                return ask('left', { group: group, why: 'go', page: p });
              },
              personLine
            );
          }),
          a.names.length
            ? info(
                word('js_for_example', {
                  names: a.names
                    .map(function (x) {
                      return x.name ? x.name + ' (' + x.email + ')' : x.email;
                    })
                    .slice(0, 3)
                    .join(', '),
                })
              )
            : '',
          left.length
            ? el(
                'h3',
                word('js_left_out', {
                  n: many(
                    'js_people_n',
                    left.reduce(function (s, k) {
                      return s + a.left[k];
                    }, 0)
                  ),
                })
              )
            : '',
          left.length ? ul : '',
          tongues ? el('h3', word('text_language')) : '',
          tongues
            ? add.apply(
                null,
                [el('ul', undefined, 'ms-leftlist')].concat(
                  a.languages.map(function (l) {
                    return add(
                      el('li'),
                      el('b', many('js_people_n', l.n)),
                      el('span', word(l.own ? 'js_own_text' : 'js_main_text', { language: l.name, main: a.main }))
                    );
                  })
                )
              )
            : '',
          a.warnings.length
            ? add.apply(
                null,
                [el('div', undefined, 'ms-warn')].concat(
                  a.warnings.map(function (x) {
                    return x.level === 'could'
                      ? add(el('div'), el('div', word('js_d_' + x.key + '_title')), could(word('js_could_' + x.key)))
                      : mark(x.level, word('js_d_' + x.key + '_title'));
                  })
                )
              )
            : '',
          add(
            el('dl', undefined, 'ms-facts'),
            el('dt', word('js_subject')),
            el('dd', subject || word('js_no_subject')),
            el('dt', word('js_from')),
            el('dd', a.from),
            el('dt', word('js_takes')),
            el(
              'dd',
              a.go > a.hour
                ? word('js_takes_hours', { n: n(Math.ceil(a.go / a.hour)), hour: n(a.hour) })
                : word('js_takes_portion', { portion: n(a.portion), hour: n(a.hour) })
            )
          ),
          field(word('js_send_when'), at, word('js_send_when_help')),
        ]);
      });
    }
    load();
  }
  function big(value, text, action) {
    var b = el(action ? 'button' : 'div', undefined, 'ms-big');
    if (action) {
      b.type = 'button';
      b.addEventListener('click', action);
    }
    return add(b, el('b', value), el('span', text));
  }
  function personLine(p) {
    return add(
      el('li'),
      add(
        el('div', undefined, 'w'),
        numberButton(
          p.email,
          function () {
            person(p.id);
          },
          'name'
        ),
        info([p.name, p.why ? why(p.why) : ''].filter(Boolean).join(', '))
      )
    );
  }

  // ---- automatic ----
  var chosen = '',
    flows = null,
    fits = {},
    lookedAt = 0,
    queue = Promise.resolve();
  function flowState(s) {
    return el('span', word('js_s_' + s), 'rs-state ' + (s === 'on' ? 'good' : s === 'test' ? 'info' : 'off'));
  }
  function fitsMay(f) {
    return S.may.people && S.may.orders && !(f.kind === 'review' && !S.reviews);
  }
  // Who fits a flow from what happened in the last 30 days. Read in portions, one flow after the other, and kept while the page is open.
  function fit(f, done, step) {
    var key = JSON.stringify([f.body.who, f.body.days, f.body.steps[0].wait]),
      have = fits[f.kind];
    if (have && have.key === key) {
      done(have);
      return;
    }
    queue = queue.then(function () {
      var out = { key: key, rows: [], go: 0, people: 0, left: {}, more: false, at: 0 },
        seen = {};
      return (function next(at) {
        return ask('flowPreview', { kind: f.kind, at: at, quick: Date.now() - lookedAt < 120000 }).then(function (a) {
          if (a.error) {
            done(null, a.error);
            return;
          }
          a.rows.forEach(function (r) {
            var k = r.email + '|' + r.order;
            if (seen[k]) return;
            seen[k] = true;
            out.rows.push(r);
          });
          out.more = a.more;
          out.at = a.at;
          if (!at) lookedAt = Date.now();
          if (a.next) {
            if (step) step(Math.round((100 * a.next) / a.all));
            return next(a.next);
          }
          var who = {};
          out.rows.forEach(function (r) {
            if (r.why) out.left[r.why] = (out.left[r.why] || 0) + 1;
            else {
              out.go++;
              who[r.email] = true;
            }
          });
          out.people = Object.keys(who).length;
          fits[f.kind] = out;
          done(out);
        });
      })(0);
    });
  }
  function fitText(x) {
    return many('js_fit_mails', x.go, { people: many('js_people_n', x.people) });
  }
  // quietly: only said when somebody fits.
  function fitLine(f, box, quietly) {
    box.textContent = quietly ? '' : word('js_counting');
    fit(
      f,
      function (x, error) {
        if (!x) {
          box.textContent = error;
          return;
        }
        if (quietly && !x.go) return;
        fill(box, [
          !x.go
            ? el('span', word('js_fit_none'))
            : numberButton(fitText(x), function (e) {
                e.stopPropagation();
                fitList(x, '', word('js_flow_' + f.kind));
              }),
          x.go ? el('span', word('js_fit_days'), 'quiet') : '',
        ]);
      },
      function (share) {
        if (!quietly) box.textContent = word('js_counting') + ' ' + share + '%';
      }
    );
  }
  function fitList(x, w, title) {
    var rows = x.rows.filter(function (r) {
      return r.why === w;
    });
    drawer(
      title,
      word('js_would_sub'),
      function (p) {
        return Promise.resolve({ rows: rows.slice(p * 50, p * 50 + 50), count: rows.length });
      },
      function (r) {
        return add(
          el('li'),
          add(
            el('div', undefined, 'w'),
            el('b', r.email),
            info([r.name, r.why ? why(r.why) : ''].filter(Boolean).join(', '))
          ),
          add(
            el('div', undefined, 'ms-end'),
            r.order
              ? (function () {
                  var o = el('a', word('js_order', { id: r.order }), 'ms-n');
                  o.href = S.order + '&order_id=' + r.order;
                  return o;
                })()
              : '',
            info(when(r.when))
          )
        );
      },
      word('js_would_none')
    );
  }
  function shown(subject) {
    return subject.split('{store}').join(S.store);
  }
  // The steps of a flow in words.
  function steps(f) {
    var ol = el('ol', undefined, 'ms-steps');
    f.body.steps.forEach(function (s, i) {
      var m = s.mail[S.language] || s.mail[Object.keys(s.mail)[0]];
      if (i || s.wait)
        ol.append(
          add(
            el('li', undefined, 'w'),
            icon('fa-clock-o'),
            el('span', i ? word('js_later', { time: wait(s.wait) }) : word('js_sw_' + f.kind, { time: wait(s.wait) }))
          )
        );
      ol.append(
        add(
          el('li', undefined, 'm'),
          icon('fa-envelope-o'),
          el('span', m && m.subject ? shown(m.subject) : word('js_no_subject')),
          s.coupon.on ? el('em', word('js_b_coupon')) : ''
        )
      );
    });
    return ol;
  }
  function automatic(keep) {
    $('flowlist').hidden = !!chosen;
    $('flow').hidden = !chosen;
    if (!keep) {
      if (chosen) fill($('draw'), K.bones(3));
      else bones($('flows'), 3);
    }
    get('flows', { days: span }, function (a) {
      flows = a;
      if (chosen) {
        drawFlow(
          a.flows.filter(function (f) {
            return f.kind === chosen;
          })[0]
        );
        return;
      }
      fill($('flows'), a.flows.map(flowCard));
    });
  }
  // One flow: what it does, a picture of its steps, one button.
  function flowCard(f) {
    var x = f.numbers,
      off = f.kind === 'review' && !S.reviews,
      begin = f.status === 'off' && S.canChange,
      open = link(word(begin ? 'js_setup' : 'js_open'), '#automatic/' + f.kind),
      end = el('div', undefined, 'end'),
      fact = el('div', undefined, 'ms-fit');
    open.addEventListener('click', function (e) {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      go('automatic', f.kind);
    });
    open.setAttribute('aria-label', word(begin ? 'js_setup' : 'js_open') + ', ' + word('js_flow_' + f.kind));
    if (f.status === 'on') fill(fact, [flowNumbers(f, x)]);
    else if (off) fact.append(el('span', word('js_reviews_off'), 'quiet'));
    else if (fitsMay(f)) fitLine(f, fact, true);
    return add(
      el('section', undefined, 'rs-card ms-flowcard'),
      icon(FLOW[f.kind]),
      add(
        el('div', undefined, 'body'),
        add(
          el('div', undefined, 'top'),
          el('h2', word('js_flow_' + f.kind)),
          f.status === 'off' ? '' : flowState(f.status)
        ),
        el('div', word('js_flow_' + f.kind + '_text'), 'quiet'),
        steps(f),
        fact
      ),
      add(end, open)
    );
  }
  function flowNumbers(f, x) {
    var list2 = function (key, what, title, cls) {
      return S.may.people
        ? numberButton(
            many(key, x[what]),
            function () {
              mails(what, title, { flow: f.kind });
            },
            cls
          )
        : el('span', many(key, x[what]));
    };
    return add(
      el('span', undefined, 'ms-facts2'),
      list2('js_n_sent', 'sent', word('js_flow_' + f.kind)),
      x.failed ? list2('js_n_failed', 'failed', word('js_tile_failed'), 'bad') : '',
      x.unsure && S.may.people ? list2('js_n_unsure', 'unsure', word('js_m_unsure')) : '',
      el('span', word('js_in', { days: period() }), 'quiet'),
      x.waiting
        ? S.may.people
          ? numberButton(many('js_wait_now', x.waiting), function () {
              waiting(f.kind);
            })
          : el('span', many('js_wait_now', x.waiting))
        : ''
    );
  }
  var saveTimer = null;
  function saveFlow(f, done) {
    ask('saveFlow', { kind: f.kind, rev: f.rev, body: f.body }).then(function (a) {
      if (a.error) {
        say(a.error, 'bad');
        automatic(true);
        return;
      }
      f.body = a.body;
      f.rev = a.rev;
      f.finished = a.finished;
      say('');
      if (done) done();
      $('fstate').textContent = word('js_saved');
      clearTimeout(saveTimer);
      saveTimer = setTimeout(function () {
        if (chosen === f.kind) stateLine(f);
      }, 2000);
    });
  }
  function stateLine(f) {
    $('fstate').textContent =
      f.status === 'off'
        ? word('js_state_off')
        : S.hold
          ? word('js_held')
          : f.status === 'test'
            ? word('js_state_test', { email: flows.owner })
            : word('js_state_on', { time: when(f.since) });
  }
  function missing(s) {
    return S.languages.filter(function (l) {
      return !s.mail[l.id] || !s.mail[l.id].subject;
    });
  }
  function drawFlow(f) {
    $('ftitle').textContent = word('js_flow_' + f.kind);
    stateLine(f);
    var set = function (s) {
      var run = function () {
        ask('flowStatus', { kind: f.kind, status: s }).then(function (a) {
          if (a.error) {
            say(a.error, 'bad');
            drawFlow(f);
            return;
          }
          say('');
          automatic(true);
        });
      };
      if (s === f.status) return;
      if (s === 'on') {
        var box = el('div', undefined, 'ms-fit ms-under'),
          open = [];
        f.body.steps.forEach(function (st, i) {
          var m = missing(st);
          if (m.length && m.length < S.languages.length)
            open.push(
              word('js_on_language', {
                n: i + 1,
                list: m
                  .map(function (l) {
                    return l.name;
                  })
                  .join(', '),
              })
            );
        });
        dialog(
          word('js_on_title', { name: word('js_flow_' + f.kind) }),
          [
            el('p', word('js_on_text')),
            el('p', word(f.kind === 'welcome' || f.body.who === 'news' ? 'js_on_news' : 'js_on_buyers'), 'ms-under'),
          ].concat(
            open.map(function (t) {
              return el('p', t, 'ms-under');
            }),
            [box]
          ),
          word('js_on_yes'),
          function () {
            return ask('flowStatus', { kind: f.kind, status: 'on' });
          },
          function () {
            say('');
            automatic(true);
          }
        );
        if (fitsMay(f)) fitLine(f, box);
      } else run();
      drawFlow(f);
    };
    seg(
      $('fstatus'),
      [
        ['off', word('js_s_off')],
        ['test', word('js_s_test')],
        ['on', word('js_s_on')],
      ],
      f.status,
      set
    );
    if (!S.canChange)
      $('fstatus')
        .querySelectorAll('button')
        .forEach(function (b) {
          b.disabled = true;
        });
    // What stands in the way.
    var notes = [];
    if (f.kind === 'review' && !S.reviews)
      notes.push(
        note('warn', word('js_reviews_off'), S.places.setting ? link(word('js_to_settings'), S.places.setting) : '')
      );
    if (!f.finished) notes.push(note('warn', word('js_flow_text')));
    if (f.kind === 'cart' && flows.others.length)
      notes.push(
        add(
          el('div', undefined, 'rs-card ms-note'),
          add(
            el('div'),
            el(
              'div',
              word('js_others', {
                list: flows.others
                  .map(function (o) {
                    return o.name;
                  })
                  .join(', '),
              })
            ),
            could(word('js_could_others'))
          ),
          S.canChange
            ? tick(word('js_others_yes'), f.body.other, function (v) {
                f.body.other = v;
                saveFlow(f);
              })
            : ''
        )
      );
    fill($('fnotes'), notes);
    draw(f);
    who(f);
    rules(f);
    would(f);
  }
  function note(kind, text, more) {
    return add(el('div', undefined, 'rs-card ms-note'), mark(kind, text), more || '');
  }
  function node(cls, pic) {
    return add(el('div', undefined, 'ms-node ' + cls), add(el('span', undefined, 'sign'), icon(pic)));
  }
  function draw(f) {
    var out = [
      add(
        node('begin', FLOW[f.kind]),
        add(
          el('div', undefined, 'in'),
          el('b', word('js_begin_' + f.kind, { days: n(f.body.days) })),
          el('div', word('js_begin_' + f.kind + '_text'), 'quiet')
        )
      ),
    ];
    f.body.steps.forEach(function (s, i) {
      out.push(waitNode(f, s, i));
      var x = f.numbers.steps[i] || { sent: 0, failed: 0, unsure: 0, waiting: 0 },
        m = s.mail[S.language] || s.mail[Object.keys(s.mail)[0]],
        nums = el('div', undefined, 'ms-facts2');
      var more = { flow: f.kind, step: i },
        title = word('js_flow_' + f.kind) + ', ' + word('js_email_n', { n: i + 1 });
      if (f.status === 'on' || x.sent + x.failed + x.unsure) {
        if (S.may.people) {
          nums.append(
            numberButton(many('js_n_sent', x.sent), function () {
              mails('sent', title, more);
            })
          );
          if (x.failed)
            nums.append(
              numberButton(
                many('js_n_failed', x.failed),
                function () {
                  mails('failed', title, more);
                },
                'bad'
              )
            );
          if (x.unsure)
            nums.append(
              numberButton(many('js_n_unsure', x.unsure), function () {
                mails('unsure', title, more);
              })
            );
        } else nums.append(el('span', many('js_n_sent', x.sent)));
        nums.append(el('span', word('js_in', { days: period() }), 'quiet'));
        if (x.waiting && S.may.people)
          nums.append(
            numberButton(many('js_wait_now', x.waiting), function () {
              waiting(f.kind);
            })
          );
      }
      var acts = el('div', undefined, 'rs-acts');
      if (S.canChange) {
        acts.append(
          button(
            word('js_edit_text'),
            function () {
              editor.flow(f, i, S.language);
            },
            '',
            'fa-pencil'
          )
        );
        acts.append(
          button(
            word('js_example'),
            function () {
              example(f, i);
            },
            'bare',
            'fa-paper-plane-o'
          )
        );
        if (f.body.steps.length > 1)
          acts.append(
            twice(
              word('js_delete'),
              word('js_delete_sure'),
              function () {
                f.body.steps.splice(i, 1);
                saveFlow(f, function () {
                  automatic(true);
                  $('ftitle').focus();
                });
              },
              'fa-trash-o'
            )
          );
      } else
        acts.append(
          button(word('js_view'), function () {
            editor.flow(f, i, S.language);
          })
        );
      var miss = missing(s);
      out.push(
        add(
          node('mail', 'fa-envelope-o'),
          add(
            el('div', undefined, 'in'),
            el('div', word('js_email_n', { n: i + 1 }), 'quiet'),
            el('b', m && m.subject ? shown(m.subject) : word('js_no_subject')),
            S.languages.length > 1
              ? info(
                  miss.length
                    ? word('js_langs_missing', {
                        list: miss
                          .map(function (l) {
                            return l.name;
                          })
                          .join(', '),
                      })
                    : word('js_langs_all')
                )
              : '',
            coupon(f, s, i),
            nums,
            acts
          )
        )
      );
    });
    if (S.canChange && f.body.steps.length < 3 && (f.kind === 'cart' || f.kind === 'welcome' || f.kind === 'back'))
      out.push(
        add(
          node('plus', 'fa-plus'),
          add(
            el('div', undefined, 'in'),
            button(
              word('js_add_email'),
              function (e) {
                e.currentTarget.disabled = true;
                var k = f.body.steps.length,
                  made = f.more[k - 1]
                    ? JSON.parse(JSON.stringify(f.more[k - 1]))
                    : JSON.parse(JSON.stringify(f.body.steps[k - 1]));
                if (!f.more[k - 1]) {
                  made.wait = 4320;
                  made.coupon.on = false;
                }
                f.body.steps.push(made);
                saveFlow(f, function () {
                  automatic(true);
                });
              },
              '',
              'fa-plus'
            )
          )
        )
      );
    var st = f.numbers.stopped,
      ends = el('ul', undefined, 'ms-ends');
    ENDS[f.kind].concat(['out', 'order', 'bad', 'gone', 'skipped', 'hold']).forEach(function (r) {
      var c = st[r] || 0;
      if (r === 'hold' && !c) return;
      ends.append(
        add(
          el('li', undefined, c ? 'some' : ''),
          c && S.may.people
            ? numberButton(word('js_end_' + r) + ', ' + many('js_people_n', c), function () {
                drawer(
                  word('js_end_' + r),
                  period(),
                  function (p) {
                    return ask('stopped', { kind: f.kind, reason: r, days: span, page: p });
                  },
                  function (x) {
                    return add(
                      el('li'),
                      add(
                        el('div', undefined, 'w'),
                        numberButton(
                          x.email,
                          function () {
                            person(x.person);
                          },
                          'name'
                        ),
                        info(x.name)
                      ),
                      add(el('div', undefined, 'ms-end'), info(when(x.changed)))
                    );
                  }
                );
              })
            : el('span', word('js_end_' + r) + (c ? ', ' + many('js_people_n', c) : ''))
        )
      );
    });
    out.push(
      add(
        node('end', 'fa-stop'),
        add(el('div', undefined, 'in'), el('b', word('js_ends')), el('div', word('js_ends_text'), 'quiet'), ends)
      )
    );
    fill($('draw'), out);
  }
  var ENDS = {
    cart: ['bought', 'empty', 'product'],
    welcome: [],
    after: ['state', 'product'],
    back: ['bought'],
    review: ['state', 'reviewed', 'product'],
  };
  function waitNode(f, s, i) {
    if (!S.canChange)
      return add(
        node('wait', 'fa-clock-o'),
        add(el('div', undefined, 'in'), el('span', word(i ? 'js_wait_then' : 'js_wait_first', { time: wait(s.wait) })))
      );
    var num = el('input'),
      unit = el('select'),
      size = s.wait >= 1440 && s.wait % 1440 === 0 ? 1440 : s.wait >= 60 && s.wait % 60 === 0 ? 60 : s.wait ? 1 : 60;
    num.type = 'number';
    num.min = 0;
    num.max = 999;
    num.value = s.wait / size;
    num.setAttribute('aria-label', word('js_wait_label', { n: i + 1 }));
    unit.setAttribute('aria-label', word('js_unit'));
    K.options(
      unit,
      [
        ['1', word('js_u_min')],
        ['60', word('js_u_hour')],
        ['1440', word('js_u_day')],
      ],
      String(size)
    );
    var put = function () {
      s.wait = Math.max(0, Math.round(Number(num.value) || 0)) * Number(unit.value);
      saveFlow(f, function () {
        drawFlow(f);
      });
    };
    num.addEventListener('change', put);
    unit.addEventListener('change', put);
    var box = add(
      el('div', undefined, 'in'),
      el('span', word('js_wait_word')),
      num,
      unit,
      el('span', word(i ? 'js_wait_after_mail' : 'js_wait_after_' + f.kind))
    );
    if (f.kind === 'cart' && !i) box.append(el('small', word('js_wait_least'), 'quiet'));
    if (i && s.wait < flows.gap * 60) box.append(el('small', word('js_gap_longer', { n: n(flows.gap) }), 'quiet'));
    return add(node('wait', 'fa-clock-o'), box);
  }
  function coupon(f, s, i) {
    var c = s.coupon,
      text = c.on
        ? word('js_coupon_on', {
            what: c.type === 'P' ? c.sum + '%' : c.sum + ' ' + S.currency,
            days: many('js_w_day', c.days),
          })
        : '';
    if (!S.canChange) return text ? info(text) : '';
    var b = button(
      c.on ? text : word('js_coupon_add'),
      function () {
        var type = el('select'),
          sum = el('input'),
          days = el('input'),
          min = el('input'),
          on = el('input');
        K.options(
          type,
          [
            ['P', word('js_coupon_p')],
            ['F', word('js_coupon_f', { currency: S.currency })],
          ],
          c.type
        );
        sum.value = c.sum;
        sum.inputMode = 'decimal';
        days.type = 'number';
        days.min = 1;
        days.max = 365;
        days.value = c.days;
        min.value = c.min;
        min.inputMode = 'decimal';
        on.type = 'checkbox';
        on.checked = true;
        dialog(
          word('js_coupon_title'),
          [
            el('p', word('js_coupon_text'), 'quiet'),
            add(el('label', undefined, 'tick ms-tick'), on, word('js_coupon_use')),
            add(
              el('div', undefined, 'ms-pair'),
              field(word('js_coupon_type'), type),
              field(word('js_coupon_sum'), sum)
            ),
            add(
              el('div', undefined, 'ms-pair'),
              field(word('js_coupon_days'), days),
              field(word('js_coupon_min', { currency: S.currency }), min)
            ),
            S.may.coupons ? '' : mark('warn', word('error_coupon')),
          ],
          word('button_save'),
          function () {
            var body = JSON.parse(JSON.stringify(f.body));
            body.steps[i].coupon = {
              on: on.checked,
              type: type.value,
              sum: sum.value,
              days: Number(days.value),
              min: min.value,
            };
            return ask('saveFlow', { kind: f.kind, rev: f.rev, body: body });
          },
          function () {
            automatic(true);
          }
        );
      },
      'bare ms-coupon',
      'fa-ticket'
    );
    return b;
  }
  function example(f, i) {
    var to = el('input');
    to.type = 'email';
    to.value = flows.owner;
    to.maxLength = 96;
    dialog(
      word('js_example_title'),
      [field(word('js_to'), to, word('js_test_own'))],
      word('js_example_send'),
      function () {
        return ask('testFlow', { kind: f.kind, step: i, language: S.language, email: to.value });
      },
      function () {
        say(word('js_test_sent'));
      }
    );
  }
  function who(f) {
    $('whocard').hidden = false;
    var pick = function (value, title, text) {
      var r = el('input');
      r.type = 'radio';
      r.name = 'wgms-who';
      r.checked = f.body.who === value || (f.kind === 'welcome' && value === 'news');
      r.disabled = !S.canChange;
      r.addEventListener('change', function () {
        f.body.who = value;
        saveFlow(f, function () {
          who(f);
          would(f);
        });
      });
      return add(el('label', undefined, 'ms-radio'), r, add(el('span'), el('b', title), el('span', text, 'quiet')));
    };
    var parts = [pick('news', word('js_who_news'), word('js_who_news_text'))];
    if (f.kind !== 'welcome') parts.push(pick('buyers', word('js_who_buyers'), word('js_who_buyers_text')));
    if (f.body.who === 'buyers' && f.kind !== 'welcome')
      parts.push(add(el('div', undefined, 'ms-warn'), mark('warn', word('js_who_warn'))));
    if (f.kind === 'cart')
      parts.push(add(el('div', undefined, 'ms-under'), info(word('js_who_cart')), more([word('js_who_cart_why')])));
    fill($('who'), parts);
  }
  function rules(f) {
    var parts = [],
      num = function (key, label, low, high) {
        var i = el('input');
        i.type = 'number';
        i.min = low;
        i.max = high;
        i.value = f.body[key];
        i.disabled = !S.canChange;
        i.addEventListener('change', function () {
          f.body[key] = Number(i.value);
          saveFlow(f, function () {
            drawFlow(f);
          });
        });
        return field(label, i);
      };
    if (f.kind === 'back') parts.push(num('days', word('js_r_days'), 14, 1095));
    if (f.kind === 'cart') parts.push(num('again', word('js_r_again'), 1, 365));
    var ul = el('ul', undefined, 'ms-rules');
    ['gap', 'late', 'check', 'tech_' + f.kind].forEach(function (k) {
      if (S.text['js_r_' + k] !== undefined) ul.append(el('li', word('js_r_' + k, { n: n(flows.gap) })));
    });
    if (f.kind === 'cart' && !flows.others.length) ul.append(el('li', word('js_others_none')));
    fill($('rules'), parts.concat([more([ul], word('js_small'))]));
  }
  function would(f) {
    if (f.kind === 'review' && !S.reviews) {
      fill($('would'), [mark('info', word('js_reviews_off'))]);
      return;
    }
    if (!S.may.people || !S.may.orders) {
      fill($('would'), [mark('info', word('js_no_right'))]);
      return;
    }
    var bar = el('p', word('js_counting'), 'quiet');
    fill($('would'), [bar].concat(K.bones(1)));
    fit(
      f,
      function (a, error) {
        if (chosen !== f.kind) return;
        if (!a) {
          fill($('would'), [
            mark('bad', error),
            button(
              word('js_would_again'),
              function () {
                would(f);
              },
              'bare',
              'fa-refresh'
            ),
          ]);
          return;
        }
        var ul = el('ul', undefined, 'ms-leftlist'),
          unknown = el('ul', undefined, 'ms-rules');
        Object.keys(a.left)
          .sort(function (x, y) {
            return a.left[y] - a.left[x];
          })
          .forEach(function (k) {
            ul.append(
              add(
                el('li'),
                numberButton(
                  many(f.kind === 'after' || f.kind === 'review' ? 'js_orders' : 'js_people_n', a.left[k]),
                  function () {
                    fitList(a, k, why(k));
                  }
                ),
                el('span', why(k))
              )
            );
          });
        word('js_unknown_' + f.kind)
          .split('|')
          .forEach(function (t) {
            unknown.append(el('li', t));
          });
        fill($('would'), [
          big(
            many('js_mails_n', a.go),
            word('js_fit_to', { people: many('js_people_n', a.people) }),
            a.go
              ? function () {
                  fitList(a, '', word('js_fit_title'));
                }
              : null
          ),
          a.rows.length ? '' : el('p', word('js_would_none'), 'quiet'),
          Object.keys(a.left).length ? el('h3', word('js_would_left')) : '',
          ul,
          a.more ? el('p', word('js_would_more'), 'quiet') : '',
          add(
            el('details', undefined, 'ms-unknown'),
            el('summary', word('js_unknown')),
            unknown,
            el('p', word('js_counted_at', { time: when(a.at) }), 'quiet ms-under')
          ),
          add(
            el('p', undefined, 'quiet ms-under'),
            numberButton(word('js_would_again'), function () {
              delete fits[f.kind];
              lookedAt = 0;
              would(f);
            })
          ),
        ]);
      },
      function (share) {
        bar.textContent = word('js_counting') + ' ' + share + '%';
      }
    );
  }

  // ---- people ----
  var pstatus = '',
    ppage = 0,
    psince = 0,
    preason = '',
    picked = {},
    found = 0,
    narrow = false;
  function filterNow() {
    return { status: pstatus, find: $('pfind').value, since: psince, reason: preason };
  }
  function people(more, quick) {
    if (!S.may.people) {
      fill($('people'), [empty(word('js_no_right'), '', 'fa-lock')]);
      ['export', 'bringbox', 'pbar'].forEach(function (x) {
        $(x).hidden = true;
      });
      fill($('groups'), []);
      return;
    }
    ppage = more === true ? ppage + 1 : 0;
    bones($('people'), 5);
    if (more !== true) picked = {};
    get('people', Object.assign(filterNow(), { page: ppage, quick: more === true || quick === true }), function (a) {
      found = a.open;
      narrow = !!(pstatus || psince || preason || $('pfind').value.trim());
      seg(
        $('pstatus'),
        [''].concat(STATES).map(function (s) {
          return [s, word('js_l_' + (s || 'all')) + ' ' + n(a.counts[s] || 0)];
        }),
        pstatus,
        function (s) {
          psince = 0;
          preason = '';
          pstatus = s;
          address('people' + (s ? '/' + s : ''));
          people(false, true);
        }
      );
      var find = $('pfind').value.trim(),
        chips = [];
      if (find)
        chips.push(
          button(
            word('js_search') + ' "' + find + '" ×',
            function () {
              $('pfind').value = '';
              people(false, true);
            },
            'ms-chip'
          )
        );
      if (psince)
        chips.push(
          button(
            word('js_days_' + psince) + ' ×',
            function () {
              psince = 0;
              people(false, true);
            },
            'ms-chip'
          )
        );
      if (preason)
        chips.push(
          button(
            reason(preason) + ' ×',
            function () {
              preason = '';
              people(false, true);
            },
            'ms-chip'
          )
        );
      fill($('pchips'), chips);
      var rows = a.rows.map(function (p) {
        var name = numberButton(
            p.email,
            function () {
              person(p.id);
            },
            'name'
          ),
          c = el('input'),
          box = el('label', undefined, 'ms-check');
        c.type = 'checkbox';
        c.setAttribute('aria-label', word('js_choose', { email: p.email }));
        c.disabled = p.status === 'out';
        c.addEventListener('change', function () {
          if (c.checked) picked[p.id] = true;
          else delete picked[p.id];
          chosenBar();
        });
        box.append(c);
        return add(
          el('li', undefined, 'ms-person'),
          S.canChange ? box : '',
          add(
            el('div', undefined, 'w'),
            name,
            info(
              [
                p.name,
                word('js_source_' + p.source),
                stamp(p.status === 'out' && p.gone ? p.gone : p.added),
                p.reason && p.status === 'out' ? reason(p.reason) : '',
              ]
                .filter(Boolean)
                .join(', ')
            )
          ),
          el(
            'span',
            word(p.bad ? 'js_l_bad' : 'js_p_' + p.status),
            'rs-state ' + (p.bad ? 'bad' : p.status === 'active' ? 'good' : p.status === 'out' ? 'off' : 'info')
          )
        );
      });
      if (!a.count) {
        fill($('people'), [
          a.counts['']
            ? add(
                empty(word('js_none_here'), word('js_none_here_text'), 'fa-users'),
                button(word('js_clear'), function () {
                  $('pfind').value = '';
                  psince = 0;
                  preason = '';
                  pstatus = '';
                  address('people');
                  people(false, true);
                })
              )
            : empty(word('js_nobody'), word('js_nobody_text'), 'fa-users'),
        ]);
      } else {
        var ul = more === true ? $('people').querySelector('ul') : el('ul', undefined, 'rs-saved'),
          first = ul.children.length;
        add.apply(null, [ul].concat(rows));
        fill(
          $('people'),
          [ul].concat(
            (ppage + 1) * 50 < a.count
              ? [
                  add(
                    el('div', undefined, 'rs-acts ms-more'),
                    button(word('js_more'), function () {
                      people(true);
                    }),
                    el('span', word('js_shown', { n: n(ul.children.length), all: n(a.count) }), 'quiet')
                  ),
                ]
              : []
          )
        );
        if (first && ul.children[first]) ul.children[first].querySelector('.name').focus();
      }
      chosenBar();
      fill(
        $('undo'),
        a.undo && S.canChange
          ? [
              add(
                el('div', undefined, 'ms-undo'),
                el('span', many('js_undo_text', a.undo, { time: ago(a.undoat) })),
                button(word('js_undo'), putBack, '', 'fa-undo')
              ),
            ]
          : []
      );
      $('whycard').hidden = !a.reasons.length;
      if (a.reasons.length)
        K.barList(
          $('whys'),
          a.reasons.map(function (r) {
            return { label: reason(r.reason), value: r.n, text: n(r.n) };
          })
        );
      $('whys')
        .querySelectorAll('li')
        .forEach(function (li, i) {
          var c = el('button', undefined, 'ms-cover');
          c.type = 'button';
          c.setAttribute('aria-label', li.title);
          c.addEventListener('click', function () {
            pstatus = 'out';
            psince = 0;
            preason = a.reasons[i].reason;
            people(false, true);
            window.scrollTo(0, 0);
          });
          li.append(c);
        });
    });
    if (more !== true && quick !== true) {
      groups();
      if (S.canChange)
        get('news', {}, function (a) {
          $('newscard').hidden = !a.newsletter;
          $('newstext').textContent = many('js_newsletter', a.newsletter);
        });
    }
  }
  // What can be done with the chosen people, and with all that were found.
  function chosenBar() {
    var ids = Object.keys(picked).map(Number),
      parts = [];
    if (S.canChange && pstatus !== 'out' && found) {
      if (ids.length)
        parts.push(
          el('b', many('js_chosen', ids.length)),
          twice(
            many('js_take', ids.length),
            many('js_take_sure', ids.length),
            function () {
              takeOut({ ids: ids }, ids.length);
            },
            'fa-ban',
            ' '
          )
        );
      if (found > 1 && narrow && !ids.length)
        parts.push(
          el('span', many('js_found', found), 'quiet'),
          twice(
            many('js_take_all', found),
            many('js_take_sure', found),
            function () {
              takeOut({ all: true }, found);
            },
            'fa-ban'
          )
        );
    }
    fill($('pbar'), parts);
    $('pbar').hidden = !parts.length;
  }
  var working = false;
  function takeOut(what, all) {
    if (working) return;
    working = true;
    var done = 0,
      stop = false;
    (function next(after, first) {
      ask('takeMany', Object.assign({}, filterNow(), what, { after: after, first: first })).then(function (a) {
        if (a.error) {
          working = false;
          say(a.error + (done ? ' ' + many('js_taken', done) : ''), 'bad');
          people();
          return;
        }
        done += a.n;
        if (a.next && !stop) {
          fill($('pbar'), [
            el(
              'span',
              word('js_work', { n: n(done), all: n(all), share: Math.min(99, Math.round((100 * done) / all)) }),
              'quiet'
            ),
            button(word('js_stop'), function () {
              stop = true;
            }),
          ]);
          next(a.next, false);
          return;
        }
        working = false;
        say(many('js_taken', done));
        people();
      });
    })(0, true);
  }
  function putBack() {
    if (working) return;
    working = true;
    var sum = { back: 0, stay: 0 };
    (function next() {
      ask('putBack').then(function (a) {
        if (a.error) {
          working = false;
          say(a.error, 'bad');
          people();
          return;
        }
        sum.back += a.back;
        sum.stay += a.stay;
        if (a.left) {
          next();
          return;
        }
        working = false;
        say(many('js_put_back', sum.back) + (sum.stay ? ' ' + many('js_put_stay', sum.stay) : ''));
        people();
      });
    })();
  }
  var pw;
  $('pfind').addEventListener('input', function () {
    clearTimeout(pw);
    pw = setTimeout(function () {
      people(false, true);
    }, 300);
  });
  $('export').href = S.export;
  function brought(sum) {
    return word('js_brought', { new: n(sum.new), there: n(sum.there), out: n(sum.out), wrong: n(sum.wrong) });
  }
  var bringing = 'add';
  function drawBring() {
    var out = bringing === 'out';
    seg(
      $('bringwhat'),
      [
        ['add', word('js_bring_add')],
        ['out', word('js_bring_out')],
      ],
      bringing,
      function (v) {
        bringing = v;
        drawBring();
      }
    );
    $('noterow').hidden = out;
    $('agreedrow').hidden = out;
    $('bringhelp').textContent = word(out ? 'js_bring_out_help' : 'text_bring_help');
    $('bring').textContent = word(out ? 'js_bring_out' : 'button_bring');
  }
  drawBring();
  // A long list goes over in pieces, so that it can be followed.
  $('bring').addEventListener('click', function () {
    var out = bringing === 'out',
      lines = $('bringlist')
        .value.split(/\r?\n/)
        .filter(function (l) {
          return l.trim() !== '';
        }),
      sum = { new: 0, there: 0, out: 0, wrong: 0 },
      at = 0,
      b = $('bring');
    if (b.disabled) return;
    if (!lines.length) {
      $('bringstate').replaceChildren(mark('bad', word('js_bring_empty')));
      $('bringlist').focus();
      return;
    }
    b.disabled = true;
    (function next() {
      var part = lines.slice(at, at + 500).join('\n');
      ask(
        out ? 'takeOut' : 'bring',
        out ? { list: part, first: at === 0 } : { list: part, agreed: $('agreed').checked, note: $('note').value }
      ).then(function (a) {
        if (a.error) {
          b.disabled = false;
          $('bringstate').replaceChildren(
            mark('bad', a.error + (at ? ' ' + word('js_bring_at', { n: n(at), all: n(lines.length) }) : ''))
          );
          $('bringlist').value = lines.slice(at).join('\n');
          return;
        }
        Object.keys(a).forEach(function (k) {
          sum[k] += a[k];
        });
        at += 500;
        if (at < lines.length) {
          $('bringstate').textContent = word('js_bring_at', { n: n(at), all: n(lines.length) });
          next();
          return;
        }
        b.disabled = false;
        $('bringstate').replaceChildren(
          mark(
            'good',
            out ? word('js_brought_out', { new: n(sum.new), there: n(sum.there), wrong: n(sum.wrong) }) : brought(sum)
          )
        );
        $('bringlist').value = '';
        $('agreed').checked = false;
        $('note').value = '';
        delete typed.bringbox;
        people();
      });
    })();
  });
  $('customers').addEventListener('click', function () {
    var sum = { new: 0, there: 0, out: 0, wrong: 0 },
      b = $('customers');
    if (b.disabled) return;
    b.disabled = true;
    (function next(from) {
      ask('bringCustomers', { from: from }).then(function (a) {
        if (a.error) {
          b.disabled = false;
          say(a.error, 'bad');
          return;
        }
        Object.keys(sum).forEach(function (k) {
          sum[k] += a[k];
        });
        if (a.next) {
          say(word('js_work_n', { n: n(sum.new + sum.there + sum.out + sum.wrong) }), 'info');
          next(a.next);
          return;
        }
        b.disabled = false;
        say(brought(sum));
        people();
      });
    })(0);
  });
  // Groups.
  function ruleText(r) {
    return (
      word('js_g_' + r.type) +
      (r.days
        ? ' ' + many('js_w_day', r.days)
        : r.sum !== undefined
          ? ' ' + n(r.sum) + ' ' + S.currency
          : r.ids && r.type !== 'language'
            ? ' (' + many('js_g_n_' + r.type, r.ids.length) + ')'
            : r.ids
              ? ' ' +
                S.languages
                  .filter(function (l) {
                    return r.ids.indexOf(l.id) >= 0;
                  })
                  .map(function (l) {
                    return l.name;
                  })
                  .join(', ')
              : '')
    );
  }
  function groups() {
    bones($('groups'), 2);
    if (S.canChange)
      fill($('groupnew'), [
        button(
          word('js_group_new'),
          function () {
            group({ id: 0, name: '', body: { match: 'and', rules: [{ type: 'quiet', days: 90 }] } });
          },
          '',
          'fa-plus'
        ),
      ]);
    get('groups', {}, function (a) {
      var todo = [],
        mine = (turn.counting = (turn.counting || 0) + 1);
      list(
        $('groups'),
        a.groups.map(function (g) {
          var acts = el('div', undefined, 'rs-acts');
          if (S.canChange && g.may) {
            acts.append(
              button(
                word('js_edit'),
                function () {
                  group(g);
                },
                'bare'
              )
            );
            acts.append(
              twice(
                word('js_delete'),
                word('js_delete_sure'),
                function () {
                  change('removeGroup', { id: g.id }, groups);
                },
                'fa-trash-o'
              )
            );
          }
          return add(
            el('li', undefined, 'ms-group'),
            add(
              el('div', undefined, 'w'),
              el('b', g.name),
              info(g.body.rules.map(ruleText).join(word(g.body.match === 'or' ? 'js_or' : 'js_and')))
            ),
            g.may ? counted(g, todo) : el('span', word('js_no_right'), 'quiet'),
            acts
          );
        }),
        empty(word('js_no_groups'), word('js_no_groups_text'), 'fa-object-group')
      );
      (function next() {
        if (mine !== turn.counting || tab !== 'people' || !todo.length) return;
        todo.shift()(next);
      })();
    });
  }
  // The number comes when it is counted.
  function counted(g, todo) {
    var box = el('span', word('js_counting'), 'quiet'),
      first = !todo.length;
    todo.push(function (next) {
      ask('groupCount', { body: g.body, short: true, quick: !first }).then(function (a) {
        if (a.error) {
          box.textContent = a.error;
          next();
          return;
        }
        box.className = '';
        fill(box, [
          numberButton(many('js_people_n', a.in), function () {
            drawer(
              g.name,
              many('js_can_get', a.go),
              function (p) {
                return ask('groupCount', { body: g.body, page: p, quick: true, in: a.in, go: a.go });
              },
              personLine
            );
          }),
        ]);
        next();
      });
    });
    return box;
  }
  var TYPES = ['product', 'category', 'quiet', 'spent', 'never', 'country', 'language', 'new', 'out'];
  function group(g) {
    var body = JSON.parse(JSON.stringify(g.body)),
      name = el('input'),
      rules = el('div', undefined, 'ms-grules'),
      count = el('div', undefined, 'ms-gcount'),
      match = el('div', undefined, 'rs-seg'),
      timer,
      mine = 0,
      first = true;
    name.maxLength = 100;
    name.value = g.name;
    count.setAttribute('aria-live', 'polite');
    var recount = function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var my = ++mine;
        ask('groupCount', { body: body, short: true, quick: !first }).then(function (a) {
          first = false;
          if (my !== mine) return;
          fill(
            count,
            a.error
              ? [mark('bad', a.error)]
              : [
                  numberButton(many('js_people_n', a.in), function () {
                    drawer(
                      name.value || word('js_group_new'),
                      many('js_can_get', a.go),
                      function (p) {
                        return ask('groupCount', { body: body, page: p, quick: true, in: a.in, go: a.go });
                      },
                      personLine
                    );
                  }),
                  el('span', many('js_can_get', a.go), 'quiet'),
                ]
          );
        });
      }, 250);
    };
    var drawRules = function () {
      fill(
        rules,
        body.rules.map(function (r, i) {
          var type = el('select'),
            box = el('div', undefined, 'ms-grule'),
            value = el('div', undefined, 'v');
          type.setAttribute('aria-label', word('js_rule'));
          K.options(
            type,
            TYPES.map(function (t) {
              return [t, word('js_g_' + t)];
            }),
            r.type
          );
          type.addEventListener('change', function () {
            var t = type.value;
            body.rules[i] =
              t === 'quiet' || t === 'new'
                ? { type: t, days: t === 'new' ? 30 : 90 }
                : t === 'spent'
                  ? { type: t, sum: 100 }
                  : t === 'never' || t === 'out'
                    ? { type: t }
                    : { type: t, ids: [] };
            drawRules();
            recount();
            rules.children[i].querySelector('select').focus();
          });
          if (r.days !== undefined) {
            var d = el('input');
            d.type = 'number';
            d.min = 1;
            d.max = 3650;
            d.value = r.days;
            d.setAttribute('aria-label', word('js_days'));
            d.addEventListener('input', function () {
              r.days = Number(d.value);
              recount();
            });
            add(value, d, el('span', word('js_days')));
          }
          if (r.sum !== undefined) {
            var m = el('input');
            m.inputMode = 'decimal';
            m.value = r.sum;
            m.setAttribute('aria-label', word('js_g_spent'));
            m.addEventListener('input', function () {
              r.sum = m.value;
              recount();
            });
            add(value, m, el('span', S.currency));
          }
          if (r.type === 'language')
            S.languages.forEach(function (l) {
              value.append(
                tick(l.name, r.ids.indexOf(l.id) >= 0, function (v) {
                  if (v) r.ids.push(l.id);
                  else r.ids.splice(r.ids.indexOf(l.id), 1);
                  recount();
                })
              );
            });
          else if (r.ids) value.append(picker(r, recount));
          var gone = button(
            '',
            function () {
              body.rules.splice(i, 1);
              drawRules();
              recount();
            },
            'bare danger',
            'fa-trash-o'
          );
          gone.setAttribute('aria-label', word('js_remove') + ', ' + word('js_g_' + r.type));
          gone.lastChild.remove();
          return add(
            box,
            i ? el('span', word(body.match === 'or' ? 'js_or' : 'js_and').trim(), 'and quiet') : '',
            add(el('div', undefined, 'line'), type, gone),
            value
          );
        })
      );
    };
    seg(
      match,
      [
        ['and', word('js_match_and')],
        ['or', word('js_match_or')],
      ],
      body.match,
      function (m) {
        body.match = m;
        drawRules();
        recount();
      }
    );
    drawRules();
    recount();
    dialog(
      word(g.id ? 'js_group_edit' : 'js_group_new'),
      [
        field(word('js_group_name'), name),
        match,
        rules,
        button(
          word('js_rule_add'),
          function () {
            if (body.rules.length < 10) {
              body.rules.push({ type: 'new', days: 30 });
              drawRules();
              recount();
            }
          },
          'bare',
          'fa-plus'
        ),
        count,
      ],
      word('button_save'),
      function () {
        return ask('saveGroup', { id: g.id, name: name.value, body: body });
      },
      groups,
      'ms-wide'
    );
    name.focus();
  }
  function picker(r, changed) {
    var box = el('div', undefined, 'ms-picker'),
      have = el('div', undefined, 'chosen'),
      find = el('input'),
      found = el('div', undefined, 'found'),
      timer,
      call = function (d) {
        return r.type === 'product'
          ? ask('products', d).then(function (a) {
              return a.error ? a : { rows: a.products };
            })
          : ask('choices', Object.assign({ what: r.type }, d));
      };
    var draw = function () {
      if (!r.ids.length) {
        fill(have, []);
        return;
      }
      call({ ids: r.ids }).then(function (a) {
        if (a.error) return;
        fill(
          have,
          r.ids.map(function (id) {
            var p = a.rows.filter(function (x) {
              return x.id === id;
            })[0];
            return button(
              (p ? p.name : '#' + id) + ' ×',
              function () {
                r.ids.splice(r.ids.indexOf(id), 1);
                draw();
                changed();
              },
              'ms-chip'
            );
          })
        );
      });
    };
    find.placeholder = word('js_search');
    find.setAttribute('aria-label', word('js_search') + ', ' + word('js_g_' + r.type));
    find.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        call({ find: find.value }).then(function (a) {
          fill(
            found,
            a.error
              ? [el('p', a.error, 'err')]
              : a.rows.length
                ? a.rows.map(function (p) {
                    return button(
                      p.name,
                      function () {
                        if (r.ids.indexOf(p.id) < 0 && r.ids.length < 50) r.ids.push(p.id);
                        fill(found, []);
                        find.value = '';
                        find.focus();
                        draw();
                        changed();
                      },
                      'bare',
                      'fa-plus'
                    );
                  })
                : [el('p', word('js_not_found'), 'quiet')]
          );
        });
      }, 250);
    });
    draw();
    return add(box, have, find, found);
  }

  // ---- delivery ----
  function delivery(look) {
    bones($('dhero'), 2);
    bones($('findings'), 5);
    $('look').disabled = true;
    get('delivery', { days: span, look: look === true }, function (a) {
      var c = { bad: 0, warn: 0, could: 0, unknown: 0, good: 0 };
      a.findings.forEach(function (f) {
        c[f.level]++;
      });
      // Signing shows only in an email that arrived, so it is never read. Anything else that was not read is said.
      var blind = a.findings.some(function (f) {
        return f.level === 'unknown' && f.key !== 'dkim';
      });
      var kind = a.problem ? 'bad' : c.bad ? 'bad' : c.warn ? 'warn' : c.could ? 'could' : blind ? 'info' : 'good',
        facts = el('dl', undefined, 'ms-strip');
      [
        [word('js_sends_as'), a.facts.from],
        [
          word('js_sends_with'),
          a.facts.engine === 'smtp'
            ? word('js_with_smtp') + (a.facts.server ? ' ' + a.facts.server : '')
            : a.facts.engine === 'mail'
              ? word('js_with_mail')
              : a.facts.engine,
        ],
        [word('js_domain'), a.facts.domain || word('js_none_domain')],
      ].forEach(function (f) {
        add(facts, add(el('div'), el('dt', f[0]), el('dd', f[1])));
      });
      fill($('dhero'), [
        hero(
          kind,
          a.problem
            ? word('js_d_stopped')
            : c.bad
              ? many('js_d_bad', c.bad)
              : c.warn
                ? many('js_d_warn', c.warn)
                : c.could
                  ? many('js_d_could', c.could)
                  : c.unknown
                    ? many('js_d_unknown', c.unknown)
                    : word('js_d_good'),
          a.problem
            ? answerWord(a.problem.answer) +
                (a.pause ? ' ' + many('js_d_pause', Math.max(1, Math.ceil(a.pause / 60))) : '')
            : word('js_d_text')
        ),
        a.problem && a.problem.text
          ? add(el('div', undefined, 'ms-foot2'), more([word('js_said', { text: a.problem.text })]))
          : '',
        facts,
      ]);
      var line = function (f) {
        var v = {};
        f.values.forEach(function (x, i) {
          v[i + 1] = x;
        });
        var li = el('li', undefined, 'ms-finding ' + f.level);
        li.dataset.fix = f.key;
        return add(
          li,
          add(
            el('span', undefined, 'ms-mark'),
            f.level === 'could'
              ? add(el('span', undefined, 'rs-mark'), icon('fa-question-circle'))
              : mark(f.level === 'unknown' ? 'info' : f.level, '')
          ),
          add(
            el('div', undefined, 'w'),
            add(
              el('div', undefined, 'ms-title'),
              el('b', word('js_d_' + f.key + '_title')),
              f.level === 'bad' || f.level === 'warn' ? grade(f.level) : '',
              f.level === 'unknown' ? el('span', word('js_level_unknown'), 'rs-state ms-gr minor') : '',
              f.level === 'could' ? could(word('js_could_' + f.key)) : ''
            ),
            more([word('js_d_' + f.key + '_text', v)])
          ),
          (f.level === 'bad' || f.level === 'warn' || f.level === 'could') &&
            S.places.setting &&
            /^(sender|smtp|mail|alert|address|engine|domain_reserved)/.test(f.key)
            ? link(word('js_to_settings'), S.places.setting)
            : ''
        );
      };
      var open = a.findings.filter(function (f) {
          return f.level !== 'good';
        }),
        fine = a.findings.filter(function (f) {
          return f.level === 'good';
        }),
        box = [];
      if (open.length) box.push(add.apply(null, [el('ul', undefined, 'rs-saved')].concat(open.map(line))));
      if (fine.length) {
        var d = el('details', undefined, 'ms-fine');
        d.open = !open.length;
        add(
          d,
          add(el('summary'), mark('good', many('js_d_fine', fine.length))),
          add.apply(null, [el('ul', undefined, 'rs-saved')].concat(fine.map(line)))
        );
        box.push(d);
      }
      fill($('findings'), box);
      $('looked').hidden = !a.looked;
      $('looked').textContent = a.looked ? word('js_looked', { time: ago(a.looked) }) + '.' : '';
      $('look').disabled = false;
      if (!$('tto').value) $('tto').value = a.to;
      if (a.last)
        fill($('tstate'), [
          add(
            el('p', undefined, 'ms-under'),
            mark(
              a.last.state === 'sent' ? 'good' : 'bad',
              word(a.last.state === 'sent' ? 'js_last_sent' : 'js_last_failed', {
                time: ago(a.last.at),
                to: a.last.to,
              })
            ),
            a.last.state === 'sent' ? '' : info(answerWord(a.last.kind))
          ),
        ]);
      fill($('ran'), [
        mark(
          a.ran.cron && Date.now() / 1000 - a.ran.cron < 7200
            ? 'good'
            : a.ran.shop && Date.now() / 1000 - a.ran.shop < 7200
              ? 'good'
              : 'warn',
          a.ran.cron ? word('js_ran_cron', { time: ago(a.ran.cron) }) : word('js_ran_never')
        ),
        info(word('js_ran_room', { n: n(a.room), hour: n(a.hour) })),
        a.ran.shop || a.ran.page
          ? more(
              [
                a.ran.shop ? word('js_ran_shop', { time: ago(a.ran.shop) }) : '',
                a.ran.page ? word('js_ran_page', { time: ago(a.ran.page) }) : '',
              ].filter(Boolean)
            )
          : '',
      ]);
      $('uall').replaceChildren();
      if (a.counts.failed + a.counts.unsure && S.may.people) {
        if (a.counts.failed)
          $('uall').append(
            numberButton(
              many('js_n_failed', a.counts.failed),
              function () {
                mails('failed', word('js_tile_failed'));
              },
              'bad'
            ),
            ' '
          );
        if (a.counts.unsure)
          $('uall').append(
            numberButton(many('js_n_unsure', a.counts.unsure), function () {
              mails('unsure', word('js_m_unsure'));
            })
          );
      }
      if (!S.may.people) {
        fill($('undelivered'), [empty(word('js_no_right'), '', 'fa-lock')]);
        return;
      }
      ask('mails', { what: 'failed', days: span, page: 0 }).then(function (m) {
        if (m.error) return;
        list(
          $('undelivered'),
          m.rows.slice(0, 6).map(function (x) {
            return mailLine(x);
          }),
          empty(word('js_all_delivered', { days: period() }), word('js_all_delivered_text'), 'fa-envelope-o')
        );
      });
    });
    $('hour').value = S.settings.hour;
    $('portion').value = S.settings.portion;
    $('traffic').checked = S.ends && S.settings.traffic === '1';
    $('traffic').disabled = !S.ends;
    $('traffichelp').textContent = word(S.ends ? 'js_traffic_help' : 'js_traffic_no');
    $('cron').textContent = S.cron;
  }
  $('look').addEventListener('click', function () {
    if (!leave()) return;
    delivery(true);
  });
  $('tsend').addEventListener('click', function () {
    var b = $('tsend'),
      to = $('tto').value;
    if (b.disabled) return;
    b.disabled = true;
    ask('testDelivery', { email: to }).then(function (a) {
      b.disabled = false;
      fill($('tstate'), [
        add(
          el('p', undefined, 'ms-under'),
          mark(
            a.error ? 'bad' : 'good',
            a.error || word(a.engine === 'mail' ? 'js_tested_mail' : 'js_tested', { to: to })
          )
        ),
      ]);
    });
  });
  function put(data, box) {
    change('saveSettings', data, function () {
      Object.keys(data).forEach(function (k) {
        S.settings[k] = typeof data[k] === 'boolean' ? (data[k] ? '1' : '0') : String(data[k]);
      });
      delete typed[box];
      say(word('js_saved'));
    });
  }
  $('savesend').addEventListener('click', function () {
    var d = { hour: Number($('hour').value), portion: Number($('portion').value) };
    if (S.ends) d.traffic = $('traffic').checked;
    put(d, 'sendset');
  });

  // ---- settings ----
  function drawBlock() {
    var b = el('div', undefined, 'ms-block');
    b.style.background = $('bcolor').value;
    fill($('blockview'), [
      add(
        b,
        add(el('div'), el('b', $('btitle').value), el('div', $('btext').value)),
        add(el('div', undefined, 'line'), el('span', word('js_email')), el('b', $('bbutton').value))
      ),
    ]);
  }
  var wlang = S.language;
  function drawWords() {
    var w = S.words[wlang] || {};
    fill(
      $('words'),
      Object.keys(w).map(function (k) {
        var i = el('input');
        i.maxLength = 200;
        i.value = w[k];
        i.dataset.word = k;
        i.disabled = !S.canChange;
        return field(word('js_word_' + k), i);
      })
    );
    $('wlang').hidden = S.languages.length < 2;
    seg(
      $('wlang'),
      S.languages.map(function (l) {
        return [l.id, l.name];
      }),
      wlang,
      function (id) {
        if (typed.wordbox && !window.confirm(word('js_unsaved'))) {
          drawWords2();
          return;
        }
        delete typed.wordbox;
        wlang = id;
        drawWords();
      }
    );
  }
  function drawWords2() {
    press(
      $('wlang'),
      S.languages
        .map(function (l) {
          return l.id;
        })
        .indexOf(wlang)
    );
  }
  function drawStates() {
    fill(
      $('states'),
      S.states.map(function (s) {
        var sel = el('select');
        K.options(
          sel,
          [
            ['bought', word('js_st_bought')],
            ['', word('js_st_none')],
            ['stop', word('js_st_stop')],
          ],
          s.is
        );
        sel.dataset.state = s.id;
        sel.disabled = !S.canChange;
        var f = field(s.name, sel);
        f.className = 'ms-state';
        return f;
      })
    );
  }
  function settings() {
    var c = S.settings;
    $('block').checked = c.block === '1';
    $('btitle').value = c.title;
    $('btext').value = c.text;
    $('bbutton').value = c.button;
    $('bcolor').value = c.color;
    $('gap').value = c.gap;
    $('after').value = c.after;
    $('keep').value = c.keep;
    $('owner').value = c.owner;
    $('owner').placeholder = S.email;
    drawBlock();
    drawWords();
    drawStates();
    get('kept', {}, function (a) {
      var s = a.sizes;
      fill(
        $('kept'),
        [
          ['subscriber', s.subscriber],
          ['send', s.send],
          ['run', s.run],
          ['campaign', s.campaign],
          ['group', s.group],
          ['never', s.never],
          ['order', s.order],
          ['customer', s.customer],
        ].map(function (x) {
          return add(el('li'), el('span', word('js_k_' + x[0])), el('b', n(x[1])));
        })
      );
      $('older').textContent = a.older.length ? word('js_older') : '';
      $('places').textContent =
        word('js_places', { list: a.places.join(', ') || word('js_none_domain') }) +
        (a.writes ? '' : ' ' + word('js_no_write'));
    });
  }
  ['btitle', 'btext', 'bbutton', 'bcolor'].forEach(function (x) {
    $(x).addEventListener('input', drawBlock);
  });
  $('saveblock').addEventListener('click', function () {
    put(
      {
        block: $('block').checked,
        title: $('btitle').value,
        text: $('btext').value,
        button: $('bbutton').value,
        color: $('bcolor').value,
      },
      'blockbox'
    );
  });
  $('savelimits').addEventListener('click', function () {
    put(
      {
        gap: Number($('gap').value),
        after: Number($('after').value),
        keep: Number($('keep').value),
        owner: $('owner').value,
      },
      'limits'
    );
  });
  $('savewords').addEventListener('click', function () {
    var w = {};
    $('words')
      .querySelectorAll('input')
      .forEach(function (i) {
        w[i.dataset.word] = i.value;
      });
    change('saveWords', { language: wlang, words: w }, function (a) {
      S.words[wlang] = a.words;
      drawWords();
      delete typed.wordbox;
      say(word('js_saved'));
    });
  });
  $('savestates').addEventListener('click', function () {
    var s = {};
    $('states')
      .querySelectorAll('select')
      .forEach(function (i) {
        s[i.dataset.state] = i.value;
      });
    change('saveStates', { states: s }, function (a) {
      S.states = a.states;
      drawStates();
      delete typed.statebox;
      fits = {};
      say(word('js_saved'));
    });
  });
  $('wipe').addEventListener('click', function () {
    var i = el('input');
    i.autocomplete = 'off';
    dialog(
      word('js_wipe_title'),
      [el('p', word('js_wipe_text')), el('div', undefined, 'ms-top'), field(word('js_wipe_word'), i)],
      word('js_wipe_yes'),
      function () {
        return ask('wipe', { word: i.value });
      },
      function () {
        fits = {};
        say(word('js_wiped'));
        settings();
      }
    );
  });

  editor = WebGuardMailEditor({
    K: K,
    S: S,
    ask: ask,
    say: say,
    seg: seg,
    press: press,
    page: page,
    go: go,
    address: address,
    field: field,
    dialog: dialog,
    review: review,
    owner: function () {
      return flows ? flows.owner : S.settings.owner || S.email;
    },
  });
  if (!S.canChange) {
    [
      'bringbox',
      'sendset',
      'export',
      'new',
      'saveblock',
      'savelimits',
      'savewords',
      'savestates',
      'starts',
      'startsbox',
      'wipebox',
      'tsend',
      'look',
    ].forEach(function (x) {
      $(x).hidden = true;
    });
    root.querySelectorAll('[data-page=settings] input').forEach(function (i) {
      i.disabled = true;
    });
  }
  hold(S.hold);
  fromAddress();
  if (S.warning) say(word('error_tables'), 'bad');
  else if (!S.canChange) say(word('js_read_only'), 'info');
  // While the page is open and something is due, it sends a portion now and then.
  if (S.canChange)
    setInterval(function () {
      if (!document.hidden)
        K.ask('work').then(function (a) {
          if (a.hold && !S.hold && tab !== 'now') {
            ask('now', { days: span }).then(function (x) {
              if (!x.error) hold(x.hold);
            });
          }
          if (a.sent && tab === 'emails' && !root.querySelector('[data-page=emails]').hidden) emails();
        });
    }, 60000);
});
