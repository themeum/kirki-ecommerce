/**
 * Star rating input (core/Renderers/Input/RatingInput.php): a click or the arrow keys pick a value. The
 * picked value goes in the hidden input; data-rating-active marks the stars up to it, and the
 * rating-label meta of the same field shows its word (data-rating-labels).
 */
const STAR_SELECTOR = '[data-rating-value]';
const INPUT_SELECTOR = '[kirki-ecom-input="rating"]';

export const setRating = (input, value, focus = false, notify = true) => {
	const field = input.dataset.field;
	const hidden = input.querySelector(`input[type="hidden"][name="${field}"]`);
	if (hidden) hidden.value = value ? String(value) : '';

	input.querySelectorAll(STAR_SELECTOR).forEach((star) => {
		const starValue = Number(star.dataset.ratingValue);
		const checked = starValue === value;
		star.setAttribute('aria-checked', checked ? 'true' : 'false');
		star.setAttribute('tabindex', checked || (!value && starValue === 1) ? '0' : '-1');
		if (starValue <= value) {
			star.setAttribute('data-rating-active', 'true');
		} else {
			star.removeAttribute('data-rating-active');
		}
		if (checked && focus) star.focus();
	});

	const labels = JSON.parse(input.dataset.ratingLabels || '{}');
	input
		.closest('form')
		?.querySelectorAll(`[kirki-ecom-meta="rating-label"][data-field="${field}"]`)
		.forEach((meta) => {
			meta.textContent = labels[value] || '';
		});
	if (notify) input.dispatchEvent(new Event('input', { bubbles: true }));
};

document.addEventListener('click', (event) => {
	const star = event.target.closest?.(STAR_SELECTOR);
	const input = star?.closest(INPUT_SELECTOR);
	if (input) setRating(input, Number(star.dataset.ratingValue), true);
});

document.addEventListener('keydown', (event) => {
	const star = event.target.closest?.(STAR_SELECTOR);
	const input = star?.closest(INPUT_SELECTOR);
	if (!input) return;
	const current = Number(input.querySelector('input[type="hidden"]')?.value || 0);
	const keys = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 };
	if (keys[event.key]) {
		event.preventDefault();
		setRating(input, Math.min(5, Math.max(1, current + keys[event.key])), true);
	} else if (event.key === ' ' || event.key === 'Enter') {
		event.preventDefault();
		setRating(input, Number(star.dataset.ratingValue), true);
	}
});

// form.reset() empties the hidden input; show the saved rating (data-initial-rating, 0 for a new form) on the stars.
document.addEventListener('reset', (event) => {
	event.target.querySelectorAll?.(INPUT_SELECTOR).forEach((input) =>
		setTimeout(() => setRating(input, Number(input.dataset.initialRating) || 0))
	);
});
