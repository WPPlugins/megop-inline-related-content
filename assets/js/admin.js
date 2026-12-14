/* Megop Inline Related Content – admin screen behaviour */
(function ($) {
	'use strict';
	var cfg = window.megopIrcAdmin || {};
	var L = cfg.l10n || {};

	function t(key, a) {
		var s = L[key] || key;
		return a === undefined ? s : s.replace('%s', a);
	}

	function status(name, text, state) {
		var $el = $('[data-megop-status="' + name + '"]');
		$el.text(text || '').removeClass('is-error is-ok');
		if (state) { $el.addClass(state); }
	}

	function post(action, data) {
		var body = $.extend({ action: 'megop_irc_' + action, nonce: cfg.nonce }, data || {});
		return $.ajax({ url: cfg.ajaxUrl, method: 'POST', data: body, dataType: 'json' });
	}

	function esc(s) {
		return String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/* Color pickers + palette reset. Every change feeds the live preview. */
	function liveSoon() { $(document).trigger('megop-irc-live'); }
	$('.megop-irc-color').wpColorPicker({
		change: function () { setTimeout(liveSoon, 20); },
		clear: liveSoon
	});
	$(document).on('click', '[data-megop-palette]', function () {
		$('.megop-irc-color').each(function () {
			var def = $(this).data('default-color');
			if (def) { $(this).wpColorPicker('color', def); }
		});
	});

	/* Style cards */
	$(document).on('change', '.megop-irc-style input', function () {
		$('.megop-irc-style').removeClass('is-selected');
		$(this).closest('.megop-irc-style').addClass('is-selected');
	});

	/* Mode switch */
	$(document).on('click', '[data-megop-mode]', function () {
		var mode = $(this).data('megop-mode');
		if (mode === 'live' && !window.confirm(t('confirm'))) { return; }
		status('mode', t('working'));
		post('mode', { mode: mode }).done(function (r) {
			status('mode', r && r.data ? r.data.message : t('done'), r && r.success ? 'is-ok' : 'is-error');
			if (r && r.success) { setTimeout(function () { window.location.reload(); }, 900); }
		}).fail(function () { status('mode', t('error'), 'is-error'); });
	});

	/* Purge */
	$(document).on('click', '[data-megop-purge]', function () {
		var name = $(this).closest('.megop-irc-card').find('[data-megop-status]').data('megop-status') || 'mode';
		status(name, t('working'));
		post('purge').done(function (r) {
			status(name, r && r.data ? r.data.message : t('done'), 'is-ok');
		}).fail(function () { status(name, t('error'), 'is-error'); });
	});

	/* Reset (two-step confirm from the server) */
	$(document).on('click', '[data-megop-reset]', function () {
		function go(confirmed) {
			status('maintenance', t('working'));
			post('reset', confirmed ? { confirm: 1 } : {}).done(function (r) {
				if (r && !r.success && r.data && r.data.need_confirm) {
					if (window.confirm(r.data.message)) { go(true); } else { status('maintenance', ''); }
					return;
				}
				status('maintenance', r && r.data ? r.data.message : t('done'), r && r.success ? 'is-ok' : 'is-error');
				if (r && r.success) { setTimeout(function () { window.location.reload(); }, 900); }
			}).fail(function (xhr) {
				var r = xhr && xhr.responseJSON;
				if (r && r.data && r.data.need_confirm) {
					if (window.confirm(r.data.message)) { go(true); } else { status('maintenance', ''); }
					return;
				}
				status('maintenance', t('error'), 'is-error');
			});
		}
		go(false);
	});

	/* Rebuild loop */
	var rebuilding = false;
	function step() {
		post('rebuild', { op: 'step' }).done(function (r) {
			if (!r || !r.success) { rebuilding = false; status('rebuild', t('error'), 'is-error'); return; }
			if (r.data.locked) { setTimeout(step, 3000); return; }
			status('rebuild', r.data.message);
			if (r.data.finished) { rebuilding = false; status('rebuild', r.data.message, 'is-ok'); setTimeout(function () { window.location.reload(); }, 1200); return; }
			if (rebuilding) { step(); }
		}).fail(function () { rebuilding = false; status('rebuild', t('error'), 'is-error'); });
	}
	$(document).on('click', '[data-megop-rebuild]', function () {
		var op = $(this).data('megop-rebuild');
		if (op === 'cancel') {
			rebuilding = false;
			post('rebuild', { op: 'cancel' }).done(function (r) { status('rebuild', r.data.message, 'is-ok'); setTimeout(function () { window.location.reload(); }, 800); });
			return;
		}
		if (op === 'start') {
			if (!window.confirm(t('confirm'))) { return; }
			status('rebuild', t('working'));
			post('rebuild', { op: 'start' }).done(function (r) {
				status('rebuild', r.data.message);
				rebuilding = true;
				step();
			}).fail(function () { status('rebuild', t('error'), 'is-error'); });
			return;
		}
		rebuilding = true;
		status('rebuild', t('working'));
		step();
	});

	/* Test a post */
	function renderTest(d) {
		var h = '';
		h += '<h3>' + esc(d.title) + ' <a href="' + esc(d.url) + '" target="_blank" rel="noopener">↗</a> · <a href="' + esc(d.preview) + '" target="_blank" rel="noopener">preview</a></h3>';
		if (d.disabled) { h += '<div class="megop-irc-reasons">disabled</div>'; }
		h += '<p><span class="megop-irc-score">' + esc(d.engine.candidates) + '</span> candidates · <span class="megop-irc-score">' + esc(d.engine.ms) + ' ms</span> · words ' + esc(d.engine.source.words) + ' · categories ' + esc((d.engine.source.categories || []).join(', ')) + (d.engine.saved ? ' · saved' : '') + '</p>';
		h += '<h3>Targets</h3><ol>';
		$.each(d.targets || [], function (i, tg) {
			h += '<li><span class="megop-irc-score megop-irc-score--main">' + esc(tg.s) + '</span> <a href="' + esc(tg.url) + '" target="_blank" rel="noopener">' + esc(tg.title) + '</a> <small>c <span class="megop-irc-score">' + esc(tg.c) + '</span> t <span class="megop-irc-score">' + esc(tg.t) + '</span> k <span class="megop-irc-score">' + esc(tg.k) + '</span> r <span class="megop-irc-score">' + esc(tg.r) + '</span> l <span class="megop-irc-score">' + esc(tg.l) + '</span></small></li>';
		});
		h += '</ol>';
		var p = d.placement || {};
		h += '<h3>Placement</h3><p>words ' + esc(p.words) + ' · segments ' + esc(p.segments) + ' · safe points ' + esc(p.points) + ' · boxes ' + esc(p.boxes) + '</p>';
		if (p.chosen && p.chosen.length) {
			h += '<ol>';
			$.each(p.chosen, function (i, c) { h += '<li><code>' + esc(c) + '</code></li>'; });
			h += '</ol>';
		}
		if (p.reasons && p.reasons.length) { h += '<div class="megop-irc-reasons">' + esc(p.reasons.join(' · ')) + '</div>'; }
		return h;
	}
	$(document).on('click', '[data-megop-test]', function () {
		var id = parseInt($('[data-megop-test-id]').val(), 10);
		if (!id) { status('test', t('noPost'), 'is-error'); return; }
		var save = $(this).data('megop-test') === 'save' ? 1 : 0;
		status('test', t('working'));
		$('[data-megop-test-result]').prop('hidden', true);
		post('test', { post_id: id, save: save }).done(function (r) {
			if (!r || !r.success) { status('test', (r && r.data && r.data.message) || t('error'), 'is-error'); return; }
			status('test', t('done'), 'is-ok');
			$('[data-megop-test-result]').html(renderTest(r.data)).prop('hidden', false);
		}).fail(function (xhr) {
			var r = xhr && xhr.responseJSON;
			status('test', (r && r.data && r.data.message) || t('error'), 'is-error');
		});
	});

	/* Import from Intelly */
	$(document).on('click', '[data-megop-import-intelly]', function () {
		status('import', t('working'));
		post('import_intelly').done(function (r) {
			status('import', r.data.message + ' ' + JSON.stringify(r.data.summary), 'is-ok');
		}).fail(function () { status('import', t('error'), 'is-error'); });
	});

	/* Coverage */
	$(document).on('click', '[data-megop-coverage]', function () {
		status('coverage', t('working'));
		post('coverage').done(function (r) {
			if (!r || !r.success) { status('coverage', t('error'), 'is-error'); return; }
			var d = r.data, h = '';
			h += '<div class="megop-irc-kpis"><div class="megop-irc-kpi"><span class="megop-irc-kpi-num">' + esc(d.total) + '</span><span class="megop-irc-kpi-label">posts</span></div><div class="megop-irc-kpi"><span class="megop-irc-kpi-num">' + esc(d.built) + '</span><span class="megop-irc-kpi-label">with targets</span></div><div class="megop-irc-kpi"><span class="megop-irc-kpi-num">' + esc(d.missing) + '</span><span class="megop-irc-kpi-label">without targets</span></div></div>';
			h += '<p>distinct targets in use: <strong>' + esc(d.distinct_targets) + '</strong></p>';
			if (d.missing_list && d.missing_list.length) {
				h += '<h3>Without targets (newest 40)</h3><ul class="megop-irc-coverage-list">';
				$.each(d.missing_list, function (i, m) { h += '<li><a href="' + esc(m.edit) + '">' + esc(m.title || ('#' + m.id)) + '</a></li>'; });
				h += '</ul>';
			}
			if (d.most_targeted && d.most_targeted.length) {
				h += '<h3>Most suggested</h3><ol>';
				$.each(d.most_targeted, function (i, m) { h += '<li><span class="megop-irc-score">' + esc(m.n) + '</span> <a href="' + esc(m.edit) + '">' + esc(m.title || ('#' + m.id)) + '</a></li>'; });
				h += '</ol>';
			}
			$('[data-megop-coverage-result]').html(h).prop('hidden', false);
			status('coverage', t('done'), 'is-ok');
		}).fail(function () { status('coverage', t('error'), 'is-error'); });
	});

	/* ---------- Live preview of a real post ---------- */
	var $frame = $('[data-megop-preview-frame]');
	if ($frame.length) {
		var frameEl = $frame[0];
		var timer = null;

		function hex2rgb(hex) {
			hex = String(hex || '').replace('#', '');
			if (hex.length === 3) { hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2]; }
			if (!/^[0-9a-fA-F]{6}$/.test(hex)) { return '0,0,0'; }
			return [parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16)].join(',');
		}

		/* One settings value straight from the form, unsaved included. */
		function val(name) {
			var $f = $('[name="s[' + name + ']"]');
			if (!$f.length) { return ''; }
			if ($f.first().is(':radio')) { return $f.filter(':checked').val() || ''; }
			if ($f.last().is(':checkbox')) { return $f.last().is(':checked') ? 1 : 0; }
			return $f.last().val();
		}

		/* The three typography values for one breakpoint. */
		function typeVars(suffix) {
			var scale = parseInt(val('font_scale' + suffix), 10);
			var lh = parseFloat(val('line_height' + suffix));
			var weight = parseInt(val('title_weight' + suffix), 10);
			return '--mirc-scale:' + ((scale || 100) / 100)
				+ ';--mirc-lh:' + (lh || 1.5)
				+ ';--mirc-weight:' + (weight || 700) + ';';
		}

		function ratioCss(key) {
			var map = { '16_9': '16/9', '3_2': '3/2', '4_3': '4/3', '1_1': '1/1' };
			return map[key] || '16/9';
		}

		function settings() {
			return {
				style: val('style') || 'card',
				ratio: ratioCss(val('thumb_ratio')),
				label: (String(val('label') || '').trim() || cfg.defaultLabel || 'Read next'),
				labelOn: +val('show_label'),
				image: +val('show_image'),
				excerpt: +val('show_excerpt'),
				time: +val('show_reading_time'),
				arrow: +val('show_arrow'),
				shadow: +val('shadow'),
				dark: val('dark_mode'),
				accent: val('color_accent'),
				hover: val('color_hover'),
				title: val('color_title'),
				titleHover: val('color_title_hover'),
				bg: val('color_bg'),
				labelInk: val('color_label_text'),
				radius: parseInt(val('radius'), 10) || 0,
				type: typeVars(''),
				typeTablet: typeVars('_tablet'),
				typePhone: typeVars('_phone'),
				mt: parseFloat(val('margin_top')) || 0,
				mb: parseFloat(val('margin_bottom')) || 0
			};
		}

		/* Mirrors Megop_IRC_Renderer::css_vars() + preview_css(), but from the
		   unsaved form values. The attribute selector outranks the inline block
		   the page was rendered with, so nothing has to be reloaded. */
		function buildCss(v) {
			var p = '.megop-irc[data-megop-irc-preview]';
			var css = p + '{'
				+ '--mirc-accent:' + v.accent + ';--mirc-accent-rgb:' + hex2rgb(v.accent) + ';'
				+ '--mirc-hover:' + v.hover + ';--mirc-hover-rgb:' + hex2rgb(v.hover) + ';'
				+ '--mirc-title:' + v.title + ';--mirc-title-rgb:' + hex2rgb(v.title) + ';'
				+ '--mirc-title-hover:' + v.titleHover + ';'
				+ '--mirc-bg:' + v.bg + ';--mirc-label-text:' + v.labelInk + ';'
				+ '--mirc-radius:' + v.radius + 'px;'
				+ '--mirc-mt:' + v.mt + 'em;--mirc-mb:' + v.mb + 'em;'
				+ '--mirc-thumb-ratio:' + v.ratio + ';'
				+ v.type + '}';
			/* The frame runs at a real device width, so its own media queries
			   decide which of the three typography sets is in force. */
			css += '@media (max-width:1024px){' + p + '{' + v.typeTablet + '}}';
			css += '@media (max-width:560px){' + p + '{' + v.typePhone + '}}';
			css += p + ' .megop-irc__btn{display:none}';
			css += p + '.megop-irc--button .megop-irc__btn{display:inline-flex}';
			css += p + '.megop-irc--button .megop-irc__label{display:none}';
			css += p + '.megop-irc--button .megop-irc__arrow{display:none}';
			css += p + '.megop-irc--line .megop-irc__media{display:none}';
			/* Always state the display, never only hide: the rule the page was
			   rendered with has the same weight, so a missing rule would not
			   bring a part back. */
			css += p + ' .megop-irc__label{display:' + (v.labelOn ? 'inline-flex' : 'none') + '}';
			css += p + ' .megop-irc__media{display:' + (v.image ? 'block' : 'none') + '}';
			css += p + ' .megop-irc__excerpt{display:' + (v.excerpt ? 'block' : 'none') + '}';
			css += p + ' .megop-irc__meta{display:' + (v.time ? 'block' : 'none') + '}';
			css += p + ' .megop-irc__arrow{display:' + (v.arrow ? 'flex' : 'none') + '}';
			return css;
		}

		function apply() {
			var doc;
			try { doc = frameEl.contentDocument; } catch (e) { return; }
			if (!doc || !doc.head) { return; }
			var v = settings();
			var style = doc.getElementById('megop-irc-live');
			if (!style) {
				style = doc.createElement('style');
				style.id = 'megop-irc-live';
				doc.head.appendChild(style);
			}
			style.textContent = buildCss(v);
			Array.prototype.forEach.call(doc.querySelectorAll('[data-megop-irc-preview]'), function (box) {
				box.className = box.className.replace(/megop-irc--(card|line|button|bar)(?=\s|$)/, 'megop-irc--' + v.style);
				box.classList.toggle('megop-irc--shadow', !!v.shadow);
				box.classList.toggle('megop-irc--dark-auto', v.dark === 'auto');
				box.classList.toggle('megop-irc--no-image', v.style === 'line' || !v.image);
				box.setAttribute('aria-label', v.label);
				Array.prototype.forEach.call(box.querySelectorAll('.megop-irc__label'), function (el) { el.textContent = v.label; });
				Array.prototype.forEach.call(box.querySelectorAll('.megop-irc__btn'), function (el) {
					if (el.firstChild && el.firstChild.nodeType === 3) { el.firstChild.nodeValue = v.label; }
				});
			});
		}
		function applySoon() { clearTimeout(timer); timer = setTimeout(apply, 60); }

		function load(url) {
			if (!url) { return; }
			$('[data-megop-preview-open]').attr('href', url);
			frameEl.src = url + (url.indexOf('?') > -1 ? '&' : '?') + '_mirc=' + Date.now();
		}

		$frame.on('load', function () {
			apply();
			try {
				var first = frameEl.contentDocument.querySelector('[data-megop-irc-preview]');
				if (first) { first.scrollIntoView({ block: 'center' }); }
			} catch (e) { /* other origin, nothing to do */ }
		});
		/* Run the frame at a real device width and scale it to fit the panel, so
		   the theme's media queries see the width a visitor would have. */
		var device = 1280;
		var resizeTimer = null;
		function setDevice(target) {
			var stage = $('[data-megop-preview-stage]')[0];
			var view = $('[data-megop-preview-viewport]')[0];
			if (!stage || !view) { return; }
			var avail = Math.max(240, stage.clientWidth - 16);
			var scale = Math.min(1, avail / target);
			var height = 620;
			view.style.width = Math.round(target * scale) + 'px';
			view.style.height = height + 'px';
			frameEl.style.width = target + 'px';
			frameEl.style.height = Math.round(height / scale) + 'px';
			frameEl.style.transform = 'scale(' + scale + ')';
		}

		$(document).on('change', '[data-megop-preview-post]', function () { load($(this).val()); });
		$(document).on('click', '[data-megop-preview-reload]', function () { load($('[data-megop-preview-post]').val()); });
		$(document).on('click', '[data-megop-device]', function () {
			device = parseInt($(this).data('megop-device'), 10) || 1280;
			$('[data-megop-device]').removeClass('is-active');
			$(this).addClass('is-active');
			setDevice(device);
		});
		$(window).on('resize', function () {
			clearTimeout(resizeTimer);
			resizeTimer = setTimeout(function () { setDevice(device); }, 150);
		});
		$(document).on('change input', '.megop-irc-appearance__controls :input', applySoon);
		$(document).on('megop-irc-live', applySoon);
		setDevice(device);
		load($('[data-megop-preview-post]').val());
	}
})(jQuery);
