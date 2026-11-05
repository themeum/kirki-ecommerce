import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton } = kirki.molecules;
const { CloseIcon } = kirki.icons;
const { useState } = kirki.hooks;

const VariantSelectorSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });

	return (
		<Wrapper>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Current variant label', 'kirki')} />
				<ToggleButton
					name="currentVariantLabel"
					defaultChecked={settings.currentVariantLabel}
					onToggleChange={(value) => update({ currentVariantLabel: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Hide when unavailable', 'kirki')} />
				<ToggleButton
					name="hideUnavailable"
					defaultChecked={settings.hideUnavailable}
					onToggleChange={(value) => update({ hideUnavailable: value })}
				/>
			</Flex>
		</Wrapper>
	);
};

export default VariantSelectorSettings;
