/**
 * Editor-kant van default-block-align.php: zorgt dat de "wide"-default
 * alleen nieuwe blocks raakt, niet hoe bestaande markup wordt ingelezen.
 *
 * Het probleem: een attribute-default geldt in Gutenberg óók bij het parsen.
 * Een block-comment zonder "align" (core-patterns, plugin-patterns, content
 * van vóór de default, imports) krijgt dan "wide", save() schrijft
 * "alignwide" in de class, de opgeslagen HTML heeft die class niet — het
 * block is ongeldig. Bij core/group neemt een deprecation het dan over die
 * "tagName" kwijtraakt: de groep wordt bij opslaan een lege
 * <!-- wp:group /--> en de inhoud verdwijnt van de front-end.
 *
 * De oplossing: als het comment geen "align" heeft, leiden we de waarde af
 * uit de class van het root-element van de opgeslagen HTML — precies wat de
 * front-end ook laat zien. "alignwide" → "wide", geen align-class → "".
 * Nieuwe blocks (inserter, "/"-commando, transforms, "Groeperen") lopen via
 * createBlock(), niet via deze hook, en krijgen dus gewoon de default.
 *
 * Alleen blocks met eigen opgeslagen HTML: dynamische blocks (alle acf/*-
 * blocks, core/latest-posts, …) slaan niets of alleen hun inner blocks op,
 * dus innerHTML is leeg en de default blijft gelden — daar valideert niets
 * en leest render.php $block['align'] (met default) net als voorheen.
 *
 * Priority 5: vóór andere "blocks.getBlockAttributes"-filters, zodat die al
 * de juiste align zien. Core's eigen custom-class-fix draait pas ná deze hook
 * (applyBuiltInValidationFixes), dus die ziet "alignwide" niet ten onrechte
 * als extra class.
 */
(function (wp) {
	var ALIGN_CLASSES = {
		alignwide: 'wide',
		alignfull: 'full',
		alignleft: 'left',
		alignright: 'right',
		aligncenter: 'center',
	};

	function rootClasses(html) {
		var match = /^\s*<[a-z][^>]*?\sclass="([^"]*)"/i.exec(html);
		return match ? match[1].split(/\s+/) : [];
	}

	wp.hooks.addFilter(
		'blocks.getBlockAttributes',
		'own-framework/align-from-saved-markup',
		function (blockAttributes, blockType, innerHTML, attributes) {
			var schema = blockType && blockType.attributes && blockType.attributes.align;

			if (!schema || (attributes && 'align' in attributes)) {
				return blockAttributes;
			}

			if (typeof innerHTML !== 'string' || innerHTML.trim() === '') {
				return blockAttributes;
			}

			var align = '';
			rootClasses(innerHTML).some(function (className) {
				if (ALIGN_CLASSES[className]) {
					align = ALIGN_CLASSES[className];
					return true;
				}
				return false;
			});

			if (align === (blockAttributes.align || '')) {
				return blockAttributes;
			}

			if (Array.isArray(schema.enum) && schema.enum.indexOf(align) === -1) {
				return blockAttributes;
			}

			return Object.assign({}, blockAttributes, { align: align });
		},
		5
	);
})(window.wp);
