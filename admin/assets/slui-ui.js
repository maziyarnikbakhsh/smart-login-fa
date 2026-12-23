/*!
 * SLUI — modern admin UI kit for WordPress plugins (LTR + RTL, light + dark).
 * Vanilla JS, no dependencies, progressive enhancement over native markup.
 *
 *   SLUI.init(root?)          enhance everything inside root (idempotent; call again after DOM/lang changes)
 *   SLUI.toast(msg, opts?)    show a toast; opts: { type: 'success'|'error'|'info', timeout: ms }
 *   SLUI.l10n                 UI strings; override with window.sluiL10n before this file loads
 *                             (wp_add_inline_script( 'my-slui', 'window.sluiL10n=…', 'before' ))
 *
 * Components (data attributes):
 *   select[multiple].slui-multiselect      chips + search dropdown, keeps the native select in sync
 *   [data-slui-tabs]                        tablist: any child with aria-controls → panel id.
 *                                           Horizontal tabs (.slui-tab) or vertical sidebar (.slui-sidenav
 *                                           or aria-orientation="vertical"); add data-slui-hash to keep the
 *                                           active section in location.hash
 *   [data-slui-table]                       client-side search / filter / sort / pagination / bulk select
 *   form[data-slui-dirty]                   shows its .slui-savebar on change, warns before leaving
 *   [data-slui-toast="success|error|info"]  server-rendered message shown as a toast on load
 *   [data-slui-scheme-toggle]               light/dark switch for the closest .slui (remembered per browser)
 *   .slui-notice__close                     dismiss a notice
 *   [data-slui-open="dialogId"], [data-slui-close]   native <dialog> modals
 */
