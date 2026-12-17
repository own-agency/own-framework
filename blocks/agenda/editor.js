/**
 * "accentColor", "dateBadgeColor" and the kaart's own "cardTitleColor"/
 * "cardTextColor"/"cardBackgroundColor"/"cardLinkColor" as plain block
 * attributes (block.json) + one shared "Kleuren" panel — same reasoning as
 * acf/vacatures' own editor.js: badges/checkboxes/paginering/de kaart's
 * eigen titel/tekst/achtergrond/link zijn allemaal sub-elementen die het
 * native "Kleuren"-paneel nooit bereikt (CLAUDE.md Traps #7), dus block.json
 * heeft bewust geen "supports.color".
 *
 * "dateBadgeColor" staat LEEG als het niet expliciet gekozen is (net als elk
 * ander veld hier) — src/css/components/agenda.css's eigen
 * ".own-agenda-date-badge" valt dan simpelweg terug op "accentColor" (en
 * daarna de site-brede fallback), dus een editor hoeft 'm niet apart te
 * zetten om nog steeds één samenhangende kleur te zien.
 *
 * Plain wp.element.createElement (no JSX), same reason as every other
 * block's editor.js in this theme: works without a Vite/babel build step.
 */
(function (wp) {
	var addFilter = wp.hooks.addFilter;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelColorSettings = wp.blockEditor.PanelColorSettings;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;

	function resolveToPresetVar(rawColor) {
		if (!rawColor) {
			return '';
		}
		var settings = wp.data.select('core/block-editor').getSettings();
		var palette = (settings && settings.colors) || [];
		for (var i = 0; i < palette.length; i++) {
			if (palette[i].color === rawColor) {
				return 'var(--wp--preset--color--' + palette[i].slug + ')';
			}
		}
		return rawColor;
	}

	addFilter('editor.BlockEdit', 'own-framework/agenda-settings', function (BlockEdit) {
		return function (props) {
			if (props.name !== 'acf/agenda') {
				return el(BlockEdit, props);
			}

			var attrs = props.attributes;
			var isCalendar = attrs.displayStyle === 'calendar';

			// The calendar reuses the card colour attributes for its own surfaces
			// (agenda.css, "Kalender" style), so the same attributes get labels
			// that say what they colour there. The date badge doesn't exist in
			// the calendar; its saved value stays and returns with "Kaarten".
			var colorFields = isCalendar
				? [
					['accentColor', 'Accentkleur (vandaag, knop Vandaag)'],
					['cardBackgroundColor', 'Achtergrond (raster en lijst)'],
					['cardTitleColor', 'Koppen (maand, dagnummers, titels)'],
					['cardTextColor', 'Tekst (tijden, beschrijving, legenda)'],
					['cardLinkColor', 'Linkkleur (Moment bekijken)'],
				]
				: [
					['accentColor', 'Accentkleur (badges, filters, paginering)'],
					['dateBadgeColor', 'Datumbadge (los van de accentkleur, leeg = zelfde kleur)'],
					['cardTitleColor', 'Agenda-kaart: titelkleur'],
					['cardTextColor', 'Agenda-kaart: tekstkleur'],
					['cardBackgroundColor', 'Agenda-kaart: achtergrondkleur'],
					['cardLinkColor', 'Agenda-kaart: linkkleur (los van de badges)'],
				];

			return el(Fragment, null,
				el(BlockEdit, props),
				el(InspectorControls, null,
					el(PanelBody, { title: 'Weergave', initialOpen: true },
						el(SelectControl, {
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							label: 'Stijl',
							value: attrs.displayStyle || 'cards',
							options: [
								{ label: 'Kaarten', value: 'cards' },
								{ label: 'Kalender', value: 'calendar' },
							],
							help: isCalendar
								? 'Eén maand tegelijk, als maandoverzicht of lijst. Handig voor een jaarplanning met veel korte momenten. Periode en Maand verdwijnen uit de filterbalk.'
								: 'Kaarten met paginering, met de filters Periode en Maand.',
							onChange: function (value) {
								props.setAttributes({ displayStyle: value });
							},
						})
					)
				),
				!isCalendar && el(InspectorControls, null,
					el(PanelBody, { title: 'Resultaten per pagina', initialOpen: true },
						el(RangeControl, {
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
							label: 'Momenten per pagina',
							value: typeof attrs.perPage === 'number' ? attrs.perPage : 10,
							onChange: function (value) {
								props.setAttributes({ perPage: value });
							},
							min: 3,
							max: 30,
						})
					)
				),
				el(InspectorControls, null,
					el(PanelColorSettings, {
						title: 'Kleuren',
						initialOpen: false,
						colorSettings: colorFields.map(function (field) {
							return {
								value: attrs[field[0]] || '',
								onChange: function (value) {
									var update = {};
									update[field[0]] = resolveToPresetVar(value);
									props.setAttributes(update);
								},
								label: field[1],
							};
						}),
					})
				)
			);
		};
	});
})(window.wp);
