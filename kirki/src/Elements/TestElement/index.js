import React from 'react';
import CustomSettings from './CustomSettings';

const { kirki } = window;

const TestElement = ({ elementId, className, elementRef }) => {
	const element = kirki.getCanvasElement(elementId);

	return (
		<div {...kirki.getAllAttributes(element)} className={className} ref={elementRef}>
			Hello world
		</div>
	);
};

export default {
	name: 'kirki-test-element',
	title: 'Test element',
	description: 'Custom settings development element',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: {
		tag: 'div',
		attributes: {},
	},
	styleVariant: {
		md: 'width:max-content;height:max-content;',
	},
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
	Component: TestElement,
	CustomSettings,
};
