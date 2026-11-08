import React from 'react';
import VariantItemSettings from './VariantItemSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const ITEM_SETTINGS = {
	'variant-color': { Component: VariantItemSettings },
	'variant-list': { Component: VariantItemSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const config = ITEM_SETTINGS[type];
	if (!config) return null;

	const { Component } = config;
	return (
		<Wrapper>
			<Component key={`${elementId}-${type}`} />
		</Wrapper>
	);
};

export default CustomSettings;
