import React from 'react';
import { AddToCartIcon16 } from '../AddToCart/AddToCartIcon16';
import CustomSettings from './CustomSettings';

export default {
	name: 'kirki-color-variant-selector',
	title: 'Color variant selector',
	description: 'Color variant selector element',
	svg: <AddToCartIcon16 />,
	showSettingsIcon: true,
	category: 'ecommerce',
	source: 'KirkiEcommerce',
	children: [],
	properties: {
		tag: '',
		attributes: {},
		settings: { variant: 'medium', state: 'default', currentVariantLabel: true, hideUnavailable: false },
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
	Component: {},
	CustomSettings,
};
