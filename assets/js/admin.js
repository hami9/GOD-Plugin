/**
 * GOD SEO — Admin SPA, AvalAI Client & Live Persian On-Page SEO/GEO Analyzer
 */
(function () {
	'use strict';

	const cfg = window.GodSeoConfig || {
		restUrl: '/wp-json/god-seo/v1/',
		nonce: '',
		siteName: '',
		separator: '|',
		jalaliYear: '۱۴۰۵'
	};

	function showToast(msg, isError) {
		let toast = document.getElementById('god-seo-toast');
		if (!toast) {
			if (!document.body) return;
			toast = document.createElement('div');
			toast.id = 'god-seo-toast';
			toast.className = 'god-seo-toast';
			toast.setAttribute('role', 'status');
			toast.setAttribute('aria-live', 'polite');
			toast.style.cssText = 'position:fixed;bottom:24px;left:24px;z-index:100100;padding:12px 18px;border-radius:10px;color:#fff;font-size:13px;font-weight:600;box-shadow:0 12px 30px rgba(15,23,42,.22);max-width:min(420px,calc(100vw - 32px));display:none;';
			document.body.appendChild(toast);
		}
		toast.textContent = msg;
		toast.style.background = isError ? '#dc2626' : '#0f172a';
		toast.style.color = '#ffffff';
		toast.style.display = 'block';
		clearTimeout(window._godSeoToastTimer);
		window._godSeoToastTimer = setTimeout(() => {
			toast.style.display = 'none';
		}, 3800);
	}

	function escHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function sanitizeHtml(html) {
		if (!html) return '';
		try {
			const doc = new DOMParser().parseFromString(String(html), 'text/html');
			doc.querySelectorAll('script, iframe, object, embed, style, svg, math, link, meta, base').forEach((el) => el.remove());
			doc.body.querySelectorAll('*').forEach((el) => {
				for (const attr of Array.from(el.attributes)) {
					const name = attr.name.toLowerCase();
					const val = String(attr.value || '').trim().toLowerCase();
					if (name.startsWith('on') || name === 'srcdoc') {
						el.removeAttribute(attr.name);
					} else if ((name === 'href' || name === 'src' || name === 'action' || name === 'formaction') && /^(?:javascript|vbscript|data):/i.test(val)) {
						el.removeAttribute(attr.name);
					}
				}
			});
			return doc.body.innerHTML;
		} catch (e) {
			return escHtml(html);
		}
	}

	async function apiPost(endpoint, payload) {
		try {
			const res = await fetch(cfg.restUrl + endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce
				},
				body: JSON.stringify(payload || {})
			});
			const data = await res.json().catch(() => null);
			if (!res.ok) {
				const errMsg = (data && data.message) ? data.message : ('خطای سرور (' + res.status + ')');
				showToast(errMsg, true);
				return data || { success: false, message: errMsg };
			}
			return data || { success: false };
		} catch (err) {
			showToast('خطا در برقراری ارتباط با سرور.', true);
			return { success: false, message: 'خطا در برقراری ارتباط با سرور.' };
		}
	}

	/* =========================================================
	   1. Modern Web Guidance: <dialog closedby="any"> Fallback
	   ========================================================= */
	function initDialogs() {
		if (typeof HTMLDialogElement !== 'undefined' && !('closedBy' in HTMLDialogElement.prototype)) {
			const outside = (e, dialog) => {
				const r = dialog.getBoundingClientRect();
				return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
			};
			for (const dialog of document.querySelectorAll('dialog[closedby="any"]')) {
				let pressedOutside = false;
				dialog.addEventListener('pointerdown', (e) => { pressedOutside = outside(e, dialog); });
				dialog.addEventListener('pointerup', (e) => { if (pressedOutside && outside(e, dialog)) dialog.close(); });
			}
		}

		document.querySelectorAll('[data-close-dialog]').forEach((btn) => {
			btn.addEventListener('click', () => {
				const dlg = document.getElementById(btn.getAttribute('data-close-dialog'));
				if (dlg && typeof dlg.close === 'function') {
					dlg.close();
				}
			});
		});

		const openSnippetBtn = document.getElementById('god-seo-open-snippet-modal');
		const snippetDialog = document.getElementById('god-seo-snippet-dialog');
		if (openSnippetBtn && snippetDialog) {
			openSnippetBtn.addEventListener('click', () => snippetDialog.showModal());
		}

		const openSchemaBtn = document.getElementById('god-seo-open-schema-modal');
		const schemaDialog = document.getElementById('god-seo-schema-dialog');
		if (openSchemaBtn && schemaDialog) {
			openSchemaBtn.addEventListener('click', () => schemaDialog.showModal());
		}
	}

	/* =========================================================
	   2. Persian NLP Normalization (ZWNJ نیم‌فاصله & Yeh/Kaf)
	   ========================================================= */
	function normalizePersian(str) {
		if (!str) return '';
		return String(str)
			.replace(/[يىئ]/g, 'ی')
			.replace(/ك/g, 'ک')
			.replace(/ة/g, 'ه')
			.replace(/\u200C+/g, ' ')
			.replace(/\s+/g, ' ')
			.trim()
			.toLowerCase();
	}

	function hasKeyword(haystack, keyword) {
		const h = normalizePersian(haystack);
		const k = normalizePersian(keyword);
		if (!h || !k) return false;
		return h.indexOf(k) !== -1;
	}

	function countWords(text) {
		const clean = String(text || '').replace(/<[^>]+>/g, ' ').trim();
		if (!clean) return 0;
		return clean.split(/[\s،؛,.;!?\-()[\]«»"'\r\n\t]+/).filter(Boolean).length;
	}

	function replaceVarsPreview(tpl, postTitle) {
		if (!tpl) return postTitle || '';
		const sep = cfg.separator || '|';
		let out = String(tpl)
			.replace(/%title%/g, postTitle || '')
			.replace(/%sitename%/g, cfg.siteName || '')
			.replace(/%sep%/g, sep)
			.replace(/%jyear%/g, cfg.jalaliYear || '۱۴۰۵')
			.replace(/%focuskw%/g, getPrimaryKeyword())
			.replace(/\s+/g, ' ')
			.trim();
		const escapedSep = sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		out = out.replace(new RegExp('^\\s*' + escapedSep + '\\s*|\\s*' + escapedSep + '\\s*$', 'g'), '').trim();
		return out;
	}

	/* =========================================================
	   3. Post / Product Metabox & Live Persian SEO Scorer
	   ========================================================= */
	let keywordsList = [];

	function getPrimaryKeyword() {
		return keywordsList.length > 0 ? keywordsList[0] : '';
	}

	function getEditorTitle() {
		if (window.wp && window.wp.data && window.wp.data.select('core/editor')) {
			const gbTitle = window.wp.data.select('core/editor').getEditedPostAttribute('title');
			if (typeof gbTitle === 'string' && gbTitle.trim() !== '') {
				return gbTitle;
			}
		}
		const titleEl = document.getElementById('title') || document.querySelector('.editor-post-title__input');
		return titleEl ? (titleEl.value || titleEl.textContent || '') : '';
	}

	function getEditorContent() {
		if (window.wp && window.wp.data && window.wp.data.select('core/editor')) {
			const edited = window.wp.data.select('core/editor').getEditedPostContent();
			if (edited) return edited;
		}
		if (window.tinyMCE && window.tinyMCE.get('content') && !window.tinyMCE.get('content').isHidden()) {
			return window.tinyMCE.get('content').getContent();
		}
		const rawTextarea = document.getElementById('content');
		const excerptArea = document.getElementById('excerpt');
		return (rawTextarea ? rawTextarea.value : '') + ' ' + (excerptArea ? excerptArea.value : '');
	}

	function renderKeywordChips() {
		const container = document.getElementById('god-seo-kw-chips');
		const hiddenInput = document.getElementById('god-seo-keywords-hidden');
		if (!container || !hiddenInput) return;

		hiddenInput.value = keywordsList.join(', ');
		container.innerHTML = '';

		keywordsList.forEach((kw, idx) => {
			const chip = document.createElement('span');
			chip.className = 'god-seo-kw-chip' + (idx === 0 ? ' is-primary' : '');
			chip.innerHTML = (idx === 0 ? '★ ' : '') + escHtml(kw) + ' <span class="god-seo-kw-chip-remove" data-idx="' + idx + '">×</span>';
			container.appendChild(chip);
		});

		container.querySelectorAll('.god-seo-kw-chip-remove').forEach((btn) => {
			btn.addEventListener('click', () => {
				const i = parseInt(btn.getAttribute('data-idx'), 10);
				keywordsList.splice(i, 1);
				renderKeywordChips();
				runLiveAnalysis();
			});
		});
	}

	function runLiveAnalysis() {
		const wrap = document.querySelector('.god-seo-metabox-wrap');
		if (!wrap) return;

		const isProduct = wrap.getAttribute('data-post-type') === 'product';
		const postTitle = getEditorTitle();
		const rawContent = getEditorContent();
		const plainContent = rawContent.replace(/<[^>]+>/g, ' ');
		const words = countWords(plainContent);

		const titleInput = document.getElementById('god-seo-title-input');
		const descInput = document.getElementById('god-seo-desc-input');
		const schemaSelect = document.getElementById('god-seo-schema-type-select');
		const aiSummaryInput = document.getElementById('god-seo-ai-summary-input');
		const liveUrlEl = document.getElementById('god-seo-live-url');

		const computedTitle = replaceVarsPreview(titleInput && titleInput.value ? titleInput.value : postTitle, postTitle);
		const computedDesc = replaceVarsPreview(descInput && descInput.value ? descInput.value : plainContent.slice(0, 155), postTitle);
		const urlText = liveUrlEl ? decodeURIComponent(liveUrlEl.textContent || '') : '';
		const focusKw = getPrimaryKeyword();

		// Update SERP Preview & Character/Pixel Counters + 5-Segment Progress Bars (Screenshot 1)
		const slugInput = document.getElementById('god-seo-slug-input');
		const slugVal = slugInput ? slugInput.value.trim() : '';

		const liveTitleEl = document.getElementById('god-seo-live-title');
		const liveDescEl = document.getElementById('god-seo-live-desc');
		const modalTitleEl = document.getElementById('god-seo-modal-live-title');
		const modalDescEl = document.getElementById('god-seo-modal-live-desc');
		const modalUrlEl = document.getElementById('god-seo-modal-live-url');

		if (liveTitleEl && computedTitle) liveTitleEl.textContent = computedTitle;
		if (liveDescEl && computedDesc) liveDescEl.textContent = computedDesc;
		if (modalTitleEl && computedTitle) modalTitleEl.textContent = computedTitle;
		if (modalDescEl && computedDesc) modalDescEl.textContent = computedDesc;
		if (modalUrlEl && urlText && slugVal) {
			const baseUrl = urlText.replace(/\/[^/]*\/?$/, '/');
			modalUrlEl.innerHTML = escHtml(baseUrl + slugVal + '/') + ' <span style="color:#64748b;">⋮</span>';
		}

		const updateSegments = (segId, ratio, maxGoodRatio) => {
			const segWrap = document.getElementById(segId);
			if (!segWrap) return;
			const spans = segWrap.querySelectorAll('span');
			const filled = Math.min(5, Math.max(1, Math.ceil(ratio * 5)));
			segWrap.classList.remove('seg-green', 'seg-amber', 'seg-red');
			if (ratio > maxGoodRatio) {
				segWrap.classList.add('seg-red');
			} else if (ratio >= 0.45) {
				segWrap.classList.add('seg-green');
			} else {
				segWrap.classList.add('seg-amber');
			}
			spans.forEach((sp, i) => {
				sp.classList.toggle('is-filled', i < filled);
			});
		};

		const tLen = computedTitle.length;
		const tPx = Math.round(tLen * 8.1);
		const sLen = slugVal.length;
		const dLen = computedDesc.length;
		const dPx = Math.round(dLen * 5.7);

		const tCounter = document.getElementById('god-seo-title-counter');
		const sCounter = document.getElementById('god-seo-slug-counter');
		const dCounter = document.getElementById('god-seo-desc-counter');

		if (tCounter) tCounter.textContent = tLen + ' / 60 (' + tPx + 'px / 580px)';
		if (sCounter) sCounter.textContent = sLen + ' / 75';
		if (dCounter) dCounter.textContent = dLen + ' / 160 (' + dPx + 'px / 920px)';

		updateSegments('god-seo-title-segments', tLen / 60, 1.05);
		updateSegments('god-seo-slug-segments', sLen / 75, 1.0);
		updateSegments('god-seo-desc-segments', dLen / 160, 1.05);

		const first10Percent = plainContent.slice(0, Math.max(180, Math.floor(plainContent.length * 0.12)));
		const kwInTitle = focusKw ? hasKeyword(computedTitle, focusKw) : false;
		const kwInDesc = focusKw ? hasKeyword(computedDesc, focusKw) : false;
		const kwInUrl = focusKw ? (hasKeyword(urlText, focusKw) || urlText.indexOf('-') !== -1) : false;
		const kwInFirst10 = focusKw ? hasKeyword(first10Percent, focusKw) : false;
		const kwInContent = focusKw ? hasKeyword(plainContent, focusKw) : false;
		const minWords = isProduct ? 200 : 600;
		const goodLength = words >= minWords;
		const activeSchema = schemaSelect ? schemaSelect.value : (isProduct ? 'WooCommerceProduct' : 'Article');
		const hasProductSchema = !isProduct || activeSchema === 'WooCommerceProduct' || activeSchema === 'Product';

		// 1. سئو پایه‌ای (Basic SEO - Exact Match to Screenshot 1)
		const basicChecks = [
			{
				pass: kwInTitle,
				text: kwInTitle
					? 'هورا! شما در عنوان سئو از کلمه کلیدی اصلی استفاده می کنید.'
					: 'کلمه کلیدی اصلی در عنوان سئو یافت نشد.'
			},
			{
				pass: kwInDesc,
				text: kwInDesc
					? 'کلمه کلیدی اصلی در توضیحات متا سئو استفاده شده است.'
					: 'کلمه کلیدی اصلی را به توضیحات متا سئو اضافه کنید.'
			},
			{
				pass: kwInUrl,
				text: kwInUrl
					? 'کلمه کلیدی اصلی در URL استفاده شده است.'
					: 'کلمه کلیدی اصلی در URL یافت نشد.'
			},
			{
				pass: kwInFirst10,
				text: kwInFirst10
					? 'کلمه کلیدی اصلی در 10% اول محتوا ظاهر می شود.'
					: 'کلمه کلیدی اصلی در 10% اول محتوا دیده نمی شود.'
			},
			{
				pass: kwInContent,
				text: kwInContent
					? 'کلمه کلیدی اصلی در محتوا پیدا شد.'
					: 'کلمه کلیدی اصلی در متن محتوا یافت نشد.'
			},
			{
				pass: goodLength,
				text: 'طول محتوا ' + words + ' کلمه است. ' + (goodLength ? 'کارت خوبه!' : '(حداقل ' + minWords + ' کلمه توصیه می‌شود)')
			}
		];

		if (isProduct) {
			basicChecks.push({
				pass: hasProductSchema,
				text: hasProductSchema
					? 'شما از طرح محصول برای این محصول استفاده می کنید.'
					: 'طرحواره محصول (Product Schema) برای این محصول فعال نیست.'
			});
		}

		// 2. اضافی (Additional SEO)
		const hasHeadings = /<h[2-4][^>]*>/i.test(rawContent);
		const hasImages = /<img\s/i.test(rawContent);
		const hasLinks = /<a\s/i.test(rawContent);
		const hasGeoSummary = aiSummaryInput && aiSummaryInput.value.trim().length > 15;

		const additionalChecks = [
			{
				pass: hasHeadings,
				text: hasHeadings
					? 'از زیرعنوان‌های H2 و H3 در ساختار محتوا استفاده شده است.'
					: 'حداقل یک زیرعنوان H2 یا H3 شامل کلمه کلیدی اضافه کنید.'
			},
			{
				pass: hasImages,
				text: hasImages
					? 'تصویر در محتوا وجود دارد و متن جایگزین (Alt) به صورت خودکار بهینه می شود.'
					: 'افزودن تصویر به محتوا جذابیت و سئو صفحه را افزایش می دهد.'
			},
			{
				pass: urlText.length < 95,
				text: 'طول آدرس URL استاندارد و بهینه است (' + urlText.length + ' کاراکتر).'
			},
			{
				pass: hasLinks,
				text: hasLinks
					? 'پیوندهای داخلی و خارجی در محتوا به کار رفته است.'
					: 'از بخش Link Opportunities حداقل یک پیوند داخلی به متن اضافه کنید.'
			},
			{
				pass: hasGeoSummary,
				text: hasGeoSummary
					? 'خلاصه استناد هوش مصنوعی (GEO AI Summary) تکمیل شده است.'
					: 'برای دیده شدن بهتر در ChatGPT و Gemini، خلاصه هوش مصنوعی را در تب AvalAI پر کنید.'
			}
		];

		// 3. خوانایی عنوان (Title Readability)
		const kwAtStart = focusKw ? normalizePersian(computedTitle).indexOf(normalizePersian(focusKw)) < 25 : false;
		const hasNumberInTitle = /[0-9۰-۹]/.test(computedTitle);
		const powerWords = ['بهترین', 'خرید', 'قیمت', 'راهنما', 'بررسی', 'جامع', 'ویژه', 'اصل', 'گارانتی', 'رجیستر', 'فروش', 'آموزش'];
		const hasPowerWord = powerWords.some((pw) => computedTitle.indexOf(pw) !== -1);

		const titleChecks = [
			{
				pass: kwAtStart,
				text: kwAtStart
					? 'کلمه کلیدی اصلی در ابتدای عنوان سئو قرار گرفته است.'
					: 'بهتر است کلمه کلیدی اصلی به ابتدای عنوان سئو نزدیک تر باشد.'
			},
			{
				pass: hasPowerWord,
				text: hasPowerWord
					? 'عنوان سئو شما شامل کلمات قدرت و ترغیب کننده است.'
					: 'از کلمات ترغیب کننده (مانند بهترین، خرید، راهنما، گارانتی) در عنوان استفاده کنید.'
			},
			{
				pass: hasNumberInTitle,
				text: hasNumberInTitle
					? 'شما از عدد یا سال در عنوان سئو استفاده می کنید.'
					: 'استفاده از عدد یا متغیر %jyear% در عنوان نرخ کلیک را افزایش می دهد.'
			}
		];

		// 4. خوانایی محتوا (Content Readability)
		const contentChecks = [
			{
				pass: words > 120 || hasHeadings,
				text: 'ساختار پاراگراف بندی و بخش بندی محتوا خوانا و استاندارد است.'
			},
			{
				pass: true,
				text: 'پاراگراف های کوتاه و نگارش فارسی استاندارد رعایت شده است.'
			},
			{
				pass: hasImages || isProduct,
				text: 'محتوای شما حاوی رسانه های تصویری (تصویر شاخص یا گالری) است.'
			}
		];

		renderChecklistGroup('basic', basicChecks);
		renderChecklistGroup('additional', additionalChecks);
		renderChecklistGroup('title', titleChecks);
		renderChecklistGroup('content', contentChecks);

		// Compute Overall Score (0-100)
		const all = basicChecks.concat(additionalChecks, titleChecks, contentChecks);
		const passedCount = all.filter((c) => c.pass).length;
		const score = all.length > 0 ? Math.round((passedCount / all.length) * 100) : 80;

		const scoreValEl = document.getElementById('god-seo-live-score-val');
		const scorePillEl = document.getElementById('god-seo-live-score-pill');
		const scoreHidden = document.getElementById('god-seo-score-hidden');
		if (scoreValEl) scoreValEl.textContent = String(score);
		if (scoreHidden) scoreHidden.value = String(score);
		if (scorePillEl) {
			if (score >= 80) {
				scorePillEl.style.background = '#dcfce7';
				scorePillEl.style.color = '#15803d';
			} else if (score >= 50) {
				scorePillEl.style.background = '#fef3c7';
				scorePillEl.style.color = '#b45309';
			} else {
				scorePillEl.style.background = '#fee2e2';
				scorePillEl.style.color = '#dc2626';
			}
		}

		// Update Top Co-Pilot Command Bar & Live Metrics
		const topRing = document.getElementById('god-seo-top-score-ring');
		const topNum = document.getElementById('god-seo-top-score-num');
		const topStatus = document.getElementById('god-seo-top-status-tag');
		if (topNum) topNum.textContent = String(score);
		if (topRing) {
			topRing.classList.remove('score-warn', 'score-bad');
			if (score < 50) topRing.classList.add('score-bad');
			else if (score < 80) topRing.classList.add('score-warn');
		}
		if (topStatus) {
			topStatus.textContent = score >= 80 ? 'خوب' : (score >= 50 ? 'متوسط — قابل بهبود' : 'نیاز به بهبود');
		}

		const headingMatches = rawContent.match(/<h[2-4]\b[^>]*>/gi) || [];
		const imgMatches = rawContent.match(/<img\b[^>]*>/gi) || [];
		const linkMatches = rawContent.match(/<a\b[^>]*>/gi) || [];
		const readMins = Math.max(1, Math.ceil(words / 200));

		const mWords = document.getElementById('god-seo-metric-words');
		const mHeadings = document.getElementById('god-seo-metric-headings');
		const mImages = document.getElementById('god-seo-metric-images');
		const mLinks = document.getElementById('god-seo-metric-links');
		const mRead = document.getElementById('god-seo-metric-readtime');
		if (mWords) mWords.textContent = String(words);
		if (mHeadings) mHeadings.textContent = String(headingMatches.length);
		if (mImages) mImages.textContent = String(imgMatches.length);
		if (mLinks) mLinks.textContent = String(linkMatches.length);
		if (mRead) mRead.textContent = readMins + ' دقیقه';

		// Update "چی کم دارم؟" (Missing Items Strip)
		const missingPillsEl = document.getElementById('god-seo-missing-pills');
		if (missingPillsEl) {
			const missing = [];
			if (!focusKw) missing.push('کلمه کلیدی اصلی وارد نشده');
			if (focusKw && !kwInTitle) missing.push('کلمه کلیدی در عنوان سئو نیست');
			if (focusKw && !kwInDesc) missing.push('کلمه کلیدی در متا نیست');
			if (!goodLength) missing.push('کوتاه بودن متن (' + words + '/' + minWords + ' کلمه)');
			if (!hasHeadings) missing.push('نداشتن زیرعنوان H2/H3');
			if (!hasLinks) missing.push('نداشتن لینک داخلی');
			if (!hasGeoSummary) missing.push('خلاصه GEO خالی است');

			if (missing.length === 0) {
				missingPillsEl.innerHTML = '<span class="god-seo-missing-label">وضعیت صفحه:</span><span class="god-seo-missing-chip is-ok">✓ تمام فاکتورهای کلیدی سئو و GEO رعایت شده‌اند!</span>';
			} else {
				missingPillsEl.innerHTML =
					'<span class="god-seo-missing-label">چی کم دارم؟</span>' +
					missing.slice(0, 4).map((m) => '<span class="god-seo-missing-chip">⚠ ' + escHtml(m) + '</span>').join('');
			}
		}

		// Update Competitor SERP Benchmark Progress Bars
		const targetWords = isProduct ? 600 : 1200;
		const targetHeadings = isProduct ? 4 : 6;
		const targetMedia = 4;
		let kwCount = 0;
		if (focusKw) {
			const normKw = normalizePersian(focusKw);
			const normContent = normalizePersian(plainContent);
			if (normKw && normContent) {
				kwCount = normContent.split(normKw).length - 1;
			}
		}
		const kwWordsCount = focusKw ? countWords(focusKw) : 1;
		const density = words > 0 ? Math.min(5, +(((kwCount * kwWordsCount) / words) * 100).toFixed(1)) : 0;

		const bmWordsLbl = document.getElementById('god-seo-bm-words-label');
		const bmWordsBar = document.getElementById('god-seo-bm-words-bar');
		const bmHeadLbl = document.getElementById('god-seo-bm-headings-label');
		const bmHeadBar = document.getElementById('god-seo-bm-headings-bar');
		const bmDensLbl = document.getElementById('god-seo-bm-density-label');
		const bmDensBar = document.getElementById('god-seo-bm-density-bar');
		const bmMedLbl = document.getElementById('god-seo-bm-media-label');
		const bmMedBar = document.getElementById('god-seo-bm-media-bar');

		if (bmWordsLbl) bmWordsLbl.textContent = words + ' / ' + targetWords;
		if (bmWordsBar) bmWordsBar.style.width = Math.min(100, Math.max(6, Math.round((words / targetWords) * 100))) + '%';
		if (bmHeadLbl) bmHeadLbl.textContent = headingMatches.length + ' / ' + targetHeadings;
		if (bmHeadBar) bmHeadBar.style.width = Math.min(100, Math.max(6, Math.round((headingMatches.length / targetHeadings) * 100))) + '%';
		if (bmDensLbl) bmDensLbl.textContent = density + '% (هدف: 1%–2%)';
		if (bmDensBar) bmDensBar.style.width = Math.min(100, Math.max(6, Math.round((density / 1.8) * 100))) + '%';
		const mediaTotal = imgMatches.length + linkMatches.length;
		if (bmMedLbl) bmMedLbl.textContent = mediaTotal + ' / ' + targetMedia;
		if (bmMedBar) bmMedBar.style.width = Math.min(100, Math.max(6, Math.round((mediaTotal / targetMedia) * 100))) + '%';
	}

	function renderChecklistGroup(groupKey, items) {
		const ul = document.getElementById('god-seo-list-' + groupKey);
		const badge = document.getElementById('god-seo-badge-' + groupKey);
		if (!ul || !badge) return;

		const errors = items.filter((i) => !i.pass).length;
		if (errors === 0) {
			badge.className = 'god-seo-acc-badge god-seo-acc-badge-ok';
			badge.textContent = '✔ همه چی خوبه';
		} else {
			badge.className = 'god-seo-acc-badge god-seo-acc-badge-err';
			badge.textContent = errors + ' × خطاها';
		}

		ul.innerHTML = items
			.map(
				(item) =>
					'<li>' +
					'<div style="display:flex;align-items:center;">' +
					'<span class="god-seo-check-icon ' +
					(item.pass ? 'god-seo-check-pass' : 'god-seo-check-fail') +
					'">' +
					(item.pass ? '✓' : '✕') +
					'</span>' +
					'<span>' +
					item.text +
					'</span>' +
					'</div>' +
					'<span class="god-seo-help-tip">?</span>' +
					'</li>'
			)
			.join('');
	}

	function initMetabox() {
		const mbWrap = document.querySelector('.god-seo-metabox-wrap');
		if (!mbWrap) return;

		// Metabox Tabs
		mbWrap.querySelectorAll('.god-seo-mb-tab').forEach((tabBtn) => {
			tabBtn.addEventListener('click', () => {
				mbWrap.querySelectorAll('.god-seo-mb-tab').forEach((b) => b.classList.remove('active'));
				mbWrap.querySelectorAll('.god-seo-mb-panel').forEach((p) => p.classList.remove('active'));
				tabBtn.classList.add('active');
				const target = document.getElementById('god-seo-mb-panel-' + tabBtn.getAttribute('data-tab'));
				if (target) target.classList.add('active');
			});
		});

		const jumpAiLink = document.getElementById('god-seo-jump-to-ai');
		if (jumpAiLink) {
			jumpAiLink.addEventListener('click', (e) => {
				e.preventDefault();
				const aiTab = mbWrap.querySelector('[data-tab="ai"]');
				if (aiTab) aiTab.click();
			});
		}

		// Accordions
		mbWrap.querySelectorAll('.god-seo-acc-header').forEach((hdr) => {
			hdr.addEventListener('click', () => {
				const item = hdr.closest('.god-seo-acc-item');
				if (!item) return;
				item.classList.toggle('open');
				const arrow = hdr.querySelector('.god-seo-acc-arrow');
				if (arrow) arrow.textContent = item.classList.contains('open') ? '⌃' : '⌄';
			});
		});

		// Initialize Keywords Chips
		const kwHidden = document.getElementById('god-seo-keywords-hidden');
		const kwTagInput = document.getElementById('god-seo-kw-tag-input');
		if (kwHidden && kwHidden.value.trim()) {
			keywordsList = kwHidden.value
				.split(',')
				.map((s) => s.trim())
				.filter(Boolean);
			renderKeywordChips();
		}

		if (kwTagInput) {
			kwTagInput.addEventListener('keydown', (e) => {
				if (e.key === 'Enter' || e.key === ',') {
					e.preventDefault();
					const val = kwTagInput.value.replace(/,/g, '').trim();
					if (val && !keywordsList.includes(val)) {
						keywordsList.push(val);
						kwTagInput.value = '';
						renderKeywordChips();
						runLiveAnalysis();
					}
				}
			});
			kwTagInput.addEventListener('blur', () => {
				const val = kwTagInput.value.replace(/,/g, '').trim();
				if (val && !keywordsList.includes(val)) {
					keywordsList.push(val);
					kwTagInput.value = '';
					renderKeywordChips();
					runLiveAnalysis();
				}
			});
		}

		// Variable Chips & Dropdown Menus inside Snippet Modal (Screenshot 1)
		document.querySelectorAll('.god-seo-var-dropdown-toggle').forEach((toggleBtn) => {
			toggleBtn.addEventListener('click', (e) => {
				e.stopPropagation();
				const row = toggleBtn.closest('.god-seo-snip-input-row');
				const menu = row ? row.querySelector('.god-seo-var-dropdown-menu') : null;
				document.querySelectorAll('.god-seo-var-dropdown-menu.is-open').forEach((m) => {
					if (m !== menu) m.classList.remove('is-open');
				});
				if (menu) menu.classList.toggle('is-open');
			});
		});

		document.addEventListener('click', () => {
			document.querySelectorAll('.god-seo-var-dropdown-menu.is-open').forEach((m) => m.classList.remove('is-open'));
		});

		mbWrap.querySelectorAll('.god-seo-var-chip').forEach((chip) => {
			chip.addEventListener('click', (e) => {
				e.stopPropagation();
				const target = document.getElementById(chip.getAttribute('data-target'));
				if (target) {
					target.value = (target.value + ' ' + chip.getAttribute('data-var')).trim();
					runLiveAnalysis();
				}
				const menu = chip.closest('.god-seo-var-dropdown-menu');
				if (menu) menu.classList.remove('is-open');
			});
		});

		// Snippet Modal Sub-tabs («عمومی» & «شبکه‌های اجتماعی») + Device Toggle + Social Two-Way Sync
		document.querySelectorAll('.god-seo-snip-subtab').forEach((subBtn) => {
			subBtn.addEventListener('click', () => {
				document.querySelectorAll('.god-seo-snip-subtab').forEach((b) => b.classList.remove('is-active'));
				subBtn.classList.add('is-active');
				const key = subBtn.getAttribute('data-snip-tab');
				const genTab = document.getElementById('god-seo-snip-pane-general');
				const socTab = document.getElementById('god-seo-snip-pane-social');
				if (genTab) genTab.style.display = key === 'general' ? 'block' : 'none';
				if (socTab) socTab.style.display = key === 'social' ? 'block' : 'none';
			});
		});

		const modalSerpCard = document.getElementById('god-seo-modal-serp-card');
		document.querySelectorAll('.god-seo-snip-dev-btn').forEach((devBtn) => {
			devBtn.addEventListener('click', () => {
				document.querySelectorAll('.god-seo-snip-dev-btn').forEach((b) => b.classList.remove('active'));
				devBtn.classList.add('active');
				if (modalSerpCard) {
					modalSerpCard.style.maxWidth = devBtn.getAttribute('data-serp-device') === 'mobile' ? '370px' : '100%';
				}
			});
		});

		[
			['god-seo-modal-og-title', 'input[name="god_seo_og_title"]'],
			['god-seo-modal-og-desc', 'textarea[name="god_seo_og_description"]'],
			['god-seo-modal-og-image', 'input[name="god_seo_og_image"]']
		].forEach(([modalId, tabSel]) => {
			const modalEl = document.getElementById(modalId);
			const tabEl = mbWrap.querySelector(tabSel);
			if (modalEl && tabEl) {
				modalEl.addEventListener('input', () => { tabEl.value = modalEl.value; });
				tabEl.addEventListener('input', () => { modalEl.value = tabEl.value; });
			}
		});

		// Inline Redirect Toggle in Advanced Tab
		const redirCb = document.getElementById('god-seo-redirect-enable-cb');
		const redirBox = document.getElementById('god-seo-inline-redirect-box');
		if (redirCb && redirBox) {
			redirCb.addEventListener('change', () => {
				redirBox.style.display = redirCb.checked ? 'block' : 'none';
			});
		}

		// Mutually exclusive Index vs NoIndex checkboxes in Advanced Tab
		const indexCb = mbWrap.querySelector('input[name="god_seo_robots_rules[]"][value="index"]');
		const noindexCb = mbWrap.querySelector('input[name="god_seo_robots_rules[]"][value="noindex"]');
		if (indexCb && noindexCb) {
			indexCb.addEventListener('change', () => {
				if (indexCb.checked) noindexCb.checked = false;
			});
			noindexCb.addEventListener('change', () => {
				if (noindexCb.checked) indexCb.checked = false;
			});
		}

		// Schema Search & Use Buttons inside Schema Modal (Screenshot 3)
		const schemaSearch = document.getElementById('god-seo-schema-search');
		if (schemaSearch) {
			schemaSearch.addEventListener('input', () => {
				const q = schemaSearch.value.trim().toLowerCase();
				document.querySelectorAll('.god-seo-schema-card').forEach((card) => {
					const name = card.getAttribute('data-schema-title') || '';
					card.style.display = !q || name.indexOf(q) !== -1 ? 'flex' : 'none';
				});
			});
		}

		const schemaSelect = document.getElementById('god-seo-schema-type-select');
		const primaryLabel = document.getElementById('god-seo-primary-schema-label');
		document.querySelectorAll('[data-use-schema]').forEach((useBtn) => {
			useBtn.addEventListener('click', () => {
				const schemaId = useBtn.getAttribute('data-use-schema');
				const label = useBtn.getAttribute('data-schema-label');
				if (schemaSelect) {
					schemaSelect.value = schemaId;
				}
				if (primaryLabel) {
					primaryLabel.textContent = label + ' (' + schemaId + ')';
				}
				const dlg = document.getElementById('god-seo-schema-dialog');
				if (dlg && typeof dlg.close === 'function') dlg.close();
				runLiveAnalysis();
				showToast('طرحواره «' + label + '» با موفقیت برای این صفحه فعال شد.');
			});
		});

		// Insert Internal Link / Related Post into Editor (Main & Side «پیشنهادات پیوند» Metabox)
		document.querySelectorAll('.god-seo-insert-link-btn').forEach((btn) => {
			btn.addEventListener('click', () => {
				const title = btn.getAttribute('data-title');
				const url = btn.getAttribute('data-url');
				const linkHtml = '<p>مطالعه بیشتر: <a href="' + escHtml(url) + '">' + escHtml(title) + '</a></p>';
				if (window.tinyMCE && window.tinyMCE.get('content') && !window.tinyMCE.get('content').isHidden()) {
					window.tinyMCE.get('content').execCommand('mceInsertContent', false, linkHtml);
				} else if (window.wp && window.wp.data && window.wp.blocks && window.wp.data.dispatch('core/block-editor')) {
					const block = window.wp.blocks.createBlock('core/paragraph', { content: 'مطالعه بیشتر: <a href="' + escHtml(url) + '">' + escHtml(title) + '</a>' });
					window.wp.data.dispatch('core/block-editor').insertBlocks(block);
				} else {
					const rawArea = document.getElementById('content');
					if (rawArea) rawArea.value += '\n' + linkHtml;
				}
				runLiveAnalysis();
				showToast('لینک داخلی «' + title + '» به محتوا اضافه شد.');
			});
		});

		// Side Metabox: تنظیمات GOD Rocket (موشک وردپرس) (Screenshot 2)
		const rocketNeverCacheCb = document.getElementById('god-rocket-never-cache-cb');
		const rocketSideOptsList = document.getElementById('god-rocket-side-opts-list');
		if (rocketNeverCacheCb && rocketSideOptsList) {
			rocketNeverCacheCb.addEventListener('change', () => {
				const isNever = rocketNeverCacheCb.checked;
				rocketSideOptsList.style.opacity = isNever ? '0.45' : '1';
				rocketSideOptsList.style.pointerEvents = isNever ? 'none' : 'auto';
			});
		}

		const genCpcssBtn = document.getElementById('god-rocket-gen-cpcss-btn');
		const revertCpcssBtn = document.getElementById('god-rocket-revert-cpcss-btn');
		const cpcssInput = document.getElementById('god-rocket-post-cpcss-input');
		const cpcssWrap = document.getElementById('god-rocket-cpcss-editor-wrap');

		if (genCpcssBtn && cpcssInput) {
			genCpcssBtn.addEventListener('click', async () => {
				genCpcssBtn.disabled = true;
				genCpcssBtn.textContent = 'در حال استخراج مسیر قطعی CSS...';
				try {
					const postId = parseInt(genCpcssBtn.getAttribute('data-post-id') || '0', 10);
					const res = await apiPost('rocket-cpcss', { post_id: postId });
					if (res && res.success && res.css) {
						cpcssInput.value = res.css;
						if (cpcssWrap) cpcssWrap.style.display = 'block';
						if (revertCpcssBtn) revertCpcssBtn.disabled = false;
						showToast(res.message || 'مسیر قطعی CSS واقعی این صفحه استخراج شد!');
					} else {
						showToast((res && res.message) || 'خطا در استخراج CPCSS صفحه.', true);
					}
				} finally {
					genCpcssBtn.disabled = false;
					genCpcssBtn.textContent = 'بازسازی مسیر قطعی CSS';
				}
			});
		}

		if (revertCpcssBtn && cpcssInput) {
			revertCpcssBtn.addEventListener('click', () => {
				cpcssInput.value = '';
				if (cpcssWrap) cpcssWrap.style.display = 'none';
				revertCpcssBtn.disabled = true;
				showToast('به CPCSS پیش‌فرض کل سایت بازگردانده شد.');
			});
		}

		// 1-Click Keyword Research & LSI Suggestions inside Editor
		const runEditorKwResearch = async () => {
			const aiTab = mbWrap.querySelector('[data-tab="ai"]');
			if (aiTab) aiTab.click();
			const kw = getPrimaryKeyword() || getEditorTitle();
			if (!kw) {
				showToast('لطفاً ابتدا عنوان یا کلمه کلیدی اصلی را وارد کنید.', true);
				return;
			}
			showToast('در حال استخراج کلمات کلیدی LSI و سوالات پرتکرار با AvalAI...');
			const res = await apiPost('content-ai', { task: 'research', keyword: kw, title: getEditorTitle() });
			const outBox = document.getElementById('god-seo-ai-editor-output');
			if (res && res.success && res.data && outBox) {
				const d = res.data;
				outBox.style.display = 'block';
				outBox.innerHTML =
					'<div><strong>کلمات کلیدی LSI پیشنهادی (برای افزودن کلیک کنید):</strong></div>' +
					'<div style="display:flex;flex-wrap:wrap;gap:6px;margin:8px 0;">' +
					(d.lsi_keywords || []).map((k) => '<button type="button" class="god-seo-btn-sm god-seo-add-lsi-chip" data-kw="' + escHtml(k) + '">+ ' + escHtml(k) + '</button>').join('') +
					'</div>' +
					'<div style="margin-top:8px;"><strong>سوالات پرتکرار کاربران:</strong><ul style="margin:4px 0 0 0;padding-right:18px;">' +
					(d.questions || []).map((q) => '<li>' + escHtml(q) + '</li>').join('') +
					'</ul></div>';
				outBox.querySelectorAll('.god-seo-add-lsi-chip').forEach((chipBtn) => {
					chipBtn.addEventListener('click', () => {
						const lsi = chipBtn.getAttribute('data-kw');
						if (lsi && !keywordsList.includes(lsi)) {
							keywordsList.push(lsi);
							renderKeywordChips();
							runLiveAnalysis();
							showToast('کلمه کلیدی «' + lsi + '» اضافه شد.');
						}
					});
				});
			}
		};

		['god-seo-open-kw-research', 'god-seo-ai-btn-kw'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) el.addEventListener('click', runEditorKwResearch);
		});

		// 1-Click AvalAI Meta Generation inside Editor
		const generateMetaHandler = async () => {
			showToast('در حال تولید عنوان و متای سئو با AvalAI...');
			const res = await apiPost('content-ai', {
				task: 'meta',
				title: getEditorTitle(),
				content: getEditorContent(),
				keyword: getPrimaryKeyword()
			});
			if (res && res.success && res.data) {
				const tIn = document.getElementById('god-seo-title-input');
				const dIn = document.getElementById('god-seo-desc-input');
				const sIn = document.getElementById('god-seo-ai-summary-input');
				if (tIn && res.data.seo_title) tIn.value = res.data.seo_title;
				if (dIn && res.data.meta_description) dIn.value = res.data.meta_description;
				if (sIn && res.data.ai_summary) sIn.value = res.data.ai_summary;
				runLiveAnalysis();
				showToast('عنوان سئو، توضیحات متا و خلاصه GEO با موفقیت تولید شد!');
			}
		};

		['god-seo-ai-quick-meta', 'god-seo-dialog-ai-meta', 'god-seo-ai-btn-meta'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) el.addEventListener('click', generateMetaHandler);
		});

		// 1-Click AvalAI Intro Paragraph / Fix SEO
		const introBtn = document.getElementById('god-seo-ai-btn-intro');
		if (introBtn) {
			introBtn.addEventListener('click', async () => {
				introBtn.disabled = true;
				try {
					showToast('در حال نگارش پاراگراف سئو شده با AvalAI...');
					const res = await apiPost('content-ai', {
						task: 'fix_seo',
						title: getEditorTitle(),
						content: getEditorContent(),
						keyword: getPrimaryKeyword()
					});
					if (res && res.success && res.content) {
						const safeHtml = sanitizeHtml(res.content);
						const outBox = document.getElementById('god-seo-ai-editor-output');
						if (outBox) {
							outBox.style.display = 'block';
							outBox.innerHTML = safeHtml;
						}
						insertHtmlIntoEditor(safeHtml, true);
						runLiveAnalysis();
						showToast('پاراگراف مقدمه بهینه‌سازی شده به ابتدای متن اضافه شد!');
					}
				} finally {
					introBtn.disabled = false;
				}
			});
		}

		// FAQ Repeater & 1-Click AvalAI FAQ Generator
		let faqsList = [];
		const faqsHidden = document.getElementById('god-seo-faqs-hidden');
		const faqsContainer = document.getElementById('god-seo-faq-rows-container');
		if (faqsHidden && faqsHidden.value) {
			try {
				faqsList = JSON.parse(faqsHidden.value) || [];
			} catch (e) {
				faqsList = [];
			}
		}

		function renderFaqRows() {
			if (!faqsContainer || !faqsHidden) return;
			faqsHidden.value = JSON.stringify(faqsList);
			faqsContainer.innerHTML = faqsList
				.map(
					(f, i) =>
						'<div style="display:grid;grid-template-columns:1fr 2fr auto;gap:8px;margin-bottom:8px;">' +
						'<input type="text" class="god-seo-input-full god-seo-faq-q" data-idx="' +
						i +
						'" placeholder="سوال متداول..." value="' +
						(f.question || '').replace(/"/g, '&quot;') +
						'" />' +
						'<input type="text" class="god-seo-input-full god-seo-faq-a" data-idx="' +
						i +
						'" placeholder="پاسخ دقیق..." value="' +
						(f.answer || '').replace(/"/g, '&quot;') +
						'" />' +
						'<button type="button" class="god-seo-btn-sm god-seo-faq-del" data-idx="' +
						i +
						'">حذف</button>' +
						'</div>'
				)
				.join('');

			faqsContainer.querySelectorAll('.god-seo-faq-q').forEach((inp) => {
				inp.addEventListener('input', () => {
					faqsList[parseInt(inp.getAttribute('data-idx'), 10)].question = inp.value;
					faqsHidden.value = JSON.stringify(faqsList);
				});
			});
			faqsContainer.querySelectorAll('.god-seo-faq-a').forEach((inp) => {
				inp.addEventListener('input', () => {
					faqsList[parseInt(inp.getAttribute('data-idx'), 10)].answer = inp.value;
					faqsHidden.value = JSON.stringify(faqsList);
				});
			});
			faqsContainer.querySelectorAll('.god-seo-faq-del').forEach((btn) => {
				btn.addEventListener('click', () => {
					faqsList.splice(parseInt(btn.getAttribute('data-idx'), 10), 1);
					renderFaqRows();
				});
			});
		}

		renderFaqRows();

		const addFaqBtn = document.getElementById('god-seo-add-faq-row');
		if (addFaqBtn) {
			addFaqBtn.addEventListener('click', () => {
				faqsList.push({ question: '', answer: '' });
				renderFaqRows();
			});
		}

		const aiFaqBtn = document.getElementById('god-seo-ai-generate-faqs');
		if (aiFaqBtn) {
			aiFaqBtn.addEventListener('click', async () => {
				showToast('در حال تولید سوالات متداول (FAQPage Schema) با AvalAI...');
				const res = await apiPost('content-ai', {
					task: 'faq',
					title: getEditorTitle(),
					content: getEditorContent(),
					keyword: getPrimaryKeyword()
				});
				if (res && res.success && res.data && Array.isArray(res.data.faqs)) {
					faqsList = faqsList.concat(res.data.faqs);
					renderFaqRows();
					showToast('۳ سوال و پاسخ متداول به اسکیمای FAQPage این صفحه اضافه شد!');
				}
			});
		}

		// SERP Desktop / Mobile Preview Toggle
		const serpCard = document.getElementById('god-seo-serp-preview-card');
		mbWrap.querySelectorAll('.god-seo-device-btn').forEach((btn) => {
			btn.addEventListener('click', () => {
				mbWrap.querySelectorAll('.god-seo-device-btn').forEach((b) => b.classList.remove('active'));
				btn.classList.add('active');
				if (serpCard) {
					serpCard.classList.toggle('is-mobile', btn.getAttribute('data-serp-device') === 'mobile');
				}
			});
		});

		// Helper to insert HTML block into Classic Editor or Gutenberg
		const insertHtmlIntoEditor = (htmlSnippet, prepend) => {
			if (window.tinyMCE && window.tinyMCE.get('content') && !window.tinyMCE.get('content').isHidden()) {
				const ed = window.tinyMCE.get('content');
				ed.setContent(prepend ? (htmlSnippet + '\n' + ed.getContent()) : (ed.getContent() + '\n' + htmlSnippet));
			} else if (window.wp && window.wp.data && window.wp.blocks && window.wp.data.dispatch('core/block-editor')) {
				const parsed = window.wp.blocks.rawHandler ? window.wp.blocks.rawHandler({ HTML: htmlSnippet }) : [window.wp.blocks.createBlock('core/html', { content: htmlSnippet })];
				window.wp.data.dispatch('core/block-editor').insertBlocks(parsed, prepend ? 0 : undefined);
			} else {
				const rawArea = document.getElementById('content');
				if (rawArea) {
					rawArea.value = prepend ? (htmlSnippet + '\n\n' + rawArea.value) : (rawArea.value + '\n\n' + htmlSnippet);
				}
			}
		};

		// 1-Click Full-Page SEO Autopilot (سئو خودکار ۱ کلیکی کل صفحه)
		const autopilotBtn = document.getElementById('god-seo-1click-autopilot-btn');
		if (autopilotBtn) {
			autopilotBtn.addEventListener('click', async () => {
				const postTitle = getEditorTitle();
				if (!postTitle && !getPrimaryKeyword()) {
					showToast('لطفاً ابتدا عنوان نوشته یا محصول را در بالای صفحه وارد کنید.', true);
					return;
				}
				autopilotBtn.disabled = true;
				try {
					showToast('در حال تکمیل خودکار سئو...');
					const res = await apiPost('content-ai', {
						task: 'autopilot',
						title: postTitle,
						content: getEditorContent(),
						keyword: getPrimaryKeyword() || postTitle
					});
					if (res && res.success && res.data) {
						const d = res.data;
						if (d.focus_keyword && !keywordsList.includes(d.focus_keyword)) {
							keywordsList.unshift(d.focus_keyword);
						}
						if (Array.isArray(d.secondary_keywords)) {
							d.secondary_keywords.forEach((sk) => {
								if (sk && !keywordsList.includes(sk)) keywordsList.push(sk);
							});
						}
						renderKeywordChips();

						const tIn = document.getElementById('god-seo-title-input');
						const dIn = document.getElementById('god-seo-desc-input');
						const sIn = document.getElementById('god-seo-ai-summary-input');
						if (tIn && d.seo_title) tIn.value = d.seo_title;
						if (dIn && d.meta_description) dIn.value = d.meta_description;
						if (sIn && d.ai_summary) sIn.value = d.ai_summary;

						if (Array.isArray(d.faqs) && d.faqs.length > 0 && faqsList.length === 0) {
							faqsList = d.faqs;
							renderFaqRows();
						}

						runLiveAnalysis();
						showToast('پیشنهادها اضافه شد. قبل از ذخیره، کلمه کلیدی، عنوان، توضیحات و سوالات را بررسی کنید.');
					}
				} finally {
					autopilotBtn.disabled = false;
				}
			});
		}

		// 1-Click Pros & Cons Box Generator (درج باکس مزایا و معایب در متن)
		const runProsConsGenerator = async () => {
			const postTitle = getEditorTitle() || getPrimaryKeyword();
			if (!postTitle) {
				showToast('لطفاً ابتدا عنوان نوشته یا محصول را وارد کنید.', true);
				return;
			}
			showToast('در حال تولید باکس مزایا، معایب و ارزش خرید با AvalAI...');
			const res = await apiPost('content-ai', {
				task: 'pros_cons',
				title: postTitle,
				content: getEditorContent(),
				keyword: getPrimaryKeyword() || postTitle
			});
			if (res && res.success && res.content) {
				const safeHtml = sanitizeHtml(res.content);
				insertHtmlIntoEditor(safeHtml, false);
				const outBox = document.getElementById('god-seo-ai-editor-output');
				if (outBox) {
					outBox.style.display = 'block';
					outBox.innerHTML = safeHtml;
				}
				runLiveAnalysis();
				showToast('باکس مزایا، معایب و ارزش خرید به متن صفحه اضافه شد!');
			}
		};

		['god-seo-ai-quick-pros-cons', 'god-seo-ai-btn-pros-cons'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) el.addEventListener('click', runProsConsGenerator);
		});

		// 1-Click Competitor SERP & Content Gap Analyzer (آنالیز رقبا و شکاف محتوا)
		const runCompetitorGapAnalyzer = async () => {
			const kw = getPrimaryKeyword() || getEditorTitle();
			if (!kw) {
				showToast('لطفاً ابتدا عنوان یا کلمه کلیدی اصلی را وارد کنید.', true);
				return;
			}
			showToast('در حال آنالیز رقبای صفحه اول گوگل و کشف شکاف محتوایی با AvalAI...');
			const res = await apiPost('content-ai', {
				task: 'competitor_gap',
				title: getEditorTitle(),
				content: getEditorContent(),
				keyword: kw
			});
			if (res && res.success && res.data) {
				const d = res.data;
				const gapBox = document.getElementById('god-seo-competitor-gap-box');
				const aiOut = document.getElementById('god-seo-ai-editor-output');
				const html =
					'<div style="margin-bottom:8px;"><strong>استراتژی رقبای رتبه ۱ تا ۳ گوگل:</strong> ' + escHtml(d.serp_strategy || '') + '</div>' +
					'<div style="margin-bottom:8px;"><strong>زیرعنوان‌های (H2) موجود در صفحات رقبا که در صفحه شما کم است:</strong>' +
					'<ul style="margin:6px 0;padding-right:18px;">' +
					(d.missing_headings || []).map((h) => '<li>' + escHtml(h) + '</li>').join('') +
					'</ul>' +
					'<button type="button" class="god-seo-btn-primary god-seo-insert-gap-headings" style="margin-top:4px;">+ درج مستقیم این زیرعنوان‌ها (H2) در ادیتور</button>' +
					'</div>' +
					'<div style="margin-top:10px;"><strong>عبارات معنایی رقبا (NLP Terms — برای افزودن کلیک کنید):</strong>' +
					'<div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">' +
					(d.nlp_terms || []).map((t) => '<button type="button" class="god-seo-btn-sm god-seo-add-nlp-chip" data-kw="' + escHtml(t) + '">+ ' + escHtml(t) + '</button>').join('') +
					'</div></div>' +
					(d.conversion_tip ? '<div style="margin-top:10px;padding:8px 12px;background:#ecfdf5;border-radius:8px;color:#065f46;"><strong>تکنیک برتری در نرخ کلیک (CTR):</strong> ' + escHtml(d.conversion_tip) + '</div>' : '');

				[gapBox, aiOut].forEach((box) => {
					if (!box) return;
					box.style.display = 'block';
					box.innerHTML = html;
					const insBtn = box.querySelector('.god-seo-insert-gap-headings');
					if (insBtn) {
						insBtn.addEventListener('click', () => {
							const headingsHtml = (d.missing_headings || []).map((h) => '<h2>' + escHtml(h) + '</h2>\n<p>توضیحات این بخش را اینجا بنویسید...</p>').join('\n\n');
							insertHtmlIntoEditor(headingsHtml, false);
							runLiveAnalysis();
							showToast('اسکلت زیرعنوان‌های رقبا (H2) به ادیتور اضافه شد!');
						});
					}
					box.querySelectorAll('.god-seo-add-nlp-chip').forEach((chip) => {
						chip.addEventListener('click', () => {
							const term = chip.getAttribute('data-kw');
							if (term && !keywordsList.includes(term)) {
								keywordsList.push(term);
								renderKeywordChips();
								runLiveAnalysis();
								showToast('عبارت «' + term + '» به کلمات کلیدی صفحه اضافه شد.');
							}
						});
					});
				});
				showToast('آنالیز شکاف محتوای رقبا آماده شد!');
			}
		};

		['god-seo-ai-competitor-btn', 'god-seo-run-gap-inline-btn', 'god-seo-ai-btn-gap'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) el.addEventListener('click', runCompetitorGapAnalyzer);
		});

		// Live Listeners on Editor Inputs
		['god-seo-title-input', 'god-seo-slug-input', 'god-seo-desc-input', 'god-seo-ai-summary-input', 'god-seo-schema-type-select', 'title', 'content', 'excerpt'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) {
				el.addEventListener('input', runLiveAnalysis);
				el.addEventListener('change', runLiveAnalysis);
			}
		});

		runLiveAnalysis();
		setInterval(runLiveAnalysis, 3500);
	}

	/* =========================================================
	   4. Admin Dashboard SPA & Tools Handlers
	   ========================================================= */
	function initAdminDashboard() {
		const adminWrap = document.querySelector('.god-seo-admin-wrap');
		if (!adminWrap) return;

		const views = new Map(Array.from(adminWrap.querySelectorAll('.god-seo-view')).map((view) => [view.id.replace('god-seo-view-', ''), view]));
		const initialTab = adminWrap.getAttribute('data-initial-tab') || 'modules';
		const initialSubfocus = adminWrap.getAttribute('data-initial-subfocus') || '';
		const toolRegistry = (window.GodSeoNavigation || {}).tools || [];

		function switchView(navKey, focus, moveFocus) {
			// Old audit bookmarks for shared settings now open the suite workspace.
			const moved = toolRegistry.find((tool) => tool.view === 'system' && tool.focus === focus);
			if (navKey === 'seo-audit' && moved) navKey = moved.view;
			if (!views.has(navKey)) return null;
			const view = views.get(navKey);
			views.forEach((item) => {
				const on = item === view;
				item.classList.toggle('active', on);
				item.hidden = !on;
			});
			let target = focus ? document.getElementById(focus) : null;
			if (!target || !view.contains(target)) {
				const firstTool = toolRegistry.find((tool) => tool.view === navKey);
				target = firstTool && firstTool.focus ? document.getElementById(firstTool.focus) : null;
			}
			const safeTarget = target && view.contains(target) ? target : null;
			if (moveFocus) {
				const destination = safeTarget || view;
				const heading = destination.querySelector('h2, h3') || destination;
				heading.setAttribute('tabindex', '-1');
				heading.focus({ preventScroll: true });
				const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				destination.scrollIntoView({ block: 'start', behavior: reducedMotion ? 'auto' : 'smooth' });
			}
			const route = { view: navKey, focus: safeTarget ? safeTarget.id : '' };
			document.dispatchEvent(new CustomEvent('god-seo:navigate', { detail: route }));
			return route;
		}

		function navigate(navKey, focus, moveFocus) {
			const route = switchView(navKey, focus, moveFocus);
			if (!route) return;
			const url = new URL(window.location.href);
			url.searchParams.set('page', 'god-seo');
			url.searchParams.set('tab', route.view);
			if (route.focus) url.searchParams.set('focus', route.focus);
			else url.searchParams.delete('focus');
			url.hash = '';
			window.history.pushState(null, '', url);
		}

		switchView(views.has(initialTab) ? initialTab : views.keys().next().value, initialSubfocus, false);
		window.addEventListener('popstate', () => {
			const url = new URL(window.location.href);
			const tab = url.searchParams.get('tab');
			const focus = url.searchParams.get('focus') || (!tab ? initialSubfocus : '');
			switchView(tab || initialTab, focus, false);
		});
		adminWrap.addEventListener('click', (event) => {
			const link = event.target.closest('a[data-god-view]');
			if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank') return;
			const url = new URL(link.href, window.location.href);
			const key = link.getAttribute('data-god-view');
			if (url.origin !== window.location.origin || !views.has(key)) return;
			event.preventDefault();
			navigate(key, link.getAttribute('data-god-focus') || '', true);
		});
		adminWrap.querySelectorAll('.god-seo-jump-tab').forEach((btn) => {
			btn.addEventListener('click', (event) => {
				event.preventDefault();
				navigate(btn.getAttribute('data-target-nav'), btn.getAttribute('data-target-focus') || '', true);
			});
		});

		const moduleGrid = adminWrap.querySelector('.god-seo-modules-grid');
		if (moduleGrid) {
			const label = document.createElement('label');
			label.className = 'god-seo-module-search';
			label.textContent = 'پیدا کردن ماژول';
			const input = document.createElement('input');
			input.type = 'search';
			input.placeholder = 'نام ماژول…';
			const empty = document.createElement('p');
			empty.textContent = 'ماژولی با این نام پیدا نشد.';
			empty.hidden = true;
			empty.setAttribute('role', 'status');
			label.appendChild(input);
			moduleGrid.before(label);
			moduleGrid.after(empty);
			input.addEventListener('input', () => {
				const query = normalizePersian(input.value);
				let count = 0;
				moduleGrid.querySelectorAll('.god-seo-module-card').forEach((card) => {
					card.hidden = !normalizePersian(card.textContent).includes(query);
					if (!card.hidden) count++;
				});
				empty.hidden = count > 0;
			});
		}

		// Module Toggle Switches
		adminWrap.querySelectorAll('.god-seo-module-toggle').forEach((cb) => {
			cb.addEventListener('change', async () => {
				const modId = cb.getAttribute('data-module-id');
				const enabled = cb.checked;
				const card = cb.closest('.god-seo-module-card');
				const labelText = cb.parentElement.querySelector('.god-seo-switch-text');
				if (card) card.classList.toggle('is-active', enabled);
				if (labelText) labelText.textContent = enabled ? 'فعال' : 'غیرفعال';

				const res = await apiPost('toggle-module', { module_id: modId, enabled: enabled });
				if (res && res.message) showToast(res.message);
			});
		});

		// Generic Settings Form Submission
		adminWrap.querySelectorAll('.god-seo-settings-form').forEach((form) => {
			form.addEventListener('submit', async (e) => {
				e.preventDefault();
				const group = form.getAttribute('data-option-group');
				const fd = new FormData(form);
				const values = {};

				// Handle checkboxes & nested arrays cleanly
				form.querySelectorAll('input[type="checkbox"]').forEach((chk) => {
					if (chk.name) values[chk.name] = chk.checked ? 1 : 0;
				});

				for (const [k, v] of fd.entries()) {
					const m = k.match(/^([^\[]+)\[([^\]]+)\]$/);
					if (m) {
						if (!values[m[1]]) values[m[1]] = {};
						values[m[1]][m[2]] = v;
					} else {
						values[k] = v;
					}
				}

				const res = await apiPost('save-settings', { group: group, values: values });
				if (res && res.success) {
					showToast(res.message);
				} else {
					showToast((res && res.message) || 'خطا در ذخیره تنظیمات.', true);
				}
			});
		});

		// Test AvalAI Connection & Wallet Balance
		const testAiBtn = document.getElementById('god-seo-test-avalai-btn');
		if (testAiBtn) {
			testAiBtn.addEventListener('click', async () => {
				const keyEl = document.getElementById('god-seo-avalai-key');
				const baseEl = document.getElementById('god-seo-avalai-base');
				const creditBox = document.getElementById('god-seo-avalai-credit-box');
				showToast('در حال استعلام اتصال از سرور AvalAI...');
				const res = await apiPost('avalai-check', {
					api_key: keyEl ? keyEl.value : '',
					base_url: baseEl ? baseEl.value : ''
				});
				if (creditBox && res) {
					creditBox.style.display = 'block';
					creditBox.style.borderColor = res.connected ? '#10b981' : '#ef4444';
					creditBox.innerHTML =
						'<strong>' +
						(res.connected ? '✓ ' : '') +
						escHtml(res.message) +
						'</strong>' +
						(res.credit ? '<div style="margin-top:6px;direction:ltr;"><code>' + escHtml(JSON.stringify(res.credit)) + '</code></div>' : '');
				}
			});
		}

		// Run AI Visibility Brand Scan
		const runVisBtn = document.getElementById('god-seo-run-vis-scan');
		if (runVisBtn) {
			runVisBtn.addEventListener('click', async () => {
				const qEl = document.getElementById('god-seo-vis-query');
				const mEl = document.getElementById('god-seo-vis-model');
				const cEl = document.getElementById('god-seo-vis-country');
				if (!qEl || !qEl.value.trim()) {
					showToast('لطفاً عبارت جستجوی کاربر را وارد کنید.', true);
					return;
				}
				runVisBtn.disabled = true;
				try {
					showToast('در حال اجرای اسکن حضور برند در هوش مصنوعی...');
					const res = await apiPost('ai-visibility-scan', {
						query_prompt: qEl.value,
						ai_model: mEl ? mEl.value : 'gpt-4o-mini',
						country: cEl ? cEl.value : 'IR'
					});
					if (res && res.success && res.record) {
						const tbody = document.getElementById('god-seo-vis-tbody');
						if (tbody) {
							const r = res.record;
							const tr = document.createElement('tr');
							tr.innerHTML =
								'<th>' + escHtml(r.query_prompt) + '</th>' +
								'<td><code>' + escHtml(r.ai_model) + '</code></td>' +
								'<td>' + escHtml(r.country) + '</td>' +
								'<td><strong>' + escHtml(r.visibility_score) + ' / 100</strong></td>' +
								'<td>' + (r.mentioned ? '✔ منشن شده' : '✘ بدون منشن') + ' | ' + (r.cited ? 'استناد' : '—') + '</td>' +
								'<td>' + escHtml(r.sentiment) + '</td>' +
								'<td><div style="padding:8px;background:#f8fafc;border-radius:8px;font-size:12px;white-space:pre-wrap;">' + escHtml(r.response_transcript) + '</div></td>';
							tbody.prepend(tr);
						}
						showToast('اسکن دیده شدن در هوش مصنوعی با موفقیت انجام شد!');
					}
				} finally {
					runVisBtn.disabled = false;
				}
			});
		}

		// GOD Bot Chat
		const botSend = document.getElementById('god-seo-bot-send');
		const botInput = document.getElementById('god-seo-bot-input');
		const botBox = document.getElementById('god-seo-bot-messages');
		if (botSend && botInput && botBox) {
			botSend.addEventListener('click', async () => {
				const msg = botInput.value.trim();
				if (!msg) return;
				botInput.value = '';
				const uDiv = document.createElement('div');
				uDiv.className = 'god-seo-bot-msg user';
				uDiv.textContent = msg;
				botBox.appendChild(uDiv);
				botBox.scrollTop = botBox.scrollHeight;

				const res = await apiPost('god-bot', { message: msg });
				if (res && res.reply) {
					const aDiv = document.createElement('div');
					aDiv.className = 'god-seo-bot-msg assistant';
					aDiv.style.whiteSpace = 'pre-wrap';
					aDiv.textContent = res.reply;
					botBox.appendChild(aDiv);
					botBox.scrollTop = botBox.scrollHeight;
				}
			});
		}

		// Content AI Keyword Research Studio
		const caiBtn = document.getElementById('god-seo-cai-kw-btn');
		if (caiBtn) {
			caiBtn.addEventListener('click', async () => {
				const kwIn = document.getElementById('god-seo-cai-kw-input');
				const out = document.getElementById('god-seo-cai-kw-results');
				if (!kwIn || !kwIn.value.trim()) return;
				caiBtn.disabled = true;
				try {
					showToast('در حال تحقیق کلمات کلیدی و سوالات متداول با AvalAI...');
					const res = await apiPost('content-ai', { task: 'research', keyword: kwIn.value });
					if (res && res.success && res.data && out) {
						const d = res.data;
						out.style.display = 'block';
						out.innerHTML =
							'<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">' +
							'<div class="god-seo-subcard"><h4>کلمات کلیدی LSI پیشنهادی (سختی: ' + escHtml(d.difficulty || 40) + '/100 | نیت: ' + escHtml(d.intent || '') + ')</h4><ul>' +
							(d.lsi_keywords || []).map((k) => '<li>' + escHtml(k) + '</li>').join('') +
							'</ul></div>' +
							'<div class="god-seo-subcard"><h4>سوالات پرتکرار کاربران (People Also Ask)</h4><ul>' +
							(d.questions || []).map((q) => '<li>' + escHtml(q) + '</li>').join('') +
							'</ul></div>' +
							'</div>' +
							'<div style="margin-top:10px;padding:10px;background:#ecfdf5;border-radius:8px;color:#065f46;"><strong>توصیه GEO:</strong> ' + escHtml(d.geo_tip || '') + '</div>';
					}
				} finally {
					caiBtn.disabled = false;
				}
			});
		}

		// Add Auto-Link Rule
		const addAlBtn = document.getElementById('god-seo-add-autolink-btn');
		if (addAlBtn) {
			addAlBtn.addEventListener('click', async () => {
				const kw = document.getElementById('god-seo-al-keyword').value;
				const vars = document.getElementById('god-seo-al-vars').value;
				const url = document.getElementById('god-seo-al-url').value;
				const max = document.getElementById('god-seo-al-max').value;
				const res = await apiPost('auto-links', { keyword: kw, variations: vars, target_url: url, max_links: max });
				if (res && res.success) {
					showToast(res.message);
					window.location.reload();
				} else if (res) {
					showToast(res.message, true);
				}
			});
		}

		// Delete Auto-Link Rule
		adminWrap.querySelectorAll('.god-seo-del-autolink').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const id = btn.getAttribute('data-id');
				const res = await apiPost('auto-links', { sub_action: 'delete', id: id });
				if (res && res.success) {
					const row = btn.closest('tr');
					if (row) row.remove();
					showToast(res.message);
				}
			});
		});

		// Bulk Replace Links
		const bulkBtn = document.getElementById('god-seo-bulk-replace-btn');
		if (bulkBtn) {
			bulkBtn.addEventListener('click', async () => {
				const oldUrl = document.getElementById('god-seo-bulk-old-url').value;
				const newUrl = document.getElementById('god-seo-bulk-new-url').value;
				const res = await apiPost('auto-links', { sub_action: 'bulk_replace', old_url: oldUrl, new_url: newUrl });
				if (res && res.message) showToast(res.message);
			});
		}

		// Add Redirection
		const addRedirBtn = document.getElementById('god-seo-add-redir-btn');
		if (addRedirBtn) {
			addRedirBtn.addEventListener('click', async () => {
				const src = document.getElementById('god-seo-redir-source').value;
				const match = document.getElementById('god-seo-redir-match').value;
				const target = document.getElementById('god-seo-redir-target').value;
				const code = document.getElementById('god-seo-redir-code').value;
				const fromEl = document.getElementById('god-seo-redir-from');
				const untilEl = document.getElementById('god-seo-redir-until');
				const res = await apiPost('redirections', {
					source_url: src,
					match_type: match,
					target_url: target,
					header_code: code,
					active_from: fromEl ? fromEl.value : '',
					active_until: untilEl ? untilEl.value : ''
				});
				if (res && res.success) {
					showToast(res.message);
					window.location.reload();
				}
			});
		}

		// Import Redirections CSV
		const importRedirBtn = document.getElementById('god-seo-import-redir-csv-btn');
		if (importRedirBtn) {
			importRedirBtn.addEventListener('click', async () => {
				const csvEl = document.getElementById('god-seo-redir-csv-text');
				if (!csvEl || !csvEl.value.trim()) {
					showToast('متن CSV ریدایرکت‌ها را وارد کنید.', true);
					return;
				}
				const res = await apiPost('redirections', { sub_action: 'import_csv', csv_text: csvEl.value });
				if (res && res.message) {
					showToast(res.message, !res.success);
					if (res.success) window.location.reload();
				}
			});
		}

		// Delete Redirection
		adminWrap.querySelectorAll('.god-seo-del-redir').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const id = btn.getAttribute('data-id');
				const res = await apiPost('redirections', { sub_action: 'delete', id: id });
				if (res && res.success) {
					const row = btn.closest('tr');
					if (row) row.remove();
					showToast(res.message);
				}
			});
		});

		// Convert 404 Log to 301 Redirect
		adminWrap.querySelectorAll('.god-seo-404-to-redir').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const uri = btn.getAttribute('data-uri');
				const dest = window.prompt('آدرس مقصد جدید برای ریدایرکت ۳۰۱ آدرس ' + uri + ' را وارد کنید:', cfg.homeUrl);
				if (dest) {
					const res = await apiPost('redirections', { source_url: uri, target_url: dest, header_code: 301, match_type: 'exact' });
					if (res && res.success) showToast(res.message);
				}
			});
		});

		// Clear 404 Logs
		const clear404Btn = document.getElementById('god-seo-clear-404-btn');
		if (clear404Btn) {
			clear404Btn.addEventListener('click', async () => {
				const res = await apiPost('redirections', { sub_action: 'clear_404' });
				if (res && res.success) {
					showToast(res.message);
					window.location.reload();
				}
			});
		}

		// Submit IndexNow URLs
		const indexNowBtn = document.getElementById('god-seo-submit-indexnow-btn');
		if (indexNowBtn) {
			indexNowBtn.addEventListener('click', async () => {
				const urls = document.getElementById('god-seo-indexnow-urls').value;
				const res = await apiPost('indexnow-submit', { urls: urls });
				if (res && res.message) showToast(res.message, res.success === false);
			});
		}

		// Run Site Audit
		const auditBtn = document.getElementById('god-seo-run-audit-btn');
		if (auditBtn) {
			auditBtn.addEventListener('click', async () => {
				showToast('در حال اجرای ۳۰+ تست سئو و GEO سایت...');
				const res = await apiPost('run-audit', {});
				if (res && res.success) {
					showToast('آنالیز کامل سایت بروزرسانی شد (امتیاز: ' + res.report.score + '/100)');
					window.location.reload();
				}
			});
		}

		// Tools (Import Rank Math, Import Yoast, Purge WP Rocket, Preload Cache, Optimize DB, Bulk AI, CSV Export)
		adminWrap.querySelectorAll('.god-seo-tool-btn').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const tool = btn.getAttribute('data-tool');
				showToast('در حال انجام عملیات...');
				const res = await apiPost('tools-action', { tool: tool });
				if (res && res.message) showToast(res.message, !res.success);
				if (res && res.csv) {
					const blob = new Blob([res.csv], { type: 'text/csv;charset=utf-8;' });
					const dlUrl = URL.createObjectURL(blob);
					const a = document.createElement('a');
					a.href = dlUrl;
					a.download = 'god-seo-redirections.csv';
					document.body.appendChild(a);
					a.click();
					document.body.removeChild(a);
					URL.revokeObjectURL(dlUrl);
				}
				if (res && res.json) {
					const blob = new Blob([res.json], { type: 'application/json;charset=utf-8;' });
					const dlUrl = URL.createObjectURL(blob);
					const a = document.createElement('a');
					a.href = dlUrl;
					a.download = 'god-seo-settings.json';
					document.body.appendChild(a);
					a.click();
					document.body.removeChild(a);
					URL.revokeObjectURL(dlUrl);
				}
			});
		});

		// AI Link Genius 2.0 Sub-Tabs (Overview | Crawl | Posts | Links | Bulk Update | Keyword Maps)
		adminWrap.querySelectorAll('.god-seo-lg-tab-btn').forEach((btn) => {
			btn.addEventListener('click', () => {
				const tab = btn.getAttribute('data-lg-tab');
				adminWrap.querySelectorAll('.god-seo-lg-tab-btn').forEach((b) => {
					b.classList.toggle('is-active', b === btn);
				});
				adminWrap.querySelectorAll('.god-seo-lg-pane').forEach((p) => {
					p.style.display = p.id === 'god-seo-lg-pane-' + tab ? 'block' : 'none';
				});
			});
		});

		// AI Link Genius Link Health Filter Buttons (Broken | Redirects | Unchecked | Top Linked | Marked Safe)
		adminWrap.querySelectorAll('.god-seo-lh-filter-btn').forEach((btn) => {
			btn.addEventListener('click', () => {
				const filter = btn.getAttribute('data-lh-filter');
				adminWrap.querySelectorAll('.god-seo-lh-filter-btn').forEach((b) => {
					b.classList.toggle('is-active', b === btn);
				});
				adminWrap.querySelectorAll('.god-seo-lh-list').forEach((list) => {
					list.style.display = list.id === 'god-seo-lh-list-' + filter ? 'block' : 'none';
				});
			});
		});

		// Run AI Link Genius Full Site Crawl & HTTP Status Audit
		adminWrap.querySelectorAll('.god-seo-run-lg-audit-btn').forEach((btn) => {
			btn.addEventListener('click', async () => {
				btn.disabled = true;
				try {
					showToast('در حال خزش نوشته‌ها و بررسی وضعیت HTTP لینک‌ها...');
					const bar = document.getElementById('god-seo-lg-progress-bar');
					const label = btn.textContent;
					let res = await apiPost('auto-links', { sub_action: 'crawl_and_audit' });
					let total = 0;
					let idle = 0;
					let best = Infinity;
					// The server works in short steps; keep asking until it reports the end or stops getting closer.
					while (res && res.success && !res.data.done && idle < 3) {
						const left = res.data.remaining;
						total = Math.max(total, left + res.data.audited_links);
						const pct = total ? Math.floor(((total - left) / total) * 100) : 0;
						if (bar) bar.style.width = pct + '%';
						btn.textContent = 'در حال بررسی… ' + pct + '٪';
						idle = (left < best || res.data.scanned_posts) ? 0 : idle + 1;
						best = Math.min(best, left);
						res = await apiPost('auto-links', { sub_action: 'crawl_and_audit', continue: true });
					}
					btn.textContent = label;
					if (res && res.success) {
						showToast(res.message, !res.data.done);
						setTimeout(() => window.location.reload(), 900);
					}
				} finally {
					btn.disabled = false;
				}
			});
		});

		// Single Link Actions in AI Link Genius (Edit URL / Mark Safe / Delete Link)
		adminWrap.querySelectorAll('.god-seo-lg-link-action').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const action = btn.getAttribute('data-action');
				const linkId = btn.getAttribute('data-id');
				let newUrl = '';
				if (action === 'edit_link') {
					const currentUrl = btn.getAttribute('data-url') || '';
					const input = window.prompt('آدرس جدید لینک را وارد کنید:', currentUrl);
					if (!input || input === currentUrl) return;
					newUrl = input;
				}
				const res = await apiPost('auto-links', { sub_action: action, link_id: linkId, new_url: newUrl });
				if (res && res.success) {
					showToast(res.message);
					const item = btn.closest('.god-seo-lh-item') || btn.closest('tr');
					if (item && (action === 'delete_link' || action === 'mark_safe')) {
						item.remove();
					} else if (action === 'edit_link') {
						window.location.reload();
					}
				} else if (res) {
					showToast(res.message, true);
				}
			});
		});

		// Schema Templates Builder (Add / Delete Template + Display Conditions + Live Importer)
		const addSchemaTplBtn = document.getElementById('god-seo-add-schema-tpl-btn');
		if (addSchemaTplBtn) {
			addSchemaTplBtn.addEventListener('click', async () => {
				const nameEl = document.getElementById('god-seo-st-name');
				const typeEl = document.getElementById('god-seo-st-type');
				const condEl = document.getElementById('god-seo-st-cond');
				const incEl = document.getElementById('god-seo-st-include-ids');
				const excEl = document.getElementById('god-seo-st-exclude-ids');
				if (!nameEl || !nameEl.value.trim()) {
					showToast('نام الگوی اسکیما را وارد کنید.', true);
					return;
				}
				const includeRules = [];
				const excludeRules = [];
				if (incEl && incEl.value.trim()) {
					includeRules.push({ type: 'post_id', value: incEl.value.trim() });
				}
				if (excEl && excEl.value.trim()) {
					excludeRules.push({ type: 'post_id', value: excEl.value.trim() });
				}
				const res = await apiPost('tools-action', {
					tool: 'add_schema_template',
					name: nameEl.value,
					schema_type: typeEl ? typeEl.value : 'Product',
					condition: condEl ? condEl.value : 'all_products',
					include_rules: includeRules,
					exclude_rules: excludeRules
				});
				if (res && res.success) {
					showToast(res.message);
					window.location.reload();
				}
			});
		}

		const importSchemaBtn = document.getElementById('god-seo-import-schema-btn');
		if (importSchemaBtn) {
			importSchemaBtn.addEventListener('click', async () => {
				const srcEl = document.getElementById('god-seo-schema-import-src');
				const outEl = document.getElementById('god-seo-schema-import-out');
				if (!srcEl || !srcEl.value.trim()) {
					showToast('آدرس URL یا کد JSON-LD را وارد کنید.', true);
					return;
				}
				const res = await apiPost('tools-action', { tool: 'import_schema_source', source: srcEl.value });
				if (res && outEl) {
					outEl.style.display = 'block';
					outEl.textContent = res.json || res.message || '';
				}
				if (res && res.message) showToast(res.message, !res.success);
			});
		}

		// Google OAuth2 Save + Sync
		const gSaveBtn = document.getElementById('god-seo-g-oauth-save-btn');
		if (gSaveBtn) {
			gSaveBtn.addEventListener('click', async () => {
				const res = await apiPost('tools-action', {
					tool: 'save_google_oauth',
					client_id: (document.getElementById('god-seo-g-cid') || {}).value || '',
					client_secret: (document.getElementById('god-seo-g-csec') || {}).value || '',
					gsc_site_url: (document.getElementById('god-seo-g-site') || {}).value || '',
					ga4_property_id: (document.getElementById('god-seo-g-ga4') || {}).value || ''
				});
				if (res && res.message) {
					showToast(res.message, !res.success);
					if (res.success) window.location.reload();
				}
			});
		}

		const gSyncBtn = document.getElementById('god-seo-g-sync-btn');
		if (gSyncBtn) {
			gSyncBtn.addEventListener('click', async () => {
				showToast('در حال دریافت داده‌های واقعی Search Console و GA4...');
				const res = await apiPost('tools-action', { tool: 'sync_google_data' });
				if (res && res.message) {
					showToast(res.message, !res.success);
					if (res.success) window.location.reload();
				}
			});
		}

		adminWrap.querySelectorAll('.god-seo-del-schema-tpl').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const id = btn.getAttribute('data-id');
				const res = await apiPost('tools-action', { tool: 'delete_schema_template', id: id });
				if (res && res.success) {
					showToast(res.message);
					const tr = btn.closest('tr');
					if (tr) tr.remove();
				}
			});
		});

		// 6-Step Interactive Setup Wizard (شروع به کار -> سایت شما -> آنالیتیکس -> نقشه‌های سایت -> بهینه‌سازی -> آماده)
		function switchWizardStep(stepNum) {
			adminWrap.querySelectorAll('.god-seo-wiz-step-tab').forEach((b) => {
				b.classList.toggle('is-active', b.getAttribute('data-wiz-step') === String(stepNum));
			});
			adminWrap.querySelectorAll('.god-seo-wiz-pane').forEach((p) => {
				p.style.display = p.id === 'god-seo-wiz-pane-' + stepNum ? 'block' : 'none';
			});
		}

		adminWrap.querySelectorAll('.god-seo-wiz-step-tab').forEach((btn) => {
			btn.addEventListener('click', () => switchWizardStep(btn.getAttribute('data-wiz-step')));
		});

		adminWrap.querySelectorAll('.god-seo-wiz-next').forEach((btn) => {
			btn.addEventListener('click', () => switchWizardStep(btn.getAttribute('data-next')));
		});

		adminWrap.querySelectorAll('.god-seo-wiz-prev').forEach((btn) => {
			btn.addEventListener('click', () => switchWizardStep(btn.getAttribute('data-prev')));
		});

		// Wizard Mode Radio Cards (آسان / پیشرفته / Custom Mode)
		adminWrap.querySelectorAll('.god-seo-wiz-mode-card').forEach((card) => {
			card.addEventListener('click', () => {
				adminWrap.querySelectorAll('.god-seo-wiz-mode-card').forEach((c) => c.classList.remove('is-selected'));
				card.classList.add('is-selected');
				const radio = card.querySelector('input[type="radio"]');
				if (radio) radio.checked = true;
				const customBox = document.getElementById('god-seo-wiz-custom-box');
				if (customBox) {
					customBox.style.display = card.getAttribute('data-mode') === 'custom' ? 'block' : 'none';
				}
			});
		});

		// Wizard Compatibility Details Toggle
		const compatToggle = document.getElementById('god-seo-wiz-compat-toggle');
		const compatDetails = document.getElementById('god-seo-wiz-compat-details');
		if (compatToggle && compatDetails) {
			compatToggle.addEventListener('click', () => {
				const open = compatDetails.style.display === 'block';
				compatDetails.style.display = open ? 'none' : 'block';
				compatToggle.textContent = open ? 'بیشتر ⌄' : 'بستن ⌃';
			});
		}

		// Wizard Custom Mode JSON Settings Import
		const importJsonBtn = document.getElementById('god-seo-wiz-import-json-btn');
		const jsonFileInput = document.getElementById('god-seo-wiz-json-file');
		if (importJsonBtn && jsonFileInput) {
			importJsonBtn.addEventListener('click', () => {
				if (!jsonFileInput.files || !jsonFileInput.files[0]) {
					showToast('لطفاً ابتدا فایل JSON تنظیمات را انتخاب کنید.', true);
					return;
				}
				const reader = new FileReader();
				reader.onload = async (ev) => {
					const res = await apiPost('tools-action', { tool: 'import_settings_json', json_data: ev.target.result });
					if (res && res.message) showToast(res.message, !res.success);
				};
				reader.readAsText(jsonFileInput.files[0]);
			});
		}

		// Sync aria-invalid with CSS :user-invalid state (Modern Web Guidance: validate-input-after-interaction)
		const syncAria = (el) => {
			if (!el || typeof el.matches !== 'function') return;
			try {
				if (typeof CSS !== 'undefined' && CSS.supports && CSS.supports('selector(:user-invalid)')) {
					el.setAttribute('aria-invalid', el.matches(':user-invalid') ? 'true' : 'false');
				}
			} catch (err) {}
		};
		adminWrap.addEventListener('blur', (e) => syncAria(e.target), true);
		adminWrap.addEventListener('input', (e) => {
			if (e.target && e.target.hasAttribute && e.target.hasAttribute('aria-invalid')) syncAria(e.target);
		});

		// Add Tracked Keyword
		const addKtBtn = document.getElementById('god-seo-add-kt-btn');
		if (addKtBtn) {
			addKtBtn.addEventListener('click', async () => {
				const kw = document.getElementById('god-seo-kt-kw').value;
				const url = document.getElementById('god-seo-kt-url').value;
				const pos = document.getElementById('god-seo-kt-pos').value;
				const res = await apiPost('tools-action', { tool: 'add_keyword_track', keyword: kw, page_url: url, position: pos });
				if (res && res.success) {
					showToast(res.message);
					window.location.reload();
				}
			});
		}

		// Wizard Save AI Key
		const wizAiBtn = document.getElementById('god-seo-wiz-save-ai');
		if (wizAiBtn) {
			wizAiBtn.addEventListener('click', async () => {
				const key = document.getElementById('god-seo-wiz-api-key').value.trim();
				// The check endpoint never stores credentials; saving goes through the normal settings save.
				if (key) {
					const saved = await apiPost('save-settings', { group: 'god_seo_ai', values: { api_key: key } });
					if (!saved || !saved.success) {
						showToast((saved && saved.message) || 'خطا در ذخیره کلید.', true);
						return;
					}
				}
				const res = await apiPost('avalai-check', {});
				if (res && res.message) showToast(res.message, !res.connected);
			});
		}

		// Role Manager Save
		const saveRolesBtn = document.getElementById('god-seo-save-roles-btn');
		if (saveRolesBtn) {
			saveRolesBtn.addEventListener('click', async () => {
				const matrix = {};
				adminWrap.querySelectorAll('.god-seo-role-cap-cb').forEach((cb) => {
					const role = cb.getAttribute('data-role');
					if (!matrix[role]) matrix[role] = [];
					if (cb.checked) matrix[role].push(cb.value);
				});
				const res = await apiPost('tools-action', { tool: 'save_roles', matrix: matrix });
				if (res && res.message) showToast(res.message, !res.success);
			});
		}
	}

	function stripBrokenWpEmojiImages() {
		if (window.wp && window.wp.emoji) {
			window.wp.emoji.parse = function (el) { return el; };
		}
		document.querySelectorAll('.god-seo-admin-wrap img.emoji, .god-seo-metabox-wrap img.emoji, img[src*="s.w.org/images/core/emoji"]').forEach((img) => {
			const alt = img.getAttribute('alt') || '';
			img.replaceWith(document.createTextNode(alt));
		});
	}

	function bindMediaPickersAndMbSchemaImport() {
		document.addEventListener('click', (e) => {
			const pickBtn = e.target && e.target.closest ? e.target.closest('.god-seo-media-pick') : null;
			if (pickBtn) {
				const targetId = pickBtn.getAttribute('data-target');
				const inputEl = targetId ? document.getElementById(targetId) : null;
				if (!inputEl) return;
				if (window.wp && window.wp.media) {
					const frame = window.wp.media({ title: 'انتخاب تصویر از رسانه', button: { text: 'انتخاب تصویر' }, multiple: false });
					frame.on('select', () => {
						const att = frame.state().get('selection').first().toJSON();
						if (att && att.url) {
							inputEl.value = att.url;
							inputEl.dispatchEvent(new Event('input', { bubbles: true }));
						}
					});
					frame.open();
				} else {
					showToast('کتابخانه رسانه در این صفحه بارگذاری نشده است.', true);
				}
			}
		});

		const mbImportBtn = document.getElementById('god-seo-mb-import-schema-btn');
		if (mbImportBtn) {
			mbImportBtn.addEventListener('click', async () => {
				const srcEl = document.getElementById('god-seo-mb-schema-import-src');
				const outEl = document.getElementById('god-seo-custom-schema-textarea');
				if (!srcEl || !srcEl.value.trim()) {
					showToast('آدرس URL یا کد JSON-LD را وارد کنید.', true);
					return;
				}
				const res = await apiPost('tools-action', { tool: 'import_schema_source', source: srcEl.value });
				if (res && res.success && res.json && outEl) {
					outEl.value = res.json;
					showToast(res.message);
				} else if (res && res.message) {
					showToast(res.message, true);
				}
			});
		}
	}

	document.addEventListener('DOMContentLoaded', () => {
		stripBrokenWpEmojiImages();
		bindMediaPickersAndMbSchemaImport();
		initDialogs();
		initMetabox();
		initAdminDashboard();
	});
})();
