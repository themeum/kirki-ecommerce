/** Dots take their width from the markup's own aspect ratio, so one height fits both. */
const DOT_STYLE_VARIANT = { md: 'display:block;height:6px;width:auto;' };

export const INDICATOR_PROPERTIES = {
	none: {},
	round: {
		data: '<svg xmlns="http://www.w3.org/2000/svg" width="6" height="6" viewBox="0 0 6 6" fill="currentColor"><circle cx="3" cy="3" r="3"/></svg>',
		type: 'svg',
		styleVariant: DOT_STYLE_VARIANT,
	},
	longRectangle: {
		data: '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="6" viewBox="0 0 14 6" fill="currentColor"><rect width="14" height="6" rx="3"/></svg>',
		type: 'svg',
		styleVariant: DOT_STYLE_VARIANT,
	},
	counter: {
		data: '1/5',
		type: 'text',
		styleVariant: { md: 'display:block;font-size:11px;line-height:1;' },
	},
};
