/*! GOD Statistics — privacy-friendly first-party analytics for GOD SEO.
 * No third-party requests, no IP/user IDs stored. Visit/session state lives in localStorage; the optional
 * order-attribution cookie is skipped entirely in strict cookieless mode. Works on fully cached pages.
 * Visits: channel (organic / AI / social / referral / paid / email / direct), unique visitors,
 * sessions, bounce, engaged time, devices, browsers, OS, UTM, events, goals and Core Web Vitals. */
(function () {
	'use strict';
	var C = window.godStats;
	if (!C || !navigator.sendBeacon) return;

	var AI = /(chatgpt\.com|chat\.openai\.com|perplexity\.ai|gemini\.google\.com|bard\.google\.com|copilot\.microsoft\.com|claude\.ai|deepseek\.com|you\.com|meta\.ai|grok\.com|poe\.com)/;
	var SE = /((^|\.)google\.|googlequicksearchbox|bing\.com|yandex\.|duckduckgo\.com|yahoo\.|ecosia\.org|baidu\.com|naver\.com|startpage\.com|search\.brave\.com|qwant\.com|zarebin\.ir|parsijoo\.ir)/;
	var SO = /(instagram\.com|t\.me|telegram\.|facebook\.com|(^|\.)x\.com|t\.co$|twitter\.com|linkedin\.com|lnkd\.in|youtube\.com|aparat\.com|pinterest\.|reddit\.com|eitaa\.com|rubika\.ir|bale\.ai)/;

	function lab(h) {
		var m = h.match(AI) || h.match(SE) || h.match(SO);
		if (!m) return h.slice(0, 24);
		var s = m[0].replace(/^\.|\.$/g, '').split('.');
		return (s[0] === 'chat' || s[0] === 'search' || s[0] === 'l' ? s[1] : s[0]).slice(0, 24);
	}
	function ls(k, v) { try { if (v === undefined) return JSON.parse(localStorage.getItem(k) || 'null'); localStorage.setItem(k, JSON.stringify(v)); } catch (e) { return null; } return null; }
	function send(o) { o.p = p; o.d = dev; o.sid = sess.id; o.c = ch; o.s = src; try { navigator.sendBeacon(C.u, JSON.stringify(o)); } catch (e) {} }
	function rand() { return Math.random().toString(36).slice(2, 10); }

	/* ---------- source / channel ---------- */
	var r = document.referrer, h = '', own = location.hostname.replace(/^www\./, ''), ch = 'direct', src = '', q;
	try { if (r) h = new URL(r).hostname.replace(/^www\./, ''); } catch (e) {}
	try { q = new URLSearchParams(location.search); } catch (e) { q = { get: function () { return null; } }; }
	var us = (q.get('utm_source') || '').toLowerCase(), um = (q.get('utm_medium') || '').toLowerCase(), uc = (q.get('utm_campaign') || '').slice(0, 60);
	var land = 1;
	if (h && h === own) { ch = 'internal'; land = 0; }
	else if (q.get('gclid') || /cpc|ppc|paid|ads/.test(um)) { ch = 'paid'; src = us || 'ads'; }
	else if (us && AI.test(us)) { ch = 'ai'; src = lab(us); }
	else if (/email|newsletter|sms/.test(um)) { ch = 'email'; src = us || um; }
	else if (h) { ch = AI.test(h) ? 'ai' : SE.test(h) ? 'organic' : SO.test(h) ? 'social' : 'referral'; src = lab(h); }
	else if (us) { ch = 'referral'; src = us.slice(0, 24); }

	var w = window.innerWidth || 0, dev = w < 768 ? 'm' : (w < 1025 ? 't' : 'd'), p = location.pathname.slice(0, 190);

	/* ---------- session & sampling (first-party storage, no cookies) ---------- */
	var now = Date.now(), today = new Date().toISOString().slice(0, 10);
	var sess = ls('gst_s') || {};
	var ns = 0;
	if (!sess.id || now - sess.t > 1800000 || (land && ch !== 'internal' && ch !== 'direct')) {
		// New session: the sampling decision is taken once here and reused for every page of the session.
		sess = { id: rand(), n: 0, bp: '', sm: Math.random() * 100 < C.s ? 1 : 0, ch: ch === 'internal' ? 'direct' : ch, src: ch === 'internal' ? '' : src };
		if (ch === 'internal') { ch = 'direct'; land = 1; }
		ns = 1;
	} else {
		// Same session: keep the acquisition channel of its first page; internal navigation never overwrites it.
		ch = sess.ch || 'direct'; src = sess.src || '';
	}
	sess.t = now;
	if (sess.sm === 0) { ls('gst_s', sess); return; } // Not sampled: nothing else is counted or stored for this session.
	sess.n++;
	var ub = '';
	if (sess.n === 2 && sess.bp) { ub = sess.bp; sess.bp = ''; }
	ls('gst_s', sess);

	var seen = ls('gst_v') || {};
	var nv = seen.d !== today ? 1 : 0;
	if (nv || !seen.p) seen = { d: today, p: [] };
	var hash = 0; for (var i = 0; i < p.length; i++) { hash = ((hash << 5) - hash + p.charCodeAt(i)) | 0; }
	var u = seen.p.indexOf(hash) === -1 ? 1 : 0;
	if (u && seen.p.length < 300) seen.p.push(hash);
	ls('gst_v', seen);

	var pv = { t: 'pv', c: ch, s: src, l: land, nv: nv, u: u, ns: ns };
	if (ub) pv.ub = ub.slice(0, 190);
	if (ns) {
		var ua = navigator.userAgent;
		pv.br = /Edg\//.test(ua) ? 'Edge' : /OPR\/|Opera/.test(ua) ? 'Opera' : /SamsungBrowser/.test(ua) ? 'Samsung' : /Firefox\//.test(ua) ? 'Firefox' : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : 'Other';
		pv.os = /Windows/.test(ua) ? 'Windows' : /Android/.test(ua) ? 'Android' : /iPhone|iPad|iPod/.test(ua) ? 'iOS' : /Mac OS X/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : 'Other';
		pv.lg = (navigator.language || '').slice(0, 5);
		try { pv.tz = Intl.DateTimeFormat().resolvedOptions().timeZone.slice(0, 40); } catch (e) {}
		if (uc) pv.uc = uc;
		if (h && h !== own) pv.rh = h.slice(0, 60);
	}
	send(pv);
	if (C.a && land && ch !== 'internal' && (ch !== 'direct' || document.cookie.indexOf('god_seo_src=') < 0)) {
		// Order attribution only (first-party, 30 days). Disabled when the site runs in strict cookieless mode.
		document.cookie = 'god_seo_src=' + encodeURIComponent(ch + '|' + src + '|' + p.slice(0, 150)) + ';path=/;max-age=2592000;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
	}

	/* ---------- events & goals ---------- */
	var goals = C.g || [];
	function goal(id) { send({ t: 'g', g: id }); }
	document.addEventListener('click', function (e) {
		var a = e.target && e.target.closest ? e.target.closest('a, button, [data-god-goal]') : null;
		if (!a) return;
		for (var k = 0; k < goals.length; k++) {
			if (goals[k].t === 'click' && goals[k].x) { try { if (a.matches(goals[k].x) || a.closest(goals[k].x)) goal(goals[k].i); } catch (er) {} }
		}
		if (a.getAttribute('data-god-goal')) goal(a.getAttribute('data-god-goal').slice(0, 32));
		var href = a.getAttribute('href') || '';
		var kind = '', val = '';
		if (/^tel:/i.test(href)) { kind = 'tel'; }
		else if (/^mailto:/i.test(href)) { kind = 'mailto'; }
		else if (/wa\.me|whatsapp\.com|api\.whatsapp/i.test(href)) { kind = 'whatsapp'; }
		else if (/t\.me\/|telegram\.me/i.test(href)) { kind = 'telegram'; }
		else if (/eitaa\.com|ble\.ir|rubika\.ir/i.test(href)) { kind = 'messenger'; val = href.replace(/^https?:\/\//, '').split('/')[0]; }
		else if (/\.(pdf|zip|rar|apk|docx?|xlsx?|mp3|mp4)(\?|$)/i.test(href)) { kind = 'download'; val = href.split('.').pop().split('?')[0]; }
		else if (/^https?:\/\//i.test(href)) {
			try { var hh = new URL(href).hostname.replace(/^www\./, ''); if (hh !== own) { kind = 'outbound'; val = hh; } } catch (er) {}
		}
		if (kind) send({ t: 'e', k: kind, v: val.slice(0, 60) });
	}, true);
	document.addEventListener('submit', function (e) {
		var f = e.target;
		send({ t: 'e', k: 'form', v: (f.getAttribute('id') || f.getAttribute('name') || f.className || '').toString().slice(0, 40) });
		for (var k = 0; k < goals.length; k++) { if (goals[k].t === 'form') { try { if (!goals[k].x || f.matches(goals[k].x)) goal(goals[k].i); } catch (er) {} } }
	}, true);
	for (var g = 0; g < goals.length; g++) {
		if (goals[g].t === 'visit' && goals[g].x && p.indexOf(goals[g].x) === 0) goal(goals[g].i);
	}

	/* ---------- engagement, bounce & Core Web Vitals ---------- */
	var vis = document.visibilityState === 'visible' ? now : 0, engaged = 0, sentDur = 0, sentExit = 0, lastSig = '', lastFin = 0;
	var v = { lcp: 0, cls: 0, ttfb: 0, fcp: 0 }, cv = 0, cm = 0, ce = [], pid = rand(), clsOk = false;
	// INP (web-vitals style): latency of an interaction = its longest event; keep the 10 slowest interactions
	// and report the slowest, or the (count/50)-th slowest (about the 98th percentile) for busy pages.
	var im = {}, il = [], ic = 0;
	function addI(e) {
		var id = e.interactionId, d = Math.round(e.duration), i, t;
		if (!id) return;
		if (im[id] === undefined) ic++; else if (d <= im[id]) return;
		im[id] = d;
		for (i = 0; i < il.length; i++) { if (il[i].i === id) { il[i].d = d; t = 1; break; } }
		if (!t) il.push({ i: id, d: d });
		il.sort(function (a, b) { return b.d - a.d; });
		if (il.length > 10) il.length = 10;
	}
	function inp() {
		var n = Math.max(ic, (performance && performance.interactionCount) || 0);
		return il.length ? il[Math.min(il.length - 1, Math.floor(n / 50))].d : 0;
	}
	var wantVitals = Math.random() * 100 < C.v && 'PerformanceObserver' in window;
	function ob(t, f, x) { try { var o = { type: t, buffered: true }; if (x) o.durationThreshold = x; new PerformanceObserver(function (l) { l.getEntries().forEach(f); }).observe(o); } catch (e) {} }
	if (wantVitals) {
		try { clsOk = PerformanceObserver.supportedEntryTypes.indexOf('layout-shift') > -1; } catch (e) {}
		try { var n = performance.getEntriesByType('navigation')[0]; if (n) v.ttfb = Math.round(n.responseStart); } catch (e) {}
		ob('largest-contentful-paint', function (e) { v.lcp = Math.round(e.startTime); });
		ob('paint', function (e) { if (e.name === 'first-contentful-paint') v.fcp = Math.round(e.startTime); });
		ob('layout-shift', function (e) { if (e.hadRecentInput) return; var f = ce[0], l = ce[ce.length - 1]; if (cv && e.startTime - l.startTime < 1000 && e.startTime - f.startTime < 5000) { cv += e.value; ce.push(e); } else { cv = e.value; ce = [e]; } if (cv > cm) cm = cv; });
		ob('event', addI, 40);
		ob('first-input', addI);
		addEventListener('pageshow', function (e) { if (e.persisted) { im = {}; il = []; ic = 0; lastSig = ''; } }); // BFCache restore starts a fresh INP
	}
	// First hide = exit (with bounce); every later hide adds engaged time and refreshes the vitals
	// (the server keeps one sample per page view, the last/final one wins). fin = pagehide.
	function flush(fin) {
		if (vis) { engaged += Date.now() - vis; vis = 0; }
		var dur = Math.min(engaged, 1800000) - sentDur;
		var withV = wantVitals && (v.lcp || v.ttfb);
		var sig = withV ? [v.lcp, v.fcp, v.ttfb, inp(), Math.round(cm * 1000)].join() : '';
		if (sentExit && dur < 1000 && (!withV || (sig === lastSig && (!fin || lastFin)))) return;
		var x = { t: 'x', dur: Math.max(0, dur), b: 0, ex: sentExit ? 0 : 1 };
		if (!sentExit) {
			x.b = sess.n === 1 && engaged < 10000 ? 1 : 0;
			if (x.b) { var s2 = ls('gst_s'); if (s2 && s2.id === sess.id) { s2.bp = p; ls('gst_s', s2); } }
		}
		if (withV) { x.lcp = v.lcp; if (il.length) x.inp = inp(); x.ttfb = v.ttfb; x.fcp = v.fcp; if (clsOk) x.cls = Math.round(cm * 1000); x.vv = 1; x.pid = pid; x.fin = fin === true ? 1 : 0; lastSig = sig; lastFin = x.fin; }
		sentDur += x.dur; sentExit = 1;
		send(x);
	}
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'hidden') { flush(false); } else { vis = Date.now(); }
	});
	addEventListener('pagehide', function () { flush(true); });
})();
