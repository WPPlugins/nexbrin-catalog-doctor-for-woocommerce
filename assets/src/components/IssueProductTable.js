import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';

const PAGE_SIZE = 10;

const STALE_FIX_MESSAGE = __(
	'This suggestion is out of date. Sync the catalog again to get a fresh Catalog Doctor suggested edit.',
	'nexbrin-catalog-doctor-for-woocommerce'
);

function adminBase() {
	const raw =
		typeof window !== 'undefined' &&
		window.catalogDoctorAdmin &&
		window.catalogDoctorAdmin.adminUrl
			? window.catalogDoctorAdmin.adminUrl
			: '/wp-admin/';

	return raw.endsWith( '/' ) ? raw : `${ raw }/`;
}

function rowsFromIssue( issue ) {
	if ( Array.isArray( issue.products ) && issue.products.length ) {
		return issue.products.map( ( row ) => ( {
			id: Number( row.id ),
			name: row.name || '',
			sku: row.sku || '',
			suggestion: row.suggestion || null,
		} ) );
	}

	return ( issue.product_ids || [] ).map( ( id ) => ( {
		id: Number( id ),
		name: '',
		sku: '',
		suggestion: null,
	} ) );
}

function suggestionForRow( row ) {
	if ( row.suggestion?.after ) {
		return row.suggestion;
	}

	return null;
}

/**
 * Prefer the Catalog Doctor REST body message when apiFetch rejects a 4xx.
 *
 * @param {*}      err      Rejected value from apiFetch.
 * @param {string} fallback Fallback copy.
 * @return {string} Merchant-facing message.
 */
function restErrorMessage( err, fallback ) {
	if ( ! err ) {
		return fallback;
	}
	if ( typeof err === 'string' && err.trim() ) {
		return err;
	}
	if ( err.message && String( err.message ).trim() ) {
		return String( err.message );
	}
	if ( err.data?.message && String( err.data.message ).trim() ) {
		return String( err.data.message );
	}
	if ( err.error === 'unknown_suggestion' ) {
		return STALE_FIX_MESSAGE;
	}
	return fallback;
}

