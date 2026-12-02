/**
 * ATS Moknah: small styled player for admin screens.
 *
 * Turns every <audio data-ats-player> into a play button, seek bar and time.
 * The <audio> element stays in the page (hidden), so code that changes its
 * src keeps working; the player resets itself when the src changes.
 */
(function () {
	'use strict';

	var cfg = window.atsMoknahAudioPlayer || {};
	var T = cfg.i18n || {};
	var ICON_PLAY = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>';
	var ICON_PAUSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="6.5" y="5" width="4" height="14" rx="1.2"/><rect x="13.5" y="5" width="4" height="14" rx="1.2"/></svg>';
	var ICON_LOADING = '<span class="ats-ap__spin" aria-hidden="true"></span>';
	var players = [];

	function fmt(sec) {
		if (!isFinite(sec) || sec < 0) sec = 0;
		sec = Math.floor(sec);
		var m = Math.floor(sec / 60), s = sec % 60;
		return m + ':' + (s < 10 ? '0' : '') + s;
	}

	function enhance(audio) {
		if (audio.dataset.atsPlayerReady) return;
		audio.dataset.atsPlayerReady = '1';
		audio.removeAttribute('controls');
		audio.hidden = true;

		var wrap = document.createElement('div');
		wrap.className = 'ats-ap';
		wrap.innerHTML =
			'<button type="button" class="ats-ap__btn"></button>' +
			'<input type="range" class="ats-ap__seek" min="0" max="1000" step="1" value="0">' +
			'<span class="ats-ap__time" dir="ltr">0:00</span>';
		audio.parentNode.insertBefore(wrap, audio);

		var btn = wrap.querySelector('.ats-ap__btn');
		var seek = wrap.querySelector('.ats-ap__seek');
		var time = wrap.querySelector('.ats-ap__time');
		var dragging = false;
		seek.setAttribute('aria-label', T.position || 'Audio position');

		function setButton(state) {
			btn.innerHTML = state === 'pause' ? ICON_PAUSE : (state === 'loading' ? ICON_LOADING : ICON_PLAY);
			btn.setAttribute('aria-label', state === 'pause' ? (T.pause || 'Pause') : (T.play || 'Play'));
			wrap.classList.toggle('is-playing', state !== 'play');
		}

		function paint() {
			var d = audio.duration;
			var p = isFinite(d) && d > 0 ? audio.currentTime / d : 0;
			if (!dragging) seek.value = Math.round(p * 1000);
			seek.style.setProperty('--ats-ap-p', (seek.value / 10) + '%');
			time.textContent = isFinite(d) && d > 0
				? fmt(audio.currentTime) + ' / ' + fmt(d)
				: fmt(audio.currentTime);
			seek.setAttribute('aria-valuetext', time.textContent);
		}

		function reset() {
			wrap.classList.remove('is-error');
			setButton('play');
			seek.value = 0;
			paint();
			wrap.hidden = !audio.getAttribute('src');
		}

		btn.addEventListener('click', function () {
			if (!audio.getAttribute('src')) return;
			if (audio.paused) {
				players.forEach(function (other) { if (other !== audio) other.pause(); });
				setButton('loading');
				var p = audio.play();
				if (p && p.catch) p.catch(function () { setButton('play'); });
			} else {
				audio.pause();
			}
		});

		seek.addEventListener('input', function () {
			dragging = true;
			var d = audio.duration;
			seek.style.setProperty('--ats-ap-p', (seek.value / 10) + '%');
			if (isFinite(d) && d > 0) time.textContent = fmt(d * seek.value / 1000) + ' / ' + fmt(d);
		});
		seek.addEventListener('change', function () {
			dragging = false;
			var d = audio.duration;
			if (isFinite(d) && d > 0) {
				audio.currentTime = d * seek.value / 1000;
			} else if (audio.getAttribute('src')) {
				// Duration not known yet (preload="none"): load first, then jump.
				var target = seek.value / 1000;
				audio.addEventListener('loadedmetadata', function once() {
					audio.removeEventListener('loadedmetadata', once);
					audio.currentTime = audio.duration * target;
				});
				audio.load();
			}
			paint();
		});

		audio.addEventListener('playing', function () { setButton('pause'); });
		audio.addEventListener('waiting', function () { setButton('loading'); });
		audio.addEventListener('pause', function () { setButton('play'); });
		audio.addEventListener('ended', function () { setButton('play'); audio.currentTime = 0; paint(); });
		audio.addEventListener('timeupdate', paint);
		audio.addEventListener('loadedmetadata', paint);
		audio.addEventListener('durationchange', paint);
		audio.addEventListener('error', function () {
			if (!audio.getAttribute('src')) return;
			wrap.classList.add('is-error');
			setButton('play');
		});

		// Other scripts swap the sample by changing src.
		new MutationObserver(reset).observe(audio, {attributes: true, attributeFilter: ['src']});

		players.push(audio);
		reset();
	}

	function scan(root) {
		(root || document).querySelectorAll('audio[data-ats-player]').forEach(enhance);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { scan(); });
	} else {
		scan();
	}
	window.atsMoknahAudioPlayer = Object.assign(cfg, {scan: scan});
})();
