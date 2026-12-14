import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';

export default function Settings() {
	const [ settings, setSettings ] = useState( null );
	const [ initial, setInitial ] = useState( null );
	const [ debug, setDebug ] = useState( false );
	const [ environment, setEnvironment ] = useState( 'production' );
	const [ usingStaging, setUsingStaging ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		api.getSettings()
			.then( ( data ) => {
				setSettings( data.settings );
				setInitial( { ...data.settings } );
				setDebug( Boolean( data.debug ) );
				setEnvironment(
					data.environment ||
						data.settings?.environment ||
						'production'
				);
				setUsingStaging(
					Boolean(
						data.using_staging_hosts ??
							data.settings?.using_staging_hosts
					)
				);
			} )
			.catch( ( err ) => setError( err.message ) );
	}, [] );

	if ( ! settings ) {
		return error ? (
			<p>{ error }</p>
		) : (
			<p>{ __( 'Loading…', 'nexbrin-catalog-doctor-for-woocommerce' ) }</p>
		);
	}

	const save = () => {
		setError( '' );
		const patch = {};
		const locked = [
			'api_base_url',
			'app_url',
			'privacy_policy_url',
			'terms_url',
			'environment',
			'using_staging_hosts',
		];
		Object.keys( settings ).forEach( ( key ) => {
			if ( locked.includes( key ) ) {
				return;
			}
			if ( ! initial || settings[ key ] !== initial[ key ] ) {
				patch[ key ] = settings[ key ];
			}
		} );
		api.saveSettings( patch )
			.then( ( data ) => {
				setSettings( data.settings );
				setInitial( { ...data.settings } );
				setSaved( true );
			} )
			.catch( ( err ) => setError( err.message || String( err ) ) );
	};

	const apiUrl = settings.api_base_url || '';
	const appUrl = settings.app_url || '';
	const hostMismatch =
		/staging-/i.test( apiUrl ) !== /staging-/i.test( appUrl );

	return (
		<section className="cd-card">
			<h2>{ __( 'Settings', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h2>
			<p className="cd-help">
				{ sprintf(
					/* translators: 1: WordPress environment type, 2: staging or production */
					__(
						'WordPress environment: %1$s. The URLs below are the hosts this plugin is using right now (%2$s defaults, or CATALOG_DOCTOR_* constants / filters). They are not editable here.',
						'nexbrin-catalog-doctor-for-woocommerce'
					),
					environment,
					usingStaging
						? __( 'staging', 'nexbrin-catalog-doctor-for-woocommerce' )
						: __( 'production', 'nexbrin-catalog-doctor-for-woocommerce' )
				) }
			</p>
			{ error ? (
				<div className="cd-banner cd-banner-error">{ error }</div>
			) : null }
			{ hostMismatch ? (
				<div className="cd-banner cd-banner-error" role="alert">
					{ __(
						'API and app hosts do not match (one staging, one production). Set WP_ENVIRONMENT_TYPE or both CATALOG_DOCTOR_API_BASE_URL and CATALOG_DOCTOR_APP_URL so they agree.',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</div>
			) : null }
			{ saved ? (
				<p className="cd-ok">{ __( 'Saved.', 'nexbrin-catalog-doctor-for-woocommerce' ) }</p>
			) : null }
			<label className="cd-field" htmlFor="catalog-doctor-api-base-url">
				<span>
					{ __( 'API base URL (in use)', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</span>
				<input
					id="catalog-doctor-api-base-url"
					type="url"
					value={ apiUrl }
					readOnly
				/>
			</label>
			<label className="cd-field" htmlFor="catalog-doctor-app-url">
				<span>
					{ __( 'Catalog Doctor app URL (in use)', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</span>
				<input
					id="catalog-doctor-app-url"
					type="url"
					value={ appUrl }
					readOnly
				/>
			</label>
			<label className="cd-field" htmlFor="catalog-doctor-privacy-url">
				<span>{ __( 'Privacy Policy URL', 'nexbrin-catalog-doctor-for-woocommerce' ) }</span>
				<input
					id="catalog-doctor-privacy-url"
					type="url"
					value={ settings.privacy_policy_url || '' }
					readOnly
				/>
			</label>
			<label className="cd-field" htmlFor="catalog-doctor-terms-url">
				<span>{ __( 'Terms of Service URL', 'nexbrin-catalog-doctor-for-woocommerce' ) }</span>
				<input
					id="catalog-doctor-terms-url"
					type="url"
					value={ settings.terms_url || '' }
					readOnly
				/>
			</label>
			<p className="cd-help">
				{ __(
					'Set WP_ENVIRONMENT_TYPE to staging, local, or development in wp-config.php for staging hosts. Production is the default. Optional overrides: CATALOG_DOCTOR_API_BASE_URL, CATALOG_DOCTOR_APP_URL.',
					'nexbrin-catalog-doctor-for-woocommerce'
				) }
			</p>
			<label
				className="cd-field cd-field-check"
				htmlFor="catalog-doctor-sync-drafts"
			>
				<input
					id="catalog-doctor-sync-drafts"
					type="checkbox"
					checked={ Boolean( settings.sync_drafts_private ) }
					onChange={ ( event ) =>
						setSettings( {
							...settings,
							sync_drafts_private: event.target.checked,
						} )
					}
				/>
				<span>
					{ __(
						'Include draft, pending, and private products in Catalog Doctor Cloud sync (off by default)',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</span>
			</label>
			{ debug ? (
				<>
					<label
						className="cd-field cd-field-check"
						htmlFor="catalog-doctor-mock-mode"
					>
						<input
							id="catalog-doctor-mock-mode"
							type="checkbox"
							checked={ Boolean( settings.mock_mode ) }
							onChange={ ( event ) =>
								setSettings( {
									...settings,
									mock_mode: event.target.checked,
								} )
							}
						/>
						<span>
							{ __(
								'Use mock API (WP_DEBUG only)',
								'nexbrin-catalog-doctor-for-woocommerce'
							) }
						</span>
					</label>
					<label
						className="cd-field"
						htmlFor="catalog-doctor-mock-plan"
					>
						<span>
							{ __( 'Simulated cloud plan', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</span>
						<select
							id="catalog-doctor-mock-plan"
							value={ settings.mock_plan || 'starter' }
							onChange={ ( event ) =>
								setSettings( {
									...settings,
									mock_plan: event.target.value,
								} )
							}
						>
							<option value="free">
								{ __( 'Free', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</option>
							<option value="starter">
								{ __( 'Starter', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</option>
							<option value="growth">
								{ __( 'Growth', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</option>
							<option value="pro">
								{ __( 'Pro', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</option>
							<option value="agency">
								{ __( 'Agency', 'nexbrin-catalog-doctor-for-woocommerce' ) }
							</option>
						</select>
					</label>
				</>
			) : null }
			<p>
				<button type="button" className="button button-primary" onClick={ save }>
					{ __( 'Save settings', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</button>
			</p>
		</section>
	);
}
