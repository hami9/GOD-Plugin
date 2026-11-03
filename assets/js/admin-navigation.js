/* Shared local tool search; no framework or network requests. */
(function () {
	'use strict';
	const shell = document.querySelector('.god-shell');
	if (!shell) return;
	const brands = (window.GodSeoNavigation || {}).brands || {};
	const dialog = shell.querySelector('.god-tool-dialog');
	const open = shell.querySelector('.god-shell-search');
	const search = shell.querySelector('#god-tool-search');
	const select = shell.querySelector('#god-tool-select');
	const links = Array.from(shell.querySelectorAll('[data-tool-index]'));
	const normalize = (text) => String(text).toLowerCase().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/[۰-۹]/g, (n) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(n))).replace(/[\u200c\u200d]/g, ' ').replace(/\s+/g, ' ').trim();
	const index = links.map((link) => normalize(link.textContent + ' ' + link.dataset.keywords));
	let followingTool = false;
	function filter() {
		const words = normalize(search.value).split(' ').filter(Boolean);
		let count = 0;
		links.forEach((link, i) => {
			link.hidden = !words.every((word) => index[i].includes(word));
			if (!link.hidden) count++;
		});
		shell.querySelector('.god-tool-count').textContent = new Intl.NumberFormat('fa-IR').format(count) + ' ابزار';
		shell.querySelector('.god-tool-empty').hidden = count > 0;
	}
	function sync(view, focus) {
		const matching = links.find((link) => link.dataset.toolView === view && (link.dataset.godFocus || '') === (focus || '')) || links.find((link) => link.dataset.toolView === view);
		syncBrand(matching ? matching.dataset.toolBrand : shell.dataset.brand);
		if (!matching) return;
		const section = matching.dataset.toolSection;
		shell.dataset.view = view;
		shell.dataset.section = section;
		shell.querySelectorAll('[data-god-section]').forEach((link) => {
			if (link.dataset.godSection === section) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		});
		const primary = shell.querySelector('[data-god-section="' + section + '"]');
		if (primary) {
			const menu = document.querySelector('#toplevel_page_god-seo');
			if (menu) {
				menu.classList.remove('wp-not-current-submenu');
				menu.classList.add('wp-has-current-submenu', 'wp-menu-open');
				const topLink = menu.querySelector(':scope > a');
				if (topLink) {
					topLink.classList.remove('wp-not-current-submenu');
					topLink.classList.add('wp-has-current-submenu', 'wp-menu-open');
				}
			}
			const productPages = { 'growth:statistics': 'god-statistics', 'growth:speed': 'god-seo-speed-doctor', 'growth:snippets': 'god-seo-snippets' };
			const page = productPages[view] || new URL(primary.href).searchParams.get('page');
			document.querySelectorAll('#toplevel_page_god-seo .wp-submenu a').forEach((link) => {
				const on = new URL(link.href).searchParams.get('page') === page;
				link.classList.toggle('current', on);
				link.parentElement.classList.toggle('current', on);
				if (on) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
			});
		}
		Array.from(select.options).forEach((option) => {
			option.hidden = option.dataset.section !== section;
			option.disabled = option.hidden;
		});
		select.value = matching.dataset.toolIndex;
	}
	function syncBrand(id) {
		if (!id) return;
		shell.dataset.brand = id;
		const wrapper = shell.closest('.god-seo-admin-wrap, .gsg-wrap');
		if (wrapper) wrapper.dataset.brand = id;
		shell.querySelectorAll('[data-god-product]').forEach((link) => {
			if (link.dataset.godProduct === id) link.setAttribute('aria-current', 'page');
			else link.removeAttribute('aria-current');
		});
		const brand = brands[id];
		if (!brand) return;
		const logo = shell.querySelector('.god-brand-logo img');
		if (logo) {
			if (logo.getAttribute('src') !== brand.logo) logo.src = brand.logo;
			logo.alt = brand.label;
			logo.width = Number(brand.width);
			logo.height = Number(brand.height);
		}
		const title = shell.querySelector('.god-brand-title');
		const suite = shell.querySelector('.god-brand-suite');
		const description = shell.querySelector('.god-brand-description');
		if (title) title.textContent = brand.label;
		if (suite) suite.textContent = id === 'plugins' ? 'GOD Plugins' : 'GOD Plugins / ' + brand.label;
		if (description) description.textContent = brand.description;
	}
	open.addEventListener('click', () => {
		followingTool = false;
		search.value = '';
		filter();
		dialog.showModal();
		search.focus();
	});
	shell.querySelector('.god-tool-close').addEventListener('click', () => dialog.close());
	dialog.addEventListener('close', () => { if (!followingTool) open.focus({ preventScroll: true }); });
	dialog.addEventListener('click', (event) => {
		if (event.target === dialog) {
			const rect = dialog.getBoundingClientRect();
			if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
		}
	});
	links.forEach((link) => link.addEventListener('click', (event) => {
		if (!event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && dialog.open) {
			followingTool = true;
			dialog.close();
		}
	}));
	select.addEventListener('change', () => {
		const link = links.find((item) => item.dataset.toolIndex === select.value);
		if (link) link.click();
	});
	search.addEventListener('input', filter);
	dialog.addEventListener('keydown', (event) => {
		if (event.key === 'Escape') {
			event.preventDefault();
			dialog.close();
			return;
		}
		if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
		const visible = links.filter((link) => !link.hidden);
		if (!visible.length) return;
		if (event.key === 'Enter' && event.target === search) {
			event.preventDefault(); visible[0].click(); return;
		}
		if (event.key === 'Enter') return;
		event.preventDefault();
		const at = visible.indexOf(document.activeElement);
		if (event.key === 'ArrowUp' && at <= 0) search.focus();
		else visible[event.key === 'ArrowDown' ? (at + 1) % visible.length : at - 1].focus();
	});
	document.addEventListener('keydown', (event) => {
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
			event.preventDefault();
			if (dialog.open) dialog.close(); else open.click();
		}
	});
	document.addEventListener('god-seo:navigate', (event) => sync(event.detail.view, event.detail.focus));
	sync(shell.dataset.view, new URL(window.location.href).searchParams.get('focus'));
})();
