/**
 * ATS Moknah – listener analytics (v2).
 *
 * Counts, per article view:
 *  - impression : the player was actually on screen (≥ 50% visible), or audio started some other way.
 *  - play       : the audio really started playing, whatever started it (play button, a click on the
 *                 article text, the floating/pinned player, car mode, keyboard, OS media keys…).
 *                 Pause → resume is the same play. Reloading within 30 minutes is the same view.
 *  - listen     : seconds of audio actually heard. Seeking / clicking a word further on never counts
 *                 the skipped part.
 *  - complete   : at least 90% of the audio was actually heard (seeking to the end does not count).
 *  - heatmap    : each 5-second part of the audio heard in this view (once per view).
 *
 * Every play has an impression and every completion has a play, so the rates stay between 0 and 100%.
 */
(function () {
	'use strict';

	var cfg = window.atsmoknahAnalytics;
	if (!cfg || !cfg.postId || !cfg.restUrl) return;
	if (window.__atsMoknahTracker) return;
	window.__atsMoknahTracker = true;

	if (/bot|crawl|spider|slurp|preview|lighthouse|headless/i.test(navigator.userAgent || '')) return;
	if (navigator.webdriver && !cfg.allowAutomation) return;

	var SESSION_MS = 30 * 60 * 1000; // same article within 30 min = same view
	var FLUSH_MS = 15000;            // send listened seconds every 15 s while playing
	var COMPLETE_RATIO = 0.9;
	var BUCKET = parseInt(cfg.bucketSize, 10) || 5;

	var audio = document.querySelector(cfg.audioSelector || '#mk-mp-d1-audio');
	if (!audio) return;
	var playerEl = document.getElementById('mk-mp-d1') || audio;

	// ------------------------------------------------------------------ transport
	function post(path, body) {
		var url = cfg.restUrl.replace(/\/analytics\/?$/, '') + path;
		var json = JSON.stringify(body);
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([json], { type: 'application/json' }))) return;
		} catch (e) { /* fall through */ }
		try {
			fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: json, keepalive: true, credentials: 'same-origin' }).catch(function () {});
		} catch (e) { /* ignore */ }
	}

	function store(key, value) {
		try {
			if (value === undefined) return JSON.parse(localStorage.getItem(key) || 'null');
			localStorage.setItem(key, JSON.stringify(value));
		} catch (e) { return null; }
		return null;
	}

	// ------------------------------------------------------------------ one view of one article
	var view = null;

	function newView() {
		var c = window.atsmoknahAnalytics || cfg;
		var key = 'ats_view_' + c.postId;
		var saved = store(key);
		var now = Date.now();
		if (!saved || !saved.t || now - saved.t > SESSION_MS) saved = { imp: 0, play: 0, done: 0, car: 0, b: [], h: '' };
		view = {
			postId: parseInt(c.postId, 10),
			token: c.trackToken || '',
			voiceId: c.voiceId || '',
			key: key,
			imp: !!saved.imp,
			play: !!saved.play,
			done: !!saved.done,
			car: !!saved.car,
			heard: {},            // whole seconds heard in this view
			heardCount: 0,
			buckets: {},          // 5 s buckets already reported in this session
			pendingSeconds: 0,
			pendingBuckets: []
		};
		(saved.b || []).forEach(function (b) { view.buckets[b] = 1; });
		// seconds heard earlier in this view (before a reload), stored as a 0/1 string
		var h = String(saved.h || '');
		for (var i = 0; i < h.length; i++) {
			if (h.charAt(i) === '1') { view.heard[i] = 1; view.heardCount++; }
		}
		persist();
	}

	function persist() {
		if (!view) return;
		var max = 0, k;
		for (k in view.heard) if (+k + 1 > max) max = +k + 1;
		var h = '';
		for (var i = 0; i < Math.min(max, 21600); i++) h += view.heard[i] ? '1' : '0';
		store(view.key, { t: Date.now(), imp: view.imp ? 1 : 0, play: view.play ? 1 : 0, done: view.done ? 1 : 0, car: view.car ? 1 : 0, b: Object.keys(view.buckets).map(Number).slice(0, 5000), h: h });
	}

	function send(event, extra) {
		var body = { post_id: view.postId, track_token: view.token, voice_id: view.voiceId, event: event };
		if (extra) for (var k in extra) body[k] = extra[k];
		post('/analytics', body);
	}

	function impression() {
		if (view.imp) return;
		view.imp = true;
		persist();
		send('impression');
	}

	// final = playback stopped (pause, end, leaving): round the last part instead of carrying it over
	function flush(final) {
		if (!view) return;
		var secs = final ? Math.round(view.pendingSeconds) : Math.floor(view.pendingSeconds);
		if (secs < 1 && !view.pendingBuckets.length) return;
		view.pendingSeconds = final ? 0 : view.pendingSeconds - secs;
		var buckets = view.pendingBuckets.splice(0);
		send('listen', { listen_seconds: secs, buckets: buckets });
		persist();
	}

	newView();

	// The player follows the article on screen: count an impression once it is really seen.
	if ('IntersectionObserver' in window) {
		var seenTimer = null;
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (e) {
				if (e.isIntersecting && e.intersectionRatio >= 0.5) {
					if (!seenTimer) seenTimer = setTimeout(function () { impression(); }, 500);
				} else if (seenTimer) {
					clearTimeout(seenTimer);
					seenTimer = null;
				}
			});
		}, { threshold: [0, 0.5] });
		io.observe(playerEl);
	} else {
		impression();
	}

	// ------------------------------------------------------------------ car mode
	// One use = the reader turned car mode on (counted once per visit of an article).
	if ('MutationObserver' in window && playerEl !== audio) {
		var carOn = playerEl.classList.contains('mk-mp-car-mode-active');
		new MutationObserver(function () {
			var on = playerEl.classList.contains('mk-mp-car-mode-active');
			if (on && !carOn && !view.car) {
				view.car = true;
				persist();
				send('carmode');
			}
			carOn = on;
		}).observe(playerEl, { attributes: true, attributeFilter: ['class'] });
	}

	// ------------------------------------------------------------------ playback
	var lastPos = null;   // media time at the last tick
	var lastWall = 0;     // wall clock at the last tick
	var flushTimer = null;

	function markHeard(from, to) {
		var dur = audio.duration;
		for (var s = Math.floor(from); s < to; s++) {
			if (!view.heard[s]) { view.heard[s] = 1; view.heardCount++; }
			var b = Math.floor(s / BUCKET) * BUCKET;
			if (!view.buckets[b]) { view.buckets[b] = 1; view.pendingBuckets.push(b); }
		}
		if (!view.done && dur && isFinite(dur) && dur > 0 && view.heardCount >= Math.floor(dur) * COMPLETE_RATIO) {
			view.done = true;
			flush();
			send('complete');
			persist();
		}
	}

	function tick() {
		var pos = audio.currentTime || 0;
		var now = performance.now();
		if (lastPos !== null && !audio.seeking) {
			var delta = pos - lastPos;
			// Only normal playback counts: a jump bigger than the time that passed (× speed) is a seek.
			var allowed = ((now - lastWall) / 1000) * (audio.playbackRate || 1) + 0.75;
			if (delta > 0 && delta <= allowed) {
				view.pendingSeconds += delta;
				markHeard(lastPos, pos);
			}
		}
		lastPos = pos;
		lastWall = now;
	}

	function resetBaseline() {
		lastPos = audio.paused ? null : (audio.currentTime || 0);
		lastWall = performance.now();
	}

	function startFlushing() {
		if (!flushTimer) flushTimer = setInterval(function () { tick(); flush(); }, FLUSH_MS);
	}

	function stopFlushing() {
		if (flushTimer) { clearInterval(flushTimer); flushTimer = null; }
	}

	// Car mode loads the next article into the same <audio>: start a new view for it.
	function checkArticleChanged() {
		var c = window.atsmoknahAnalytics || cfg;
		if (parseInt(c.postId, 10) !== view.postId) {
			flush(true);
			newView();
			lastPos = null;
			return true;
		}
		return false;
	}

	audio.addEventListener('playing', function () {
		checkArticleChanged();
		if (!view.play) {
			impression();   // a play always has an impression (e.g. started by clicking the text)
			view.play = true;
			persist();
			send('play');
		}
		resetBaseline();
		startFlushing();
	});

	audio.addEventListener('timeupdate', function () {
		if (!audio.paused) tick();
	});

	audio.addEventListener('seeking', function () {
		if (!audio.paused) tick();  // keep what was heard right before the seek
		lastPos = null;
	});
	audio.addEventListener('seeked', resetBaseline);
	audio.addEventListener('ratechange', function () { if (!audio.paused) { tick(); } });
	audio.addEventListener('waiting', function () { tick(); lastPos = null; });

	audio.addEventListener('pause', function () {
		tick();
		lastPos = null;
		stopFlushing();
		flush(true);
	});

	audio.addEventListener('ended', function () {
		tick();
		lastPos = null;
		stopFlushing();
		flush(true);
	});

	audio.addEventListener('emptied', function () {
		// new source (car mode next/previous): close the old article's numbers
		flush(true);
		lastPos = null;
		checkArticleChanged();
	});

	function leave() {
		if (!audio.paused) tick();
		flush(true);
		persist();
	}
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'hidden') leave();
		else resetBaseline();
	});
	window.addEventListener('pagehide', leave);
})();
