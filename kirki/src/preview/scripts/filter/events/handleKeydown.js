/** Enter / Space on non-native filter controls acts as a click. */
import { COLLAPSE_SELECTOR, DRAWER_CLOSE_SELECTOR, DROPDOWN_SELECTOR } from '../constants';
import { clearPointerFocus } from '../price';

/** @param {KeyboardEvent} event */
export const handleKeydown = (event) => {
	clearPointerFocus(event);
	if (event.key !== 'Enter' && event.key !== ' ') return;

	const control = event.target?.closest?.(`${COLLAPSE_SELECTOR}, ${DROPDOWN_SELECTOR}, ${DRAWER_CLOSE_SELECTOR}`);
	if (!control || control !== event.target) return;

	event.preventDefault();
	control.click();
};
