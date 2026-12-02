/**
 * ATS Moknah: voice picker.
 *
 * Replaces a long <select data-ats-voice-picker> of voices with a button that opens
 * a searchable list: filter by language, gender and style, play each sample, pick one.
 * The <select> stays in the form (hidden) and keeps its name, value and change event,
 * so saving and other scripts work as before.
 */
(function () {
	'use strict';

	var cfg = window.atsMoknahVoicePicker || {};
	var T = cfg.i18n || {};
	var VOICES = Array.isArray(cfg.voices) ? cfg.voices : [];
	if (!VOICES.length) return;

	var BY_ID = {};
	VOICES.forEach(function (v) {
		v.hay = [v.name, v.langLabel, v.accent, v.gender, v.age].concat(v.tags || []).join(' ').toLowerCase();
		BY_ID[v.id] = v;
	});

	var ICON_PLAY = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>';
	var ICON_PAUSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="6.5" y="5" width="4" height="14" rx="1.2"/><rect x="13.5" y="5" width="4" height="14" rx="1.2"/></svg>';
	var ICON_CHECK = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.6 5.6 12-12-1.4-1.4z"/></svg>';
	var ICON_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18.3 5.7 12 12l6.3 6.3-1.4 1.4L10.6 13.4 4.3 19.7l-1.4-1.4L9.2 12 2.9 5.7l1.4-1.4 6.3 6.3 6.3-6.3z" transform="translate(1 0)"/></svg>';
	var ICON_SEARCH = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M10 3a7 7 0 0 1 5.6 11.2l5.1 5.1-1.4 1.4-5.1-5.1A7 7 0 1 1 10 3zm0 2a5 5 0 1 0 0 10 5 5 0 0 0 0-10z"/></svg>';
	var ICON_STAR = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.2l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L12 17l-5.4 2.9 1.1-6.1-4.5-4.2 6.1-.8z"/></svg>';
	var CUSTOM = '__custom';
	var uiLang = document.documentElement.lang || undefined;

	// ------------------------------------------------------------ favorites (saved per user)
	var favs = {};
	(Array.isArray(cfg.favorites) ? cfg.favorites : []).forEach(function (id) { if (BY_ID[id]) favs[id] = true; });
	function favCount() { return Object.keys(favs).length; }
	var saveTimer, saveSeq = 0;
	function saveFavorites() {
		clearTimeout(saveTimer);
		saveTimer = setTimeout(function () {
			if (!cfg.ajaxUrl || !window.fetch) return;
			var seq = ++saveSeq;
			var body = new URLSearchParams({action: 'atsmoknah_favorite_voices', nonce: cfg.nonce || '', ids: Object.keys(favs).join(',')});
			fetch(cfg.ajaxUrl, {method: 'POST', credentials: 'same-origin', body: body})
				.then(function (r) { return r.json(); })
				.then(function (res) { if (seq === saveSeq) showError(!(res && res.success)); })
				.catch(function () { if (seq === saveSeq) showError(true); });
		}, 400);
	}
	function toggleFavorite(id) {
		if (favs[id]) delete favs[id]; else favs[id] = true;
		saveFavorites();
	}

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
		});
	}
	function num(n) {
		try { return n.toLocaleString(uiLang); } catch (e) { return String(n); }
	}
	function countText(n) {
		return (T.count || 'Voices: %s').replace('%s', num(n));
	}
	function langKey(v) {
		return v.lang || (v.langLabel ? 'x:' + v.langLabel : CUSTOM);
	}
	function metaLine(v) {
		var lang = v.langLabel ? v.langLabel + (v.accent ? ' (' + v.accent + ')' : '') : '';
		return [lang, v.gender, v.age].filter(Boolean).join(' · ');
	}

	// ------------------------------------------------------------ filter choices
	var languages = {}, genders = {}, tags = {};
	VOICES.forEach(function (v) {
		var k = langKey(v);
		if (!languages[k]) languages[k] = {key: k, label: k === CUSTOM ? (T.customVoices || 'Custom voices') : v.langLabel, n: 0};
		languages[k].n++;
		if (v.gender) genders[v.gender] = (genders[v.gender] || 0) + 1;
		(v.tags || []).forEach(function (t) { tags[t] = (tags[t] || 0) + 1; });
	});
	var collator = window.Intl && Intl.Collator ? new Intl.Collator(uiLang) : null;
	var cmp = function (a, b) { return collator ? collator.compare(a, b) : (a < b ? -1 : a > b ? 1 : 0); };
	var languageList = Object.keys(languages).map(function (k) { return languages[k]; })
		.sort(function (a, b) {
			if (a.key === CUSTOM) return 1;
			if (b.key === CUSTOM) return -1;
			return cmp(a.label, b.label);
		});
	var genderList = Object.keys(genders).sort(function (a, b) { return genders[b] - genders[a]; });
	var tagList = Object.keys(tags).filter(function (t) { return tags[t] > 1; })
		.sort(function (a, b) { return cmp(a, b); });

	// ------------------------------------------------------------ shared sample audio
	var audio = new Audio();
	audio.preload = 'none';
	var playingId = '';
	function setPlayIcons() {
		document.querySelectorAll('button.ats-vpk__play').forEach(function (b) {
			var on = b.dataset.id === playingId;
			b.innerHTML = on ? ICON_PAUSE : ICON_PLAY;
			b.classList.toggle('is-playing', on);
			var v = BY_ID[b.dataset.id];
			b.setAttribute('aria-label', (on ? (T.pause || 'Pause') : (T.play || 'Play')) + (v ? ': ' + v.name : ''));
		});
	}
	function stopSample() {
		audio.pause();
		playingId = '';
		setPlayIcons();
	}
	function toggleSample(id) {
		var v = BY_ID[id];
		if (!v || !v.sample) return;
		if (playingId === id) { stopSample(); return; }
		document.querySelectorAll('audio').forEach(function (a) { a.pause(); });
		audio.src = v.sample;
		playingId = id;
		setPlayIcons();
		var p = audio.play();
		if (p && p.catch) p.catch(function () { if (playingId === id) stopSample(); });
	}
	audio.addEventListener('ended', stopSample);
	audio.addEventListener('error', function () { if (playingId) stopSample(); });

	// ------------------------------------------------------------ dialog (one per page)
	var dlg, els = {}, state = {lang: '', gender: '', tag: '', q: '', fav: false}, active = null, articleLang = '', favsAtOpen = {};

	function showError(on) {
		if (!els.err) return;
		els.err.hidden = !on;
		els.err.textContent = on ? (T.favoriteFailed || 'Your favorites could not be saved.') : '';
	}

	function buildDialog() {
		dlg = document.createElement('dialog');
		dlg.className = 'ats-vpk';
		dlg.setAttribute('aria-labelledby', 'ats-vpk-title');
		var langOptions = '<option value="">' + esc(T.allLanguages || 'All languages') + ' (' + num(VOICES.length) + ')</option>';
		var genderButtons = '<button type="button" class="ats-vpk__seg is-on" data-gender="" aria-pressed="true">' + esc(T.anyGender || 'Any') + '</button>'
			+ genderList.map(function (g) {
				return '<button type="button" class="ats-vpk__seg" data-gender="' + esc(g) + '" aria-pressed="false">' + esc(g) + '</button>';
			}).join('');
		var tagOptions = '<option value="">' + esc(T.allStyles || 'All styles') + '</option>'
			+ tagList.map(function (t) { return '<option value="' + esc(t) + '">' + esc(t) + ' (' + num(tags[t]) + ')</option>'; }).join('');
		dlg.innerHTML =
			'<div class="ats-vpk__box">' +
			'<div class="ats-vpk__head">' +
			'<h2 id="ats-vpk-title">' + esc(T.choose || 'Choose a voice') + '</h2>' +
			'<button type="button" class="ats-vpk__close" aria-label="' + esc(T.close || 'Close') + '">' + ICON_CLOSE + '</button>' +
			'</div>' +
			'<div class="ats-vpk__tools">' +
			'<label class="ats-vpk__search">' + ICON_SEARCH +
			'<input type="search" autocomplete="off" spellcheck="false" placeholder="' + esc(T.search || 'Search') + '" aria-label="' + esc(T.search || 'Search') + '"></label>' +
			'<div class="ats-vpk__filters">' +
			'<button type="button" class="ats-vpk__favf" aria-pressed="false">' + ICON_STAR + '<span></span></button>' +
			'<select class="ats-vpk__lang" aria-label="' + esc(T.language || 'Language') + '">' + langOptions + '</select>' +
			(genderList.length ? '<div class="ats-vpk__segs" role="group" aria-label="' + esc(T.gender || 'Gender') + '">' + genderButtons + '</div>' : '') +
			(tagList.length ? '<select class="ats-vpk__tag" aria-label="' + esc(T.style || 'Style') + '">' + tagOptions + '</select>' : '') +
			'</div>' +
			'</div>' +
			'<div class="ats-vpk__bar"><span class="ats-vpk__count" aria-live="polite"></span>' +
			'<button type="button" class="ats-vpk__clear">' + esc(T.clear || 'Clear filters') + '</button></div>' +
			'<p class="ats-vpk__err" role="alert" hidden></p>' +
			'<ul class="ats-vpk__list"></ul>' +
			'<p class="ats-vpk__none" hidden>' + esc(T.none || 'No voice matches.') + '</p>' +
			'</div>';
		document.body.appendChild(dlg);

		els.search = dlg.querySelector('input[type="search"]');
		els.lang = dlg.querySelector('.ats-vpk__lang');
		els.tag = dlg.querySelector('.ats-vpk__tag');
		els.list = dlg.querySelector('.ats-vpk__list');
		els.count = dlg.querySelector('.ats-vpk__count');
		els.none = dlg.querySelector('.ats-vpk__none');
		els.clear = dlg.querySelector('.ats-vpk__clear');
		els.favf = dlg.querySelector('.ats-vpk__favf');
		els.err = dlg.querySelector('.ats-vpk__err');

		// Favorites filter: shows the favorites of every language (narrow down with the other filters).
		els.favf.addEventListener('click', function () {
			state.fav = !state.fav;
			if (state.fav) state.lang = '';
			syncControls();
			render();
		});

		var timer;
		els.search.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(function () { state.q = els.search.value; render(); }, 80);
		});
		els.search.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') {
				var first = els.list.querySelector('.ats-vpk__pick');
				if (first) { e.preventDefault(); first.focus(); }
			} else if (e.key === 'Enter') {
				e.preventDefault();
				var only = els.list.querySelectorAll('.ats-vpk__pick');
				if (only.length === 1) only[0].click();
			}
		});
		els.lang.addEventListener('change', function () { state.lang = els.lang.value; render(); });
		if (els.tag) els.tag.addEventListener('change', function () { state.tag = els.tag.value; render(); });
		dlg.querySelectorAll('.ats-vpk__seg').forEach(function (b) {
			b.addEventListener('click', function () { state.gender = b.dataset.gender; syncControls(); render(); });
		});
		els.clear.addEventListener('click', function () {
			state = {lang: '', gender: '', tag: '', q: '', fav: false};
			syncControls();
			render();
			els.search.focus();
		});
		dlg.querySelector('.ats-vpk__close').addEventListener('click', close);
		dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
		dlg.addEventListener('close', function () {
			stopSample();
			if (active) active.trigger.focus();
		});
		els.list.addEventListener('click', function (e) {
			var play = e.target.closest('.ats-vpk__play');
			if (play) { toggleSample(play.dataset.id); return; }
			var star = e.target.closest('.ats-vpk__star');
			if (star) {
				var id = star.dataset.id;
				toggleFavorite(id);
				render();
				// Keep the keyboard where it was (the row may be gone in the Favorites view).
				var again = els.list.querySelector('.ats-vpk__star[data-id="' + id + '"]');
				(again || els.search).focus();
				return;
			}
			var pick = e.target.closest('.ats-vpk__pick');
			if (pick) choose(pick.dataset.id);
		});
		els.list.addEventListener('keydown', function (e) {
			if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
			var picks = Array.prototype.slice.call(els.list.querySelectorAll('.ats-vpk__pick'));
			var i = picks.indexOf(document.activeElement);
			if (i === -1) return;
			e.preventDefault();
			if (e.key === 'ArrowUp' && i === 0) { els.search.focus(); return; }
			var next = picks[Math.max(0, Math.min(picks.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1)))];
			next.focus();
		});
	}

	function syncControls() {
		els.search.value = state.q;
		els.lang.value = state.lang;
		if (els.tag) els.tag.value = state.tag;
		els.favf.classList.toggle('is-on', state.fav);
		els.favf.setAttribute('aria-pressed', state.fav ? 'true' : 'false');
		dlg.querySelectorAll('.ats-vpk__seg').forEach(function (b) {
			var on = b.dataset.gender === state.gender;
			b.classList.toggle('is-on', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
	}

	/** Language list with the article's language first and marked. */
	function fillLanguages() {
		var first = els.lang.options[0];
		els.lang.innerHTML = '';
		els.lang.appendChild(first);
		var list = languageList.slice();
		if (articleLang && languages[articleLang]) {
			list = [languages[articleLang]].concat(list.filter(function (l) { return l.key !== articleLang; }));
		}
		list.forEach(function (l) {
			var o = document.createElement('option');
			o.value = l.key;
			o.textContent = l.label + ' (' + num(l.n) + ')' + (l.key === articleLang ? ' · ' + (T.articleLanguage || 'article language') : '');
			els.lang.appendChild(o);
		});
	}

	function matches(v, words) {
		if (state.fav && !favs[v.id]) return false;
		if (state.lang && langKey(v) !== state.lang) return false;
		if (state.gender && v.gender !== state.gender) return false;
		if (state.tag && (v.tags || []).indexOf(state.tag) === -1) return false;
		for (var i = 0; i < words.length; i++) if (v.hay.indexOf(words[i]) === -1) return false;
		return true;
	}

	function render() {
		var words = state.q.toLowerCase().split(/\s+/).filter(Boolean);
		var current = active ? active.select.value : '';
		var rows = VOICES.filter(function (v) { return matches(v, words); });
		// The current voice first, then favorites (as they were when the window opened,
		// so starring a voice does not make the list jump), then by name.
		rows.sort(function (a, b) {
			if (a.id === current) return -1;
			if (b.id === current) return 1;
			var fa = favsAtOpen[a.id] ? 0 : 1, fb = favsAtOpen[b.id] ? 0 : 1;
			if (fa !== fb) return fa - fb;
			return cmp(a.name, b.name);
		});
		els.list.innerHTML = rows.map(function (v) {
			var sel = v.id === current;
			var fav = !!favs[v.id];
			var starLabel = (fav ? (T.removeFavorite || 'Remove from favorites') : (T.addFavorite || 'Add to favorites')) + ': ' + v.name;
			var tagsHtml = (v.tags || []).slice(0, 3).map(function (t) { return '<span>' + esc(t) + '</span>'; }).join('');
			return '<li class="ats-vpk__item' + (sel ? ' is-selected' : '') + '">' +
				(v.sample ? '<button type="button" class="ats-vpk__play" data-id="' + esc(v.id) + '"></button>' : '<span class="ats-vpk__play is-empty" aria-hidden="true"></span>') +
				'<button type="button" class="ats-vpk__pick" data-id="' + esc(v.id) + '"' + (sel ? ' aria-current="true"' : '') + '>' +
				'<span class="ats-vpk__name">' + esc(v.name) + '</span>' +
				'<span class="ats-vpk__meta">' + esc(metaLine(v)) + '</span>' +
				(tagsHtml ? '<span class="ats-vpk__tags">' + tagsHtml + '</span>' : '') +
				'</button>' +
				'<button type="button" class="ats-vpk__star' + (fav ? ' is-on' : '') + '" data-id="' + esc(v.id) + '" aria-pressed="' + (fav ? 'true' : 'false') + '" aria-label="' + esc(starLabel) + '" title="' + esc(starLabel) + '">' + ICON_STAR + '</button>' +
				(sel ? '<span class="ats-vpk__check" title="' + esc(T.selected || 'Selected') + '">' + ICON_CHECK + '<span class="screen-reader-text">' + esc(T.selected || 'Selected') + '</span></span>' : '') +
				'</li>';
		}).join('');
		els.count.textContent = countText(rows.length);
		els.none.hidden = rows.length > 0;
		els.none.textContent = state.fav && !favCount()
			? (T.noFavorites || 'No favorite voices yet.')
			: (T.none || 'No voice matches.');
		els.clear.hidden = !(state.lang || state.gender || state.tag || state.q || state.fav);
		els.favf.querySelector('span').textContent = (T.favorites || 'Favorites') + ' (' + num(favCount()) + ')';
		setPlayIcons();
	}

	function open(picker) {
		if (!dlg) buildDialog();
		active = picker;
		articleLang = picker.articleSelect ? (picker.articleSelect.value || '') : '';
		fillLanguages();
		var cur = BY_ID[picker.select.value];
		// Start with the article's language, else the current voice's language.
		var start = articleLang && languages[articleLang] ? articleLang : (cur ? langKey(cur) : '');
		state = {lang: start, gender: '', tag: '', q: '', fav: false};
		favsAtOpen = Object.assign({}, favs);
		showError(false);
		syncControls();
		render();
		if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
		var selected = els.list.querySelector('.is-selected');
		if (selected) selected.scrollIntoView({block: 'nearest'});
		els.search.focus();
	}

	function close() {
		if (!dlg) return;
		if (typeof dlg.close === 'function' && dlg.open) dlg.close(); else { dlg.removeAttribute('open'); stopSample(); }
	}

	function choose(id) {
		if (!active) return;
		var select = active.select;
		if (!select.querySelector('option[value="' + (window.CSS && CSS.escape ? CSS.escape(id) : id) + '"]')) return;
		select.value = id;
		select.dispatchEvent(new Event('change', {bubbles: true}));
		active.paint();
		close();
	}

	// ------------------------------------------------------------ the button that replaces the <select>
	function enhance(select) {
		if (select.dataset.atsVoicePickerReady) return;
		select.dataset.atsVoicePickerReady = '1';

		// Show the voice names in the admin's language in the select too (used in summaries).
		Array.prototype.forEach.call(select.options, function (o) {
			if (BY_ID[o.value]) o.textContent = BY_ID[o.value].name;
		});

		var trigger = document.createElement('button');
		trigger.type = 'button';
		trigger.className = 'ats-vpk-trigger';
		trigger.setAttribute('aria-haspopup', 'dialog');
		if (select.id) {
			trigger.id = select.id + '-picker';
			var label = document.querySelector('label[for="' + select.id + '"]');
			if (label) label.setAttribute('for', trigger.id);
		}
		select.parentNode.insertBefore(trigger, select);
		select.hidden = true;
		select.classList.add('ats-vpk-native');

		var picker = {
			select: select,
			trigger: trigger,
			articleSelect: select.id === 'ats-voice-select' ? document.getElementById('ats-language-select') : null,
			paint: function () {
				var v = BY_ID[select.value];
				trigger.disabled = select.disabled;
				trigger.innerHTML =
					'<span class="ats-vpk-trigger__avatar" aria-hidden="true">' + esc(v ? Array.from(v.name.trim())[0] || '?' : '?') + '</span>' +
					'<span class="ats-vpk-trigger__text">' +
					'<span class="ats-vpk-trigger__name">' + esc(v ? v.name : (T.choose || 'Choose a voice')) + '</span>' +
					(v && metaLine(v) ? '<span class="ats-vpk-trigger__meta">' + esc(metaLine(v)) + '</span>' : '') +
					'</span>' +
					'<span class="ats-vpk-trigger__change">' + esc(T.change || 'Change') + '</span>';
				trigger.setAttribute('aria-label', (T.choose || 'Choose a voice') + (v ? ': ' + v.name : ''));
			},
		};
		trigger.addEventListener('click', function () { open(picker); });
		select.addEventListener('change', picker.paint);
		// admin.js disables the select while audio is being generated.
		new MutationObserver(picker.paint).observe(select, {attributes: true, attributeFilter: ['disabled']});
		picker.paint();
	}

	function scan() {
		document.querySelectorAll('select[data-ats-voice-picker]').forEach(enhance);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan); else scan();
})();
