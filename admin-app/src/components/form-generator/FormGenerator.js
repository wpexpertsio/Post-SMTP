import MaskedSecretInput from '../MaskedSecretInput';
import { revealConnectionSecret } from '../../api/secrets';
import { isSensitiveFormField } from '../../utils/maskedSecret';

const FieldInput = ( {
	field,
	fieldKey,
	values,
	onChange,
	invalid,
	connectionId,
} ) => {
	const type = field.input_type || 'text';
	const value = values[ fieldKey ] ?? '';

	if ( type === 'select' && field.options ) {
		const selectOptions = Array.isArray( field.options )
			? field.options.map( ( opt ) => [ String( opt.value ), opt.label ] )
			: Object.entries( field.options );

		return (
			<select
				id={ `field-${ fieldKey }` }
				className="ps-v2-field-input"
				value={ value }
				aria-invalid={ invalid ? 'true' : undefined }
				onChange={ ( e ) => onChange( { ...values, [ fieldKey ]: e.target.value } ) }
			>
				{ selectOptions.map( ( [ optValue, optLabel ] ) => (
					<option key={ optValue } value={ optValue }>{ optLabel }</option>
				) ) }
			</select>
		);
	}

	if ( type === 'oauth_button' ) {
		return null;
	}

	if ( type === 'checkbox' ) {
		return (
			<input
				id={ `field-${ fieldKey }` }
				type="checkbox"
				checked={ Boolean( value ) }
				onChange={ ( e ) => onChange( { ...values, [ fieldKey ]: e.target.checked } ) }
			/>
		);
	}

	if ( isSensitiveFormField( field ) ) {
		const connectionIndex =
			connectionId !== undefined && connectionId !== null
				? parseInt( connectionId, 10 )
				: NaN;
		const canReveal = ! Number.isNaN( connectionIndex ) && connectionIndex >= 0;

		return (
			<MaskedSecretInput
				id={ `field-${ fieldKey }` }
				className="ps-v2-field-input"
				value={ value }
				placeholder={ field.placeholder ?? '' }
				alwaysMaskable
				ariaInvalid={ invalid ? 'true' : undefined }
				onChange={ ( next ) => onChange( { ...values, [ fieldKey ]: next } ) }
				onReveal={
					canReveal
						? () => revealConnectionSecret( connectionIndex, fieldKey )
						: undefined
				}
			/>
		);
	}

	const inputType = type === 'email' ? 'email' : type === 'number' ? 'number' : 'text';

	return (
		<input
			id={ `field-${ fieldKey }` }
			className="ps-v2-field-input"
			type={ inputType }
			value={ value }
			placeholder={ field.placeholder ?? '' }
			autoComplete={ field.encrypt ? 'off' : undefined }
			aria-invalid={ invalid ? 'true' : undefined }
			onChange={ ( e ) => onChange( { ...values, [ fieldKey ]: e.target.value } ) }
		/>
	);
};

const FormFieldBlock = ( {
	fieldKey,
	field,
	values,
	onChange,
	fieldError,
	connectionId,
} ) => {
	if ( ! field || field.input_type === 'oauth_button' ) {
		return null;
	}

	if ( field.inline && field.input_type === 'checkbox' ) {
		return (
			<div className="ps-v2-form-field ps-v2-form-field--inline-check" key={ fieldKey }>
				<label className="ps-v2-form-field__check" htmlFor={ `field-${ fieldKey }` }>
					<FieldInput
						field={ field }
						fieldKey={ fieldKey }
						values={ values }
						onChange={ onChange }
						connectionId={ connectionId }
					/>
					<span className="ps-v2-form-field__check-label">{ field.label || fieldKey }</span>
				</label>
			</div>
		);
	}

	const invalid = Boolean( fieldError );

	return (
		<div
			className={ `ps-v2-form-field${ invalid ? ' ps-v2-form-field--error' : '' }` }
			key={ fieldKey }
			data-field-key={ fieldKey }
		>
			<div className="ps-v2-form-field__head">
				<label htmlFor={ `field-${ fieldKey }` } className="ps-v2-form-field__label">
					{ field.label || fieldKey }
					{ field.required && <span className="ps-v2-required">*</span> }
				</label>
				{ field.description && (
					<p className="ps-v2-form-field__hint">{ field.description }</p>
				) }
			</div>
			<FieldInput
				field={ field }
				fieldKey={ fieldKey }
				values={ values }
				onChange={ onChange }
				invalid={ invalid }
				connectionId={ connectionId }
			/>
			{ fieldError && <p className="ps-v2-form-field__error">{ fieldError }</p> }
		</div>
	);
};

const FormGenerator = ( { schema, values, onChange, fieldErrors = {}, connectionId } ) => {
	if ( ! schema?.fields ) {
		return null;
	}

	const sequence = schema.field_sequence || Object.keys( schema.fields );

	return (
		<div className="form-generator ps-v2-form-generator">
			{ sequence.map( ( key ) => {
				const field = schema.fields[ key ];
				return (
					<FormFieldBlock
						key={ key }
						fieldKey={ key }
						field={ field }
						values={ values }
						onChange={ onChange }
						fieldError={ fieldErrors[ key ] }
						connectionId={ connectionId }
					/>
				);
			} ) }
		</div>
	);
};

export default FormGenerator;