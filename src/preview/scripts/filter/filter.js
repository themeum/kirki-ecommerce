import kirkiPreview from '../../kirki';
import { renderFilterOptions } from '../../../utils/filterApi';

const {
	DATA_ATTRIBUTE_FOR_ELEMENT_ID,
	getHTMLElementByID,
	getOwnElementConfig,
	initPreviewScripts,
	handleCollectionApiCall,
	maybeInitiateCollectionPagination,
} = kirkiPreview;

/**
 * Ecommerce filters and sorts on the frontend.
 *
 * A filter is a kirki-ecom-wrapper rendered by Ecommerce/controller/Renderers/Wrapper/FilterWrapper.php:
 *
 *   <div kirki-ecom-wrapper="filter-category" data-filter-key="category" data-collection-id="k-..."
 *        data-overflow="load_more" data-accordion="true" data-limit="12">
 *     <div kirki-ecom-items="filter-category" data-page="1" data-has-more="true" data-asset-id="...">
 *       ...one item asset per option, holding <input kirki-ecom-action="filter" name="category" value="3">
 *     </div>
 *     <button kirki-ecom-action="filter-load-more">
 *   </div>
 *
 * The price filter holds <div kirki-ecom-action="price-range"> with two range inputs instead.
 *
 * When an option changes, the picked values of every filter linked to the same product
 * collection go to the URL (?filter[category]=1,2&filter[price]=10-50) and that product
 * collection is re-rendered. The changed filter's options are re-rendered too
 * (GET /filters/render), so each option shows its checked / default / disabled state.
 */

const WRAPPER_SELECTOR = '[kirki-ecom-wrapper][data-filter-key]';
const INPUT_SELECTOR = 'input[kirki-ecom-action="filter"]';
const PRICE_SELECTOR = '[kirki-ecom-action="price-range"]';
const LOAD_MORE_SELECTOR = '[kirki-ecom-action="filter-load-more"]';
const TOGGLE_SELECTOR = '[data-filter-toggle]';
const CHILDREN_SELECTOR = '[kirki-ecom-items="filter-children"]';
const PRODUCTS_TYPE = 'kirki_ecommerce_products';
const URL_PARAM = 'filter';
const PRICE_DELAY = 300;

const getCollections = () => getOwnElementConfig('kirkiCollections') || {};

/**
 * The option list of a filter: its kirki-ecom-items with a data-page.
 *
 * @param {HTMLElement} wrapper
 * @returns {HTMLElement|null}
 */
const getOptionList = (wrapper) => wrapper.querySelector('[kirki-ecom-items][data-page]');

/**
 * Product collections a filter applies to: the one it was added from, or every product
 * collection on the page when it has none (or that one is gone).
 *
 * @param {HTMLElement} wrapper
 * @returns {string[]}
 */
const getTargetCollections = (wrapper) => {
	const collections = getCollections();
	const linked = wrapper.dataset.collectionId;

	if (linked && collections[linked]) {
		return [linked];
	}

	return Object.keys(collections).filter((id) => collections[id]?.collectionType === PRODUCTS_TYPE);
};

/**
 * @param {HTMLElement} wrapper
 * @returns {string[]} The filter's picked values; for the price filter ['min-max'] unless it is the full range.
 */
const getWrapperSelection = (wrapper) => {
	const slider = wrapper.querySelector(PRICE_SELECTOR);
	if (slider) {
		const [min, max] = getPriceValues(slider);
		const [lowest, highest] = [Number(slider.querySelector('input').min), Number(slider.querySelector('input').max)];
		return min > lowest || max < highest ? [`${min}-${max}`] : [];
	}

	const values = [...wrapper.querySelectorAll(`${INPUT_SELECTOR}:checked`)].map((input) => input.value);
	return [...new Set(values)];
};

/**
 * @param {string} collectionId
 * @returns {object|null} e.g. { category: ['1', '2'], price: ['10-50'] }, null when nothing is picked.
 */
const getCollectionFilters = (collectionId) => {
	const filters = {};

	document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		if (!getTargetCollections(wrapper).includes(collectionId)) return;

		const values = getWrapperSelection(wrapper);
		if (values.length) {
			filters[wrapper.dataset.filterKey] = values;
		}
	});

	return Object.keys(filters).length ? filters : null;
};

/**
 * Replaces the filter params in the URL with every filter on the page, without reloading.
 */
const updateUrl = () => {
	const url = new URL(window.location.href);

	[...url.searchParams.keys()]
		.filter((key) => key.startsWith(`${URL_PARAM}[`))
		.forEach((key) => url.searchParams.delete(key));

	// Results change, so the old page number no longer applies.
	url.searchParams.delete('page');

	document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		const values = getWrapperSelection(wrapper);
		if (values.length) {
			url.searchParams.set(`${URL_PARAM}[${wrapper.dataset.filterKey}]`, values.join(','));
		}
	});

	window.history.replaceState(window.history.state, '', url);
};

