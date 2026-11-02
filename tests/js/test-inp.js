/* INP (web-vitals style) in assets/js/god-statistics.js, run in a Node VM with a PerformanceObserver stub.
 *   docker run --rm -v "<repo>:/app:ro" node:22-alpine node /app/tests/js/test-inp.js
 */
'use strict';
var fs = require('fs'), vm = require('vm'), path = require('path');
var src = fs.readFileSync(path.join(__dirname, '..', '..', 'assets', 'js', 'god-statistics.js'), 'utf8');
var failed = 0, passed = 0;
function ok(c, m) { if (c) { passed++; console.log('  PASS  ' + m); } else { failed++; console.log('  FAIL  ' + m); } }

/* opts.types: supported entry types (default includes event + first-input). */
function page(opts) {
	opts = opts || {};
	var beacons = [], listeners = {}, observers = {}, doc;
	var types = opts.types || ['event', 'first-input', 'largest-contentful-paint', 'paint', 'layout-shift'];
	function PO(cb) { this.cb = cb; }
	PO.prototype.observe = function (o) {
		if (types.indexOf(o.type) < 0) throw new TypeError('unsupported type ' + o.type);
		this.opt = o;
		observers[o.type] = this;
	};
	PO.supportedEntryTypes = types;
	var M = Object.create(Math);
	M.random = function () { return 0.1; };
	doc = {
		referrer: '', visibilityState: 'visible', cookie: '',
		addEventListener: function (n, f) { (listeners[n] = listeners[n] || []).push(f); }
	};
	var sandbox = {
		Math: M, Date: Date, JSON: JSON, URL: URL, URLSearchParams: URLSearchParams, Intl: Intl,
		localStorage: { _d: {}, getItem: function (k) { return this._d[k] === undefined ? null : this._d[k]; }, setItem: function (k, v) { this._d[k] = String(v); } },
		navigator: { sendBeacon: function (u, b) { beacons.push(JSON.parse(b)); return true; }, userAgent: 'Mozilla/5.0 Chrome/120', language: 'en-US' },
		location: { hostname: 'example.test', pathname: '/a', search: '', protocol: 'https:' },
		document: doc, innerWidth: 1280, PerformanceObserver: PO,
		addEventListener: function (n, f) { (listeners[n] = listeners[n] || []).push(f); },
		performance: { getEntriesByType: function () { return [{ responseStart: 50 }]; } }
	};
	sandbox.window = sandbox;
	sandbox.godStats = { u: '/collect', s: 100, v: 100, a: 0, g: [] };
	vm.runInNewContext(src, sandbox);
	return {
		beacons: beacons, observers: observers,
		feed: function (type, entries) { observers[type].cb({ getEntries: function () { return entries; } }); },
		fire: function (n, e) { (listeners[n] || []).forEach(function (f) { f(e || {}); }); },
		hide: function () { doc.visibilityState = 'hidden'; this.fire('visibilitychange'); },
		vitals: function () { return beacons.filter(function (b) { return b.t === 'x' && b.vv; }); }
	};
}
function ev(id, dur) { return { interactionId: id, duration: dur, startTime: 1 }; }

/* 1. Observer registration. */
(function () {
	var p = page();
	ok(p.observers.event && p.observers.event.opt.durationThreshold === 40 && p.observers.event.opt.buffered === true, "event observer: durationThreshold 40, buffered");
	ok(!!p.observers['first-input'], 'first-input observer registered');
})();

/* 2. Grouping by interactionId (max within id), id 0/undefined ignored, slowest wins when <= 50 interactions. */
(function () {
	var p = page();
	p.feed('event', [ev(1, 56), ev(1, 120), ev(1, 80), ev(2, 64), ev(2, 72), ev(3, 200), { duration: 900 }, ev(0, 900)]);
	p.hide();
	var b = p.vitals();
	ok(b.length === 1 && b[0].inp === 200, 'INP = longest interaction latency, ignoring id 0/undefined (' + (b[0] && b[0].inp) + ')');
})();

/* 3. Later, longer entry of an earlier interaction raises that interaction (no double counting). */
(function () {
	var p = page();
	p.feed('event', [ev(5, 100)]);
	p.feed('event', [ev(5, 160), ev(6, 150)]);
	p.hide();
	ok(p.vitals()[0].inp === 160, 'same-id update replaces the interaction value (' + p.vitals()[0].inp + ')');
})();

/* 4. More than 50 interactions: (count/50)-th highest. 120 interactions, durations 41..160, several entries each. */
(function () {
	var p = page(), n = 120, list = [];
	for (var i = 1; i <= n; i++) { list.push(ev(i, 40 + i)); list.push(ev(i, 30 + i)); } // max per id = 40+i
	p.feed('event', list);
	p.hide();
	// descending: 160,159,158,... ; index floor(120/50)=2 -> 158
	ok(p.vitals()[0].inp === 158, '120 interactions -> 3rd highest (158), got ' + p.vitals()[0].inp);
	var q = page(), l2 = [];
	for (i = 1; i <= 500; i++) { l2.push(ev(i, 40 + i)); }
	q.feed('event', l2);
	q.hide();
	// only 10 kept: index min(9, floor(500/50)=10) = 9 -> 10th highest = 540-9 = 531
	ok(q.vitals()[0].inp === 531, '500 interactions -> index capped at 9 (531), got ' + q.vitals()[0].inp);
})();

/* 5. first-input entries count too. */
(function () {
	var p = page();
	p.feed('first-input', [ev(7, 90)]);
	p.feed('event', [ev(8, 60)]);
	p.hide();
	ok(p.vitals()[0].inp === 90, 'first-input contributes (' + p.vitals()[0].inp + ')');
})();

/* 6. No interactions -> INP field missing (not 0); same when the event type is unsupported. */
(function () {
	var p = page();
	p.hide();
	var b = p.vitals();
	ok(b.length === 1 && !('inp' in b[0]) && b[0].ttfb === 50, 'no interactions: inp omitted, other vitals sent');
	var u = page({ types: ['largest-contentful-paint', 'paint', 'layout-shift'] });
	u.hide();
	ok(u.vitals().length === 1 && !('inp' in u.vitals()[0]), 'unsupported event type: inp omitted');
})();

/* 7. BFCache restore resets INP; pagehide sends the final flag. */
(function () {
	var p = page();
	p.feed('event', [ev(1, 300)]);
	p.hide();
	ok(p.vitals()[0].inp === 300 && p.vitals()[0].fin === 0, 'first hide reports INP, fin=0');
	p.fire('pageshow', { persisted: true });
	p.feed('event', [ev(2, 90)]);
	p.hide();
	var b = p.vitals();
	ok(b[b.length - 1].inp === 90, 'after BFCache restore INP restarts (' + b[b.length - 1].inp + ')');
	p.fire('pagehide');
	b = p.vitals();
	ok(b[b.length - 1].fin === 1, 'pagehide sends final flag');
})();

console.log('\n' + passed + ' passed, ' + failed + ' failed');
process.exit(failed ? 1 : 0);
