/* Runs the real assets/js/god-statistics.js in a Node VM (no dependencies).
 *   docker run --rm -v "<repo>:/app:ro" node:22-alpine node /app/tests/js/test-sampling.js
 */
'use strict';
var fs = require('fs'), vm = require('vm'), path = require('path');
var src = fs.readFileSync(path.join(__dirname, '..', '..', 'assets', 'js', 'god-statistics.js'), 'utf8');
var failed = 0, passed = 0;
function ok(c, m) { if (c) { passed++; console.log('  PASS  ' + m); } else { failed++; console.log('  FAIL  ' + m); } }

function makeStorage() {
	var d = {};
	return { getItem: function (k) { return Object.prototype.hasOwnProperty.call(d, k) ? d[k] : null; }, setItem: function (k, v) { d[k] = String(v); }, _d: d };
}

/* Load the script as one page view. opts: storage, rnd (value returned by Math.random), ref, url, sample, https */
function page(opts) {
	var beacons = [], cookies = [], listeners = {};
	var u = new URL(opts.url || 'https://example.test/a');
	var M = Object.create(Math);
	M.random = function () { return opts.rnd; };
	var sandbox = {
		Math: M, Date: Date, JSON: JSON, URL: URL, URLSearchParams: URLSearchParams, Intl: Intl,
		localStorage: opts.storage,
		navigator: { sendBeacon: function (url, body) { beacons.push(JSON.parse(body)); return true; }, userAgent: 'Mozilla/5.0 Chrome/120 Safari/537', language: 'en-US' },
		location: { hostname: u.hostname, pathname: u.pathname, search: u.search, protocol: u.protocol },
		document: {
			referrer: opts.ref || '', visibilityState: 'visible',
			get cookie() { return ''; },
			set cookie(v) { cookies.push(v); },
			addEventListener: function (n, f) { (listeners[n] = listeners[n] || []).push(f); }
		},
		innerWidth: 1280,
		addEventListener: function (n, f) { (listeners[n] = listeners[n] || []).push(f); },
		performance: { getEntriesByType: function () { return []; } }
	};
	sandbox.window = sandbox;
	sandbox.godStats = { u: '/collect', s: opts.sample === undefined ? 50 : opts.sample, v: 0, a: opts.cookies === false ? 0 : 1, g: [] };
	vm.runInNewContext(src, sandbox);
	return { beacons: beacons, cookies: cookies, fire: function (n) { (listeners[n] || []).forEach(function (f) { f(); }); } };
}

/* 1. A session that was sampled OUT stays out on every page, even when the dice would now say "in". */
(function () {
	var st = makeStorage();
	var p1 = page({ storage: st, rnd: 0.9, url: 'https://example.test/a' }); // 90 >= 50 -> not sampled
	var p2 = page({ storage: st, rnd: 0.1, url: 'https://example.test/b', ref: 'https://example.test/a' }); // would be "in" with a fresh roll
	var p3 = page({ storage: st, rnd: 0.1, url: 'https://example.test/c', ref: 'https://example.test/b' });
	ok(p1.beacons.length === 0 && p2.beacons.length === 0 && p3.beacons.length === 0, 'unsampled session sends nothing on any page');
	var s = JSON.parse(st.getItem('gst_s'));
	ok(s.sm === 0, 'decision persisted in session state (sm=0)');
	ok(st.getItem('gst_v') === null, 'visitor counters untouched for unsampled session');
})();

/* 2. A session that was sampled IN is fully recorded; later pages keep the decision and the channel. */
(function () {
	var st = makeStorage();
	var p1 = page({ storage: st, rnd: 0.1, url: 'https://example.test/a?utm_source=x', ref: 'https://www.google.com/' });
	var p2 = page({ storage: st, rnd: 0.9, url: 'https://example.test/b', ref: 'https://example.test/a' }); // fresh roll would say "out"
	ok(p1.beacons.length === 1 && p2.beacons.length === 1, 'sampled session recorded on every page');
	var a = p1.beacons[0], b = p2.beacons[0];
	ok(a.ns === 1 && b.ns === 0, 'new-session flag only on the first page');
	ok(a.sid === b.sid, 'same session id');
	ok(a.c === 'organic' && b.c === 'organic', 'internal navigation keeps the first channel (' + b.c + ')');
	ok(b.l === 0, 'internal page is not a landing page');
})();

/* 3. Cookie: Secure on https, SameSite=Lax, none in cookieless mode. */
(function () {
	var c = page({ storage: makeStorage(), rnd: 0.1, url: 'https://example.test/a', ref: 'https://www.google.com/' }).cookies;
	ok(c.length === 1 && /SameSite=Lax/.test(c[0]) && /;Secure$/.test(c[0]), 'attribution cookie is Secure+SameSite=Lax on https');
	var h = page({ storage: makeStorage(), rnd: 0.1, url: 'http://example.test/a', ref: 'https://www.google.com/' }).cookies;
	ok(h.length === 1 && !/Secure/.test(h[0]), 'no Secure flag on plain http');
	var n = page({ storage: makeStorage(), rnd: 0.1, url: 'https://example.test/a', ref: 'https://www.google.com/', cookies: false }).cookies;
	ok(n.length === 0, 'cookieless mode sets no cookie');
})();

console.log('\n' + passed + ' passed, ' + failed + ' failed');
process.exit(failed ? 1 : 0);