// Only the latest request per collection / filter may update the page.
const latestRequest = {};

const isLatest = (key) => {
	const request = (latestRequest[key] || 0) + 1;
	latestRequest[key] = request;
	return () => request === latestRequest[key];
};

/**
 * Re-renders a product collection with its current externalFilters.
 *
 * @param {string} collectionId
 */
const reloadCollection = async (collectionId) => {
	const collectionConfig = getCollections()[collectionId];
	const collectionElement = getHTMLElementByID(collectionId, false);
	if (!collectionConfig || !collectionElement) return;

	const stillLatest = isLatest(collectionId);
	const html = await handleCollectionApiCall({ pageNo: 1, collectionId, collectionConfig, collectionElement });
	if (!stillLatest() || !html || typeof html !== 'string') return;

	const div = document.createElement('div');
	div.innerHTML = html;

	// The response is the whole collection element (plus its styles); the first match is the collection.
	const newCollectionElement = div.querySelector(`[${DATA_ATTRIBUTE_FOR_ELEMENT_ID}="${collectionId}"]`);
	if (!newCollectionElement) return;

	getHTMLElementByID(collectionId, false)?.replaceWith(newCollectionElement);
	maybeInitiateCollectionPagination(collectionId);
	initPreviewScripts(newCollectionElement, window);
};

/**
 * Request params of a filter's option list.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} list
 */
const getRenderParams = (wrapper, list) => ({
	type: list.getAttribute('kirki-ecom-items'),
	key: wrapper.dataset.filterKey,
	assetId: list.dataset.assetId,
	assetVariantId: list.dataset.assetVariantId,
	selected: getWrapperSelection(wrapper),
	settings: {
		accordion: wrapper.dataset.accordion !== 'false',
		limit: wrapper.dataset.limit,
		limitEnabled: true,
		overflow: wrapper.dataset.overflow,
	},
});

/**
 * Shows the load more button when the option list has another page and overflow is load_more.
 *
 * @param {HTMLElement} wrapper
 */
const syncLoadMore = (wrapper) => {
	const button = wrapper.querySelector(LOAD_MORE_SELECTOR);
	const list = getOptionList(wrapper);
	if (!button || !list) return;

	const show = wrapper.dataset.overflow === 'load_more' && list.dataset.hasMore === 'true';
	button.style.display = show ? '' : 'none';
};

// Collapsed options per filter key, kept across re-renders.
const collapsed = {};

/**
 * @param {HTMLElement} item A kirki-ecom-item.
 * @returns {string} The option id: the value of the item's own input.
 */
const getItemValue = (item) => item.querySelector(INPUT_SELECTOR)?.value || '';

/**
 * Shows or hides the sub options of an item.
 *
 * @param {HTMLElement} item
 * @param {boolean} open
 */
const setItemOpen = (item, open) => {
	const children = item.querySelector(CHILDREN_SELECTOR);
	const toggle = item.querySelector(TOGGLE_SELECTOR);
	if (!children) return;

	children.style.display = open ? '' : 'none';
	toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
};

/**
 * Re-collapses the options the user closed, after the list was re-rendered or extended.
 *
 * @param {HTMLElement} wrapper
 */
const restoreCollapsed = (wrapper) => {
	const closed = collapsed[wrapper.dataset.filterKey];
	if (!closed?.size) return;

	wrapper.querySelectorAll('[kirki-ecom-item]').forEach((item) => {
		if (closed.has(getItemValue(item))) setItemOpen(item, false);
	});
};

/**
 * Re-renders the pages of options already shown, so states match the picked values.
 *
 * @param {HTMLElement} wrapper
 */
const rerenderOptions = async (wrapper) => {
	const list = getOptionList(wrapper);
	if (!list?.dataset.assetId) return;

	const stillLatest = isLatest(`filter:${wrapper.dataset.filterKey}`);
	const params = getRenderParams(wrapper, list);
	const pages = Number(list.dataset.page) || 1;

	const results = await Promise.all(
		Array.from({ length: pages }, (_, index) => renderFilterOptions({ ...params, page: index + 1 })),
	);
	if (!stillLatest()) return;

	list.innerHTML = results.map((result) => result.html).join('');
	list.dataset.hasMore = results[results.length - 1].hasMore ? 'true' : 'false';
	restoreCollapsed(wrapper);
	syncLoadMore(wrapper);
};

/**
 * Appends the next page of options.
 *
 * @param {HTMLElement} wrapper
 */
