import React from 'react';
import CustomSettings from './CustomSettings';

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

export default {
	name: 'kirki-ecom-wrapper',
	title: 'Ecommerce wrapper',
	description: 'Ecommerce component wrapper',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'div', assetId: 'rating-breakdown', type: 'rating-breakdown' },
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
