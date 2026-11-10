import React from 'react';
import FloatingCartSettings from './FloatingCartSettings';
import MiniCartSettings from './MiniCartSettings';
import BannerToastSettings from './BannerToastSettings';
import InButtonResponseSettings from './InButtonResponseSettings';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';
import RatingSettings from './RatingSettings';
import RatingBreakdown from './RatingBreakdownSettings';
import FilterSettings, { FILTER_ITEM_ASSETS } from './FilterSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;
const { __ } = window.wp.i18n;

const WRAPPER_SETTINGS = {
	'floating-cart': { Component: FloatingCartSettings },
	'mini-cart-overlay': { Component: MiniCartSettings },
	'cart-success-toast': {
		Component: BannerToastSettings,
		title: __('Toast (Cart success)', 'kirki'),
	},
	'cart-success-banner': {
		Component: BannerToastSettings,
		title: __('Banner (Cart success)', 'kirki'),
	},
	'cart-success-response': { Component: InButtonResponseSettings },
	'cart-fail-toast': {
		Component: BannerToastSettings,
		title: __('Toast (Cart failed)', 'kirki'),
	},
	'cart-fail-banner': {
		Component: BannerToastSettings,
		title: __('Banner (Cart failed)', 'kirki'),
	},
	'quick-view-side-panel': { Component: QuickViewOverlaySettings },
	'quick-view-popup': { Component: QuickViewOverlaySettings },
	'quick-view-bottom-drawer': { Component: QuickViewOverlaySettings },
	'quick-view-card-overlay': { Component: QuickViewOverlaySettings },
	'rating': { Component: RatingSettings },
	'rating-breakdown': { Component: RatingBreakdown },
	'wishlist-success-toast': { Component: BannerToastSettings },
	'wishlist-success-banner': { Component: BannerToastSettings },
	'wishlist-fail-toast': { Component: BannerToastSettings },
	'wishlist-fail-banner': { Component: BannerToastSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	// Filters and sorts keep their settings in collectionFilter, not settings.
	if (FILTER_ITEM_ASSETS[type] || type === 'filter-price') {
		return (
			<Wrapper>
				<FilterSettings key={elementId} />
			</Wrapper>
		);
	}

	const config = WRAPPER_SETTINGS[type];

	if (!config) return null;

	const { Component: Settings, title } = config;

	const settings = element?.properties?.settings || {};
	const onChange = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<Wrapper>
			<Settings key={`${elementId}-${type}`} title={title} settings={settings} onChange={onChange} />
		</Wrapper>
	);
};

export default CustomSettings;
