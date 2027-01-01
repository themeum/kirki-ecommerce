/**
 * Chips and counts of the picked filters (Ecommerce/core/Renderers/Items/FilterChipsItems.php,
 * Meta/FilterSummaryMeta.php), kept up to date after every change, with the draft. In a filter panel
 * they show the panel's own filters; elsewhere every filter of the page. The sort is not a filter.
 *
 *   [kirki-ecom-meta="filter-active-count"]   picked values, "Filters (3)"
 *   [kirki-ecom-meta="filter-selected-count"] picked values of its data-filter-key, "Color · 2"
 *   [kirki-ecom-meta="filter-result-count"]   products they leave, "Show 24 results" (GET /filters/count);
 *   [kirki-ecom-items="filter-chips"]         one chip per picked value (POST /filters/render-batch)
 *
 * Clear all is hidden while its scope has nothing picked (FilterClearAction.php renders the page load's state).
 * The Apply button shows its "disabled" state while its scope has nothing picked, applied or in the
 * draft (refreshApplyButtons()).
 */
import { countProducts, renderFilterOptions } from '../../../utils/filterApi';
import { APPLY_SELECTOR, CHIPS_SELECTOR, CLEAR_SELECTOR } from './constants';
import { getDraftPicked, getScope, getScopeWrappers } from './panel';
import { getPicked } from './store';
import { isLatest } from './latestRequest';

/**
 * The picked values an element shows, with the draft: its panel's filters, or every filter.
 *
 * @param {Element} element
 * @param {object}  [picked] Picked values to narrow, the draft by default.
 * @returns {object} e.g. { color: ['2'] }
 */
const getShownPicked = (element, picked = getDraftPicked(getScope(element))) => {
	const scope = getScope(element);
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
 * Puts each Apply button in its state: "disabled" with nothing to apply, else "default". The button's
 * content has one designed child per state (data-filter-apply-state, FilterApplyStateItem.php, which also
 * renders the page load's state); the others are hidden. With an applied filter unpicked in the draft it
 * stays "default", so Apply can clear it.
 *
 * @param {ParentNode} [root]
 */
export const refreshApplyButtons = (root = document) => {
	root.querySelectorAll(APPLY_SELECTOR).forEach((button) => {
		const empty =
			!Object.keys(getShownPicked(button)).length && !Object.keys(getShownPicked(button, getPicked())).length;
		const state = empty ? 'disabled' : 'default';
		// An attribute, so it also marks an Apply button that is not a <button>.
		button.toggleAttribute('disabled', empty);

		button.querySelectorAll('[data-filter-apply-state]').forEach((child) => {
			if (child.dataset.filterApplyState === state) {
				child.removeAttribute('data-element_hide');
			} else {
				child.setAttribute('data-element_hide', 'true');
			}
		});
	});
};

/**
 * @param {ParentNode} [root]
 */
export const refreshSummaries = (root = document) => {
	const requests = new Map();
	refreshApplyButtons(root);

	root.querySelectorAll(CLEAR_SELECTOR).forEach((button) => {
		if (Object.keys(getShownPicked(button)).length) {
			button.removeAttribute('data-element_hide');
		} else {
			button.setAttribute('data-element_hide', 'true');
		}
	});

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
