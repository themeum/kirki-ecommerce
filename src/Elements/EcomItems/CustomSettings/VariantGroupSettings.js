import React from 'react';

const { kirki } = window;
const { Flex, Label, ToggleButton } = kirki.molecules;
const { __ } = window.wp.i18n;

const VariantGroupSettings = ({ settings, onChange }) => (
	<>
		<Flex align="center" justify="between">
			<Label name={__('Current variant label', 'kirki')} />
			<ToggleButton
				name="currentVariantLabel"
				defaultChecked={settings.currentVariantLabel}
				onToggleChange={(value) => onChange({ currentVariantLabel: value })}
			/>
		</Flex>
		<Flex align="center" justify="between">
			<Label name={__('Hide when unavailable', 'kirki')} />
			<ToggleButton
				name="hideUnavailable"
				defaultChecked={settings.hideUnavailable}
				onToggleChange={(value) => onChange({ hideUnavailable: value })}
			/>
		</Flex>
	</>
);

export default VariantGroupSettings;
