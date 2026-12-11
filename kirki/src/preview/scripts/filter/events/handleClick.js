/**
 * Clicks on a filter panel's Apply or Clear all or a chip's remove button, and inside a
 * filter: fold heading, dropdown button, load more, sub options toggle.
 */
import {
	APPLY_SELECTOR,
	CHIP_REMOVE_SELECTOR,
	CLEAR_SELECTOR,
	COLLAPSE_SELECTOR,
	DROPDOWN_SELECTOR,
	LOAD_MORE_SELECTOR,
	TOGGLE_SELECTOR,
	WRAPPER_SELECTOR,
} from '../constants';
import { toggleCollapsed } from '../collapse';
import { setDropdownOpen } from '../dropdown';
import { loadNextPage } from '../options';
import { toggleItem } from '../accordion';
import { applyPanel, clearAll, removeChip } from '../actions';

const ACTIONS = {
	'filter-apply': applyPanel,
	'filter-clear': clearAll,
	'filter-chip-remove': removeChip,
};
const ACTION_SELECTOR = [APPLY_SELECTOR, CLEAR_SELECTOR, CHIP_REMOVE_SELECTOR].join(',');

/** @param {MouseEvent} event */
export const handleClick = (event) => {
	const action = event.target?.closest?.(ACTION_SELECTOR);
	if (action) {
		event.preventDefault();
		ACTIONS[action.getAttribute('kirki-ecom-action')](action);
		return;
	}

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
		toggleItem(wrapper, toggle);
	}
};
