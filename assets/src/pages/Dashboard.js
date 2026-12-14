import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import AnalysisFeedback from '../components/AnalysisFeedback';
import CloudOnboarding from '../components/CloudOnboarding';
import IssueList from '../components/IssueList';
import PremiumFeatures from '../components/PremiumFeatures';

const BAND_LABELS = {
	critical: __( 'Critical', 'nexbrin-catalog-doctor-for-woocommerce' ),
	poor: __( 'Poor', 'nexbrin-catalog-doctor-for-woocommerce' ),
	needs_attention: __( 'Needs attention', 'nexbrin-catalog-doctor-for-woocommerce' ),
	good: __( 'Good', 'nexbrin-catalog-doctor-for-woocommerce' ),
	excellent: __( 'Excellent', 'nexbrin-catalog-doctor-for-woocommerce' ),
	empty: __( 'No products', 'nexbrin-catalog-doctor-for-woocommerce' ),
};

const JOB_LABELS = {
	accepted: __( 'Accepted', 'nexbrin-catalog-doctor-for-woocommerce' ),
	collecting: __( 'Sending catalog', 'nexbrin-catalog-doctor-for-woocommerce' ),
	processing: __( 'Analyzing', 'nexbrin-catalog-doctor-for-woocommerce' ),
	delivering: __( 'Delivering results', 'nexbrin-catalog-doctor-for-woocommerce' ),
	completed: __( 'Completed', 'nexbrin-catalog-doctor-for-woocommerce' ),
	failed: __( 'Failed', 'nexbrin-catalog-doctor-for-woocommerce' ),
	quota_blocked: __( 'Cloud limit reached', 'nexbrin-catalog-doctor-for-woocommerce' ),
	expired: __( 'Expired', 'nexbrin-catalog-doctor-for-woocommerce' ),
	cancelled: __( 'Cancelled', 'nexbrin-catalog-doctor-for-woocommerce' ),
	unreachable: __( 'Store unreachable', 'nexbrin-catalog-doctor-for-woocommerce' ),
};

const TERMINAL_JOB = [
	'completed',
	'failed',
	'quota_blocked',
	'expired',
	'cancelled',
	'unreachable',
];

const MIN_BUSY_MS = 450;

const delay = ( ms ) =>
	new Promise( ( resolve ) => {
		setTimeout( resolve, ms );
	} );

const waitForLocalScan = () => {
	const started = Date.now();

	const poll = () =>
		api.getLocalScanStatus().then( ( data ) => {
			const status = data?.job?.status || '';
			if ( 'completed' === status ) {
				return data.scan || null;
			}
			if ( 'failed' === status ) {
				throw new Error(
					data?.job?.message ||
						__(
							'The local scan did not finish.',
							'nexbrin-catalog-doctor-for-woocommerce'
						)
				);
			}
			if ( Date.now() - started > 600000 ) {
				throw new Error(
					__(
						'The local scan is still running. Refresh this page to see the result.',
						'nexbrin-catalog-doctor-for-woocommerce'
					)
				);
			}
			return delay( 2000 ).then( poll );
		} );

	return poll();
};

const removeFixedProduct = ( scan, productId, field ) => {
	if ( ! scan || ! Array.isArray( scan.issues ) ) {
		return scan;
	}

	const issues = scan.issues
		.map( ( issue ) => {
			if ( ! issue || issue.field !== field ) {
				return issue;
			}

			const products = ( issue.products || [] ).filter(
				( row ) => Number( row.id ) !== productId
			);
			const productIds = ( issue.product_ids || [] ).filter(
				( id ) => Number( id ) !== productId
			);
			const had =
				( issue.product_ids || [] ).some(
					( id ) => Number( id ) === productId
				) ||
				( issue.products || [] ).some(
					( row ) => Number( row.id ) === productId
				);
			const affected = had
				? Math.max( 0, Number( issue.affected_products || 0 ) - 1 )
				: Number( issue.affected_products || 0 );

			return {
				...issue,
				products,
				product_ids: productIds,
				affected_products: affected,
			};
		} )
		.filter( ( issue ) => Number( issue.affected_products ) > 0 );

	return {
		...scan,
		issues,
	};
};

