/**
 * SCF zet op elk ACF-block na het renderen "hasAcfError: false". Voor de editor
 * is dat een wijziging, dus kreeg elk ingevoegd block een eigen stap in
 * "Ongedaan maken": na een patroon moest je zo vaak klikken als er blokken
 * waren. Die melding "geen fout" op een block zonder fout verandert niets aan
 * de inhoud en wordt hier tegengehouden; al het andere gaat gewoon door.
 */
(function (wp) {
	var el = wp.element.createElement;
	var useCallback = wp.element.useCallback;

	wp.hooks.addFilter('editor.BlockEdit', 'own-framework/acf-error-undo', function (BlockEdit) {
		function AcfBlockEdit(props) {
			var setAttributes = props.setAttributes;
			var hasError = props.attributes.hasAcfError;

			var set = useCallback(function (next) {
				var isNoop = !hasError && next && next.hasAcfError === false && Object.keys(next).length === 1;

				if (!isNoop) {
					setAttributes(next);
				}
			}, [setAttributes, hasError]);

			return el(BlockEdit, Object.assign({}, props, { setAttributes: set }));
		}

		return function (props) {
			return el(props.name.indexOf('acf/') === 0 ? AcfBlockEdit : BlockEdit, props);
		};
	});
})(window.wp);
