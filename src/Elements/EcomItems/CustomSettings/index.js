import React from 'react';
import VariantGroupSettings from './VariantGroupSettings';
import VariantsSettings from './VariantsSettings';
import GallerySettings from './GallerySettings';
import CartItemsSettings from './CartItemsSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const ITEMS_SETTINGS = {
	'variant-group': VariantGroupSettings,
	variants: VariantsSettings,
	gallery: GallerySettings,
	carts: CartItemsSettings,
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const Settings = ITEMS_SETTINGS[type];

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
