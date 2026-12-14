import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Dashboard from './pages/Dashboard';
import Connection from './pages/Connection';
import Settings from './pages/Settings';
import { api } from './api';
import { getInitialConnection } from './bootstrapRest';

const TABS = [
	{ id: 'dashboard', label: __( 'Catalog Health', 'nexbrin-catalog-doctor-for-woocommerce' ) },
	{ id: 'connection', label: __( 'Connection', 'nexbrin-catalog-doctor-for-woocommerce' ) },
	{ id: 'settings', label: __( 'Settings', 'nexbrin-catalog-doctor-for-woocommerce' ) },
];

function initialTab() {
	if ( typeof window === 'undefined' ) {
		return 'dashboard';
	}
	const params = new URLSearchParams( window.location.search );
	const requested = params.get( 'tab' );
	return TABS.some( ( item ) => item.id === requested ) ? requested : 'dashboard';
}

export default function App() {
	const [ tab, setTab ] = useState( initialTab );
	const [ connection, setConnection ] = useState( () =>
		getInitialConnection()
	);
	const [ connectionReady, setConnectionReady ] = useState( () =>
		Boolean( getInitialConnection() )
	);
	const [ error, setError ] = useState( '' );

	const refreshConnection = useCallback( ( { silent } = {} ) => {
		return api
			.getConnection()
			.then( ( data ) => {
				setConnection( data );
				setConnectionReady( true );
				if ( ! silent ) {
					setError( '' );
				}
				return data;
			} )
			.catch( ( err ) => {
				// Keep PHP-seeded connection so a transient nonce/session failure
				// does not flip Connected → Not connected incorrectly.
				if ( ! silent ) {
					setError( err.message || String( err ) );
				}
				setConnectionReady( true );
				return null;
			} );
	}, [] );

	useEffect( () => {
		refreshConnection();
		const onFocus = () => refreshConnection( { silent: true } );
		window.addEventListener( 'focus', onFocus );
		return () => window.removeEventListener( 'focus', onFocus );
	}, [ refreshConnection ] );

	return (
		<div className="cd-app">
			<header className="cd-header">
				<div>
					<h1>{ __( 'Catalog Doctor', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h1>
					<p className="cd-lede">
						{ __(
							'Find product feed problems in WooCommerce. Local scans work without an account.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</p>
				</div>
				<nav className="cd-tabs">
					{ TABS.map( ( item ) => (
						<button
							key={ item.id }
							className={ tab === item.id ? 'is-active' : '' }
							onClick={ () => setTab( item.id ) }
							type="button"
						>
							{ item.label }
						</button>
					) ) }
				</nav>
			</header>
			{ error ? (
				<div className="cd-banner cd-banner-error">
					{ error }{ ' ' }
					<button
						type="button"
						className="cd-button"
						onClick={ () => refreshConnection() }
					>
						{ __( 'Retry', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
				</div>
			) : null }
			{ tab === 'dashboard' && (
				<Dashboard
					connection={ connection }
					connectionReady={ connectionReady }
					onOpenConnection={ () => setTab( 'connection' ) }
					onConnectionMeta={ setConnection }
				/>
			) }
			{ tab === 'connection' && (
				<Connection
					connection={ connection }
					onChange={ refreshConnection }
				/>
			) }
			{ tab === 'settings' && <Settings /> }
		</div>
	);
}
