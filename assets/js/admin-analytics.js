document.addEventListener('DOMContentLoaded', function () {
	const firstById = (...ids) => {
		for (let i = 0; i < ids.length; i += 1) {
			const el = document.getElementById(ids[i]);
			if (el) return el;
		}
		return null;
	};

	const form = firstById('ats-filter-form', 'ats-analytics-filters');
	const groupSelect = document.getElementById('ats-group-select');
	const presetSelect = firstById('ats-preset-range', 'ats-range-select');
	const fromInput = firstById('ats-from', 'ats-date-from');
	const toInput = firstById('ats-to', 'ats-date-to');
	// Support both the overview tab (ats-date-range) and heatmap tab (ats-heatmap-range-display)
	const rangeDisplay = document.getElementById('ats-date-range') || document.getElementById('ats-heatmap-range-display');
	const openRangeBtn = document.getElementById('ats-open-range');
	const clearDatesBtn = document.getElementById('ats-clear-dates');
	const dateError = document.getElementById('ats-date-error');
	// Support both the overview tab (ats-custom-dates) and heatmap tab (ats-heatmap-custom-dates)
	const customDatesWrap = document.getElementById('ats-custom-dates') || document.getElementById('ats-heatmap-custom-dates');

	const setDateError = (message) => {
		if (dateError) {
			dateError.textContent = message || '';
		}
		if (rangeDisplay) {
			rangeDisplay.setAttribute('aria-invalid', message ? 'true' : 'false');
		}
	};

	const setCustomMode = (enabled) => {
		if (!customDatesWrap) return;
		customDatesWrap.classList.toggle('is-active', !!enabled);
	};

	const formatDisplay = () => {
		if (!rangeDisplay || !fromInput || !toInput) return;
		rangeDisplay.value = (fromInput.value && toInput.value)
			? (fromInput.value + ' to ' + toInput.value)
			: '';
	};

	let rangePicker = null;
	if (window.flatpickr && rangeDisplay && fromInput && toInput && presetSelect) {
		rangePicker = window.flatpickr(rangeDisplay, {
			mode: 'range',
			dateFormat: 'Y-m-d',
			maxDate: 'today',
			allowInput: false,
			defaultDate: (fromInput.value && toInput.value) ? [fromInput.value, toInput.value] : [],
			onClose: (selectedDates) => {
				if (selectedDates.length !== 2) return;
				fromInput.value = rangePicker.formatDate(selectedDates[0], 'Y-m-d');
				toInput.value = rangePicker.formatDate(selectedDates[1], 'Y-m-d');
				presetSelect.value = 'custom';
				setCustomMode(true);
				setDateError('');
				formatDisplay();
				if (form) {
					form.submit();
				}
			},
		});
	}

	if (openRangeBtn) {
		openRangeBtn.addEventListener('click', () => {
			if (presetSelect) {
				presetSelect.value = 'custom';
			}
			setCustomMode(true);
			setDateError('');
			if (rangePicker) {
				rangePicker.open();
			}
		});
	}

	if (groupSelect && form) {
		groupSelect.addEventListener('change', () => {
			form.submit();
		});
	}

	if (presetSelect && form) {
		presetSelect.addEventListener('change', () => {
			const range = presetSelect.value || 'all';
			setDateError('');

			if (range === 'custom') {
				setCustomMode(true);
				if (rangePicker) {
					rangePicker.open();
				}
				return;
			}

			if (fromInput) fromInput.value = '';
			if (toInput) toInput.value = '';
			if (rangePicker) rangePicker.clear();
			setCustomMode(false);
			formatDisplay();
			form.submit();
		});
	}

	if (clearDatesBtn && presetSelect) {
		clearDatesBtn.addEventListener('click', () => {
			if (fromInput) fromInput.value = '';
			if (toInput) toInput.value = '';
			presetSelect.value = 'all';
			if (rangePicker) rangePicker.clear();
			setCustomMode(false);
			setDateError('');
			formatDisplay();
		});
	}

	if (form && fromInput && toInput && presetSelect) {
		form.addEventListener('submit', (e) => {
			const hasFrom = fromInput.value !== '';
			const hasTo = toInput.value !== '';
			if (hasFrom !== hasTo) {
				e.preventDefault();
				setDateError('Please select both start and end dates.');
				return;
			}
			if (hasFrom && hasTo && fromInput.value > toInput.value) {
				e.preventDefault();
				setDateError('Start date must be before end date.');
				return;
			}
			if (hasFrom && hasTo) {
				presetSelect.value = 'custom';
				setCustomMode(true);
			}
			setDateError('');
		});
	}

	setCustomMode(!!(presetSelect && presetSelect.value === 'custom'));
	formatDisplay();

	const heatmapSearchInput = document.getElementById('ats-heatmap-post-search');
	const heatmapPostIdInput = document.getElementById('ats-post-select');
	const heatmapSelectedLabel = document.getElementById('ats-heatmap-selected-post');
	const heatmapResults = document.getElementById('ats-heatmap-search-results');
	const heatmapConfig = window.atsMoknahAnalyticsAdmin || {};
	if (heatmapSearchInput && heatmapPostIdInput && heatmapResults && heatmapConfig.ajaxUrl && heatmapConfig.heatmapSearchNonce) {
		let searchPage = 1;
		let currentQuery = '';
		let hasMore = false;
		let isLoading = false;

		const showResults = () => heatmapResults.classList.add('is-active');
		const hideResults = () => heatmapResults.classList.remove('is-active');
		const text = (key, fallback) => (heatmapConfig.i18n && heatmapConfig.i18n[key]) ? heatmapConfig.i18n[key] : fallback;
		let heatmapPostError = document.getElementById('ats-heatmap-post-error');
		if (!heatmapPostError) {
			heatmapPostError = document.createElement('div');
			heatmapPostError.id = 'ats-heatmap-post-error';
			heatmapPostError.className = 'description';
			heatmapPostError.style.color = '#b32d2e';
			heatmapSearchInput.insertAdjacentElement('afterend', heatmapPostError);
		}
		const setPostSelectionError = (message) => {
			heatmapPostError.textContent = message || '';
			heatmapSearchInput.setAttribute('aria-invalid', message ? 'true' : 'false');
		};

		const renderItems = (items, append) => {
			if (!append) {
				heatmapResults.innerHTML = '';
			}
			if (!items.length && !append) {
				heatmapResults.innerHTML = '<div class="ats-heatmap-search-item">' + text('noResults', 'No posts found.') + '</div>';
				showResults();
				return;
			}

			items.forEach((item) => {
				const btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'ats-heatmap-search-item';
				btn.textContent = item.text;
				btn.addEventListener('click', () => {
					heatmapPostIdInput.value = String(item.id);
					if (heatmapSelectedLabel) {
						heatmapSelectedLabel.textContent = item.text;
					}
					heatmapSearchInput.value = item.text;
					setPostSelectionError('');
					hideResults();
				});
				heatmapResults.appendChild(btn);
			});
		};

		const renderLoadMore = () => {
			const existing = heatmapResults.querySelector('.ats-heatmap-search-more');
			if (existing) existing.remove();
			if (!hasMore) return;
			const more = document.createElement('button');
			more.type = 'button';
			more.className = 'button ats-heatmap-search-more';
			more.textContent = text('loadMore', 'Load more results');
			more.addEventListener('click', () => {
				if (!isLoading) {
					loadPosts(currentQuery, searchPage + 1, true);
				}
			});
			heatmapResults.appendChild(more);
		};

		const loadPosts = (query, page, append) => {
			isLoading = true;
			if (!append) {
				heatmapResults.innerHTML = '<div class="ats-heatmap-search-item">' + text('searching', 'Searching…') + '</div>';
				showResults();
			}
			const url = new URL(heatmapConfig.ajaxUrl, window.location.origin);
			url.searchParams.set('action', 'ats_moknah_heatmap_search_posts');
			url.searchParams.set('nonce', heatmapConfig.heatmapSearchNonce);
			url.searchParams.set('q', query);
			url.searchParams.set('page', String(page));

			fetch(url.toString(), { credentials: 'same-origin' })
				.then((res) => res.json())
				.then((data) => {
					if (!data || !data.success || !data.data) {
						throw new Error('invalid');
					}
					searchPage = data.data.page || page;
					hasMore = !!data.data.has_more;
					renderItems(Array.isArray(data.data.results) ? data.data.results : [], append);
					renderLoadMore();
					showResults();
				})
				.catch(() => {
					heatmapResults.innerHTML = '<div class="ats-heatmap-search-item">' + text('noResults', 'No posts found.') + '</div>';
					showResults();
				})
				.finally(() => {
					isLoading = false;
				});
		};

		const handleSearchInputChange = () => {
			const query = heatmapSearchInput.value.trim();
			currentQuery = query;
			heatmapPostIdInput.value = '';
			if (heatmapSelectedLabel) {
				heatmapSelectedLabel.textContent = text('noPostSelected', 'No post selected');
			}
			setPostSelectionError('');
			if (query.length > 0 && query.length < 2) {
				heatmapResults.innerHTML = '<div class="ats-heatmap-search-item">' + text('searchHint', 'Type at least 2 characters to search any post.') + '</div>';
				showResults();
				return;
			}
			loadPosts(query, 1, false);
		};

		heatmapSearchInput.addEventListener('input', handleSearchInputChange);
		heatmapSearchInput.addEventListener('change', handleSearchInputChange);

		if (form) {
			form.addEventListener('submit', (e) => {
				const searchText = heatmapSearchInput.value.trim();
				const selectedPostId = heatmapPostIdInput.value.trim();
				if (searchText !== '' && selectedPostId === '') {
					e.preventDefault();
					setPostSelectionError('Select a post in search results.');
					heatmapSearchInput.focus();
					return;
				}
				setPostSelectionError('');
			});
		}

		document.addEventListener('click', (event) => {
			if (!heatmapResults.contains(event.target) && event.target !== heatmapSearchInput) {
				hideResults();
			}
		});
	}

	// ── Heatmap canvas chart ────────────────────────────────────────────────
	(function () {
		const data = window.atsMoknahHeatmapData;
		if (!data || !data.heatmap) return;

		const canvas = document.getElementById('ats-heatmap-canvas');
		const tooltip = document.getElementById('ats-heatmap-tooltip');
		const wrap = document.getElementById('ats-heatmap-chart-wrap');
		if (!canvas || !wrap) return;

		const bucketSize   = data.bucket_size   || 5;
		const duration     = data.duration       || 0;
		const maxListeners = Math.max(1, data.max_listeners || 1);

		// Build ordered bucket array
		const buckets = [];
		for (let t = 0; t <= duration; t += bucketSize) {
			buckets.push({ time: t, count: Number(data.heatmap[t]) || 0 });
		}
		if (!buckets.length) return;

		const PAD        = { top: 20, right: 20, bottom: 46, left: 54 };
		const GRID_STEPS = 4;
		const CHART_H_CSS = 300;
		const FONT        = '11px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';

		const fmtTime = (sec) => {
			const m = Math.floor(sec / 60);
			const s = sec % 60;
			return m + ':' + String(s).padStart(2, '0');
		};

		let raf      = null;
		let hoverIdx = -1;

		const scheduleRedraw = () => {
			if (raf) cancelAnimationFrame(raf);
			raf = requestAnimationFrame(draw);
		};

		const draw = () => {
			const dpr  = window.devicePixelRatio || 1;
			const cssW = wrap.clientWidth - 40; // account for padding-x on wrap

			canvas.style.width  = cssW + 'px';
			canvas.style.height = CHART_H_CSS + 'px';
			canvas.width        = Math.round(cssW * dpr);
			canvas.height       = Math.round(CHART_H_CSS * dpr);

			const ctx = canvas.getContext('2d');
			ctx.scale(dpr, dpr);

			const chartW = cssW - PAD.left - PAD.right;
			const chartH = CHART_H_CSS - PAD.top - PAD.bottom;

			// Background
			ctx.fillStyle = '#f9fafb';
			ctx.fillRect(0, 0, cssW, CHART_H_CSS);

			// Chart area
			ctx.fillStyle = '#ffffff';
			ctx.fillRect(PAD.left, PAD.top, chartW, chartH);

			// ── Y-axis grid + labels ──────────────────────────────────────
			ctx.font      = FONT;
			ctx.textAlign = 'right';
			ctx.fillStyle = '#8c8f94';

			for (let i = 0; i <= GRID_STEPS; i++) {
				const pct  = i / GRID_STEPS;
				const y    = PAD.top + chartH - pct * chartH;
				const label = Math.round(pct * 100) + '%';

				ctx.strokeStyle = i === 0 ? '#dcdcde' : '#e8e8e8';
				ctx.lineWidth   = 1;
				ctx.beginPath();
				ctx.moveTo(PAD.left, y);
				ctx.lineTo(PAD.left + chartW, y);
				ctx.stroke();

				ctx.fillStyle    = '#8c8f94';
				ctx.textBaseline = 'middle';
				ctx.fillText(label, PAD.left - 6, y);
			}

			// ── Bars ──────────────────────────────────────────────────────
			const n    = buckets.length;
			const barW = chartW / n;

			buckets.forEach((b, i) => {
				const pct   = b.count / maxListeners;
				const barH  = pct * chartH;
				if (barH < 1) return;

				const x     = PAD.left + i * barW;
				const y     = PAD.top + chartH - barH;
				const hue   = pct * 120; // 0=red … 120=green
				const alpha = i === hoverIdx ? 1 : 0.80;

				ctx.fillStyle = `hsla(${hue}, 85%, 44%, ${alpha})`;
				ctx.fillRect(x + 0.5, y, Math.max(barW - 1, 0.5), barH);
			});

			// ── Hover column highlight ────────────────────────────────────
			if (hoverIdx >= 0 && hoverIdx < n) {
				const x = PAD.left + hoverIdx * barW;
				ctx.fillStyle = 'rgba(0,0,0,0.04)';
				ctx.fillRect(x, PAD.top, barW, chartH);
			}

			// ── Retention curve line ──────────────────────────────────────
			ctx.beginPath();
			ctx.strokeStyle = 'rgba(34, 113, 177, 0.9)';
			ctx.lineWidth   = 2;
			ctx.lineJoin    = 'round';
			ctx.lineCap     = 'round';

			buckets.forEach((b, i) => {
				const pct = b.count / maxListeners;
				const x   = PAD.left + i * barW + barW / 2;
				const y   = PAD.top + chartH - pct * chartH;
				if (i === 0) ctx.moveTo(x, y);
				else         ctx.lineTo(x, y);
			});
			ctx.stroke();

			// ── X-axis labels ─────────────────────────────────────────────
			const maxLabels = Math.floor(chartW / 50); // ~50px per label
			const labelStep = Math.max(1, Math.floor(n / maxLabels));

			ctx.fillStyle    = '#8c8f94';
			ctx.textAlign    = 'center';
			ctx.textBaseline = 'top';
			ctx.font         = FONT;

			buckets.forEach((b, i) => {
				if (i % labelStep !== 0 && i !== n - 1) return;
				const x = PAD.left + i * barW + barW / 2;
				const y = PAD.top + chartH + 8;
				ctx.fillText(fmtTime(b.time), x, y);
			});

			// ── Axis borders ──────────────────────────────────────────────
			ctx.strokeStyle = '#dcdcde';
			ctx.lineWidth   = 1;
			ctx.beginPath();
			ctx.moveTo(PAD.left, PAD.top);
			ctx.lineTo(PAD.left, PAD.top + chartH);
			ctx.lineTo(PAD.left + chartW, PAD.top + chartH);
			ctx.stroke();
		};

		// ── Tooltip ────────────────────────────────────────────────────────
		const showTooltip = (idx, clientX, clientY) => {
			if (!tooltip || idx < 0 || idx >= buckets.length) {
				if (tooltip) tooltip.style.display = 'none';
				return;
			}
			const b   = buckets[idx];
			const pct = Math.round((b.count / maxListeners) * 100);
			tooltip.innerHTML = '<strong>' + fmtTime(b.time) + '</strong>'
				+ '<br>' + b.count + ' listener' + (b.count !== 1 ? 's' : '') + ' &middot; ' + pct + '%';
			tooltip.style.display = 'block';

			const rect = wrap.getBoundingClientRect();
			let tx = clientX - rect.left + 14;
			let ty = clientY - rect.top  - 44;
			if (tx + 160 > wrap.clientWidth) tx = clientX - rect.left - 160;
			if (ty < 0) ty = clientY - rect.top + 14;
			tooltip.style.left = tx + 'px';
			tooltip.style.top  = ty + 'px';
		};

		canvas.addEventListener('mousemove', (e) => {
			const rect  = canvas.getBoundingClientRect();
			const cssW  = wrap.clientWidth - 40;
			const barW  = (cssW - PAD.left - PAD.right) / buckets.length;
			const x     = e.clientX - rect.left - PAD.left;
			const idx   = Math.min(buckets.length - 1, Math.max(0, Math.floor(x / barW)));

			if (idx !== hoverIdx) {
				hoverIdx = idx;
				scheduleRedraw();
			}
			showTooltip(idx, e.clientX, e.clientY);
		});

		canvas.addEventListener('mouseleave', () => {
			hoverIdx = -1;
			if (tooltip) tooltip.style.display = 'none';
			scheduleRedraw();
		});

		// ── Responsive resize ──────────────────────────────────────────────
		let resizeTimer = null;
		if (window.ResizeObserver) {
			new ResizeObserver(() => {
				clearTimeout(resizeTimer);
				resizeTimer = setTimeout(scheduleRedraw, 80);
			}).observe(wrap);
		} else {
			window.addEventListener('resize', () => {
				clearTimeout(resizeTimer);
				resizeTimer = setTimeout(scheduleRedraw, 80);
			});
		}

		scheduleRedraw();
	}());
	// ── End heatmap canvas chart ─────────────────────────────────────────

	const table = document.querySelector('.ats-analytics-table');
	if (!table) return;

	const getCellValue = (tr, idx, type) => {
		const cell = tr.children[idx];
		if (!cell) return type === 'text' ? '' : 0;
		// Numbers carry their raw value: the shown text is localized ("٢٢٬٢٦٠", "4 h 20 min").
		if (type !== 'text' && cell.dataset.value !== undefined) return parseFloat(cell.dataset.value) || 0;
		const text = cell.innerText.trim();
		if (type === 'int') return parseInt(text.replace(/,/g, ''), 10) || 0;
		if (type === 'float') return parseFloat(text.replace(/[,%]/g, '')) || 0;
		return text.toLowerCase();
	};

	table.querySelectorAll('th[data-sort]').forEach((th, idx) => {
		th.dataset.order = 'none';
		th.addEventListener('click', () => {
			const type = th.dataset.sort;
			const tbody = table.querySelector('tbody');
			if (!tbody) return;
			const rows = Array.from(tbody.querySelectorAll('tr'));

			table.querySelectorAll('th[data-sort]').forEach((h) => {
				if (h !== th) {
					h.dataset.order = 'none';
					h.classList.remove('ats-sorted-asc', 'ats-sorted-desc');
					h.removeAttribute('aria-sort');
				}
			});

			th.dataset.order = th.dataset.order === 'asc' ? 'desc' : 'asc';
			const order = th.dataset.order;

			rows.sort((a, b) => {
				const va = getCellValue(a, idx, type);
				const vb = getCellValue(b, idx, type);
				if (va < vb) return order === 'asc' ? -1 : 1;
				if (va > vb) return order === 'asc' ? 1 : -1;
				return 0;
			});

			th.classList.remove('ats-sorted-asc', 'ats-sorted-desc');
			th.classList.add(order === 'asc' ? 'ats-sorted-asc' : 'ats-sorted-desc');
			th.setAttribute('aria-sort', order === 'asc' ? 'ascending' : 'descending');

			tbody.innerHTML = '';
			rows.forEach((r) => tbody.appendChild(r));
		});
	});
});

