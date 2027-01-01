/**
 * Options with sub options (subcategories): their [data-filter-toggle] shows or hides the
 * sub options. Closed options are remembered per filter key across re-renders.
 */
import { CHILDREN_SELECTOR, INPUT_SELECTOR, TOGGLE_SELECTOR } from './constants';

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
 * Opens or closes the sub options of the toggle's option, and remembers it.
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} toggle
 */
export const toggleItem = (wrapper, toggle) => {
	const item = toggle.closest('[kirki-ecom-item]');
	const children = item?.querySelector(CHILDREN_SELECTOR);
	if (!item || !children) return;

	const open = children.style.display === 'none';
	setItemOpen(item, open);

	const key = wrapper.dataset.filterKey;
	collapsed[key] = collapsed[key] || new Set();
	collapsed[key][open ? 'delete' : 'add'](getItemValue(item));
};

/**
 * Re-collapses the options the user closed, after the list was re-rendered or extended.
 *
 * @param {HTMLElement} wrapper
 */
export const restoreCollapsed = (wrapper) => {
	const closed = collapsed[wrapper.dataset.filterKey];
	if (!closed?.size) return;

	wrapper.querySelectorAll('[kirki-ecom-item]').forEach((item) => {
		if (closed.has(getItemValue(item))) setItemOpen(item, false);
	});
};
