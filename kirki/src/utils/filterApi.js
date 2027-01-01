/**
 * Option lists of filters and sorts, rendered on the server with their item asset
 * (Ecommerce/routes/api.php). Used by the editor canvas and the frontend filter script, so both
 * show the same markup.
 *
 * Calls made within BATCH_DELAY ms (every filter on a canvas, every page of a list) go in one
 * POST /filters/render-batch, at most MAX_BATCH lists per request.
 *
 * Identical calls while one is pending share its promise: the editor canvas draws every
 * breakpoint, so each filter asks for the same list several times at once. Nothing is kept
 * after the response, so the next call (after any change) always asks the server again.
 *
 * The URLs come from apiRoute() (window.wp_kirki_ecommerce.routes, localized for both bundles).
 */
import { apiRoute } from './apiRoute';

const BATCH_DELAY = 20;
const MAX_BATCH = 20;

let queue = [];
let timer = null;
const pending = new Map();

const flush = async () => {
	const batch = queue;
	queue = [];
	timer = null;

	try {
		const { method, url } = apiRoute('filters.render-batch');
		const response = await fetch(url, {
			method,
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ items: batch.map(({ id, params }) => ({ id, ...params })) }),
		});
		if (!response.ok) {
			throw new Error(`Filter render failed: ${response.status}`);
		}

		const results = await response.json();
		const byId = new Map((Array.isArray(results) ? results : []).map((result) => [result.id, result.data]));
		batch.forEach(({ id, resolve, reject }) => {
			const data = byId.get(id);
			if (data) resolve(data);
			else reject(new Error('Filter render failed'));
		});
	} catch (error) {
		batch.forEach(({ reject }) => reject(error));
	}
};

/**
 * One page of a filter's options.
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
 * @param {boolean} [params.showEmpty] Keep options without products (editor canvas; the frontend leaves them out).
 * @param {object} [params.picked] filter-chips: the picked values, e.g. { color: ['2'] }.
 * @param {string|number} [params.parentId] The item the filter is shown on, e.g. the product of a review filter.
 * @returns {Promise<{html: string, hasMore: boolean}>}
 */
export const renderFilterOptions = ({
	type,
	key,
	assetId,
	assetVariantId = '',
	selected = [],
	page = 1,
	settings = {},
	withStyle = false,
	showEmpty = false,
	picked = null,
	parentId = '',
}) => {
	const params = {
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
		showEmpty: showEmpty ? 'true' : 'false',
	};
	if (picked) {
		params.picked = JSON.stringify(picked);
	}
	if (parentId) {
		params.parentId = String(parentId);
	}

	const cacheKey = JSON.stringify(params);
	if (pending.has(cacheKey)) {
		return pending.get(cacheKey);
	}

	const promise = new Promise((resolve, reject) => {
		queue.push({ id: String(queue.length), params, resolve, reject });

		if (queue.length >= MAX_BATCH) {
			clearTimeout(timer);
			flush();
		} else if (!timer) {
			timer = setTimeout(flush, BATCH_DELAY);
		}
	});

	pending.set(cacheKey, promise);
	// Dropped on success and on failure, so a later call always fetches fresh data.
	promise.then(
		() => pending.delete(cacheKey),
		() => pending.delete(cacheKey),
	);

	return promise;
};

/**
 * How many products these picked values leave, without rendering a collection (GET /filters/count).
 *
 * @param {object} filters e.g. { color: ['2'], price: ['10-50'] }
 * @returns {Promise<number>}
 */
export const countProducts = async (filters) => {
	const query = new URLSearchParams();
	Object.keys(filters).forEach((key) => query.set(`filter[${key}]`, filters[key].join(',')));

	const search = new URL(window.location.href).searchParams.get('q');
	if (search) query.set('q', search);

	const response = await fetch(apiRoute('filters.count', {}, query).url);
	if (!response.ok) {
		throw new Error(`Filter count failed: ${response.status}`);
	}

	return (await response.json()).count;
};
