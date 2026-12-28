import React from 'react';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;

const EcomModal = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);

	return (
		<dialog {...kirki.getAllAttributes(element)} className={className} ref={elementRef} open>
			{renderChildren?.()}
		</dialog>
	);
};

export default {
	name: 'kirki-ecom-modal',
	title: 'Ecommerce modal',
	getIcon: () => <EcomComponentIcon />,
	description: 'Ecommerce modal dialog',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	constraints: { childrens: [{ element: '*', condition: 'ALLOW' }] },
	properties: { tag: 'dialog', assetId: '' },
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
	Component: EcomModal,
};
