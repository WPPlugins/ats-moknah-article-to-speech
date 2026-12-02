/**
 * ATS Moknah – listening outside the article page.
 *
 *  - "Listen · 4 min" buttons next to articles in lists (home, categories, search, related posts)
 *    that play the article in a small bottom player, without opening it.
 *  - "Continue listening": the bottom player offers the article the reader left unfinished
 *    (saved by the article player or by this player), paused where they stopped.
 *
 * Positions are shared with the article player (localStorage "mk_mp_pos_<id>"), so opening
 * the article afterwards resumes at the same place. Plays are counted in Analytics through
 * player-analytics.js, exactly like plays on the article page.
 */
(function () {
	'use strict';

	var C = window.atsMoknahListen;
	if (!C || window.__atsMoknahListen) return;
	window.__atsMoknahListen = true;

	var T = C.i18n || {};
	var POS_KEY = function (id) { return 'mk_mp_pos_' + id; };
	var LAST_KEY = 'mk_mp_last';
	var DISMISS_KEY = 'mk_mp_last_dismissed';
	var AUTO_KEY = 'mk_mp_autoplay';   // shared with the article player (mk-mp-d1.js)
	var AUTO_MS = 30000;
	var SPEED_KEY = 'ats_listen_speed';
	var CONTINUE_MS = 7 * 24 * 3600 * 1000; // analytics tokens are valid for 7 days
	var SPEEDS = [1, 1.25, 1.5, 1.75, 2, 0.75];

	function read(key) { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; } }
	function write(key, val) { try { if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, JSON.stringify(val)); } catch (e) { /* private mode */ } }

	function clock(s) {
		s = Math.max(0, Math.floor(s || 0));
		var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
		return (h ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (sec < 10 ? '0' : '') + sec;
	}

	function el(tag, cls, attrs) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (attrs) for (var k in attrs) e.setAttribute(k, attrs[k]);
		return e;
	}

	var ICON_PLAY = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.2-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>';
	var ICON_PAUSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="6" y="5" width="4.2" height="14" rx="1.2"/><rect x="13.8" y="5" width="4.2" height="14" rx="1.2"/></svg>';
	var ICON_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6.4 5 12 10.6 17.6 5 19 6.4 13.4 12 19 17.6 17.6 19 12 13.4 6.4 19 5 17.6 10.6 12 5 6.4z"/></svg>';
	var ICON_WAVE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="9" width="2.4" height="6" rx="1.2"/><rect x="7.4" y="5.5" width="2.4" height="13" rx="1.2"/><rect x="11.8" y="8" width="2.4" height="8" rx="1.2"/><rect x="16.2" y="4" width="2.4" height="16" rx="1.2"/><rect x="20.6" y="9.5" width="2.4" height="5" rx="1.2"/></svg>';

	// ------------------------------------------------------------------ items
	var items = {};
	(C.items || []).forEach(function (it) { if (it && it.id && it.audio) items[it.id] = it; });

	// ------------------------------------------------------------------ the bottom player
	var bar = el('div', 'ats-listen ats-listen--' + (C.theme === 'light' ? 'light' : 'dark'), { role: 'region', 'aria-label': T.region || 'Audio player' });
	bar.hidden = true;
	var playBtn = el('button', 'ats-listen__play', { type: 'button', 'aria-label': T.play || 'Play' });
	playBtn.innerHTML = ICON_PLAY;
	var info = el('div', 'ats-listen__info');
	var top = el('div', 'ats-listen__top');
	var kicker = el('span', 'ats-listen__kicker');
	var titleLink = el('a', 'ats-listen__title', { title: T.open || '' });
	top.appendChild(kicker);
	top.appendChild(titleLink);
	var line = el('div', 'ats-listen__line');
	var seek = el('input', 'ats-listen__seek', { type: 'range', min: '0', max: '1000', step: '1', value: '0', 'aria-label': T.seek || 'Audio position' });
	var time = el('span', 'ats-listen__time', { 'aria-hidden': 'true' });
	line.appendChild(seek);
	line.appendChild(time);
	info.appendChild(top);
	info.appendChild(line);
	var speedBtn = el('button', 'ats-listen__speed', { type: 'button', 'aria-label': T.speed || 'Playback speed' });
	var closeBtn = el('button', 'ats-listen__close', { type: 'button', 'aria-label': T.close || 'Close' });
	closeBtn.innerHTML = ICON_CLOSE;
	var audio = el('audio', '', { id: 'ats-listen-audio', preload: 'none' });
	bar.appendChild(playBtn);
	bar.appendChild(info);
	bar.appendChild(speedBtn);
	bar.appendChild(closeBtn);
	bar.appendChild(audio);

	var current = null;      // the item in the player
	var pendingSeek = 0;     // position to restore once the audio is loaded
	var offer = false;       // the bar shows a "Continue listening" offer that has not been played yet
	var failed = false;

	var speed = parseFloat(read(SPEED_KEY) || C.speed || '1');
	if (SPEEDS.indexOf(speed) < 0) speed = 1;
	function showSpeed() { speedBtn.textContent = (speed % 1 ? String(speed) : speed.toFixed(0)) + '×'; }
	showSpeed();

	function duration() {
		var d = audio.duration;
		if (d && isFinite(d)) return d;
		return current && current.duration ? current.duration : 0;
	}

	function render() {
		var playing = !audio.paused && !audio.ended;
		playBtn.innerHTML = playing ? ICON_PAUSE : ICON_PLAY;
		playBtn.setAttribute('aria-label', playing ? (T.pause || 'Pause') : (T.play || 'Play'));
		bar.classList.toggle('is-playing', playing);
		var d = duration(), t = audio.currentTime || pendingSeek || 0;
		time.textContent = clock(t) + (d ? ' / ' + clock(d) : '');
		if (!seek.matches(':active')) seek.value = d ? String(Math.round((t / d) * 1000)) : '0';
		seek.style.setProperty('--ats-l-progress', (d ? (t / d) * 100 : 0) + '%');
		if (failed) kicker.textContent = T.error || '';
		else if (offer) kicker.textContent = T.continue || 'Continue listening';
		else kicker.textContent = playing ? (T.playing || 'Playing') : (T.paused || 'Paused');
		bar.classList.toggle('is-error', failed);
		syncButtons();
	}

	function openBar() {
		if (!bar.isConnected) document.body.appendChild(bar);
		bar.hidden = false;
		document.documentElement.classList.add('ats-listen-open');
	}

	function closeBar() {
		audio.pause();
		bar.hidden = true;
		document.documentElement.classList.remove('ats-listen-open');
		if (current) write(DISMISS_KEY, { id: current.id, at: Date.now() });
	}

	// ------------------------------------------------------------------ analytics
	var trackerLoaded = false;
	function trackerConfig(it) {
		if (!C.analytics) return false;
		// Always switch the tracker to this article, even without a token (its events are
		// then refused by the server), so nothing is counted for the previous article.
		var cfg = window.atsmoknahAnalytics || {};
		cfg.restUrl = C.analytics.restUrl;
		cfg.bucketSize = C.analytics.bucketSize;
		cfg.audioSelector = '#ats-listen-audio';
		cfg.postId = it.id;
		cfg.voiceId = it.voice || '';
		cfg.trackToken = it.token || '';
		window.atsmoknahAnalytics = cfg;
		return !!it.token;
	}
	function ensureTracker() {
		if (trackerLoaded || !C.analytics || !window.atsmoknahAnalytics) return;
		trackerLoaded = true;
		var s = document.createElement('script');
		s.src = C.analytics.script;
		s.async = true;
		// The audio may already be playing when the tracker arrives: let it see that play.
		s.onload = function () { if (!audio.paused) audio.dispatchEvent(new Event('playing')); };
		document.body.appendChild(s);
	}

	// ------------------------------------------------------------------ loading and playing
	function load(it, startAt) {
		if (current && current.id === it.id && audio.getAttribute('src')) return;
		savePosition();
		var tracked = trackerConfig(it);
		current = it;
		failed = false;
		pendingSeek = startAt || 0;
		titleLink.textContent = it.title;
		titleLink.href = it.url;
		audio.src = it.audio;   // sets up a new view in the tracker (emptied → new article)
		audio.playbackRate = speed;
		if (tracked) ensureTracker();
		if ('mediaSession' in navigator) {
			try { navigator.mediaSession.metadata = new MediaMetadata({ title: it.title, artist: document.title.split(/[|–—-]/).pop().trim() }); } catch (e) { /* not supported */ }
		}
		render();
	}

	function play(it, startAt) {
		if (it) {
			if (!current || current.id !== it.id) {
				var saved = read(POS_KEY(it.id));
				load(it, startAt !== undefined ? startAt : (C.continue && saved && saved.t ? saved.t : 0));
			}
		}
		if (!current) return;
		offer = false;
		openBar();
		if (failed) { failed = false; audio.load(); }
		audio.playbackRate = speed;
		var p = audio.play();
		if (p && p.catch) p.catch(function () { render(); });
		render();
	}

	audio.addEventListener('loadedmetadata', function () {
		if (pendingSeek && pendingSeek < audio.duration - 5) {
			try { audio.currentTime = pendingSeek; } catch (e) { /* ignore */ }
		}
		pendingSeek = 0;
		render();
	});
	['play', 'pause', 'timeupdate', 'durationchange', 'seeked'].forEach(function (ev) { audio.addEventListener(ev, render); });
	audio.addEventListener('error', function () { if (audio.getAttribute('src')) { failed = true; render(); } });
	audio.addEventListener('playing', function () { failed = false; render(); });

	// ------------------------------------------------------------------ saved position ("continue listening")
	var lastSaved = 0;
	function savePosition() {
		if (!C.continue || !current) return;
		var d = audio.duration, t = audio.currentTime || 0;
		if (!d || !isFinite(d)) return;
		if (t < 10 || t > d - 15) {
			write(POS_KEY(current.id), null);
			if (t > d - 15) { var l = read(LAST_KEY); if (l && l.id === current.id) write(LAST_KEY, null); }
			return;
		}
		write(POS_KEY(current.id), { t: Math.floor(t), at: Date.now() });
		write(LAST_KEY, { id: current.id, t: Math.floor(t), d: Math.round(d), at: Date.now(), title: current.title, url: current.url, audio: current.audio, token: current.token || '', voice: current.voice || '' });
	}
	audio.addEventListener('timeupdate', function () {
		var now = Date.now();
		if (now - lastSaved > 5000) { lastSaved = now; savePosition(); }
	});
	audio.addEventListener('pause', savePosition);
	audio.addEventListener('ended', function () {
		if (current) {
			write(POS_KEY(current.id), null);
			var l = read(LAST_KEY);
			if (l && l.id === current.id) write(LAST_KEY, null);
		}
		render();
	});
	// Was playing when the page closed: the next page (a refresh, or the article itself) carries on.
	window.addEventListener('pagehide', function () {
		if (audio.paused || !current) return;
		savePosition();
		if (C.continue) write(AUTO_KEY, { id: current.id, at: Date.now() });
	});

	// ------------------------------------------------------------------ controls
	playBtn.addEventListener('click', function () {
		if (!current) return;
		if (!audio.paused && !audio.ended) audio.pause();
		else play();
	});
	closeBtn.addEventListener('click', closeBar);
	speedBtn.addEventListener('click', function () {
		speed = SPEEDS[(SPEEDS.indexOf(speed) + 1) % SPEEDS.length];
		audio.playbackRate = speed;
		write(SPEED_KEY, speed);
		showSpeed();
	});
	seek.addEventListener('input', function () {
		var d = duration();
		if (!d) return;
		var t = (parseInt(seek.value, 10) / 1000) * d;
		if (audio.readyState >= 1) audio.currentTime = t; else pendingSeek = t;
		offer = false;
		render();
	});
	if ('mediaSession' in navigator) {
		try {
			navigator.mediaSession.setActionHandler('play', function () { play(); });
			navigator.mediaSession.setActionHandler('pause', function () { audio.pause(); });
			navigator.mediaSession.setActionHandler('seekbackward', function () { audio.currentTime = Math.max(0, audio.currentTime - 10); });
			navigator.mediaSession.setActionHandler('seekforward', function () { audio.currentTime = Math.min(duration(), audio.currentTime + 10); });
		} catch (e) { /* not supported */ }
	}

	// ------------------------------------------------------------------ "Listen" buttons in lists
	var buttons = [];

	function normUrl(u) {
		try { var x = new URL(u, location.href); return (x.host + x.pathname).replace(/\/+$/, '').toLowerCase(); } catch (e) { return ''; }
	}

	function findCards(it) {
		var found = [];
		document.querySelectorAll('.post-' + it.id).forEach(function (n) {
			if (n === document.body || n.closest('.ats-listen, nav, [role="navigation"]')) return;
			found.push(n);
		});
		// Keep the outermost element of each card.
		found = found.filter(function (n) { return !found.some(function (o) { return o !== n && o.contains(n); }); });
		if (found.length) return found.map(function (card) { return { card: card, heading: card.querySelector('h1, h2, h3, h4, h5, h6, .entry-title, .wp-block-post-title') }; });
		// Themes without post classes: a heading that links to the article.
		var target = normUrl(it.url), out = [];
		document.querySelectorAll('h1 a[href], h2 a[href], h3 a[href], h4 a[href], h5 a[href], h6 a[href]').forEach(function (a) {
			if (normUrl(a.getAttribute('href')) !== target || a.closest('nav, header, footer, .ats-listen')) return;
			var h = a.closest('h1, h2, h3, h4, h5, h6');
			if (h && !out.some(function (o) { return o.heading === h; })) out.push({ card: h.parentElement, heading: h });
		});
		return out;
	}

	function makeButton(it) {
		var b = el('button', 'ats-listen-btn', { type: 'button', 'aria-pressed': 'false', 'data-ats-id': String(it.id) });
		var label = (T.listenTo || 'Listen to “%s”').replace('%s', it.title);
		b.setAttribute('aria-label', label);
		b.setAttribute('title', label);
		b.innerHTML = '<span class="ats-listen-btn__icon">' + ICON_PLAY + '</span><span class="ats-listen-btn__wave">' + ICON_WAVE + '</span><span class="ats-listen-btn__text"></span>';
		b.querySelector('.ats-listen-btn__text').textContent = (T.listen || 'Listen') + (it.minutes ? ' · ' + it.minutes : '');
		b.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			if (current && current.id === it.id && !audio.paused && !audio.ended) audio.pause();
			else play(it);
		});
		return b;
	}

	function syncButtons() {
		buttons.forEach(function (b) {
			var on = current && String(current.id) === b.getAttribute('data-ats-id');
			var playing = on && !audio.paused && !audio.ended;
			b.classList.toggle('is-current', !!on);
			b.classList.toggle('is-playing', !!playing);
			b.setAttribute('aria-pressed', playing ? 'true' : 'false');
			b.querySelector('.ats-listen-btn__icon').innerHTML = playing ? ICON_PAUSE : ICON_PLAY;
		});
	}

	function addButtons() {
		if (!C.lists) return;
		Object.keys(items).forEach(function (id) {
			var it = items[id];
			findCards(it).forEach(function (spot) {
				if (spot.card.querySelector(':scope .ats-listen-btn[data-ats-id="' + it.id + '"]')) return;
				var b = makeButton(it);
				var wrap = el('div', 'ats-listen-btn-wrap');
				wrap.appendChild(b);
				if (spot.heading && spot.heading.parentNode) spot.heading.parentNode.insertBefore(wrap, spot.heading.nextSibling);
				else spot.card.appendChild(wrap);
				buttons.push(b);
			});
		});
		if (buttons.length) document.documentElement.classList.add('ats-listen-has-buttons');
	}

	// ------------------------------------------------------------------ "Continue listening" offer
	function offerContinue() {
		if (!C.continue) return;
		var l = read(LAST_KEY);
		if (!l || !l.id || !l.audio || !l.title || !l.d) return;
		if (Date.now() - (l.at || 0) > CONTINUE_MS || l.t < 10 || l.t > l.d - 15) return;
		var dismissed = read(DISMISS_KEY);
		if (dismissed && dismissed.id === l.id && dismissed.at > l.at) return;
		// Only audio from this site, and not the article this page is about.
		try { if (new URL(l.url, location.href).host !== location.host) return; } catch (e) { return; }
		var fresh = items[l.id];
		var it = fresh || { id: l.id, title: l.title, url: l.url, audio: l.audio, duration: l.d, token: l.token, voice: l.voice };
		load(it, l.t);
		offer = true;
		openBar();
		render();
		// It was playing a moment ago (refresh, or the reader moved to this page): carry on.
		// Where the browser blocks sound without a tap, the bar stays on "Continue listening".
		var auto = read(AUTO_KEY);
		write(AUTO_KEY, null);
		if (auto && auto.id === l.id && Date.now() - (auto.at || 0) < AUTO_MS) {
			audio.playbackRate = speed;
			var p = audio.play();
			if (p && p.then) p.then(function () { offer = false; render(); }, function () { render(); });
		}
		return true;
	}

	// ------------------------------------------------------------------ suggested listening
	// A returning visitor (an earlier visit, 30+ minutes ago) sees one suggestion a day: the
	// site's pick for today, or today's most listened article in the page's language.
	var VISITS_KEY = 'ats_visits';
	var SEEN_KEY = 'ats_suggest_seen';
	var VISIT_GAP = 30 * 60 * 1000;

	function returningVisitor() {
		var v = read(VISITS_KEY) || { n: 0, last: 0 };
		var now = Date.now();
		// mk-mp-d1.js counts visits that land on article pages the same way.
		if (now - (v.last || 0) > VISIT_GAP) v.n = (v.n || 0) + 1;
		v.last = now;
		write(VISITS_KEY, v);
		return v.n >= 2;
	}

	var suggestBox = null;
	function closeSuggestion() {
		if (!suggestBox) return;
		suggestBox.remove();
		suggestBox = null;
		document.removeEventListener('keydown', onSuggestKey);
	}
	function onSuggestKey(e) { if (e.key === 'Escape') closeSuggestion(); }

	function showSuggestion(it, day) {
		if (suggestBox || !bar.hidden) return;   // never on top of the player or another offer
		write(SEEN_KEY, { day: day, at: Date.now(), id: it.id });
		var kinds = { pick: T.kindPick, today: T.kindToday, week: T.kindWeek, 'new': T.kindNew };
		var box = el('div', 'ats-suggest ats-suggest--' + (C.theme === 'light' ? 'light' : 'dark'), { role: 'region', 'aria-label': T.suggestRegion || 'Suggested listening' });
		var close = el('button', 'ats-suggest__close', { type: 'button', 'aria-label': T.notNow || 'Not now', title: T.notNow || 'Not now' });
		close.innerHTML = ICON_CLOSE;
		var k = el('div', 'ats-suggest__kicker');
		k.textContent = kinds[it.kind] || T.kindToday || '';
		var title = el('a', 'ats-suggest__title', { href: it.url });
		title.textContent = it.title;
		var row = el('div', 'ats-suggest__row');
		var go = el('button', 'ats-suggest__play', { type: 'button' });
		go.innerHTML = '<span class="ats-suggest__icon">' + ICON_PLAY + '</span><span></span>';
		go.lastChild.textContent = T.listenNow || 'Listen now';
		var meta = el('span', 'ats-suggest__meta');
		// The suggestion comes from the REST API, which answers in the site's default language:
		// write the length with this page's own "%s min".
		meta.textContent = it.duration && T.minutes ? T.minutes.replace('%s', String(Math.max(1, Math.round(it.duration / 60)))) : (it.minutes || '');
		row.appendChild(go);
		row.appendChild(meta);
		box.appendChild(close);
		box.appendChild(k);
		box.appendChild(title);
		box.appendChild(row);
		close.addEventListener('click', closeSuggestion);
		go.addEventListener('click', function () {
			closeSuggestion();
			play(items[it.id] || it, 0);
		});
		document.addEventListener('keydown', onSuggestKey);
		document.body.appendChild(box);
		suggestBox = box;
	}

	function suggest(returning) {
		if (!C.suggest || !C.suggest.rest || !window.fetch || !returning) return;
		var seen = read(SEEN_KEY);
		if (seen && Date.now() - (seen.at || 0) < 6 * 3600 * 1000) return;
		var lang = (document.documentElement.lang || '').trim();
		var url = C.suggest.rest + (C.suggest.rest.indexOf('?') < 0 ? '?' : '&') +
			'lang=' + encodeURIComponent(lang) + '&exclude=' + encodeURIComponent(String(C.suggest.exclude || 0));
		fetch(url, { credentials: 'omit' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (data) {
			if (!data || !data.item || !data.item.audio) return;
			var s = read(SEEN_KEY);
			if (s && s.day === data.day) return;   // already suggested today
			// Not the article the reader is already part-way through (that one is offered above).
			var l = read(LAST_KEY);
			if (l && l.id === data.item.id) return;
			setTimeout(function () { showSuggestion(data.item, data.day); }, 1200);
		}).catch(function () { /* offline or blocked: no suggestion */ });
	}
	// Anything starts playing: the suggestion is no longer needed.
	audio.addEventListener('play', closeSuggestion);

	function start() {
		var returning = returningVisitor();
		addButtons();
		var offered = offerContinue();
		render();
		if (!offered) suggest(returning);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
	else start();
})();
