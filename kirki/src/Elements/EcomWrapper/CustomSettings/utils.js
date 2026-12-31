import React from 'react';
const { __ } = window.wp.i18n;

/**
 * @param {object} wrapper
 * @param {Function} matches
 * @returns {object|null} The first matching descendant of the wrapper.
 */
export const findDescendant = (wrapper, matches) => {
	const { kirki } = window;
	const queue = [...(wrapper?.children || [])];

	while (queue.length) {
		const element = kirki.getCanvasElement(queue.shift());
		if (!element) continue;
		if (matches(element)) return element;
		queue.push(...(element.children || []));
	}

	return null;
};

export const ANIMATION_OPTIONS = [
	{ value: 'slide-left-in-out', title: __('Slide left (In-out)', 'kirki-ecommerce') },
	{ value: 'slide-right-in-out', title: __('Slide right (In-out)', 'kirki-ecommerce') },
	{ value: 'slide-up', title: __('Slide up', 'kirki-ecommerce') },
	{ value: 'slide-down', title: __('Slide down', 'kirki-ecommerce') },
	{ value: 'fade', title: __('Fade', 'kirki-ecommerce') },
	{ value: 'zoom-in', title: __('Zoom in', 'kirki-ecommerce') },
	{ value: 'none', title: __('None', 'kirki-ecommerce') },
];

export const DISMISS_OPTIONS = [
	{ value: 'manual', title: __('Manual', 'kirki-ecommerce') },
	{ value: 'after-3-seconds', title: __('After 3 seconds', 'kirki-ecommerce') },
	{ value: 'after-5-seconds', title: __('After 5 seconds', 'kirki-ecommerce') },
	{ value: 'after-8-seconds', title: __('After 8 seconds', 'kirki-ecommerce') },
	{ value: 'on-click-outside', title: __('On click outside', 'kirki-ecommerce') },
];

/**
 * Cart wrapper lists
 */
export const CART_CONTENT_OPTIONS = [{ value: 'carts', title: __('Cart items', 'kirki-ecommerce') }];

export const CART_STATE_TABS = [
	{ value: 'added', label: __('Added', 'kirki-ecommerce') },
	{ value: 'empty', label: __('Empty', 'kirki-ecommerce') },
	{ value: 'loading', label: __('Loading', 'kirki-ecommerce') },
];

export const CART_PAGINATION_OPTIONS = [
	{ value: 'load-more', title: __('Load more', 'kirki-ecommerce') },
	{ value: 'infinite-load', title: __('Infinite loading', 'kirki-ecommerce') },
];

export const CART_PAGINATION_DEFAULT = CART_PAGINATION_OPTIONS[0].value;

/** Cart lines per page set when pagination is added without a limit. */
export const CART_PAGINATION_LIMIT = 10;

export const getCartPaginationLabel = (paginationType) => {
	const option = CART_PAGINATION_OPTIONS.find((item) => item.value === paginationType);
	return option?.title || paginationType || CART_PAGINATION_OPTIONS[0].title;
};

// Each panel keeps its visible content in a positioned child above this fixed backdrop.
const OVERLAY_OPACITY = {
	'floating-cart': 0.4,
	'filter-drawer': 0.4,
	'quick-view-popup': 0.5,
	'quick-view-bottom-drawer': 0.4,
	'login-prompt-overlay': 0.5,
};

const getOverlayStyle = (type) =>
	`position:fixed;inset:0;z-index:0;background-color:rgba(0,0,0,${OVERLAY_OPACITY[type] ?? 0.5});height:auto;`;

/**
 * Checks if the contentId has a style block and
 * updates its position for the given viewport.
 * Returns true if successful, false otherwise.
 */
const setContentPosition = (contentId, position, viewport) => {
	const { kirki } = window;
	const styleBlockId = kirki.getElementStyleBlockId(contentId);
	if (!styleBlockId) {
		return false;
	}

	kirki.updateUncontrolElementsStyleAttributes({
		data: [{ elementId: contentId, styleBlockId, attributes: { position } }],
		options: {
			viewport,
			REDUX_CHANGE_SYNC_FORCEFULLY: true,
			DISABLE_REALTIME_CSS_UPDATE: true,
		},
	});
	return true;
};

/** Add or remove a settings-owned meta without changing the current selection. */
const toggleMeta = (enabled, elementId, getElement) => {
	const { kirki } = window;
	if (enabled && !elementId) {
		const { properties, ...element } = getElement();
		if (!element.parentId) return;
		kirki.addElement({
			...element,
			name: 'kirki-ecom-meta',
			properties: { tag: 'div', manualDelete: false, ...properties },
			changeSelectedElement: false,
		});
	} else if (!enabled && elementId) {
		kirki.deleteElement({ elementId, forceDelete: true, changeElementSelector: false });
	}
};

