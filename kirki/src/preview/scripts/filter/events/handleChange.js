/**
 * A picked option applies at once, a moved price slider after a short pause; in a filter panel
 * waiting for Apply both stay a draft (changeFilters()).
 */
import { DRAWER_SCOPE_SELECTOR, INPUT_SELECTOR, PRICE_DELAY, PRICE_SELECTOR, WRAPPER_SELECTOR } from '../constants';
import { changeFilters } from '../applyFilters';
import { closeDropdown } from '../dropdown';
import { writeSelection } from '../sync';

const priceTimers = new WeakMap();

/** @param {Event} event */
export const handleChange = (event) => {
	const input = event.target;
	const wrapper = input?.closest?.(WRAPPER_SELECTOR);
	if (!wrapper) return;

	if (input.matches(INPUT_SELECTOR)) {
		// Single choice: the new option replaces the picked one. Still a checkbox, so a second click clears it.
		if (wrapper.dataset.single === 'true' && input.checked) writeSelection(wrapper, [input.value]);
		changeFilters([wrapper]);
		closeDropdown(wrapper, input);
		return;
	}

	if (input.matches(`${PRICE_SELECTOR} input`)) {
		clearTimeout(priceTimers.get(wrapper));
		if (wrapper.closest(DRAWER_SCOPE_SELECTOR)?.dataset.filterDrawerScope === 'view-result') {
			changeFilters([wrapper]);
			return;
		}

		priceTimers.set(
			wrapper,
			setTimeout(() => changeFilters([wrapper]), PRICE_DELAY),
		);
	}
};
