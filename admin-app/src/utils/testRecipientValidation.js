const STANDARD_EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const LOOSE_EMAIL_RE = /^[^\s@]+@[^\s@]+$/;

/**
 * @param {string} value Raw recipient input.
 * @param {boolean} [disableEmailValidation] Settings → Security.
 */
export function isValidTestRecipient( value, disableEmailValidation = false ) {
	const trimmed = String( value ?? '' ).trim();
	if ( ! trimmed ) {
		return false;
	}
	if ( disableEmailValidation ) {
		return LOOSE_EMAIL_RE.test( trimmed );
	}
	return STANDARD_EMAIL_RE.test( trimmed );
}

export const TEST_RECIPIENT_ERROR = 'Enter a valid recipient email address.';