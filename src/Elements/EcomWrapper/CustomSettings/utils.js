import React from 'react';
const { __ } = window.wp.i18n;

export const ANIMATION_OPTIONS = [
	{ value: 'slide-left-in-out', title: __('Slide left (In-out)', 'kirki') },
	{ value: 'slide-right-in-out', title: __('Slide right (In-out)', 'kirki') },
	{ value: 'slide-up', title: __('Slide up', 'kirki') },
	{ value: 'slide-down', title: __('Slide down', 'kirki') },
	{ value: 'fade', title: __('Fade', 'kirki') },
	{ value: 'zoom-in', title: __('Zoom in', 'kirki') },
	{ value: 'none', title: __('None', 'kirki') },
];

export const DISMISS_OPTIONS = [
	{ value: 'manual', title: __('Manual', 'kirki') },
	{ value: 'after-3-seconds', title: __('After 3 seconds', 'kirki') },
	{ value: 'after-5-seconds', title: __('After 5 seconds', 'kirki') },
	{ value: 'after-8-seconds', title: __('After 8 seconds', 'kirki') },
	{ value: 'on-click-outside', title: __('On click outside', 'kirki') },
];

/**
 * Cart wrapper lists
 */
export const CART_CONTENT_OPTIONS = [{ value: 'carts', title: __('Cart items', 'kirki') }];

export const CART_STATE_TABS = [
	{ value: 'added', label: __('Added', 'kirki') },
	{ value: 'empty', label: __('Empty', 'kirki') },
	{ value: 'loading', label: __('Loading', 'kirki') },
];

export const CART_PAGINATION_OPTIONS = [
	{ value: 'load-more', title: __('Load more', 'kirki') },
	{ value: 'infinite-load', title: __('Infinite loading', 'kirki') },
];

export const CART_PAGINATION_DEFAULT = CART_PAGINATION_OPTIONS[0].value;

/** Cart lines per page set when pagination is added without a limit. */
export const CART_PAGINATION_LIMIT = 10;

export const getCartPaginationLabel = (paginationType) => {
	const option = CART_PAGINATION_OPTIONS.find((item) => item.value === paginationType);
	return option?.title || paginationType || CART_PAGINATION_OPTIONS[0].title;
};

// Full page backdrop behind the panel. Fixed, not absolute: an absolute child would only cover the
// panel, because the global asset container around it is sized to the panel.
const OVERLAY_STYLE = 'position:fixed;inset:0;z-index:-1;background-color:rgba(0,0,0,0.5);height:auto;';

/**
 * Adds or removes the overlay meta (kirki-ecom-meta type "overlay") inside a panel wrapper
 * (floating cart, quick view) when its overlayBackground setting changes. It is a real child,
 * so it can be styled on the canvas; the setting owns it, so it cannot be deleted by hand.
 *
 * @param {string} wrapperId
 * @param {boolean} enabled
 */
export const toggleOverlay = (wrapperId, enabled) => {
	const { kirki } = window;
	const wrapper = kirki.getCanvasElement(wrapperId);
	const overlayId = (wrapper?.children || []).find((id) => kirki.getCanvasElement(id)?.properties?.type === 'overlay');

	if (enabled && !overlayId) {
		kirki.addElement({
			name: 'kirki-ecom-meta',
			parentId: wrapperId,
			index: 0,
			properties: { tag: 'div', type: 'overlay', contents: [''], manualDelete: false },
			changeSelectedElement: false,
			styleVariant: { md: OVERLAY_STYLE },
		});
	}

	if (!enabled && overlayId) {
		kirki.deleteElement({ elementId: overlayId, forceDelete: true, changeElementSelector: false });
	}
};
