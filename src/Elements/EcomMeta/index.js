import React from 'react';
import CustomSettings from './CustomSettings';

const { kirki } = window;

const EcomMeta = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const Tag = properties.tag || 'span';
	const contents = Array.isArray(properties.contents) ? properties.contents : [properties.contents];

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{element?.children?.length ? renderChildren?.() : contents.filter((part) => typeof part === 'string').join('')}
		</Tag>
	);
};

export default {
	name: 'kirki-ecom-meta',
	title: 'Ecommerce meta',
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
