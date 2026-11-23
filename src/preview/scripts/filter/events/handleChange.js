/** A picked option applies at once; a moved price slider applies after a short pause. */
import { INPUT_SELECTOR, PRICE_DELAY, PRICE_SELECTOR, WRAPPER_SELECTOR } from '../constants';
import { applyFilters } from '../applyFilters';
import { closeDropdown } from '../dropdown';

const priceTimers = new WeakMap();

/** @param {Event} event */
export const handleChange = (event) => {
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
