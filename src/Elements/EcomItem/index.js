import React from 'react';
import ElementPlaceholder from 'ElementLibrary/ElementPlaceholder';

const { kirki } = window;

const EcomItem = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const Tag = element?.properties?.tag || 'div';

	return (
		<Tag {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			{renderChildren?.()}
			{!element?.children?.length && <ElementPlaceholder elementId={elementId} />}
		</Tag>
	);
};

export default {
	name: 'kirki-ecom-item',
	title: 'Ecommerce item',
	description: 'Ecommerce item container',
	category: 'ecommerce',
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
};
