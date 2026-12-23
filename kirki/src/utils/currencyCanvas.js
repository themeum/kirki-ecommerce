import { apiRoute } from './apiRoute';

const { useState, useEffect } = window.kirki.hooks;

const emptySettings = { currencies: [], currencyCode: '', currencyPosition: 'before' };
let currencyRequest = null;

/** Load the currency data once per editor, shared by all currency components. */
const loadCurrencies = () => {
	if (!currencyRequest) {
		currencyRequest = fetch(apiRoute('builder-currencies').url)
			.then((response) => {
				if (!response.ok) throw new Error(`Currency request failed: ${response.status}`);
				return response.json();
			});
		currencyRequest.catch(() => {
			currencyRequest = null;
		});
	}
	return currencyRequest;
};

export const useCurrencyCanvas = (enabled) => {
	const [settings, setSettings] = useState(emptySettings);

	useEffect(() => {
		if (!enabled) return;
		let active = true;
		loadCurrencies()
			.then((data) => active && setSettings(data))
			.catch(() => {});
		return () => {
			active = false;
		};
	}, [enabled]);

	const { currencies, currencyCode, currencyPosition } = settings;
	const currentCurrency = currencies.find(({ code }) => code.toUpperCase() === currencyCode.toUpperCase()) ?? currencies[0];
	return { currencies, currentCurrency, currencyPosition };
};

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
