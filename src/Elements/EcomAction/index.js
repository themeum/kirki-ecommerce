import React from 'react';
import CustomSettings from './CustomSettings';
import filterAction from './filter';

const { kirki } = window;

// Action types with their own defaults, one file each (properties.type -> definition).
const ACTION_TYPES = {
	[filterAction.type]: filterAction,
};

const EcomAction = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const Tag = properties.tag || ACTION_TYPES[properties.type]?.properties.tag || 'button';

	if (Tag === 'input') {
		// e.g. the filter checkbox. A void tag, so no children.
		return (
			<input {...kirki.getAllAttributes(element)} type="checkbox" className={className} readOnly ref={elementRef} />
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

export default {
	name: 'kirki-ecom-action',
	title: 'Ecommerce action',
	description: 'Ecommerce action element for render library assets from ecommerce library',
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'button', type: 'product-view-toggle' },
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
