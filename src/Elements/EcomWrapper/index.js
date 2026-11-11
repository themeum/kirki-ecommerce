import React from 'react';
import CustomSettings from './CustomSettings';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;

const EcomWrapper = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const Tag = element?.properties?.tag || 'div';

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{renderChildren?.()}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = type;

	switch (type) {
		case 'floating-cart':
			elementName = 'Floating cart';
			break;

		case 'mini-cart-overlay':
			elementName = 'Mini cart';
			break;

		case 'cart-success-toast':
			elementName = 'Toast (Cart success)';
			break;

		case 'cart-success-banner':
			elementName = 'Banner (Cart success)';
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
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'div', assetId: 'mini-cart-overlay', type: 'mini-cart-overlay' },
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
