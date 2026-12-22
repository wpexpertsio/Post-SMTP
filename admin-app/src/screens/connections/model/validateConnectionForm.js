const isMaskedSecret = ( value ) => {
	const text = String( value ?? '' ).trim();
	return text.length > 0 && /^•+$/u.test( text );
};

const fieldValue = ( values, fieldKey ) => {
	if ( Object.prototype.hasOwnProperty.call( values, fieldKey ) ) {
		return values[ fieldKey ];
	}
	if ( fieldKey === 'connection_title' ) {
		return values.title ?? '';
	}
	if ( fieldKey === 'from_email' ) {
		return values.from_email ?? values.sender_email ?? '';
	}
	if ( fieldKey === 'from_name' ) {
		return values.from_name ?? values.sender_name ?? '';
	}
	return '';
};

const isFieldEmpty = ( values, field, fieldKey ) => {
	if ( ! field?.required ) {
		return false;
	}
	if ( field.input_type === 'checkbox' ) {
		return ! fieldValue( values, fieldKey );
	}
	if ( field.input_type === 'oauth_button' ) {
		return false;
	}

	const raw = fieldValue( values, fieldKey );
	if ( field.encrypt && isMaskedSecret( raw ) ) {
		return false;
	}

	const text = String( raw ?? '' ).trim();
	return text === '';
};

const isEmailInvalid = ( values, field, fieldKey ) => {
	if ( field.input_type !== 'email' ) {
		return false;
	}
	const text = String( fieldValue( values, fieldKey ) ?? '' ).trim();
	if ( text === '' ) {
		return false;
	}
	return ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( text );
};

/**
 * @param {object} schema Provider schema from REST.
 * @param {Record<string, unknown>} values Form values.
 * @param {{ mode?: 'create'|'edit' }} [options]
 * @returns {{ valid: boolean, errors: Record<string, string>, summary?: string }}
 */
export function validateConnectionForm( schema, values, options = {} ) {
	const errors = {};
	const fields = schema?.fields || {};
	const sequence = schema?.field_sequence || Object.keys( fields );

	for ( const fieldKey of sequence ) {
		const field = fields[ fieldKey ];
		if ( ! field ) {
			continue;
		}

		if (
			values?.provider === 'gmail_api'
			&& ( fieldKey === 'oauth_client_id' || fieldKey === 'oauth_client_secret' )
			&& values?.gmail_connect_tab === 'one_click'
		) {
			continue;
		}

		if (
			values?.provider === 'office365_api'
			&& ( fieldKey === 'office365_app_id' || fieldKey === 'office365_app_password' )
			&& values?.office365_connect_tab !== 'manual'
		) {
			continue;
		}

		if ( values?.provider === 'smtp' && fieldKey === 'basic_auth_username' ) {
			continue;
		}

		if ( isFieldEmpty( values, field, fieldKey ) ) {
			const label = field.label || fieldKey;
			errors[ fieldKey ] = `${ label } is required.`;
			continue;
		}

		if ( isEmailInvalid( values, field, fieldKey ) ) {
			const label = field.label || fieldKey;
			errors[ fieldKey ] = `${ label } is invalid.`;
		}
	}

	const valid = Object.keys( errors ).length === 0;
	return {
		valid,
		errors,
		summary: valid ? undefined : 'Please fill in all required fields.',
	};
}

const MESSAGE_FIELD_MAP = [
	{ match: /connection title/i, field: 'connection_title' },
	{ match: /from email/i, field: 'from_email' },
	{ match: /api key/i, field: 'sendgrid_api_key' },
	{ match: /hostname|smtp host/i, field: 'hostname' },
	{ match: /\bport\b/i, field: 'port' },
	{ match: /password|app password/i, field: 'basic_auth_password' },
];

/**
 * Map common save API errors onto configure fields when possible.
 *
 * @param {string} message
 * @returns {Record<string, string>}
 */
export function mapConnectionSaveMessageToFieldErrors( message ) {
	if ( ! message || typeof message !== 'string' ) {
		return {};
	}

	const errors = {};
	for ( const rule of MESSAGE_FIELD_MAP ) {
		if ( rule.match.test( message ) ) {
			errors[ rule.field ] = message;
		}
	}

	if ( /smtp host, port, and from email/i.test( message ) ) {
		errors.hostname = message;
		errors.port = message;
		errors.from_email = message;
	}

	return errors;
}

function scrollDocumentToTop() {
	const opts = { top: 0, behavior: 'smooth' };
	window.scrollTo( opts );
	document.documentElement?.scrollTo?.( opts );
	document.body?.scrollTo?.( opts );
	for ( const selector of [ '#wpcontent', '#wpbody-content', '#wpbody', '#post-smtp-admin-root' ] ) {
		document.querySelector( selector )?.scrollTo?.( opts );
	}
}

function wizardScrollOffsetPx() {
	const header = document.querySelector( '.ps-setup-wizard__header' );
	const wpAdminBar = document.getElementById( 'wpadminbar' );
	return ( header?.offsetHeight || 79 ) + ( wpAdminBar?.offsetHeight || 0 ) + 16;
}

function scrollElementIntoWizardView( element ) {
	if ( ! element || typeof element.getBoundingClientRect !== 'function' ) {
		scrollDocumentToTop();
		return;
	}

	const offset = wizardScrollOffsetPx();
	const top = element.getBoundingClientRect().top + window.scrollY - offset;
	window.scrollTo( { top: Math.max( 0, top ), behavior: 'smooth' } );
	element.scrollIntoView( { behavior: 'smooth', block: 'start' } );
}

export function scrollConnectionFormToTop() {
	scrollDocumentToTop();
	const configure =
		document.querySelector( '.ps-v2-conn-panel--configure' ) ||
		document.querySelector( '.ps-v2-configure-form' );
	configure?.scrollIntoView( { behavior: 'smooth', block: 'start' } );
}

/**
 * Setup wizard: scroll so the validation notice (or first invalid field) is visible below the header.
 *
 * @param {HTMLElement|null} [anchorEl] Optional element to scroll to (e.g. notice wrapper ref).
 */
export function scrollSetupWizardToTop( anchorEl = null ) {
	const run = () => {
		const noticeTarget =
			anchorEl ||
			document.querySelector( '.ps-app--setup-wizard .ps-v2-form-notice' ) ||
			document.querySelector( '.ps-setup-wizard__step-intro' );

		const firstInvalid = document.querySelector(
			'.ps-app--setup-wizard .ps-v2-form-field--error, .ps-app--setup-wizard [aria-invalid="true"]'
		);

		// Prefer the banner; for tall Gmail forms also ensure the top invalid field is reachable.
		if ( noticeTarget ) {
			scrollElementIntoWizardView( noticeTarget );
		} else {
			scrollDocumentToTop();
		}

		if ( firstInvalid && firstInvalid !== noticeTarget ) {
			const offset = wizardScrollOffsetPx();
			const noticeTop = noticeTarget
				? noticeTarget.getBoundingClientRect().top + window.scrollY - offset
				: 0;
			const fieldTop = firstInvalid.getBoundingClientRect().top + window.scrollY - offset;
			window.scrollTo( {
				top: Math.max( 0, Math.min( noticeTop, fieldTop ) ),
				behavior: 'smooth',
			} );
		}
	};

	window.requestAnimationFrame( () => {
		window.requestAnimationFrame( run );
	} );
}