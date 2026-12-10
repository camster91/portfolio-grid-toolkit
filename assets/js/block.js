/* Portfolio block: settings in the sidebar, preview rendered by the server. */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var ServerSideRender = wp.serverSideRender.ServerSideRender || wp.serverSideRender.default || wp.serverSideRender;
	var D = 'ashbi-portfolio-grid';

	function options(pairs) {
		return pairs.map(function (pair) {
			return { value: pair[0], label: pair[1] };
		});
	}

	// The shared kit list (assets/ashbi-ui/looks.php), printed by includes/block.php.
	function kitOptions(kind) {
		var rows = (window.ashbpgKitOptions && window.ashbpgKitOptions[kind]) || [];
		return options(rows);
	}

	wp.blocks.registerBlockType('ashbpg/portfolio', {
		edit: function (props) {
			var a = props.attributes;
			var set = function (key) {
				return function (value) {
					var next = {};
					next[key] = value;
					props.setAttributes(next);
				};
			};
			var collections = useSelect(function (select) {
				return select('core').getEntityRecords('taxonomy', 'ashbpg_collection', { per_page: 100, hide_empty: false, context: 'view' }) || [];
			}, []);
			var collectionOptions = [{ value: '', label: __('All collections', D) }].concat(
				collections.map(function (term) {
					return { value: term.slug, label: term.name };
				})
			);
			if (a.collection && !collections.some(function (term) { return term.slug === a.collection; })) {
				collectionOptions.push({ value: a.collection, label: a.collection });
			}
			var artists = useSelect(function (select) {
				return select('core').getEntityRecords('taxonomy', 'ashbpg_artist', { per_page: 100, hide_empty: false, context: 'view' }) || [];
			}, []);
			var artistOptions = [{ value: '', label: __('All artists', D) }].concat(
				artists.map(function (term) {
					return { value: term.slug, label: term.name };
				})
			);
			if (a.artist && !artists.some(function (term) { return term.slug === a.artist; })) {
				artistOptions.push({ value: a.artist, label: a.artist });
			}

			return el('div', useBlockProps(),
				el(InspectorControls, null,
					el(c.PanelBody, { title: __('Projects', D), initialOpen: true },
						el(c.SelectControl, { label: __('Collection', D), value: a.collection, options: collectionOptions, onChange: set('collection') }),
						el(c.SelectControl, { label: __('Artist', D), value: a.artist, options: artistOptions, onChange: set('artist') }),
						el(c.RangeControl, { label: __('How many projects (0 = all)', D), value: a.limit, min: 0, max: 100, onChange: function (v) { props.setAttributes({ limit: Number(v) || 0 }); } }),
						el(c.TextControl, { label: __('Heading (optional)', D), value: a.heading, onChange: set('heading') }),
						el(c.ToggleControl, { label: __('Show filter buttons', D), checked: !!a.filters, onChange: set('filters') }),
						a.filters && el(c.SelectControl, { label: __('Filter by', D), value: a.filterBy, options: options([['collection', __('Collections', D)], ['tag', __('Tags', D)]]), onChange: set('filterBy'), help: __('Collection buttons show when the grid has projects from two or more Collections.', D) })
					),
					el(c.PanelBody, { title: __('Design', D), initialOpen: true },
						el(c.SelectControl, { label: __('Layout', D), value: a.layout, options: options([['grid', __('Grid', D)], ['bento', __('Bento', D)], ['list', __('List', D)]]), onChange: set('layout') }),
						a.layout !== 'list' && el(c.RangeControl, { label: __('Columns', D), value: a.columns, min: 1, max: 6, onChange: function (v) { props.setAttributes({ columns: Number(v) || 3 }); } }),
						el(c.SelectControl, { label: __('Look', D), value: a.look, options: kitOptions('looks'), onChange: set('look') }),
						el(c.SelectControl, { label: __('Corners', D), value: a.corners || '', options: kitOptions('corners'), onChange: set('corners') }),
						el(c.SelectControl, { label: __('Shadow', D), value: a.shadow || '', options: kitOptions('shadows'), onChange: set('shadow') }),
						el(c.SelectControl, { label: __('Font', D), value: a.font || '', options: kitOptions('fonts'), onChange: set('font') }),
						el(c.SelectControl, { label: __('Colors', D), value: a.theme, options: options([['light', __('Match page', D)], ['dark', __('Dark', D)], ['auto', __('Auto', D)]]), onChange: set('theme') }),
						el(c.TextControl, { label: __('Accent color', D), value: a.accent, placeholder: '#2457ff', help: __('A hex color such as #2457ff. Leave blank for the default.', D), onChange: set('accent') })
					)
				),
				el(c.Disabled, null,
					el(ServerSideRender, { block: 'ashbpg/portfolio', attributes: a })
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
