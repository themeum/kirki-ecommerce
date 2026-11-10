/**
 * GET /wp-json/kirki/ecommerce/v1/filters/render (Ecommerce/routes/api.php): one page of a
 * filter's options, rendered on the server with its item asset. Used by the editor canvas and
 * the frontend filter script, so both show the same markup.
 *
 * window.wp_kirki_ecommerce.restUrl is localized for both bundles (Ecommerce/index.php).
 *
 * @param {object} params
 * @param {string} params.type Items type: filter-category, filter-brand, filter-color, filter-list, sort.
 * @param {string} params.key Filter key, e.g. 'category', 'color'.
 * @param {string} params.assetId Item asset, e.g. 'filter-category-item'.
 * @param {string} [params.assetVariantId]
 * @param {string[]} [params.selected] Picked option ids.
 * @param {number} [params.page]
 * @param {object} [params.settings] The wrapper's collectionFilter: accordion, limit, limitEnabled, overflow.
 * @param {boolean} [params.withStyle] Include the asset's styles (first render only).
 * @returns {Promise<{html: string, hasMore: boolean}>}
 */
export const renderFilterOptions = async ({
	type,
	key,
	assetId,
	assetVariantId = '',
	selected = [],
	page = 1,
	settings = {},
	withStyle = false,
}) => {
	const query = new URLSearchParams({
		type,
		key: key || '',
		assetId,
		assetVariantId,
		selected: selected.join(','),
		page: String(page),
		accordion: settings.accordion === false ? 'false' : 'true',
		limit: String(settings.limit || ''),
		limitEnabled: settings.limitEnabled ? 'true' : 'false',
		overflow: settings.overflow || 'load_more',
		withStyle: withStyle ? 'true' : 'false',
	});

	const response = await fetch(`${window.wp_kirki_ecommerce.restUrl}filters/render?${query}`);
	if (!response.ok) {
		throw new Error(`Filter render failed: ${response.status}`);
	}

	return response.json();
};