const formatScanTime = ( iso ) => {
	if ( ! iso ) {
		return '';
	}

	const date = new Date( iso );
	if ( Number.isNaN( date.getTime() ) ) {
		return iso;
	}

	return date.toLocaleString();
};

const findingCount = ( issues ) =>
	( issues || [] ).reduce(
		( sum, issue ) => sum + Number( issue.affected_products || 0 ),
		0
	);

const ScoreBlock = ( { title, score, band, help, primary } ) => (
	<div
		className={ `cd-score cd-score--${ band || 'needs_attention' } ${
			primary ? 'cd-score-primary' : 'cd-score-secondary'
		}` }
	>
		<p className="cd-score-kicker">{ title }</p>
		<span className="cd-score-number">
			{ 'empty' === band
				? __( 'No products', 'nexbrin-catalog-doctor-for-woocommerce' )
				: 'number' === typeof score
				? `${ score } / 100`
				: '—' }
		</span>
		<p className="cd-score-band">{ BAND_LABELS[ band ] || band }</p>
		{ help ? <p className="cd-help">{ help }</p> : null }
	</div>
);

export default function Dashboard( {
	connection,
	connectionReady = true,
	onOpenConnection,
	onConnectionMeta,
} ) {
	const [ scan, setScan ] = useState( null );
	const [ cloudIssues, setCloudIssues ] = useState( [] );
	const [ cloudHealth, setCloudHealth ] = useState( null );
	const [ entitlements, setEntitlements ] = useState( null );
	const [ usage, setUsage ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ syncing, setSyncing ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ cloudError, setCloudError ] = useState( '' );
	const [ cloudJob, setCloudJob ] = useState( null );
	const [ status, setStatus ] = useState( '' );

	const connected = Boolean( connection?.connection?.connected );
	const busy = loading || syncing;
	const allIssues = [ ...( scan?.issues || [] ), ...cloudIssues ];
	const cloudFindings =
		null !== cloudHealth && 'number' === typeof cloudHealth.findings
			? cloudHealth.findings
			: findingCount( cloudIssues );
	const hasCloudScore =
		connected &&
		null !== cloudHealth &&
		'number' === typeof cloudHealth.score;
	const refreshTimer = useRef( 0 );
	// Entitlements API is the only source of plan display (plugin skill rule).
	const planLabel =
		entitlements?.plan_label || connection?.connection?.plan_label || '—';

	const refreshCloud = useCallback( ( live = false ) => {
		if ( ! connected ) {
			setCloudIssues( [] );
			setCloudHealth( null );
			setCloudJob( null );
			setEntitlements( null );
			setUsage( null );
			setCloudError( '' );
			return Promise.resolve( null );
		}

		api.getCloudJob()
			.then( ( data ) => setCloudJob( data?.job || null ) )
			.catch( () => {} );

		// Issues first, then usage — mock GET /issues increments daily scans.
		return api
			.getCloudIssues( live )
			.then( ( data ) => {
				const issues = data.issues || [];
				const payload = {
					issues,
					score: 'number' === typeof data.score ? data.score : null,
					band: data.band || '',
					findings:
						'number' === typeof data.findings
							? data.findings
							: findingCount( issues ),
					products_analyzed: Number( data.products_analyzed || 0 ),
					scan_id: data.scan_id || data.id || '',
					fingerprint: data.fingerprint || '',
				};
				setCloudIssues( issues );
				setCloudHealth( payload );
				setCloudError( data.message || '' );
				return payload;
			} )
			.catch( () => {
				setCloudIssues( [] );
				setCloudHealth( null );
				setCloudError( '' );
				return null;
			} )
			.then( ( payload ) =>
				Promise.all( [
					api
						.getEntitlements()
						.then( ( data ) => {
							setEntitlements( data );
							// Cache Cloud plan_label locally for Connection tab display.
							if ( onConnectionMeta && data?.plan_label ) {
								onConnectionMeta( ( prev ) => {
									if ( ! prev?.connection ) {
										return prev;
									}
									return {
										...prev,
										connection: {
											...prev.connection,
											plan_label: data.plan_label,
										},
									};
								} );
							}
							return data;
						} )
						.catch( () => {} ),
					api
						.getUsage()
						.then( setUsage )
						.catch( () => {} ),
				] ).then( () => payload )
			);
	}, [ connected, onConnectionMeta ] );

	const waitForCloudJob = useCallback( () => {
		const started = Date.now();

		const poll = () =>
			api.getCloudJob().then( ( data ) => {
				const job = data?.job || null;
				setCloudJob( job );
				const jobStatus = job?.status || '';
				if (
					TERMINAL_JOB.includes( jobStatus ) ||
					Date.now() - started > 600000
				) {
					return job;
				}
				return delay( 4000 ).then( poll );
			} );

		return poll();
	}, [] );

	const finishCatalogSync = useCallback(
		( result ) => {
			if ( result && false === result.ok ) {
				throw new Error(
					result.message ||
						result.error ||
						__( 'Catalog sync failed.', 'nexbrin-catalog-doctor-for-woocommerce' )
				);
			}

			if (
				result &&
				'cloud_job' === result.protocol &&
				result.status &&
				'completed' !== result.status
			) {
				setStatus(
					__(
						'Catalog synced. Waiting for Catalog Doctor analysis…',
						'nexbrin-catalog-doctor-for-woocommerce'
					)
				);
				return waitForCloudJob().then( ( job ) => {
					if (
						job &&
						( 'failed' === job.status || 'quota_blocked' === job.status )
					) {
						throw new Error(
							job.message ||
								__(
									'Cloud scan did not finish. Local scans still work.',
									'nexbrin-catalog-doctor-for-woocommerce'
								)
						);
					}
					return refreshCloud( false ).then( ( payload ) => ( {
						payload,
						pending: ! job || ! TERMINAL_JOB.includes( job.status ),
					} ) );
				} );
			}

			const live = ! result || 'legacy' === result.protocol;
			return refreshCloud( live ).then( ( payload ) => ( {
				payload,
				pending: false,
			} ) );
		},
		[ refreshCloud, waitForCloudJob ]
	);

	const load = useCallback( () => {
		api.getLocalScan()
			.then( ( data ) => setScan( data.scan ) )
			.catch( ( err ) => setError( err.message || String( err ) ) );

		return refreshCloud();
	}, [ refreshCloud ] );

	useEffect( () => {
		load();
	}, [ load ] );

	useEffect( () => {
		return () => {
			if ( refreshTimer.current ) {
				clearTimeout( refreshTimer.current );
			}
		};
	}, [] );

	const refreshAfterFix = useCallback( ( applied ) => {
		const productId = Number( applied?.productId || 0 );
		const field = applied?.field || '';

		if ( productId > 0 && field ) {
			setScan( ( current ) =>
				removeFixedProduct( current, productId, field )
			);
		}

		if ( Array.isArray( applied?.cloud?.issues ) ) {
			const issues = applied.cloud.issues;
			setCloudIssues( issues );
			setCloudHealth( ( current ) =>
				current
					? {
							...current,
							issues,
							findings:
								'number' === typeof applied.cloud.findings
									? applied.cloud.findings
									: findingCount( issues ),
					  }
					: current
			);
		} else if ( productId > 0 && field ) {
			setCloudIssues( ( current ) => {
				const pruned = removeFixedProduct(
					{ issues: current },
					productId,
					field
				);
				const issues = pruned?.issues || [];
				setCloudHealth( ( health ) =>
					health
						? {
								...health,
								issues,
								findings: findingCount( issues ),
						  }
						: health
				);
				return issues;
			} );
		}

		setStatus(
			__(
				'Suggested edit applied to this product. Sync the catalog again when you want Catalog Doctor to re-score.',
				'nexbrin-catalog-doctor-for-woocommerce'
			)
		);
	}, [] );

	const runScan = () => {
		if ( loading || syncing ) {
			return;
		}

		setLoading( true );
		setError( '' );
		setStatus( __( 'Scanning your catalog…', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		const started = Date.now();

		api.runLocalScan()
			.then( () => waitForLocalScan() )
			.then( ( next ) => {
				const count = next?.products_scanned || 0;
				const remaining = Math.max(
					0,
					MIN_BUSY_MS - ( Date.now() - started )
				);

				return refreshCloud()
					.then( () => delay( remaining ) )
					.then( () => {
						if ( next ) {
							setScan( next );
						}
						setStatus(
							sprintf(
								/* translators: %d: number of products scanned */
								_n(
									'Scan complete. %d product scanned.',
									'Scan complete. %d products scanned.',
									count,
									'nexbrin-catalog-doctor-for-woocommerce'
								),
								count
							)
						);
					} );
			} )
			.catch( ( err ) => {
				setError( err.message || String( err ) );
				setStatus( '' );
			} )
			.finally( () => setLoading( false ) );
	};

	const runSync = () => {
		if ( loading || syncing ) {
			return;
		}

		setSyncing( true );
		setError( '' );
		setStatus(
			__( 'Syncing catalog to Catalog Doctor…', 'nexbrin-catalog-doctor-for-woocommerce' )
		);

		api.syncCatalog()
			.then( ( result ) => finishCatalogSync( result ) )
			.then( ( outcome ) => {
				setStatus(
					outcome && outcome.pending
						? __(
								'Catalog synced. Analysis is still running and will show here when it finishes.',
								'nexbrin-catalog-doctor-for-woocommerce'
						  )
						: __( 'Catalog synced.', 'nexbrin-catalog-doctor-for-woocommerce' )
				);
			} )
			.catch( ( err ) => {
				setError( err.message || String( err ) );
				setStatus( '' );
			} )
			.finally( () => setSyncing( false ) );
	};

	const localProductCount = Number( scan?.products_scanned || 0 );
	const cloudProductCount = Number( cloudHealth?.products_analyzed || 0 );

	const storeScore = scan ? (
		<ScoreBlock
			title={ __( 'This store', 'nexbrin-catalog-doctor-for-woocommerce' ) }
			score={ scan.score }
			band={ scan.band }
			primary={ ! connected }
			help={
				connected
					? sprintf(
							/* translators: %d: products included in the local scan */
							__(
								'Local: %d products including drafts. Checks price, image, GTIN, visibility, and similar. Available without an account.',
								'nexbrin-catalog-doctor-for-woocommerce'
							),
							localProductCount
					  )
					: __(
							'Local catalog health from price, image, GTIN, visibility, and similar checks. Connect Catalog Doctor to see shopping-feed quality and suggested edits.',
							'nexbrin-catalog-doctor-for-woocommerce'
					  )
			}
		/>
	) : (
		<p>
			{ __(
				'Run a free local scan to see a health score from your real WooCommerce catalog.',
				'nexbrin-catalog-doctor-for-woocommerce'
			) }
		</p>
	);

	const cloudScoreHelp = () => {
		const findingsText = sprintf(
			/* translators: %d: remaining shopping-feed findings */
			_n(
				'%d shopping-feed finding remaining.',
				'%d shopping-feed findings remaining.',
				cloudFindings,
				'nexbrin-catalog-doctor-for-woocommerce'
			),
			cloudFindings
		);
		const scopeText =
			cloudProductCount > 0
				? sprintf(
						/* translators: %d: published products analyzed in cloud */
						__(
							'Cloud: %d published products (drafts are excluded unless sync drafts is enabled).',
							'nexbrin-catalog-doctor-for-woocommerce'
						),
						cloudProductCount
				  )
				: __(
						'Cloud covers published products synced to Catalog Doctor (drafts excluded by default).',
						'nexbrin-catalog-doctor-for-woocommerce'
				  );
		const refreshText = __(
			'Score refreshes after the next catalog sync or cloud scan—not immediately when you apply an edit.',
			'nexbrin-catalog-doctor-for-woocommerce'
		);
		return `${ findingsText } ${ scopeText } ${ refreshText }`;
	};

	const cloudScoreBlock = hasCloudScore ? (
		<ScoreBlock
			title={ __( 'Catalog Doctor', 'nexbrin-catalog-doctor-for-woocommerce' ) }
			score={ cloudHealth.score }
			band={ cloudHealth.band }
			primary
			help={ cloudScoreHelp() }
		/>
	) : (
		<p className="cd-help">
			{ cloudError ||
				__(
					'Sync the catalog to see Catalog Doctor shopping-feed quality.',
					'nexbrin-catalog-doctor-for-woocommerce'
				) }
		</p>
	);

	return (
		<div className="cd-dashboard" aria-busy={ busy }>
			<section className="cd-hero">
				<div className={ busy ? 'cd-busy' : undefined }>
					<h2>{ __( 'Catalog Health', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h2>
					{ connected ? (
						<div className="cd-hero-scores">
							{ cloudScoreBlock }
							{ scan ? storeScore : null }
						</div>
					) : (
						storeScore
					) }
				</div>
				<div className="cd-hero-actions">
					{ loading ? (
						<span className="cd-spinner" aria-hidden="true" />
					) : null }
					<button
						type="button"
						className="cd-button cd-button-primary"
						onClick={ runScan }
						disabled={ busy }
					>
						{ loading
							? __( 'Scanning…', 'nexbrin-catalog-doctor-for-woocommerce' )
							: __( 'Run Free Scan', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
				</div>
			</section>

			<div className="cd-status" role="status" aria-live="polite">
				{ busy || status ? (
					<>
						{ busy ? (
							<span className="cd-spinner" aria-hidden="true" />
						) : null }
						{ status ? (
							<span
								className={
									busy
										? 'cd-status-text'
										: 'cd-status-text cd-ok'
								}
							>
								{ status }
							</span>
						) : null }
					</>
				) : null }
			</div>

			{ error ? (
				<div className="cd-banner cd-banner-error">{ error }</div>
			) : null }

			{ scan && ! connected ? (
				<CloudOnboarding onConnect={ onOpenConnection } />
			) : null }

			{ cloudError ? (
				<div className="cd-banner cd-banner-error">{ cloudError }</div>
			) : null }

			{ connected && cloudHealth?.scan_id ? (
				<AnalysisFeedback
					scanId={ cloudHealth.scan_id }
					fingerprint={ cloudHealth.fingerprint }
				/>
			) : null }

			<div className={ `cd-grid${ busy ? ' cd-busy' : '' }` }>
				<article className="cd-card">
					<h3>{ __( 'Connection', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
					{ ! connectionReady && (
						<p className="cd-help">
							{ __( 'Checking connection…', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</p>
					) }
					{ connectionReady && connected ? (
						<>
							<p className="cd-ok">
								{ __( 'Connected', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</p>
							<p>
								{ __( 'Account:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
								{ connection.connection.account_email || '—' }
							</p>
							<p>
								{ __( 'Store:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
								{ connection.connection.store_name || '—' }
							</p>
							<p>
								{ __( 'Plan:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
								{ planLabel }
							</p>
							<p>
								<a
									href={ connection.legal?.app_url }
									target="_blank"
									rel="noreferrer"
								>
									{ __( 'Manage Account', 'nexbrin-catalog-doctor-for-woocommerce' ) }
								</a>
							</p>
							<p>
								<button
									type="button"
									className="cd-button"
									disabled={ busy }
									onClick={ runSync }
								>
									{ syncing
										? __( 'Syncing…', 'nexbrin-catalog-doctor-for-woocommerce' )
										: __( 'Sync catalog', 'nexbrin-catalog-doctor-for-woocommerce' ) }
								</button>
							</p>
							{ cloudJob?.status ? (
								<p className="cd-help">
									{ __( 'Last cloud sync:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
									{ JOB_LABELS[ cloudJob.status ] || cloudJob.status }
									{ cloudJob.updated_at
										? ` (${ formatScanTime( cloudJob.updated_at ) })`
										: '' }
								</p>
							) : null }
						</>
					) : null }
					{ connectionReady && ! connected ? (
						<>
							<p>
								{ __(
									'Optional Cloud services are not connected.',
									'nexbrin-catalog-doctor-for-woocommerce'
								) }
							</p>
							<button
								type="button"
								className="cd-button"
								onClick={ onOpenConnection }
							>
								{ __( 'Connect free', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</button>
							<p className="cd-help">
								{ __(
									'Local scans work without an account.',
									'nexbrin-catalog-doctor-for-woocommerce'
								) }
							</p>
						</>
					) : null }
				</article>

				{ scan ? (
					<article className="cd-card">
						<h3>{ __( 'Last local scan', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
						<p>
							{ scan.products_scanned }{ ' ' }
							{ __( 'products scanned', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</p>
						{ scan.created_at ? (
							<p className="cd-help">
								{ __( 'Completed', 'nexbrin-catalog-doctor-for-woocommerce' ) }:{ ' ' }
								{ formatScanTime( scan.created_at ) }
							</p>
						) : null }
						<ul className="cd-counts">
							<li>
								<strong>{ scan.critical_issues }</strong>{ ' ' }
								{ __( 'critical issues', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</li>
							<li>
								<strong>{ scan.warnings }</strong>{ ' ' }
								{ __( 'warnings', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</li>
							<li>
								<strong>{ scan.opportunities }</strong>{ ' ' }
								{ __( 'opportunities', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</li>
						</ul>
					</article>
				) : null }

				{ usage?.usage ? (
					<article className="cd-card">
						<h3>{ __( 'Cloud usage', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
						<p>
							{ __( 'Products (cloud):', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
							{ usage.usage.products }
							{ usage.quota?.max_products
								? ` / ${ usage.quota.max_products }`
								: '' }
						</p>
						<p>
							{ __( 'Daily cloud scans:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
							{ usage.usage.daily_scans }
							{ usage.quota?.daily_scans
								? ` / ${ usage.quota.daily_scans }`
								: '' }
						</p>
						{ usage.credits ? (
							<p>
								{ __( 'AI credits:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
								{ usage.credits.balance }
								{ usage.credits.monthly_grant
									? ` (${ __(
											'plan includes',
											'nexbrin-catalog-doctor-for-woocommerce'
									  ) } ${
											usage.credits.monthly_grant
									  }/${ __( 'mo', 'nexbrin-catalog-doctor-for-woocommerce' ) })`
									: '' }
							</p>
						) : null }
						{ usage.credits?.token_bucket ? (
							<p className="cd-help">
								{ __( 'About 1 credit per', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
								{ usage.credits.token_bucket }{ ' ' }
								{ __(
									'tokens on platform AI (BYOK does not use credits).',
									'nexbrin-catalog-doctor-for-woocommerce'
								) }
							</p>
						) : null }
					</article>
				) : null }
			</div>

			<PremiumFeatures entitlements={ entitlements } />

			{ allIssues.length ? (
				<section className={ busy ? 'cd-busy' : undefined }>
					<h3>{ __( 'Issues', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
					<p className="cd-help">
						{ __(
							'Filter by severity, then open a card to see the affected products.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
					<IssueList
						issues={ allIssues }
						canApplyFixes={ Boolean( connected ) }
						onFixApplied={ refreshAfterFix }
					/>
				</section>
			) : null }
		</div>
	);
}
