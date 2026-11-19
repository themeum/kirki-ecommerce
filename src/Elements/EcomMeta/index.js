import React from 'react';
import CustomSettings from './CustomSettings';
import { getVariantSettings, removeHyphenAndCapitalize } from '../utils';
import { isIndicatorHidden } from '../EcomItems/CustomSettings/galleryIndicators';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;

const EcomMeta = (props) => {
	const { elementId, className, elementRef, renderChildren } = props;
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const Tag = properties.tag || 'span';
	const contents = Array.isArray(properties.contents) ? properties.contents : [properties.contents];
	const parent = element?.parentId ? kirki.getCanvasElement(element.parentId) : null;
	const parentSettings = parent?.properties?.settings || {};
	// With properties.dynamicContent (e.g. a filter item's title) the canvas shows the
	// collection item's value; contents stay the fallback, e.g. "No data found".
	const [, , dynamicValue] = kirki.hooks.useDynamicContent(elementId, kirki.getDynamicContentInfo(props));
	const text = dynamicValue || contents.filter((part) => typeof part === 'string').join('');
	if (
		properties.type === 'variant-value' &&
		['variant-color', 'variant-list'].includes(parent?.properties?.type) &&
		!parentSettings.variantName
	) {
		return null;
	}
	if (
		['variant-name', 'variant-selected-value'].includes(properties.type) &&
		getVariantSettings(element).currentVariantLabel === false
	) {
		return null;
	}

	// The gallery's indicator is set to 'none': the whole element goes, as it does on the frontend.
	if (isIndicatorHidden(element)) {
		return null;
	}

	if (Tag === 'img') {
		// e.g. product-image. A void tag, so no children; src and alt come from its attributes.
		return <img {...kirki.getAllAttributes(element)} className={className} ref={elementRef} />;
	}

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{element?.children?.length ? renderChildren?.() : text}
		</Tag>
	);
};

const getTitle = (element) => {
	const { properties } = element;
	const { type } = properties;
	let elementName = removeHyphenAndCapitalize(type);
	switch (type) {
		case 'gallery-main-product-image':
			elementName = 'Main product image';
			break;
		case 'quantity-info':
			elementName = 'Quantity information';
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
	name: 'kirki-ecom-meta',
	title: 'Ecommerce meta',
	getTitle: getTitle,
	getIcon: getIcon,
	description: 'Ecommerce product metadata',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'span', type: 'product-title', contents: ['Product title'] },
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
	Component: EcomMeta,
	CustomSettings,
};
