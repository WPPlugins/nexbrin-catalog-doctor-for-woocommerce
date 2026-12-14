import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import IssueProductTable from './IssueProductTable';

const SEVERITY_LABELS = {
	critical: __( 'Critical', 'nexbrin-catalog-doctor-for-woocommerce' ),
	high: __( 'High', 'nexbrin-catalog-doctor-for-woocommerce' ),
	medium: __( 'Medium', 'nexbrin-catalog-doctor-for-woocommerce' ),
	low: __( 'Low', 'nexbrin-catalog-doctor-for-woocommerce' ),
	info: __( 'Info', 'nexbrin-catalog-doctor-for-woocommerce' ),
};

const SEVERITY_ORDER = {
	critical: 0,
	high: 1,
	medium: 2,
	low: 3,
	info: 4,
};

const SEVERITY_FILTERS = [ 'all', 'critical', 'high', 'medium', 'low', 'info' ];

function issueKey( issue ) {
	return `${ issue.source }-${ issue.id }`;
}

function hasProductRows( issue ) {
	return Boolean(
		( issue.products && issue.products.length ) ||
			( issue.product_ids && issue.product_ids.length )
	);
}

export default function IssueList( { issues, canApplyFixes, onFixApplied } ) {
	const [ severity, setSeverity ] = useState( 'all' );
	const [ source, setSource ] = useState( 'all' );
	const [ query, setQuery ] = useState( '' );
	const [ openKey, setOpenKey ] = useState( '' );

	const sources = useMemo( () => {
		return new Set( ( issues || [] ).map( ( issue ) => issue.source ) );
	}, [ issues ] );
	const showSource = sources.size > 1;

	const counts = useMemo( () => {
		const next = {
			all: 0,
			critical: 0,
			high: 0,
			medium: 0,
			low: 0,
			info: 0,
			local: 0,
			cloud: 0,
		};

		( issues || [] ).forEach( ( issue ) => {
			next.all += 1;
			if ( next[ issue.severity ] !== undefined ) {
				next[ issue.severity ] += 1;
			}
			if ( issue.source === 'cloud' ) {
				next.cloud += 1;
			} else {
				next.local += 1;
			}
		} );

		return next;
	}, [ issues ] );

	const visible = useMemo( () => {
		const needle = query.trim().toLowerCase();

		return ( issues || [] )
			.filter( ( issue ) => {
				if ( 'all' !== source && issue.source !== source ) {
					return false;
				}
				if ( 'all' !== severity && issue.severity !== severity ) {
					return false;
				}
				if ( ! needle ) {
					return true;
				}

				return (
					( issue.title || '' ).toLowerCase().includes( needle ) ||
					( issue.description || '' )
						.toLowerCase()
						.includes( needle ) ||
					( issue.code || '' ).toLowerCase().includes( needle )
				);
			} )
			.sort( ( a, b ) => {
				const rank =
					( SEVERITY_ORDER[ a.severity ] ?? 9 ) -
					( SEVERITY_ORDER[ b.severity ] ?? 9 );
				if ( rank !== 0 ) {
					return rank;
				}

				return (
					Number( b.affected_products || 0 ) -
					Number( a.affected_products || 0 )
				);
			} );
	}, [ issues, severity, source, query ] );

	if ( ! issues?.length ) {
		return <p>{ __( 'No issues found.', 'nexbrin-catalog-doctor-for-woocommerce' ) }</p>;
	}

	return (
		<div className="cd-issues">
			<div className="cd-issue-toolbar">
				<div className="cd-chips" role="group">
					{ SEVERITY_FILTERS.map( ( key ) => {
						if ( 'all' !== key && ! counts[ key ] ) {
							return null;
						}

						const label =
							'all' === key
								? __( 'All', 'nexbrin-catalog-doctor-for-woocommerce' )
								: SEVERITY_LABELS[ key ];

						return (
							<button
								key={ key }
								type="button"
								className={
									severity === key
										? 'cd-chip is-active'
										: 'cd-chip'
								}
								aria-pressed={ severity === key }
								onClick={ () => setSeverity( key ) }
							>
								{ label } ({ counts[ key ] })
							</button>
						);
					} ) }
				</div>
				{ showSource ? (
					<div className="cd-chips" role="group">
						<button
							type="button"
							className={
								'all' === source
									? 'cd-chip is-active'
									: 'cd-chip'
							}
							aria-pressed={ 'all' === source }
							onClick={ () => setSource( 'all' ) }
						>
							{ __( 'All sources', 'nexbrin-catalog-doctor-for-woocommerce' ) } (
							{ counts.all })
						</button>
						<button
							type="button"
							className={
								'local' === source
									? 'cd-chip is-active'
									: 'cd-chip'
							}
							aria-pressed={ 'local' === source }
							onClick={ () => setSource( 'local' ) }
						>
							{ __( 'This store', 'nexbrin-catalog-doctor-for-woocommerce' ) } (
							{ counts.local })
						</button>
						<button
							type="button"
							className={
								'cloud' === source
									? 'cd-chip is-active'
									: 'cd-chip'
							}
							aria-pressed={ 'cloud' === source }
							onClick={ () => setSource( 'cloud' ) }
						>
							{ __( 'Cloud', 'nexbrin-catalog-doctor-for-woocommerce' ) } (
							{ counts.cloud })
						</button>
					</div>
				) : null }
				<input
					type="search"
					className="cd-issue-search"
					value={ query }
					onChange={ ( event ) => setQuery( event.target.value ) }
					placeholder={ __( 'Search issues', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					aria-label={ __( 'Search issues', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				/>
			</div>
			{ visible.length ? (
				visible.map( ( issue ) => {
					const key = issueKey( issue );
					const open = openKey === key;

					return (
						<article
							key={ key }
							className={ `cd-issue cd-issue--${
								issue.severity
							}${ open ? ' is-open' : '' }` }
						>
							<header>
								<strong>{ issue.title }</strong>
								<span
									className={ `cd-pill cd-pill-severity cd-pill-severity--${ issue.severity }` }
								>
									{ SEVERITY_LABELS[ issue.severity ] ||
										issue.severity }
								</span>
								{ showSource ? (
									<span
										className={ `cd-pill cd-pill-source cd-pill-source--${ issue.source }` }
									>
										{ issue.source === 'cloud'
											? __( 'Cloud', 'nexbrin-catalog-doctor-for-woocommerce' )
											: __(
													'This store',
													'nexbrin-catalog-doctor-for-woocommerce'
											  ) }
									</span>
								) : null }
							</header>
							<p>{ issue.description }</p>
							<p>
								{ sprintf(
									/* translators: %d: number of affected products */
									_n(
										'%d affected product',
										'%d affected products',
										issue.affected_products,
										'nexbrin-catalog-doctor-for-woocommerce'
									),
									issue.affected_products
								) }
							</p>
							{ issue.recommendation ? (
								<p className="cd-help">
									{ issue.recommendation }
								</p>
							) : null }
							{ issue.diagnosis ? (
								<p className="cd-diagnosis">
									<strong>
										{ __(
											'Cloud diagnosis',
											'nexbrin-catalog-doctor-for-woocommerce'
										) }
										:{ ' ' }
									</strong>
									{ issue.diagnosis }
								</p>
							) : null }
							{ issue.suggestion?.after ? (
								<p className="cd-help">
									{ __( 'Suggested edit', 'nexbrin-catalog-doctor-for-woocommerce' ) }
									:{ ' ' }
									{ issue.suggestion.field
										? `${ issue.suggestion.field }: `
										: '' }
									{ issue.suggestion.after }
								</p>
							) : null }
							{ hasProductRows( issue ) ? (
								<button
									type="button"
									className="cd-button"
									aria-expanded={ open }
									onClick={ () =>
										setOpenKey( open ? '' : key )
									}
								>
									{ open
										? __(
												'Hide products',
												'nexbrin-catalog-doctor-for-woocommerce'
										  )
										: __(
												'View products',
												'nexbrin-catalog-doctor-for-woocommerce'
										  ) }
								</button>
							) : null }
							{ open ? (
								<IssueProductTable
									issue={ issue }
									canApplyFixes={ Boolean( canApplyFixes ) }
									onFixApplied={ onFixApplied }
								/>
							) : null }
						</article>
					);
				} )
			) : (
				<p>
					{ __( 'No issues match these filters.', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</p>
			) }
		</div>
	);
}
