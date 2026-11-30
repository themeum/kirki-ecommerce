const settings = window.wp_kirki_ecommerce;
export const currencies = settings?.currencies ?? [];
export const currentCurrency =
	currencies.find(({ code }) => code.toUpperCase() === settings?.currencyCode?.toUpperCase()) ?? currencies[0];

export const currencyMetaValue = (currency, type) => {
	if (!currency) return undefined;

	switch (type) {
		case 'currency-code':
			return currency.code;
		case 'currency-symbol':
			return currency.symbol;
		case 'currency-name':
			return currency.name;
		case 'currency-flag':
			return currency.flag;
		case 'currency-sublabel':
			return '(' + (currency.code + ' ' + currency.symbol).trim() + ')';
		default:
			return undefined;
	}
};
