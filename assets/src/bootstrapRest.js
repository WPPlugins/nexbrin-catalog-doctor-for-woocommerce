import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const ADMIN =
	typeof window !== 'undefined' && window.catalogDoctorAdmin
		? window.catalogDoctorAdmin
		: {};

/**
 * Wire apiFetch to the plugin REST root and nonce from PHP localization.
 * A stale cookie nonce is refreshed once, then the merchant is asked to reload.
 *
 * @return {void}
 */
export function bootstrapRest() {
	const nonce = ADMIN.nonce || '';
	if ( nonce ) {
		apiFetch.use( apiFetch.createNonceMiddleware( nonce ) );
	}

	if ( ADMIN.root ) {
		apiFetch.use( apiFetch.createRootURLMiddleware( ADMIN.root ) );
	}

	apiFetch.use( nonceRecovery );
}

/**
 * Retry one REST call after fetching a new wp_rest nonce.
 *
 * @param {Object}   options Request options.
 * @param {Function} next    Next middleware.
 * @return {Promise} Response or the original error.
 */
function nonceRecovery( options, next ) {
	return next( options ).catch( async ( error ) => {
		const code = error?.code || '';
		if ( 'rest_cookie_invalid_nonce' !== code || options.__cdNonceRetried ) {
			throw error;
		}

		const fresh = await fetchRestNonce();
		if ( ! fresh ) {
			const reload =
				typeof window !== 'undefined' &&
				window.confirm(
					__(
						'Catalog Doctor needs a fresh admin session. Reload this page?',
						'nexbrin-catalog-doctor-for-woocommerce'
					)
				);
			if ( reload ) {
				window.location.reload();
			}
			throw error;
		}

		apiFetch.use( apiFetch.createNonceMiddleware( fresh ) );

		return next( {
			...options,
			__cdNonceRetried: true,
			headers: {
				...( options.headers || {} ),
				'X-WP-Nonce': fresh,
			},
		} );
	} );
}

/**
 * Ask WordPress for a new REST nonce.
 *
 * @return {Promise<string>} Nonce, or an empty string.
 */
async function fetchRestNonce() {
	if ( typeof window === 'undefined' || ! window.ajaxurl ) {
		return '';
	}

	const body = new window.URLSearchParams();
	body.set( 'action', 'catalog_doctor_rest_nonce' );

	try {
		const response = await window.fetch( window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
			},
			body: body.toString(),
		} );
		const payload = await response.json();
		return payload?.success && payload?.data?.nonce
			? payload.data.nonce
			: '';
	} catch {
		return '';
	}
}

/**
 * PHP-seeded connection payload (no Cloud call). Prefer this over a blank
 * “Not connected” flash when the first REST call is blocked.
 *
 * @return {Object|null} Seeded connection payload, or null when none exists.
 */
export function getInitialConnection() {
	return ADMIN.initialConnection || null;
}
