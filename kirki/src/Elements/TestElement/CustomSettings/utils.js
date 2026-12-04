import React from 'react';
import { EcommerceComponentIcon } from '../Icons/EcommerceComponentIcon';

const {
	RemoveIcon,
	IndicatorNone,
	IndicatorBoxed,
	IndicatorRounded,
	IndicatorLineDifferentLength,
	ArrowChevron,
	ArrowChevronRounded,
	ArrowShort,
	ArrowLong,
	ArrowTextOnly,
} = window.kirki.icons;
const { __ } = window.wp.i18n;

export const ANIMATION_OPTIONS = [
	// { value: 'Custom', title: __('Custom', 'kirki-ecommerce') },
	{ value: 'slide-left-in-out', title: __('Slide left (In-out)', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-right-in-out', title: __('Slide right (In-out)', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-up', title: __('Slide up', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'slide-down', title: __('Slide down', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'fade', title: __('Fade', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'zoom-in', title: __('Zoom in', 'kirki-ecommerce'), customIcon: <EcommerceComponentIcon /> },
	{ value: 'none', title: __('None', 'kirki-ecommerce'), customIcon: <RemoveIcon /> },
];

export const DISMISS_OPTIONS = [
	{ value: 'manual', title: __('Manual', 'kirki-ecommerce') },
	{ value: 'after-3-seconds', title: __('After 3 seconds', 'kirki-ecommerce') },
	{ value: 'after-5-seconds', title: __('After 5 seconds', 'kirki-ecommerce') },
	{ value: 'after-8-seconds', title: __('After 8 seconds', 'kirki-ecommerce') },
	{ value: 'on-click-outside', title: __('On click outside', 'kirki-ecommerce') },
];

/**
 * Gallery indicator and arrow lists
 */
export const INDICATOR_NAMES = {
	none: __('None', 'kirki-ecommerce'),
	box: __('Box', 'kirki-ecommerce'),
	round: __('Round', 'kirki-ecommerce'),
	longRectangle: __('Long Rectangle', 'kirki-ecommerce'),
};

export const ARROW_NAMES = {
	none: __('None', 'kirki-ecommerce'),
	chevron: __('Chevron', 'kirki-ecommerce'),
	arrows: __('Arrows', 'kirki-ecommerce'),
	longArrows: __('Long Arrows', 'kirki-ecommerce'),
	roundChevron: __('Round Chevron', 'kirki-ecommerce'),
	text: __('Text', 'kirki-ecommerce'),
};

export const INDICATOR_ICONS = [
	{ name: 'none', IconComp: <IndicatorNone /> },
	{ name: 'box', IconComp: <IndicatorBoxed /> },
	{ name: 'round', IconComp: <IndicatorRounded /> },
	{ name: 'longRectangle', IconComp: <IndicatorLineDifferentLength /> },
];

export const ARROW_ICONS = [
	{ name: 'none', IconComp: <IndicatorNone /> },
	{ name: 'chevron', IconComp: <ArrowChevron /> },
	{ name: 'arrows', IconComp: <ArrowShort /> },
	{ name: 'longArrows', IconComp: <ArrowLong /> },
	{ name: 'roundChevron', IconComp: <ArrowChevronRounded /> },
	{ name: 'text', IconComp: <ArrowTextOnly /> },
];

export const INDICATOR_POSITIONS = [
	{ value: 'left-top', title: __('Top-left', 'kirki-ecommerce') },
	{ value: 'center-top', title: __('Top-center', 'kirki-ecommerce') },
	{ value: 'right-top', title: __('Top-right', 'kirki-ecommerce') },
	{ value: 'left-center', title: __('Left-center', 'kirki-ecommerce') },
	{ value: 'center-center', title: __('Center-center', 'kirki-ecommerce') },
	{ value: 'right-center', title: __('Right-center', 'kirki-ecommerce') },
	{ value: 'left-bottom', title: __('Bottom-left', 'kirki-ecommerce') },
	{ value: 'center-bottom', title: __('Bottom-center', 'kirki-ecommerce') },
	{ value: 'right-bottom', title: __('Bottom-right', 'kirki-ecommerce') },
];

export const GALLERY_NAV_TYPES = {
	indicator: {
		title: __('Indicators', 'kirki-ecommerce'),
		icons: INDICATOR_ICONS,
		names: INDICATOR_NAMES,
		settingKey: 'indicatorIconName',
		defaultName: 'round',
		listClassName: 'kirki-indicators-icon-list',
		itemClassName: 'kirki-indicators-icon',
	},
	arrow: {
		title: __('Arrows', 'kirki-ecommerce'),
		icons: ARROW_ICONS,
		names: ARROW_NAMES,
		settingKey: 'arrowIconName',
		defaultName: 'chevron',
		listClassName: 'kirki-arrows-icon-list',
		itemClassName: 'kirki-arrows-icon',
	},
};
