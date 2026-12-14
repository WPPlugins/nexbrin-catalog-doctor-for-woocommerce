import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';

const HELPFUL_REASONS = [
	{ id: 'accurate', label: __( 'Accurate', 'nexbrin-catalog-doctor-for-woocommerce' ) },
	{ id: 'actionable', label: __( 'Actionable', 'nexbrin-catalog-doctor-for-woocommerce' ) },
];

const UNHELPFUL_REASONS = [
	{
		id: 'missing_context',
		label: __( 'Missing store context', 'nexbrin-catalog-doctor-for-woocommerce' ),
	},
	{
		id: 'incorrect_conclusion',
		label: __( 'Incorrect conclusion', 'nexbrin-catalog-doctor-for-woocommerce' ),
	},
	{ id: 'too_generic', label: __( 'Too generic', 'nexbrin-catalog-doctor-for-woocommerce' ) },
	{
		id: 'unsafe_or_misleading',
		label: __( 'Unsafe or misleading', 'nexbrin-catalog-doctor-for-woocommerce' ),
	},
];

const COMMENT_MAX = 500;

const emptyForm = () => ( {
	helpful: null,
	reasons: [],
	comment: '',
} );

export default function AnalysisFeedback( { scanId, fingerprint } ) {
	const [ form, setForm ] = useState( emptyForm );
	const [ submitting, setSubmitting ] = useState( false );
	const [ success, setSuccess ] = useState( '' );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		setForm( emptyForm() );
		setSubmitting( false );
		setSuccess( '' );
		setError( '' );
	}, [ scanId, fingerprint ] );

	if ( ! scanId ) {
		return null;
	}

	const reasonOptions =
		true === form.helpful ? HELPFUL_REASONS : UNHELPFUL_REASONS;

	const toggleReason = ( id ) => {
		setForm( ( current ) => {
			const has = current.reasons.includes( id );
			return {
				...current,
				reasons: has
					? current.reasons.filter( ( item ) => item !== id )
					: [ ...current.reasons, id ],
			};
		} );
	};

	const chooseHelpful = ( helpful ) => {
		setForm( ( current ) => ( {
			...current,
			helpful,
			reasons: [],
		} ) );
		setError( '' );
		setSuccess( '' );
	};

	const submit = ( event ) => {
		event.preventDefault();

		if ( submitting || null === form.helpful ) {
			return;
		}

		setSubmitting( true );
		setError( '' );
		setSuccess( '' );

		api.submitScanFeedback( scanId, {
			helpful: form.helpful,
			reasons: form.reasons,
			comment: form.comment.slice( 0, COMMENT_MAX ),
			fingerprint: fingerprint || '',
		} )
			.then( ( data ) => {
				if ( data && false === data.ok ) {
					throw new Error(
						data.message ||
							data.error ||
							__( 'Could not send feedback.', 'nexbrin-catalog-doctor-for-woocommerce' )
					);
				}

				setSuccess(
					data?.message ||
						__(
							'Thanks for the feedback. Local catalog checks are unchanged.',
							'nexbrin-catalog-doctor-for-woocommerce'
						)
				);
				setForm( emptyForm() );
			} )
			.catch( ( err ) => {
				setError(
					err.message ||
						__( 'Could not send feedback.', 'nexbrin-catalog-doctor-for-woocommerce' )
				);
			} )
			.finally( () => setSubmitting( false ) );
	};

	return (
		<section className="cd-card cd-feedback">
			<h3>{ __( 'Was this analysis helpful?', 'nexbrin-catalog-doctor-for-woocommerce' ) }</h3>
			<p className="cd-help">
				{ __(
					'This rates the Catalog Doctor Cloud analysis shown above. It does not change your catalog, and skipping it does not disable local scans.',
					'nexbrin-catalog-doctor-for-woocommerce'
				) }
			</p>

			{ success ? (
				<div className="cd-banner cd-banner-success" role="status">
					{ success }
				</div>
			) : null }
			{ error ? (
				<div className="cd-banner cd-banner-error" role="alert">
					{ error }
				</div>
			) : null }

			<form onSubmit={ submit }>
				<div className="cd-feedback-choices" role="group">
					<button
						type="button"
						className={
							true === form.helpful
								? 'cd-button is-active'
								: 'cd-button'
						}
						aria-pressed={ true === form.helpful }
						disabled={ submitting }
						onClick={ () => chooseHelpful( true ) }
					>
						{ __( 'Helpful', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
					<button
						type="button"
						className={
							false === form.helpful
								? 'cd-button is-active'
								: 'cd-button'
						}
						aria-pressed={ false === form.helpful }
						disabled={ submitting }
						onClick={ () => chooseHelpful( false ) }
					>
						{ __( 'Not helpful', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
				</div>

				{ null !== form.helpful ? (
					<fieldset className="cd-feedback-reasons">
						<legend>
							{ __( 'Optional reasons', 'nexbrin-catalog-doctor-for-woocommerce' ) }
						</legend>
						{ reasonOptions.map( ( reason ) => (
							<label
								key={ reason.id }
								htmlFor={ `cd-feedback-reason-${ reason.id }` }
							>
								<input
									id={ `cd-feedback-reason-${ reason.id }` }
									type="checkbox"
									checked={ form.reasons.includes(
										reason.id
									) }
									disabled={ submitting }
									onChange={ () => toggleReason( reason.id ) }
								/>
								{ reason.label }
							</label>
						) ) }
					</fieldset>
				) : null }

				<label
					className="cd-feedback-comment"
					htmlFor="cd-feedback-comment"
				>
					<span>{ __( 'Optional comment', 'nexbrin-catalog-doctor-for-woocommerce' ) }</span>
					<textarea
						id="cd-feedback-comment"
						value={ form.comment }
						maxLength={ COMMENT_MAX }
						rows={ 3 }
						disabled={ submitting }
						onChange={ ( event ) =>
							setForm( ( current ) => ( {
								...current,
								comment: event.target.value.slice(
									0,
									COMMENT_MAX
								),
							} ) )
						}
					/>
					<span className="cd-help">
						{ sprintf(
							/* translators: 1: current comment length, 2: max length */
							__( '%1$d / %2$d characters.', 'nexbrin-catalog-doctor-for-woocommerce' ),
							form.comment.length,
							COMMENT_MAX
						) }{ ' ' }
						{ __(
							'Do not include personal, customer, or order data.',
							'nexbrin-catalog-doctor-for-woocommerce'
						) }
					</span>
				</label>

				<p>
					<button
						type="submit"
						className="cd-button cd-button-primary"
						disabled={ submitting || null === form.helpful }
					>
						{ submitting
							? __( 'Sending…', 'nexbrin-catalog-doctor-for-woocommerce' )
							: __( 'Submit feedback', 'nexbrin-catalog-doctor-for-woocommerce' ) }
					</button>
				</p>
			</form>
		</section>
	);
}
