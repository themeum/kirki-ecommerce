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

/**
 * Gallery indicator and arrow lists
 */
export const INDICATOR_NAMES = {
	none: __('None', 'kirki'),
	box: __('Box', 'kirki'),
	round: __('Round', 'kirki'),
	longRectangle: __('Long Rectangle', 'kirki'),
};

export const ARROW_NAMES = {
	none: __('None', 'kirki'),
	chevron: __('Chevron', 'kirki'),
	arrows: __('Arrows', 'kirki'),
	longArrows: __('Long Arrows', 'kirki'),
	roundChevron: __('Round Chevron', 'kirki'),
	text: __('Text', 'kirki'),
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
	{ value: 'left-top', title: __('Top-left', 'kirki') },
	{ value: 'center-top', title: __('Top-center', 'kirki') },
	{ value: 'right-top', title: __('Top-right', 'kirki') },
	{ value: 'left-center', title: __('Left-center', 'kirki') },
	{ value: 'center-center', title: __('Center-center', 'kirki') },
	{ value: 'right-center', title: __('Right-center', 'kirki') },
	{ value: 'left-bottom', title: __('Bottom-left', 'kirki') },
	{ value: 'center-bottom', title: __('Bottom-center', 'kirki') },
	{ value: 'right-bottom', title: __('Bottom-right', 'kirki') },
];

export const GALLERY_NAV_TYPES = {
	indicator: {
		title: __('Indicators', 'kirki'),
		icons: INDICATOR_ICONS,
		names: INDICATOR_NAMES,
		settingKey: 'indicatorIconName',
		defaultName: 'round',
		listClassName: 'kirki-indicators-icon-list',
		itemClassName: 'kirki-indicators-icon',
	},
	arrow: {
		title: __('Arrows', 'kirki'),
		icons: ARROW_ICONS,
		names: ARROW_NAMES,
		settingKey: 'arrowIconName',
		defaultName: 'chevron',
		listClassName: 'kirki-arrows-icon-list',
		itemClassName: 'kirki-arrows-icon',
	},
};
