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
	const mkMpD1FollowBtn = document.getElementById('mk-mp-d1-follow-btn');
	const mkMpD1ThemeToggle = document.getElementById('mk-mp-d1-theme-toggle');
	const mkMpD1IconOverrides = window.mkMpD1IconOverrides = window.mkMpD1IconOverrides || {};
			 const atsMoknahPublishedPreset = window.atsMoknahPublishedPreset || {};
	const iconClass = (key, fallback) => mkMpD1IconOverrides[key] || fallback;

	if (!mkMpD1 || !mkMpD1Audio) return;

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

	const updatePinState = (isPinned) => {
		mkMpD1.classList.toggle('mk-mp-pinned', isPinned);
		mkMpD1.classList.toggle('mk-mp-unpinned', !isPinned);
		if (mkMpD1PinToggle) {
			mkMpD1PinToggle.classList.toggle('is-active', isPinned);
		}
		localStorage.setItem('mk_mp_d1_pin_state', isPinned ? 'pinned' : 'unpinned');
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

// Update Progress Bar and Time Displays
	mkMpD1Audio.addEventListener('timeupdate', () => {
		if (mkMpD1Audio.duration) {
			const percentage = (mkMpD1Audio.currentTime / mkMpD1Audio.duration) * 100;
			mkMpD1ProgressBar.value = percentage;
			mkMpD1ProgressBar.style.setProperty('--mk-mp-d1-progress-percentage', `${percentage}%`);
		}
		mkMpD1CurrentTimeDisplay.textContent = mkMpD1FormatTime(mkMpD1Audio.currentTime);
		mkMpD1UpdateVisualizer();
	});

	const mkMpD1UpdateDuration = () => {
		// Ensure duration is a valid number before updating
		if (mkMpD1Audio.duration && !isNaN(mkMpD1Audio.duration)) {
			mkMpD1DurationDisplay.textContent = mkMpD1FormatTime(mkMpD1Audio.duration);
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
		mkMpD1PlayPauseButton.innerHTML = mkMpD1Audio.paused
			? `<i class="${iconClass('play', 'fas fa-play')}"></i>`
			: `<i class="${iconClass('pause', 'fas fa-pause')}"></i>`;
	};

	mkMpD1Audio.addEventListener('play', mkMpD1UpdatePlayPauseButton);
	mkMpD1Audio.addEventListener('pause', mkMpD1UpdatePlayPauseButton);

	mkMpD1PlayPauseButton.addEventListener('click', () => {
		if (mkMpD1Audio.paused) {
			mkMpD1Audio.play();
		} else {
			mkMpD1Audio.pause();
		}
	});

	mkMpD1ProgressBar.addEventListener('input', (e) => {
		const percentage = e.target.value;
		mkMpD1ProgressBar.style.setProperty('--mk-mp-d1-progress-percentage', `${percentage}%`);
		mkMpD1Audio.currentTime = (percentage / 100) * mkMpD1Audio.duration;
	});

	mkMpD1VolumeControl.addEventListener('input', (e) => {
		const volumeValue = e.target.value;
		const percentage = volumeValue * 100;
		mkMpD1VolumeControl.style.setProperty('--mk-mp-d1-volume-percentage', `${percentage}%`);
		mkMpD1Audio.volume = volumeValue;
		mkMpD1UpdateVolumeIcon(volumeValue);
	});

	const mkMpD1UpdateVolumeIcon = (volume) => {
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
	mkMpD1VolumeIcon.addEventListener('click', () => {
		mkMpD1Audio.muted = !mkMpD1Audio.muted;
		if (mkMpD1Audio.muted) {
			mkMpD1VolumeIcon.className = `mk-mp-d1-volume-icon ${iconClass('volumeMute', 'fas fa-volume-mute')}`;
		} else {
			mkMpD1UpdateVolumeIcon(mkMpD1VolumeControl.value);
		}
	});

	const mkMpD1speeds = [0.5, 0.75, 1, 1.25, 1.5, 1.75, 2];
	let mkMpD1currentSpeedIndex = 2; // 1×

	const mkMpD1speedBtn = document.getElementById("mk-mp-d1-speed-btn");
	if (mkMpD1speedBtn) {

		mkMpD1speedBtn.addEventListener("click", function () {
			mkMpD1currentSpeedIndex = (mkMpD1currentSpeedIndex + 1) % mkMpD1speeds.length;
			const mkMpD1newSpeed = mkMpD1speeds[mkMpD1currentSpeedIndex];
			mkMpD1Audio.playbackRate = mkMpD1newSpeed;
			mkMpD1speedBtn.textContent = mkMpD1newSpeed + "×";
		});
	}
});