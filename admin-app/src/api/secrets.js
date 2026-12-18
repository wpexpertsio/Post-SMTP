import apiFetch from './client';

/**
 * @param {number} connectionIndex Connection index.
 * @param {string} field          Sensitive field key.
 * @return {Promise<string>}
 */
export async function revealConnectionSecret( connectionIndex, field ) {
	const params = new URLSearchParams( { field } );
	const data = await apiFetch(
		`connections/${ connectionIndex }/reveal-secret?${ params.toString() }`
	);
	return typeof data?.value === 'string' ? data.value : '';
}

/**
 * @param {string} slug  Notification channel slug.
 * @param {string} field Reveal field key (e.g. webhook, token).
 * @return {Promise<string>}
 */
export async function revealNotificationSecret( slug, field ) {
	const params = new URLSearchParams( { field } );
	const data = await apiFetch(
		`notifications/channels/${ slug }/reveal-secret?${ params.toString() }`
	);
	return typeof data?.value === 'string' ? data.value : '';
}