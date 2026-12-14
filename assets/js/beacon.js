/* Megop Inline Related Content – impression/click beacon (no dependencies). */
(function () {
	'use strict';
	var endpoint = '';

	function send(payload) {
		if (!endpoint) { return; }
		var body = JSON.stringify(payload);
		try {
			if (navigator.sendBeacon) {
				var blob = new Blob([body], { type: 'application/json' });
				if (navigator.sendBeacon(endpoint, blob)) { return; }
			}
		} catch (e) { /* fall through */ }
		try {
			fetch(endpoint, { method: 'POST', body: body, headers: { 'Content-Type': 'application/json' }, keepalive: true, credentials: 'omit' });
		} catch (e) { /* ignore */ }
	}

	function parse(box) {
		var d = (box.getAttribute('data-megop-irc') || '').split(':');
		return { s: parseInt(d[0], 10) || 0, p: parseInt(d[1], 10) || 0, y: d[2] || '' };
	}

	/* The endpoint comes from the markup first (survives script optimizers),
	   then from the localized object, then from the REST root link. */
	function resolveEndpoint(boxes) {
		var i, v;
		for (i = 0; i < boxes.length; i++) {
			v = boxes[i].getAttribute('data-megop-irc-endpoint');
			if (v) { return v; }
		}
		if (window.megopIrc && window.megopIrc.endpoint) { return window.megopIrc.endpoint; }
		var root = document.querySelector('link[rel="https://api.w.org/"]');
		if (root && root.getAttribute('href')) {
			return root.getAttribute('href').replace(/\/?$/, '/') + 'megop-irc/v1/beacon';
		}
		return '';
	}

	function init() {
		var boxes = document.querySelectorAll('.megop-irc[data-megop-irc]');
		if (!boxes.length) { return; }
		endpoint = resolveEndpoint(boxes);
		if (!endpoint) { return; }
		var groups = {};
		Array.prototype.forEach.call(boxes, function (box) {
			var meta = parse(box);
			if (!meta.s) { return; }
			var links = box.querySelectorAll('a[data-megop-irc-target]');
			Array.prototype.forEach.call(links, function (a) {
				var t = parseInt(a.getAttribute('data-megop-irc-target'), 10) || 0;
				if (!t) { return; }
				groups[meta.s] = groups[meta.s] || [];
				groups[meta.s].push({ i: t, p: meta.p, y: meta.y });
				a.addEventListener('click', function () {
					send({ t: 'click', s: meta.s, i: [{ i: t, p: meta.p, y: meta.y }] });
				}, { passive: true });
			});
		});
		Object.keys(groups).forEach(function (s) {
			send({ t: 'view', s: parseInt(s, 10), i: groups[s] });
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
