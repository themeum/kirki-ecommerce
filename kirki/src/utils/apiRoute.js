/**
 * URL and method of a REST route by name. The table is window.wp_kirki_ecommerce.routes, localized for both
 * bundles from core/Helpers/UrlHelper.php, so the JS never writes a REST path or namespace itself.
 *
 * @param {string} name Route name, e.g. 'cart.items.update' (UrlHelper::ROUTES).
 * @param {object} [params] Path params, e.g. { id: 5 }.
 * @param {URLSearchParams|object} [query] Query params.
 * @returns {{ method: string, url: string }}
 */
export const apiRoute = (name, params = {}, query = null) => {
	const route = window.wp_kirki_ecommerce?.routes?.[name];
	if (!route) {
		throw new Error(`Unknown API route: ${name}`);
	}

	const path = route.url.replace(/\{(\w+)\}/g, (match, key) =>
		key in params ? encodeURIComponent(params[key]) : match
	);

	// URL keeps the ?rest_route= form of sites without pretty permalinks.
	const url = new URL(path, window.location.origin);
	new URLSearchParams(query || {}).forEach((value, key) => url.searchParams.set(key, value));

	return { method: route.method, url: url.toString() };
};
