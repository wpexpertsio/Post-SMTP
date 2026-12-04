import { formatTransportLabel } from '../../../utils/format';
import { resolveConnectionFromEmail } from '../../../utils/providers';

/**
 * Secondary line under connection title (Figma 672:5182 rows).
 */
export function connectionSubtitle( connection ) {
	if ( ! connection ) {
		return '';
	}

	const email = resolveConnectionFromEmail( connection );
	const host = connection.hostname || connection.host || '';
	const port = connection.port || '';
	const provider = connection.provider || '';

	if ( email ) {
		const mode = provider.includes( 'api' ) || provider.includes( 'mailgun' ) ? 'API' : '';
		if ( mode ) {
			return `${ email } · ${ mode }`;
		}
		return email;
	}

	if ( host ) {
		return port ? `${ host } · Port ${ port }` : host;
	}

	if ( provider.includes( 'api' ) || provider.includes( 'sendgrid' ) ) {
		return 'API key';
	}

	return formatTransportLabel( provider );
}
