/**
 * A sort wrapper is a dropdown (scripts/dropdown/dropdown.js). After a pick, its [kirki-ecom-meta="sort-label"]
 * shows the picked option's title and the dropdown closes.
 */
import { ROOT_SELECTOR, setDropdownOpen } from '../dropdown/dropdown';

/**
 * @param {HTMLElement} wrapper
 * @param {HTMLInputElement} input The picked option.
 */
export const closeDropdown = (wrapper, input) => {
	if (!wrapper.matches(ROOT_SELECTOR)) return;

	const title = input.closest('[kirki-ecom-item]')?.querySelector('[kirki-ecom-meta="filter-title"]')?.textContent;
	const label = wrapper.querySelector('[kirki-ecom-meta="sort-label"]');
	if (label && title) label.textContent = title;

	if (wrapper.dataset.dropdown !== 'always') setDropdownOpen(wrapper, false);
};
