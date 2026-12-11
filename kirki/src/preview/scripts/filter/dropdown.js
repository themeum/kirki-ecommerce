/**
 * A wrapper with a [data-filter-dropdown] button (the sort dropdown) shows its option list as a
 * popover. The list is hidden in the design (display:none) and shown while data-open is set.
 */
import { DROPDOWN_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { getOptionList } from './options';

/**
 * @param {HTMLElement} wrapper
 * @param {boolean} open
 */
export const setDropdownOpen = (wrapper, open) => {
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
export const closeDropdown = (wrapper, input) => {
	if (!wrapper.querySelector(DROPDOWN_SELECTOR)) return;

	const title = input.closest('[kirki-ecom-item]')?.querySelector('[kirki-ecom-meta="filter-title"]')?.textContent;
	const label = wrapper.querySelector('[kirki-ecom-meta="sort-label"]');
	if (label && title) label.textContent = title;

	setDropdownOpen(wrapper, false);
};

/** Closes open dropdowns when the click is outside them. */
export const closeDropdownsOutside = (event) => {
	document.querySelectorAll(`${WRAPPER_SELECTOR}[data-open]`).forEach((wrapper) => {
		if (!wrapper.contains(event.target)) setDropdownOpen(wrapper, false);
	});
};
