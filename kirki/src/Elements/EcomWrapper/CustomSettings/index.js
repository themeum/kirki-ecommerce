import React from 'react';
import BannerToastSettings from './BannerToastSettings';
import CartWrapperSettings from './CartWrapperSettings';
import CustomerContactSettings from './CustomerContactSettings';
import DropdownSettings from './DropdownSettings';
import FilterSelectedGroupSettings from './FilterSelectedGroupSettings';
import FilterSettings, { FILTER_ITEM_ASSETS } from './FilterSettings';
import FloatingCartSettings from './FloatingCartSettings';
import InButtonResponseSettings from './InButtonResponseSettings';
import MiniCartSettings from './MiniCartSettings';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';
import RatingSettings from './RatingSettings';
import RelatedProductsSettings from './RelatedProductsSettings';
import ReviewPopupSettings from './ReviewPopupSettings';
import SubmitReviewFormSettings from './SubmitReviewFormSettings';
import { toggleOverlay } from './utils';

const { kirki } = window;
const { Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;

const WRAPPER_SETTINGS = {
	'floating-cart': { Component: FloatingCartSettings },
	'mini-cart-overlay': { Component: MiniCartSettings },
	'cart-wrapper': { Component: CartWrapperSettings },
	'mini-wishlist': { Component: MiniCartSettings },
	'cart-success-toast': { Component: BannerToastSettings },
	'cart-success-banner': { Component: BannerToastSettings },
	'cart-success-response': { Component: InButtonResponseSettings },
	'cart-fail-toast': { Component: BannerToastSettings },
	'cart-fail-banner': { Component: BannerToastSettings },
	'quick-view-side-panel': { Component: QuickViewOverlaySettings },
	'quick-view-popup': { Component: QuickViewOverlaySettings },
	'quick-view-bottom-drawer': { Component: QuickViewOverlaySettings },
	'quick-view-card-overlay': { Component: QuickViewOverlaySettings },
	'review-form-popup': { Component: QuickViewOverlaySettings },
	rating: { Component: RatingSettings },
	'wishlist-success-toast': { Component: BannerToastSettings },
	'wishlist-success-banner': { Component: BannerToastSettings },
	'wishlist-fail-toast': { Component: BannerToastSettings },
	'wishlist-fail-banner': { Component: BannerToastSettings },
	'customer-contact-info': { Component: CustomerContactSettings },
	'delete-review': { Component: ReviewPopupSettings },
	'submit-review-form': { Component: SubmitReviewFormSettings },
	'filter-selected-group': { Component: FilterSelectedGroupSettings },
	'currency-dropdown': { Component: DropdownSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	// Filters and sorts keep their settings in collectionFilter, not settings.
	if (FILTER_ITEM_ASSETS[type]) {
		return (
			<Wrapper>
				<FilterSettings key={elementId} />
				{type === 'sort' && <DropdownSettings key={`${elementId}-dropdown`} />}
			</Wrapper>
		);
	}

	// Related products keep their settings on the collection inside them.
	if (type === 'related-products') {
		return (
			<Wrapper>
				<RelatedProductsSettings key={elementId} />
			</Wrapper>
		);
	}

	const config = WRAPPER_SETTINGS[type];

	if (!config) return null;

	const { Component: Settings } = config;

	const settings = element?.properties?.settings || {};
	const parent = kirki.getCanvasElement(element?.parentId);
	const states = parent?.name === 'states' ? parent : null;
	const firstStatePosition = states?.children
		?.map(
			(childId) =>
				kirki.getCanvasElement(childId)?.properties?.settings?.position,
		)
		.find(Boolean);
	const position = settings.position || firstStatePosition;
	const onChange = (changes) => {
		const currentSettings =
			kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, {
			settings: { ...currentSettings, ...changes },
		});
	};
	// Library Edit shows every state in one frame, so their panels share position and overlay.
	const panelIds = (states?.children || [elementId]).filter((id) => {
		const panel = kirki.getCanvasElement(id);
		return (
			panel?.name === 'kirki-ecom-wrapper' && panel.properties?.type === type
		);
	});
	const updatePanels = (changes) => {
		const elements = {};
		panelIds.forEach((id) => {
			elements[id] = {
				settings: {
					...kirki.getCanvasElement(id).properties.settings,
					...changes,
				},
			};
		});
		kirki.updateElementsProperties({ elements });
	};
	const onOverlayChange = (value) => {
		updatePanels({ overlayBackground: value });
		panelIds.forEach((id) => toggleOverlay(id, value));
	};

	return (
		<Wrapper>
			<Settings
				key={`${elementId}-${type}`}
				settings={settings}
				onChange={onChange}
				position={position}
				onPositionChange={(value) => updatePanels({ position: value })}
				onOverlayChange={onOverlayChange}
			/>
		</Wrapper>
	);
};

export default CustomSettings;
