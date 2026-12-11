/**
 * Buttons outside the filters' own options: Apply, Clear all and the remove button of a chip. Each works
 * on its scope (panel.js): its filter panel, or outside a panel the whole page.
 */
import { DRAWER_SCOPE_SELECTOR } from './constants';
import { applyFilters, applyValues, changeFilters } from './applyFilters';
import { getProductCollections } from './collections';
import { closeFilterDrawer } from './drawer';
import { getFilters, getFilterValues } from './store';
import { getScope, getScopeWrappers, getWaitingScope } from './panel';
import { getWrapperSelection } from './selection';
import { writeSelection } from './sync';

/**
 * Applies the draft of the button's scope: its panel's filters, or outside a panel every filter.
 *
 * @param {HTMLElement} button
 */
export const applyPanel = (button) => {
	if (button.hasAttribute('disabled')) return;
	const scope = getScope(button);
	const wrappers = getScopeWrappers(scope);
	if (wrappers.length) applyFilters(wrappers);
	if (scope.matches?.(DRAWER_SCOPE_SELECTOR)) closeFilterDrawer(scope);
};

/**
 * Whether a button changes the filters it shows (a panel's, or the page's waiting for Apply), rather
 * than the store: outside a panel, with nothing waiting, it also reaches values of filters not on the page.
 *
 * @param {HTMLElement} button
 */
const changesShownFilters = (button) => getScope(button) !== document || Boolean(getWaitingScope(button));

/**
 * Clears every filter of the button's scope at once, never waiting for Apply (the sort stays).
 *
 * @param {HTMLElement} button
 */
export const clearAll = (button) => {
	const scope = getScope(button);
	if (scope !== document) {
		const wrappers = getScopeWrappers(scope).filter((wrapper) => wrapper.dataset.filterKey !== 'sort');
		wrappers.forEach((wrapper) => writeSelection(wrapper, []));
		if (scope.matches(DRAWER_SCOPE_SELECTOR)) {
			changeFilters(wrappers);
		} else {
			applyFilters(wrappers);
		}
		return;
	}

	applyValues(
		getProductCollections().flatMap((collectionId) =>
			Object.keys(getFilters(collectionId) || {})
				.filter((key) => key !== 'sort')
				.map((key) => ({ collectionId, key, values: [] })),
		),
	);
};

/**
 * Removes the chip's value from the filters of its scope, or with nothing waiting from every product
 * collection.
 *
 * @param {HTMLElement} button
 */
export const removeChip = (button) => {
	const id = button.closest('[data-filter-option-id]')?.dataset.filterOptionId || '';
	const separator = id.indexOf(':');
	if (separator < 0) return;

	const key = id.slice(0, separator);
	const value = id.slice(separator + 1);
	// A key with no filter in the scope (only in the URL) is removed from the store.
	const wrappers = changesShownFilters(button)
		? getScopeWrappers(getScope(button)).filter((wrapper) => wrapper.dataset.filterKey === key)
		: [];
	if (wrappers.length) {
		wrappers.forEach((wrapper) => writeSelection(wrapper, getWrapperSelection(wrapper).filter((v) => v !== value)));
		changeFilters(wrappers);
		return;
	}

	applyValues(
		getProductCollections()
			.filter((collectionId) => getFilterValues(collectionId, key).includes(value))
			.map((collectionId) => ({
				collectionId,
				key,
				values: getFilterValues(collectionId, key).filter((v) => v !== value),
			})),
	);
};
