import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const DISMISS_KEY = 'catalogDoctorCloudOnboardingDismissedUntil';
const DISMISS_DAYS = 30;

const isDismissed = () => {
	try {
		return (
			Number( window.localStorage.getItem( DISMISS_KEY ) || 0 ) >
			Date.now()
		);
	} catch ( error ) {
		return false;
	}
};

export default function CloudOnboarding( { onConnect } ) {
	const [ dismissed, setDismissed ] = useState( isDismissed );

	if ( dismissed ) {
		return null;
	}

	const dismiss = () => {
		try {
			const until = Date.now() + DISMISS_DAYS * 24 * 60 * 60 * 1000;
			window.localStorage.setItem( DISMISS_KEY, String( until ) );
		} catch ( error ) {
			// A private browser may block storage; hiding for this view is enough.
		}
		setDismissed( true );
	};

	return (
		<section
			className="cd-cloud-invite"
			aria-labelledby="cd-cloud-invite-title"
		>
			<div className="cd-cloud-invite-copy">
				<p className="cd-eyebrow">
					{ __( 'Optional Cloud services', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</p>
				<h2 id="cd-cloud-invite-title">
					{ __(
						'Get a free Catalog Doctor Cloud analysis',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</h2>
				<p>
					{ __(
						'Create or connect a free account for Cloud-enriched catalog insights. Available services and usage limits are provided by your Catalog Doctor account.',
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
							'No payment card required to connect',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</li>
				</ul>
			</div>
			<div className="cd-cloud-invite-actions">
				<button
					type="button"
					className="cd-button cd-button-primary cd-button-large"
					onClick={ onConnect }
				>
					{ __( 'Connect free', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</button>
				<button
					type="button"
					className="cd-button cd-button-link"
					onClick={ dismiss }
				>
					{ __( 'Not now', 'nexbrin-catalog-doctor-for-woocommerce' ) }
				</button>
				<p>
					{ __(
						'Local scans always work without an account.',
						'nexbrin-catalog-doctor-for-woocommerce'
					) }
				</p>
			</div>
		</section>
	);
}
