import React from 'react';
import { useCurrencyCanvas } from '../../utils/currencyCanvas';
import CustomSettings from './CustomSettings';
import { getVariantSettings, removeHyphenAndCapitalize } from '../utils';
import { EcommerceIcon } from '../../EcommerceIcons/EcommerceIcon';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { getActionState } from '../EcomAction/actionStates';

const { kirki } = window;

const EcomItem = ({ elementId, className, elementRef, renderChildren, otherProps }) => {
	const element = kirki.getCanvasElement(elementId);
	const { currentCurrency } = useCurrencyCanvas(element?.properties?.type === 'currency-option');
	if (
		['variant-color', 'variant-list'].includes(element?.properties?.type) &&
		element?.properties?.settings?.state === 'disabled' &&
		getVariantSettings(element).hideUnavailable
	) {
		return null;
	}
	// A state of an Apply button's content shows only in the state its settings pick (FilterApplySettings).
	if (element?.properties?.type === 'filter-apply-state') {
		const parentState = kirki.getCanvasElement(element.parentId)?.properties?.settings?.state || 'default';
		if ((element.properties.state || 'default') !== parentState) return null;
	}
	// A state of a form field shows only in the state the State setting previews (the input's State setting).
	if (element?.properties?.type === 'field-state') {
		if ((element.properties.state || 'default') !== (element.properties.settings?.preview || 'default')) return null;
	}
	// A state of a stateful action (actionStates.js) shows only in the state its settings pick.
	if (element?.properties?.type === 'action-state') {
		if (element.properties.state !== getActionState(kirki.getCanvasElement(element.parentId))) return null;
	}
	const Tag = element?.properties?.tag || 'div';
	const attributes = kirki.getAllAttributes(element);
	const currency = otherProps?.currency;
	if (element?.properties?.type === 'currency-option' && currency) {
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
