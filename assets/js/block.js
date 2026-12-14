/* Megop Inline Related Content – Gutenberg block (server rendered). */
(function (wp) {
	'use strict';
	if (!wp || !wp.blocks || !wp.element) { return; }
	var el = wp.element.createElement;
	var __ = (wp.i18n && wp.i18n.__) ? wp.i18n.__ : function (s) { return s; };
	var InspectorControls = (wp.blockEditor || wp.editor).InspectorControls;
	var useBlockProps = (wp.blockEditor && wp.blockEditor.useBlockProps) ? wp.blockEditor.useBlockProps : function () { return {}; };
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType('megop/related-box', {
		title: __('Megop related box', 'megop-inline-related-content'),
		description: __('A related-content box. Leave the post IDs empty to use the automatic targets of this post.', 'megop-inline-related-content'),
		icon: 'networking',
		category: 'widgets',
		attributes: {
			posts: { type: 'string', default: '' },
			count: { type: 'number', default: 1 },
			style: { type: 'string', default: '' },
			label: { type: 'string', default: '' }
		},
		supports: { html: false, multiple: true },
		edit: function (props) {
			var a = props.attributes;
			var controls = el(InspectorControls, {},
				el(PanelBody, { title: __('Box settings', 'megop-inline-related-content'), initialOpen: true },
					el(TextControl, {
						label: __('Post IDs (comma separated, optional)', 'megop-inline-related-content'),
						value: a.posts,
						onChange: function (v) { props.setAttributes({ posts: v }); }
					}),
					el(RangeControl, {
						label: __('Links in this box', 'megop-inline-related-content'),
						value: a.count, min: 1, max: 3,
						onChange: function (v) { props.setAttributes({ count: v }); }
					}),
					el(SelectControl, {
						label: __('Style', 'megop-inline-related-content'),
						value: a.style,
						options: [
							{ label: __('Default (from settings)', 'megop-inline-related-content'), value: '' },
							{ label: __('Line', 'megop-inline-related-content'), value: 'line' },
							{ label: __('Card', 'megop-inline-related-content'), value: 'card' },
							{ label: __('Button', 'megop-inline-related-content'), value: 'button' },
							{ label: __('Bar', 'megop-inline-related-content'), value: 'bar' }
						],
						onChange: function (v) { props.setAttributes({ style: v }); }
					}),
					el(TextControl, {
						label: __('Label (optional)', 'megop-inline-related-content'),
						value: a.label,
						onChange: function (v) { props.setAttributes({ label: v }); }
					})
				)
			);
			var preview = ServerSideRender ? el(ServerSideRender, { block: 'megop/related-box', attributes: a }) : el('p', {}, __('Megop related box', 'megop-inline-related-content'));
			return el('div', useBlockProps(), controls, preview);
		},
		save: function () { return null; }
	});
})(window.wp);
