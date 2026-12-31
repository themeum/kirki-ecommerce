import React from 'react';
const { kirki } = window;
const { Flex, Label, ToggleButton } = kirki.molecules;
const { __ } = window.wp.i18n;

const ReviewPopupSettings = ({ settings, onChange, onOverlayChange }) => {
	const { closeOnClickOutside = false, closeButton = false, overlayBackground = false } = settings;

	return (
		<>
			<Flex align="center" justify="between">
				<Label name={__('Close when click outside', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeOnClickOutside"
					defaultChecked={closeOnClickOutside}
					onToggleChange={(value) => onChange({ closeOnClickOutside: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Close button', 'kirki-ecommerce')} />
				<ToggleButton
					name="closeButton"
					defaultChecked={closeButton}
					onToggleChange={(value) => onChange({ closeButton: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Overlay background', 'kirki-ecommerce')} />
				<ToggleButton
					name="overlayBackground"
					defaultChecked={overlayBackground}
					onToggleChange={onOverlayChange}
				/>
			</Flex>
		</>
	);
};

export default ReviewPopupSettings;
