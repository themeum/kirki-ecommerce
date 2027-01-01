import React from 'react';

const { kirki } = window;
const {
	IndicatorNone,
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
	none: __('None', 'kirki-ecommerce'),
	round: __('Round', 'kirki-ecommerce'),
	longRectangle: __('Long Rectangle', 'kirki-ecommerce'),
	counter: __('Counter', 'kirki-ecommerce'),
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
	{ name: 'round', IconComp: <IndicatorRounded /> },
	{ name: 'longRectangle', IconComp: <IndicatorLineDifferentLength /> },
	{ name: 'counter', IconComp: <span style={{ fontSize: 10, lineHeight: 1 }}>1/5</span> },
];

export const ARROW_ICONS = [
	{ name: 'none', IconComp: <IndicatorNone /> },
	{ name: 'chevron', IconComp: <ArrowChevron /> },
	{ name: 'arrows', IconComp: <ArrowShort /> },
	{ name: 'longArrows', IconComp: <ArrowLong /> },
	{ name: 'roundChevron', IconComp: <ArrowChevronRounded /> },
	{ name: 'text', IconComp: <ArrowTextOnly /> },
];

/** How far the indicator sits from the edge it is pinned to. */
const INDICATOR_EDGE = { value: 16, unit: 'px' };
const AUTO = { value: 'auto', unit: 'auto' };
const HALF = { value: 50, unit: '%' };

const offset = (shift) => ({ value: shift ? -50 : 0, unit: shift ? '%' : 'px' });

export const indicatorPositionAttributes = (position) => {
	const [horizontal, vertical] = (position || 'center-bottom').split('-');

	return {
		left: horizontal === 'right' ? AUTO : (horizontal === 'center' && HALF) || INDICATOR_EDGE,
		right: horizontal === 'right' ? INDICATOR_EDGE : AUTO,
		top: vertical === 'bottom' ? AUTO : (vertical === 'center' && HALF) || INDICATOR_EDGE,
		bottom: vertical === 'bottom' ? INDICATOR_EDGE : AUTO,
		transform: {
			value: [
				{
					type: 'translate',
					value: {
						x: offset(horizontal === 'center'),
						y: offset(vertical === 'center'),
						z: { value: 0, unit: 'px' },
					},
				},
			],
		},
	};
};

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
		defaultName: 'arrows',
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
	{ value: 'window-zoom', title: __('Window zoom', 'kirki-ecommerce') },
	{ value: 'pinch-zoom', title: __('Pinch zoom', 'kirki-ecommerce') },
];

export const TYPE_OPTIONS = [
	{ value: 'slider', title: __('Slider', 'kirki-ecommerce') },
	{ value: 'stacked', title: __('Stacked', 'kirki-ecommerce') },
	{ value: 'grid', title: __('Grid', 'kirki-ecommerce') },
];

export const galleryShowsImageList = (settings = {}) => (settings.stripType || '') !== 'none';

export const STRIP_TYPE_OPTIONS = [
	{ value: 'none', title: __('None', 'kirki-ecommerce') },
	{ value: 'left', title: __('Left', 'kirki-ecommerce') },
	{ value: 'right', title: __('Right', 'kirki-ecommerce') },
	{ value: 'bottom', title: __('Bottom', 'kirki-ecommerce') },
];

export const GALLERY_CHROME_DEFAULTS = {
	stripType: 'left',
	indicatorIconName: GALLERY_NAV_TYPES.indicator.defaultName,
	indicatorPosition: 'center-bottom',
	arrowIconName: GALLERY_NAV_TYPES.arrow.defaultName,
	hideArrowsAtEnds: false,
};