const loadNextPage = async (wrapper) => {
	const list = getOptionList(wrapper);
	if (!list || list.dataset.hasMore !== 'true' || list.dataset.loading === 'true') return;

	list.dataset.loading = 'true';
	const page = (Number(list.dataset.page) || 1) + 1;

	try {
		const result = await renderFilterOptions({ ...getRenderParams(wrapper, list), page });
		list.insertAdjacentHTML('beforeend', result.html);
		list.dataset.page = String(page);
		list.dataset.hasMore = result.hasMore ? 'true' : 'false';
		restoreCollapsed(wrapper);
		syncLoadMore(wrapper);
		observeLastOption(wrapper);
	} finally {
		list.dataset.loading = 'false';
	}
};

const scrollObserver =
	'IntersectionObserver' in window
		? new IntersectionObserver((entries) => {
				entries.forEach((entry) => {
					if (!entry.isIntersecting) return;
					scrollObserver.unobserve(entry.target);
					const wrapper = entry.target.closest(WRAPPER_SELECTOR);
					if (wrapper) loadNextPage(wrapper);
				});
		  })
		: null;

/**
 * Infinite scroll: loads the next page when the last option scrolls into view.
 *
 * @param {HTMLElement} wrapper
 */
const observeLastOption = (wrapper) => {
	const list = getOptionList(wrapper);
	if (!scrollObserver || wrapper.dataset.overflow !== 'infinite_scroll' || list?.dataset.hasMore !== 'true') return;

	if (list.lastElementChild) scrollObserver.observe(list.lastElementChild);
};

/**
 * Applies the filters of a changed wrapper: URL, its product collections and its own options.
 *
 * @param {HTMLElement} wrapper
 * @param {boolean} rerender Re-render the wrapper's options (not needed for the price slider).
 */
const applyFilters = (wrapper, rerender = true) => {
	updateUrl();

	getTargetCollections(wrapper).forEach((collectionId) => {
		const config = getCollections()[collectionId];
		if (!config) return;

		config.externalFilters = getCollectionFilters(collectionId);
		reloadCollection(collectionId);
	});

	if (rerender) rerenderOptions(wrapper);
};

/**
 * @param {HTMLElement} slider
 * @returns {number[]} [min, max], in order.
 */
const getPriceValues = (slider) => {
	const values = [...slider.querySelectorAll('input[data-price-handle]')].map((input) => Number(input.value));
	return [Math.min(...values), Math.max(...values)];
};

/**
 * Writes the slider values into the wrapper's price-min / price-max metas.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} slider
 */
const updatePriceLabels = (wrapper, slider) => {
	const [min, max] = getPriceValues(slider);

	[
		['price-min', min],
		['price-max', max],
	].forEach(([type, value]) => {
		const meta = wrapper.querySelector(`[kirki-ecom-meta="${type}"]`);
		if (meta) {
			meta.textContent = (meta.dataset.currencyFormat || '%s').replace('%s', value);
		}
	});
};

const priceTimers = new WeakMap();

const handleChange = (event) => {
	const input = event.target;
	const wrapper = input?.closest?.(WRAPPER_SELECTOR);
	if (!wrapper) return;

	if (input.matches(INPUT_SELECTOR)) {
		applyFilters(wrapper);
		return;
	}

	if (input.matches(`${PRICE_SELECTOR} input`)) {
		clearTimeout(priceTimers.get(wrapper));
		priceTimers.set(
			wrapper,
			setTimeout(() => applyFilters(wrapper, false), PRICE_DELAY),
		);
	}
};

const handleInput = (event) => {
	const slider = event.target?.closest?.(PRICE_SELECTOR);
	const wrapper = slider?.closest(WRAPPER_SELECTOR);
	if (wrapper) updatePriceLabels(wrapper, slider);
};

const handleClick = (event) => {
	const wrapper = event.target?.closest?.(WRAPPER_SELECTOR);
	if (!wrapper) return;

	if (event.target.closest(LOAD_MORE_SELECTOR)) {
		event.preventDefault();
		loadNextPage(wrapper);
		return;
	}

	const toggle = event.target.closest(TOGGLE_SELECTOR);
	if (toggle) {
		// The toggle may sit inside the option's label; do not tick the checkbox.
		event.preventDefault();

		const item = toggle.closest('[kirki-ecom-item]');
		const children = item?.querySelector(CHILDREN_SELECTOR);
		if (!item || !children) return;

		const open = children.style.display === 'none';
		setItemOpen(item, open);

		const key = wrapper.dataset.filterKey;
		collapsed[key] = collapsed[key] || new Set();
		collapsed[key][open ? 'delete' : 'add'](getItemValue(item));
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
	});

	// Delegated, so re-rendered and later-loaded options work too.
	document.addEventListener('change', handleChange);
	document.addEventListener('input', handleInput);
	document.addEventListener('click', handleClick);
};

try {
	init();
} catch (error) {
	console.error(error);
}
