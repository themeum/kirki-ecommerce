import React from 'react';
import CustomSettings from './CustomSettings';
import filterAction from './filter';
import { getCartItemSettings, removeHyphenAndCapitalize } from '../utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { EcommerceIcon } from '../../EcommerceIcons/EcommerceIcon';
import { isArrowHidden } from '../EcomItems/CustomSettings/Gallery/galleryArrows';
import {
	getDrawerViewport,
	isDrawerVisibleOnCanvas,
} from './filterDrawerViewport';
import { mountDrawerCanvasStyles } from './filterDrawerCanvas';

const { kirki } = window;
const { __ } = window.wp.i18n;

// Action types with their own defaults, one file each (properties.type -> definition).
const ACTION_TYPES = {
	[filterAction.type]: filterAction,
};

const EcomAction = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};

	// The gallery's arrows are set to 'none', so the button is not rendered.
	if (isArrowHidden(element)) {
		return null;
	}

	// The cart item's "Remove button" setting is off, so the button is not rendered (as on the frontend).
	if (
		properties.type === 'remove-from-cart' &&
		getCartItemSettings(element).removeButton === false
	) {
		return null;
	}

	const Tag =
		properties.tag || ACTION_TYPES[properties.type]?.properties.tag || 'button';
	const attributes = kirki.getAllAttributes(element);

	if (Tag === 'input') {
		// The filter checkbox, a price slider input (price-min / price-max)
		// or the product search input. A void tag, so no children.
		let inputType = 'checkbox';

		if (properties.type === 'price-min' || properties.type === 'price-max') {
			inputType = 'range';
		}

		if (properties.type === 'product-search-input') {
			inputType = 'search';
		}

		return (
			<input
				{...attributes}
				type={inputType}
				className={className}
				readOnly
				ref={elementRef}
			/>
		);
	}

	const isFilterButton = properties.type === 'filter-button';
	let removeDrawerCanvasStyles;

	const setFilterButtonRef = (node) => {
		if (typeof elementRef === 'function') elementRef(node);
		else if (elementRef) elementRef.current = node;

		removeDrawerCanvasStyles?.();

		if (!node) return;

		removeDrawerCanvasStyles = mountDrawerCanvasStyles(node, element);

		const viewports = kirki.getViewPortList();
		const showOn = getDrawerViewport(properties, viewports);
		const shown = isDrawerVisibleOnCanvas(
			node,
			showOn,
			viewports,
			kirki.getActiveViewportName(),
		);

		node.style.setProperty(
			'display',
			shown ? 'inline-flex' : 'none',
			'important',
		);
	};

	return (
		<Tag
			{...attributes}
			type={Tag === 'button' ? 'button' : undefined}
			disabled={
				isFilterButton && properties.settings?.enabled === false
					? true
					: attributes?.disabled
			}
			className={className}
			ref={isFilterButton ? setFilterButtonRef : elementRef}
		>
			{element?.children?.length ? renderChildren?.() : 'Hello world'}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);

	switch (type) {
		case 'previous-image':
			elementName = 'Previous image';
			break;

		case 'next-image':
			elementName = 'Next image';
			break;

		case 'product-view-toggle':
			elementName = 'Products view toggle';
			break;

		case 'filter-button':
			elementName = __('Drawer settings', 'kirki-ecommerce');
			break;

		case 'submit-review':
			elementName = 'Submit a review';
			break;

		case 'quantity-add':
			elementName = 'Increase quantity';
			break;

		case 'quantity-subtract':
			elementName = 'Decrease quantity';
			break;

		case 'quantity-input':
			elementName = 'Quantity input';
			break;

		case 'product-search':
			elementName = 'Product search';
			break;

		case 'product-search-input':
			elementName = 'Search input';
			break;

		case 'product-search-clear':
			elementName = 'Clear search';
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
		case 'product-view-toggle':
			elementIcon = <EcommerceIcon />;
			break;

		default:
			break;
	}

	return elementIcon;
};

export default {
	name: 'kirki-ecom-action',
	title: 'Ecommerce action',
	getIcon: getIcon,
	getTitle: getTitle,
	description:
		'Ecommerce action element for render library assets from ecommerce library',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'button', type: 'add-to-wishlist' },
	styleVariant: { md: 'width:max-content;height:max-content;' },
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
	Component: EcomAction,
	CustomSettings,
};
