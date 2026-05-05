document.addEventListener('DOMContentLoaded', function () {
	const form = document.getElementById('ats-filter-form');
	const groupSelect = document.getElementById('ats-group-select');
	const presetSelect = document.getElementById('ats-preset-range');
	const fromInput = document.getElementById('ats-from');
	const toInput = document.getElementById('ats-to');
	const rangeDisplay = document.getElementById('ats-date-range');
	const openRangeBtn = document.getElementById('ats-open-range');
	const clearDatesBtn = document.getElementById('ats-clear-dates');
	const dateError = document.getElementById('ats-date-error');
	const customDatesWrap = document.getElementById('ats-custom-dates');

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

	const table = document.querySelector('.ats-analytics-table');
	if (!table) return;

	const getCellValue = (tr, idx, type) => {
		const text = tr.children[idx].innerText.trim();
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

