// SEO Studio: pages as a visitor gets them, what is written into them, sitemap, assistants. Copyright (C) 2026 WebGuard Services.
document.addEventListener('DOMContentLoaded', function () {
  var G = window.WGSEO;
  if (!G) return;
  var S = G.S,
    K = G.K,
    $ = K.$,
    el = K.el,
    add = K.add,
    fill = K.fill,
    icon = K.icon,
    word = K.word,
    button = K.button,
    say = K.say,
    empty = K.empty,
    ask = K.ask,
    num = G.num,
    many = G.many,
    part = G.part,
    line = G.line;
  var base;
  try {
    base = new URL(S.base, location.href);
  } catch (e) {
    base = null;
  }
  var here = base && base.origin === location.origin;
  function get(url) {
    var stop = new AbortController(),
      t = setTimeout(function () {
        stop.abort();
      }, 25000);
    return fetch(url, { credentials: 'omit', redirect: 'follow', cache: 'no-store', signal: stop.signal })
      .then(function (r) {
        return r.text().then(function (x) {
          clearTimeout(t);
          return {
            ok: r.ok,
            status: r.status,
            type: r.headers.get('content-type') || '',
            robots: r.headers.get('x-robots-tag') || '',
            url: r.url,
            text: x.slice(0, 4000000),
            size: x.length,
          };
        });
      })
      .catch(function () {
        clearTimeout(t);
        return null;
      });
  }
  function plainFile(r) {
    return r && r.ok && !/^\s*</.test(r.text) && /text\/plain|octet|^$/.test(r.type) ? r.text : null;
  }
  // What robots.txt says to one program. Its own part counts, else the part for everyone. The longest fitting line wins.
  function allowed(text, agent, path) {
    var groups = [],
      cur = null,
      open = false;
    text.split(/\r?\n/).forEach(function (l) {
      l = l.replace(/#.*/, '').trim();
      var m = /^([a-z-]+)\s*:\s*(.*)$/i.exec(l);
      if (!m) return;
      var k = m[1].toLowerCase(),
        v = m[2].trim();
      if (k === 'user-agent') {
        v = v.toLowerCase().replace(/[^a-z_*-].*$/, '');
        if (!open) {
          cur = { agents: [], rules: [] };
          groups.push(cur);
          open = true;
        }
        cur.agents.push(v);
      } else if ((k === 'allow' || k === 'disallow') && cur) {
        open = false;
        cur.rules.push([k, v]);
      } else if (cur) open = false;
    });
    function named(x) {
      return groups.filter(function (g) {
        return g.agents.indexOf(x.toLowerCase()) >= 0;
      });
    }
    var mine = named(agent);
    if (!mine.length && agent === 'Applebot') mine = named('Googlebot');
    if (!mine.length)
      mine = groups.filter(function (g) {
        return g.agents.indexOf('*') >= 0;
      });
    var best = ['allow', ''];
    mine.forEach(function (g) {
      g.rules.forEach(function (r) {
        if (!r[1]) return;
        var re = new RegExp(
          '^' +
            r[1]
              .replace(/[.+?^{}()|[\]\\]/g, '\\$&')
              .replace(/\*/g, '.*')
              .replace(/\$(?!$)/g, '\\$')
        );
        if (re.test(path) && (r[1].length > best[1].length || (r[1].length === best[1].length && r[0] === 'allow')))
          best = r;
      });
    });
    return best[0] === 'allow';
  }

  // ---- reading one page ----
  var TAGS = {
    ga4: /\bG-[A-Z0-9]{6,12}\b/g,
    gtm: /\bGTM-[A-Z0-9]{4,9}\b/g,
    ads: /\bAW-\d{6,12}\b/g,
    ua: /\bUA-\d{4,10}-\d{1,3}\b/g,
    meta: /fbq\(\s*['"]init['"]\s*,\s*['"]?(\d{6,20})/g,
    tiktok: /ttq\.load\(\s*['"]([A-Z0-9]{10,30})/g,
    bing: /\bti\s*:\s*["'](\d{6,12})["']/g,
    clarity: /clarity\.ms\/tag|["']clarity["']\s*,\s*["']script["']\s*,\s*["']([a-z0-9]{6,14})/g,
    pinterest: /pintrk\(\s*['"]load['"]\s*,\s*['"](\d{8,20})/g,
    hotjar: /hjid\s*:\s*(\d{4,10})/g,
  };
  var SHOPS = ['Organization', 'OnlineStore', 'Store', 'LocalBusiness', 'OnlineBusiness'];
  function same(a, b) {
    return (
      String(a || '')
        .replace(/\s+/g, ' ')
        .trim() ===
      String(b || '')
        .replace(/\s+/g, ' ')
        .trim()
    );
  }
  function bare(h) {
    return h.replace(/^www\./, '').toLowerCase();
  }
  function read(p, r) {
    var doc = new DOMParser().parseFromString(r.text, 'text/html'),
      all = function (s) {
        return Array.prototype.slice.call(doc.querySelectorAll(s));
      },
      val = function (s) {
        var e = doc.querySelector(s);
        return e ? (e.getAttribute('content') || e.getAttribute('href') || '').trim() : '';
      },
      found = {},
      facts = {},
      ours = '[data-webguard="seo"]';
    var types = {},
      top = {},
      broken = 0,
      product = null;
    function walk(x, deep) {
      if (Array.isArray(x))
        x.forEach(function (y) {
          walk(y, deep);
        });
      else if (x && typeof x === 'object' && deep < 12) {
        [].concat(x['@type'] || []).forEach(function (t) {
          t = String(t).split(/[\/#]/).pop();
          types[t] = (types[t] || 0) + 1;
          if (t === 'Product' && !product) product = x;
        });
        Object.keys(x).forEach(function (k) {
          if (x[k] && typeof x[k] === 'object') walk(x[k], deep + 1);
        });
      }
    }
    all('script[type="application/ld+json"]').forEach(function (s) {
      var d;
      try {
        d = JSON.parse(s.textContent);
      } catch (e) {
        broken++;
        return;
      }
      walk(d, 0);
      [].concat(d && d['@graph'] ? d['@graph'] : d).forEach(function (x) {
        var t = x && x['@type'];
        if (typeof t === 'string') top[t] = (top[t] || 0) + 1;
      });
    });
    all('[itemtype]').forEach(function (e) {
      var t = e.getAttribute('itemtype').split('/').pop();
      if (!types[t]) types[t] = 1;
      if (t === 'Product' && !e.parentElement.closest('[itemtype]') && top.Product) top.Product++;
    });
    var byUs = all('script' + ours)
      .map(function (s) {
        return s.textContent;
      })
      .join(' ');
    function who(have, us) {
      return us ? 'us' : have ? 'theme' : '';
    }
    facts.product = who(types.Product || types.ProductGroup, byUs.indexOf('"@type":"Product"') >= 0);
    facts.crumbs = who(types.BreadcrumbList, byUs.indexOf('"BreadcrumbList"') >= 0);
    facts.shop = who(
      SHOPS.some(function (t) {
        return types[t];
      }),
      byUs.indexOf('"OnlineStore"') >= 0
    );
    facts.share = who(
      val('meta[property="og:title"]') || val('meta[property="og:image"]'),
      doc.querySelector('meta[property="og:title"]' + ours)
    );
    facts.main = who(doc.querySelector('link[rel="canonical" i]'), doc.querySelector('link[rel="canonical"]' + ours));
    facts.langs = who(doc.querySelector('link[hreflang]'), doc.querySelector('link[hreflang]' + ours));
    // Only code counts: a number that stands in the text of a page is no tag.
    var scripts = '';
    all('script:not([type="application/ld+json"])').forEach(function (s) {
      scripts += (s.getAttribute('src') || '') + '\n' + s.textContent + '\n';
    });
    all('noscript iframe, noscript img, iframe').forEach(function (e) {
      scripts += (e.getAttribute('src') || '') + '\n';
    });
    all('noscript').forEach(function (e) {
      scripts += e.textContent + '\n';
    });
    var tags = {};
    Object.keys(TAGS).forEach(function (k) {
      var ids = {},
        x;
      TAGS[k].lastIndex = 0;
      while ((x = TAGS[k].exec(scripts))) ids[x[1] || x[0]] = 1;
      if (Object.keys(ids).length) tags[k] = Object.keys(ids).slice(0, 4);
    });
    facts.tags = tags;
    facts.consent = /gtag\(\s*['"]consent['"]/.test(scripts) ? 1 : 0;
    facts.verify = val('meta[name="google-site-verification" i]') ? 1 : 0;
    if (!r.ok) found.l_status = String(r.status);
    var robots = val('meta[name="robots" i]') + ' ' + val('meta[name="googlebot" i]') + ' ' + r.robots;
    if (/noindex|\bnone\b/i.test(robots)) found.l_robots = robots.trim();
    var titles = all('head title');
    if (titles.length !== 1 || !titles[0].textContent.trim()) found.l_title = String(titles.length);
    else if (p.title && !same(titles[0].textContent, p.title)) found.l_other = titles[0].textContent.trim();
    if (!val('meta[name="viewport" i]')) found.l_viewport = '';
    if (r.url.indexOf('https:') === 0) {
      var mixed = all(
        'img[src^="http:"],script[src^="http:"],link[rel=stylesheet][href^="http:"],iframe[src^="http:"]'
      ).length;
      if (mixed) found.l_mixed = String(mixed);
    }
    var main = val('link[rel="canonical" i]');
    if (main) {
      try {
        if (bare(new URL(main, r.url).hostname) !== bare(base.hostname)) found.l_elsewhere = main;
      } catch (e) {
        found.l_elsewhere = main;
      }
    } else if (p.type !== 'home') found.l_main = '';
    var twice = [];
    [
      ['link[rel="canonical" i]', 'tab_pages'],
      ['meta[name="description" i]', ''],
      ['meta[property="og:title"]', ''],
      ['meta[name="robots" i]', ''],
    ].forEach(function (x) {
      if (all('head ' + x[0]).length > 1) twice.push(x[0].replace(/^.*="|" i\]|"\]/g, ''));
    });
    ['Product', 'BreadcrumbList'].concat(SHOPS).forEach(function (t) {
      if (top[t] > 1) twice.push(t);
    });
    if (twice.length) found.l_twice = twice.join(', ');
    if (broken) found.l_broken = String(broken);
    if (p.type === 'product' && !facts.product && !broken) found.l_product = '';
    // Only these two kinds have something Google shows of it.
    if (((p.type === 'category' && !facts.crumbs) || (p.type === 'home' && !facts.shop)) && !broken) found.l_data = '';
    // One that is empty in OpenCart is told from there. The home page is not in that list.
    if (!val('meta[name="description" i]') && (p.description || p.type === 'home')) found.l_desc = '';
    if (p.type !== 'home' && !doc.querySelector('h1')) found.l_h1 = '';
    if (!(val('meta[property="og:title"]') && val('meta[property="og:image"]'))) found.l_share = '';
    var noalt = Array.prototype.filter.call(doc.images, function (i) {
      return !i.hasAttribute('alt');
    }).length;
    if (noalt) found.l_alt = String(noalt);
    if (!doc.documentElement.getAttribute('lang')) found.l_lang = '';
    if (r.size > 2000000) found.l_size = G.size(r.size);
    if (p.type === 'product') {
      var offer = product && [].concat(product.offers || [])[0];
      doc.querySelectorAll('script,style,noscript,template').forEach(function (e) {
        e.remove();
      });
      var text = doc.body ? doc.body.textContent.replace(/\s+/g, ' ').trim() : '';
      facts.ai = {
        text: text.length >= 500 ? 1 : 0,
        price:
          (offer && (offer.price || offer.lowPrice || offer.priceSpecification)) ||
          doc.querySelector('[itemprop="price"]')
            ? 1
            : 0,
        product: facts.product ? 1 : 0,
        stock: (offer && offer.availability) || doc.querySelector('[itemprop="availability"]') ? 1 : 0,
        brand: (product && product.brand) || doc.querySelector('[itemprop="brand"]') ? 1 : 0,
        snippet: /nosnippet|max-snippet\s*:\s*0\b/i.test(robots) ? 0 : 1,
      };
    }
    facts.found = Object.keys(found);
    facts.url = r.url.slice(0, 300);
    return { type: p.type, id: p.id, found: found, facts: facts };
  }
  function failed(p) {
    return { type: p.type, id: p.id, failed: 1 };
  }

  // The whole store: robots.txt and the list of pages.
  function storeRow(files) {
    var robots = plainFile(files[0]),
      found = {},
      mapped = files[1] && files[1].ok && /<(urlset|sitemapindex)\b/.test(files[1].text);
    if (!files[0] || files[0].status >= 500) return { type: 'store', id: 0, failed: 1 };
    if (robots !== null && !allowed(robots, 'Googlebot', base.pathname)) found.s_blocked = '';
    if (!mapped && !(robots !== null && /^\s*sitemap\s*:/im.test(robots))) found.s_sitemap = '';
    return { type: 'store', id: 0, found: found, facts: {} };
  }
  function storeFiles() {
    return Promise.all([get(base.origin + '/robots.txt'), get(base.origin + '/sitemap.xml')]);
  }

  // ---- many pages, one after another ----
  var Q = { rows: [], at: 0, on: false, stop: false, sent: 0, failed: 0 };
  function showQueue(text, share) {
    $('queue').hidden = !text;
    $('queuetext').textContent = text || '';
    G.progress($('queuebar'), share || 0);
  }
  if (['5', '20', '50', '200'].indexOf(G.lasting('each')) >= 0) {
    $('each').value = G.lasting('each');
  }
  K.syncMenus();
  $('each').addEventListener('change', function () {
    G.lasting('each', $('each').value);
  });
  $('queuestop').addEventListener('click', function () {
    Q.stop = true;
  });
  $('open').addEventListener('click', function () {
    if (Q.at && Q.at < Q.rows.length) {
      run();
      return;
    }
    start();
  });
  function start() {
    if (Q.on) return;
    if (!here) {
      say(word('js_not_here'), 'info');
      return;
    }
    Q = { rows: [], at: 0, on: true, stop: false, sent: 0, failed: 0 };
    $('open').disabled = true;
    say('');
    showQueue(word('js_p_progress', { done: 0, all: '', share: 0 }).replace(' of ,', ','), 0);
    ask('queue', { each: Number($('each').value) }).then(function (a) {
      if (a.error) {
        done(a.error);
        return;
      }
      Q.rows = a.rows;
      ask('visitBegin').then(function (b) {
        if (b.error) {
          done(b.error);
          return;
        }
        storeFiles().then(function (f) {
          ask('visited', { rows: [storeRow(f)] }).then(function () {
            Q.on = false;
            run();
          });
        });
      });
    });
  }
  function run() {
    var pack = [],
      busy = 0,
      out = false;
    Q.on = true;
    Q.stop = false;
    $('open').disabled = true;
    Q.seen = Q.at;
    function send(then) {
      var some = pack.splice(0, 10);
      if (!some.length) {
        then();
        return;
      }
      ask('visited', { rows: some }).then(function (a) {
        if (a.error) {
          Q.stop = true;
          out = true;
          done(a.error);
          return;
        }
        Q.sent += some.length;
        then();
      });
    }
    function finish() {
      if (out) return;
      out = true;
      send(function () {
        done('');
      });
    }
    function next() {
      if (out) return;
      if (Q.stop || Q.at >= Q.rows.length) {
        if (!busy) finish();
        return;
      }
      var p = Q.rows[Q.at++];
      busy++;
      (p.type === 'home'
        ? Promise.all([get(p.url), get(S.base + 'index.php?route=product/search&search=a')])
        : get(p.url).then(function (r) {
            return [r];
          })
      ).then(function (r) {
        var row;
        try {
          row = r[0] ? read(p, r[0]) : failed(p);
          if (r[0] && p.type === 'home' && r[1] && r[1].ok) {
            var d = new DOMParser().parseFromString(r[1].text, 'text/html'),
              m = d.querySelector('meta[name="robots" i]');
            row.facts.search = m ? (m.getAttribute('data-webguard') === 'seo' ? 'us' : 'theme') : 'none';
          }
        } catch (e) {
          row = failed(p);
        }
        if (row.failed) Q.failed++;
        pack.push(row);
        busy--;
        Q.seen++;
        showQueue(
          word('js_p_progress', {
            done: num(Q.seen),
            all: num(Q.rows.length),
            share: Math.round((Q.seen / Q.rows.length) * 100),
          }),
          Math.round((Q.seen / Q.rows.length) * 100)
        );
        if (pack.length >= 10) send(next);
        else next();
      });
    }
    if (!Q.rows.length) {
      done('');
      return;
    }
    next();
    next();
    next();
  }
  function done(error) {
    Q.on = false;
    $('open').disabled = false;
    showQueue('');
    if (error) say(error, 'bad');
    else {
      var rest = Q.rows.length - Q.at;
      say(
        [
          many('js_p_done', Q.at - Q.failed),
          Q.failed ? word('js_p_failed', { n: num(Q.failed) }) : '',
          rest ? word('js_p_rest', { n: num(rest) }) : '',
        ]
          .filter(Boolean)
          .join(' '),
        Q.failed || rest ? 'warn' : 'good'
      );
    }
    G.last = null;
    $('open').lastElementChild.textContent = word(Q.at && Q.at < Q.rows.length ? 'js_p_go' : 'js_p_open_again');
    visits();
  }
  // One page again, for a list of findings.
  G.recheckLive = function (code, r) {
    if (!here) return Promise.resolve({ state: 'unsure' });
    if (r.type === 'store')
      return storeFiles().then(function (f) {
        var row = storeRow(f);
        if (row.failed) return { state: 'unsure' };
        return ask('visited', { rows: [row] }).then(function (a) {
          return a.error ? a : { state: code in row.found ? 'still' : 'fixed' };
        });
      });
    return ask('queue', { type: r.type, id: r.id }).then(function (a) {
      if (a.error) return a;
      if (!a.rows.length) return { state: 'unsure' };
      return get(a.rows[0].url).then(function (x) {
        if (!x) return { state: 'unsure' };
        var row = read(a.rows[0], x);
        return ask('visited', { rows: [row] }).then(function (b) {
          return b.error ? b : { state: code in row.found ? 'still' : 'fixed' };
        });
      });
    });
  };

  // ---- in the page ----
  // L is what the last opening read. Older pages stay in the list and are left out of the sums.
  var T = null,
    V = [],
    L = [],
    shownVisits = 20,
    GROUPS = ['product', 'crumbs', 'share', 'main', 'shop', 'robots', 'langs'],
    ON = {
      product: ['product'],
      crumbs: ['product', 'category', 'manufacturer', 'information'],
      shop: ['home'],
      share: ['product', 'category', 'manufacturer', 'information', 'home'],
      main: ['product', 'category', 'manufacturer', 'information'],
      langs: ['product', 'category', 'manufacturer', 'information'],
      robots: ['home'],
    };
  function visits() {
    return ask('visits').then(function (a) {
      if (a.error) {
        fill($('visits'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      V = a.rows;
      L = V.filter(function (v) {
        return v.seen >= a.begun;
      });
      drawVisits();
      drawSwitches();
      trackers();
    });
  }
  function drawVisits() {
    $('openedat').textContent = L.length ? word('js_p_seen', { date: L[0].seen.slice(0, 16) }) : '';
    if (!here) {
      fill($('visits'), [empty(word('js_not_here_text'), word('js_not_here'), 'fa-question-circle')]);
      $('open').disabled = true;
      return;
    }
    if (!V.length) {
      fill($('visits'), [empty(word('js_p_never'), word('js_p_never_text'), 'fa-file-text-o')]);
      return;
    }
    if (!(Q.at && Q.at < Q.rows.length)) $('open').lastElementChild.textContent = word('js_p_open_again');
    var bad = function (v) {
        return v.facts && v.facts.found
          ? v.facts.found.filter(function (c) {
              return S.checks[c] && S.checks[c].level;
            }).length
          : 0;
      },
      sorted = V.slice().sort(function (a, b) {
        return a.ok - b.ok || bad(b) - bad(a);
      });
    G.list(
      $('visits'),
      sorted.slice(0, shownVisits).map(function (v) {
        var name = v.name || word('js_type_' + v.type),
          tags = el('div', undefined, 'se-tags');
        ((v.ok && v.facts && v.facts.found) || [])
          .filter(function (c) {
            return S.checks[c] && S.checks[c].level;
          })
          .sort(function (a, b) {
            return S.checks[a].level - S.checks[b].level;
          })
          .forEach(function (c) {
            var a = el(
              'a',
              S.text['js_v_' + c] ? word('js_v_' + c) : part('js_c_' + c, 0),
              'rs-state ' + (S.checks[c].level === 1 ? 'bad' : S.checks[c].level === 2 ? 'se-warn' : '')
            );
            a.href = G.place('#findings/' + c);
            tags.append(a);
          });
        var worst =
          v.ok && v.facts && v.facts.found
            ? v.facts.found.reduce(function (m, c) {
                var l = S.checks[c] ? S.checks[c].level : 0;
                return l && l < m ? l : m;
              }, 9)
            : 9;
        return line(
          !v.ok ? 'info' : worst < 9 ? G.LEVEL[worst] : 'good',
          name,
          [
            [
              v.type === 'home' ? '' : word('js_type_' + v.type),
              // Its own time only where it is not of the last opening.
              L.indexOf(v) < 0 ? word('js_p_one', { date: v.seen.slice(0, 16) }) : '',
            ]
              .filter(Boolean)
              .join('. '),
            tags.children.length ? tags : '',
          ],
          !v.ok
            ? add(el('div', undefined, 'rs-acts'), el('span', word('js_p_unopened'), 'rs-state info'))
            : add(
                el('div', undefined, 'rs-acts'),
                bad(v) ? '' : el('span', word('js_p_fine'), 'rs-state good'),
                G.link(word('js_visit'), G.visitOf(v), 'bare', 'fa-external-link', true)
              )
        );
      }),
      ''
    );
    if (sorted.length > shownVisits)
      $('visits').append(
        add(
          el('div', undefined, 'rs-acts se-more'),
          button(word('js_more'), function () {
            shownVisits += 50;
            drawVisits();
          })
        )
      );
  }
  // Who writes a group on the pages that were opened.
  function stateOf(g) {
    var rows = L.filter(function (v) {
        return v.ok && v.facts && ON[g].indexOf(v.type) >= 0;
      }),
      get = function (v) {
        return g === 'robots' ? (v.facts.search === 'none' ? '' : v.facts.search) : v.facts[g];
      };
    rows =
      g === 'robots'
        ? rows.filter(function (v) {
            return v.facts.search;
          })
        : rows;
    if (!rows.length) return ['info', word(T && T.on[g] ? 'js_w_set' : 'js_w_unknown'), 0];
    var us = rows.filter(function (v) {
        return get(v) === 'us';
      }).length,
      them = rows.filter(function (v) {
        return get(v) === 'theme';
      }).length;
    if (T && T.on[g])
      return us
        ? ['good', word('js_w_on'), them]
        : them
          ? ['info', word('js_w_theme'), them]
          : ['info', word('js_w_set'), 0];
    return them === rows.length
      ? ['good', word('js_w_theme'), them]
      : them
        ? ['info', word('js_w_part', { n: num(them), all: num(rows.length) }), them]
        : ['info', word('js_w_none'), 0];
  }
  // What it could look like, drawn from words of our own. Never the page of somebody.
  function example(g) {
    var x = word('js_x_' + g).split('|'),
      box = el('div', undefined, 'se-x se-x-' + g);
    box.setAttribute('role', 'img');
    box.setAttribute('aria-label', word('js_x') + ', ' + x.join(', '));
    function put(cls, text) {
      var e = el('span', text, cls);
      box.append(e);
      return e;
    }
    if (g === 'product') {
      put('t', x[0]);
      put('d', x[1]);
    } else if (g === 'crumbs') {
      x.forEach(function (t, i) {
        if (i) put('s', '›');
        put(i ? 'c' : 'u', t);
      });
    } else if (g === 'shop' || g === 'share') {
      put('p').append(icon(g === 'shop' ? 'fa-shopping-bag' : 'fa-picture-o'));
      put('t', x[0]);
      put('d', x[1]);
    } else if (g === 'main') {
      put('old', x[0]);
      put('s').append(icon('fa-long-arrow-right'));
      put('c', x[1]);
    } else if (g === 'langs') {
      for (var i = 0; i < x.length; i += 2) {
        put('l', x[i]);
        put('u', x[i + 1]);
      }
    } else {
      put('old', x[0]);
      put('l', x[1]);
    }
    return box;
  }
  // One clear switch. Switching on shows first what will be written, switching off is done at once.
  function toggle(g, may) {
    var on = !!T.on[g],
      b = el('button', undefined, 'wg-switch');
    b.type = 'button';
    b.setAttribute('role', 'switch');
    b.setAttribute('aria-checked', String(on));
    b.setAttribute('aria-label', part('js_g_' + g, 0));
    b.append(el('i'), el('span', word(on ? 'js_m_on' : 'js_m_off')));
    b.disabled = !may || (S.reading && !on);
    b.addEventListener('click', function () {
      if (!on) {
        show(g);
        return;
      }
      b.disabled = true;
      flip(g, false);
    });
    return b;
  }
  // What is known of the languages of the store, for the marks of them.
  function languageState() {
    var X = T.languages;
    if (X.mode === 'code') return word('js_lang_code', { code: X.code });
    if (X.mode === 'one') return word('js_lang_one');
    if (T.on.langs) return word('js_w_on');
    if (X.mode === 'stores') return word(X.ok ? 'js_lang_stores' : 'js_lang_stores_no');
    return word(!X.tries.length ? 'js_lang_none' : X.ok ? 'js_lang_ok' : X.tried ? 'js_lang_no' : 'js_lang_untried');
  }
  function tagRow(g) {
    var may = S.maySwitch,
      on = T.on[g],
      s = stateOf(g),
      X = T.languages,
      end = el('div', undefined, 'rs-acts'),
      unknown = s[1] === word('js_w_unknown'),
      notes = [part('js_g_' + g, 1)],
      can = true;
    if (g === 'langs') {
      notes.push(el('div', languageState(), 'se-only'));
      can = X.mode !== 'code' && X.mode !== 'one' && (on || X.ok);
      if (!on && X.mode === 'own' && !X.ok && X.tries.length && may)
        end.append(button(word('js_lang_try'), tryLanguages, '', 'fa-language'));
    } else if (!unknown && s[1] !== word('js_w_none')) notes.push(el('div', s[1], 'se-only'));
    if (
      g === 'robots' &&
      T.robots &&
      here &&
      !allowed(T.robots, 'Googlebot', base.pathname + 'index.php?route=product/search&search=a')
    )
      notes.push(word('js_g_robotstxt'));
    if (can) {
      end.append(
        button(
          word('js_g_preview'),
          function () {
            show(g);
          },
          'bare',
          'fa-eye'
        ),
        toggle(g, may)
      );
    }
    var li = line('', part('js_g_' + g, 0), notes, end);
    li.classList.add('se-tag');
    li.dataset.group = g;
    li.prepend(example(g));
    return li;
  }
  function drawSwitches() {
    if (!T) return;
    G.list($('switches'), GROUPS.map(tagRow), '');
    // Once for all of them, with the one way on.
    var none = !L.length;
    fill(
      $('opened'),
      none
        ? here
          ? [el('span', word('js_w_ask') + ' '), G.link(word('js_live_open'), '#pages/open', '', 'fa-play')]
          : [el('span', word('js_w_ask'))]
        : [el('span', word('js_w_seen', { date: L[0].seen.slice(0, 16) }))]
    );
  }
  function flip(g, on, then) {
    ask('tagSwitch', { group: g, on: on }).then(function (a) {
      if (a.error) {
        if (then) then(a.error);
        else {
          say(a.error, 'bad');
          drawSwitches();
        }
        return;
      }
      T.on[g] = a.on;
      if (then) then('');
      say(word(a.on ? 'js_g_switched_on' : 'js_g_switched_off'));
      drawSwitches();
    });
  }
  function tryLanguages() {
    if (!here) {
      say(word('js_not_here'), 'info');
      return;
    }
    say(word('js_g_wait'), 'info');
    var tries = T.languages.tries,
      short = tries.map(function (t) {
        return t.code.slice(0, 2).toLowerCase();
      }),
      clash = tries.some(function (t, i) {
        return tries.some(function (u, j) {
          return u.code !== t.code && short[i] === short[j];
        });
      });
    Promise.all(
      tries.map(function (t) {
        return get(t.url);
      })
    ).then(function (r) {
      if (
        r.some(function (x) {
          return !x || !x.ok;
        })
      ) {
        say(word('js_lang_unsure'), 'info');
        return;
      }
      var fine = r.every(function (x, i) {
        var l = (
          new DOMParser().parseFromString(x.text, 'text/html').documentElement.getAttribute('lang') || ''
        ).toLowerCase();
        return clash ? l === tries[i].code.toLowerCase() : l.slice(0, 2) === short[i];
      });
      ask('languageProof', { ok: fine }).then(function (a) {
        if (a.error) {
          say(a.error, 'bad');
          return;
        }
        T.languages.ok = fine;
        T.languages.tried = 'now';
        say(word(fine ? 'js_lang_ok' : 'js_lang_no'), fine ? 'good' : 'warn');
        drawSwitches();
      });
    });
  }
  // What exactly would stand in a page.
  var G1 = '';
  function show(g) {
    G1 = g;
    $('gname').textContent = part('js_g_' + g, 0);
    $('gwhat').textContent = word('js_g_exact');
    $('gerror').hidden = true;
    $('gon').hidden = T.on[g] || !S.maySwitch || S.reading;
    $('gon').disabled = false;
    $('gcode').textContent = '';
    fill($('gpage'), []);
    $('gdialog').showModal();
    var kinds = g === 'robots' ? ['search'] : ON[g],
      pages = V.filter(function (v) {
        return v.ok && kinds.indexOf(v.type) >= 0;
      }).slice(0, 30);
    function ready(list) {
      K.options(
        $('gpage'),
        list.map(function (v) {
          return [
            v.type + '/' + v.id,
            (v.name || word('js_type_' + v.type)) + (v.name ? ', ' + word('js_type_' + v.type) : ''),
          ];
        })
      );
      $('gpagebox').hidden = list.length < 2;
      code();
    }
    if (g === 'robots') ready([{ type: 'search', id: 0 }]);
    else if (pages.length) ready(pages);
    else
      ask('queue', { each: 3 }).then(function (a) {
        if (a.error) {
          $('gerror').textContent = a.error;
          $('gerror').hidden = false;
          return;
        }
        ready(
          a.rows.filter(function (r) {
            return kinds.indexOf(r.type) >= 0;
          })
        );
      });
  }
  function code() {
    var at = $('gpage').value.split('/'),
      mine = G1 + $('gpage').value;
    if (!at[0]) {
      $('gcode').textContent = word('js_nothing_here');
      return;
    }
    if (!here) {
      $('gcode').textContent = word('js_not_here');
      return;
    }
    $('gcode').textContent = word('js_g_wait');
    get(T.preview + '&type=' + at[0] + '&id=' + at[1]).then(function (r) {
      if (mine !== G1 + $('gpage').value) return;
      var a = null;
      try {
        a = r && r.ok ? JSON.parse(r.text) : null;
      } catch (e) {
        a = null;
      }
      if (!a || a.gone) {
        $('gcode').textContent = word('js_g_failed');
        return;
      }
      var lines = a.lines[G1];
      $('gcode').textContent = lines
        ? lines.join('\n')
        : word({ has: 'js_g_has', price: 'js_g_price', noprice: 'js_g_noprice' }[a.reasons[G1]] || 'js_g_nothing');
    });
  }
  $('gpage').addEventListener('change', code);
  $('gon').addEventListener('click', function () {
    $('gon').disabled = true;
    flip(G1, true, function (error) {
      $('gon').disabled = false;
      if (error) {
        $('gerror').textContent = error;
        $('gerror').hidden = false;
        return;
      }
      $('gdialog').close();
    });
  });
  G.tabs.pages = function (how) {
    var part_ = how === 'sitemap' ? 'sitemap' : how === 'opened' || how === 'open' ? 'opened' : 'written';
    G.sub('pages', part_, ['written', 'opened', 'sitemap']);
    if (part_ === 'sitemap') {
      G.tabs.sitemap();
      return;
    }
    if (!T) fill($('switches'), K.bones(5));
    ask('tags').then(function (a) {
      if (a.error) {
        fill($('switches'), [empty(a.error, '', 'fa-plug')]);
        return;
      }
      T = a;
      S.reading = a.reading;
      fill(
        $('pnotice'),
        a.reading
          ? [add(el('div', undefined, 'rs-card se-notice'), K.mark('info', word('js_reading_on')))]
          : a.others.length
            ? [
                add(
                  el('div', undefined, 'rs-card se-notice'),
                  add(el('div', undefined, 'w'), G.others(a.others), el('p', word('js_others_text'), 'quiet'))
                ),
              ]
            : []
      );
      visits().then(function () {
        if (how === 'open' && !V.length) {
          history.replaceState(null, '', G.place('#pages/opened'));
          start();
        }
      });
    });
  };

  // ---- analytics and advertising ----
  function trackers() {
    var rows = L.filter(function (v) {
      return v.ok && v.facts && v.facts.tags;
    });
    if (!rows.length) {
      fill($('trackers'), [
        empty(word(here ? 'js_p_never' : 'js_not_here_text'), here ? '' : word('js_not_here'), 'fa-tags'),
      ]);
      return;
    }
    var out = Object.keys(TAGS).map(function (k) {
      var on = rows.filter(function (v) {
          return v.facts.tags[k];
        }),
        ids = {};
      on.forEach(function (v) {
        v.facts.tags[k].forEach(function (i) {
          ids[i] = 1;
        });
      });
      ids = Object.keys(ids);
      var kind = 'info',
        note = word('js_t_none');
      if (on.length) {
        kind = 'good';
        note = word('js_t_on');
        if (k === 'ua') {
          kind = 'warn';
          note = word('js_t_dead');
        } else if (
          k !== 'ads' &&
          on.some(function (v) {
            return v.facts.tags[k].length > 1;
          })
        ) {
          kind = 'warn';
          note = word('js_t_double');
        } else if (on.length < rows.length) {
          var off = rows.filter(function (v) {
            return !v.facts.tags[k];
          });
          kind = 'warn';
          note = word('js_t_part', {
            n: num(off.length),
            pages: off
              .slice(0, 2)
              .map(function (v) {
                return v.name || word('js_type_' + v.type);
              })
              .join(', '),
          });
        } else if (
          k === 'ga4' &&
          rows.some(function (v) {
            return v.facts.tags.gtm && v.facts.tags.ga4;
          })
        ) {
          kind = 'warn';
          note = word('js_t_direct');
        }
      }
      return [
        on.length,
        on.length ? line(kind, word('js_t_' + k), [note], el('span', ids.join(', '), 'se-ids')) : word('js_t_' + k),
      ];
    });
    [
      ['consent', 'js_t_on'],
      ['verify', 'js_t_found'],
    ].forEach(function (x) {
      var on = rows.some(function (v) {
        return v.facts[x[0]];
      });
      out.push([on, on ? line('good', word('js_t_' + x[0]), [word(x[1])]) : word('js_t_' + x[0])]);
    });
    var none = out
      .filter(function (r) {
        return !r[0];
      })
      .map(function (r) {
        return r[1];
      });
    G.list(
      $('trackers'),
      out
        .filter(function (r) {
          return r[0];
        })
        .map(function (r) {
          return r[1];
        })
        .concat(none.length ? [line('info', word('js_t_none'), [none.join(', ')])] : []),
      ''
    );
  }

  // ---- sitemap ----
  var M = null;
  function copy(text) {
    try {
      navigator.clipboard.writeText(text).then(
        function () {
          say(word('js_m_copied'));
        },
        function () {
          say(word('js_failed'), 'bad');
        }
      );
    } catch (e) {
      say(word('js_failed'), 'bad');
    }
  }
  function box(text, id) {
    var w = el('div', undefined, 'se-copy'),
      i = el('input');
    i.readOnly = true;
    i.value = text;
    i.id = 'wgse-' + id;
    i.setAttribute('aria-label', text);
    i.addEventListener('focus', function () {
      i.select();
    });
    return add(
      w,
      i,
      button(
        word('js_m_copy'),
        function () {
          copy(text);
        },
        '',
        'fa-copy'
      )
    );
  }
  G.tabs.sitemap = function () {
    if (!M) {
      fill($('mparts'), K.bones(4));
      fill($('map'), K.bones(2));
    }
    ask('sitemap').then(function (a) {
      if (a.error) {
        fill($('mparts'), [empty(a.error, '', 'fa-plug')]);
        fill($('map'), []);
        return;
      }
      M = a;
      var all = 0,
        parts = 0;
      a.stores.forEach(function (s) {
        s.parts.forEach(function (p) {
          all += p.n;
          parts++;
        });
      });
      var acts = el('div', undefined, 'rs-acts se-gap');
      if (S.maySwitch && (!S.reading || a.on))
        acts.append(
          button(
            word(a.on ? 'js_g_off' : 'js_g_on'),
            function (e) {
              e.currentTarget.disabled = true;
              ask('sitemapSwitch', { on: !a.on }).then(function (b) {
                if (b.error) {
                  say(b.error, 'bad');
                  G.tabs.sitemap();
                  return;
                }
                say(word(a.on ? 'js_m_switched_off' : 'js_m_switched_on'));
                G.tabs.sitemap();
              });
            },
            a.on ? '' : 'main',
            a.on ? 'fa-toggle-on' : 'fa-toggle-off'
          )
        );
      if (a.on && S.maySwitch)
        acts.append(
          button(
            word('js_m_refresh'),
            function (e) {
              e.currentTarget.disabled = true;
              ask('sitemapSwitch', { refresh: 1 }).then(function (b) {
                if (b.error) {
                  say(b.error, 'bad');
                  return;
                }
                say(word('js_m_refreshed'));
                G.tabs.sitemap();
              });
            },
            'bare',
            'fa-refresh'
          )
        );
      var notes = [];
      if (a.robots && a.stores[0] && !allowed(a.robots, 'Googlebot', path(a.stores[0].url)))
        notes.push(word('js_m_shut'));
      if (a.feed) notes.push(word('js_m_other_feed'));
      if (a.file) notes.push(word('js_m_other_file'));
      fill(
        $('map'),
        [K.mark(a.on ? 'good' : 'info', word(a.on ? 'js_m_on' : 'js_m_off'))].concat(
          a.stores.map(function (s, i) {
            return add(
              el('div', undefined, 'se-gap'),
              a.stores.length > 1 ? el('b', s.name) : '',
              box(s.url, 'murl' + i)
            );
          }),
          notes.map(function (n) {
            return el('p', n, 'se-gap se-over');
          }),
          [el('p', word('js_m_hours', { n: a.hours }), 'quiet se-gap'), acts]
        )
      );
      var lines = a.stores.map(function (s) {
          return 'Sitemap: ' + s.url;
        }),
        listed =
          a.robots !== null &&
          lines.every(function (l) {
            return a.robots.toLowerCase().indexOf(l.slice(9).trim().toLowerCase()) >= 0;
          });
      fill(
        $('mrobots'),
        [
          K.mark(
            listed ? 'good' : 'info',
            word(a.robots === null ? 'js_m_norobots' : listed ? 'js_m_listed' : 'js_m_unlisted')
          ),
        ].concat(
          lines.map(function (l, i) {
            return add(el('div', undefined, 'se-gap'), box(l, 'mline' + i));
          })
        )
      );
      fill($('mparthead'), [el('span', many('js_m_pages', all) + ' ' + many('js_m_parts', parts), 'quiet')]);
      var rows = [];
      a.stores.forEach(function (s) {
        s.parts.forEach(function (p) {
          var n = p.part.split('-');
          rows.push(
            line(
              '',
              word('js_types_' + n[0]) +
                (Number(n[1]) > 1 ||
                s.parts.filter(function (x) {
                  return x.part.indexOf(n[0] + '-') === 0;
                }).length > 1
                  ? ' ' + n[1]
                  : ''),
              [
                many('js_m_pages', p.n) + (a.stores.length > 1 ? ', ' + s.name : ''),
                p.made ? word('js_m_made', { date: p.made, size: G.size(p.size) }) : word('js_m_unmade'),
              ],
              s.id === 0
                ? add(
                    el('div', undefined, 'rs-acts'),
                    button(
                      word('js_m_preview'),
                      function () {
                        peek(p.part, rows);
                      },
                      '',
                      'fa-eye'
                    )
                  )
                : ''
            )
          );
        });
      });
      G.list($('mparts'), rows, empty(word('js_nothing_here'), '', 'fa-sitemap'));
    });
  };
  function path(url) {
    try {
      var u = new URL(url, location.href);
      return u.pathname + u.search;
    } catch (e) {
      return '/';
    }
  }
  function peek(name) {
    $('gname').textContent = word('js_m_preview_title', { part: name });
    $('gwhat').textContent = '';
    $('gpagebox').hidden = true;
    $('gerror').hidden = true;
    $('gon').hidden = true;
    $('gcode').textContent = word(here ? 'js_g_wait' : 'js_not_here');
    $('gdialog').showModal();
    if (!here) return;
    get(M.preview + '&part=' + name).then(function (r) {
      var a = null;
      try {
        a = r && r.ok ? JSON.parse(r.text) : null;
      } catch (e) {
        a = null;
      }
      if (!a || !a.xml) {
        $('gcode').textContent = word('js_g_failed');
        return;
      }
      $('gwhat').textContent = many('js_m_preview_size', a.urls, { size: G.size(a.size) });
      $('gcode').textContent = a.xml.replace(/></g, '>\n<').slice(0, 4000) + (a.size > 4000 ? '\n…' : '');
    });
  }

  // ---- assistants ----
  // What each is for, as its maker says: answers and search, training, or at the request of a person.
  var BOTS = [
    ['OAI-SearchBot', 'ChatGPT', 'find'],
    ['Claude-SearchBot', 'Claude', 'find'],
    ['PerplexityBot', 'Perplexity', 'find'],
    ['Applebot', 'Siri, Spotlight', 'find'],
    ['meta-webindexer', 'Meta AI', 'find'],
    ['Claude-User', 'Claude', 'ask'],
    ['ChatGPT-User', 'ChatGPT', 'ask', 1],
    ['Perplexity-User', 'Perplexity', 'ask', 1],
    ['meta-externalfetcher', 'Meta AI', 'ask', 1],
    ['GPTBot', 'OpenAI', 'train'],
    ['ClaudeBot', 'Anthropic', 'train'],
    ['Google-Extended', 'Gemini', 'train'],
    ['Applebot-Extended', 'Apple', 'train'],
    ['meta-externalagent', 'Meta', 'train'],
    ['CCBot', 'Common Crawl', 'train'],
  ];
  G.tabs.ai = function () {
    if (!here) {
      ['aibots', 'aifacts'].forEach(function (x) {
        fill($(x), [empty(word('js_not_here_text'), word('js_not_here'), 'fa-question-circle')]);
      });
      return;
    }
    fill($('aibots'), K.bones(5));
    fill($('aifacts'), K.bones(4));
    Promise.all([get(base.origin + '/robots.txt'), get(base.origin + '/llms.txt')]).then(function (r) {
      var robots = plainFile(r[0]),
        none = r[0] && !r[0].ok,
        llms = plainFile(r[1]);
      var was = '',
        lines = [];
      none = none && r[0].status < 500;
      BOTS.forEach(function (b) {
        if (b[2] !== was) {
          was = b[2];
          lines.push(add(el('li', undefined, 'se-sub'), el('span', word('js_ai_for_' + was))));
        }
        var ok = robots === null ? null : allowed(robots, b[0], base.pathname);
        lines.push(
          line(
            ok === null ? 'info' : ok ? 'good' : b[2] === 'train' ? 'info' : 'warn',
            b[1],
            [b[0] + (b[3] ? '. ' + word('js_ai_asked') : '')],
            el(
              'span',
              word(ok === null ? (none ? 'js_ai_free' : 'js_ai_unknown') : ok ? 'js_ai_may' : 'js_ai_not'),
              'quiet se-end'
            )
          )
        );
      });
      G.list($('aibots'), lines, '');
      ask('visits').then(function (a) {
        var rows = (a.rows || []).filter(function (v) {
            return v.seen >= a.begun && v.type === 'product' && v.ok && v.facts && v.facts.ai;
          }),
          out = [];
        if (!rows.length)
          out.push(line('info', word('js_ai_never'), [], G.link(word('js_live_open'), '#pages/open', '')));
        else
          ['product', 'price', 'stock', 'brand', 'text', 'snippet'].forEach(function (k) {
            var rows_ = rows;
            if (['price', 'stock', 'brand'].indexOf(k) >= 0) {
              rows = rows.filter(function (v) {
                return v.facts.ai.product;
              });
              if (!rows.length) {
                rows = rows_;
                return;
              }
            }
            var all_ = rows.length,
              lack = rows.filter(function (v) {
                return !v.facts.ai[k];
              }),
              ok = rows.length - lack.length;
            out.push(
              line(
                !lack.length ? 'good' : 'warn',
                part('js_ai_' + k, 0),
                !lack.length
                  ? []
                  : [
                      part('js_ai_' + k, 1),
                      add(
                        el('div', undefined, 'se-only'),
                        el(
                          'span',
                          lack
                            .slice(0, 3)
                            .map(function (v) {
                              return v.name;
                            })
                            .join(', ') + (lack.length > 3 ? word('js_and_more', { n: num(lack.length - 3) }) : '')
                        )
                      ),
                    ],
                el('span', word('js_f_lack', { n: num(ok), all: num(all_) }), 'quiet se-end')
              )
            );
            rows = rows_;
          });
        out.push(
          line(llms !== null ? 'good' : 'info', part('js_ai_llms', 0), llms !== null ? [] : [part('js_ai_llms', 1)])
        );
        G.list($('aifacts'), out, '');
      });
    });
  };
});
