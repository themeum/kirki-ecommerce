/** While the price slider moves, its labels and fill follow. */
import { PRICE_SELECTOR, WRAPPER_SELECTOR } from '../constants';
import { updatePriceLabels } from '../price';

/** @param {Event} event */
export const handleInput = (event) => {
	const slider = event.target?.closest?.(PRICE_SELECTOR);
	const wrapper = slider?.closest(WRAPPER_SELECTOR);
	if (wrapper) updatePriceLabels(wrapper, slider);
};
