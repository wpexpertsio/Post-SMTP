import { useCallback, useEffect, useState } from '@wordpress/element';
import iconEye from '../assets/dashboard/connections/helper/icon-eye.svg';
import { isMaskedSecretValue } from '../utils/maskedSecret';

/**
 * Password / masked credential input with reveal toggle (Figma view icon).
 *
 * @param {Object}   props
 * @param {string}   props.id
 * @param {string}   props.className       Input class (ps-v2-field-input or ps-v2-notify-field__input).
 * @param {string}   props.value
 * @param {Function} props.onChange
 * @param {string}   [props.placeholder]
 * @param {boolean}  [props.disabled]
 * @param {boolean}  [props.alwaysMaskable] Show eye for empty password fields (new credentials).
 * @param {Function} [props.onReveal]       Fetch plaintext when value is masked; omit to toggle type only.
 */
const MaskedSecretInput = ( {
	id,
	className,
	value,
	onChange,
	placeholder = '',
	disabled = false,
	autoComplete = 'off',
	alwaysMaskable = false,
	onReveal,
	ariaInvalid,
} ) => {
	const [ visible, setVisible ] = useState( false );
	const [ revealed, setRevealed ] = useState( '' );
	const [ revealing, setRevealing ] = useState( false );

	const masked = isMaskedSecretValue( value );
	const showEye = alwaysMaskable || masked || revealed !== '';

	useEffect( () => {
		if ( masked ) {
			setVisible( false );
			setRevealed( '' );
		}
	}, [ masked, value ] );

	const displayValue =
		visible && revealed !== '' && masked ? revealed : value;

	const handleToggle = useCallback( async () => {
		if ( disabled || revealing ) {
			return;
		}
		if ( visible ) {
			setVisible( false );
			return;
		}
		if ( masked && onReveal ) {
			if ( revealed !== '' ) {
				setVisible( true );
				return;
			}
			setRevealing( true );
			try {
				const plain = await onReveal();
				setRevealed( plain );
				setVisible( true );
			} catch ( err ) {
				// eslint-disable-next-line no-console
				console.error( err );
			} finally {
				setRevealing( false );
			}
			return;
		}
		setVisible( true );
	}, [ disabled, masked, onReveal, revealed, revealing, visible ] );

	const handleChange = ( event ) => {
		const next = event.target.value;
		if ( masked && visible && revealed !== '' ) {
			setRevealed( next );
			onChange( next );
			return;
		}
		onChange( next );
	};

	const sensitive = alwaysMaskable || masked || revealed !== '';
	const resolvedType = sensitive && ! visible ? 'password' : 'text';

	return (
		<div className="ps-v2-secret-input">
			<input
				id={ id }
				className={ `${ className } ps-v2-secret-input__field` }
				type={ resolvedType }
				value={ displayValue }
				placeholder={ placeholder }
				disabled={ disabled }
				autoComplete={ autoComplete }
				aria-invalid={ ariaInvalid }
				onChange={ handleChange }
			/>
			{ showEye && (
				<button
					type="button"
					className="ps-v2-secret-input__toggle"
					onClick={ handleToggle }
					disabled={ disabled || revealing }
					aria-label={ visible ? 'Hide value' : 'Show value' }
					aria-pressed={ visible ? 'true' : 'false' }
				>
					<img src={ iconEye } alt="" width="20" height="20" />
				</button>
			) }
		</div>
	);
};

export default MaskedSecretInput;