export default function IssueProductTable( {
	issue,
	canApplyFixes,
	onFixApplied,
} ) {
	const [ query, setQuery ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ previewId, setPreviewId ] = useState( 0 );
	const [ applyingId, setApplyingId ] = useState( 0 );
	const [ checkingId, setCheckingId ] = useState( 0 );
	const [ applied, setApplied ] = useState( {} );
	const [ names, setNames ] = useState( {} );
	const [ rowError, setRowError ] = useState( {} );
	const [ staleIds, setStaleIds ] = useState( {} );

	const rows = useMemo( () => {
		return rowsFromIssue( issue ).filter( ( row ) => ! applied[ row.id ] );
	}, [ issue, applied ] );

	const filtered = useMemo( () => {
		const needle = query.trim().toLowerCase();
		if ( ! needle ) {
			return rows;
		}

		return rows.filter( ( row ) => {
			const name = names[ row.id ] || row.name;
			return (
				String( row.id ).includes( needle ) ||
				name.toLowerCase().includes( needle ) ||
				row.sku.toLowerCase().includes( needle )
			);
		} );
	}, [ rows, query, names ] );

	useEffect( () => {
		setPage( 1 );
		setPreviewId( 0 );
		setApplied( {} );
		setNames( {} );
		setRowError( {} );
		setStaleIds( {} );
		setCheckingId( 0 );
	}, [ query, issue.id, issue.source ] );

	const total = filtered.length;
	const pages = Math.max( 1, Math.ceil( total / PAGE_SIZE ) );
	const current = Math.min( page, pages );
	const start = ( current - 1 ) * PAGE_SIZE;
	const visible = filtered.slice( start, start + PAGE_SIZE );
	const affectedTotal = Number( issue.affected_products ) || 0;
	const truncated = affectedTotal > rows.length && rows.length > 0;

	const clearRowError = ( productId ) => {
		setRowError( ( currentError ) => ( {
			...currentError,
			[ productId ]: '',
		} ) );
	};

	const openPreview = ( row, suggestion ) => {
		if ( previewId === row.id ) {
			setPreviewId( 0 );
			return;
		}

		setPreviewId( row.id );
		clearRowError( row.id );
		setStaleIds( ( currentStale ) => ( {
			...currentStale,
			[ row.id ]: false,
		} ) );
		setCheckingId( row.id );

		api.previewFix( {
			product_id: row.id,
			field: suggestion.field,
			after: suggestion.after,
			before: suggestion.before || '',
			suggestion_id: suggestion.id || suggestion.suggestion_id || '',
		} )
			.then( ( data ) => {
				if ( data && false === data.ok ) {
					const message = restErrorMessage(
						data,
						STALE_FIX_MESSAGE
					);
					setRowError( ( currentError ) => ( {
						...currentError,
						[ row.id ]: message,
					} ) );
					setStaleIds( ( currentStale ) => ( {
						...currentStale,
						[ row.id ]:
							data.error === 'unknown_suggestion' ||
							/out of date|not in the latest/i.test( message ),
					} ) );
				}
			} )
			.catch( ( err ) => {
				const message = restErrorMessage( err, STALE_FIX_MESSAGE );
				setRowError( ( currentError ) => ( {
					...currentError,
					[ row.id ]: message,
				} ) );
				setStaleIds( ( currentStale ) => ( {
					...currentStale,
					[ row.id ]:
						err?.error === 'unknown_suggestion' ||
						/out of date|not in the latest/i.test( message ),
				} ) );
			} )
			.finally( () => setCheckingId( 0 ) );
	};

	const confirmApply = ( row, suggestion ) => {
		if ( staleIds[ row.id ] ) {
			setRowError( ( currentError ) => ( {
				...currentError,
				[ row.id ]: STALE_FIX_MESSAGE,
			} ) );
			return;
		}

		setApplyingId( row.id );
		clearRowError( row.id );

		api.applyFix( {
			product_id: row.id,
			field: suggestion.field,
			after: suggestion.after,
			before: suggestion.before || '',
			suggestion_id: suggestion.id || suggestion.suggestion_id || '',
		} )
			.then( ( data ) => {
				if ( data && false === data.ok ) {
					const message = restErrorMessage(
						data,
						STALE_FIX_MESSAGE
					);
					setRowError( ( currentError ) => ( {
						...currentError,
						[ row.id ]: message,
					} ) );
					if (
						data.error === 'unknown_suggestion' ||
						/out of date|not in the latest/i.test( message )
					) {
						setStaleIds( ( currentStale ) => ( {
							...currentStale,
							[ row.id ]: true,
						} ) );
					}
					return;
				}

				setApplied( ( currentApplied ) => ( {
					...currentApplied,
					[ row.id ]: true,
				} ) );
				if ( 'name' === suggestion.field ) {
					setNames( ( currentNames ) => ( {
						...currentNames,
						[ row.id ]: data.product?.name || suggestion.after,
					} ) );
				}
				setPreviewId( 0 );
				if ( onFixApplied ) {
					onFixApplied( {
						productId: row.id,
						field: suggestion.field,
						after: data.product?.name || suggestion.after,
						cloud: data.cloud || null,
					} );
				}
			} )
			.catch( ( err ) => {
				const message = restErrorMessage(
					err,
					__(
						'Could not apply this suggested edit. Try again or sync the catalog for a fresh suggestion.',
						'nexbrin-catalog-doctor-for-woocommerce'
					)
				);
				setRowError( ( currentError ) => ( {
					...currentError,
					[ row.id ]: message,
				} ) );
				if (
					err?.error === 'unknown_suggestion' ||
					/out of date|not in the latest/i.test( message )
				) {
					setStaleIds( ( currentStale ) => ( {
						...currentStale,
						[ row.id ]: true,
					} ) );
				}
			} )
			.finally( () => setApplyingId( 0 ) );
	};

	return (
		<div className="cd-issue-products">
			<div className="cd-issue-products-toolbar">
				<input
					type="search"
					className="cd-issue-search"
					value={ query }
					onChange={ ( event ) => setQuery( event.target.value ) }
					placeholder={ __(
						'Search products, SKU, or ID',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
					aria-label={ __(
						'Search affected products',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				/>
				<p className="cd-help">
					{ total
						? sprintf(
								/* translators: 1: first row, 2: last row, 3: total rows */
								__(
									'Showing %1$d–%2$d of %3$d',
									'nexbrin-catalog-doctor-for-woocommerce'
								),
								start + 1,
								start + visible.length,
								total
						  )
						: __(
								'No products match this search.',
								'nexbrin-catalog-doctor-for-woocommerce'
						  ) }
				</p>
			</div>
			{ truncated ? (
				<p className="cd-help">
					{ sprintf(
						/* translators: 1: shown count, 2: total affected */
						__(
							'Showing the first %1$d of %2$d affected products from this scan. Open a product in WooCommerce to review ones not listed here.',
							'nexbrin-catalog-doctor-for-woocommerce'
						),
						rows.length,
						affectedTotal
					) }
				</p>
			) : null }
			{ visible.length ? (
				<table className="cd-issue-table">
					<thead>
						<tr>
							<th>{ __( 'Product', 'nexbrin-catalog-doctor-for-woocommerce' ) }</th>
							<th>{ __( 'SKU', 'nexbrin-catalog-doctor-for-woocommerce' ) }</th>
							<th>{ __( 'ID', 'nexbrin-catalog-doctor-for-woocommerce' ) }</th>
							<th>{ __( 'Action', 'nexbrin-catalog-doctor-for-woocommerce' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ visible.map( ( row ) => {
							const suggestion = suggestionForRow( row );
							const showApply =
								canApplyFixes &&
								suggestion?.after &&
								! applied[ row.id ];
							const isStale = Boolean( staleIds[ row.id ] );
							const name =
								names[ row.id ] ||
								row.name ||
								sprintf(
									/* translators: %d: product ID */
									__( 'Product #%d', 'nexbrin-catalog-doctor-for-woocommerce' ),
									row.id
								);

							return (
								<tr key={ row.id }>
									<td>{ name }</td>
									<td>{ row.sku || '—' }</td>
									<td>{ row.id }</td>
									<td>
										<div className="cd-issue-actions">
											<a
												href={ `${ adminBase() }post.php?post=${
													row.id
												}&action=edit` }
											>
												{ __(
													'Edit in WooCommerce',
													'nexbrin-catalog-doctor-for-woocommerce'
												) }
											</a>
											{ showApply ? (
												<button
													type="button"
													className="cd-button cd-button-primary"
													disabled={
														applyingId > 0 ||
														checkingId > 0
													}
													onClick={ () =>
														openPreview(
															row,
															suggestion
														)
													}
												>
													{ __(
														'Apply suggested edit',
														'nexbrin-catalog-doctor-for-woocommerce'
													) }
												</button>
											) : null }
											{ applied[ row.id ] ? (
												<span className="cd-ok">
													{ __(
														'Applied',
														'nexbrin-catalog-doctor-for-woocommerce'
													) }
												</span>
											) : null }
										</div>
										{ previewId === row.id && suggestion ? (
											<div className="cd-fix-preview">
												<p>
													<strong>
														{ __(
															'Current',
															'nexbrin-catalog-doctor-for-woocommerce'
														) }
														:{ ' ' }
													</strong>
													{ suggestion.before ||
														row.name ||
														'—' }
												</p>
												<p>
													<strong>
														{ __(
															'Suggested',
															'nexbrin-catalog-doctor-for-woocommerce'
														) }
														:{ ' ' }
													</strong>
													{ suggestion.after }
												</p>
												{ checkingId === row.id ? (
													<p className="cd-help">
														{ __(
															'Checking that this suggestion is still current…',
															'nexbrin-catalog-doctor-for-woocommerce'
														) }
													</p>
												) : null }
												{ rowError[ row.id ] ? (
													<p
														className="cd-banner cd-banner-error"
														role="alert"
													>
														{ rowError[ row.id ] }
													</p>
												) : null }
												<div className="cd-issue-actions">
													<button
														type="button"
														className="cd-button cd-button-primary"
														disabled={
															applyingId > 0 ||
															checkingId > 0 ||
															isStale
														}
														onClick={ () =>
															confirmApply(
																row,
																suggestion
															)
														}
													>
														{ applyingId === row.id
															? __(
																	'Applying…',
																	'nexbrin-catalog-doctor-for-woocommerce'
															  )
															: __(
																	'Confirm edit',
																	'nexbrin-catalog-doctor-for-woocommerce'
															  ) }
													</button>
													<button
														type="button"
														className="cd-button"
														disabled={
															applyingId > 0
														}
														onClick={ () =>
															setPreviewId( 0 )
														}
													>
														{ __(
															'Cancel',
															'nexbrin-catalog-doctor-for-woocommerce'
														) }
													</button>
												</div>
											</div>
										) : null }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) : null }
			{ pages > 1 ? (
				<div className="cd-pagination">
					<button
						type="button"
						className="cd-button"
						disabled={ current <= 1 }
						onClick={ () => setPage( current - 1 ) }
					>
						{ __( 'Previous', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: total pages */
							__( 'Page %1$d of %2$d', 'nexbrin-catalog-doctor-for-woocommerce' ),
							current,
							pages
						) }
					</span>
					<button
						type="button"
						className="cd-button"
						disabled={ current >= pages }
						onClick={ () => setPage( current + 1 ) }
					>
						{ __( 'Next', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
				</div>
			) : null }
		</div>
	);
}
