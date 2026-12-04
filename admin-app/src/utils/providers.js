import { formatTransportLabel } from './format';

const PROVIDER_ICONS = {
	gmail_api: 'gmail-pro-feature.svg',
	office365_api: 'office-pro-feature.svg',
	sendgrid_api: 'email.svg',
	sendinblue_api: 'email.svg',
	mailgun_api: 'email.svg',
	smtp: 'connectivity.svg',
};

export function providerIconSlug( provider ) {
	return PROVIDER_ICONS[ provider ] || null;
}

export function providerInitial( provider ) {
	const label = formatTransportLabel( provider );
	return label.charAt( 0 ) || '?';
}

export function connectionLabel( connection, fallbackTransport ) {
	if ( ! connection ) {
		return formatTransportLabel( fallbackTransport );
	}
	const title = connection.title || connection.connection_title || '';
	return title.trim() || formatTransportLabel( connection.provider );
}

export function resolveConnectionFromEmail( connection ) {
	if ( ! connection ) {
		return '';
	}
	return (
		connection.from_email ||
		connection.sender_email ||
		connection.gmail_oauth_user_email ||
		connection.office365_oauth_user_email ||
		''
	)
		.toString()
		.trim();
}

export function connectionEmail( connection, fallbackEmail ) {
	const resolved = resolveConnectionFromEmail( connection );
	if ( resolved ) {
		return resolved;
	}
	if ( ! connection ) {
		return fallbackEmail || '';
	}
	return fallbackEmail || '';
}
