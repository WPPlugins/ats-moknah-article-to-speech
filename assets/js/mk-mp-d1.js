document.addEventListener("DOMContentLoaded", function () {

	const mkMpD1 = document.getElementById('mk-mp-d1');
	const mkMpD1Audio = document.getElementById('mk-mp-d1-audio');
	const mkMpD1PlayPauseButton = document.getElementById('mk-mp-d1-play-pause');
	const mkMpD1ProgressBar = document.getElementById('mk-mp-d1-progress-bar');
	const mkMpD1CurrentTimeDisplay = document.getElementById('mk-mp-d1-current-time');
	const mkMpD1DurationDisplay = document.getElementById('mk-mp-d1-duration');
	const mkMpD1VolumeControl = document.getElementById('mk-mp-d1-volume-control');
	const mkMpD1VolumeIcon = document.getElementById('mk-mp-d1-volume-icon');
	const mkMpD1Visualizer = document.getElementById('mk-mp-d1-visualizer');
	const mkMpD1PinToggle = document.getElementById('mk-mp-d1-pin-toggle');
	const mkMpD1FloatingStopButton = document.getElementById('mk-mp-d1-floating-stop');
	const mkMpD1FollowBtn = document.getElementById('mk-mp-d1-follow-btn');
	const mkMpD1ThemeToggle = document.getElementById('mk-mp-d1-theme-toggle');
	const mkMpD1CarModeToggle = document.getElementById('mk-mp-d1-car-mode-toggle');
	const mkMpD1CarModeRoot = document.getElementById('mk-mp-d1-car-mode');
	const mkMpD1CarPlayPause = document.getElementById('mk-mp-d1-car-play-pause');
	const mkMpD1CarPrev = document.getElementById('mk-mp-d1-car-prev');
	const mkMpD1CarNext = document.getElementById('mk-mp-d1-car-next');
	const mkMpD1CarSpeed = document.getElementById('mk-mp-d1-car-speed');
	const mkMpD1CarAutoplay = document.getElementById('mk-mp-d1-car-autoplay');
	const mkMpD1CarOff = document.getElementById('mk-mp-d1-car-off');
	const mkMpD1CarTitleText = document.getElementById('mk-mp-d1-car-title-text');
	const mkMpD1CarProgressFill = document.getElementById('mk-mp-d1-car-progress-fill');
	const mkMpD1CarTimeCurrent = document.getElementById('mk-mp-d1-car-time-current');
	const mkMpD1CarTimeDuration = document.getElementById('mk-mp-d1-car-time-duration');
	const mkMpD1IconOverrides = window.mkMpD1IconOverrides = window.mkMpD1IconOverrides || {};
	const atsMoknahPublishedPreset = window.atsMoknahPublishedPreset || {};
	const iconClass = (key, fallback) => mkMpD1IconOverrides[key] || fallback;
	let mkMpD1OutOfViewport = false;
	let mkMpD1CarModeAutoplay = false;
	let mkMpD1CarModeActive = false;

	if (!mkMpD1 || !mkMpD1Audio) return;
	let mkMpD1PrevPostUrl = (mkMpD1.dataset.prevPostUrl || '').trim();
	let mkMpD1NextPostUrl = (mkMpD1.dataset.nextPostUrl || '').trim();
	const mkMpD1PlayLabel = (mkMpD1.dataset.playLabel || 'Play audio').trim();
	const mkMpD1PauseLabel = (mkMpD1.dataset.pauseLabel || 'Pause audio').trim();
	let mkMpD1CarModeTitle = (mkMpD1.dataset.articleTitle || 'Post Title').trim();
	let mkMpD1CurrentAudioPostUrl = window.location.href;
	let mkMpD1NavigationInFlight = false;
	const mkMpD1ResolveFlag = (value, fallback) => {
		if (value === '1' || value === 1 || value === true || value === 'true') {
			return true;
		}
		if (value === '0' || value === 0 || value === false || value === 'false') {
			return false;
		}
		return fallback;
	};
	const mkMpD1CarModeConfig = {
		autoFullscreen: mkMpD1ResolveFlag(mkMpD1.dataset.carModeAutoFullscreen ?? atsMoknahPublishedPreset.carModeAutoFullscreen, true),
		rememberAutoplay: mkMpD1ResolveFlag(mkMpD1.dataset.carModeRememberAutoplay ?? atsMoknahPublishedPreset.carModeRememberAutoplay, true),
		autoplayDefault: mkMpD1ResolveFlag(mkMpD1.dataset.carModeAutoplayDefault ?? atsMoknahPublishedPreset.carModeAutoplayDefault, false),
		exitOnEscape: mkMpD1ResolveFlag(mkMpD1.dataset.carModeExitOnEscape ?? atsMoknahPublishedPreset.carModeExitOnEscape, true),
		exitOnFullscreenExit: mkMpD1ResolveFlag(mkMpD1.dataset.carModeExitOnFullscreenExit ?? atsMoknahPublishedPreset.carModeExitOnFullscreenExit, true)
	};

			 const mkMpD1ApplyBackgroundBreakpoint = () => {
			 	const fromDataset = parseInt(mkMpD1.dataset.bgImageMinWidth || '', 10);
			 	const fromPreset = parseInt(atsMoknahPublishedPreset.bgImageMinWidth || '', 10);
			 	let minWidth = Number.isFinite(fromDataset) ? fromDataset : (Number.isFinite(fromPreset) ? fromPreset : 712);
			 	if (!Number.isFinite(minWidth) || minWidth < 0) {
			 		minWidth = 712;
			 	}
			 	mkMpD1.classList.toggle('mk-mp-bg-below-breakpoint', window.innerWidth < minWidth);
			 };

			 mkMpD1ApplyBackgroundBreakpoint();
			 window.addEventListener('resize', mkMpD1ApplyBackgroundBreakpoint);

	const updateFloatingStopButtonState = () => {
		if (!mkMpD1FloatingStopButton) {
			return;
		}
		const shouldShow = mkMpD1.classList.contains('mk-mp-pinned') && !mkMpD1.classList.contains('mk-mp-hide-floating-stop') && mkMpD1OutOfViewport;
		mkMpD1FloatingStopButton.classList.toggle('is-visible', shouldShow);
	};

	const mkMpD1UpdateOutOfViewportState = () => {
		const rect = mkMpD1.getBoundingClientRect();
		const viewportHeight = window.innerHeight || document.documentElement.clientHeight;
		const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
		const isIntersecting = rect.bottom > 0 && rect.right > 0 && rect.top < viewportHeight && rect.left < viewportWidth;
		mkMpD1OutOfViewport = !isIntersecting;
		updateFloatingStopButtonState();
	};

	const updatePinState = (isPinned) => {
		mkMpD1.classList.toggle('mk-mp-pinned', isPinned);
		mkMpD1.classList.toggle('mk-mp-unpinned', !isPinned);
		if (mkMpD1PinToggle) {
			mkMpD1PinToggle.classList.toggle('is-active', isPinned);
		}
		localStorage.setItem('mk_mp_d1_pin_state', isPinned ? 'pinned' : 'unpinned');
		updateFloatingStopButtonState();
	};

	const savedPinState = localStorage.getItem('mk_mp_d1_pin_state');
	updatePinState(savedPinState === 'pinned');

	if (mkMpD1PinToggle) {
		mkMpD1PinToggle.addEventListener('click', () => {
			updatePinState(!mkMpD1.classList.contains('mk-mp-pinned'));
		});
	}

	const applyTheme = (theme) => {
		const isLight = theme === 'light';
		mkMpD1.classList.toggle('mk-mp-theme-light', isLight);
		mkMpD1.classList.toggle('mk-mp-theme-dark', !isLight);
		if (mkMpD1ThemeToggle) {
			mkMpD1ThemeToggle.innerHTML = isLight
				? `<i class="${iconClass('themeLight', 'fas fa-sun')}"></i>`
				: `<i class="${iconClass('themeDark', 'fas fa-moon')}"></i>`;
			mkMpD1ThemeToggle.classList.toggle('is-active', isLight);
		}
		localStorage.setItem('mk_mp_d1_theme', theme);
	};

	applyTheme(localStorage.getItem('mk_mp_d1_theme') || 'dark');
	if (mkMpD1ThemeToggle) {
		mkMpD1ThemeToggle.addEventListener('click', () => {
			applyTheme(mkMpD1.classList.contains('mk-mp-theme-light') ? 'dark' : 'light');
		});
	}

	const setFollowHighlighter = (enabled) => {
		window.MoknahTTSFollowEnabled = enabled;
		if (mkMpD1FollowBtn) {
			mkMpD1FollowBtn.innerHTML = enabled
				? `<i class="${iconClass('followOn', 'fas fa-highlighter')}"></i>`
				: `<i class="${iconClass('followOff', 'fas fa-ban')}"></i>`;
			mkMpD1FollowBtn.classList.toggle('is-active', enabled);
		}
		localStorage.setItem('mk_mp_d1_follow_highlighter', enabled ? '1' : '0');
	};

	setFollowHighlighter(localStorage.getItem('mk_mp_d1_follow_highlighter') !== '0');
	if (mkMpD1FollowBtn) {
		mkMpD1FollowBtn.addEventListener('click', () => {
			setFollowHighlighter(window.MoknahTTSFollowEnabled === false);
		});
	}


// Initialize Visualizer Bars
	if (mkMpD1Visualizer) {
		for (let i = 0; i < 20; i++) {
			const mkMpD1Bar = document.createElement('div');
			mkMpD1Bar.className = 'mk-mp-d1-bar';
			mkMpD1Visualizer.appendChild(mkMpD1Bar);
		}
	}

// Format Time Function
	const mkMpD1FormatTime = (time) => {
		const minutes = Math.floor(time / 60);
		const seconds = Math.floor(time % 60).toString().padStart(2, '0');
		return `${minutes}:${seconds}`;
	};

	const mkMpD1TogglePlayback = () => {
		if (mkMpD1Audio.paused) {
			mkMpD1Play();
		} else {
			mkMpD1Audio.pause();
		}
	};

	// ---- Loading / error feedback -------------------------------------------------
	const mkMpD1StatusEl = document.getElementById('mk-mp-d1-status');
	const mkMpD1ListenTimeEl = document.getElementById('mk-mp-d1-listen-time');
	let mkMpD1PlayRequested = false;

	function mkMpD1SetLoading(on) {
		mkMpD1.classList.toggle('mk-mp-loading', !!on);
		if (on) {
			mkMpD1PlayPauseButton.setAttribute('aria-busy', 'true');
		} else {
			mkMpD1PlayPauseButton.removeAttribute('aria-busy');
		}
	}

	function mkMpD1SetError(on) {
		mkMpD1.classList.toggle('mk-mp-error', !!on);
		if (mkMpD1StatusEl) {
			mkMpD1StatusEl.textContent = on ? (mkMpD1.dataset.errorLabel || '') : '';
		}
	}

	function mkMpD1Play() {
		mkMpD1PlayRequested = true;
		if (mkMpD1.classList.contains('mk-mp-error-pending')) {
			mkMpD1.classList.remove('mk-mp-error-pending');
			mkMpD1.classList.add('mk-mp-error');
		}
		if (mkMpD1.classList.contains('mk-mp-error')) {
			// Retry: reload the file and continue where the reader was.
			mkMpD1SetError(false);
			const resumeAt = mkMpD1Audio.currentTime || 0;
			try { mkMpD1Audio.load(); } catch (e) { /* ignore */ }
			if (resumeAt > 0) {
				mkMpD1Audio.addEventListener('loadedmetadata', () => { try { mkMpD1Audio.currentTime = resumeAt; } catch (e) { /* ignore */ } }, { once: true });
			}
		}
		mkMpD1SetLoading(true);
		const attempt = mkMpD1Audio.play();
		if (attempt && typeof attempt.catch === 'function') {
			attempt.catch((err) => {
				mkMpD1SetLoading(false);
				// Interrupted by a pause, or blocked by the browser: not a broken file.
				if (err && (err.name === 'AbortError' || err.name === 'NotAllowedError')) return;
				mkMpD1SetError(true);
			});
		}
	}

	mkMpD1Audio.addEventListener('playing', () => { mkMpD1SetLoading(false); mkMpD1SetError(false); });
	mkMpD1Audio.addEventListener('waiting', () => { if (!mkMpD1Audio.paused) mkMpD1SetLoading(true); });
	mkMpD1Audio.addEventListener('pause', () => mkMpD1SetLoading(false));
	mkMpD1Audio.addEventListener('ended', () => mkMpD1SetLoading(false));
	mkMpD1Audio.addEventListener('error', () => {
		mkMpD1SetLoading(false);
		// Shown only once the reader asked for the audio; a failed preload is retried on play.
		if (mkMpD1PlayRequested) mkMpD1SetError(true);
		else mkMpD1.classList.add('mk-mp-error-pending');
	});

	// ---- Listening time ("· 4 min"), kept in step with the real audio length ----
	function mkMpD1MinutesText(seconds) {
		const label = mkMpD1.dataset.minutesLabel || '%s min';
		const minutes = Math.max(1, Math.round(seconds / 60));
		let shown = String(minutes);
		try { shown = minutes.toLocaleString(document.documentElement.lang || undefined); } catch (e) { /* keep */ }
		return label.replace('%s', shown).replace('%d', shown);
	}

	function mkMpD1SetListenTime(seconds) {
		if (!mkMpD1ListenTimeEl || !seconds || !isFinite(seconds)) return;
		const text = mkMpD1MinutesText(seconds);
		if (mkMpD1ListenTimeEl.textContent !== text) {
			mkMpD1ListenTimeEl.textContent = text;
			mkMpD1.dispatchEvent(new CustomEvent('mk-mp-listen-time'));
		}
	}

	const mkMpD1NormalizeUrl = (url) => {
		try {
			const parsed = new URL(url, window.location.href);
			const cleanPath = parsed.pathname.replace(/\/+$/, '') || '/';
			return `${parsed.origin}${cleanPath}${parsed.search}`;
		} catch (e) {
			return String(url || '');
		}
	};

	const mkMpD1IsViewingCurrentAudioPost = () => {
		return mkMpD1NormalizeUrl(window.location.href) === mkMpD1NormalizeUrl(mkMpD1CurrentAudioPostUrl);
	};

	const mkMpD1LoadPostInPlace = async (url, options = {}) => {
		if (!url || mkMpD1NavigationInFlight) {
			return;
		}
		const shouldAutoplay = options.autoplay !== false;
		mkMpD1NavigationInFlight = true;
		if (mkMpD1CarPrev) {
			mkMpD1CarPrev.disabled = true;
			mkMpD1CarPrev.classList.add('is-disabled');
		}
		if (mkMpD1CarNext) {
			mkMpD1CarNext.disabled = true;
			mkMpD1CarNext.classList.add('is-disabled');
		}

		try {
			const response = await fetch(url, { credentials: 'same-origin' });
			if (!response.ok) {
				throw new Error('request_failed');
			}
			const html = await response.text();
			const parser = new DOMParser();
			const pageDoc = parser.parseFromString(html, 'text/html');
			const targetRoot = pageDoc.getElementById('mk-mp-d1');
			const targetAudio = pageDoc.getElementById('mk-mp-d1-audio');
			const targetAudioUrl = targetAudio ? (targetAudio.getAttribute('src') || '').trim() : '';
			if (!targetRoot || !targetAudioUrl) {
				throw new Error('missing_player');
			}

			// Store current playback speed before loading new audio
			const currentSpeed = mkMpD1Audio.playbackRate;

			mkMpD1Audio.pause();
			mkMpD1Audio.src = targetAudioUrl;
			mkMpD1Audio.load();

			// Restore the playback speed after loading
			mkMpD1Audio.playbackRate = currentSpeed;
			mkMpD1SyncSpeedIndexFromAudio();

			mkMpD1PrevPostUrl = (targetRoot.getAttribute('data-prev-post-url') || '').trim();
			mkMpD1NextPostUrl = (targetRoot.getAttribute('data-next-post-url') || '').trim();
			mkMpD1CarModeTitle = (targetRoot.getAttribute('data-article-title') || '').trim();
			// mkMpD1.dataset.articleTitle = mkMpD1CarModeTitle;
			mkMpD1.dataset.prevPostUrl = mkMpD1PrevPostUrl;
			mkMpD1.dataset.nextPostUrl = mkMpD1NextPostUrl;
			mkMpD1CurrentAudioPostUrl = response.url || url;

			// Update analytics configuration when loading a new post in car mode
			const newPostId = parseInt(targetRoot.getAttribute('data-post-id'), 10) || null;
			const newVoiceId = targetRoot.getAttribute('data-voice-id') || '';
			const newTrackToken = targetRoot.getAttribute('data-track-token') || '';
			if (newPostId) {
				mkMpD1.dataset.postId = String(newPostId); // used by "continue listening"
			}
			if (window.atsmoknahAnalytics && newPostId) {
				window.atsmoknahAnalytics.postId = newPostId;
				window.atsmoknahAnalytics.voiceId = newVoiceId;
				window.atsmoknahAnalytics.trackToken = newTrackToken;
			}

			const currentTitle = document.querySelector('.mk-mp-d1-title');
			const targetTitle = pageDoc.querySelector('.mk-mp-d1-title');
			if (currentTitle && targetTitle) {
				currentTitle.textContent = targetTitle.textContent || currentTitle.textContent;
			}
			if (mkMpD1CarTitleText && targetTitle) {
				mkMpD1CarTitleText.textContent = (mkMpD1CarModeTitle || mkMpD1CarTitleText.textContent).trim();
				// Recalculate marquee duration when text changes
				mkMpD1ScheduleMarqueeUpdate();
			}

			const targetListenTime = pageDoc.getElementById('mk-mp-d1-listen-time');
			const targetDuration = pageDoc.getElementById('mk-mp-d1-duration');
			if (mkMpD1ListenTimeEl) {
				mkMpD1ListenTimeEl.textContent = targetListenTime ? targetListenTime.textContent.trim() : '';
				mkMpD1.dispatchEvent(new CustomEvent('mk-mp-listen-time'));
			}
			mkMpD1SetError(false);
			mkMpD1.classList.remove('mk-mp-error-pending');
			mkMpD1CurrentTimeDisplay.textContent = '0:00';
			mkMpD1DurationDisplay.textContent = targetDuration ? (targetDuration.textContent.trim() || '0:00') : '0:00';
			if (mkMpD1ProgressBar) {
				mkMpD1ProgressBar.value = 0;
				mkMpD1ProgressBar.style.setProperty('--mk-mp-d1-progress-percentage', '0%');
			}
			if (mkMpD1CarProgressFill) { mkMpD1CarProgressFill.style.width = '0%'; }
			if (mkMpD1CarTimeCurrent) { mkMpD1CarTimeCurrent.textContent = '0:00'; }
			if (mkMpD1CarTimeDuration) { mkMpD1CarTimeDuration.textContent = mkMpD1DurationDisplay.textContent; }
			mkMpD1UpdateNavigationButtons();

			if (shouldAutoplay) {
				mkMpD1Play();
			}
		} catch (e) {
			window.location.href = url;
		} finally {
			mkMpD1NavigationInFlight = false;
			mkMpD1UpdateNavigationButtons();
		}
	};

	const mkMpD1GoToPost = (url, options = {}) => {
		if (!url) {
			return;
		}
		window.location.href = url;
	};

	const mkMpD1UpdateNavigationButtons = () => {
		const setState = (el, isEnabled) => {
			if (!el) {
				return;
			}
			el.disabled = !isEnabled;
			el.classList.toggle('is-disabled', !isEnabled);
			el.setAttribute('aria-disabled', isEnabled ? 'false' : 'true');
		};
		setState(mkMpD1CarPrev, mkMpD1PrevPostUrl !== '');
		setState(mkMpD1CarNext, mkMpD1NextPostUrl !== '');
	};

// Update Progress Bar and Time Displays
	mkMpD1Audio.addEventListener('timeupdate', () => {
		if (mkMpD1Audio.duration) {
			const percentage = (mkMpD1Audio.currentTime / mkMpD1Audio.duration) * 100;
			mkMpD1ProgressBar.value = percentage;
			mkMpD1ProgressBar.style.setProperty('--mk-mp-d1-progress-percentage', `${percentage}%`);
			if (mkMpD1CarProgressFill) {
				mkMpD1CarProgressFill.style.width = `${percentage}%`;
			}
		}
		const formattedTime = mkMpD1FormatTime(mkMpD1Audio.currentTime);
		mkMpD1CurrentTimeDisplay.textContent = formattedTime;
		if (mkMpD1CarTimeCurrent) {
			mkMpD1CarTimeCurrent.textContent = formattedTime;
		}
		mkMpD1UpdateVisualizer();
	});

	const mkMpD1UpdateDuration = () => {
		if (mkMpD1Audio.duration && !isNaN(mkMpD1Audio.duration)) {
			const formatted = mkMpD1FormatTime(mkMpD1Audio.duration);
			mkMpD1DurationDisplay.textContent = formatted;
			if (mkMpD1CarTimeDuration) {
				mkMpD1CarTimeDuration.textContent = formatted;
			}
			mkMpD1SetListenTime(mkMpD1Audio.duration);
		}
	};

	// 1. Check if the browser already loaded the metadata from cache
	if (mkMpD1Audio.readyState >= 1) { // 1 = HAVE_METADATA
		mkMpD1UpdateDuration();
	}

	// 2. Listen to events in case it hasn't loaded yet
	mkMpD1Audio.addEventListener('loadedmetadata', mkMpD1UpdateDuration);
	mkMpD1Audio.addEventListener('durationchange', mkMpD1UpdateDuration);
	mkMpD1Audio.addEventListener('canplay', mkMpD1UpdateDuration); // Extra fallback

	const mkMpD1UpdatePlayPauseButton = () => {
		const icon = mkMpD1Audio.paused
			? `<i class="${iconClass('play', 'fas fa-play')}"></i>`
			: `<i class="${iconClass('pause', 'fas fa-pause')}"></i>`;
		mkMpD1PlayPauseButton.innerHTML = icon;
		mkMpD1.classList.toggle('mk-mp-is-playing', !mkMpD1Audio.paused); // styling hook for presets
		mkMpD1PlayPauseButton.setAttribute('aria-label', mkMpD1Audio.paused ? mkMpD1PlayLabel : mkMpD1PauseLabel);
		if (mkMpD1CarPlayPause) {
			mkMpD1CarPlayPause.innerHTML = icon;
			mkMpD1CarPlayPause.setAttribute('aria-label', mkMpD1Audio.paused ? mkMpD1PlayLabel : mkMpD1PauseLabel);
		}
		if (mkMpD1FloatingStopButton) {
			const floatingIcon = mkMpD1FloatingStopButton.querySelector('.mk-mp-d1-floating-icon');
			if (floatingIcon) {
				floatingIcon.innerHTML = icon;
			} else {
				mkMpD1FloatingStopButton.innerHTML = icon;
			}
			mkMpD1FloatingStopButton.classList.toggle('is-playing', !mkMpD1Audio.paused);
			mkMpD1FloatingStopButton.setAttribute('aria-label', mkMpD1Audio.paused ? mkMpD1PlayLabel : mkMpD1PauseLabel);
		}
	};

	mkMpD1Audio.addEventListener('play', mkMpD1UpdatePlayPauseButton);
	mkMpD1Audio.addEventListener('pause', mkMpD1UpdatePlayPauseButton);
	mkMpD1Audio.addEventListener('ended', () => {
		if (mkMpD1CarModeActive && mkMpD1CarModeAutoplay && mkMpD1NextPostUrl) {
			mkMpD1LoadPostInPlace(mkMpD1NextPostUrl, { autoplay: true });
		}
	});
	mkMpD1UpdatePlayPauseButton();
	updateFloatingStopButtonState();
	mkMpD1UpdateOutOfViewportState();
	if (typeof IntersectionObserver !== 'undefined') {
		const mkMpD1ViewportObserver = new IntersectionObserver((entries) => {
			const entry = entries && entries[0] ? entries[0] : null;
			mkMpD1OutOfViewport = !(entry && entry.isIntersecting);
			updateFloatingStopButtonState();
		}, { threshold: 0.01 });
		mkMpD1ViewportObserver.observe(mkMpD1);
	} else {
		window.addEventListener('scroll', mkMpD1UpdateOutOfViewportState, { passive: true });
		window.addEventListener('resize', mkMpD1UpdateOutOfViewportState);
	}
	if (typeof MutationObserver !== 'undefined') {
		const mkMpD1ClassObserver = new MutationObserver(() => {
			mkMpD1UpdateOutOfViewportState();
			updateFloatingStopButtonState();
		});
		mkMpD1ClassObserver.observe(mkMpD1, { attributes: true, attributeFilter: ['class'] });
	}

	mkMpD1PlayPauseButton.addEventListener('click', () => {
		mkMpD1TogglePlayback();
	});
	if (mkMpD1CarPlayPause) {
		mkMpD1CarPlayPause.addEventListener('click', () => {
			mkMpD1TogglePlayback();
		});
	}

	if (mkMpD1FloatingStopButton) {
		mkMpD1FloatingStopButton.addEventListener('click', () => {
			mkMpD1TogglePlayback();
		});
	}

	if (mkMpD1ProgressBar) {
		mkMpD1ProgressBar.addEventListener('input', (e) => {
			const percentage = e.target.value;
			mkMpD1ProgressBar.style.setProperty('--mk-mp-d1-progress-percentage', `${percentage}%`);
			mkMpD1Audio.currentTime = (percentage / 100) * mkMpD1Audio.duration;
		});
	}

	if (mkMpD1VolumeControl) {
		mkMpD1VolumeControl.addEventListener('input', (e) => {
			const volumeValue = e.target.value;
			const percentage = volumeValue * 100;
			mkMpD1VolumeControl.style.setProperty('--mk-mp-d1-volume-percentage', `${percentage}%`);
			mkMpD1Audio.volume = volumeValue;
			mkMpD1UpdateVolumeIcon(volumeValue);
		});
	}

	const mkMpD1UpdateVolumeIcon = (volume) => {
		if (!mkMpD1VolumeIcon) {
			return;
		}
		volume = parseFloat(volume);
		if (volume > 0 && mkMpD1Audio.muted) {
			mkMpD1Audio.muted = !mkMpD1Audio.muted;
		}
		if (volume === 0) {
			mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeMute', 'fas fa-volume-mute')}`;
		} else if (volume > 0 && volume <= 0.25) {
			mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeOff', 'fas fa-volume-off')}`;
		} else if (volume > 0.25 && volume <= 0.5) {
			mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeDown', 'fas fa-volume-down')}`;
		} else if (volume > 0.5) {
			mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeUp', 'fas fa-volume-up')}`;
		}
	};

	const mkMpD1UpdateVisualizer = () => {
		const mkMpD1Bars = document.querySelectorAll('.mk-mp-d1-bar');
		mkMpD1Bars.forEach(bar => {
			const height = Math.random() * 40 + 10;
			bar.style.height = mkMpD1Audio.paused ? '5px' : `${height}px`;
		});
	};

	setInterval(() => {
		if (!mkMpD1Audio.paused) {
			mkMpD1UpdateVisualizer();
		}
	}, 100);
// Toggle mute on volume icon click
	if (mkMpD1VolumeIcon) {
		mkMpD1VolumeIcon.addEventListener('click', () => {
			mkMpD1Audio.muted = !mkMpD1Audio.muted;
			if (mkMpD1Audio.muted) {
				mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeMute', 'fas fa-volume-mute')}`;
			} else if (mkMpD1VolumeControl) {
				mkMpD1UpdateVolumeIcon(mkMpD1VolumeControl.value);
			}
		});
	}

	const mkMpD1speeds = [0.5, 0.75, 1, 1.25, 1.5, 1.75, 2];
	let mkMpD1currentSpeedIndex = 2; // 1x

	const mkMpD1UpdateSpeedButtons = () => {
		const text = mkMpD1speeds[mkMpD1currentSpeedIndex] + '×';
		if (mkMpD1speedBtn) {
			mkMpD1speedBtn.textContent = text;
		}
		if (mkMpD1CarSpeed) {
			mkMpD1CarSpeed.textContent = text;
		}
	};

	const mkMpD1CycleSpeed = () => {
		mkMpD1currentSpeedIndex = (mkMpD1currentSpeedIndex + 1) % mkMpD1speeds.length;
		mkMpD1Audio.playbackRate = mkMpD1speeds[mkMpD1currentSpeedIndex];
		mkMpD1UpdateSpeedButtons();
	};

	const mkMpD1SyncSpeedIndexFromAudio = () => {
		const matchIndex = mkMpD1speeds.indexOf(Number(mkMpD1Audio.playbackRate));
		mkMpD1currentSpeedIndex = matchIndex >= 0 ? matchIndex : 2;
		mkMpD1UpdateSpeedButtons();
	};

	// Marquee animation duration calculation based on text length
	const mkMpD1UpdateMarqueeDuration = () => {
		if (!mkMpD1CarTitleText || !mkMpD1CarTitleText.parentElement) return;

		const el = mkMpD1CarTitleText;
		const container = el.parentElement;

		const textWidth = el.getBoundingClientRect().width;
		const containerWidth = container.getBoundingClientRect().width;

		if (textWidth <= 0 || containerWidth <= 0) return;

		const distance = containerWidth + textWidth;

		let pixelsPerSecond = 50;
		if (containerWidth >= 768) pixelsPerSecond = 120;
		else if (containerWidth >= 500) pixelsPerSecond = 80;

		const duration = Math.max(12, Math.ceil(distance / pixelsPerSecond));

		mkMpD1.style.setProperty('--mk-mp-d1-marquee-duration', `${duration}s`);

		mkMpD1.style.setProperty('--mk-mp-move-x', `${containerWidth}px`);
		mkMpD1.style.setProperty('--mk-mp-move-x-rtl', `${containerWidth}px`);
	};
	// Recalculate with better timing and fallbacks
	const mkMpD1ScheduleMarqueeUpdate = () => {
		if (mkMpD1CarTitleText) {
			// Reset animation to restart from beginning
			mkMpD1CarTitleText.style.animation = 'none';

			// First update after short delay for DOM stability
			setTimeout(() => {
				mkMpD1UpdateMarqueeDuration();
				// Restore animation
				mkMpD1CarTitleText.style.animation = '';
			}, 100);

			// Second update after layout stabilization
			setTimeout(mkMpD1UpdateMarqueeDuration, 300);
			// Third update for any lingering layout shifts
			setTimeout(mkMpD1UpdateMarqueeDuration, 800);
		}
	};

	const mkMpD1speedBtn = document.getElementById("mk-mp-d1-speed-btn");
	if (mkMpD1speedBtn) {
		mkMpD1speedBtn.addEventListener("click", mkMpD1CycleSpeed);
	}
	if (mkMpD1CarSpeed) {
		mkMpD1CarSpeed.addEventListener('click', mkMpD1CycleSpeed);
	}

	const mkMpD1SetAutoplayState = (enabled) => {
		mkMpD1CarModeAutoplay = enabled;
		if (mkMpD1CarAutoplay) {
			const onLabel = mkMpD1CarAutoplay.dataset.onLabel || 'Autoplay On';
			const offLabel = mkMpD1CarAutoplay.dataset.offLabel || 'Autoplay Off';
			const sliderIcon = mkMpD1CarAutoplay.querySelector('.mk-mp-d1-car-autoplay-thumb i');
			if (sliderIcon) {
				sliderIcon.className = enabled ? 'fas fa-play-circle' : 'fas fa-pause-circle';
			}
			mkMpD1CarAutoplay.setAttribute('aria-label', enabled ? onLabel : offLabel);
			mkMpD1CarAutoplay.setAttribute('aria-pressed', enabled ? 'true' : 'false');
			mkMpD1CarAutoplay.classList.toggle('is-active', enabled);
		}
		if (mkMpD1CarModeConfig.rememberAutoplay) {
			try {
				localStorage.setItem('mk_mp_d1_car_autoplay', enabled ? '1' : '0');
			} catch (e) {
				// Ignore private mode or storage errors.
			}
		} else {
			try {
				localStorage.removeItem('mk_mp_d1_car_autoplay');
			} catch (e) {
				// Ignore private mode or storage errors.
			}
		}
	};

	const mkMpD1TryFullscreen = () => {
		const root = mkMpD1;
		if (!root || !root.requestFullscreen) {
			return;
		}
		root.requestFullscreen().catch(() => {
			// Some devices block fullscreen unless user gesture constraints are met.
		});
	};

	const mkMpD1ExitFullscreen = () => {
		if (document.fullscreenElement && document.exitFullscreen) {
			document.exitFullscreen().catch(() => {});
		}
	};

	const mkMpD1SetCarMode = (active) => {
		mkMpD1CarModeActive = active;
		mkMpD1.classList.toggle('mk-mp-car-mode-active', active);
		document.body.classList.toggle('mk-mp-d1-car-mode-lock', active);
		if (mkMpD1CarModeRoot) {
			mkMpD1CarModeRoot.setAttribute('aria-hidden', active ? 'false' : 'true');
		}
		if (mkMpD1CarModeToggle) {
			mkMpD1CarModeToggle.classList.toggle('is-active', active);
		}
		if (active) {
			// ...existing code...
			if (mkMpD1CarProgressFill && mkMpD1Audio.duration) {
				mkMpD1CarProgressFill.style.width = `${(mkMpD1Audio.currentTime / mkMpD1Audio.duration) * 100}%`;
			}
			if (mkMpD1CarTimeCurrent) {
				mkMpD1CarTimeCurrent.textContent = mkMpD1FormatTime(mkMpD1Audio.currentTime);
			}
			if (mkMpD1CarTimeDuration && mkMpD1Audio.duration && !isNaN(mkMpD1Audio.duration)) {
				mkMpD1CarTimeDuration.textContent = mkMpD1FormatTime(mkMpD1Audio.duration);
			}
			if (mkMpD1CarModeConfig.autoFullscreen) {
				mkMpD1TryFullscreen();
			}
			if (mkMpD1CarPlayPause) {
				mkMpD1CarPlayPause.focus();
			}
			// Calculate marquee duration when entering car mode
			mkMpD1ScheduleMarqueeUpdate();
		} else {
			if (mkMpD1CarModeConfig.autoFullscreen) {
				mkMpD1ExitFullscreen();
			}
			if (mkMpD1CurrentAudioPostUrl && !mkMpD1IsViewingCurrentAudioPost()) {
				mkMpD1GoToPost(mkMpD1CurrentAudioPostUrl);
			}
		}
	};

	if (mkMpD1CarModeToggle) {
		mkMpD1CarModeToggle.addEventListener('click', () => {
			mkMpD1SetCarMode(!mkMpD1CarModeActive);
		});
	}
	if (mkMpD1CarOff) {
		mkMpD1CarOff.addEventListener('click', () => {
			mkMpD1SetCarMode(false);
		});
	}
	if (mkMpD1CarPrev) {
		mkMpD1CarPrev.addEventListener('click', () => mkMpD1LoadPostInPlace(mkMpD1PrevPostUrl, { autoplay: true }));
	}
	if (mkMpD1CarNext) {
		mkMpD1CarNext.addEventListener('click', () => mkMpD1LoadPostInPlace(mkMpD1NextPostUrl, { autoplay: true }));
	}
	if (mkMpD1CarAutoplay) {
		mkMpD1CarAutoplay.addEventListener('click', () => mkMpD1SetAutoplayState(!mkMpD1CarModeAutoplay));
	}

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && mkMpD1CarModeActive && mkMpD1CarModeConfig.exitOnEscape) {
			mkMpD1SetCarMode(false);
		}
	});

	document.addEventListener('fullscreenchange', () => {
		if (!document.fullscreenElement && mkMpD1CarModeActive && mkMpD1CarModeConfig.exitOnFullscreenExit) {
			mkMpD1SetCarMode(false);
		}
	});

	mkMpD1UpdateNavigationButtons();
	mkMpD1SyncSpeedIndexFromAudio();
	let mkMpD1InitialAutoplay = mkMpD1CarModeConfig.autoplayDefault;
	if (mkMpD1CarModeConfig.rememberAutoplay) {
		try {
			const savedAutoplay = localStorage.getItem('mk_mp_d1_car_autoplay');
			if (savedAutoplay === '0' || savedAutoplay === '1') {
				mkMpD1InitialAutoplay = savedAutoplay === '1';
			}
		} catch (e) {
			// Ignore private mode or storage errors.
		}
	}
	mkMpD1SetAutoplayState(mkMpD1InitialAutoplay);
	if (mkMpD1VolumeControl) {
		mkMpD1VolumeControl.style.setProperty('--mk-mp-d1-volume-percentage', `${mkMpD1VolumeControl.value * 100}%`);
	}

	// ---------------------------------------------------------------- More listeners
	// 1) "Continue listening": remember where a reader stopped and start from there next time.
	// 2) A short attention pulse on the play button for readers who have not played yet.
	(function () {
		const POS_KEY = (id) => 'mk_mp_pos_' + id;
		const titleEl = mkMpD1.querySelector('.mk-mp-d1-title');
		const baseTitle = titleEl ? titleEl.textContent : '';
		const resumeLabel = mkMpD1.dataset.resumeLabel || '';
		let lastSaved = 0;
		let resumedFor = null;

		const read = (key) => { try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; } };
		const write = (key, val) => { try { if (val === null) localStorage.removeItem(key); else localStorage.setItem(key, JSON.stringify(val)); } catch (e) { /* private mode */ } };
		const postId = () => mkMpD1.dataset.postId || '';
		// Settings → "Continue listening" off: no saved positions at all.
		const resumeOn = mkMpD1.dataset.resume !== '0';
		const LAST_KEY = 'mk_mp_last';
		// "Was playing when the page closed" (shared with ats-listen.js): resume by itself if the
		// same article comes back within AUTO_MS (a refresh, or the next page the reader opened).
		const AUTO_KEY = 'mk_mp_autoplay';
		const AUTO_MS = 30000;

		// Count visits (a gap of 30+ minutes starts a new one), so the "suggested listening"
		// popup of other pages (ats-listen.js) knows a returning visitor who lands on articles.
		(() => {
			const v = read('ats_visits') || { n: 0, last: 0 };
			const now = Date.now();
			if (now - (v.last || 0) > 30 * 60 * 1000) v.n = (v.n || 0) + 1;
			v.last = now;
			write('ats_visits', v);
		})();

		// The article a reader left unfinished, offered on other pages of the site (see ats-listen.js).
		const saveLast = (id, t, d) => {
			const a = window.atsmoknahAnalytics || {};
			// Car mode may have moved on to another article: its title is in mkMpD1CarModeTitle.
			const title = (mkMpD1CarModeTitle || mkMpD1.dataset.articleTitle || '').trim();
			if (!title || !mkMpD1Audio.currentSrc) return;
			write(LAST_KEY, {
				id: parseInt(id, 10), t: Math.floor(t), d: Math.round(d), at: Date.now(),
				title: title, url: mkMpD1CurrentAudioPostUrl || window.location.href.split('#')[0],
				audio: mkMpD1Audio.currentSrc, token: a.trackToken || '', voice: a.voiceId || ''
			});
		};
		const clearLast = (id) => {
			const last = read(LAST_KEY);
			if (last && String(last.id) === String(id)) write(LAST_KEY, null);
		};

		const savePosition = () => {
			if (!resumeOn) return;
			const id = postId();
			const d = mkMpD1Audio.duration;
			const t = mkMpD1Audio.currentTime || 0;
			if (!id || !d || !isFinite(d)) return;
			// Nothing worth resuming at the very start or in the last 15 seconds.
			if (t < 10 || t > d - 15) { write(POS_KEY(id), null); if (t > d - 15) clearLast(id); return; }
			write(POS_KEY(id), { t: Math.floor(t), at: Date.now() });
			saveLast(id, t, d);
		};

		const restorePosition = () => {
			if (!resumeOn) return;
			const id = postId();
			if (!id || resumedFor === id || !mkMpD1Audio.paused) return;
			resumedFor = id;
			const saved = read(POS_KEY(id));
			const d = mkMpD1Audio.duration;
			if (!saved || !d || !isFinite(d)) { if (titleEl && mkMpD1.classList.contains('mk-mp-has-resume')) { titleEl.textContent = baseTitle; mkMpD1.classList.remove('mk-mp-has-resume'); } return; }
			if (Date.now() - (saved.at || 0) > 60 * 24 * 3600 * 1000 || saved.t < 10 || saved.t > d - 15) { write(POS_KEY(id), null); return; }
			try { mkMpD1Audio.currentTime = saved.t; } catch (e) { return; }
			if (titleEl && resumeLabel && !mkMpD1.classList.contains('mk-mp-car-mode-active')) {
				titleEl.textContent = resumeLabel + ' · ' + mkMpD1FormatTime(saved.t);
				mkMpD1.classList.add('mk-mp-has-resume');
			}
			// It was playing a moment ago (page refreshed, or opened from the bottom player of
			// another page): carry on by itself. Browsers that block sound without a tap leave
			// the player ready at the right second, labelled "Continue listening · 2:14".
			const auto = read(AUTO_KEY);
			write(AUTO_KEY, null);
			if (auto && String(auto.id) === String(id) && Date.now() - (auto.at || 0) < AUTO_MS) {
				mkMpD1Play();
			}
		};

		if (mkMpD1Audio.readyState >= 1) restorePosition();
		mkMpD1Audio.addEventListener('loadedmetadata', restorePosition);
		mkMpD1Audio.addEventListener('timeupdate', () => {
			const now = Date.now();
			if (now - lastSaved > 5000) { lastSaved = now; savePosition(); }
		});
		mkMpD1Audio.addEventListener('pause', savePosition);
		mkMpD1Audio.addEventListener('ended', () => { write(POS_KEY(postId()), null); clearLast(postId()); });
		mkMpD1Audio.addEventListener('emptied', () => { resumedFor = null; });
		window.addEventListener('pagehide', () => {
			if (mkMpD1Audio.paused) return;
			savePosition();
			if (resumeOn && postId()) write(AUTO_KEY, { id: parseInt(postId(), 10), at: Date.now() });
		});

		mkMpD1Audio.addEventListener('play', () => {
			mkMpD1.classList.remove('mk-mp-attract');
			if (titleEl && mkMpD1.classList.contains('mk-mp-has-resume')) {
				titleEl.textContent = baseTitle;
				mkMpD1.classList.remove('mk-mp-has-resume');
			}
		});

		// Pulse the play button a few times, once, if the reader has not started the audio yet.
		const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (!reduceMotion) {
			setTimeout(() => {
				if (mkMpD1Audio.paused && mkMpD1Audio.currentTime === 0) mkMpD1.classList.add('mk-mp-attract');
			}, 2500);
		}
	})();

	// 3) The floating button (pinned player scrolled out of view) says "Listen · 4 min" until the
	//    audio first starts, then it is the usual round play / pause button.
	(function () {
		const btn = mkMpD1FloatingStopButton;
		const labelEl = document.getElementById('mk-mp-d1-floating-label');
		if (!btn || !labelEl) return;
		btn.classList.add('has-label');

		const refresh = () => {
			const listen = mkMpD1.dataset.listenLabel || labelEl.textContent;
			const time = mkMpD1ListenTimeEl ? mkMpD1ListenTimeEl.textContent.trim() : '';
			labelEl.textContent = time ? `${listen} · ${time}` : listen;
			if (!btn.classList.contains('is-started')) btn.setAttribute('aria-label', labelEl.textContent);
		};

		mkMpD1Audio.addEventListener('play', () => btn.classList.add('is-started'));
		mkMpD1.addEventListener('mk-mp-listen-time', refresh);
		refresh();
	})();
	// Initialize marquee animation duration
	if (mkMpD1CarTitleText) {
		mkMpD1ScheduleMarqueeUpdate();

		// Recalculate on window resize or orientation change
		window.addEventListener('resize', mkMpD1ScheduleMarqueeUpdate);
		window.addEventListener('orientationchange', mkMpD1ScheduleMarqueeUpdate);

		// Also observer for visibility changes (tab switching, fullscreen etc)
		if (typeof MutationObserver !== 'undefined') {
			const mkMpD1MarqueeObserver = new MutationObserver(() => {
				mkMpD1ScheduleMarqueeUpdate();
			});
			mkMpD1MarqueeObserver.observe(mkMpD1CarTitleText, {
				characterData: true,
				subtree: true,
				childList: true
			});
		}
	}
});
