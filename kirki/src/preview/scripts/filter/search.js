/**
 * Product search boxes (Ecommerce/core/Renderers/Actions/ProductSearchAction.php), like the search of the
 * plugin's shop page: Enter searches, the X button clears, Escape leaves the input.
 *
 * A search sets ?q= (Kirki sends it with every collection render and page) and re-renders the box's product
 * collections (getTargetCollections()), then the chips and counts, which read ?q= too. Every search box of the
 * page shows the same text. Imported once from filter.js.
 */
import { getCollections, getTargetCollections, reloadCollection } from './collections';
import { refreshSummaries } from './summary';
import { SEARCH_CLEAR_SELECTOR, SEARCH_INPUT_SELECTOR, SEARCH_PARAM, SEARCH_SELECTOR } from './constants';

const getSearch = () => new URL(window.location.href).searchParams.get(SEARCH_PARAM) || '';

// The box has its own X button (product-search-clear), so the browser's clear button of type="search" is hidden.
const hideNativeClear = document.createElement('style');
hideNativeClear.textContent = `${SEARCH_INPUT_SELECTOR}::-webkit-search-cancel-button{-webkit-appearance:none;appearance:none;display:none;}`;
document.head.appendChild(hideNativeClear);

/**
 * Shows the X button of a box only while its input has text.
 *
 * @param {HTMLElement} box
 */
const syncClearButton = (box) => {
	const clear = box.querySelector(SEARCH_CLEAR_SELECTOR);
	if (!clear) return;

	if (box.querySelector(SEARCH_INPUT_SELECTOR)?.value) {
		clear.removeAttribute('data-element_hide');
	} else {
		clear.setAttribute('data-element_hide', 'true');
	}
};

/**
 * Searches the box's product collections for the text.
 *
 * @param {HTMLElement} box
 * @param {string} text
 */
const applySearch = (box, text) => {
	const search = text.trim();
	const url = new URL(window.location.href);
	if (search) {
		url.searchParams.set(SEARCH_PARAM, search);
	} else {
		url.searchParams.delete(SEARCH_PARAM);
	}
	// Results change, so the old page number no longer applies.
	url.searchParams.delete('page');
	window.history.replaceState(window.history.state, '', url);

	document.querySelectorAll(SEARCH_SELECTOR).forEach((other) => {
		const input = other.querySelector(SEARCH_INPUT_SELECTOR);
		if (input) input.value = search;
		syncClearButton(other);
	});

	getTargetCollections(box).forEach(reloadCollection);
	refreshSummaries();
};

document.addEventListener('keydown', (event) => {
	const input = event.target?.closest?.(SEARCH_INPUT_SELECTOR);
	const box = input?.closest(SEARCH_SELECTOR);
	if (!box) return;

	if (event.key === 'Enter') {
		event.preventDefault();
		applySearch(box, input.value);
	} else if (event.key === 'Escape') {
		input.blur();
	}
});

document.addEventListener('input', (event) => {
	const box = event.target?.closest?.(SEARCH_INPUT_SELECTOR)?.closest(SEARCH_SELECTOR);
	if (box) syncClearButton(box);
});

document.addEventListener('click', (event) => {
	const box = event.target?.closest?.(SEARCH_CLEAR_SELECTOR)?.closest(SEARCH_SELECTOR);
	if (!box) return;

	event.preventDefault();
	applySearch(box, '');
	box.querySelector(SEARCH_INPUT_SELECTOR)?.focus();
});

/**
 * On a page opened with ?q=, Kirki renders a collection with the search only when a search box links it
 * (isSearchableCollection). The box's other collections are searched here.
 */
export const initSearch = () => {
	if (!getSearch()) return;

	const collectionIds = new Set();
	document.querySelectorAll(SEARCH_SELECTOR).forEach((box) => {
		getTargetCollections(box).forEach((collectionId) => collectionIds.add(collectionId));
	});
	collectionIds.forEach((collectionId) => {
		if (!getCollections()[collectionId]?.isSearchableCollection) reloadCollection(collectionId);
	});
};
