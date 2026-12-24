import React from 'react';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { EcommerceIcon } from '../../EcommerceIcons/EcommerceIcon';
import { useCurrencyCanvas } from '../../utils/currencyCanvas';
import { getRatingSettings, removeHyphenAndCapitalize } from '../utils';
import CustomSettings from './CustomSettings';

const { kirki } = window;

const shouldReversePriceChildren = (children, currencyPosition) => {
	if (children?.length !== 2) return false;

	const [first, second] = children.map((id) => kirki.getCanvasElement(id)?.properties?.type);
	const symbolAfter = currencyPosition === 'after';

	return symbolAfter ? first === 'currency-symbol' : second === 'currency-symbol';
};

const EcomWrapper = ({ elementId, className, elementRef, renderChildren, otherProps }) => {
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const isCurrencyDropdown = type === 'currency-dropdown';
	const { currentCurrency, currencyPosition } = useCurrencyCanvas(isCurrencyDropdown || type === 'price-with-currency');
	const Tag = isCurrencyDropdown ? 'div' : element?.properties?.tag || 'div';
	const childSettings = isCurrencyDropdown ? { otherProps: { ...otherProps, currency: currentCurrency } } : undefined;
	const attributes = kirki.getAllAttributes(element);
	// Match the storefront visually while keeping the saved block order.
	if (type === 'price-with-currency' && shouldReversePriceChildren(element.children, currencyPosition)) {
		attributes.style = { ...attributes.style, flexDirection: 'row-reverse' };
	}
	if (type === 'rating-count' && getRatingSettings(element).ratingCount === false) {
		return null;
	}
	// Stars turned off: the stars sit in an instance's server-rendered preview, so CSS hides them
	const hideStars = type === 'rating' && element?.properties?.settings?.stars === false;
	if (hideStars) {
		attributes['data-ecom-stars'] = 'false';
	}

	return (
		<Tag {...attributes} className={className} ref={elementRef}>
			{hideStars && <style>{`[data-ecom-stars='false'] [kirki-ecom-items='rating-star-group']{display:none}`}</style>}
			{renderChildren?.(childSettings)}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);

	switch (type) {
		case 'mini-cart-overlay':
			elementName = 'Mini cart';
			break;

		case 'cart-success-toast':
			elementName = 'Toast (Cart success)';
			break;

		case 'cart-success-banner':
			elementName = 'Banner (Cart success)';
			break;

		case 'cart-fail-toast':
			elementName = 'Banner (Cart failed)';
			break;

		case 'cart-fail-banner':
			elementName = 'Banner (Cart failed)';
			break;

		case 'quick-view-side-panel':
		case 'quick-view-popup':
		case 'quick-view-bottom-drawer':
		case 'quick-view-card-overlay':
			elementName = 'Quick view panel';
			break;

		case 'wishlist-success-banner':
			elementName = 'Banner (Wishlist success)';
			break;

		case 'wishlist-success-toast':
			elementName = 'Toast (Wishlist success)';
			break;

		case 'mini-wishlist':
			elementName = 'Mini Wishlist';
			break;

		case 'wishlist-fail-toast':
			elementName = 'Toast (Wishlist failed)';
			break;

		case 'wishlist-fail-banner':
			elementName = 'Banner (Wishlist failed)';
			break;

		case 'login-prompt-overlay':
			elementName = 'Login prompt';
			break;

		case 'review-form-popup':
			elementName = 'Review form';
			break;

		case 'customer-contact-info':
			elementName = 'Customer contact';
			break;

		case 'quantity-stepper':
			elementName = 'Quantity stepper';
			break;

		case 'cart-wrapper':
			elementName = 'Cart items';
			break;

		case 'related-products':
			elementName = 'Related products';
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
		case 'cart-wrapper':
		case 'customer-contact-info':
		case 'related-products':
			elementIcon = <EcommerceIcon />;
			break;

		default:
			break;
	}

	return elementIcon;
};

export default {
	name: 'kirki-ecom-wrapper',
	title: 'Ecommerce wrapper',
	getIcon: getIcon,
	getTitle: getTitle,
	description: 'Ecommerce component wrapper',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'div', assetId: 'cart-wrapper', type: 'cart-wrapper' },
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
	Component: EcomWrapper,
	CustomSettings,
};
