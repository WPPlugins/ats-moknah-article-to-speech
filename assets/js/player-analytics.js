(function () {
	let cfg = window.atsmoknahAnalytics;
	if (!cfg || !cfg.postId || !cfg.restUrl) return;

	// GLOBAL LOCK: Prevents the script from running twice for the same post
	let globalLockKey = 'ats_tracking_init_' + cfg.postId;
	if (window[globalLockKey]) return;
	window[globalLockKey] = true;

	// --- 1. NETWORK SENDER ---
	const postJSON = (body, useBeacon = false, endpoint = '/analytics') => {
		cfg = window.atsmoknahAnalytics;
		if (!cfg || !cfg.restUrl) return;

		const url = cfg.restUrl.replace('/analytics', endpoint);

		if (useBeacon && navigator.sendBeacon) {
			try {
				const blob = new Blob([JSON.stringify(body)], { type: 'application/json' });
				if (navigator.sendBeacon(url, blob)) return;
			} catch (_) {}
		}

		fetch(url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(body),
			keepalive: useBeacon
		}).catch(() => {});
	};

	const send = (event, listenSeconds = 0, useBeacon = false) => {
		// Re-read cfg from global in case it was updated
		cfg = window.atsmoknahAnalytics;
		if (!cfg || !cfg.postId) return;

		postJSON({
			post_id: cfg.postId,
			voice_id: cfg.voiceId || '',
			track_token: cfg.trackToken || '',
			event,
			listen_seconds: Math.max(0, Math.round(listenSeconds))
		}, useBeacon);
	};

	const sendProgress = (player) => {
		// Re-read cfg from global in case it was updated
		cfg = window.atsmoknahAnalytics;
		if (!cfg || !cfg.postId || !cfg.restUrl) return;
		if (player.paused || !player.duration || player.duration === 0) return;

		const currentTime = player.currentTime || 0;
		const duration = player.duration || 0;

		postJSON({
			post_id: cfg.postId,
			current_time: Math.max(0, Math.round(currentTime * 10) / 10),
			duration: Math.round(duration * 10) / 10,
			track_token: cfg.trackToken || ''
		}, false, '/analytics-progress');
	};


	// --- 2. INSTANT PAGE LOAD IMPRESSION ---
	const trackImpression = () => {
		// Re-read cfg from global in case it was updated
		cfg = window.atsmoknahAnalytics;
		if (!cfg || !cfg.postId) return;

		// 1. Block bots immediately
		if (navigator.webdriver || /bot|googlebot|crawler|spider|robot|crawling/i.test(navigator.userAgent)) {
			return;
		}

		const impressionKey = "ats_impression_" + cfg.postId;
		const now = Date.now();
		const last = localStorage.getItem(impressionKey);
		if (last && now - parseInt(last) < 10 * 60 * 1000) return;
		const oldGlobalLockKey = globalLockKey;
		globalLockKey = 'ats_tracking_init_' + cfg.postId;
		if (window['ats_imp_sent_' + cfg.postId]) return;
		window['ats_imp_sent_' + cfg.postId] = true;
		localStorage.setItem(impressionKey, String(now));
		send("impression");
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', trackImpression);
	} else {
		setTimeout(trackImpression, 0);
	}


	// --- 3. AUDIO PLAYER TRACKING (ONLY tracks 'play', 'listen', 'complete') ---
	const HEARTBEAT_SECONDS = 10;
	const bound = new WeakSet();

	const bindPlayer = (player) => {
		if (!player || bound.has(player)) return;
		bound.add(player);

		let lastTime = player.currentTime || 0;
		let accumulated = 0;
		let completedForThisPlay = false;
		let heartbeatTimer = null;
		let progressTimer = null;
		let lastProgressTime = -1;

		const flush = () => {
			if (accumulated > 0) {
				send('listen', accumulated, true);
				accumulated = 0;
			}
		};

		const startHeartbeat = () => {
			if (heartbeatTimer) return;
			heartbeatTimer = setInterval(flush, HEARTBEAT_SECONDS * 1000);
		};

		const stopHeartbeat = () => {
			if (heartbeatTimer) {
				clearInterval(heartbeatTimer);
				heartbeatTimer = null;
			}
		};

		const startProgressTracking = () => {
			if (progressTimer) return;
			progressTimer = setInterval(() => {
				if (!player.paused && player.duration > 0) {
					sendProgress(player);
				}
			}, 5000); // Track every 5 seconds
		};

		const stopProgressTracking = () => {
			if (progressTimer) {
				clearInterval(progressTimer);
				progressTimer = null;
			}
		};

		player.addEventListener('play', () => {
			completedForThisPlay = false;
			lastTime = player.currentTime || 0;
			send('play');
			startHeartbeat();
			startProgressTracking();
		}, { passive: true });

		player.addEventListener('timeupdate', () => {
			const current = player.currentTime || 0;
			if (current > lastTime) {
				accumulated += current - lastTime;
			}
			lastTime = current;
		}, { passive: true });

		player.addEventListener('ended', () => {
			if (!completedForThisPlay) {
				completedForThisPlay = true;
				flush();
				send('complete');
				sendProgress(player); // Track final position
			}
			stopHeartbeat();
			stopProgressTracking();
			accumulated = 0;
		}, { passive: true });

		player.addEventListener('pause', () => {
			flush();
			stopHeartbeat();
			stopProgressTracking();
			sendProgress(player); // Track pause position
		}, { passive: true });

		window.addEventListener('beforeunload', () => {
			flush();
			sendProgress(player); // Track exit position
		});

		document.addEventListener('visibilitychange', () => {
			if (document.visibilityState === 'hidden') {
				flush();
				stopProgressTracking();
				sendProgress(player); // Track hidden position
			} else if (!player.paused) {
				startHeartbeat();
				startProgressTracking();
			}
		});
	};

	const selector = cfg.audioSelector || 'audio';
	document.querySelectorAll(selector).forEach(bindPlayer);

	document.addEventListener('play', (e) => {
		if (e.target && e.target.tagName === 'AUDIO') bindPlayer(e.target);
	}, true);

	const observer = new MutationObserver((mutations) => {
		mutations.forEach((m) => {
			m.addedNodes.forEach((node) => {
				if (node.nodeType !== 1) return;
				if (node.tagName === 'AUDIO') {
					bindPlayer(node);
				} else if (node.querySelectorAll) {
					node.querySelectorAll('audio').forEach(bindPlayer);
				}
			});
		});
	});
	observer.observe(document.documentElement, { childList: true, subtree: true });

	if (cfg.playButtonSelector) {
		const player = document.querySelector(selector);

		if (player) {
			player.addEventListener('play', () => {
				bindPlayer(player);
			});
		}
	}
})();