import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from '../api';

export default function Connection( { connection, onChange } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ planLabel, setPlanLabel ] = useState( '' );
	const [ agreed, setAgreed ] = useState( false );
	const data = connection?.connection || {};
	const legal = connection?.legal || {};
	const mock = Boolean( connection?.mock_complete_allowed );

	useEffect( () => {
		if ( ! data.connected ) {
			setAgreed( false );
		}
	}, [ data.connected ] );

	useEffect( () => {
		if ( ! data.pairing_code || data.connected ) {
			return undefined;
		}
		let stopped = false;
		let delay = 4000;
		let timer = null;

		const schedule = () => {
			timer = setTimeout( () => {
				if ( stopped ) {
					return;
				}
				api.refreshPairing()
					.then( ( payload ) => {
						const next = payload?.connection || payload || {};
						const gone =
							next.connected ||
							! next.pairing_code ||
							'pairing_expired' === next.error ||
							true === next.pairing_expired;
						if ( gone ) {
							stopped = true;
						} else {
							delay = 4000;
							schedule();
						}
						onChange();
					} )
					.catch( () => {
						delay = Math.min( delay * 2, 30000 );
						schedule();
						onChange();
					} );
			}, delay );
		};

		schedule();
		return () => {
			stopped = true;
			if ( timer ) {
				clearTimeout( timer );
			}
		};
	}, [ data.pairing_code, data.connected, onChange ] );

	// Cloud entitlements are the only source of plan display labels.
	useEffect( () => {
		if ( ! data.connected ) {
			setPlanLabel( '' );
			return undefined;
		}
		let cancelled = false;
		api.getEntitlements()
			.then( ( payload ) => {
				if ( cancelled ) {
					return;
				}
				setPlanLabel( payload?.plan_label || data.plan_label || '' );
			} )
			.catch( () => {
				if ( ! cancelled ) {
					setPlanLabel( data.plan_label || '' );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ data.connected, data.plan_label ] );

	const run = ( fn ) => {
		setBusy( true );
		setError( '' );
		fn()
			.then( () => onChange() )
			.catch( ( err ) => setError( err.message || String( err ) ) )
			.finally( () => setBusy( false ) );
	};

	const connect = () => {
		if ( ! agreed ) {
			setError(
				__(
					'Please review and accept the Cloud data consent before connecting.',
					'nexbrin-catalog-doctor-for-woocommerce'
				)
			);
			return;
		}

		setBusy( true );
		setError( '' );
		api.consent()
			.then( () => api.startPairing() )
			.then( () => onChange() )
			.catch( ( err ) => setError( err.message || String( err ) ) )
			.finally( () => setBusy( false ) );
	};

	let panel;
	if ( data.connected ) {
		panel = (
			<>
				<p className="cd-ok">{ __( 'Connected', 'nexbrin-catalog-doctor-for-woocommerce' ) }</p>
				<p>{ data.account_email }</p>
				<p>{ data.store_name }</p>
				<p>
					{ __( 'Plan:', 'nexbrin-catalog-doctor-for-woocommerce' ) }{ ' ' }
					{ planLabel || data.plan_label || '—' }
				</p>
				<p>
					<a href={ legal.app_url } target="_blank" rel="noreferrer">
						{ __( 'Manage Account', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</a>
				</p>
				<button
					type="button"
					className="cd-button"
					disabled={ busy }
					onClick={ () => run( api.disconnect ) }
				>
					{ __( 'Disconnect', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</button>
				<p className="cd-help">
					{ __(
						'Disconnecting stops cloud sync. Local scans keep working.',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</p>
				{ data.last_callback_error ? (
					<p className="cd-banner cd-banner-error">
						{ __(
							'The last Catalog Doctor Cloud callback was rejected:',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }{ ' ' }
						{ data.last_callback_error }
						{ data.last_callback_at
							? ` (${ data.last_callback_at })`
							: '' }
					</p>
				) : null }
			</>
		);
	} else if ( data.pairing_code ) {
		panel = (
			<>
				<p>
					{ __(
						'Open Catalog Doctor and enter this code',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</p>
				<p className="cd-code">{ data.pairing_code }</p>
				<p>
					<a
						className="cd-button cd-button-primary"
						href={ data.pairing_url }
						target="_blank"
						rel="noreferrer"
					>
						{ __( 'Connect', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</a>
				</p>
				<button
					type="button"
					className="cd-button"
					disabled={ busy }
					onClick={ () => run( api.refreshPairing ) }
				>
					{ __(
						'I’ve confirmed in Catalog Doctor',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</button>
				{ mock ? (
					<p>
						<button
							type="button"
							className="cd-button"
							disabled={ busy }
							onClick={ () => run( api.mockComplete ) }
						>
							{ __(
								'Simulate confirmation (development)',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</button>
					</p>
				) : null }
			</>
		);
	} else {
		panel = (
			<div className="cd-connection-layout">
				{ data.reconnect_required ? (
					<p className="cd-banner cd-banner-error">
						{ __(
							'Catalog Doctor could not read the saved connection. Connect again to replace it.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
				) : null }
				<div className="cd-connection-overview">
					<p className="cd-eyebrow">
						{ __( 'Catalog Doctor Cloud', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</p>
					<h3>
						{ __( 'Get a free Cloud analysis', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</h3>
					<p>
						{ __(
							'Create or connect a free account for Cloud-enriched catalog insights. No payment card is required to connect.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
					<ul className="cd-cloud-benefits">
						<li>
							{ __(
								'Cloud-enriched health and issue analysis',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</li>
						<li>
							{ __(
								'Limited AI explanations on the free Cloud service',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</li>
						<li>
							{ __(
								'Optional advanced services when available to your account',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</li>
					</ul>
					<p className="cd-local-assurance">
						<strong>
							{ __( 'Prefer not to connect?', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</strong>{ ' ' }
						{ __(
							'You can leave this screen. Local scans remain free and continue working without an account.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
				</div>
				<div className="cd-consent-panel">
					<h3>{ __( 'Connect your store', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
					<p>
						{ __(
							'Catalog Doctor Cloud is optional and operated by Nexbrin. Connection is off until you consent. Hosts match Settings (production api./app.catalogdoctorforwoocommerce.com, or staging hosts when WP_ENVIRONMENT_TYPE is staging, local, or development). Pairing sends store URL, store name, site UUID, and REST callback base. Status polling receives a store token and callback secret. Catalog sync may send product IDs, SKUs, names, descriptions, short descriptions, prices, currency, stock, type, status, visibility, categories, attributes, variations, image URLs, product URLs, GTIN, brand, and last modified. Cloud job calls use job ids and counts. Account, entitlements, and usage may be fetched. Optional feedback sends helpful flag, allow-listed reasons, a short comment, site UUID, and analysis job id. Disconnect revokes the store token.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
					<p className="cd-help">
						{ __(
							'After you connect, Catalog Doctor Cloud may call this site over HTTPS (HMAC-signed collect and results). Responses are not remote executable code. Passwords, payment credentials, and unnecessary customer or order PII are not sent. Local scans never contact Cloud.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
					<label
						className="cd-consent-check"
						htmlFor="catalog-doctor-cloud-consent"
					>
						<input
							id="catalog-doctor-cloud-consent"
							type="checkbox"
							checked={ agreed }
							onChange={ ( event ) =>
								setAgreed( event.target.checked )
							}
						/>
						<span>
							{ __(
								'I consent to connecting this store and sending the listed catalog data to Catalog Doctor Cloud for analysis.',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</span>
					</label>
					<p className="cd-legal-links">
						<a
							href={ legal.privacy_policy_url }
							target="_blank"
							rel="noreferrer"
						>
							{ __( 'Privacy Policy', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</a>
						{ ' · ' }
						<a
							href={ legal.terms_url }
							target="_blank"
							rel="noreferrer"
						>
							{ __( 'Terms of Service', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</a>
					</p>
					<button
						type="button"
						className="cd-button cd-button-primary cd-button-large"
						disabled={ busy || ! agreed }
						onClick={ connect }
					>
						{ busy
							? __( 'Starting connection…', 'nexbrin-catalog-doctor-for-woocommerce' )
							: __( 'Connect free', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
					<p className="cd-help">
						{ __(
							'You will finish registration or sign in on Catalog Doctor Cloud. Disconnect anytime.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
				</div>
			</div>
		);
	}

	return (
		<section className="cd-card cd-connection">
			<h2>{ __( 'Cloud connection', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h2>
			{ error ? (
				<div className="cd-banner cd-banner-error">{ error }</div>
			) : null }
			{ panel }
		</section>
	);
}
