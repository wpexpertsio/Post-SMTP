/**
 * Build a WordPress REST URL for plain (?rest_route=) and pretty (/wp-json/) permalinks.
 *
 * @param {string} root     Localized rest_url() root (apiRoot or dashboardApi).
 * @param {string} path     Route suffix, optionally with ?query=string.
 * @param {Record<string, string|number|undefined>} [extraParams]
 * @return {string}
 */
export function buildRestUrl( root, path, extraParams = {} ) {
	const rootStr = ( root || '/wp-json/post-smtp/v2/' ).trim();
	const cleanPath = String( path || '' ).replace( /^\//, '' );
	const [ routePart, pathQuery ] = cleanPath.split( '?' );
	const params = new URLSearchParams( pathQuery || '' );

	Object.entries( extraParams ).forEach( ( [ key, value ] ) => {
		if ( value !== undefined && value !== null && value !== '' ) {
			params.set( key, String( value ) );
		}
	} );

	const origin =
		typeof window !== 'undefined' && window.location?.origin
			? window.location.origin
			: 'http://localhost';

	try {
		const rootUrl = new URL( rootStr, origin );

		if ( rootUrl.searchParams.has( 'rest_route' ) ) {
			const restBase = rootUrl.searchParams.get( 'rest_route' ) || '';
			const combined = `${ restBase.replace( /\/$/, '' ) }/${ routePart }`.replace(
				/\/{2,}/g,
				'/'
			);
			rootUrl.searchParams.set( 'rest_route', combined );
			params.forEach( ( value, key ) => {
				rootUrl.searchParams.set( key, value );
			} );
			return rootUrl.toString();
		}

		const base = rootStr.endsWith( '/' ) ? rootStr : `${ rootStr }/`;
		const url = new URL( routePart, base );
		params.forEach( ( value, key ) => {
			url.searchParams.set( key, value );
		} );
		return url.toString();
	} catch ( err ) {
		const qs = params.toString();
		const suffix = qs ? `?${ qs }` : '';
		return `${ rootStr.replace( /\/?$/, '/' ) }${ routePart }${ suffix }`;
	}
}

export default buildRestUrl;