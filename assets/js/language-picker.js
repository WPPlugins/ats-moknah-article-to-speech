/**
 * ATS Moknah: article language picker.
 *
 * Replaces the long <select data-ats-language-picker> of every ISO language with a button
 * that opens a searchable list: suggested languages first (the ones this site uses, the
 * site's language), then languages with Moknah voices, then the rest. The <select> stays
 * in the form (hidden) with its name, value and change event, so admin.js keeps working.
 */
(function ($) {
	'use strict';

	var cfg = window.atsMoknahLanguagePicker || {};
	var T = cfg.i18n || {};
	var LANGS = Array.isArray(cfg.languages) ? cfg.languages : [];
	if (!LANGS.length) return;

	var BY_CODE = {};
	LANGS.forEach(function (l) {
		l.hay = [l.code, l.label, l.native].join(' ').toLowerCase();
		BY_CODE[l.code] = l;
	});
	var SUGGESTED = (Array.isArray(cfg.suggested) ? cfg.suggested : []).filter(function (c) { return BY_CODE[c]; });

	var ICON_CHECK = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 12-12-1.4-1.4z"/></svg>';
	var ICON_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18.3 5.7 12 12l6.3 6.3-1.4 1.4L10.6 13.4 4.3 19.7l-1.4-1.4L9.2 12 2.9 5.7l1.4-1.4 6.3 6.3 6.3-6.3z" transform="translate(1 0)"/></svg>';
	var ICON_SEARCH = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M10 3a7 7 0 0 1 5.6 11.2l5.1 5.1-1.4 1.4-5.1-5.1A7 7 0 1 1 10 3zm0 2a5 5 0 1 0 0 10 5 5 0 0 0 0-10z"/></svg>';
	var uiLang = document.documentElement.lang || undefined;

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
		});
	}
	function num(n) {
		try { return n.toLocaleString(uiLang); } catch (e) { return String(n); }
	}
	function voicesText(n) {
		return (T.voices || 'Voices: %s').replace('%s', num(n));
	}
	/** The same line as HTML, each part isolated so "العربية · 88 voices" keeps its order in any direction. */
	function subHtml(l) {
		var parts = [];
		if (l.native) parts.push('<bdi>' + esc(l.native) + '</bdi>');
		if (l.voices) parts.push('<bdi>' + esc(l.voicesText || voicesText(l.voices)) + '</bdi>');
		return parts.join(' · ');
	}
	function subLine(l) {
		var parts = [];
		if (l.native) parts.push(l.native);
		if (l.voices) parts.push(l.voicesText || voicesText(l.voices));
		return parts.join(' · ');
	}

	var dlg, els = {}, active = null;

	function buildDialog() {
		dlg = document.createElement('dialog');
		dlg.className = 'ats-vpk ats-lpk';
		dlg.setAttribute('aria-labelledby', 'ats-lpk-title');
		dlg.innerHTML =
			'<div class="ats-vpk__box">' +
			'<div class="ats-vpk__head">' +
			'<h2 id="ats-lpk-title">' + esc(T.title || 'Article language') + '</h2>' +
			'<button type="button" class="ats-vpk__close" aria-label="' + esc(T.close || 'Close') + '">' + ICON_CLOSE + '</button>' +
			'</div>' +
			'<div class="ats-vpk__tools">' +
			'<label class="ats-vpk__search">' + ICON_SEARCH +
			'<input type="search" autocomplete="off" spellcheck="false" placeholder="' + esc(T.search || 'Search languages') + '" aria-label="' + esc(T.search || 'Search languages') + '"></label>' +
			'</div>' +
			'<div class="ats-vpk__list ats-lpk__list"></div>' +
			'<p class="ats-vpk__none" hidden>' + esc(T.none || 'No language matches your search.') + '</p>' +
			'</div>';
		document.body.appendChild(dlg);
		els.search = dlg.querySelector('input[type="search"]');
		els.list = dlg.querySelector('.ats-lpk__list');
		els.none = dlg.querySelector('.ats-vpk__none');

		var timer;
		els.search.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(render, 60);
		});
		els.search.addEventListener('keydown', function (e) {
			var picks = els.list.querySelectorAll('.ats-lpk__pick');
			if (e.key === 'ArrowDown' && picks.length) { e.preventDefault(); picks[0].focus(); }
			// Enter picks the first match: type "ara" + Enter.
			if (e.key === 'Enter') { e.preventDefault(); if (picks.length && els.search.value.trim()) picks[0].click(); }
		});
		dlg.querySelector('.ats-vpk__close').addEventListener('click', close);
		dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
		dlg.addEventListener('close', function () { if (active) active.trigger.focus(); });
		els.list.addEventListener('click', function (e) {
			var pick = e.target.closest('.ats-lpk__pick');
			if (pick) choose(pick.dataset.code);
		});
		els.list.addEventListener('keydown', function (e) {
			if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
			var picks = Array.prototype.slice.call(els.list.querySelectorAll('.ats-lpk__pick'));
			var i = picks.indexOf(document.activeElement);
			if (i === -1) return;
			e.preventDefault();
			if (e.key === 'ArrowUp' && i === 0) { els.search.focus(); return; }
			picks[Math.max(0, Math.min(picks.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))].focus();
		});
	}

	function row(l, current) {
		var sel = l.code === current;
		return '<button type="button" class="ats-lpk__pick' + (sel ? ' is-selected' : '') + '" data-code="' + esc(l.code) + '"' + (sel ? ' aria-current="true"' : '') + '>' +
			'<span class="ats-lpk__code" aria-hidden="true">' + esc(l.code.toUpperCase()) + '</span>' +
			'<span class="ats-lpk__text"><span class="ats-lpk__name">' + esc(l.label) + '</span>' +
			(subLine(l) ? '<span class="ats-lpk__sub">' + subHtml(l) + '</span>' : '') + '</span>' +
			(l.tashkeel ? '<span class="ats-lpk__chip">' + esc(T.tashkeel || 'Tashkeel') + '</span>' : '') +
			(sel ? '<span class="ats-vpk__check" title="' + esc(T.selected || 'Selected') + '">' + ICON_CHECK + '<span class="screen-reader-text">' + esc(T.selected || 'Selected') + '</span></span>' : '') +
			'</button>';
	}

	function section(title, list, current) {
		if (!list.length) return '';
		return '<section class="ats-lpk__section"><h3>' + esc(title) + '</h3><div class="ats-lpk__rows">' +
			list.map(function (l) { return row(l, current); }).join('') + '</div></section>';
	}

	function render() {
		var current = active ? active.select.value : '';
		var words = els.search.value.toLowerCase().split(/\s+/).filter(Boolean);
		var hits = LANGS.filter(function (l) {
			for (var i = 0; i < words.length; i++) if (l.hay.indexOf(words[i]) === -1) return false;
			return true;
		});
		var html;
		if (words.length) {
			// Searching: one list, languages with voices first.
			hits.sort(function (a, b) { return (b.voices ? 1 : 0) - (a.voices ? 1 : 0); });
			html = section(T.title || 'Article language', hits, current);
		} else {
			var shown = {};
			var suggested = SUGGESTED.map(function (c) { shown[c] = true; return BY_CODE[c]; });
			if (current && BY_CODE[current] && !shown[current]) { suggested.unshift(BY_CODE[current]); shown[current] = true; }
			var withVoices = hits.filter(function (l) { return l.voices && !shown[l.code]; });
			var other = hits.filter(function (l) { return !l.voices && !shown[l.code]; });
			html = section(T.suggested || 'Suggested', suggested, current)
				+ section(T.withVoices || 'With Moknah voices', withVoices, current)
				+ section(T.other || 'Other languages', other, current);
		}
		els.list.innerHTML = html;
		els.none.hidden = hits.length > 0;
	}

	function open(picker) {
		if (!dlg) buildDialog();
		active = picker;
		els.search.value = '';
		render();
		if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
		els.list.scrollTop = 0;
		els.search.focus();
	}

	function close() {
		if (!dlg) return;
		if (typeof dlg.close === 'function' && dlg.open) dlg.close(); else dlg.removeAttribute('open');
	}

	function choose(code) {
		if (!active || !BY_CODE[code]) return;
		active.select.value = code;
		// jQuery handlers in admin.js (Tashkeel row, validation) listen for change.
		if ($) $(active.select).trigger('change'); else active.select.dispatchEvent(new Event('change', {bubbles: true}));
		active.paint();
		close();
	}

	function enhance(select) {
		if (select.dataset.atsLanguagePickerReady) return;
		select.dataset.atsLanguagePickerReady = '1';

		var trigger = document.createElement('button');
		trigger.type = 'button';
		trigger.className = 'ats-vpk-trigger ats-lpk-trigger';
		trigger.setAttribute('aria-haspopup', 'dialog');
		if (select.id) {
			trigger.id = select.id + '-picker';
			var label = document.querySelector('label[for="' + select.id + '"]');
			if (label) label.setAttribute('for', trigger.id);
		}
		var describedBy = select.getAttribute('aria-describedby');
		if (describedBy) trigger.setAttribute('aria-describedby', describedBy);
		select.parentNode.insertBefore(trigger, select);
		select.hidden = true;
		select.classList.add('ats-vpk-native');

		var picker = {
			select: select,
			trigger: trigger,
			paint: function () {
				var l = BY_CODE[select.value];
				trigger.disabled = select.disabled;
				// admin.js marks a missing language as invalid on the select.
				var invalid = select.classList.contains('ats-mb-invalid');
				trigger.classList.toggle('is-invalid', invalid);
				if (invalid) trigger.setAttribute('aria-invalid', 'true'); else trigger.removeAttribute('aria-invalid');
				trigger.classList.toggle('is-empty', !l);
				trigger.innerHTML =
					'<span class="ats-vpk-trigger__avatar ats-lpk__code" aria-hidden="true">' + esc(l ? l.code.toUpperCase() : '?') + '</span>' +
					'<span class="ats-vpk-trigger__text">' +
					'<span class="ats-vpk-trigger__name">' + esc(l ? l.label : (T.select || 'Select a language')) + '</span>' +
					(l && subLine(l) ? '<span class="ats-vpk-trigger__meta">' + subHtml(l) + '</span>' : '') +
					'</span>' +
					'<span class="ats-vpk-trigger__change">' + esc(T.change || 'Change') + '</span>';
				trigger.setAttribute('aria-label', (T.title || 'Article language') + ': ' + (l ? l.label : (T.select || 'Select a language')));
			},
		};
		trigger.addEventListener('click', function () { open(picker); });
		select.addEventListener('change', picker.paint);
		new MutationObserver(picker.paint).observe(select, {attributes: true, attributeFilter: ['disabled', 'class']});
		// admin.js focuses the select when the language is missing; send that to the button.
		if ($) $(select).on('focus', function () { trigger.focus(); });
		picker.paint();
	}

	function scan() {
		document.querySelectorAll('select[data-ats-language-picker]').forEach(enhance);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan); else scan();
})(window.jQuery);
