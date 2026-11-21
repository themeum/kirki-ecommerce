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
 * The price filter has one option: its item asset holds the track <div kirki-ecom-action="price-range">
 * with a fill, two handles and two invisible range inputs (price-min / price-max), and the
 * price-min / price-max metas. All of it is styled in the asset; the fill and handles follow
 * --kirki-price-from / --kirki-price-to on the track. Dragging the track moves the nearest input,
 * the keyboard moves the focused one natively.
 *
 * When an option changes, the picked values of every filter linked to the same product
 * collection go to the URL (?filter[category]=1,2&filter[price]=10-50) and that product
 * collection is re-rendered. The changed filter's options are re-rendered too
 * (POST /filters/render-batch), so each option shows its checked / default / disabled state.
 */

const WRAPPER_SELECTOR = '[kirki-ecom-wrapper][data-filter-key]';
const INPUT_SELECTOR = 'input[kirki-ecom-action="filter"]';
const PRICE_SELECTOR = '[kirki-ecom-action="price-range"]';
const LOAD_MORE_SELECTOR = '[kirki-ecom-action="filter-load-more"]';
const TOGGLE_SELECTOR = '[data-filter-toggle]';
const COLLAPSE_SELECTOR = '[data-filter-collapse]';
const DROPDOWN_SELECTOR = '[data-filter-dropdown]';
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
	if (!button || !list || wrapper.hasAttribute('data-collapsed')) return;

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
 */
const applyFilters = (wrapper) => {
	updateUrl();

	getTargetCollections(wrapper).forEach((collectionId) => {
		const config = getCollections()[collectionId];
		if (!config) return;

		config.externalFilters = getCollectionFilters(collectionId);
		reloadCollection(collectionId);
	});

	rerenderOptions(wrapper);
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
 * Writes the slider values into the wrapper's price-min / price-max metas and moves the
 * filled part of the track (--kirki-price-from / --kirki-price-to, see PriceRangeAction.php).
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} slider
 */
