/**
 * The price slider: the track <div kirki-ecom-action="price-range"> with a fill, two handles and two
 * invisible range inputs (price-min / price-max). All of it is styled in the asset; the fill and
 * handles follow --kirki-price-from / --kirki-price-to on the track. Dragging the track moves the
 * nearest input, the keyboard moves the focused one natively.
 */
import { PRICE_SELECTOR } from './constants';

/**
 * @param {HTMLElement} slider
 * @returns {number[]} [min, max], in order.
 */
export const getPriceValues = (slider) => {
	const values = [...slider.querySelectorAll('input[data-price-handle]')].map((input) => Number(input.value));
	return [Math.min(...values), Math.max(...values)];
};

/**
 * Writes the slider values into the wrapper's price-min / price-max metas and moves the
 * filled part of the track (--kirki-price-from / --kirki-price-to, see PriceRangeAction.php).
 *
 * @param {HTMLElement} wrapper
 * @param {HTMLElement} slider
 */
export const updatePriceLabels = (wrapper, slider) => {
	const [min, max] = getPriceValues(slider);
	const input = slider.querySelector('input[data-price-handle]');
	const start = Number(input.min);
	const span = Math.max(1, Number(input.max) - start);

	slider.style.setProperty('--kirki-price-from', (min - start) / span);
	slider.style.setProperty('--kirki-price-to', (max - start) / span);

	[
		['price-min', min],
		['price-min-amount', min],
		['price-max', max],
		['price-max-amount', max],
	].forEach(([type, value]) => {
		const meta = wrapper.querySelector(`[kirki-ecom-meta="${type}"]`);
		if (meta) {
			meta.textContent = (meta.dataset.currencyFormat || '%s').replace('%s', value);
		}
	});
};

/**
 * Drags the price handle nearest to the pointer. The inputs ignore the pointer (asset style),
 * so the track takes it and sets the input's value, firing the same input / change events
 * the keyboard does.
 *
 * @param {PointerEvent} event
 */
export const startPriceDrag = (event) => {
	const slider = event.target?.closest?.(PRICE_SELECTOR);
	if (!slider || event.button > 0) return;

	const inputs = [...slider.querySelectorAll('input[data-price-handle]')].sort((a, b) => a.value - b.value);
	if (!inputs.length) return;

	const start = Number(inputs[0].min);
	const span = Number(inputs[0].max) - start;
	const valueAt = (clientX) => {
		const rect = slider.getBoundingClientRect();
		const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
		return Math.round(start + ratio * span);
	};

	// The lower input when the pointer is left of both, the upper when right of both, else the nearest.
	const value = valueAt(event.clientX);
	const lower = inputs[0];
	const upper = inputs[inputs.length - 1];
	let input = Math.abs(value - lower.value) <= Math.abs(value - upper.value) ? lower : upper;
	if (value < Number(lower.value)) input = lower;
	if (value > Number(upper.value)) input = upper;

	const moveTo = (clientX) => {
		input.value = valueAt(clientX);
		input.dispatchEvent(new Event('input', { bubbles: true }));
	};
	const onMove = (moveEvent) => moveTo(moveEvent.clientX);
	const onEnd = () => {
		slider.removeEventListener('pointermove', onMove);
		slider.removeEventListener('pointerup', onEnd);
		slider.removeEventListener('pointercancel', onEnd);
		input.dispatchEvent(new Event('change', { bubbles: true }));
	};

	event.preventDefault();
	input.focus();
	// Hides the slider's focus ring (asset style :focus-within:not([data-pointer-focus])) while the
	// pointer drives it; set after focus(), whose focusout would clear it. Keyboard use clears it.
	slider.setAttribute('data-pointer-focus', '');
	slider.setPointerCapture(event.pointerId);
	slider.addEventListener('pointermove', onMove);
	slider.addEventListener('pointerup', onEnd);
	slider.addEventListener('pointercancel', onEnd);
	moveTo(event.clientX);
};

/** Keyboard use or focus leaving a slider shows its focus ring again (see startPriceDrag). */
export const clearPointerFocus = (event) => {
	event.target?.closest?.(PRICE_SELECTOR)?.removeAttribute('data-pointer-focus');
};
