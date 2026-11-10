import React from 'react';
import FloatingCartSettings from './FloatingCartSettings';
import MiniCartSettings from './MiniCartSettings';
import ToastSettings from './ToastSettings';
import BannerSettings from './BannerSettings';
import InButtonResponseSettings from './InButtonResponseSettings';
import FilterSettings, { FILTER_ITEM_ASSETS } from './FilterSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const WRAPPER_SETTINGS = {
	'floating-cart': FloatingCartSettings,
	'mini-cart-overlay': MiniCartSettings,
	'cart-success-toast': ToastSettings,
	'cart-success-banner': BannerSettings,
	'cart-success-response': InButtonResponseSettings,
	'cart-fail-toast': ToastSettings,
	'cart-fail-banner': BannerSettings,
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

	const Settings = WRAPPER_SETTINGS[type];

	if (!Settings) return null;

	const settings = element?.properties?.settings || {};
	const onChange = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<Wrapper>
			<Settings key={`${elementId}-${type}`} settings={settings} onChange={onChange} />
		</Wrapper>
	);
};

export default CustomSettings;