export const findPopupError = (popup) =>
	findDescendant(popup, (element) => element.name === 'kirki-ecom-meta' && element.properties?.type === 'popup-error');

export const togglePopupError = (wrapperId, enabled) => {
	const { kirki } = window;
	const popup = kirki.getCanvasElement(wrapperId);
	if (!popup) return;

	const error = findPopupError(popup);
	toggleMeta(enabled, error?.id, () => {
		const card = (popup.children || []).map((id) => kirki.getCanvasElement(id)).find((child) => child?.name === 'div');
		const sections = (card?.children || []).map((id) => kirki.getCanvasElement(id));
		// The delete popup's card contains Header, Body and Actions in that order.
		const body = sections.find((section) => section?.customTitle === 'Body')
			|| (sections.length === 3 && sections[1]?.name === 'div' ? sections[1] : null);
		const message = findDescendant(body || card, (element) => element.name === 'text');
		const parent = message ? kirki.getCanvasElement(message.parentId) : body || card;
		return {
			title: __('Popup error', 'kirki-ecommerce'),
			parentId: parent?.id,
			index: message ? parent?.children.indexOf(message.id) + 1 : parent?.children?.length ?? 0,
			properties: {
				type: 'popup-error',
				contents: [__('Could not delete your review. Please try again.', 'kirki-ecommerce')],
			},
			styleVariant: { md: 'font-family:Inter;font-size:13px;line-height:20px;color:#b91c1c;' },
		};
	});
};

const findOverlayMeta = (wrapper) =>
	(wrapper.children || []).find((id) => {
		const child = window.kirki.getCanvasElement(id);
		return child?.name === 'kirki-ecom-meta' && child.properties?.type === 'overlay';
	});

/**
 * Adds or removes the overlay meta (kirki-ecom-meta type "overlay") inside a panel wrapper
 * when its overlayBackground setting changes. It is a real child,
 * so it can be styled on the canvas; the setting owns it, so it cannot be deleted by hand.
 *
 * @param {string} wrapperId
 * @param {boolean} enabled
 */
export const toggleOverlay = (wrapperId, enabled, { type, customAttributes } = {}) => {
	const { kirki } = window;
	const wrapper = kirki.getCanvasElement(wrapperId);
	if (!wrapper) {
		return;
	}
	const overlayId = findOverlayMeta(wrapper);
	// The review popup's card already sits above the overlay, like the filter drawer's panel.
	const isReviewPopup = wrapper.properties?.type === 'delete-review';
	const manageContentPosition = type !== 'filter-drawer' && !isReviewPopup;

	if (manageContentPosition && enabled && !overlayId) {
		const contentId = (wrapper.children || []).find((id) => {
			const child = kirki.getCanvasElement(id);
			return child?.name === 'div' || (child?.name === 'kirki-ecom-item' && child.properties?.type === 'product');
		});
		if (!contentId) {
			return;
		}

		const viewports = Object.keys(kirki.getViewPortList());
		const positions = {};
		// Save every viewport before changing the base style, which can affect inherited positions.
		for (const viewport of viewports) {
			positions[viewport] = kirki.getElementStyleById(contentId, viewport).position?.value || 'static';
		}
		for (const viewport of viewports) {
			const current = kirki.getElementStyleById(contentId, viewport).position?.value || 'static';
			if (current !== 'relative' && !setContentPosition(contentId, 'relative', viewport)) {
				return;
			}
		}
		kirki.updateElementProperties(wrapperId, { overlayContentPosition: { contentId, positions } });
	}

	if (manageContentPosition && !enabled) {
		const previousPosition = wrapper.properties?.overlayContentPosition;
		if (previousPosition && kirki.getCanvasElement(previousPosition.contentId)) {
			for (const [viewport, position] of Object.entries(previousPosition.positions)) {
				const current = kirki.getElementStyleById(previousPosition.contentId, viewport).position?.value || 'static';
				if (current !== position) {
					setContentPosition(previousPosition.contentId, position, viewport);
				}
			}
		}
		if (previousPosition) {
			kirki.updateElementProperties(wrapperId, { overlayContentPosition: null });
		}
	}

	toggleMeta(enabled, overlayId, () => ({
		title: __('Overlay', 'kirki-ecommerce'),
		parentId: wrapperId,
		index: 0,
		properties: { type: 'overlay', contents: [''], ...(customAttributes && { customAttributes }) },
		styleVariant: {
			md: getOverlayStyle(type ?? wrapper.properties?.type) + (isReviewPopup ? 'backdrop-filter:blur(2px);' : ''),
		},
	}));
};
