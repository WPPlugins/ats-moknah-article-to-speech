(function ($) {
	'use strict';

	$(document).ready(function () {
		const cfg = window.atsmoknahAdmin || {};
		const t = cfg.i18n || {};
		const errorCatalog = cfg.errorCatalog || {};
		const tashkeelLanguages = cfg.tashkeelLanguages || ['ar'];

		const box = $('.ats-mb');
		const generateBtn = $('.ats-generate-btn');
		const postId = generateBtn.data('post-id');
		const voiceSelect = $('#ats-voice-select');
		const languageSelect = $('#ats-language-select');
		const tashkeelRow = $('#ats-tashkeel-row');
		const tashkeelInput = $('input[name="ats_moknah_preprocessing"]');

		let pollInterval = null;
		let countdownInterval = null;

		const RETRY_AFTER_SECONDS = 300; // 5 minutes
		const POLL_INTERVAL = 5000; // 5 seconds

		/**
		 * Format seconds to MM:SS
		 */
		function formatTime(seconds) {
			const m = Math.floor(seconds / 60);
			const s = seconds % 60;
			return `${m}:${s.toString().padStart(2, '0')}`;
		}

		function retryLabel(seconds) {
			return (t.retryIn || 'Retry in %s').replace('%s', formatTime(seconds));
		}

		/**
		 * Start retry countdown using _ats_moknah_started_at
		 */
		function startRetryCountdown(startedAt) {
			if (countdownInterval) {
				clearInterval(countdownInterval);
			}

			const retryAvailableAt = (startedAt + RETRY_AFTER_SECONDS) * 1000;

			function updateCountdown() {
				const now = Date.now();
				const remainingMs = Math.max(0, retryAvailableAt - now);
				const remainingSeconds = Math.ceil(remainingMs / 1000);

				if (remainingSeconds <= 0) {
					clearInterval(countdownInterval);
					unlockInterface(t.regenerate);
					generateBtn.css({ opacity: '1', cursor: 'pointer' });
					return;
				}

				generateBtn.text(retryLabel(remainingSeconds));
			}

			lockInterface(retryLabel(RETRY_AFTER_SECONDS));
			generateBtn.css({ opacity: '0.6', cursor: 'not-allowed' });
			updateCountdown();
			countdownInterval = setInterval(updateCountdown, 1000);
		}

		// -------------------------
		// Toast system
		// -------------------------
		// Styles: .ats-toast in admin.css.
		const toastContainer = $('<div id="ats-toast-container" aria-live="polite"></div>').appendTo('body');

		function showToast(message, type = 'info', duration = 3000) {
			const kind = ['success', 'error', 'info'].indexOf(type) !== -1 ? type : 'info';
			const toast = $('<div class="ats-toast"></div>').addClass('ats-toast--' + kind).text(message);
			if (kind === 'error') toast.attr('role', 'alert');

			toastContainer.append(toast);
			setTimeout(() => toast.addClass('is-shown'), 30);

			function hide() {
				toast.removeClass('is-shown');
				setTimeout(() => toast.remove(), 300);
			}
			setTimeout(hide, duration);
			toast.on('click', hide);
		}

		// -------------------------
		// Modal System
		// -------------------------
		/**
		 * @param {string} title       Plain text.
		 * @param {jQuery} $body       Content, built with .text() (never raw HTML).
		 * @param {string} confirmText Plain text.
		 */
		function showConfirmModal(title, $body, confirmText, onConfirm, onCancel) {
			$('#ats-confirm-modal').remove();

			// Styles: .ats-modal in admin.css.
			const $modal = $('<div id="ats-confirm-modal" class="ats-modal" role="dialog" aria-modal="true" aria-labelledby="ats-modal-title"></div>');
			const $modalBox = $('<div class="ats-modal-box ats-modal__box"></div>');
			const $icon = $('<span class="ats-modal__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M4 9.5v5a1 1 0 0 0 1 1h3l4.3 3.6A1 1 0 0 0 14 18.3V5.7a1 1 0 0 0-1.7-.8L8 8.5H5a1 1 0 0 0-1 1zm12.5-2.2a1 1 0 0 1 1.4.1 7 7 0 0 1 0 9.2 1 1 0 1 1-1.5-1.3 5 5 0 0 0 0-6.6 1 1 0 0 1 .1-1.4z"/></svg></span>');
			const $title = $('<h3 class="ats-modal__title" id="ats-modal-title"></h3>').text(title);
			const $content = $('<div class="ats-modal__content"></div>').append($body);
			const $cancel = $('<button type="button" class="button button-secondary"></button>').text(t.cancel || 'Cancel');
			const $confirm = $('<button type="button" class="button button-primary"></button>').text(confirmText);
			const $actions = $('<div class="ats-modal__actions"></div>').append($cancel, $confirm);

			$modalBox.append($icon, $title, $content, $actions);
			$modal.append($modalBox);
			$('body').append($modal);

			setTimeout(function () {
				$modal.addClass('is-open');
				$confirm.trigger('focus');
			}, 10);

			function closeModal() {
				$(document).off('keydown.atsModal');
				$modal.removeClass('is-open');
				setTimeout(function () {
					$modal.remove();
				}, 220);
			}

			function cancel() {
				closeModal();
				if (typeof onCancel === 'function') onCancel();
			}

			$cancel.on('click', cancel);

			$confirm.on('click', function () {
				closeModal();
				if (typeof onConfirm === 'function') onConfirm();
			});

			$modal.on('click', function (e) {
				if (e.target === this) cancel();
			});

			$(document).on('keydown.atsModal', function (e) {
				if (e.key === 'Escape') cancel();
			});
		}

		/** What will be generated: language, voice and (Arabic only) Tashkeel. */
		function buildSummary(language, tashkeelOn) {
			const $wrap = $('<div></div>');
			$wrap.append($('<p></p>').text(t.confirmBody || ''));

			const $list = $('<dl class="ats-modal__summary"></dl>');
			function row(label, value) {
				$list.append($('<dt></dt>').text(label), $('<dd></dd>').text(value));
			}

			row(t.summaryLanguage || 'Language', $.trim(languageSelect.find(':selected').text()));
			row(t.summaryVoice || 'Voice', voiceSelect.val()
				? $.trim(voiceSelect.find(':selected').text())
				: (t.defaultVoice || 'Default voice'));
			if (tashkeelLanguages.indexOf(language) !== -1) {
				row(t.summaryTashkeel || 'Arabic Tashkeel', tashkeelOn ? (t.on || 'On') : (t.off || 'Off'));
			}

			return $wrap.append($list);
		}

		// -------------------------
		// Inline error card (mirrors the PHP markup)
		// -------------------------
		/**
		 * Accepts an error object from the server ({code, title, message, details,
		 * action, action_url}) or just a code; missing wording comes from the
		 * catalogue PHP sends with the page.
		 */
		function describeError(err) {
			if (typeof err === 'string') {
				err = { code: err };
			}
			err = (err && typeof err === 'object') ? err : {};
			const base = errorCatalog[err.code] || errorCatalog.unknown || {};
			return {
				code: err.code || 'unknown',
				title: err.title || base.title || 'Audio generation failed',
				message: err.message || base.message || '',
				details: err.details || '',
				action: err.action !== undefined ? err.action : (base.action || ''),
				action_url: err.action_url !== undefined ? err.action_url : (base.action_url || ''),
				post_status: err.post_status || ''
			};
		}

		/**
		 * @param {object|string} err
		 * @param {boolean} markFailed Also switch the header pill to "Failed".
		 */
		function renderErrorCard(err, markFailed) {
			const info = describeError(err);
			const $card = $('<div class="ats-mb-error ats-mb-error--new" role="alert"></div>');
			const $head = $('<div class="ats-mb-error-head"></div>')
				.append('<span class="ats-mb-error-icon dashicons dashicons-warning" aria-hidden="true"></span>');
			const $text = $('<div class="ats-mb-error-text"></div>')
				.append($('<strong class="ats-mb-error-title"></strong>').text(info.title))
				.append($('<span class="ats-mb-error-hint"></span>').text(info.message));
			$head.append($text);
			$card.append($head);

			if (info.details) {
				$card.append($('<details class="ats-mb-error-details"></details>')
					.append($('<summary></summary>').text(t.technicalDetails || 'Technical details'))
					.append($('<code></code>').text(info.details)));
			}

			if (info.action && info.action_url) {
				const $link = $('<a class="ats-mb-error-action"></a>')
					.attr('href', info.action_url)
					.text(info.action + ' →');
				if (/^https?:/i.test(info.action_url)) {
					$link.attr({ target: '_blank', rel: 'noopener' });
				}
				$card.append($link);
			}

			$('#ats-mb-error-slot').empty().append($card).data('code', info.code);

			if (markFailed) {
				$('#ats-mb-pill')
					.attr('class', 'ats-mb-pill ats-mb-pill--failed')
					.empty()
					.append('<span class="dashicons dashicons-warning" aria-hidden="true"></span>')
					.append(document.createTextNode(' ' + (t.failed || 'Failed')));
			}

			return info;
		}

		function clearErrorCard() {
			$('#ats-mb-error-slot').empty().removeData('code');
		}

		// -------------------------
		// UI Helpers
		// -------------------------
		function lockInterface(buttonText) {
			box.find('.ats-toggle input[type="checkbox"]').prop('disabled', true);
			voiceSelect.prop('disabled', true);
			languageSelect.prop('disabled', true);
			generateBtn.prop('disabled', true).text(buttonText);
		}

		function unlockInterface(buttonText) {
			box.find('.ats-toggle input[type="checkbox"]').prop('disabled', false);
			voiceSelect.prop('disabled', false);
			languageSelect.prop('disabled', false);
			generateBtn.prop('disabled', false).text(buttonText);
		}

		// -------------------------
		// Language: required; Tashkeel is offered for Arabic only
		// -------------------------
		function syncTashkeel() {
			const offered = tashkeelLanguages.indexOf(languageSelect.val()) !== -1;
			tashkeelRow.prop('hidden', !offered);
			if (!offered) {
				tashkeelInput.prop('checked', false);
			}
		}

		function markLanguageInvalid(invalid) {
			languageSelect.toggleClass('ats-mb-invalid', invalid);
			if (invalid) {
				languageSelect.attr('aria-invalid', 'true');
			} else {
				languageSelect.removeAttr('aria-invalid');
			}
		}

		languageSelect.on('change', function () {
			syncTashkeel();
			markLanguageInvalid(false);
			const shown = $('#ats-mb-error-slot').data('code');
			if (shown === 'language_required' || shown === 'language_invalid') {
				clearErrorCard();
			}
		});

		syncTashkeel();

		// Voice samples are played in the voice picker (voice-picker.js).

		// -------------------------
		// Polling Logic
		// -------------------------
		function checkAudioStatus() {
			if (!postId) return;

			$.ajax({
				url: cfg.ajaxUrl,
				type: 'POST',
				data: {
					action: 'atsmoknah_get_audio',
					post_id: postId,
					nonce: cfg.nonce
				},
				success: function (response) {
					if (response && response.success && response.data) {
						const status = response.data.status;
						const startedAt = response.data.started_at;

						// Show retry countdown if processing
						if (status === 'processing' || status === 'queued' || status === 'preprocessing') {
							if (startedAt && !countdownInterval) {
								startRetryCountdown(startedAt);
							}
						}
						// Completed
						else if (status === 'completed') {
							if (pollInterval) clearInterval(pollInterval);
							if (countdownInterval) clearInterval(countdownInterval);

							showToast(t.completed || 'Audio is ready.', 'success', 4000);
							unlockInterface(t.regenerate);

							setTimeout(function () {
								location.reload();
							}, 1500);
						}
						// Failed
						else if (status === 'failed') {
							if (pollInterval) clearInterval(pollInterval);
							if (countdownInterval) clearInterval(countdownInterval);

							const info = renderErrorCard(
								response.data.error || { code: 'unknown', details: response.data.details || '' },
								true
							);
							showToast(info.title, 'error', 5000);
							generateBtn.css({ opacity: '1', cursor: 'pointer' });
							unlockInterface(t.tryAgain);
						}
					}
				},
				error: function () {
					// Network error - just retry on next poll
				}
			});
		}

		// Check if page loaded in processing state
		if (String(generateBtn.data('locked')) === '1') {
			pollInterval = setInterval(checkAudioStatus, POLL_INTERVAL);
			checkAudioStatus(); // Immediate check
		}

		// -------------------------
		// Generate Button Click
		// -------------------------
		generateBtn.on('click', function (e) {
			e.preventDefault();

			const $btn = $(this);
			if ($btn.prop('disabled')) return;

			const enabled = $('input[name="ats_moknah_enabled"]').is(':checked') ? '1' : '0';
			const language = languageSelect.val() || '';
			const tashkeelOn = tashkeelLanguages.indexOf(language) !== -1 && tashkeelInput.is(':checked');
			const preprocess = tashkeelOn ? '2' : '0';
			const voiceId = voiceSelect.val();

			// Nothing is sent until the required choices are made.
			if (enabled !== '1') {
				renderErrorCard('not_enabled', false);
				return;
			}
			if (!language) {
				renderErrorCard('language_required', false);
				markLanguageInvalid(true);
				languageSelect.trigger('focus');
				return;
			}

			showConfirmModal(
				t.confirmTitle || 'Generate audio for this post?',
				buildSummary(language, tashkeelOn),
				t.confirmButton || 'Generate audio',
				function () {
					clearErrorCard();
					lockInterface(t.starting || 'Starting…');

					$.ajax({
						url: cfg.ajaxUrl,
						type: 'POST',
						data: {
							action: 'atsmoknah_generate',
							nonce: cfg.nonce,
							post_id: postId,
							ats_moknah_enabled: enabled,
							ats_moknah_language: language,
							ats_moknah_preprocessing: preprocess,
							ats_moknah_voice_id: voiceId
						},
						success: function (response) {
							if (response && response.success) {
								showToast(response.data.message, 'info');
								generateBtn.text(t.processing || 'Processing...');

								if (pollInterval) clearInterval(pollInterval);
								pollInterval = setInterval(checkAudioStatus, POLL_INTERVAL);
								checkAudioStatus();
							} else {
								showError(response && response.data ? response.data : 'unknown');
							}
						},
						error: function (xhr) {
							if (xhr.responseJSON && xhr.responseJSON.data && typeof xhr.responseJSON.data === 'object') {
								showError(xhr.responseJSON.data);
							} else if (xhr.status === 0) {
								showError('offline');
							} else if (xhr.status === 403) {
								showError('session_expired');
							} else if (xhr.status >= 500) {
								showError({ code: 'site_error', details: 'HTTP ' + xhr.status });
							} else {
								showError({ code: 'unknown', details: 'HTTP ' + xhr.status });
							}
						}
					});

					function showError(err) {
						if (pollInterval) clearInterval(pollInterval);
						if (countdownInterval) clearInterval(countdownInterval);
						pollInterval = null;
						countdownInterval = null;

						const info = describeError(err);
						renderErrorCard(info, info.post_status === 'failed');
						showToast(info.title, 'error', 4000);
						generateBtn.css({ opacity: '1', cursor: 'pointer' });
						unlockInterface(t.tryAgain || 'Try Again');

						if (info.code === 'language_required' || info.code === 'language_invalid' || info.code === 'language_rejected') {
							markLanguageInvalid(true);
						}
					}
				}
			);
		});

	});

})(jQuery);