(function (window, document) {
	'use strict';

	var defaults = {
		search: 'Search…',
		noResults: 'No matching items.',
		noOptions: 'No options found.',
		remove: 'Remove %s',
		selectAll: 'Select all',
		clear: 'Clear',
		placeholder: 'Select…',
		perPage: 'Per page',
		showing: 'Showing %1$s–%2$s of %3$s',
		showingNone: 'No items',
		previous: 'Previous page',
		next: 'Next page',
		page: 'Page %s',
		pagination: 'Pagination',
		selected: '%s selected',
		maxReached: 'You can select up to %s items.'
	};

	var SLUI = window.SLUI || {};
	SLUI.l10n = Object.assign({}, defaults, window.sluiL10n || {});
	SLUI.config = Object.assign({ localizeDigits: true }, SLUI.config || {});

	/* ---------- helpers ---------- */
	function lang() { return document.documentElement.lang || 'en'; }
	function isRTL(el) { return getComputedStyle(el || document.documentElement).direction === 'rtl'; }
	function t(key) { return (SLUI.l10n && SLUI.l10n[key]) || defaults[key] || key; }
	/* sprintf-lite: supports %s and %1$s placeholders (same as WordPress __() strings). */
	function sprintf(str) {
		var args = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(str).replace(/%(\d+\$)?s/g, function (m, pos) {
			return pos ? args[parseInt(pos, 10) - 1] : args[i++];
		});
	}
	var nf = null, nfLang = null;
	function num(n) {
		if (!SLUI.config.localizeDigits) return String(n);
		if (nfLang !== lang()) { nfLang = lang(); try { nf = new Intl.NumberFormat(nfLang); } catch (e) { nf = null; } }
		return nf ? nf.format(n) : String(n);
	}
	/* Normalize Persian/Arabic digits and letters so search/sort behave the same regardless of keyboard. */
	function normalize(s) {
		return String(s)
			.replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 1776); })
			.replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 1632); })
			.replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/‌/g, ' ')
			.toLocaleLowerCase().trim();
	}
	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			if (k === 'text') node.textContent = attrs[k];
			else if (k === 'html') node.innerHTML = attrs[k];
			else if (k === 'class') node.className = attrs[k];
			else if (attrs[k] !== null && attrs[k] !== undefined) node.setAttribute(k, attrs[k]);
		});
		(children || []).forEach(function (c) { if (c) node.appendChild(c); });
		return node;
	}
	function chevron(cls) {
		var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'slui-icon ' + (cls || '')); s.setAttribute('aria-hidden', 'true');
		// "prev" = ‹ and "next" = › in LTR; .slui-flip mirrors both in RTL.
		var d = /\bprev\b/.test(cls || '') ? 'm15 6-6 6 6 6' : /\bnext\b/.test(cls || '') ? 'm9 6 6 6-6 6' : 'm6 9 6 6 6-6';
		s.innerHTML = '<path d="' + d + '"/>';
		return s;
	}
	var uid = 0;
	function id(prefix) { uid += 1; return (prefix || 'slui') + '-' + uid; }

	/* ---------- Multi-select ---------- */
	function MultiSelect(select) {
		this.select = select;
		this.query = '';
		this.active = -1;
		this.max = parseInt(select.getAttribute('data-max') || '0', 10);
		this.build();
		this.refresh();
	}
	MultiSelect.prototype.build = function () {
		var self = this, s = this.select;
		if (!s.id) s.id = id('slui-select');
		this.listId = s.id + '-list';
		this.search = el('input', {
			type: 'text', class: 'slui-ms__search', id: s.id + '-search', role: 'combobox',
			'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': this.listId, autocomplete: 'off'
		});
		this.chips = el('span', { class: 'slui-ms__chips', style: 'display:contents' });
		this.control = el('div', { class: 'slui-ms__control' }, [this.chips, this.search]);
		this.toggleBtn = el('button', { type: 'button', class: 'slui-ms__toggle', tabindex: '-1', 'aria-hidden': 'true' }, [chevron()]);
		this.list = el('ul', { class: 'slui-ms__list', id: this.listId, role: 'listbox', 'aria-multiselectable': 'true', hidden: '' });
		this.live = el('span', { class: 'slui-sr-only', 'aria-live': 'polite' });
		this.root = el('div', { class: 'slui-ms' }, [this.control, this.toggleBtn, this.list, this.live]);
		s.parentNode.insertBefore(this.root, s.nextSibling);
		s.hidden = true;
		s.setAttribute('aria-hidden', 'true');
		s.tabIndex = -1;

		// Point the existing <label for="…"> at the search box and reuse aria-describedby.
		var label = document.querySelector('label[for="' + s.id + '"]');
		if (label) { label.htmlFor = this.search.id; label.id = label.id || id('slui-label'); this.list.setAttribute('aria-labelledby', label.id); }
		if (s.getAttribute('aria-describedby')) this.search.setAttribute('aria-describedby', s.getAttribute('aria-describedby'));
		if (s.disabled) this.search.disabled = true;

		this.control.addEventListener('mousedown', function (e) {
			if (e.target === self.control || e.target === self.chips) { e.preventDefault(); self.search.focus(); self.open(); }
		});
		this.toggleBtn.addEventListener('mousedown', function (e) { e.preventDefault(); self.search.focus(); self.isOpen() ? self.close() : self.open(); });
		this.search.addEventListener('focus', function () { self.open(); });
		this.search.addEventListener('input', function () { self.query = self.search.value; self.active = 0; self.open(); self.renderList(); });
		this.search.addEventListener('keydown', function (e) { self.onKey(e); });
		this.search.addEventListener('blur', function () { setTimeout(function () { if (!self.root.contains(document.activeElement)) self.close(); }, 0); });
		this.list.addEventListener('mousedown', function (e) { e.preventDefault(); });
		this.list.addEventListener('click', function (e) {
			var li = e.target.closest('[role="option"]');
			if (li) { self.toggle(parseInt(li.getAttribute('data-index'), 10)); return; }
			var act = e.target.closest('[data-action]');
			if (act) self.bulk(act.getAttribute('data-action'));
		});
		this.chips.addEventListener('click', function (e) {
			var b = e.target.closest('.slui-chip__remove');
			if (b) { self.toggle(parseInt(b.getAttribute('data-index'), 10)); self.search.focus(); }
		});
		// Keep the UI in sync if code changes the native select.
		s.addEventListener('slui:sync', function () { self.refresh(); });
	};
	MultiSelect.prototype.options = function () { return Array.prototype.slice.call(this.select.options); };
	MultiSelect.prototype.isOpen = function () { return !this.list.hidden; };
	MultiSelect.prototype.open = function () {
		if (this.search.disabled || this.isOpen()) return;
		this.list.hidden = false; this.root.classList.add('is-open');
		this.search.setAttribute('aria-expanded', 'true'); this.renderList();
	};
	MultiSelect.prototype.close = function () {
		this.list.hidden = true; this.root.classList.remove('is-open');
		this.search.setAttribute('aria-expanded', 'false'); this.search.removeAttribute('aria-activedescendant');
		this.query = ''; this.search.value = ''; this.active = -1;
	};
	MultiSelect.prototype.visible = function () {
		var q = normalize(this.query);
		return this.options().filter(function (o) { return !q || normalize(o.textContent).indexOf(q) > -1; });
	};
	MultiSelect.prototype.toggle = function (index) {
		var o = this.select.options[index];
		if (!o || o.disabled) return;
		if (!o.selected && this.max && this.select.selectedOptions.length >= this.max) {
			this.live.textContent = sprintf(t('maxReached'), num(this.max)); return;
		}
		o.selected = !o.selected;
		this.select.dispatchEvent(new Event('change', { bubbles: true }));
		this.refresh();
	};
	MultiSelect.prototype.bulk = function (action) {
		var self = this;
		this.visible().forEach(function (o) {
			if (o.disabled) return;
			if (action === 'clear') o.selected = false;
			else if (!self.max || self.select.selectedOptions.length < self.max) o.selected = true;
		});
		this.select.dispatchEvent(new Event('change', { bubbles: true }));
		this.refresh();
	};
	MultiSelect.prototype.onKey = function (e) {
		var vis = this.visible(), k = e.key;
		if (k === 'ArrowDown' || k === 'ArrowUp') {
			e.preventDefault(); this.open();
			if (!vis.length) return;
			this.active = (this.active + (k === 'ArrowDown' ? 1 : -1) + vis.length) % vis.length;
			this.renderList();
		} else if (k === 'Enter') {
			if (this.isOpen() && vis[this.active]) { e.preventDefault(); this.toggle(vis[this.active].index); }
		} else if (k === 'Escape') {
			if (this.isOpen()) { e.preventDefault(); e.stopPropagation(); this.close(); }
		} else if (k === 'Backspace' && !this.search.value) {
			var sel = this.select.selectedOptions;
			if (sel.length) this.toggle(sel[sel.length - 1].index);
		} else if (k === 'Tab') { this.close(); }
	};
	MultiSelect.prototype.renderChips = function () {
		var frag = document.createDocumentFragment();
		Array.prototype.forEach.call(this.select.selectedOptions, function (o) {
			var btn = el('button', { type: 'button', class: 'slui-chip__remove', 'data-index': o.index, 'aria-label': sprintf(t('remove'), o.textContent), text: '×' });
			if (o.disabled) btn = null;
			frag.appendChild(el('span', { class: 'slui-chip' }, [el('span', { text: o.textContent }), btn]));
		});
		this.chips.innerHTML = ''; this.chips.appendChild(frag);
		var ph = this.select.getAttribute('data-placeholder') || t('placeholder');
		this.search.placeholder = this.select.selectedOptions.length ? '' : ph;
	};
	MultiSelect.prototype.renderList = function () {
		if (!this.isOpen()) return;
		var self = this, vis = this.visible(), frag = document.createDocumentFragment(), lastGroup = null;
		if (this.select.hasAttribute('data-actions')) {
			frag.appendChild(el('li', { class: 'slui-ms__actions', role: 'presentation' }, [
				el('button', { type: 'button', 'data-action': 'all', text: t('selectAll'), tabindex: '-1' }),
				el('button', { type: 'button', 'data-action': 'clear', text: t('clear'), tabindex: '-1' })
			]));
		}
		if (!vis.length) frag.appendChild(el('li', { class: 'slui-ms__empty', role: 'presentation', text: t('noOptions') }));
		vis.forEach(function (o, i) {
			var g = o.parentNode.tagName === 'OPTGROUP' ? o.parentNode : null;
			if (g && g !== lastGroup) frag.appendChild(el('li', { class: 'slui-ms__group', role: 'presentation', text: g.label }));
			lastGroup = g;
			frag.appendChild(el('li', {
				id: self.select.id + '-opt-' + o.index, role: 'option', class: 'slui-ms__option' + (i === self.active ? ' is-active' : ''),
				'data-index': o.index, 'aria-selected': o.selected ? 'true' : 'false', 'aria-disabled': o.disabled ? 'true' : null, text: o.textContent
			}));
		});
		this.list.innerHTML = ''; this.list.appendChild(frag);
		var act = vis[this.active];
		if (act) {
			var node = document.getElementById(this.select.id + '-opt-' + act.index);
			this.search.setAttribute('aria-activedescendant', node.id);
			node.scrollIntoView({ block: 'nearest' });
		} else { this.search.removeAttribute('aria-activedescendant'); }
	};
	MultiSelect.prototype.refresh = function () { this.renderChips(); this.renderList(); };

	/* ---------- Tabs + sidebar navigation ----------
	   Any element with aria-controls inside [data-slui-tabs] is a tab. A .slui-sidenav
	   (or aria-orientation="vertical") also responds to ArrowUp/ArrowDown; Left/Right
	   still work because the sidebar turns horizontal on small screens. */
	function Tabs(list) {
		var self = this;
		this.list = list;
		this.vertical = list.classList.contains('slui-sidenav') || list.getAttribute('aria-orientation') === 'vertical';
		list.setAttribute('role', 'tablist');
		if (this.vertical) list.setAttribute('aria-orientation', 'vertical');
		Array.prototype.forEach.call(list.children, function (c) { if (!c.hasAttribute('aria-controls')) c.setAttribute('role', 'presentation'); });
		this.tabs().forEach(function (tab) {
			tab.setAttribute('role', 'tab');
			if (!tab.id) tab.id = id('slui-tab');
			var panel = document.getElementById(tab.getAttribute('aria-controls'));
			if (panel) { panel.setAttribute('role', 'tabpanel'); panel.tabIndex = -1; panel.setAttribute('aria-labelledby', tab.id); }
		});
		list.addEventListener('click', function (e) { var tab = e.target.closest('[role="tab"]'); if (tab) { e.preventDefault(); self.select(tab); } });
		list.addEventListener('keydown', function (e) { self.onKey(e); });
		var initial = this.tabs().filter(function (x) { return x.getAttribute('aria-selected') === 'true'; })[0] || this.tabs()[0];
		var hash = list.hasAttribute('data-slui-hash') && window.location.hash.slice(1);
		if (hash) { var fromHash = this.tabs().filter(function (x) { return x.getAttribute('aria-controls') === hash; })[0]; if (fromHash) initial = fromHash; }
		if (initial) { this.select(initial, true); this.syncReferer(initial); }
		if (list.hasAttribute('data-slui-hash')) {
			window.addEventListener('hashchange', function () {
				var h = window.location.hash.slice(1), tab = self.tabs().filter(function (x) { return x.getAttribute('aria-controls') === h; })[0];
				if (tab && tab !== self.current) self.select(tab, true);
			});
		}
	}
	Tabs.prototype.tabs = function () { return Array.prototype.slice.call(this.list.querySelectorAll('[aria-controls]')); };
	Tabs.prototype.select = function (tab, silent) {
		var panelOn = null;
		this.tabs().forEach(function (x) {
			var on = x === tab, panel = document.getElementById(x.getAttribute('aria-controls'));
			x.setAttribute('aria-selected', on ? 'true' : 'false'); x.tabIndex = on ? 0 : -1;
			if (panel) { panel.hidden = !on; if (on) panelOn = panel; }
		});
		this.current = tab;
		this.reveal();
		if (silent) return;
		if (this.list.hasAttribute('data-slui-hash') && window.history.replaceState) {
			window.history.replaceState(null, '', '#' + tab.getAttribute('aria-controls'));
		}
		this.syncReferer(tab);
		// Sidebar sections replace the whole content column: bring its top into view.
		if (this.vertical && panelOn && panelOn.getBoundingClientRect().top < 0) panelOn.scrollIntoView({ block: 'start' });
		tab.dispatchEvent(new CustomEvent('slui:tab', { bubbles: true, detail: { panel: tab.getAttribute('aria-controls') } }));
	};
	/* Settings API: options.php redirects back to _wp_http_referer after saving. Putting the
	   active section in its hash brings the user back to the section they saved. */
	Tabs.prototype.syncReferer = function (tab) {
		if (!this.list.hasAttribute('data-slui-hash') || !tab) return;
		var hash = '#' + tab.getAttribute('aria-controls');
		each(document, 'input[name="_wp_http_referer"]', function (input) { input.value = input.value.split('#')[0] + hash; });
	};
	/* Horizontal (mobile) sidebar or overflowing tabs: keep the active item visible. */
	Tabs.prototype.reveal = function () {
		var l = this.list, tab = this.current;
		if (!tab || l.scrollWidth <= l.clientWidth) return;
		var r = tab.getBoundingClientRect(), lr = l.getBoundingClientRect();
		if (r.left < lr.left || r.right > lr.right) l.scrollLeft += (r.left + r.width / 2) - (lr.left + lr.width / 2);
	};
	Tabs.prototype.onKey = function (e) {
		var tabs = this.tabs(), i = tabs.indexOf(document.activeElement), rtl = isRTL(this.list), n = tabs.length, next = null;
		if (i < 0) return;
		// In RTL the visual "next" tab is to the LEFT, so ArrowLeft moves forward.
		if (e.key === 'ArrowRight') next = tabs[(i + (rtl ? -1 : 1) + n) % n];
		else if (e.key === 'ArrowLeft') next = tabs[(i + (rtl ? 1 : -1) + n) % n];
		else if (this.vertical && e.key === 'ArrowDown') next = tabs[(i + 1) % n];
		else if (this.vertical && e.key === 'ArrowUp') next = tabs[(i - 1 + n) % n];
		else if (e.key === 'Home') next = tabs[0];
		else if (e.key === 'End') next = tabs[n - 1];
		if (next) { e.preventDefault(); next.focus(); this.select(next); }
	};

	/* ---------- Toasts ---------- */
	var ICONS = {
		success: '<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
		error: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>',
		info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>'
	};
	function icon(name) {
		var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'slui-icon'); s.setAttribute('aria-hidden', 'true');
		s.innerHTML = ICONS[name] || ICONS.info;
		return s;
	}
	SLUI.toast = function (message, opts) {
		opts = opts || {};
		var type = opts.type || 'success';
		var root = opts.root || document.querySelector('.slui');
		if (!root) return null;
		var box = root.querySelector(':scope > .slui-toasts');
		if (!box) { box = el('div', { class: 'slui-toasts', role: 'status', 'aria-live': 'polite' }); root.appendChild(box); }
		var toast = el('div', { class: 'slui-toast slui-toast--' + type }, [icon(type), el('span', { text: message })]);
		box.appendChild(toast);
		setTimeout(function () {
			toast.classList.add('is-leaving');
			setTimeout(function () { toast.remove(); }, 220);
		}, opts.timeout || 3500);
		return toast;
	};

	/* ---------- Unsaved-changes bar ---------- */
	function DirtyForm(form) {
		var self = this;
		this.form = form;
		this.bar = form.querySelector('.slui-savebar');
		this.dirty = false;
		function mark(e) {
			if (e.target.closest('[data-slui-ignore-dirty]')) return;
			self.set(true);
		}
		form.addEventListener('input', mark);
		form.addEventListener('change', mark);
		form.addEventListener('reset', function () {
			self.set(false);
			// Let the browser reset values first, then resync enhanced controls.
			setTimeout(function () { each(form, 'select.slui-multiselect', function (s) { s.dispatchEvent(new Event('slui:sync')); }); });
		});
		form.addEventListener('submit', function () { self.dirty = false; });
		window.addEventListener('beforeunload', function (e) {
			if (self.dirty && form.getAttribute('data-slui-dirty') !== 'nowarn') { e.preventDefault(); e.returnValue = ''; }
		});
	}
	DirtyForm.prototype.set = function (on) {
		this.dirty = on;
		if (this.bar) this.bar.hidden = !on;
	};

	/* ---------- Light / dark toggle ---------- */
	var SCHEME_KEY = 'slui-scheme';
	function applyScheme(root, scheme) {
		root.setAttribute('data-scheme', scheme);
		each(root, '[data-slui-scheme-toggle]', function (b) { b.setAttribute('aria-pressed', scheme === 'dark' ? 'true' : 'false'); });
	}
	function initScheme(root) {
		var stored = null;
		try { stored = window.localStorage.getItem(SCHEME_KEY); } catch (e) { /* storage blocked */ }
		var initial = stored || root.getAttribute('data-scheme') || 'light';
		if (initial === 'auto') initial = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
		applyScheme(root, initial);
	}

	/* ---------- Table: search / filter / sort / paginate / bulk select ---------- */
	function Table(root) {
		var self = this;
		this.root = root;
		this.table = root.querySelector('table');
		this.tbody = this.table.tBodies[0];
		this.page = 1;
		this.sizes = (root.getAttribute('data-page-sizes') || '10,25,50').split(',').map(Number);
		this.size = parseInt(root.getAttribute('data-page-size') || this.sizes[0], 10);
		this.sort = null;
		this.searchInput = root.querySelector('[data-slui-search]');
		this.filters = Array.prototype.slice.call(root.querySelectorAll('[data-slui-filter]'));
		this.pager = root.querySelector('[data-slui-pagination]');
		this.checkAll = root.querySelector('[data-slui-check-all]');
		this.bulkbar = root.querySelector('[data-slui-bulkbar]');

		Array.prototype.forEach.call(this.table.tHead.rows[0].cells, function (th, col) {
			if (!th.hasAttribute('data-sort')) return;
			if (!th.querySelector('.slui-sort')) {
				var b = el('button', { type: 'button', class: 'slui-sort' });
				while (th.firstChild) b.appendChild(th.firstChild);
				th.appendChild(b);
			}
			th.setAttribute('aria-sort', 'none');
			th.querySelector('.slui-sort').addEventListener('click', function () {
				var dir = self.sort && self.sort.col === col && self.sort.dir === 'ascending' ? 'descending' : 'ascending';
				self.sort = { col: col, dir: dir, type: th.getAttribute('data-sort') };
				Array.prototype.forEach.call(self.table.tHead.rows[0].cells, function (c) { if (c.hasAttribute('data-sort')) c.setAttribute('aria-sort', 'none'); });
				th.setAttribute('aria-sort', dir);
				self.render();
			});
		});
		if (this.searchInput) {
			var timer;
			this.searchInput.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { self.page = 1; self.render(); }, 150); });
		}
		this.filters.forEach(function (f) { f.addEventListener('change', function () { self.page = 1; self.render(); }); });
		if (this.checkAll) this.checkAll.addEventListener('change', function () {
			self.visibleRows.forEach(function (r) { var c = r.querySelector('[data-slui-check]'); if (c) c.checked = self.checkAll.checked; });
			self.updateSelection();
		});
		this.tbody.addEventListener('change', function (e) { if (e.target.matches('[data-slui-check]')) self.updateSelection(); });
		if (this.pager) this.pager.addEventListener('click', function (e) {
			var b = e.target.closest('[data-page]');
			if (b && !b.disabled) { self.page = parseInt(b.getAttribute('data-page'), 10); self.render(); self.focusPager(); }
		});
		if (this.pager) this.pager.addEventListener('change', function (e) {
			if (e.target.matches('[data-slui-pagesize]')) { self.size = parseInt(e.target.value, 10); self.page = 1; self.render(); }
		});
		this.refresh();
	}
	Table.prototype.refresh = function () {
		this.rows = Array.prototype.slice.call(this.tbody.rows).filter(function (r) { return !r.classList.contains('slui-table__empty'); });
		this.render();
	};
	Table.prototype.cellValue = function (row, col) {
		var c = row.cells[col]; if (!c) return '';
		return c.hasAttribute('data-value') ? c.getAttribute('data-value') : c.textContent;
	};
	Table.prototype.filterValues = function (f) {
		if (f.tagName === 'SELECT') return Array.prototype.map.call(f.selectedOptions, function (o) { return o.value; }).filter(Boolean);
		return f.value ? [f.value] : [];
	};
	Table.prototype.render = function () {
		var self = this, q = this.searchInput ? normalize(this.searchInput.value) : '';
		var active = this.filters.map(function (f) { return { key: f.getAttribute('data-slui-filter'), values: self.filterValues(f) }; })
			.filter(function (f) { return f.values.length; });
		var rows = this.rows.filter(function (r) {
			if (q && normalize(r.textContent).indexOf(q) === -1) return false;
			return active.every(function (f) {
				var v = (r.getAttribute('data-' + f.key) || '').split(/\s+/);
				return f.values.some(function (x) { return v.indexOf(x) > -1; });
			});
		});
		if (this.sort) {
			var s = this.sort, coll = new Intl.Collator(lang(), { numeric: true, sensitivity: 'base' });
			rows.sort(function (a, b) {
				var x = self.cellValue(a, s.col), y = self.cellValue(b, s.col), r;
				r = s.type === 'number' ? parseFloat(normalize(x)) - parseFloat(normalize(y)) : coll.compare(x.trim(), y.trim());
				return s.dir === 'ascending' ? r : -r;
			});
			rows.forEach(function (r) { self.tbody.appendChild(r); });
		}
		var total = rows.length, pages = Math.max(1, Math.ceil(total / this.size));
		this.page = Math.min(Math.max(1, this.page), pages);
		var start = (this.page - 1) * this.size, end = Math.min(start + this.size, total);
		this.visibleRows = rows.slice(start, end);
		this.rows.forEach(function (r) { r.hidden = self.visibleRows.indexOf(r) === -1; });

		var empty = this.tbody.querySelector('.slui-table__empty');
		if (!total) {
			if (!empty) {
				empty = el('tr', { class: 'slui-table__empty' }, [el('td', { colspan: this.table.tHead.rows[0].cells.length })]);
				this.tbody.appendChild(empty);
			}
			empty.cells[0].textContent = this.root.getAttribute('data-empty') || t('noResults');
			empty.hidden = false;
		} else if (empty) { empty.hidden = true; }

		this.renderPager(total, start, end, pages);
		this.updateSelection();
	};
	Table.prototype.renderPager = function (total, start, end, pages) {
		if (!this.pager) return;
		var self = this, p = this.page, nav = el('nav', { 'aria-label': t('pagination') }), ul = el('ul', { class: 'slui-pages' });
		function btn(page, label, content, opts) {
			opts = opts || {};
			var b = el('button', { type: 'button', class: 'slui-page', 'data-page': page, 'aria-label': label, 'aria-current': opts.current ? 'page' : null });
			if (opts.disabled) b.disabled = true;
			if (typeof content === 'string') b.textContent = content; else b.appendChild(content);
			ul.appendChild(el('li', {}, [b]));
		}
		btn(p - 1, t('previous'), chevron('slui-flip prev'), { disabled: p <= 1 });
		pageList(p, pages).forEach(function (n) {
			if (n === '…') ul.appendChild(el('li', {}, [el('span', { class: 'slui-page slui-page--gap', 'aria-hidden': 'true', text: '…' })]));
			else btn(n, sprintf(t('page'), num(n)), num(n), { current: n === p });
		});
		btn(p + 1, t('next'), chevron('slui-flip next'), { disabled: p >= pages });
		nav.appendChild(ul);

		var sizeId = id('slui-pagesize');
		var sel = el('select', { class: 'slui-select', id: sizeId, 'data-slui-pagesize': '' });
		this.sizes.forEach(function (n) { var o = el('option', { value: n, text: num(n) }); if (n === self.size) o.selected = true; sel.appendChild(o); });

		this.pager.className = 'slui-pagination';
		this.pager.innerHTML = '';
		this.pager.appendChild(el('span', { class: 'slui-pagination__info', 'aria-live': 'polite',
			text: total ? sprintf(t('showing'), num(start + 1), num(end), num(total)) : t('showingNone') }));
		this.pager.appendChild(el('span', { class: 'slui-pagination__size' }, [el('label', { for: sizeId, text: t('perPage') }), sel]));
		this.pager.appendChild(nav);
	};
	Table.prototype.focusPager = function () { var c = this.pager.querySelector('[aria-current="page"]'); if (c) c.focus(); };
	Table.prototype.updateSelection = function () {
		var checked = this.rows.filter(function (r) { var c = r.querySelector('[data-slui-check]'); r.classList.toggle('is-selected', !!(c && c.checked)); return c && c.checked; });
		if (this.checkAll) {
			var vis = this.visibleRows.filter(function (r) { return r.querySelector('[data-slui-check]'); });
			var on = vis.filter(function (r) { return r.querySelector('[data-slui-check]').checked; }).length;
			this.checkAll.checked = vis.length > 0 && on === vis.length;
			this.checkAll.indeterminate = on > 0 && on < vis.length;
		}
		if (this.bulkbar) {
			this.bulkbar.hidden = !checked.length;
			var count = this.bulkbar.querySelector('[data-slui-selected-count]');
			if (count) count.textContent = sprintf(t('selected'), num(checked.length));
		}
		this.root.dispatchEvent(new CustomEvent('slui:selection', { detail: { rows: checked } }));
	};
	Table.prototype.selectedRows = function () { return this.rows.filter(function (r) { var c = r.querySelector('[data-slui-check]'); return c && c.checked; }); };

	/* Page numbers with gaps: 1 … 4 5 6 … 12 */
	function pageList(p, total) {
		if (total <= 7) return Array.from({ length: total }, function (_, i) { return i + 1; });
		var out = [1], from = Math.max(2, p - 1), to = Math.min(total - 1, p + 1);
		if (p <= 3) { from = 2; to = 4; }
		if (p >= total - 2) { from = total - 3; to = total - 1; }
		if (from > 2) out.push('…');
		for (var i = from; i <= to; i++) out.push(i);
		if (to < total - 1) out.push('…');
		out.push(total);
		return out;
	}

	/* ---------- Global (delegated) behaviors: notices + modals ---------- */
	var delegated = false;
	function bindGlobal() {
		if (delegated) return; delegated = true;
		document.addEventListener('click', function (e) {
			var close = e.target.closest('.slui-notice__close');
			if (close) { close.closest('.slui-notice').hidden = true; return; }
			var opener = e.target.closest('[data-slui-open]');
			if (opener) {
				var d = document.getElementById(opener.getAttribute('data-slui-open'));
				if (d && d.showModal) { d._sluiOpener = opener; d.showModal(); }
				return;
			}
			var schemeBtn = e.target.closest('[data-slui-scheme-toggle]');
			if (schemeBtn) {
				var r = schemeBtn.closest('.slui'), next = r.getAttribute('data-scheme') === 'dark' ? 'light' : 'dark';
				applyScheme(r, next);
				try { window.localStorage.setItem(SCHEME_KEY, next); } catch (err) { /* storage blocked */ }
				return;
			}
			var closer = e.target.closest('[data-slui-close]');
			if (closer) { var dlg = closer.closest('dialog'); if (dlg) dlg.close(closer.getAttribute('data-slui-close') || ''); }
		});
		document.addEventListener('close', function (e) {
			if (e.target.tagName === 'DIALOG' && e.target._sluiOpener) e.target._sluiOpener.focus();
		}, true);
	}

	/* ---------- init ---------- */
	function each(root, sel, fn) { Array.prototype.forEach.call(root.querySelectorAll(sel), fn); }
	SLUI.init = function (root) {
		root = root || document;
		SLUI.l10n = Object.assign({}, defaults, window.sluiL10n || {});
		bindGlobal();
		each(root, 'select[multiple].slui-multiselect', function (s) { s._slui ? s._slui.refresh() : (s._slui = new MultiSelect(s)); });
		each(root, '[data-slui-tabs]', function (n) { n._slui ? n._slui.reveal() : (n._slui = new Tabs(n)); });
		each(root, '[data-slui-table]', function (n) { n._slui ? n._slui.refresh() : (n._slui = new Table(n)); });
		each(root, 'form[data-slui-dirty]', function (f) { if (!f._sluiDirty) f._sluiDirty = new DirtyForm(f); });
		each(document, '.slui', function (r) { if (!r._sluiScheme && r.querySelector('[data-slui-scheme-toggle]')) { r._sluiScheme = true; initScheme(r); } });
		each(root, '[data-slui-toast]', function (n) {
			SLUI.toast(n.textContent.trim(), { type: n.getAttribute('data-slui-toast') || 'success', root: n.closest('.slui') });
			n.remove();
		});
		return SLUI;
	};
	SLUI.sprintf = sprintf;
	SLUI.formatNumber = num;
	SLUI.normalize = normalize;
	window.SLUI = SLUI;

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { SLUI.init(); });
	else SLUI.init();
})(window, document);
