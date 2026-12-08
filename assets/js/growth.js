/**
 * GOD SEO — Growth Hub renderer.
 * One small, dependency-free renderer draws every report returned by
 * /wp-json/god-seo/v1/growth/report/{id} (KPIs, checks, tables, bars, forms, notes).
 */
(function () {
	'use strict';

	const cfg = window.GodSeoGrowth || {};
	const wrap = document.querySelector('.gsg-wrap');
	if (!wrap) return;

	const main = document.getElementById('gsg-main');
	const dialog = document.getElementById('gsg-dialog');
	const toastEl = document.getElementById('gsg-toast');
	let current = wrap.getAttribute('data-tab') || 'strategy';
	const initialTab = current;
	const tabs = new Set(cfg.tabs || [current]);
	let loadSequence = 0;
	let navigationUrl = window.location.pathname + window.location.search;
	let prefillUrl = wrap.getAttribute('data-prefill-url') || '';
	let tableSeq = 0;
	let range = 30;
	const aiOn = !!cfg.ai;
	const allowed = (item) => aiOn || !item.ai; // AI is an optional layer: hide AI-only buttons when it's off.

	function download(file) {
		const blob = new Blob([file.content], { type: file.mime || 'text/csv;charset=utf-8' });
		const a = h('a', { href: URL.createObjectURL(blob), download: file.filename });
		document.body.appendChild(a);
		a.click();
		setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
	}

	/* ---------------- helpers ---------------- */
	function h(tag, attrs, children) {
		const el = document.createElement(tag);
		if (attrs) {
			for (const k in attrs) {
				const v = attrs[k];
				if (v === null || v === undefined || v === false) continue;
				if (k === 'class') el.className = v;
				else if (k === 'text') el.textContent = v;
				else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
				else el.setAttribute(k, v === true ? '' : v);
			}
		}
		(Array.isArray(children) ? children : children ? [children] : []).forEach((c) => {
			if (c === null || c === undefined || c === false) return;
			el.appendChild(typeof c === 'string' || typeof c === 'number' ? document.createTextNode(String(c)) : c);
		});
		return el;
	}

	function toast(msg, bad) {
		toastEl.textContent = msg;
		toastEl.className = 'gsg-toast is-visible' + (bad ? ' is-bad' : '');
		clearTimeout(toast._t);
		toast._t = setTimeout(() => { toastEl.className = 'gsg-toast'; }, 4500);
	}

	// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
	function endpoint(path, params) {
		const u = new URL(cfg.rest, window.location.href);
		if (u.searchParams.has('rest_route')) u.searchParams.set('rest_route', u.searchParams.get('rest_route') + path);
		else u.pathname += path;
		Object.keys(params || {}).forEach((k) => u.searchParams.set(k, params[k]));
		return u.toString();
	}

	async function api(path, opts, params) {
		try {
			const res = await fetch(endpoint(path, params), Object.assign({
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' }
			}, opts || {}));
			let data = null;
			try { data = await res.json(); } catch (e) { /* non-JSON */ }
			if (res.ok && data !== null) {
				return data;
			}
			// Fallback to admin-ajax.php if host WAF/ModSecurity/rewrite blocks REST endpoint.
			if (cfg.ajax) {
				return await apiAjaxFallback(path, opts, params, (data && data.message) || ('HTTP ' + res.status));
			}
			throw new Error((data && data.message) || ('HTTP ' + res.status));
		} catch (netErr) {
			if (cfg.ajax) {
				return await apiAjaxFallback(path, opts, params, netErr.message);
			}
			throw netErr;
		}
	}

	async function apiAjaxFallback(path, opts, params, primaryErr) {
		if (path === 'action') {
			const fd = new URLSearchParams();
			fd.set('action', 'god_seo_growth_action');
			fd.set('nonce', cfg.nonce);
			fd.set('payload', (opts && opts.body) || '{}');
			const r = await fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: fd });
			const d = await r.json().catch(() => null);
			if (r.ok && d && typeof d === 'object') return d;
			throw new Error((d && d.data && d.data.message) || primaryErr);
		}
		if (path.startsWith('report/')) {
			const u = new URL(cfg.ajax, window.location.href);
			u.searchParams.set('action', 'god_seo_growth_report');
			u.searchParams.set('nonce', cfg.nonce);
			u.searchParams.set('report_id', decodeURIComponent(path.slice(7)));
			Object.keys(params || {}).forEach((k) => u.searchParams.set(k, params[k]));
			const r = await fetch(u.toString(), { credentials: 'same-origin' });
			const d = await r.json().catch(() => null);
			if (r.ok && d && typeof d === 'object' && !d.data) return d;
			throw new Error((d && d.data && d.data.message) || primaryErr);
		}
		throw new Error(primaryErr);
	}

	function showInlineStatus(msg, isBad) {
		let box = document.getElementById('gsg-inline-status');
		if (!box) {
			box = h('div', { id: 'gsg-inline-status', class: 'gsg-note', role: 'status' });
			main.prepend(box);
		}
		box.className = 'gsg-note gsg-inline-status ' + (isBad ? 'is-bad' : 'is-good');
		box.replaceChildren(h('p', { text: msg }));
	}

	const dialogBody = document.getElementById('gsg-dialog-body');
	const sheetBox = h('div', { class: 'gsg-sheet', hidden: true });
	dialogBody.after(sheetBox);
	let sheetCopy = '';

	function openDialog() {
		if (dialog.open) return;
		if (typeof dialog.showModal === 'function') dialog.showModal();
	}

	function showOutput(title, text) {
		sheetCopy = '';
		sheetBox.hidden = true;
		dialogBody.hidden = false;
		dialog.classList.remove('is-sheet');
		document.getElementById('gsg-dialog-title').textContent = title || 'نتیجه';
		dialogBody.textContent = text || '';
		openDialog();
	}

	// Detail sheet: label/value list + action buttons (bottom sheet on mobile).
	function openSheet(spec) {
		sheetCopy = spec.copy || '';
		document.getElementById('gsg-dialog-title').textContent = spec.title || 'جزئیات';
		dialogBody.hidden = true;
		const dl = h('dl', { class: 'gsg-sheet-list' });
		(spec.items || []).forEach((pair) => {
			dl.appendChild(h('div', { class: 'gsg-sheet-row' }, [
				h('dt', { text: String(pair[0]) }),
				h('dd', { dir: 'auto', text: pair[1] === null || pair[1] === undefined ? '—' : String(pair[1]) })
			]));
		});
		const acts = (spec.actions || []).filter(allowed).map((a) => h('button', {
			type: 'button',
			class: 'gsg-btn' + (a.tone === 'good' ? ' gsg-btn-primary' : ''),
			text: a.label,
			onclick: async (e) => {
				if (a.confirm && !window.confirm(a.confirm)) return;
				const res = await runAction(a.action, a.args || {}, e.currentTarget);
				if (res && res.ok && !res.output && !res.sheet) { dialog.close(); return; }
				if (!res || !res.ok) {
					const old = sheetBox.querySelector('.gsg-sheet-status');
					if (old) old.remove();
					sheetBox.prepend(h('div', { class: 'gsg-note is-bad gsg-sheet-status', role: 'alert' }, h('p', { text: (res && res.message) || 'عملیات ناموفق بود.' })));
				}
			}
		}));
		sheetBox.replaceChildren(...[dl, acts.length ? h('div', { class: 'gsg-sheet-actions' }, acts) : null].filter(Boolean));
		sheetBox.hidden = false;
		dialog.classList.add('is-sheet');
		openDialog();
	}

	async function runAction(action, args, btn) {
		if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }
		try {
			const payload = Object.assign({ range: range }, args || {});
			const res = await api('action', { method: 'POST', body: JSON.stringify({ action: action, args: payload }) });
			const msg = res.message || (res.ok ? 'انجام شد.' : 'ناموفق');
			toast(msg, !res.ok);
			if (res.download) { download(res.download); showInlineStatus(msg, false); return res; }
			if (res.output) showOutput(res.message, res.output);
			if (res.sheet) openSheet(res.sheet);
			if (res.ok && !res.sheet && (res.refresh || !res.output)) await load(current, true);
			showInlineStatus(msg, !res.ok);
			return res;
		} catch (e) {
			toast('خطا: ' + e.message, true);
			showInlineStatus('خطا در اجرای عملیات: ' + e.message, true);
		} finally {
			if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
		}
		return null;
	}

	/* ---------------- cells ---------------- */
	function cell(v) {
		if (v && typeof v === 'object') {
			if (v.url) return h('a', { href: v.url, target: '_blank', rel: 'noopener', text: v.text || v.url });
			if (v.tone) return h('span', { class: 'gsg-badge is-' + v.tone, text: v.text });
			return document.createTextNode(v.text || '');
		}
		return document.createTextNode(v === null || v === undefined ? '' : String(v));
	}

	const STATUS = { pass: '✓', warn: '!', fail: '✕', info: 'i' };
	const PRIORITY = { very_high: 'خیلی بالا', high: 'بالا', medium: 'متوسط', low: 'کم' };

	/* ---------------- sections ---------------- */
	function renderChecks(sec) {
		const list = h('ul', { class: 'gsg-checks' });
		const order = { fail: 0, warn: 1, info: 2, pass: 3 };
		const items = sec.items.slice().sort((a, b) => order[a.status] - order[b.status]);
		items.forEach((it) => {
			const meta = h('div', { class: 'gsg-check-meta' }, [
				h('span', { class: 'gsg-prio is-' + it.priority, text: 'اولویت ' + (PRIORITY[it.priority] || it.priority) }),
				...(it.tags || []).map((t) => h('span', { class: 'gsg-tag', text: t }))
			]);
			const body = h('div', { class: 'gsg-check-body' }, [
				h('div', { class: 'gsg-check-title' }, [h('strong', { text: it.title }), meta]),
				it.message ? h('p', { class: 'gsg-check-msg', text: it.message }) : null,
				it.fix && it.status !== 'pass' ? h('p', { class: 'gsg-check-fix', text: '→ ' + it.fix }) : null
			]);
			const actions = h('div', { class: 'gsg-check-actions' });
			if (it.action && allowed(it.action)) {
				actions.appendChild(h('button', {
					type: 'button', class: 'gsg-btn gsg-btn-sm', text: it.action.label,
					onclick: (e) => runAction(it.action.action, it.action.args, e.currentTarget)
				}));
			}
			if (it.link) actions.appendChild(h('a', { class: 'gsg-btn gsg-btn-sm gsg-btn-ghost', href: it.link.url, text: it.link.label }));
			if (it.tab && it.status !== 'pass' && it.tab !== current) {
				actions.appendChild(h('button', { type: 'button', class: 'gsg-btn gsg-btn-sm gsg-btn-ghost', text: 'رفتن به بخش', onclick: () => go(it.tab) }));
			}
			list.appendChild(h('li', { class: 'gsg-check is-' + it.status }, [
				h('span', { class: 'gsg-status', 'aria-hidden': 'true', text: STATUS[it.status] || 'i' }),
				body,
				actions.childNodes.length ? actions : null
			]));
		});
		return list;
	}

	function renderTable(sec) {
		if (!sec.rows.length) return h('p', { class: 'gsg-empty', text: sec.empty });
		const id = 'gsg-t' + (++tableSeq);
		const keys = Object.keys(sec.columns);
		const rowActions = (sec.row_actions || []).filter(allowed);
		const hasDetail = sec.rows.some((r) => Array.isArray(r._detail) && r._detail.length);
		const hasActions = rowActions.length > 0 || hasDetail;
		const thead = h('thead', null, h('tr', null, [
			...keys.map((k) => h('th', { scope: 'col', text: sec.columns[k] })),
			hasActions ? h('th', { scope: 'col', text: 'عملیات' }) : null
		]));
		const tbody = h('tbody');
		sec.rows.forEach((row) => {
			const tr = h('tr');
			keys.forEach((k, i) => {
				const tag = i === 0 ? 'th' : 'td';
				tr.appendChild(h(tag, i === 0 ? { scope: 'row', 'data-label': sec.columns[k] } : { 'data-label': sec.columns[k] }, cell(row[k])));
			});
			if (hasActions) {
				const td = h('td', { 'data-label': 'عملیات', class: 'gsg-row-actions' });
				if (Array.isArray(row._detail) && row._detail.length) {
					td.appendChild(h('button', {
						type: 'button', class: 'gsg-btn gsg-btn-sm gsg-btn-ghost', text: 'جزئیات',
						onclick: () => openSheet({
							title: row._title || String((row[keys[0]] && row[keys[0]].text) || row[keys[0]] || ''),
							copy: row._copy || '',
							items: row._detail,
							actions: rowActions.map((ra) => Object.assign({}, ra, { args: row._args || {} }))
						})
					}));
				}
				rowActions.forEach((ra) => {
					td.appendChild(h('button', {
						type: 'button', class: 'gsg-btn gsg-btn-sm' + (ra.ai ? ' is-ai' : '') + (ra.tone === 'good' ? ' is-good' : ''), text: ra.label,
						onclick: (e) => {
							if (ra.confirm && !window.confirm(ra.confirm)) return;
							runAction(ra.action, row._args || {}, e.currentTarget);
						}
					}));
				});
				tr.appendChild(td);
			}
			tbody.appendChild(tr);
		});
		return h('div', { class: 'gsg-table-wrap', tabindex: '0', role: 'region', 'aria-labelledby': id + '-cap' },
			h('table', { class: 'gsg-table' }, [h('caption', { id: id + '-cap', class: 'screen-reader-text', text: sec.title || '' }), thead, tbody]));
	}

	function renderBars(sec) {
		if (!sec.items.length) return h('p', { class: 'gsg-empty', text: sec.desc || 'داده‌ای موجود نیست.' });
		const max = Math.max(1, ...sec.items.map((i) => Number(i.value) || 0));
		return h('ul', { class: 'gsg-bars' }, sec.items.map((i) => {
			const pct = Math.max(2, Math.round((Number(i.value) || 0) / max * 100));
			return h('li', { class: 'gsg-bar' }, [
				h('span', { class: 'gsg-bar-label', text: i.label }),
				h('span', { class: 'gsg-bar-track' }, h('span', { class: 'gsg-bar-fill is-' + (i.tone || 'brand'), style: 'inline-size:' + pct + '%' })),
				h('span', { class: 'gsg-bar-val', text: Number(i.value).toLocaleString('fa-IR') + (sec.unit ? ' ' + sec.unit : '') })
			]);
		}));
	}

	function field(f) {
		const id = 'gsg-f-' + f.name + '-' + (++tableSeq);
		if (f.type === 'hidden') return h('input', { type: 'hidden', name: f.name, value: f.value || '' });
		let input;
		if (f.type === 'textarea' || f.type === 'code') {
			input = h('textarea', { id: id, name: f.name, rows: f.type === 'code' ? 12 : 4, placeholder: f.placeholder || '', class: f.type === 'code' ? 'is-code' : '', dir: f.dir || (f.type === 'code' ? 'ltr' : 'auto'), spellcheck: f.type === 'code' ? 'false' : null });
			input.value = f.value || '';
		} else if (f.type === 'select') {
			input = h('select', { id: id, name: f.name }, Object.keys(f.options || {}).map((k) => h('option', { value: k, selected: String(f.value) === k ? true : null, text: f.options[k] })));
		} else if (f.type === 'checkbox') {
			return h('label', { class: 'gsg-field gsg-field-check' }, [
				h('input', { type: 'checkbox', name: f.name, value: '1', checked: f.value ? true : null }),
				h('span', { text: f.label })
			]);
		} else if (f.type === 'checkboxes') {
			const vals = Array.isArray(f.value) ? f.value : [];
			return h('fieldset', { class: 'gsg-field gsg-field-multi', 'data-multi': f.name }, [
				h('legend', { text: f.label }),
				...Object.keys(f.options || {}).map((k) => h('label', null, [
					h('input', { type: 'checkbox', value: k, checked: vals.indexOf(k) !== -1 ? true : null }),
					h('span', { text: f.options[k] })
				]))
			]);
		} else if (f.type === 'file') {
			input = h('input', { id: id, type: 'file', name: f.name, accept: f.accept || '' });
		} else {
			const inputType = f.type === 'number' ? 'number' : (f.type === 'password' ? 'password' : 'text');
			input = h('input', { id: id, type: inputType, name: f.name, value: f.value === undefined || f.value === null ? '' : f.value, placeholder: f.placeholder || '', autocomplete: f.type === 'password' ? 'new-password' : null, dir: f.dir || (f.name === 'url' || f.name === 'source_url' || f.name === 'target_url' ? 'ltr' : 'auto') });
			if (f.name === 'url' && prefillUrl) { input.value = prefillUrl; }
		}
		return h('div', { class: 'gsg-field' + (f.type === 'code' || f.type === 'textarea' ? ' is-wide' : '') }, [
			h('label', { for: id, text: f.label || '' }),
			input
		]);
	}

	function readFile(file) {
		return new Promise((resolve, reject) => {
			const r = new FileReader();
			r.onload = () => resolve(String(r.result || ''));
			r.onerror = () => reject(r.error);
			r.readAsText(file, 'UTF-8');
		});
	}

	function renderForm(sec) {
		const form = h('form', { class: 'gsg-form', novalidate: true }, [
			h('div', { class: 'gsg-form-grid' }, sec.fields.map(field)),
			h('div', { class: 'gsg-form-foot' }, [
				h('button', { type: 'submit', class: 'gsg-btn gsg-btn-primary' + (sec.ai ? ' is-ai' : ''), text: sec.submit }),
				sec.ai && !cfg.ai ? h('span', { class: 'gsg-muted', text: 'نیاز به کلید AvalAI' }) : null
			])
		]);
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const args = {};
			for (const el of form.querySelectorAll('input[name], select[name], textarea[name]')) {
				if (el.type === 'checkbox') args[el.name] = el.checked ? 1 : 0;
				else if (el.type === 'file') {
					if (el.files && el.files[0]) {
						try { args[el.name] = await readFile(el.files[0]); } catch (err) { toast('خواندن فایل ناموفق بود.', true); return; }
					}
				} else args[el.name] = el.value;
			}
			form.querySelectorAll('[data-multi]').forEach((fs) => {
				args[fs.getAttribute('data-multi')] = Array.from(fs.querySelectorAll('input:checked')).map((i) => i.value);
			});
			if (sec.action === 'page_audit') prefillUrl = '';
			runAction(sec.action, args, form.querySelector('button[type=submit]'));
		});
		return form;
	}

	function renderNote(sec) {
		const body = Array.isArray(sec.text)
			? h('ul', null, sec.text.map((t) => h('li', { text: t })))
			: h('p', { text: sec.text });
		return h('div', { class: 'gsg-note is-' + (sec.tone || 'info') }, body);
	}

	function renderActions(sec) {
		const buttons = sec.buttons.filter(allowed);
		if (!buttons.length) return null;
		return h('div', { class: 'gsg-actions' }, buttons.map((b) => {
			const cls = 'gsg-btn' + (b.primary ? ' gsg-btn-primary' : '') + (b.ai ? ' is-ai' : '');
			if (b.url) {
				const attrs = { href: b.url, class: cls, text: b.label };
				if (b.target) { attrs.target = b.target; attrs.rel = 'noopener noreferrer'; }
				return h('a', attrs);
			}
			return h('button', {
				type: 'button',
				class: cls,
				text: b.label,
				onclick: (e) => {
					if (b.confirm && !window.confirm(b.confirm)) return;
					runAction(b.action, b.args || {}, e.currentTarget);
				}
			});
		}));
	}

	function section(sec) {
		if (sec.type === 'actions') return renderActions(sec);
		if (sec.type === 'form' && !allowed(sec)) return null;
		const inner = {
			checks: renderChecks, table: renderTable, bars: renderBars, form: renderForm, note: renderNote,
			output: (s) => h('pre', { class: 'gsg-output', text: s.text })
		}[sec.type];
		if (!inner) return null;
		return h('section', { class: 'gsg-card gsg-sec-' + sec.type, id: sec.id || null, tabindex: sec.id ? '-1' : null }, [
			sec.title ? h('h3', { text: sec.title }) : null,
			sec.desc && sec.type !== 'bars' ? h('p', { class: 'gsg-muted', text: sec.desc }) : null,
			sec.desc && sec.type === 'bars' && sec.items.length ? h('p', { class: 'gsg-muted', text: sec.desc }) : null,
			inner(sec)
		]);
	}

	function scoreRing(score) {
		const tone = score >= 80 ? 'good' : score >= 50 ? 'warn' : 'bad';
		return h('div', { class: 'gsg-score is-' + tone, style: '--p:' + score, role: 'img', 'aria-label': 'امتیاز ' + score + ' از ۱۰۰' },
			h('span', { text: String(score) }));
	}

	function render(data) {
		tableSeq = 0;
		main.replaceChildren();
		const head = h('div', { class: 'gsg-report-head' }, [
			h('div', null, [
				h('h2', { text: data.title }),
				data.intro ? h('p', { class: 'gsg-muted', text: data.intro }) : null,
				h('p', { class: 'gsg-stamp', text: 'محاسبه: ' + new Date(data.generated * 1000).toLocaleString('fa-IR') + (data.cached_ttl ? ' (کش‌شده؛ برای محاسبه مجدد «به‌روزرسانی گزارش»)' : '') }),
				data.ranges ? h('div', { class: 'gsg-range', role: 'group', 'aria-label': 'بازه زمانی' }, Object.keys(data.ranges).map((k) => h('button', {
					type: 'button',
					class: 'gsg-btn gsg-btn-sm' + (Number(k) === Number(data.range) ? ' is-active' : ''),
					'aria-pressed': Number(k) === Number(data.range) ? 'true' : 'false',
					text: data.ranges[k],
					onclick: () => { range = Number(k); load(current, false); }
				}))) : null
			]),
			data.score !== null && data.score !== undefined ? scoreRing(data.score) : null
		]);
		main.appendChild(head);
		if (data.kpis && data.kpis.length) {
			main.appendChild(h('div', { class: 'gsg-kpis' }, data.kpis.map((k) => h('div', { class: 'gsg-kpi is-' + k.tone }, [
				h('span', { class: 'gsg-kpi-label', text: k.label }),
				h('strong', { class: 'gsg-kpi-val', text: k.value }),
				k.hint ? h('span', { class: 'gsg-kpi-hint', text: k.hint }) : null
			]))));
		}
		(data.sections || []).forEach((s) => {
			const el = section(s);
			if (el) main.appendChild(el);
		});
	}

	/* ---------------- navigation ---------------- */
	function focusSection() {
		let id;
		try { id = decodeURIComponent(window.location.hash.slice(1)); } catch (e) { return; }
		const target = id && document.getElementById(id);
		if (!target || !main.contains(target)) return;
		target.focus({ preventScroll: true });
		target.scrollIntoView({ block: 'start' });
	}

	async function load(tab, refresh) {
		if (!tabs.has(tab)) tab = initialTab;
		const sequence = ++loadSequence;
		current = tab;
		wrap.querySelectorAll('.gsg-nav-btn, [data-god-growth]').forEach((b) => {
			const on = (b.getAttribute('data-god-growth') || b.getAttribute('data-tab')) === tab;
			b.classList.toggle('is-active', on);
			if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
		});
		document.dispatchEvent(new CustomEvent('god-seo:navigate', { detail: { view: 'growth:' + tab } }));
		main.setAttribute('aria-busy', 'true');
		if (!refresh) main.replaceChildren(h('div', { class: 'gsg-loading', text: 'در حال تحلیل… (گزارش‌های سنگین مثل سرعت و ایندکس ممکن است چند ثانیه طول بکشند)' }));
		try {
			const params = { range: range };
			if (refresh) params.refresh = 1;
			const data = await api('report/' + encodeURIComponent(tab), null, params);
			if (sequence === loadSequence) {
				render(data);
				if (!refresh) focusSection();
			}
		} catch (e) {
			if (sequence === loadSequence) {
				main.replaceChildren(h('div', { class: 'gsg-note is-bad' }, [
					h('p', { text: 'بارگذاری گزارش ناموفق بود: ' + e.message }),
					h('button', { type: 'button', class: 'gsg-btn', text: 'تلاش دوباره', onclick: () => load(tab, false) })
				]));
			}
		} finally {
			if (sequence === loadSequence) main.setAttribute('aria-busy', 'false');
		}
	}

	function go(tab) {
		if (!tabs.has(tab)) return;
		const url = new URL(window.location.href);
		url.searchParams.set('tab', tab);
		url.searchParams.delete('url');
		url.hash = '';
		if (url.href !== window.location.href) window.history.pushState(null, '', url);
		navigationUrl = url.pathname + url.search;
		prefillUrl = '';
		const loading = load(tab, false);
		const sequence = loadSequence;
		loading.then(() => {
			if (sequence === loadSequence) main.focus({ preventScroll: true });
		});
		main.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
	}

	wrap.querySelectorAll('.gsg-nav-btn').forEach((b) => b.addEventListener('click', () => go(b.getAttribute('data-tab'))));
	wrap.addEventListener('click', (event) => {
		const link = event.target.closest('a[data-god-growth]');
		if (!link || !wrap.contains(link) || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		if (link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
		const tab = link.getAttribute('data-god-growth');
		if (!tabs.has(tab)) return;
		event.preventDefault();
		go(tab);
	});
	window.addEventListener('popstate', () => {
		const url = new URL(window.location.href);
		const nextUrl = url.pathname + url.search;
		if (nextUrl === navigationUrl) {
			focusSection();
			return;
		}
		navigationUrl = nextUrl;
		prefillUrl = url.searchParams.get('url') || '';
		const tab = url.searchParams.get('tab');
		load(tabs.has(tab) ? tab : initialTab, false);
	});
	document.getElementById('gsg-refresh').addEventListener('click', (e) => {
		const btn = e.currentTarget;
		btn.disabled = true;
		load(current, true).finally(() => { btn.disabled = false; });
	});

	/* ---------------- dialog ---------------- */
	document.getElementById('gsg-dialog-close').addEventListener('click', () => dialog.close());
	document.getElementById('gsg-dialog-copy').addEventListener('click', async () => {
		try {
			await navigator.clipboard.writeText(sheetCopy || (sheetBox.hidden ? dialogBody.textContent : sheetBox.innerText));
			toast('کپی شد.');
		} catch (e) { toast('کپی ناموفق بود؛ متن را دستی انتخاب کنید.', true); }
	});
	// Light-dismiss fallback for browsers without <dialog closedby> support.
	if (typeof HTMLDialogElement !== 'undefined' && !('closedBy' in HTMLDialogElement.prototype)) {
		dialog.addEventListener('click', (event) => {
			if (event.target !== dialog) return;
			const r = dialog.getBoundingClientRect();
			const inside = r.top <= event.clientY && event.clientY <= r.top + r.height && r.left <= event.clientX && event.clientX <= r.left + r.width;
			if (!inside) dialog.close();
		});
	}

	load(current, false);
})();
