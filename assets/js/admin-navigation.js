/* Shared local tool search; no framework or network requests. */
(function () {
	'use strict';
	const shell = document.querySelector('.god-shell');
	if (!shell) return;
	const cfg = window.GodSeoNavigation || {};
	const brands = cfg.brands || {};
	const tools = cfg.tools || [];
	const sections = cfg.sections || {};
	const dialog = shell.querySelector('.god-tool-dialog');
	const open = shell.querySelector('.god-shell-search');
	const search = shell.querySelector('#god-tool-search');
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
		// Read product ownership from the same PHP registry that renders the links.
		const matching = tools.find((tool) => tool.view === view && tool.focus === (focus || '')) || tools.find((tool) => tool.view === view);
		const workspace = matching ? matching.workspace : shell.dataset.workspace;
		if (!workspace) return;
		shell.dataset.view = view;
		shell.dataset.focus = matching ? matching.focus : '';
		shell.dataset.workspace = workspace;
		shell.dataset.section = workspace;
		syncBrand(workspace);
		shell.querySelectorAll('[data-workspace-panel]').forEach((panel) => { panel.hidden = panel.dataset.workspacePanel !== workspace; });
		shell.querySelectorAll('[data-workspace-link]').forEach((link) => {
			const linkView = link.dataset.godGrowth ? 'growth:' + link.dataset.godGrowth : link.dataset.godView;
			const on = !!matching && linkView === matching.view && (link.dataset.godFocus || '') === matching.focus;
			if (on) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
		});
		document.querySelectorAll('.god-connections').forEach((connections) => {
			let available = false;
			connections.querySelectorAll('[data-connection-workspace]').forEach((panel) => {
				panel.hidden = panel.dataset.connectionWorkspace !== workspace || !panel.querySelector('a');
				if (!panel.hidden) available = true;
			});
			connections.hidden = !available;
		});
		const section = sections[workspace];
		if (!section) return;
		const page = view === 'help' ? 'god-seo-help' : section[1];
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
		document.querySelectorAll('#toplevel_page_god-seo .wp-submenu a').forEach((link) => {
			const on = new URL(link.href).searchParams.get('page') === page;
			link.classList.toggle('current', on);
			link.parentElement.classList.toggle('current', on);
			if (on) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
		});
	}

	function syncBrand(id) {
		if (!id) return;
		shell.dataset.brand = id;
		const wrapper = shell.closest('.god-seo-admin-wrap, .gsg-wrap');
		if (wrapper) { wrapper.dataset.brand = id; wrapper.dataset.workspace = id; }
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
	sync(shell.dataset.view, shell.dataset.focus || new URL(window.location.href).searchParams.get('focus'));
})();
