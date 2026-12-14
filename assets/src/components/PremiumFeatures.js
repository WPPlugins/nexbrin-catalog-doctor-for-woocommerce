import { __ } from '@wordpress/i18n';

const FEATURES = [
	{
		id: 'ai_diagnosis',
		title: __( 'AI Diagnosis', 'nexbrin-catalog-doctor-for-woocommerce' ),
		body: __(
			'Catalog Doctor Cloud can analyze these products and recommend safe fixes.',
			'nexbrin-catalog-doctor-for-woocommerce'
		),
	},
	{
		id: 'ai_fix_suggestions',
		title: __( 'AI Fix Suggestions', 'nexbrin-catalog-doctor-for-woocommerce' ),
		body: __(
			'Cloud can return before/after previews for product name or description edits.',
			'nexbrin-catalog-doctor-for-woocommerce'
		),
	},
	{
		id: 'monitoring',
		title: __( 'Advanced Feed Monitoring', 'nexbrin-catalog-doctor-for-woocommerce' ),
		body: __(
			'Automated monitoring so feed issues are caught after the first scan.',
			'nexbrin-catalog-doctor-for-woocommerce'
		),
	},
	{
		id: 'merchant_center',
		title: __( 'Merchant Center Monitoring', 'nexbrin-catalog-doctor-for-woocommerce' ),
		body: __(
			'Google Merchant Center diagnostics in Catalog Doctor Cloud.',
			'nexbrin-catalog-doctor-for-woocommerce'
		),
	},
];

export default function PremiumFeatures( { entitlements } ) {
	const flags = entitlements?.entitlements || {};

	return (
		<section className="cd-premium">
			<h3>{ __( 'Cloud capabilities', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
			<div className="cd-grid">
				{ FEATURES.map( ( feature ) => {
					const available = Boolean( flags[ feature.id ] );
					return (
						<article key={ feature.id } className="cd-card">
							<h4>{ feature.title }</h4>
							<p>{ feature.body }</p>
							{ available ? (
								<p className="cd-ok">
									{ __(
										'Included in your Cloud plan',
										'nexbrin-catalog-doctor-for-woocommerce'
									) }
								</p>
							) : (
								<p className="cd-help">
									{ __(
										'Available in Catalog Doctor Cloud depending on your account.',
										'nexbrin-catalog-doctor-for-woocommerce'
									) }
								</p>
							) }
						</article>
					);
				} ) }
			</div>
		</section>
	);
}
