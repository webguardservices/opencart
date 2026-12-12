/*
 * Report Export: "a newer version is available".
 *
 * The store owner's own browser reads one small public file with the latest version number and
 * compares it here. The request is made from a sandboxed frame that has no web address of its own,
 * so it carries no cookies, no referrer, no parameters and no origin: nothing about the store
 * leaves it. Only a plain version number is read from the answer; it is written into the page as
 * text, and every link in the notice is fixed in the template. Nothing is downloaded or installed.
 * The answer is remembered for a day, and General > "Tell me about new versions" switches this off.
 */
(function () {
 'use strict';
 var box = document.getElementById('re-version-notice');
 if (!box || box.getAttribute('data-enabled') !== '1' || typeof window.fetch !== 'function') return;
 var installed = box.getAttribute('data-installed'), feed = box.getAttribute('data-feed');
 var DAY = 86400000, CACHE = 'report-export:latest', LATER = 'report-export:later:' + (box.getAttribute('data-scope') || 'local');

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
 function read(key) { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (error) { return null; } }
 function write(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (error) {} }

 function show(latest) {
  if (!newer(latest, installed)) return;
  var later = read(LATER);
  if (later && later.version === latest && Date.now() - later.at < 7 * DAY) return;
  box.querySelector('[data-latest]').textContent = latest;
  box.hidden = false;
  box.querySelector('[data-later]').addEventListener('click', function () {
   write(LATER, { version: latest, at: Date.now() });
   box.hidden = true;
  });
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
   finish(event.data && typeof event.data.reportExportLatest === 'string' ? event.data.reportExportLatest : '');
  }
  window.addEventListener('message', receive);
  frame.setAttribute('sandbox', 'allow-scripts');
  frame.setAttribute('aria-hidden', 'true');
  frame.setAttribute('tabindex', '-1');
  frame.style.display = 'none';
  frame.srcdoc = '<!doctype html><meta name="referrer" content="no-referrer"><script>' +
   'fetch(' + JSON.stringify(String(feed)).replace(/</g, '\\u003c') + ', { method: "GET", mode: "cors", credentials: "omit", referrerPolicy: "no-referrer", cache: "no-store" })' +
   '.then(function (response) { return response.ok ? response.json() : null; })' +
   '.then(function (data) { parent.postMessage({ reportExportLatest: data && typeof data.version === "string" ? data.version : "" }, "*"); })' +
   '.catch(function () { parent.postMessage({ reportExportLatest: "" }, "*"); });' +
   '<' + '/script>';
  timer = setTimeout(function () { finish(''); }, 6000);
  document.body.appendChild(frame);
 }

 var cached = read(CACHE);
 if (cached && parts(cached.version) && Date.now() - cached.at < DAY && Date.now() >= cached.at) { show(cached.version); return; }

 ask(function (latest) {
  // Offline, blocked or not a plain version number: say nothing.
  if (!parts(latest)) return;
  write(CACHE, { version: latest, at: Date.now() });
  show(latest);
 });
})();
