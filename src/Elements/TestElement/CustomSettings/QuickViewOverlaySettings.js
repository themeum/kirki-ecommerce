import React from 'react';
import { InstanceIcon } from '../Icons/InstanceIcon';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Select } = kirki.molecules;

const QuickViewOverlaySettings = ({ assetId }) => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) =>
		kirki.updateElementProperties(elementId, {
			settings: { ...settings, [assetId]: { ...(settings[assetId] || {}), ...changes } },
		});

	return (
		<Wrapper>
			<Flex align="center" gap={6} style={{ padding: '8px 0' }}>
				<InstanceIcon />
				<Label name="Quick view panel" size="large" />
			</Flex>
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={window.wp.i18n.__('Animation', 'kirki')} />
					<Select
						value={settings[assetId]?.overlayAnimation || 'slide-in-out'}
						options={[{ value: 'slide-in-out', title: 'Slide in-out' }]}
						onChange={(e, value) => {
							update({ overlayAnimation: value });
						}}
					/>
				</Wrapper>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={settings[assetId]?.overlayBackground}
						onToggleChange={(value) => update({ overlayBackground: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki')} />
					<ToggleButton
						name="overlayCloseBtn"
						defaultChecked={settings[assetId]?.overlayCloseBtn}
						onToggleChange={(value) => update({ overlayCloseBtn: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki')} />
					<ToggleButton
						name="closeOnOutsideClick"
						defaultChecked={settings[assetId]?.closeOnOutsideClick}
						onToggleChange={(value) => update({ closeOnOutsideClick: value })}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default QuickViewOverlaySettings;
