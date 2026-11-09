import React from 'react';
import FloatingCartSettings from './FloatingCartSettings';
import MiniCartSettings from './MiniCartSettings';
import ToastSettings from './ToastSettings';
import BannerSettings from './BannerSettings';
import InButtonResponseSettings from './InButtonResponseSettings';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';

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
	'quick-view-side-panel': QuickViewOverlaySettings,
	'quick-view-popup': QuickViewOverlaySettings,
	'quick-view-bottom-drawer': QuickViewOverlaySettings,
	'quick-view-card-overlay': QuickViewOverlaySettings,
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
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
