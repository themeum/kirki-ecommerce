/**
 * Product search boxes (kirki/core/Renderers/Actions/ProductSearchAction.php), like the search of the
 * plugin's shop page: Enter searches, the X button clears, Escape leaves the input.
 *
 * A search sets ?q=, one value for the whole page: Kirki sends it with every collection render and page of every
 * collection. So a search re-renders every product collection of the page, then the chips and counts, which read
 * ?q= too, and every search box shows the same text. Product sliders are left alone: they have no empty state, so
 * a search without results would blank them. Imported once from filter.js.
 */
import { isSlider } from '../../kirki';
import { getCollections, getProductCollections, reloadCollection } from './collections';
import { refreshSummaries } from './summary';
import { SEARCH_CLEAR_SELECTOR, SEARCH_INPUT_SELECTOR, SEARCH_PARAM, SEARCH_SELECTOR } from './constants';

const getSearchedCollections = () => getProductCollections().filter((collectionId) => !isSlider(collectionId));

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
 * Searches every product collection of the page for the text.
 *
 * @param {string} text
 */
const applySearch = (text) => {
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

	getSearchedCollections().forEach((collectionId) => reloadCollection(collectionId));
	refreshSummaries();
};

document.addEventListener('keydown', (event) => {
	const input = event.target?.closest?.(SEARCH_INPUT_SELECTOR);
	const box = input?.closest(SEARCH_SELECTOR);
	if (!box) return;

	if (event.key === 'Enter') {
		event.preventDefault();
		applySearch(input.value);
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
	applySearch('');
	box.querySelector(SEARCH_INPUT_SELECTOR)?.focus();
});

/**
 * On a page opened with ?q=, Kirki renders a collection with the search only when a search box links it
 * (isSearchableCollection). Every other product collection of the page is searched here, as its next page or
 * filter change sends ?q= too.
 */
export const initSearch = () => {
	if (!getSearch()) return;

	getSearchedCollections().forEach((collectionId) => {
		if (!getCollections()[collectionId]?.isSearchableCollection) reloadCollection(collectionId);
	});
};
