import React from 'react';
import CustomSettings from './CustomSettings';
import { AddToCartIcon16 } from './AddToCartIcon16';

const { kirki } = window;

const AddToCart = ({ elementId, className, elementRef, properties, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const { variant = 'default', state = 'in-stock' } = properties.settings || {};
	const hasChildren = Boolean(element?.children?.length);
	const { __ } = window.wp.i18n;
	const label =
		state === 'out-of-stock'
			? __('Out of stock', 'kirki-ecommerce')
			: variant === 'buy-now'
			? __('Buy now', 'kirki-ecommerce')
			: __('Add to cart', 'kirki-ecommerce');
	return (
		<button
			{...kirki.getAllAttributes(element)}
			type="button"
			className={className}
			ref={elementRef}
			data-kirki-cart-state={state}
		>
			{renderChildren?.()}
			{!hasChildren && label}
		</button>
	);
};

export default {
	name: 'kirki-add-to-cart',
	title: 'Add to cart',
	description: 'Add to cart element',
	svg: <AddToCartIcon16 />,
	showSettingsIcon: true,
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: {
		tag: 'button',
		attributes: {},
		settings: { variant: 'default', state: 'in-stock', success: ['toast', 'cart-overlay'], fail: [] },
	},
	styleVariant: {
		md: `
			display: flex;
			flex-direction: row;
			justify-content: center;
			align-items: center;
			gap: 8px;
			padding: 11px 16.5px;
			margin: 0;
			width: max-content;
			height: auto;
			overflow: visible;
			font-family: Inter;
			font-weight: 500;
			font-size: 16px;
			line-height: 1.4em;
			letter-spacing: -0.02em;
			text-align: left;
			background-color: #000000;
			color: #f7f7f7;
			border: none;
			border-radius: 12px;
			opacity: 1;
			cursor: pointer;
		`,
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
	Component: AddToCart,
	CustomSettings,
};
