import {
	Card,
	CardBody,
	CardHeader,
	FormToggle,
	Notice,
} from '@wordpress/components';

import { SiteCell } from './common.js';

const FEATURES = [
	{ key: 'import', label: 'Import' },
	{ key: 'sync', label: 'Koppeling' },
];

/**
 * Agenda import and sync per site (agenda-sync/). Both off by default.
 *
 * @param {Object}   props
 * @param {Object}   props.state       Server state (sites).
 * @param {Object}   props.form        Editable values.
 * @param {boolean}  props.isMultisite Show the site column and badges.
 * @param {Function} props.onToggle    ( siteId, key, enabled ).
 */
export default function AgendaFeatures( {
	state,
	form,
	isMultisite,
	onToggle,
} ) {
	return (
		<Card className="own-developer-card">
			<CardHeader>
				<h2>Agenda-import en -koppeling</h2>
			</CardHeader>
			<CardBody>
				<p className="own-developer-card__lead">
					Een schoolagenda (.ics) als momenten in de agenda.
				</p>
				<Notice status="info" isDismissible={ false }>
					<strong>Import</strong> voegt Agenda → Importeren toe: een
					bestand uploaden en kiezen wat erop komt.{ ' ' }
					<strong>Koppeling</strong> haalt een agendalink elk uur op
					en werkt de momenten bij. Uitzetten laat geïmporteerde
					momenten staan.
				</Notice>
			</CardBody>
			<div className="own-developer-table-wrap">
				<table className="widefat striped own-developer-table">
					<thead>
						<tr>
							<th scope="col">Site</th>
							{ FEATURES.map( ( feature ) => (
								<th scope="col" key={ feature.key }>
									{ feature.label }
								</th>
							) ) }
						</tr>
					</thead>
					<tbody>
						{ state.sites.map( ( site ) => {
							const agendaOn =
								form.sites[ site.id ].postTypes.agenda !==
								false;
							return (
								<tr key={ site.id }>
									<th scope="row">
										<SiteCell
											site={ site }
											isMultisite={ isMultisite }
										/>
									</th>
									{ FEATURES.map( ( feature ) => {
										const enabled =
											form.sites[ site.id ]
												.agendaFeatures[ feature.key ];
										const id = `own-agenda-${ site.id }-${ feature.key }`;
										return (
											<td key={ feature.key }>
												<div className="own-developer-toggle">
													<FormToggle
														id={ id }
														checked={ enabled }
														aria-label={ `Agenda-${ feature.label.toLowerCase() } op ${
															site.name
														}` }
														onChange={ () =>
															onToggle(
																site.id,
																feature.key,
																! enabled
															)
														}
													/>
												</div>
												{ enabled && ! agendaOn && (
													<span className="own-developer-toggle__warning">
														Agenda staat uit
													</span>
												) }
											</td>
										);
									} ) }
								</tr>
							);
						} ) }
					</tbody>
				</table>
			</div>
		</Card>
	);
}
