/**
 * Houdt de bestaande hero en verwijdert een tweede die erbij komt (bv. via een
 * patroon "Pagina: …" op een gevulde pagina), zodat alleen de secties worden
 * toegevoegd.
 *
 * Grijpt alleen in als er precies één hero was die er nog steeds staat. Wordt
 * de inhoud vervangen (de patroonkiezer bij een nieuwe pagina) of had de pagina
 * al twee hero's, dan blijft alles zoals het is.
 */
(function (wp) {
	var previous = [];
	var busy = false;

	wp.data.subscribe(function () {
		var editor = wp.data.select('core/block-editor');

		// De dispatches hieronder roepen deze subscriber opnieuw aan.
		if (busy || !editor) {
			return;
		}

		var heroes = editor.getBlocksByName('acf/hero');
		var original = previous.length === 1 && heroes.indexOf(previous[0]) !== -1 ? previous[0] : null;

		previous = original ? [original] : heroes.slice();

		if (!original || heroes.length < 2) {
			return;
		}

		var extra = heroes.filter(function (id) {
			return id !== original;
		});
		busy = true;

		// Pas na de huidige beurt: de editor moet het invoegen eerst zelf als
		// stap in "Ongedaan maken" vastleggen. Direct verwijderen plakt het
		// invoegen aan de vorige wijziging vast, die dan mee teruggedraaid wordt.
		window.setTimeout(function () {
			var actions = wp.data.dispatch('core/block-editor');

			// "Not persistent": ongedaan maken draait het hele invoegen terug,
			// niet alleen deze verwijdering (die anders meteen opnieuw gebeurt).
			actions.__unstableMarkNextChangeAsNotPersistent();
			actions.updateBlockAttributes(extra, { lock: undefined });
			actions.__unstableMarkNextChangeAsNotPersistent();
			actions.removeBlocks(extra, false);
			busy = false;

			wp.data.dispatch('core/notices').createInfoNotice(
				'Deze pagina had al een paginakop, dus de tweede is niet toegevoegd.',
				{ id: 'own-keep-single-hero', type: 'snackbar' }
			);
		}, 0);
	});
})(window.wp);
