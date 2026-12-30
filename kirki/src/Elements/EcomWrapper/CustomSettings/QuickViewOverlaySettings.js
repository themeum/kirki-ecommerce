import React from 'react';
import PositionSettings from './PositionSettings';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton } = kirki.molecules;

const QuickViewOverlaySettings = ({
	settings = {},
	onChange,
	position,
	onPositionChange,
	onOverlayChange,
	showPosition = true,
}) => {
	const { closeOnOutsideClick = false, overlayCloseBtn = false, overlayBackground = false } = settings;
	return (
		<Wrapper>
			{showPosition ? <PositionSettings position={position} onChange={onPositionChange} /> : null}
			<Wrapper>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Overlay background', 'kirki-ecommerce')} />
					<ToggleButton
						name="overlayBackground"
						defaultChecked={overlayBackground}
						onToggleChange={onOverlayChange}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close button', 'kirki-ecommerce')} />
					<ToggleButton
						name="overlayCloseBtn"
						defaultChecked={overlayCloseBtn}
						onToggleChange={(value) => onChange({ overlayCloseBtn: value })}
					/>
				</Flex>
				<Flex align="center" justify="between">
					<Label name={window.wp.i18n.__('Close when click outside', 'kirki-ecommerce')} />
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
