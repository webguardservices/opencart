/*
 * WebGuard: "a newer version is available". Each WebGuard tool carries its own copy (made by tools/kit.py).
 *
 * The administrator's own browser reads one small public file with the latest version number and
 * compares it here. The request is made from a sandboxed frame that has no web address of its own,
 * so it carries no cookies, no referrer and no origin. It names only the installed version number,
 * nothing about the store. Only a plain version number is read from the answer. It is written into the
 * page as text, and every link in the notice is fixed in the template. Nothing is downloaded or installed.
 *
 * The browser asks at most once a day and remembers that it asked, whether an answer came or not.
 * A browser that cannot remember (private windows of some browsers) does not ask at all.
 * "Switch off" on the page stops it for this browser. The store itself is asked nothing and
 * changed nothing: the choice is kept in the browser.
 */
(function () {
 'use strict';
 var box = document.querySelector('[data-wg-update]'), line = document.querySelector('[data-wg-check]');
 if (!box || !line) return;
 var installed = box.getAttribute('data-installed'), feed = box.getAttribute('data-feed'), key = box.getAttribute('data-key');
 var state = line.querySelector('[data-state]'), button = line.querySelector('[data-switch]');
 if (!installed || !feed || !key || !state || !button) return;
 var DAY = 86400000, ASKED = key + ':asked', OFF = key + ':check-off';
 // Only the installed version number goes with the request, and only when it is a plain number.
 if (/^\d{1,3}(\.\d{1,3}){1,3}$/.test(installed)) feed += (feed.indexOf('?') < 0 ? '?' : '&') + 'v=' + installed;

 function read(name) { try { return JSON.parse(window.localStorage.getItem(name) || 'null'); } catch (error) { return null; } }
 function write(name, value) { try { window.localStorage.setItem(name, JSON.stringify(value)); return read(name) !== null; } catch (error) { return false; } }
 function forget(name) { try { window.localStorage.removeItem(name); } catch (error) {} }

 function parts(value) {
  var match = /^(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/.exec(String(value == null ? '' : value));
  return match ? [Number(match[1]), Number(match[2]), Number(match[3])] : null;
 }
 function newer(candidate, current) {
  var a = parts(candidate), b = parts(current);
  if (!a || !b) return false;
  for (var i = 0; i < 3; i++) { if (a[i] !== b[i]) return a[i] > b[i]; }
  return false;
 }

 // Can this browser remember? Without that it could not keep to "once a day", so it does not ask.
 var remembers = write(key + ':probe', 1);
 forget(key + ':probe');
 var supported = remembers && typeof window.fetch === 'function';

 function isOff() { return !supported || read(OFF) === true; }

 function paint() {
  var off = isOff();
  state.textContent = line.getAttribute(off ? 'data-off' : 'data-on');
  button.textContent = button.getAttribute(off ? 'data-label-on' : 'data-label-off');
  button.hidden = !supported;
  line.hidden = false;
  if (off) box.hidden = true;
 }

 function show(latest) {
  if (isOff() || !newer(latest, installed)) return;
  box.querySelector('[data-latest]').textContent = latest;
  box.hidden = false;
 }

 /*
  * A request made straight from this page would tell the other side the address of this store's
  * admin, because browsers add it to every request that goes to another website. A frame that is
  * sandboxed without "allow-same-origin" has no address, so the same request says "null" instead.
  * The frame can do one thing only: pass the version number it read back to this page.
  */
 function ask(done) {
  var frame = document.createElement('iframe'), finished = false, timer = null;
  if (!('srcdoc' in frame) || !('sandbox' in frame)) { done(''); return; }
  function finish(value) {
   if (finished) return;
   finished = true;
   clearTimeout(timer);
   window.removeEventListener('message', receive);
   if (frame.parentNode) frame.parentNode.removeChild(frame);
   done(value);
  }
  function receive(event) {
   if (event.source !== frame.contentWindow) return;
   finish(event.data && typeof event.data.webguardLatest === 'string' ? event.data.webguardLatest : '');
  }
  window.addEventListener('message', receive);
  frame.setAttribute('sandbox', 'allow-scripts');
  frame.setAttribute('aria-hidden', 'true');
  frame.setAttribute('tabindex', '-1');
  frame.style.display = 'none';
  frame.srcdoc = '<!doctype html><meta name="referrer" content="no-referrer"><script>' +
   'fetch(' + JSON.stringify(String(feed)).replace(/</g, '\\u003c') + ', { method: "GET", mode: "cors", credentials: "omit", referrerPolicy: "no-referrer", cache: "no-store" })' +
   '.then(function (response) { return response.ok ? response.json() : null; })' +
   '.then(function (data) { parent.postMessage({ webguardLatest: data && typeof data.version === "string" ? data.version : "" }, "*"); })' +
   '.catch(function () { parent.postMessage({ webguardLatest: "" }, "*"); });' +
   '<' + '/script>';
  timer = setTimeout(function () { finish(''); }, 6000);
  document.body.appendChild(frame);
 }

 function look() {
  if (isOff()) return;
  var asked = read(ASKED), now = Date.now();
  if (asked && typeof asked.at === 'number' && now - asked.at < DAY && now >= asked.at) {
   if (parts(asked.version)) show(asked.version);
   return;
  }
  // Written down before asking, so a browser that gets no answer still asks only once a day.
  if (!write(ASKED, { at: now, version: '' })) return;
  ask(function (latest) {
   // Offline, blocked or not a plain version number: say nothing.
   if (!parts(latest)) return;
   write(ASKED, { at: now, version: latest });
   show(latest);
  });
 }

 button.addEventListener('click', function () {
  if (read(OFF) === true) { forget(OFF); } else { write(OFF, true); }
  paint();
  look();
 });

 paint();
 look();
})();
