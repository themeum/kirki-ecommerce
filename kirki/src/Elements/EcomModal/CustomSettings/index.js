import React from 'react';
import { toggleOverlay } from '../../EcomWrapper/CustomSettings/utils';
import ReviewPopupSettings from './ReviewPopupSettings';

const { kirki } = window;
const { Wrapper } = kirki.molecules;

const MODAL_SETTINGS = {
	'delete-review': { Component: ReviewPopupSettings },
};

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const type = element?.properties?.type;
	const config = MODAL_SETTINGS[type];
	if (!config) return null;

	const { Component: Settings } = config;
	const settings = element.properties.settings || {};
	const onChange = (changes) => {
		const current = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...current, ...changes } });
	};

	const onOverlayChange = (value) => {
		toggleOverlay(elementId, value);
		onChange({ overlayBackground: value });
	};

	return (
		<Wrapper>
			<Settings
				key={`${elementId}-${type}`}
				settings={settings}
				onChange={onChange}
				onOverlayChange={onOverlayChange}
			/>
		</Wrapper>
	);
};

export default CustomSettings;
