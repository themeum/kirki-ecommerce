import React from 'react';
import CustomSettings from './CustomSettings';

const { kirki } = window;

const EcomAction = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);

	return (
		<button {...kirki.getAllAttributes(element)} type="button" className={className} ref={elementRef}>
			{element?.children?.length ? renderChildren?.() : 'Hello world'}
		</button>
	);
};

export default {
	name: 'kirki-ecom-action',
	title: 'Ecommerce action',
	description: 'Ecommerce action element for render library assets from ecommerce library',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'button', type: 'add-to-cart' },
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
