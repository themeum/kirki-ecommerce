import React from 'react';
import { ANIMATION_OPTIONS, toggleOverlay } from './utils';
import PositionSettings from './PositionSettings';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Select } = kirki.molecules;

const QuickViewOverlaySettings = ({ settings = {}, onChange, position, onPositionChange }) => {
	const {
		overlayAnimation = 'none',
		closeOnOutsideClick = false,
		overlayCloseBtn = false,
		overlayBackground = false,
	} = settings;
	return (
		<Wrapper>
			<PositionSettings position={position} onChange={onPositionChange} />
			<Wrapper>
				<Wrapper type="l-s">
					<Label name={window.wp.i18n.__('Animation', 'kirki')} />
					<Select
						value={overlayAnimation}
						options={ANIMATION_OPTIONS}
						onChange={(_, value) => onChange({ overlayAnimation: value })}
					/>
				</Wrapper>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={overlayBackground}
						onToggleChange={(value) => {
							onChange({ overlayBackground: value });
							toggleOverlay(kirki.getSelectedElementId(), value);
						}}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki')} />
					<ToggleButton
						name="overlayCloseBtn"
						defaultChecked={overlayCloseBtn}
						onToggleChange={(value) => onChange({ overlayCloseBtn: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki')} />
					<ToggleButton
						name="closeOnOutsideClick"
						defaultChecked={closeOnOutsideClick}
						onToggleChange={(value) => onChange({ closeOnOutsideClick: value })}
					/>
				</Flex>
			</Wrapper>
		</Wrapper>
	);
};

export default QuickViewOverlaySettings;
