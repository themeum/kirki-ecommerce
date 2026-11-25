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
 * When an option changes, the picked values of every filter linked to the same product
 * collection go to the URL (?filter[category]=1,2&filter[price]=10-50) and that product
 * collection is re-rendered. The changed filter's options are re-rendered too
 * (POST /filters/render-batch), so each option shows its checked / default / disabled state.
 *
 *   events/       page listeners (change, input, click, keydown, pointer)
 *   applyFilters  what a change does: URL, product collections, the filter's own options
 *   selection     picked values per filter, per collection, in the URL
 *   sync          copies of a filter in other filter sections (filters-section), e.g. the mobile drawer
 *   collections   the product collections a filter applies to, and their re-render
 *   options       the option list: re-render, load more, infinite scroll
 *   accordion     sub options (subcategories) open / closed
 *   collapse      folding a whole filter by its heading
 *   dropdown      the sort dropdown
 *   price         the price slider
 */
import './events/handleEvents';
import { PRODUCTS_TYPE, WRAPPER_SELECTOR } from './constants';
import { getCollections } from './collections';
import { getCollectionFilters } from './selection';
import { observeLastOption, syncLoadMore } from './options';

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

const init = () => {
	const collections = getCollections();

	// Options are rendered checked from the URL; keep those filters for pagination.
	Object.keys(collections).forEach((collectionId) => {
		if (collections[collectionId]?.collectionType === PRODUCTS_TYPE) {
			collections[collectionId].externalFilters = getCollectionFilters(collectionId);
		}
	});

	document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		syncLoadMore(wrapper);
		observeLastOption(wrapper);
		removeLastDivider(wrapper);
	});
};

try {
	init();
} catch (error) {
	console.error(error);
}
