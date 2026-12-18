/**
 * Detect API-masked secret values (connections use • runs sized to the secret; notifications may show a suffix).
 *
 * @param {string} value Field value.
 * @return {boolean}
 */
export function isMaskedSecretValue( value ) {
	const v = String( value ?? '' ).trim();
	if ( ! v ) {
		return false;
	}
	if ( /^[•*]+$/u.test( v ) ) {
		return true;
	}
	if ( /^[•*]{4,}/u.test( v ) ) {
		return true;
	}
	return false;
}

export function isSensitiveFormField( field ) {
	if ( ! field ) {
		return false;
	}
	const type = field.input_type || 'text';
	return type === 'password' || Boolean( field.encrypt );
}