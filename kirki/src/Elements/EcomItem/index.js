import React from 'react';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { EcommerceIcon } from '../../EcommerceIcons/EcommerceIcon';
import { useCurrencyCanvas } from '../../utils/currencyCanvas';
import { getActionState } from '../EcomAction/actionStates';
import { getVariantSettings, removeHyphenAndCapitalize } from '../utils';
import CustomSettings from './CustomSettings';

const { kirki } = window;

const EcomItem = ({ elementId, className, elementRef, renderChildren, otherProps }) => {
	const element = kirki.getCanvasElement(elementId);
	const { type, state, tag, settings } = element?.properties || {};
	const { currentCurrency } = useCurrencyCanvas(type === 'currency-option');
	if (
		['variant-color', 'variant-list'].includes(type) &&
		settings?.state === 'disabled' &&
		getVariantSettings(element).hideUnavailable
	) {
		return null;
	}
	// A state of an Apply button's content shows only in the state its settings pick (FilterApplySettings).
	if (type === 'filter-apply-state') {
		const parentState = kirki.getCanvasElement(element.parentId)?.properties?.settings?.state || 'default';
		if ((state || 'default') !== parentState) return null;
	}
	// A state of a form field shows only in the state the State setting previews (the input's State setting).
	if (element?.properties?.type === 'field-state') {
		if ((element.properties.state || 'default') !== (element.properties.settings?.preview || 'default')) return null;
	}
	// A state of a stateful action (actionStates.js) shows only in the state its settings pick.
	if (type === 'action-state') {
		if (state !== getActionState(kirki.getCanvasElement(element.parentId))) return null;
	}
	const Tag = tag || 'div';
	const attributes = kirki.getAllAttributes(element);
	const currency = otherProps?.currency;
	if (type === 'currency-option' && currency) {
		attributes['data-currency-option'] = currency.code;
		attributes['aria-pressed'] = currency.code === currentCurrency?.code;
	}

	return (
		<Tag {...attributes} className={className} ref={elementRef}>
			{renderChildren?.()}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);
	switch (type) {
		case 'product-image':
			elementName = 'Product image';
			break;

		case 'cart':
			elementName = 'Cart item';
			break;

		case 'review':
			elementName = 'Review item';
			break;

		case 'variant':
			elementName = 'Variant selector';
			break;

		case 'variant-color':
			elementName = 'Color variant item';
			break;

		case 'variant-list':
			elementName = 'Variant item';
			break;

		case 'filter-apply-state':
			elementName = properties.state === 'disabled' ? 'Disabled state' : 'Default state';
			break;

		case 'field-state':
			elementName = `${removeHyphenAndCapitalize(properties.state || 'default')} state`;
			break;

		case 'rating-option':
			elementName = 'Rating breakdown';
			break;

		case 'action-state':
			elementName = `${removeHyphenAndCapitalize(properties.state || 'default')} state`;
			break;

		default:
			break;
	}

	return elementName;
};

const getIcon = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementIcon = <EcomComponentIcon />;
	switch (type) {
		case 'variant-color':
		case 'variant-list':
			elementIcon = <EcommerceIcon />;
			break;

		default:
			break;
	}

	return elementIcon;
};

export default {
	name: 'kirki-ecom-item',
	title: 'Ecommerce item',
	getTitle: getTitle,
	getIcon: getIcon,
	description: 'Ecommerce item container',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'div', type: 'product' },
	styleVariant: { md: 'display:flex;width:stretch;height:max-content;' },
	rightPanel: {
		position: true,
		layout: true,
		sizing: true,
		typography: true,
		style: true,
		transforms: true,
		transitions: true,
	},
	controls: { margin: true, padding: true, height: true, width: true },
	Component: EcomItem,
	CustomSettings,
};
