(function () {
	window.MoknahTTS = {
		init: async function (config) {
			const {
				srtSrc,
				contentSelector,
				audioID,
				skipClasses = ['highlighter-skip'],
				debug = false,
				styles = {
					baseColor: '#333',
					highlightColor: '#f6a21f',
					highlightTextColor: '#000',
					highlightFontWeight: 'bold',
					underlineHeight: '3px',
					underlineOffset: '-2px',
					animationDuration: '0.3s'
				}
			} = config;
			this.debug = debug;

			this._injectStyles(styles);

			this.skipClasses = skipClasses;
			const audio = document.getElementById(audioID);
			if (!audio) {
				console.error(`Audio element with ID "${audioID}" not found.`);
				return;
			}

			const srtData = await this._fetchSRT(srtSrc);
			if (!srtData) {
				console.error('Failed to load SRT file.');
				return;
			}

			this._processContent(contentSelector, srtData, audio);
			this._setupCleanup(audio);
		},

		_setupCleanup: function (audio) {
			const clear = () => {
				document.querySelectorAll('.moknah-word').forEach(word => {
					word.classList.remove('highlight');
				});
			};
			audio.addEventListener('ended', clear);
			audio.addEventListener('pause', clear);
			audio.addEventListener('seeking', clear);
		},

		/**
		 * Highlighter design. The look is driven by two attributes and a few CSS variables on a root
		 * element (the page's <html>, or a demo box in the admin), so it can be changed live:
		 *   data-mk-hl-style: underline | marker | pill | box | glow | text
		 *   data-mk-hl-anim:  slide | fade | pop | pulse | none
		 *   data-mk-hl-bold:  1 | 0
		 *   --mk-hl-color, --mk-hl-text, --mk-hl-thickness, --mk-hl-speed
		 */
		normalizeStyles: function (styles) {
			styles = styles || {};
			const pick = (v, list, d) => (list.indexOf(v) !== -1 ? v : d);
			const px = (v, d) => { const n = parseFloat(v); return isFinite(n) ? Math.max(1, Math.min(8, n)) + 'px' : d; };
			let speed = styles.speed || styles.animationDuration || '0.3s';
			if (speed === 'fast') speed = '0.15s';
			if (speed === 'normal') speed = '0.3s';
			if (speed === 'slow') speed = '0.5s';
			const bold = styles.bold !== undefined
				? !(styles.bold === '0' || styles.bold === false)
				: ['normal', '400', 'inherit'].indexOf(String(styles.highlightFontWeight || 'bold')) === -1;
			return {
				style: pick(styles.style, ['underline', 'marker', 'pill', 'box', 'glow', 'text'], 'underline'),
				animation: pick(styles.animation, ['slide', 'fade', 'pop', 'pulse', 'none'], 'pulse'),
				color: styles.color || styles.highlightColor || '#f6a21f',
				// '' = keep the page's text color (readable on light and dark sites)
				text: (styles.textColor !== undefined ? styles.textColor : (styles.highlightTextColor || '#000000')) || '',
				bold: bold,
				thickness: px(styles.thickness || styles.underlineHeight, '3px'),
				speed: speed
			};
		},

		applyStyles: function (root, styles) {
			if (!root) return;
			const s = this.normalizeStyles(styles);
			root.setAttribute('data-mk-hl-style', s.style);
			root.setAttribute('data-mk-hl-anim', s.animation);
			root.style.setProperty('--mk-hl-color', s.color);
			if (s.text) root.style.setProperty('--mk-hl-text', s.text); else root.style.removeProperty('--mk-hl-text');
			root.setAttribute('data-mk-hl-text', s.text ? 'custom' : 'page');
			root.setAttribute('data-mk-hl-bold', s.bold ? '1' : '0');
			root.style.setProperty('--mk-hl-thickness', s.thickness);
			root.style.setProperty('--mk-hl-speed', s.speed);
		},

		baseCss: function () {
			const W = '.moknah-word';
			const st = (n) => `[data-mk-hl-style="${n}"] ${W}`;
			const an = (n) => `[data-mk-hl-anim="${n}"] ${W}`;
			return `
${W}{display:inline-block;position:relative;cursor:pointer;isolation:isolate;border-radius:4px;transition:color var(--mk-hl-speed,.3s) ease,text-shadow var(--mk-hl-speed,.3s) ease,transform var(--mk-hl-speed,.3s) cubic-bezier(.4,0,.2,1)}
${W}::before,${W}::after{content:'';position:absolute;pointer-events:none;opacity:0;transform-origin:left center;transition:transform var(--mk-hl-speed,.3s) cubic-bezier(.4,0,.2,1),opacity var(--mk-hl-speed,.3s) ease}
[dir="rtl"] ${W}::before,[dir="rtl"] ${W}::after,${W}:dir(rtl)::before,${W}:dir(rtl)::after{transform-origin:right center}
[dir="ltr"] ${W}::before,[dir="ltr"] ${W}::after{transform-origin:left center}
${W}.highlight{background:transparent;box-shadow:none;padding:0;border:0}
[data-mk-hl-text="page"] ${W}.highlight{color:inherit}
[data-mk-hl-text="custom"] ${W}.highlight{color:var(--mk-hl-text,#000)}
[data-mk-hl-bold="1"] ${W}.highlight{font-weight:700}
${W}.highlight::before,${W}.highlight::after{opacity:1}
.moknah-dir-wrapper{unicode-bidi:isolate;display:inline}
.moknah-glue{white-space:nowrap}

${st('underline')}::before{left:0;right:0;bottom:-2px;height:var(--mk-hl-thickness,3px);background:var(--mk-hl-color,#f6a21f);border-radius:99px}
${st('underline')}::after{inset:0;background:color-mix(in srgb,var(--mk-hl-color,#f6a21f) 14%,transparent);border-radius:4px;z-index:-1}

${st('marker')}::before{display:none}
${st('marker')}::after{left:-2px;right:-2px;top:44%;bottom:2%;background:color-mix(in srgb,var(--mk-hl-color,#f6a21f) 55%,transparent);border-radius:3px 6px 4px 7px;z-index:-1}

${st('pill')}::before{display:none}
${st('pill')}::after{top:-1px;bottom:-1px;left:-5px;right:-5px;background:var(--mk-hl-color,#f6a21f);border-radius:99px;z-index:-1;box-shadow:0 2px 8px color-mix(in srgb,var(--mk-hl-color,#f6a21f) 35%,transparent)}

${st('box')}::before{display:none}
${st('box')}::after{top:-2px;bottom:-2px;left:-4px;right:-4px;border:var(--mk-hl-thickness,2px) solid var(--mk-hl-color,#f6a21f);border-radius:6px;z-index:-1}

${st('glow')}::before,${st('glow')}::after{display:none}
${st('glow')}.highlight{color:var(--mk-hl-color,#f6a21f);text-shadow:0 0 .55em color-mix(in srgb,var(--mk-hl-color,#f6a21f) 70%,transparent)}

${st('text')}::before,${st('text')}::after{display:none}
${st('text')}.highlight{color:var(--mk-hl-color,#f6a21f)}

${an('slide')}::before,${an('slide')}::after,${an('pulse')}::before,${an('pulse')}::after{transform:scaleX(0)}
${an('slide')}.highlight::before,${an('slide')}.highlight::after,${an('pulse')}.highlight::before,${an('pulse')}.highlight::after{transform:scaleX(1)}
${an('pop')}::after{transform:scale(.8)}
${an('pop')}.highlight{transform:scale(1.06)}
${an('pop')}.highlight::after{transform:none}
${an('pulse')}.highlight{animation:mk-hl-pulse 2s infinite}
${an('none')},${an('none')}::before,${an('none')}::after{transition:none!important;animation:none!important}
@keyframes mk-hl-pulse{0%{transform:scale(1.05)}50%{transform:scale(1.02)}100%{transform:scale(1.05)}}
@media (prefers-reduced-motion: reduce){${W},${W}::before,${W}::after{transition:none!important;animation:none!important}}
`;
		},

		injectBaseCss: function (doc) {
			doc = doc || document;
			if (doc.getElementById('moknah-highlighter-css')) return;
			const el = doc.createElement('style');
			el.id = 'moknah-highlighter-css';
			el.textContent = this.baseCss();
			(doc.head || doc.documentElement).appendChild(el);
		},

		_injectStyles: function (styles) {
			this.injectBaseCss(document);
			this.applyStyles(document.documentElement, styles);
		},

		destroy: function () {
			if (this.timeUpdateHandler) {
				this.audio?.removeEventListener('timeupdate', this.timeUpdateHandler);
			}
			document.querySelectorAll('.moknah-word').forEach(word => {
				word.replaceWith(document.createTextNode(word.textContent));
			});
			this.audio = null;
		},

		_fetchSRT: async function (url) {
			try {
				const res = await fetch(url);
				if (!res.ok) throw new Error(res.status);
				return this._parseSRT(await res.text());
			} catch (e) {
				console.error(e);
				return null;
			}
		},

		_parseSRT: function (srtContent) {
			const out = [];
			const lines = srtContent.split('\n');
			let start = 0, end = 0, text = '';

			for (const raw of lines) {
				const line = raw.trim();
				if (/^\d+$/.test(line)) {
					if (text) out.push({ startTime: start, endTime: end, text: text.trim() });
					text = '';
				} else if (line.includes('-->')) {
					const [s, e] = line.split(' --> ');
					start = this._timeToSeconds(s);
					end   = this._timeToSeconds(e);
				} else if (line) {
					text += (text ? ' ' : '') + line;
				}
			}
			if (text) out.push({ startTime: start, endTime: end, text: text.trim() });
			return out;
		},

		_timeToSeconds: t => {
			const [h, m, s] = t.replace(',', '.').split(':').map(parseFloat);
			return h * 3600 + m * 60 + s;
		},

		_detectDirection: function (text) {
			const hasArabic = /[\u0600-\u06FF]/.test(text);
			const hasLatin = /[A-Za-z]/.test(text);
			if (hasArabic && !hasLatin) return 'rtl';
			if (hasLatin && !hasArabic) return 'ltr';
			return 'neutral';
		},

		_getContainerDir: function (el) {
			return getComputedStyle(el).direction === 'rtl' ? 'rtl' : 'ltr';
		},

		_processContent: function (selector, srtData, audio) {
			const content = document.querySelector(selector);
			if (!content) return;

			const containerDir = this._getContainerDir(content);
			let currentIndex = 0;
			const textNodes = this._getTextNodes(content);
			// Text taken from the page goes back in through innerHTML, so it must stay text:
			// "&lt;img onerror=…&gt;" shown in an article must not become a live element.
			const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

			// إضافة المزيد من علامات الترقيم والرياضيات (+، -، /) لضمان فصلها عن الأرقام
			const punctRegex = /^([.,!?;:'"()[\]{}\-،؟٪«»“”‘’+=/\\]*)(.*?)([.,!?;:'"()[\]{}\-،؟٪«»“”‘’+=/\\]*)$/;

			textNodes.forEach(node => {
				if (this._isInsideSkipClass(node)) return;

				const tokens = node.textContent.match(/\S+|\s+/g) || [];
				let html = '';

				let currentGroupDir = null;
				let currentGroupHtml = '';
				let pendingSpace = ''; // خزان مؤقت للمسافات لحل مشكلة الالتصاق

				const flushGroup = () => {
					if (currentGroupHtml) {
						if (currentGroupDir && currentGroupDir !== containerDir) {
							html += `<span class="moknah-dir-wrapper" dir="${currentGroupDir}">${currentGroupHtml}</span>`;
						} else {
							html += currentGroupHtml;
						}
						currentGroupHtml = '';
						currentGroupDir = null;
					}
				};

				tokens.forEach(token => {
					// 1. تجميع المسافات في الخزان المؤقت بدلاً من إضافتها مباشرة
					if (!token.trim()) {
						pendingSpace += token;
						return;
					}

					const match = token.match(punctRegex);
					const prefix = esc(match[1] || '');
					const rawCore = match[2] || '';
					const core = esc(rawCore);
					const suffix = esc(match[3] || '');
					// A matched word is an inline-block, and browsers may wrap a line right after one,
					// leaving "word" at a line end and ":" or "," at the start of the next. Punctuation
					// that touches the word is kept on its line with it (outside right-to-left/left-to-right
					// wrappers, where the punctuation must stay outside for correct ordering).
					let glueOpen = '';

					// إذا كان هناك علامة ترقيم في البداية، نفرغ المسافات والعلامة خارج المجموعة
					if (prefix) {
						flushGroup();
						html += pendingSpace;
						pendingSpace = '';
						if (core) {
							glueOpen = prefix;
						} else {
							html += prefix;
						}
					}

					if (core) {
						const lettersOnly = core.replace(/[^A-Za-z\u0600-\u06FF]/g, '');
						const dir = lettersOnly ? this._detectDirection(lettersOnly) : 'neutral';

						let effectiveDir = dir;
						if (dir === 'neutral' && currentGroupDir !== null) {
							effectiveDir = currentGroupDir;
						}

						// إذا تغير الاتجاه، نغلق المجموعة ونضع المسافة المعلقة بالخارج كفاصل طبيعي!
						if (currentGroupDir !== null && effectiveDir !== currentGroupDir) {
							flushGroup();
							html += pendingSpace;
							pendingSpace = '';
						} else if (!prefix) {
							// إذا لم يتغير الاتجاه، المسافة تنتمي لداخل المجموعة (مثل Cornwall Insight)
							if (currentGroupDir !== null) {
								currentGroupHtml += pendingSpace;
							} else {
								html += pendingSpace;
							}
							pendingSpace = '';
						}

						if (effectiveDir && effectiveDir !== containerDir && effectiveDir !== 'neutral') {
							currentGroupDir = effectiveDir;
						}

						let wordHtml = core;
						for (let j = currentIndex; j < currentIndex + 10 && j < srtData.length; j++) {
							const s = srtData[j];
							if (this._normalizeText(rawCore) === this._normalizeText(s.text)) {
								currentIndex = j + 1;
								wordHtml = `<span class="moknah-word" data-start="${s.startTime}" data-end="${s.endTime}">${core}</span>`;
								break;
							}
						}

						if (currentGroupDir !== null) {
							currentGroupHtml += glueOpen + wordHtml;
						} else if (glueOpen || suffix) {
							html += `<span class="moknah-glue">${glueOpen}${wordHtml}${suffix}</span>`;
							return;
						} else {
							html += wordHtml;
						}
					}

					// علامات الترقيم الختامية تكسر المجموعة وتخرج المسافات معها
					if (suffix) {
						flushGroup();
						html += suffix;
					}
				});

				// إغلاق أي مجموعة متبقية وطباعة أي مسافات زائدة في النهاية
				flushGroup();
				html += pendingSpace;

				const span = document.createElement('span');
				span.innerHTML = html;
				node.replaceWith(span);
			});

			this._synchronizeAudio(audio);
		},
		_normalizeText: function (text) {
			return text
				.replace(/[\u0660-\u0669]/g, d => d.charCodeAt(0) - 0x0660)
				.replace(/[.,!?;:'"()[\]{}\-،؟٪«»“”‘’]/g, '')
				.trim()
				.toLowerCase();
		},

		_isInsideSkipClass: function (node) {
			let p = node.parentNode;
			while (p && p.nodeType === 1) {
				if (p.classList && this.skipClasses.some(c => p.classList.contains(c))) return true;
				if (p.tagName === 'A') return true;
				p = p.parentNode;
			}
			return false;
		},

		_getTextNodes: function (el) {
			const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
			const out = [];
			let n;
			while ((n = w.nextNode())) if (n.nodeValue.trim()) out.push(n);
			return out;
		},

		_synchronizeAudio: function (audio) {
			this.audio = audio;
			const words = document.querySelectorAll('.moknah-word');
			let lastActiveWord = null;

			let raf;
			this.timeUpdateHandler = () => {
				cancelAnimationFrame(raf);
				raf = requestAnimationFrame(() => {
					const followEnabled = window.MoknahTTSFollowEnabled !== false;
					const t = audio.currentTime;
					let activeWord = null;
					words.forEach(w => {
						const s = +w.dataset.start, e = +w.dataset.end;
						const isActive = followEnabled && t >= s && t <= e;
						w.classList.toggle('highlight', isActive);
						if (isActive) {
							activeWord = w;
						}
					});

					if (followEnabled && activeWord && activeWord !== lastActiveWord) {
						activeWord.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });
						lastActiveWord = activeWord;
					}
				});
			};

			audio.addEventListener('timeupdate', this.timeUpdateHandler);

			words.forEach(w => {
				w.addEventListener('click', () => {
					audio.currentTime = +w.dataset.start;
					if (audio.paused) audio.play().catch(() => {});
				});
			});
		}
	};
})();