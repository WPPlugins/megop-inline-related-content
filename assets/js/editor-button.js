/* Megop Inline Related Content – classic editor (TinyMCE) button. */
(function () {
	'use strict';
	if (typeof tinymce === 'undefined') { return; }
	var L = window.megopIrcMce || {};
	tinymce.PluginManager.add('megop_irc', function (editor) {
		editor.addButton('megop_irc', {
			title: L.title || 'Megop related box',
			text: L.text || 'Related',
			icon: false,
			onclick: function () {
				editor.insertContent('[megop_related]');
			}
		});
	});
})();
