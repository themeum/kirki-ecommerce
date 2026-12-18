// Currency dropdown (CurrencyDropdownWrapper renders the store's currencies and marks the visitor's):
// picking a currency sets the cookie the kirki-ecommerce plugin converts prices by and reloads the
// page, as its [kecom_currency_switcher] shortcode does.

import { URL_PARAM } from '../filter/constants';

// Kirki\Ecommerce\App\Constants\CookieNames::CURRENCY
const COOKIE = 'kecom_currency';
const MAX_AGE = 30 * 24 * 60 * 60;
const DROPDOWN_SELECTOR = 'details[data-currency-dropdown]';

document.addEventListener('click', (event) => {
	if (!(event.target instanceof Element)) return;

	document.querySelectorAll(`${DROPDOWN_SELECTOR}[open]`).forEach((dropdown) => {
		if (!dropdown.contains(event.target)) dropdown.removeAttribute('open');
	});

	const option = event.target.closest(`${DROPDOWN_SELECTOR} [data-currency-option]`);
	if (!option) return;

	const code = encodeURIComponent(option.dataset.currencyOption);
	document.cookie = `${COOKIE}=${code};path=/;max-age=${MAX_AGE};SameSite=Lax`;
	// The URL stores the range as numbers in the previous currency. Clear it so the
	// reload doesn't interpret those numbers in the new currency. 
	const url = new URL(window.location.href);
	const priceFilter = `${URL_PARAM}[price]`;
	if (option.getAttribute('aria-pressed') !== 'true' && url.searchParams.has(priceFilter)) {
		url.searchParams.delete(priceFilter);
		url.searchParams.delete('page');
		window.history.replaceState(window.history.state, '', url);
	}
	window.location.reload();
});

document.addEventListener('keydown', (event) => {
	if (event.key !== 'Escape') return;

	document.querySelectorAll(`${DROPDOWN_SELECTOR}[open]`).forEach((dropdown) => {
		const focusedElement = document.activeElement;
		if (focusedElement instanceof HTMLElement && dropdown.contains(focusedElement)) {
			focusedElement.blur();
		}
		dropdown.removeAttribute('open');
	});
});
