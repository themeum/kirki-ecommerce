/**
 * Ecommerce filters and sorts on the frontend. Loaded once from scripts/index.js.
 *
 * A filter is a kirki-ecom-wrapper rendered by Ecommerce/core/Renderers/Wrapper/FilterWrapper.php:
 *
 *   <div kirki-ecom-wrapper="filter-category" data-filter-key="category" data-collection-id="k-..."
 *        data-overflow="load_more" data-accordion="true" data-limit="12">
 *     <div kirki-ecom-items="filter-category" data-page="1" data-has-more="true" data-asset-id="...">
 *       ...one item asset per option, holding <input kirki-ecom-action="filter" name="category" value="3">
 *     </div>
 *     <button kirki-ecom-action="filter-load-more">
 *   </div>
 *
 * A filter applies to the product collection it links (data-collection-id), or to every product
 * collection of the page when it has no link (getTargetCollections()), wherever it is on the page. The
 * picked values live in the store, per collection; when an option changes, the store, every copy of
 * the filter (same key, same collections), the URL (?filter[category]=1,2&filter[price]=10-50) and
 * those collections are updated.
 * The changed filter's options are re-rendered too (POST /filters/render-batch), so each option shows
 * its checked / default / disabled state. Filters inserted later (an overlay, a popover) are set up
 * when they appear and take the store's values.
 *
 *   events/       page listeners (change, input, click, keydown, pointer)
 *   applyFilters  what a change does: URL, product collections, the filter's own options
 *   store         picked values per product collection, and the URL
 *   selection     picked values of one filter, read from its options
 *   sync          copies of a filter anywhere on the page
 *   collections   the product collections a filter applies to, and their re-render
 *   options       the option list: re-render, load more, infinite scroll
 *   accordion     sub options (subcategories) open / closed
 *   collapse      folding a whole filter by its heading
 *   dropdown      the sort dropdown
 *   price         the price slider
 */
import './events/handleEvents';
import { WRAPPER_SELECTOR } from './constants';
import { getCollections, getTargetCollections } from './collections';
import { getFilters, getFilterValues, getUrlValues, setFilterValues } from './store';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';
import { observeLastOption, rerenderOptions, syncLoadMore } from './options';

/**
 * The last filter of a group has no divider: each filter draws its own border-bottom from its asset
 * styles, so it is removed on the one with no filter after it, whatever filter that is.
 *
 * @param {HTMLElement} wrapper
 */
const removeLastDivider = (wrapper) => {
	let next = wrapper.nextElementSibling;
	while (next && !next.matches(WRAPPER_SELECTOR)) {
		next = next.nextElementSibling;
	}
	if (!next) {
		wrapper.style.borderBottom = 'none';
	}
};

const initialized = new WeakSet();
// "<collection id>|<key>" pairs whose store values came from the URL already.
const seeded = new Set();

/**
 * Sets up one filter: its collections' store values (from the URL the first time the key is seen),
 * the collections' externalFilters for pagination, and the filter's own options. A filter rendered
 * without the page's URL (e.g. inside an overlay loaded later) is brought to the store's values.
 *
 * @param {HTMLElement} wrapper
 */
const initWrapper = (wrapper) => {
	if (initialized.has(wrapper)) return;
	initialized.add(wrapper);

	const key = wrapper.dataset.filterKey;
	const collectionIds = getTargetCollections(wrapper);

	collectionIds.forEach((collectionId) => {
		if (seeded.has(`${collectionId}|${key}`)) return;
		seeded.add(`${collectionId}|${key}`);
		setFilterValues(collectionId, key, getUrlValues(key));
		getCollections()[collectionId].externalFilters = getFilters(collectionId);
	});

	const values = collectionIds.length ? getFilterValues(collectionIds[0], key) : [];
	if (values.join(',') !== getWrapperSelection(wrapper).join(',')) {
		writeSelection(wrapper, values);
		rerenderOptions(wrapper);
	}

	syncLoadMore(wrapper);
	observeLastOption(wrapper);
	removeLastDivider(wrapper);
};

/** @param {ParentNode} root */
const initWrappersIn = (root) => {
	if (root.matches?.(WRAPPER_SELECTOR)) initWrapper(root);
	root.querySelectorAll?.(WRAPPER_SELECTOR).forEach(initWrapper);
};

try {
	initWrappersIn(document);

	new MutationObserver((mutations) => {
		mutations.forEach((mutation) => {
			mutation.addedNodes.forEach((node) => {
				if (node.nodeType === Node.ELEMENT_NODE) initWrappersIn(node);
			});
		});
	}).observe(document.documentElement, { childList: true, subtree: true });
} catch (error) {
	console.error(error);
}
