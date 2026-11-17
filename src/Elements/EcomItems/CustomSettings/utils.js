import React from 'react';

const { kirki } = window;
const {
	IndicatorNone,
	IndicatorBoxed,
	IndicatorRounded,
	IndicatorLineDifferentLength,
	ArrowChevron,
	ArrowChevronRounded,
	ArrowShort,
	ArrowLong,
	ArrowTextOnly,
} = kirki.icons;
const { __ } = window.wp.i18n;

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

export const STATE_TABS = [
	{ value: 'hidden', label: 'Hidden' },
	{ value: 'visible', label: 'Visible' },
	{ value: 'loading', label: 'Loading' },
];

export const MAGNIFIER_OPTIONS = [
	{ value: 'window-zoom', title: __('Window zoom', 'kirki') },
	{ value: 'pinch-zoom', title: __('Pinch zoom', 'kirki') },
];

export const TYPE_OPTIONS = [
	{ value: 'slider', title: __('Slider', 'kirki') },
	{ value: 'stacked', title: __('Stacked', 'kirki') },
	{ value: 'grid', title: __('Grid', 'kirki') },
];

export const STRIP_TYPE_OPTIONS = [
	{ value: 'left', title: __('Left', 'kirki') },
	{ value: 'right', title: __('Right', 'kirki') },
	{ value: 'bottom', title: __('Bottom', 'kirki') },
];

/**
 * Cart items lists
 */
export const CART_CONTENT_OPTIONS = [{ value: 'carts', title: __('Cart items', 'kirki') }];

export const CART_STATE_TABS = [
	{ value: 'added', label: __('Added', 'kirki') },
	{ value: 'empty', label: __('Empty', 'kirki') },
	{ value: 'loading', label: __('Loading', 'kirki') },
];

export const CART_PAGINATION_OPTIONS = [
	{ value: 'load-more', title: __('Load more', 'kirki') },
	{ value: 'infinite-scroll', title: __('Infinite scroll', 'kirki') },
];
