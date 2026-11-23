/** Enter / Space on a filter heading or dropdown button acts as a click (they are divs). */
import { COLLAPSE_SELECTOR, DROPDOWN_SELECTOR } from '../constants';
import { clearPointerFocus } from '../price';

/** @param {KeyboardEvent} event */
export const handleKeydown = (event) => {
	clearPointerFocus(event);
	if (event.key !== 'Enter' && event.key !== ' ') return;

	const control = event.target?.closest?.(`${COLLAPSE_SELECTOR}, ${DROPDOWN_SELECTOR}`);
	if (!control || control !== event.target) return;

	event.preventDefault();
	control.click();
};
