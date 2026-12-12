// WebGuard Email: the editor of one email. Copyright (C) 2026 WebGuard Services.
window.WebGuardMailEditor = function (app) {
  var K = app.K,
    S = app.S,
    $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    say = app.say,
    ask = app.ask;
  var mail = null,
    clean = '',
    off = false;
  var H = function (text, align) {
      return { type: 'heading', text: text, align: align || 'left' };
    },
    P = function (text, align) {
      return { type: 'text', text: text, align: align || 'left' };
    },
    B = function (text) {
      return { type: 'button', text: text, link: S.base, to: '' };
    };
  var starts = {
    empty: [[], '', '#1d6a3f', '#eef1ed', 'fa-file-o'],
    news: [
      [H('What is new in our store'), P('Hello {name},\n\nhere is what is new.'), B('Have a look')],
      'What is new',
      '#1d6a3f',
      '#eef1ed',
      'fa-newspaper-o',
    ],
    products: [
      [
        H('New on the shelf', 'center'),
        P('Hello {name}, have a look at these.', 'center'),
        { type: 'products', ids: [], button: 'Look', price: true },
      ],
      'New on the shelf',
      '#23508c',
      '#eef2f7',
      'fa-th-large',
    ],
    offer: [
      [
        { type: 'space', size: 24 },
        H('Something special for you', 'center'),
        P('Write here what the offer is and until when it is good.', 'center'),
        B('Go to the store'),
        { type: 'space', size: 24 },
      ],
      'Something special for you',
      '#a33b1f',
      '#f8efe9',
      'fa-gift',
    ],
    welcome: [
      [
        H('Welcome, {name}'),
        P('Thank you for signing up. You will hear from us when there is something new.'),
        { type: 'line' },
        B('Visit the store'),
      ],
      'Welcome',
      '#1d6a3f',
      '#eef1ed',
      'fa-hand-peace-o',
    ],
    back: [
      [
        H('Good to see you again', 'center'),
        P('Hello {name}, have a look at what is there now.', 'center'),
        { type: 'products', ids: [], button: 'See it', price: true },
        B('Visit the store'),
      ],
      'Have a look at these',
      '#5b3a86',
      '#f2eef7',
      'fa-heart-o',
    ],
  };
  function copy(x) {
    return JSON.parse(JSON.stringify(x));
  }
  fill(
    $('starts'),
    Object.keys(starts).map(function (k) {
      var b = el('button', undefined, 'rs-pick ms-start'),
        thumb = el('span', undefined, 'thumb');
      b.type = 'button';
      thumb.style.background = starts[k][3];
      var sheet = el('span', undefined, 'sheet');
      starts[k][0].forEach(function (x) {
        var i = el('i', undefined, 'b-' + x.type);
        if (x.align === 'center') i.className += ' mid';
        if (x.type === 'button') i.style.background = starts[k][2];
        sheet.append(i);
      });
      thumb.append(sheet);
      b.addEventListener('click', function () {
        campaign({
          id: 0,
          name: k === 'empty' ? '' : word('js_t_' + k),
          subject: starts[k][1],
          preview: '',
          status: 'draft',
          group: 0,
          body: { blocks: copy(starts[k][0]), style: { color: starts[k][2], back: starts[k][3], logo: true } },
        });
      });
      return add(
        b,
        thumb,
        add(
          el('span', undefined, 'foot'),
          icon(starts[k][4]),
          add(el('span'), el('b', word('js_t_' + k)), el('span', word('js_t_' + k + '_text'), 'quiet'))
        )
      );
    })
  );

  // ---- opening ----
  function campaign(m) {
    mail = m;
    mail.flow = null;
    mail.texts = mail.texts || {};
    mail.main = { subject: m.subject, preview: m.preview, body: m.body };
    mail.language = S.language;
    off = m.status !== 'draft' || !S.canChange;
    $('name').hidden = false;
    $('flowname').hidden = true;
    $('langs').hidden = S.languages.length < 2;
    $('groupbox').hidden = false;
    $('name').value = m.name;
    $('send').hidden = off;
    app.address('emails' + (m.id ? '/' + m.id : ''));
    tongues();
    ask('campaigns').then(function (a) {
      if (a.error || mail !== m) return;
      K.options(
        $('group'),
        [['0', word('js_everyone')]].concat(
          a.groups.map(function (g) {
            return [String(g.id), g.name];
          })
        ),
        String(m.group || 0)
      );
      clean = state();
    });
    begin();
    if (m.status !== 'draft') say(word('js_started'), 'info');
  }
  // A one-time email has a text for each language the owner writes one in. All of them are saved together.
  function has(id) {
    var t = id === S.language ? mail.main : mail.texts[id];
    return !!(t && t.subject && t.body.blocks.length);
  }
  function tongues() {
    app.seg(
      $('lang'),
      S.languages.map(function (l) {
        return [l.id, l.name + (has(l.id) ? '' : ', ' + word('js_lang_none'))];
      }),
      mail.language,
      function (id) {
        park();
        mail.language = id;
        var t = id === S.language ? mail.main : mail.texts[id];
        var from = t || { subject: $('subject').value, preview: $('preview').value, body: copy(mail.main.body) };
        mail.fresh = !t;
        mail.subject = from.subject;
        mail.preview = from.preview;
        mail.body = copy(from.body);
        var was = clean;
        begin();
        clean = was;
        tongues();
      }
    );
    $('langnote').textContent =
      mail.language === S.language
        ? word('js_lang_main')
        : mail.fresh && !mail.texts[mail.language]
          ? word('js_lang_missing')
          : '';
    $('langgone').hidden = off || mail.language === S.language || !mail.texts[mail.language];
  }
  function here() {
    return {
      subject: $('subject').value,
      preview: $('preview').value,
      body: {
        blocks: mail.body.blocks,
        style: { color: $('color').value, back: $('backcolor').value, logo: $('logo').checked },
      },
    };
  }
  // Keeps what is on the screen. A language that was only looked at stays unwritten.
  function park() {
    if (mail.language === S.language) {
      mail.main = here();
      return;
    }
    if (mail.fresh && JSON.stringify(here()) === mail.seen) return;
    mail.texts[mail.language] = here();
    mail.fresh = false;
  }
  // flow: the flow as the page knows it. step: its number. language: the one to begin with.
  function flow(f, step, language) {
    var langs = S.languages;
    off = !S.canChange;
    $('langgone').hidden = true;
    $('name').hidden = true;
    $('flowname').hidden = false;
    $('flowname').textContent =
      word('js_flow_' + f.kind) + (f.body.steps.length > 1 ? ', ' + word('js_email_n', { n: step + 1 }) : '');
    $('groupbox').hidden = true;
    $('send').hidden = true;
    $('langs').hidden = langs.length < 2;
    mail = { flow: f, step: step, language: language, status: 'draft' };
    var pick = function (id) {
      mail.language = id;
      load();
      begin();
    };
    var load = function () {
      var all = f.body.steps[step].mail,
        own = all[mail.language],
        other = all[S.language] || all[Object.keys(all)[0]];
      var from =
        own ||
        (other
          ? copy(other)
          : {
              subject: '',
              preview: '',
              body: { blocks: [], style: { color: '#1d6a3f', back: '#eef1ed', logo: true } },
            });
      mail.subject = from.subject;
      mail.preview = from.preview;
      mail.body = copy(from.body);
      mail.own = !!own;
      $('langnote').textContent = own || langs.length < 2 ? '' : word('js_lang_missing');
    };
    load();
    app.seg(
      $('lang'),
      langs.map(function (l) {
        return [l.id, l.name + (f.body.steps[step].mail[l.id] ? '' : ', ' + word('js_lang_none'))];
      }),
      language,
      function (id) {
        if (!leave()) {
          app.press(
            $('lang'),
            langs
              .map(function (l) {
                return l.id;
              })
              .indexOf(mail.language)
          );
          return;
        }
        pick(id);
      }
    );
    begin();
  }
  function begin() {
    mail.open = -1;
    say('');
    app.page('editor', mail.flow ? 'automatic' : 'emails');
    $('subject').value = mail.subject;
    $('preview').value = mail.preview;
    $('color').value = mail.body.style.color;
    $('backcolor').value = mail.body.style.back;
    $('logo').checked = mail.body.style.logo;
    ['save', 'test'].forEach(function (x) {
      $(x).hidden = off;
    });
    $('adds').hidden = off;
    ['name', 'subject', 'preview', 'color', 'backcolor', 'logo', 'group'].forEach(function (x) {
      $(x).disabled = off;
    });
    $('save').className = 'btn2' + (mail.flow ? ' main' : '');
    adds();
    drawBlocks();
    if (!mail.flow) mail.seen = JSON.stringify(here());
    clean = state();
    preview();
    window.scrollTo(0, 0);
  }
  function state() {
    return JSON.stringify(collect());
  }
  function dirty() {
    return !!mail && !off && !root().hidden && state() !== clean;
  }
  function root() {
    return document.querySelector('#wgms [data-page=editor]');
  }
  function leave() {
    return !dirty() || window.confirm(word('js_unsaved'));
  }
  window.addEventListener('beforeunload', function (e) {
    if (dirty()) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  // ---- blocks ----
  var icons = {
    heading: 'fa-header',
    text: 'fa-align-left',
    button: 'fa-hand-pointer-o',
    image: 'fa-picture-o',
    products: 'fa-th-large',
    cart: 'fa-shopping-cart',
    order: 'fa-cube',
    coupon: 'fa-ticket',
    line: 'fa-minus',
    space: 'fa-arrows-v',
  };
  var fresh = {
    heading: function () {
      return H('');
    },
    text: function () {
      return P('');
    },
    button: function () {
      return B('');
    },
    image: function () {
      return { type: 'image', src: '', alt: '', link: '' };
    },
    products: function () {
      return { type: 'products', ids: [], button: '', price: true };
    },
    cart: function () {
      return { type: 'cart', price: true };
    },
    order: function () {
      return { type: 'order', button: '' };
    },
    coupon: function () {
      return { type: 'coupon' };
    },
    line: function () {
      return { type: 'line' };
    },
    space: function () {
      return { type: 'space', size: 24 };
    },
  };
  function adds() {
    var kind = mail.flow ? mail.flow.kind : '';
    fill(
      $('adds'),
      Object.keys(icons)
        .filter(function (t) {
          return (
            (t !== 'cart' || kind === 'cart') &&
            (t !== 'order' || kind === 'after' || kind === 'review') &&
            (t !== 'coupon' || kind)
          );
        })
        .map(function (t) {
          return button(
            word('js_b_' + t),
            function () {
              mail.body.blocks.push(fresh[t]());
              mail.open = mail.body.blocks.length - 1;
              drawBlocks();
              preview();
              var f =
                $('blocks').querySelector('.form input, .form textarea') ||
                $('blocks').lastChild.querySelector('button');
              if (f) f.focus();
            },
            '',
            icons[t]
          );
        })
    );
  }
  var drag = -1;
  function drawBlocks() {
    var list = mail.body.blocks;
    if (!list.length) {
      fill($('blocks'), [add(el('li', undefined, 'none quiet'), word('js_no_blocks'))]);
      return;
    }
    fill(
      $('blocks'),
      list.map(function (b, i) {
        var li = el('li'),
          head = el('div', undefined, 'head'),
          name = el('button', undefined, 'title');
        li.draggable = !off && mail.open !== i;
        name.type = 'button';
        name.disabled = off;
        add(name, icon(icons[b.type]), el('b', word('js_b_' + b.type)), el('span', b.text || b.alt || '', 'quiet'));
        name.setAttribute('aria-expanded', String(mail.open === i));
        name.addEventListener('click', function () {
          mail.open = mail.open === i ? -1 : i;
          drawBlocks();
        });
        head.append(name);
        if (!off)
          [
            ['js_up', 'fa-angle-up', -1],
            ['js_down', 'fa-angle-down', 1],
            ['js_remove', 'fa-trash-o', 0],
          ].forEach(function (m) {
            var x = add(el('button'), icon(m[1]));
            x.type = 'button';
            x.setAttribute('aria-label', word(m[0]) + ', ' + word('js_b_' + b.type));
            x.disabled = m[2] !== 0 && !list[i + m[2]];
            x.addEventListener('click', function () {
              if (m[2]) {
                var o = list[i + m[2]];
                list[i + m[2]] = b;
                list[i] = o;
              } else list.splice(i, 1);
              mail.open = -1;
              drawBlocks();
              preview();
              var at = $('blocks').children[Math.max(0, Math.min(list.length - 1, m[2] ? i + m[2] : i))],
                f = at && (at.querySelector('[data-m="' + m[0] + '"]:not(:disabled)') || at.querySelector('button'));
              if (f) f.focus();
            });
            x.dataset.m = m[0];
            head.append(x);
          });
        li.append(head);
        if (mail.open === i && !off) li.append(form(b));
        li.addEventListener('dragstart', function (e) {
          drag = i;
          e.dataTransfer.setData('text/plain', String(i));
        });
        li.addEventListener('dragover', function (e) {
          if (drag >= 0) {
            e.preventDefault();
            li.classList.add('over');
          }
        });
        li.addEventListener('dragleave', function () {
          li.classList.remove('over');
        });
        li.addEventListener('dragend', function () {
          drag = -1;
        });
        li.addEventListener('drop', function (e) {
          e.preventDefault();
          if (drag < 0 || drag === i) return;
          list.splice(i, 0, list.splice(drag, 1)[0]);
          drag = -1;
          mail.open = -1;
          drawBlocks();
          preview();
        });
        return li;
      })
    );
  }
  function bound(b, key, tag, type) {
    var i = el(tag || 'input');
    if (type) i.type = type;
    if (tag === 'textarea') i.rows = 5;
    i.value = b[key] === undefined ? '' : b[key];
    i.addEventListener('input', function () {
      b[key] = type === 'number' ? Number(i.value) : i.value;
      preview();
    });
    return i;
  }
  function tick(b, text, get, set) {
    var c = el('input');
    c.type = 'checkbox';
    c.checked = get();
    c.addEventListener('change', function () {
      set(c.checked);
      preview();
      drawBlocks();
    });
    return add(el('label', undefined, 'tick ms-tick'), c, text);
  }
  function form(b) {
    var f = el('div', undefined, 'form'),
      field = app.field;
    if (b.type === 'heading') f.append(field(word('js_f_text'), bound(b, 'text'), word('js_f_name')));
    if (b.type === 'text') f.append(field(word('js_f_text'), bound(b, 'text', 'textarea'), word('js_f_name')));
    if (b.type === 'heading' || b.type === 'text')
      f.append(
        tick(
          b,
          word('js_f_align'),
          function () {
            return b.align === 'center';
          },
          function (v) {
            b.align = v ? 'center' : 'left';
          }
        )
      );
    if (b.type === 'button') {
      f.append(field(word('js_b_button'), bound(b, 'text')));
      if (mail.flow && mail.flow.kind === 'cart')
        f.append(
          tick(
            b,
            word('js_f_tocart'),
            function () {
              return b.to === 'cart';
            },
            function (v) {
              b.to = v ? 'cart' : '';
            }
          )
        );
      if (b.to !== 'cart') f.append(field(word('js_f_link'), bound(b, 'link', 'input', 'url')));
    }
    if (b.type === 'image')
      add(
        f,
        field(word('js_f_src'), bound(b, 'src', 'input', 'url')),
        field(word('js_f_alt'), bound(b, 'alt')),
        field(word('js_f_link'), bound(b, 'link', 'input', 'url'))
      );
    if (b.type === 'space') f.append(field(word('js_f_size'), bound(b, 'size', 'input', 'number')));
    if (b.type === 'cart')
      add(
        f,
        el('p', word('js_f_cart'), 'quiet'),
        tick(
          b,
          word('js_f_price'),
          function () {
            return b.price !== false;
          },
          function (v) {
            b.price = v;
          }
        )
      );
    if (b.type === 'order')
      add(f, el('p', word('js_f_order'), 'quiet'), field(word('js_f_orderlink'), bound(b, 'button')));
    if (b.type === 'coupon') f.append(el('p', word('js_f_coupon'), 'quiet'));
    if (b.type === 'products') {
      var chosen = el('div', undefined, 'chosen'),
        find = el('input'),
        found = el('div', undefined, 'found'),
        timer;
      var draw = function () {
        if (!b.ids.length) {
          fill(chosen, []);
          return;
        }
        ask('products', { ids: b.ids }).then(function (a) {
          if (a.error) {
            fill(chosen, [el('p', a.error, 'err')]);
            return;
          }
          fill(
            chosen,
            b.ids.map(function (id) {
              var p = a.products.filter(function (x) {
                return x.id === id;
              })[0];
              return button((p ? p.name : word('js_gone_product', { id: id })) + ' ×', function () {
                b.ids.splice(b.ids.indexOf(id), 1);
                draw();
                preview();
              });
            })
          );
        });
      };
      find.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          ask('products', { find: find.value }).then(function (a) {
            fill(
              found,
              a.error
                ? [el('p', a.error, 'err')]
                : a.products.map(function (p) {
                    return button(
                      p.name,
                      function () {
                        if (b.ids.indexOf(p.id) < 0 && b.ids.length < 12) b.ids.push(p.id);
                        draw();
                        preview();
                      },
                      'bare',
                      'fa-plus'
                    );
                  })
            );
          });
        }, 250);
      });
      add(
        f,
        chosen,
        field(word('js_f_find'), find),
        found,
        tick(
          b,
          word('js_f_price'),
          function () {
            return b.price !== false;
          },
          function (v) {
            b.price = v;
          }
        ),
        field(word('js_f_button'), bound(b, 'button'))
      );
      draw();
    }
    return f;
  }

  // ---- saving and seeing ----
  function collect() {
    if (mail.flow) return here();
    park();
    return {
      subject: mail.main.subject,
      preview: mail.main.preview,
      body: mail.main.body,
      texts: mail.texts,
      id: mail.id,
      name: $('name').value,
      group: Number($('group').value) || 0,
    };
  }
  var wait,
    turn = 0;
  function preview() {
    clearTimeout(wait);
    wait = setTimeout(function () {
      if (!mail) return;
      var mine = ++turn,
        d = mail.flow ? collect() : Object.assign(here(), { language: mail.language }),
        go = mail.flow
          ? ask('renderFlow', {
              kind: mail.flow.kind,
              step: mail.step,
              language: mail.language,
              mail: d,
              coupon: mail.flow.body.steps[mail.step].coupon,
            })
          : ask('render', d);
      go.then(function (a) {
        if (mine !== turn || !mail) return;
        if (a.error) {
          say(a.error, 'bad');
          return;
        }
        $('frame').srcdoc = a.html;
        $('vsubject').textContent = a.subject || word('js_no_subject');
        $('vnote').textContent = mail.flow ? word(a.real ? 'js_real' : 'js_made_up', { who: a.real }) : '';
      });
    }, 250);
  }
  ['subject', 'preview', 'color', 'backcolor', 'logo'].forEach(function (x) {
    $(x).addEventListener('input', function () {
      if (mail) preview();
    });
  });
  var sizes = $('width').querySelectorAll('button');
  sizes.forEach(function (b, i) {
    b.addEventListener('click', function () {
      sizes.forEach(function (x) {
        x.setAttribute('aria-pressed', String(x === b));
      });
      $('frame').style.maxWidth = i ? '390px' : '';
    });
  });
  $('back').addEventListener('click', function () {
    if (!leave()) return;
    say('');
    var f = mail.flow;
    mail = null;
    if (f) app.go('automatic', f.kind);
    else app.go('emails');
  });
  var saving = false;
  function save() {
    if (saving) return Promise.resolve({ error: '' });
    saving = true;
    var d = collect(),
      before = state(),
      go;
    if (mail.flow) {
      var body = copy(mail.flow.body);
      body.steps[mail.step].mail[mail.language] = d;
      go = ask('saveFlow', { kind: mail.flow.kind, rev: mail.flow.rev, body: body });
    } else go = ask('saveCampaign', mail.id ? Object.assign({ rev: mail.rev }, d) : d);
    return go.then(function (a) {
      saving = false;
      if (a.error) {
        say(a.error, 'bad');
        return a;
      }
      if (mail.flow) {
        mail.flow.body = a.body;
        mail.flow.rev = a.rev;
        mail.flow.finished = a.finished;
        mail.own = true;
        $('langnote').textContent = '';
        var at = S.languages
          .map(function (l) {
            return l.id;
          })
          .indexOf(mail.language);
        if ($('lang').children[at]) $('lang').children[at].textContent = S.languages[at].name;
      } else {
        mail.id = a.id;
        mail.rev = a.rev;
        app.address('emails/' + a.id);
        tongues();
      }
      clean = before;
      if (!mail.flow && !d.id) {
        var p = JSON.parse(clean);
        p.id = a.id;
        clean = JSON.stringify(p);
      }
      return a;
    });
  }
  $('save').addEventListener('click', function () {
    save().then(function (a) {
      if (a.error === undefined) say(word('js_saved'));
    });
  });
  $('langgone').addEventListener('click', function () {
    delete mail.texts[mail.language];
    mail.language = S.language;
    mail.subject = mail.main.subject;
    mail.preview = mail.main.preview;
    mail.body = copy(mail.main.body);
    var was = clean;
    begin();
    clean = was;
    tongues();
  });
  $('test').addEventListener('click', function () {
    var f = el('input');
    f.type = 'email';
    f.maxLength = 96;
    f.value = mail.flow ? app.owner() : S.settings.owner || S.email;
    app.dialog(
      word('js_test_title'),
      [app.field(word('js_to'), f, mail.flow ? word('js_test_own') : '')],
      word('button_test'),
      function () {
        var d = mail.flow ? collect() : Object.assign(here(), { language: mail.language });
        d.email = f.value;
        return mail.flow
          ? ask('testFlow', { kind: mail.flow.kind, step: mail.step, language: mail.language, mail: d, email: f.value })
          : ask('test', d);
      },
      function () {
        say(word('js_test_sent'));
      }
    );
  });
  $('send').addEventListener('click', function () {
    save().then(function (a) {
      if (a.error === undefined) app.review(mail.id, $('name').value, mail.main.subject, Number($('group').value) || 0);
    });
  });
  return {
    campaign: campaign,
    flow: flow,
    leave: leave,
    dirty: dirty,
    close: function () {
      mail = null;
    },
  };
};
