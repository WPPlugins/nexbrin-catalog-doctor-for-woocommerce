import apiFetch from '@wordpress/api-fetch';

const ns = '/catalog-doctor/v1';

export const api = {
	getLocalScan: () => apiFetch( { path: `${ ns }/scans/local` } ),
	runLocalScan: () =>
		apiFetch( { path: `${ ns }/scans/local`, method: 'POST' } ),
	getLocalScanStatus: () =>
		apiFetch( { path: `${ ns }/scans/local/status` } ),
	getConnection: () => apiFetch( { path: `${ ns }/connection` } ),
	consent: () =>
		apiFetch( {
			path: `${ ns }/connection/consent`,
			method: 'POST',
			data: { consent: true },
		} ),
	startPairing: () =>
		apiFetch( { path: `${ ns }/connection/pairing`, method: 'POST' } ),
	refreshPairing: () => apiFetch( { path: `${ ns }/connection/pairing` } ),
	mockComplete: () =>
		apiFetch( {
			path: `${ ns }/connection/pairing/mock-complete`,
			method: 'POST',
		} ),
	disconnect: () =>
		apiFetch( { path: `${ ns }/connection`, method: 'DELETE' } ),
	getSettings: () => apiFetch( { path: `${ ns }/settings` } ),
	saveSettings: ( data ) =>
		apiFetch( { path: `${ ns }/settings`, method: 'POST', data } ),
	getAccount: () => apiFetch( { path: `${ ns }/account` } ),
	getEntitlements: () => apiFetch( { path: `${ ns }/account/entitlements` } ),
	getUsage: () => apiFetch( { path: `${ ns }/account/usage` } ),
	getCloudIssues: ( live = false ) =>
		apiFetch( {
			path: live
				? `${ ns }/cloud/issues?live=1`
				: `${ ns }/cloud/issues`,
		} ),
	getCloudJob: () => apiFetch( { path: `${ ns }/cloud/jobs/current` } ),
	syncCatalog: () =>
		apiFetch( { path: `${ ns }/cloud/sync`, method: 'POST' } ),
	submitScanFeedback: ( scanId, data ) =>
		apiFetch( {
			path: `${ ns }/cloud/scans/${ encodeURIComponent(
				scanId
			) }/feedback`,
			method: 'POST',
			data,
		} ),
	previewFix: ( data ) =>
		apiFetch( {
			path: `${ ns }/products/preview-fix`,
			method: 'POST',
			data,
		} ),
	applyFix: ( data ) =>
		apiFetch( {
			path: `${ ns }/products/apply-fix`,
			method: 'POST',
			data,
		} ),
};
