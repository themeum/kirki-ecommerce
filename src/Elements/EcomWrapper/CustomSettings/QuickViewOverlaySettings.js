import React from 'react';
import { ANIMATION_OPTIONS, toggleOverlay } from './utils';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Select } = kirki.molecules;

const QuickViewOverlaySettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const {
		overlayAnimation = 'none',
		closeOnOutsideClick = false,
		overlayCloseBtn = false,
		overlayBackground = false,
	} = settings;
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });

	return (
		<Wrapper>
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={window.wp.i18n.__('Animation', 'kirki')} />
					<Select
						value={overlayAnimation}
						options={ANIMATION_OPTIONS}
						onChange={(e, value) => {
							update({ overlayAnimation: value });
						}}
					/>
				</Wrapper>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={overlayBackground}
						onToggleChange={(value) => {
							update({ overlayBackground: value });
							toggleOverlay(elementId, value);
						}}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki')} />
					<ToggleButton
						name="overlayCloseBtn"
						defaultChecked={overlayCloseBtn}
						onToggleChange={(value) => update({ overlayCloseBtn: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki')} />
					<ToggleButton
						name="closeOnOutsideClick"
						defaultChecked={closeOnOutsideClick}
						onToggleChange={(value) => update({ closeOnOutsideClick: value })}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default QuickViewOverlaySettings;
