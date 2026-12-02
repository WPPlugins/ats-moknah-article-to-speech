/**
 * ATS Moknah: Player Design page (1.5.0 look).
 *
 * Adds friendlier controls on top of the page's own form fields, which stay in place
 * (hidden) with their ids, values and events, so the page script keeps working:
 * - preset cards with a small colour preview instead of the preset drop-down;
 * - switches for Show/Hide and On/Off drop-downs;
 * - segmented buttons for short choices (theme, pin, speed…);
 * - a hex field next to each colour swatch.
 * When the page script sets a value (loading a preset), the new controls follow.
 */
(function () {
	'use strict';

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }

	function init() {

	var cfg = window.atsMoknahPlayerDesign || {};
	var T = cfg.i18n || {};
	var panel = document.getElementById('ats-design-controls-panel');
	if (!panel) return;

	var SWITCHES = [
		'ats-show-pin', 'ats-show-follow', 'ats-show-theme', 'ats-show-speed', 'ats-visualizer-enabled',
		'ats-show-car-mode-toggle', 'ats-show-floating-stop', 'ats-default-follow', 'ats-bg-image-enabled',
		'ats-car-mode-autoplay-default', 'ats-car-mode-show-prev-next', 'ats-car-mode-show-speed',
		'ats-car-mode-show-autoplay', 'ats-car-mode-show-off', 'ats-hl-bold'
	];
	var SEGMENTS = ['ats-default-theme', 'ats-default-pin', 'ats-bg-image-use-same', 'ats-hl-speed', 'ats-hl-text-mode'];
	var HEX = /^#[0-9a-f]{6}$/i;

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
		});
	}
	function fire(el) {
		el.dispatchEvent(new Event('input', {bubbles: true}));
		el.dispatchEvent(new Event('change', {bubbles: true}));
	}
	/** Call onSet whenever code assigns el.value (the page script does this when it loads a preset). */
	function watchValue(el, onSet) {
		var proto = Object.getPrototypeOf(el);
		var desc;
		while (proto && !(desc = Object.getOwnPropertyDescriptor(proto, 'value'))) proto = Object.getPrototypeOf(proto);
		if (!desc || !desc.set) return;
		Object.defineProperty(el, 'value', {
			configurable: true,
			get: function () { return desc.get.call(this); },
			set: function (v) { desc.set.call(this, v); onSet(); }
		});
		el.addEventListener('change', onSet);
		el.addEventListener('input', onSet);
	}
	function labelText(el) {
		var label = el.closest('label');
		if (!label) return '';
		var text = '';
		label.childNodes.forEach(function (n) { if (n.nodeType === 3) text += n.textContent; });
		return text.trim();
	}

	/* Switches -------------------------------------------------------------------- */
	SWITCHES.forEach(function (id) {
		var select = document.getElementById(id);
		var label = select && select.closest('label');
		if (!label) return;
		var onValue = '1';
		var box = document.createElement('span');
		box.className = 'ats-pd-switch';
		box.innerHTML = '<input type="checkbox" role="switch" class="ats-pd-switch__input"><span class="ats-pd-switch__track" aria-hidden="true"></span>';
		var input = box.firstChild;
		// Before the select, so the label's click goes to the switch.
		label.insertBefore(box, select);
		label.classList.add('ats-pd-switch-field');
		select.classList.add('ats-pd-native');
		select.tabIndex = -1;
		select.setAttribute('aria-hidden', 'true');
		function sync() { input.checked = select.value === onValue; label.classList.toggle('is-on', input.checked); }
		input.addEventListener('change', function () {
			select.value = input.checked ? onValue : '0';
			fire(select);
		});
		watchValue(select, sync);
		sync();
	});

	/* Segmented buttons ------------------------------------------------------------ */
	SEGMENTS.forEach(function (id) {
		var select = document.getElementById(id);
		var label = select && select.closest('label');
		if (!label) return;
		var group = document.createElement('span');
		group.className = 'ats-pd-seg';
		group.setAttribute('role', 'radiogroup');
		group.setAttribute('aria-label', labelText(select));
		Array.prototype.forEach.call(select.options, function (opt) {
			var b = document.createElement('button');
			b.type = 'button';
			b.setAttribute('role', 'radio');
			b.dataset.value = opt.value;
			b.textContent = opt.textContent;
			group.appendChild(b);
		});
		label.insertBefore(group, select);
		label.classList.add('ats-pd-seg-field');
		select.classList.add('ats-pd-native');
		select.tabIndex = -1;
		select.setAttribute('aria-hidden', 'true');
		var buttons = group.querySelectorAll('button');
		function sync() {
			buttons.forEach(function (b) {
				var on = b.dataset.value === select.value;
				b.setAttribute('aria-checked', on ? 'true' : 'false');
				b.tabIndex = on ? 0 : -1;
			});
		}
		group.addEventListener('click', function (e) {
			// The buttons sit inside a <label>: keep the click from reaching the hidden select.
			e.preventDefault();
			var b = e.target.closest('button');
			if (!b || b.dataset.value === select.value) return;
			select.value = b.dataset.value;
			fire(select);
			b.focus();
		});
		group.addEventListener('keydown', function (e) {
			var dir = {ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1}[e.key];
			if (!dir) return;
			e.preventDefault();
			if (document.dir === 'rtl' && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) dir = -dir;
			var list = Array.prototype.slice.call(buttons);
			var i = list.findIndex(function (b) { return b.getAttribute('aria-checked') === 'true'; });
			var next = list[(i + dir + list.length) % list.length];
			next.click();
		});
		watchValue(select, sync);
		sync();
	});

	/* Colour fields: swatch + hex ------------------------------------------------------ */
	panel.querySelectorAll('input[type="color"]').forEach(function (color) {
		var label = color.closest('label');
		if (!label) return;
		label.classList.add('ats-pd-color-field');
		var wrap = document.createElement('span');
		wrap.className = 'ats-pd-color';
		color.parentNode.insertBefore(wrap, color);
		wrap.appendChild(color);
		var hex = document.createElement('input');
		hex.type = 'text';
		hex.className = 'ats-pd-hex';
		hex.dir = 'ltr';
		hex.maxLength = 7;
		hex.spellcheck = false;
		hex.autocomplete = 'off';
		hex.setAttribute('aria-label', labelText(color) + ' (HEX)');
		wrap.appendChild(hex);
		function sync() { if (document.activeElement !== hex) hex.value = color.value.toUpperCase(); }
		hex.addEventListener('input', function () {
			var v = hex.value.trim();
			if (v.charAt(0) !== '#') v = '#' + v;
			if (HEX.test(v)) { color.value = v.toLowerCase(); fire(color); }
		});
		hex.addEventListener('blur', function () { hex.value = color.value.toUpperCase(); });
		hex.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); hex.blur(); } });
		watchValue(color, sync);
		sync();
	});

	/* Preset cards ------------------------------------------------------------------- */
	var list = document.getElementById('ats-preset-list');
	var gallery = document.getElementById('ats-pd-gallery');
	var api = window.atsMoknahDesign;
	function color(v, fallback) { return HEX.test(v || '') || /^#[0-9a-f]{3}$/i.test(v || '') ? v : fallback; }
	function art(p) {
		p = p || {};
		var style = '--d-bg:' + color(p.darkBg, '#111') + ';--d-ac:' + color(p.darkAccent, '#ea8606') + ';--d-tx:' + color(p.darkText, '#fff')
			+ ';--l-bg:' + color(p.lightBg, '#fff') + ';--l-ac:' + color(p.lightAccent, '#ea8606') + ';--l-tx:' + color(p.lightText, '#111');
		var half = '<span class="ats-pd-mini__play"></span><span class="ats-pd-mini__lines"><i></i><i></i></span>';
		return '<span class="ats-pd-mini" style="' + esc(style) + '" aria-hidden="true">'
			+ '<span class="ats-pd-mini__half is-dark">' + half + '</span>'
			+ '<span class="ats-pd-mini__half is-light">' + half + '</span></span>';
	}
	function card(name, presets, published) {
		var sel = name === list.value;
		var label = api ? api.label(name) : name;
		return '<button type="button" class="ats-pd-card' + (sel ? ' is-selected' : '') + '" data-name="' + esc(name) + '" aria-pressed="' + (sel ? 'true' : 'false') + '">'
			+ art(presets[name])
			+ '<span class="ats-pd-card__foot"><span class="ats-pd-card__name"><bdi>' + esc(label) + '</bdi></span>'
			+ (name === published ? '<span class="ats-pd-card__tag">' + esc(T.published || 'Published') + '</span>' : '') + '</span>'
			+ '</button>';
	}
	function renderGallery() {
		if (!list || !gallery || !api) return;
		var presets = api.getPresets();
		var published = api.published();
		var builtIn = [], mine = [];
		Array.prototype.forEach.call(list.options, function (o) {
			if (!o.value || !presets[o.value]) return;
			(api.isBuiltIn(o.value) ? builtIn : mine).push(o.value);
		});
		var html = '';
		if (mine.length) {
			html += '<h4>' + esc(T.mine || 'Your presets') + '</h4><div class="ats-pd-cards">' + mine.map(function (n) { return card(n, presets, published); }).join('') + '</div>';
		}
		html += '<h4>' + esc(T.builtIn || 'Built-in presets') + '</h4><div class="ats-pd-cards">' + builtIn.map(function (n) { return card(n, presets, published); }).join('') + '</div>';
		gallery.innerHTML = html;
		gallery.hidden = false;
		panel.classList.add('ats-pd-has-gallery');

		var chip = document.getElementById('ats-pd-published-chip');
		var chipName = document.getElementById('ats-pd-published-name');
		if (chip && chipName) {
			chip.hidden = !published;
			chipName.textContent = published ? api.label(published) : '';
		}
	}
	if (gallery && list) {
		gallery.addEventListener('click', function (e) {
			var b = e.target.closest('.ats-pd-card');
			if (!b) return;
			if (list.value !== b.dataset.name) {
				list.value = b.dataset.name;
				list.dispatchEvent(new Event('change', {bubbles: true}));
			}
			renderGallery();
			var again = gallery.querySelector('.ats-pd-card[data-name="' + (window.CSS && CSS.escape ? CSS.escape(b.dataset.name) : b.dataset.name) + '"]');
			if (again) again.focus();
		});
		document.addEventListener('ats-design-presets-changed', renderGallery);
		list.addEventListener('change', renderGallery);
		renderGallery();
	}
	}
})();