const updatePriceLabels = (wrapper, slider) => {
	const [min, max] = getPriceValues(slider);
	const input = slider.querySelector('input[data-price-handle]');
	const start = Number(input.min);
	const span = Math.max(1, Number(input.max) - start);

	slider.style.setProperty('--kirki-price-from', (min - start) / span);
	slider.style.setProperty('--kirki-price-to', (max - start) / span);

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

/**
 * A wrapper with a [data-filter-dropdown] button (the sort dropdown) shows its option list as a
 * popover. The list is hidden in the design (display:none) and shown while data-open is set.
 *
 * @param {HTMLElement} wrapper
 * @param {boolean} open
 */
const setDropdownOpen = (wrapper, open) => {
	const list = getOptionList(wrapper);
	if (!list) return;

	list.style.display = open ? 'flex' : '';
	wrapper.toggleAttribute('data-open', open);
	wrapper.querySelector(DROPDOWN_SELECTOR)?.setAttribute('aria-expanded', open ? 'true' : 'false');
};

/**
 * After a pick in a dropdown, its [kirki-ecom-meta="sort-label"] shows the picked option's title
 * and the dropdown closes.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLInputElement} input The picked option.
 */
const closeDropdown = (wrapper, input) => {
	if (!wrapper.querySelector(DROPDOWN_SELECTOR)) return;

	const title = input.closest('[kirki-ecom-item]')?.querySelector('[kirki-ecom-meta="filter-title"]')?.textContent;
	const label = wrapper.querySelector('[kirki-ecom-meta="sort-label"]');
	if (label && title) label.textContent = title;

	setDropdownOpen(wrapper, false);
};

/** Closes open dropdowns when the click is outside them. */
const handleOutsideClick = (event) => {
	document.querySelectorAll(`${WRAPPER_SELECTOR}[data-open]`).forEach((wrapper) => {
		if (!wrapper.contains(event.target)) setDropdownOpen(wrapper, false);
	});
};

/**
 * Folds a filter: everything but its [data-filter-collapse] heading hides, and the heading's
 * icon turns to point right.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} heading
 */
const toggleCollapsed = (wrapper, heading) => {
	const collapse = !wrapper.hasAttribute('data-collapsed');
	wrapper.toggleAttribute('data-collapsed', collapse);
	heading.setAttribute('aria-expanded', collapse ? 'false' : 'true');

	const icon = heading.querySelector('svg');
	if (icon) icon.style.transform = collapse ? 'rotate(-90deg)' : '';

	[...wrapper.children].forEach((child) => {
		if (child !== heading) child.style.display = collapse ? 'none' : '';
	});
	if (!collapse) syncLoadMore(wrapper);
};

const priceTimers = new WeakMap();

const handleChange = (event) => {
	const input = event.target;
	const wrapper = input?.closest?.(WRAPPER_SELECTOR);
	if (!wrapper) return;

	if (input.matches(INPUT_SELECTOR)) {
		applyFilters(wrapper);
		closeDropdown(wrapper, input);
		return;
	}

	if (input.matches(`${PRICE_SELECTOR} input`)) {
		clearTimeout(priceTimers.get(wrapper));
		priceTimers.set(
			wrapper,
			setTimeout(() => applyFilters(wrapper), PRICE_DELAY),
		);
	}
};

const handleInput = (event) => {
	const slider = event.target?.closest?.(PRICE_SELECTOR);
	const wrapper = slider?.closest(WRAPPER_SELECTOR);
	if (wrapper) updatePriceLabels(wrapper, slider);
};

/**
 * Drags the price handle nearest to the pointer. The inputs ignore the pointer (asset style),
 * so the track takes it and sets the input's value, firing the same input / change events
 * the keyboard does.
 *
 * @param {PointerEvent} event
 */
const handlePointerDown = (event) => {
	const slider = event.target?.closest?.(PRICE_SELECTOR);
	if (!slider || event.button > 0) return;

	const inputs = [...slider.querySelectorAll('input[data-price-handle]')].sort((a, b) => a.value - b.value);
	if (!inputs.length) return;

	const start = Number(inputs[0].min);
	const span = Number(inputs[0].max) - start;
	const valueAt = (clientX) => {
		const rect = slider.getBoundingClientRect();
		const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
		return Math.round(start + ratio * span);
	};

	// The lower input when the pointer is left of both, the upper when right of both, else the nearest.
	const value = valueAt(event.clientX);
	const lower = inputs[0];
	const upper = inputs[inputs.length - 1];
	let input = Math.abs(value - lower.value) <= Math.abs(value - upper.value) ? lower : upper;
	if (value < Number(lower.value)) input = lower;
	if (value > Number(upper.value)) input = upper;

	const moveTo = (clientX) => {
		input.value = valueAt(clientX);
		input.dispatchEvent(new Event('input', { bubbles: true }));
	};
	const onMove = (moveEvent) => moveTo(moveEvent.clientX);
	const onEnd = () => {
		slider.removeEventListener('pointermove', onMove);
		slider.removeEventListener('pointerup', onEnd);
		slider.removeEventListener('pointercancel', onEnd);
		input.dispatchEvent(new Event('change', { bubbles: true }));
	};

	event.preventDefault();
	input.focus();
	// Hides the slider's focus ring (asset style :focus-within:not([data-pointer-focus])) while the
	// pointer drives it; set after focus(), whose focusout would clear it. Keyboard use clears it.
	slider.setAttribute('data-pointer-focus', '');
	slider.setPointerCapture(event.pointerId);
	slider.addEventListener('pointermove', onMove);
	slider.addEventListener('pointerup', onEnd);
	slider.addEventListener('pointercancel', onEnd);
	moveTo(event.clientX);
};

const handleClick = (event) => {
	const wrapper = event.target?.closest?.(WRAPPER_SELECTOR);
	if (!wrapper) return;

	const heading = event.target.closest(COLLAPSE_SELECTOR);
	if (heading && heading.closest(WRAPPER_SELECTOR) === wrapper) {
		toggleCollapsed(wrapper, heading);
		return;
	}

	if (event.target.closest(DROPDOWN_SELECTOR)) {
		setDropdownOpen(wrapper, !wrapper.hasAttribute('data-open'));
		return;
	}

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

/** Enter / Space on a filter heading or dropdown button acts as a click (they are divs). */
/** Keyboard use or focus leaving a slider shows its focus ring again (see handlePointerDown). */
const clearPointerFocus = (event) => {
	event.target?.closest?.(PRICE_SELECTOR)?.removeAttribute('data-pointer-focus');
};

const handleKeydown = (event) => {
	clearPointerFocus(event);
	if (event.key !== 'Enter' && event.key !== ' ') return;

	const control = event.target?.closest?.(`${COLLAPSE_SELECTOR}, ${DROPDOWN_SELECTOR}`);
	if (!control || control !== event.target) return;

	event.preventDefault();
	control.click();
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
	document.addEventListener('click', handleOutsideClick);
	document.addEventListener('keydown', handleKeydown);
	document.addEventListener('pointerdown', handlePointerDown);
	document.addEventListener('focusout', clearPointerFocus);
};

try {
	init();
} catch (error) {
	console.error(error);
}
