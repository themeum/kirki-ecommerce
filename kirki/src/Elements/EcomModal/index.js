import React from 'react';
import CustomSettings from './CustomSettings';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';
import { removeHyphenAndCapitalize } from '../utils';

const { kirki } = window;

const getTitle = (element) => {
	const { type, assetId } = element?.properties || {};
	return element?.customTitle || removeHyphenAndCapitalize(type || assetId) || 'Ecommerce modal';
};

const EcomModal = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const hideClose = element.properties?.settings?.closeButton === false;

	return (
		<dialog {...kirki.getAllAttributes(element)} className={className} ref={elementRef} open>
			{hideClose && <style>{`[data-kirki="${CSS.escape(elementId)}"] [data-ecom-close]{display:none}`}</style>}
			{renderChildren?.()}
		</dialog>
	);
};

export default {
	name: 'kirki-ecom-modal',
	title: 'Ecommerce modal',
	getTitle,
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
	CustomSettings,
};
