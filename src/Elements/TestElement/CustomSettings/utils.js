import React from 'react';
import { EcommerceComponentIcon } from '../Icons/EcommerceComponentIcon';

const { RemoveIcon } = window.kirki.icons;
const { __ } = window.wp.i18n;

export const ANIMATION_OPTIONS = [
	// { value: 'Custom', title: __('Custom', 'kirki') },
	{ value: 'slide-left-in-out', title: __('Slide left (In-out)', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-right-in-out', title: __('Slide right (In-out)', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-up', title: __('Slide up', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-down', title: __('Slide down', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'fade', title: __('Fade', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'zoom-in', title: __('Zoom in', 'kirki'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'none', title: __('None', 'kirki'), customIcon: <RemoveIcon /> },
];

export const DISMISS_OPTIONS = [
	{ value: 'manual', title: __('Manual', 'kirki') },
	{ value: 'after-3-seconds', title: __('After 3 seconds', 'kirki') },
	{ value: 'after-5-seconds', title: __('After 5 seconds', 'kirki') },
	{ value: 'after-8-seconds', title: __('After 8 seconds', 'kirki') },
	{ value: 'on-click-outside', title: __('On click outside', 'kirki') },
];
