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
		const audioEl = $('#ats-sample-audio');
		const sampleBox = $('#ats-voice-sample');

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
		const toastContainer = $('<div id="ats-toast-container"></div>').css({
			position: 'fixed', top: '20px', right: '20px', zIndex: 999999
		}).appendTo('body');

		function showToast(message, type = 'info', duration = 3000) {
			const colors = {
				success: '#4CAF50',
				error: '#F44336',
				info: '#2196F3'
			};

			const toast = $('<div></div>').text(message).css({
				minWidth: '250px',
				marginBottom: '10px',
				padding: '12px 20px',
				borderRadius: '8px',
				color: '#fff',
				fontWeight: 500,
				boxShadow: '0 4px 15px rgba(0,0,0,0.2)',
				opacity: 0,
				transform: 'translateX(100%)',
				transition: 'all 0.4s ease',
				cursor: 'pointer',
				backgroundColor: colors[type] || colors.info
			});

			toastContainer.append(toast);
			setTimeout(() => toast.css({ opacity: 1, transform: 'translateX(0)' }), 50);

			setTimeout(() => {
				toast.css({ opacity: 0, transform: 'translateX(100%)' });
				setTimeout(() => toast.remove(), 400);
			}, duration);

			toast.on('click', () => {
				toast.css({ opacity: 0, transform: 'translateX(100%)' });
				setTimeout(() => toast.remove(), 400);
			});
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

			const $modal = $('<div id="ats-confirm-modal" role="dialog" aria-modal="true"></div>').css({
				position: 'fixed', top: 0, left: 0, width: '100%', height: '100%',
				background: 'rgba(0,0,0,0.6)', zIndex: 999999, display: 'flex',
				alignItems: 'center', justifyContent: 'center', opacity: 0, transition: 'opacity 0.3s ease'
			});
			const $modalBox = $('<div class="ats-modal-box"></div>').css({
				background: '#fff', padding: '32px', borderRadius: '12px',
				boxShadow: '0 20px 60px rgba(0,0,0,0.3)', maxWidth: '500px', width: '90%',
				fontFamily: '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif',
				transform: 'scale(0.9)', transition: 'transform 0.3s ease', boxSizing: 'border-box'
			});
			const $title = $('<h3></h3>').text(title).css({
				margin: '0 0 16px', fontSize: '20px', color: '#1d2327', fontWeight: 600
			});
			const $content = $('<div></div>').css({
				margin: '0 0 28px', fontSize: '15px', color: '#50575e', lineHeight: 1.6
			}).append($body);
			const $cancel = $('<button type="button" class="button button-secondary"></button>')
				.text(t.cancel || 'Cancel').css({ padding: '8px 20px', borderRadius: '4px', cursor: 'pointer' });
			const $confirm = $('<button type="button" class="button button-primary"></button>')
				.text(confirmText).css({ padding: '8px 20px', borderRadius: '4px', cursor: 'pointer' });
			const $actions = $('<div></div>').css({ display: 'flex', justifyContent: 'flex-end', gap: '12px' })
				.append($cancel, $confirm);

			$modalBox.append($title, $content, $actions);
			$modal.append($modalBox);
			$('body').append($modal);

			setTimeout(function () {
				$modal.css('opacity', '1');
				$modalBox.css('transform', 'scale(1)');
				$confirm.trigger('focus');
			}, 10);

			function closeModal() {
				$(document).off('keydown.atsModal');
				$modal.css('opacity', '0');
				$modalBox.css('transform', 'scale(0.9)');
				setTimeout(function () {
					$modal.remove();
				}, 300);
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
			$wrap.append($('<p></p>').css({ margin: '0 0 14px' }).text(t.confirmBody || ''));

			const $list = $('<dl></dl>').css({
				margin: 0, padding: '12px 14px', background: '#f6f7f7', borderRadius: '6px',
				display: 'grid', gridTemplateColumns: 'auto 1fr', gap: '6px 16px', fontSize: '14px'
			});
			function row(label, value) {
				$list.append(
					$('<dt></dt>').css({ color: '#646970' }).text(label),
					$('<dd></dd>').css({ margin: 0, color: '#1d2327', fontWeight: 600 }).text(value)
				);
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

		// -------------------------
		// Voice Sample Preview
		// -------------------------
		voiceSelect.on('change', function () {
			const sampleUrl = $(this).find(':selected').data('sample');

			if (sampleUrl) {
				if (audioEl.length) {
					audioEl.attr('src', sampleUrl);
					audioEl[0].load();
				}
				sampleBox.show();
			} else {
				if (audioEl.length) {
					audioEl.attr('src', '');
				}
				sampleBox.hide();
			}
		});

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
