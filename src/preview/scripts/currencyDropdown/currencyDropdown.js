// Handle selections in any currency dropdown, including ones inserted after page load.
document.addEventListener('click', (event) => {
	if (!(event.target instanceof Element)) return;
	const option = event.target.closest('[data-currency-option]');
	const dropdown = option?.closest('details[data-currency-dropdown]');
	if (!dropdown) return;

	const { currencyFlag, currencyOption, currencySymbol } = option.dataset;
	const labels = { flag: currencyFlag, code: currencyOption, symbol: currencySymbol };

	dropdown.querySelectorAll('[data-currency-label]').forEach((label) => {
		const text = labels[label.dataset.currencyLabel];
		if (text !== undefined) label.textContent = text;
	});
	dropdown.querySelector('[data-currency-option][aria-pressed="true"]')?.setAttribute('aria-pressed', 'false');
	option.setAttribute('aria-pressed', 'true');

	dropdown.open = false;
	dropdown.querySelector('summary')?.focus();
});
