// Currency dropdown (CurrencyDropdownWrapper renders the store's currencies and marks the visitor's):
// picking a currency sets the cookie the kirki-ecommerce plugin converts prices by and reloads the
// page, as its [kecom_currency_switcher] shortcode does.

// Kirki\Ecommerce\App\Constants\CookieNames::CURRENCY
const COOKIE = 'kecom_currency';
const MAX_AGE = 30 * 24 * 60 * 60;

document.addEventListener('click', (event) => {
	if (!(event.target instanceof Element)) return;
	const option = event.target.closest('details[data-currency-dropdown] [data-currency-option]');
	if (!option) return;

	const code = encodeURIComponent(option.dataset.currencyOption);
	document.cookie = `${COOKIE}=${code};path=/;max-age=${MAX_AGE};SameSite=Lax`;
	window.location.reload();
});
