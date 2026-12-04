import React from 'react';

const { kirki } = window;
const { Flex, Label, ToggleButton } = kirki.molecules;
const { __ } = window.wp.i18n;

const VariantSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const { currentVariantLabel = true, hideUnavailable = false } = settings;
	const onChange = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<>
			<Flex align="center" justify="between">
				<Label name={__('Current variant label', 'kirki-ecommerce')} />
				<ToggleButton
					name="currentVariantLabel"
					defaultChecked={currentVariantLabel}
					onToggleChange={(value) => onChange({ currentVariantLabel: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Hide when unavailable', 'kirki-ecommerce')} />
				<ToggleButton
					name="hideUnavailable"
					defaultChecked={hideUnavailable}
					onToggleChange={(value) => onChange({ hideUnavailable: value })}
				/>
			</Flex>
		</>
	);
};

export default VariantSettings;
