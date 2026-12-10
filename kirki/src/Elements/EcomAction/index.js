import React from 'react';
import CustomSettings from './CustomSettings';
import filterAction from './filter';
import { removeHyphenAndCapitalize } from '../utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { EcommerceIcon } from '../../EcommerceIcons/EcommerceIcon';
import { isArrowHidden } from '../EcomItems/CustomSettings/Gallery/galleryArrows';
import { syncSearchLink } from './CustomSettings/ProductSearchSettings';

const { kirki } = window;
const { useEffect } = kirki.hooks;

// Action types with their own defaults, one file each (properties.type -> definition).
const ACTION_TYPES = {
	[filterAction.type]: filterAction,
};

const EcomAction = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};

	const searchCollectionId = properties.collectionFilter?.collectionId;
	useEffect(() => {
		if (properties.type === 'product-search') syncSearchLink(elementId);
	}, [elementId, properties.type, searchCollectionId]);

	// The gallery's arrows are set to 'none', so the button is not rendered
	if (isArrowHidden(element)) {
		return null;
	}

	const Tag = properties.tag || ACTION_TYPES[properties.type]?.properties.tag || 'button';

	if (properties.type === 'product-search-input') {
		return (
			<input
				{...kirki.getAllAttributes(element)}
				type="search"
				className={className}
				readOnly
				ref={elementRef}
			/>
		);
	}

	if (Tag === 'input') {
		// The filter checkbox, or a price slider input (price-min / price-max). A void tag, so no children.
		const isPriceInput = properties.type === 'price-min' || properties.type === 'price-max';
		return (
			<input
				{...kirki.getAllAttributes(element)}
				type={isPriceInput ? 'range' : 'checkbox'}
				className={className}
				readOnly
				ref={elementRef}
			/>
		);
	}

	return (
		<Tag
			{...kirki.getAllAttributes(element)}
			type={Tag === 'button' ? 'button' : undefined}
			className={className}
			ref={elementRef}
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
	description: 'Ecommerce action element for render library assets from ecommerce library',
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
