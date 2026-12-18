import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton } = kirki.molecules;

const QuickViewOverlaySettings = ({ assetId }) => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });

	return (
		<Wrapper>
			<Wrapper>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki-ecommerce')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={settings?.overlayBackground}
						onToggleChange={(value) => update({ overlayBackground: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki-ecommerce')} />
					<ToggleButton
						name="overlayCloseBtn"
						defaultChecked={settings?.overlayCloseBtn}
						onToggleChange={(value) => update({ overlayCloseBtn: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki-ecommerce')} />
					<ToggleButton
						name="closeOnOutsideClick"
						defaultChecked={settings?.closeOnOutsideClick}
						onToggleChange={(value) => update({ closeOnOutsideClick: value })}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default QuickViewOverlaySettings;
