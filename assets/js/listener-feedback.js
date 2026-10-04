/**
 * ATS Moknah – listener feedback ("How was this audio?") shown inside the player
 * after the visitor has listened to half of the article (or when it ends).
 */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = window.atsMoknahFeedback;
		var player = document.getElementById('mk-mp-d1');
		var audio = document.getElementById('mk-mp-d1-audio');
		if (!cfg || !player || !audio) return;

		var KEY = 'ats_moknah_fb_' + cfg.postId;
		var t = cfg.i18n || {};
		var shown = false;

		function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } }
		if (store(KEY)) return; // already answered or dismissed on this device

		function clientId() {
			var id = store('ats_moknah_client');
			if (!id && window.crypto && crypto.randomUUID) { id = crypto.randomUUID(); store('ats_moknah_client', id); }
			return id || '';
		}

		function el(tag, cls, text) {
			var n = document.createElement(tag);
			if (cls) n.className = cls;
			if (text) n.textContent = text;
			return n;
		}

		function send(vote, reasons, comment) {
			var body = { post_id: cfg.postId, track_token: cfg.trackToken, vote: vote, reasons: reasons || [], comment: comment || '', client_id: clientId() };
			return fetch(cfg.restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify(body)
			}).catch(function () {});
		}

		// ---- build widget
		var box = el('div', 'mk-fb');
		box.setAttribute('role', 'region');
		box.setAttribute('aria-label', t.question || '');

		var close = el('button', 'mk-fb__close');
		close.type = 'button';
		close.setAttribute('aria-label', t.close || 'Close');
		close.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>';

		// step 1
		var ask = el('div', 'mk-fb__row');
		ask.appendChild(el('span', 'mk-fb__q', t.question));
		var good = el('button', 'mk-fb__vote mk-fb__vote--up');
		good.type = 'button';
		good.innerHTML = '<i class="fas fa-thumbs-up" aria-hidden="true"></i><span></span>';
		good.querySelector('span').textContent = t.good || 'Good';
		var bad = el('button', 'mk-fb__vote mk-fb__vote--down');
		bad.type = 'button';
		bad.innerHTML = '<i class="fas fa-thumbs-down" aria-hidden="true"></i><span></span>';
		bad.querySelector('span').textContent = t.bad || 'Not good';
		ask.appendChild(good);
		ask.appendChild(bad);

		// step 2 (not good)
		var more = el('div', 'mk-fb__more');
		more.hidden = true;
		more.appendChild(el('span', 'mk-fb__q', t.whatWrong));
		var chips = el('div', 'mk-fb__chips');
		Object.keys(cfg.reasons || {}).forEach(function (k) {
			var c = el('button', 'mk-fb__chip', cfg.reasons[k]);
			c.type = 'button';
			c.setAttribute('aria-pressed', 'false');
			c.dataset.reason = k;
			chips.appendChild(c);
		});
		more.appendChild(chips);
		var row2 = el('div', 'mk-fb__row mk-fb__row--send');
		var input = el('input', 'mk-fb__input');
		input.type = 'text';
		input.maxLength = 500;
		input.placeholder = t.placeholder || '';
		input.setAttribute('dir', 'auto');
		var sendBtn = el('button', 'mk-fb__send');
		sendBtn.type = 'button';
		sendBtn.innerHTML = '<i class="fas fa-paper-plane" aria-hidden="true"></i><span></span>';
		sendBtn.querySelector('span').textContent = t.send || 'Send';
		row2.appendChild(input);
		row2.appendChild(sendBtn);
		more.appendChild(row2);

		// step 3
		var done = el('div', 'mk-fb__row mk-fb__done');
		done.hidden = true;
		done.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i><span></span>';
		done.querySelector('span').textContent = t.thanks || 'Thanks!';

		box.appendChild(close);
		box.appendChild(ask);
		box.appendChild(more);
		box.appendChild(done);

		var host = player.querySelector('.mk-mp-d1-audio-player') || player;
		host.appendChild(box);

		function finish(msDelay) {
			ask.hidden = true; more.hidden = true; done.hidden = false;
			store(KEY, '1');
			setTimeout(function () { box.classList.remove('is-open'); }, msDelay || 2200);
		}

		good.addEventListener('click', function () { send(1); finish(); });
		bad.addEventListener('click', function () {
			send(-1); // save the vote right away, details are optional
			ask.hidden = true; more.hidden = false;
			input.focus({ preventScroll: true });
		});
		chips.addEventListener('click', function (e) {
			var c = e.target.closest('.mk-fb__chip');
			if (!c) return;
			var on = c.getAttribute('aria-pressed') !== 'true';
			c.setAttribute('aria-pressed', on ? 'true' : 'false');
			c.classList.toggle('is-on', on);
		});
		function submitMore() {
			var reasons = Array.prototype.map.call(chips.querySelectorAll('.is-on'), function (c) { return c.dataset.reason; });
			if (reasons.length || input.value.trim()) send(-1, reasons, input.value.trim());
			finish();
		}
		sendBtn.addEventListener('click', submitMore);
		input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); submitMore(); } });
		close.addEventListener('click', function () {
			box.classList.remove('is-open');
			store(KEY, 'dismissed');
		});

		function open() {
			if (shown || player.classList.contains('mk-mp-car-mode-active')) return;
			shown = true;
			box.classList.add('is-open');
		}

		audio.addEventListener('timeupdate', function () {
			if (audio.duration && audio.currentTime / audio.duration >= 0.5) open();
		});
		audio.addEventListener('ended', open);
	});
})();
