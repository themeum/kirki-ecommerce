/**
 * Chips and counts of the picked filters (Ecommerce/core/Renderers/Items/FilterChipsItems.php,
 * Meta/FilterSummaryMeta.php), kept up to date after every change, with the draft. In a filter panel
 * they show the panel's own filters; elsewhere every filter of the page. The sort is not a filter.
 *
 *   [kirki-ecom-meta="filter-active-count"]   picked values, "Filters (3)"
 *   [kirki-ecom-meta="filter-selected-count"] picked values of its data-filter-key, "Color · 2"
 *   [kirki-ecom-meta="filter-result-count"]   products they leave, "Show 24 results" (GET /filters/count);
 *   [kirki-ecom-items="filter-chips"]         one chip per picked value (POST /filters/render-batch)
 */
import { countProducts, renderFilterOptions } from '../../../utils/filterApi';
import { CHIPS_SELECTOR } from './constants';
import { getDraftPicked, getScope, getScopeWrappers } from './panel';
import { isLatest } from './latestRequest';

/**
 * The picked values an element shows, with the draft: its panel's filters, or every filter.
 *
 * @param {Element} element
 * @returns {object} e.g. { color: ['2'] }
 */
const getShownPicked = (element) => {
	const scope = getScope(element);
	const picked = getDraftPicked(scope);
	const keys = scope !== document && new Set(getScopeWrappers(scope).map((wrapper) => wrapper.dataset.filterKey));

	delete picked.sort;
	Object.keys(picked).forEach((key) => {
		if (keys && !keys.has(key)) delete picked[key];
	});
	return picked;
};

/**
 * Counts each query once per refresh: several result counts usually ask the same.
 *
 * @param {Map<string, Promise<number>>} requests
 * @param {object} filters
 */
const count = (requests, filters) => {
	const key = JSON.stringify(filters);
	if (!requests.has(key)) requests.set(key, countProducts(filters));
	return requests.get(key);
};

/**
 * @param {ParentNode} [root]
 */
export const refreshSummaries = (root = document) => {
	const requests = new Map();

	root.querySelectorAll('[kirki-ecom-meta="filter-active-count"]').forEach((meta) => {
		const picked = getShownPicked(meta);
		meta.textContent = String(Object.values(picked).reduce((total, values) => total + values.length, 0));
	});

	root.querySelectorAll('[kirki-ecom-meta="filter-selected-count"]').forEach((meta) => {
		meta.textContent = String(getShownPicked(meta)[meta.dataset.filterKey]?.length || 0);
	});

	root.querySelectorAll('[kirki-ecom-meta="filter-result-count"]').forEach(async (meta) => {
		const stillLatest = isLatest(meta);
		try {
			const total = await count(requests, getDraftPicked(getScope(meta)));
			if (stillLatest()) meta.textContent = String(total);
		} catch (error) {
			console.error(error);
		}
	});

	root.querySelectorAll(CHIPS_SELECTOR).forEach(async (list) => {
		if (!list.dataset.assetId) return;
		const stillLatest = isLatest(list);
		try {
			const result = await renderFilterOptions({
				type: 'filter-chips',
				assetId: list.dataset.assetId,
				assetVariantId: list.dataset.assetVariantId,
				picked: getShownPicked(list),
			});
			if (stillLatest()) list.innerHTML = result.html;
		} catch (error) {
			console.error(error);
		}
	});
};
